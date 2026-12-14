<?php

use App\Audit\AuditAction;
use App\Mail\OpsDigestMail;
use App\Models\AuditLog;
use App\Models\OpsReport;
use App\Models\User;
use App\Ops\OpsDigest;
use App\Ops\OpsDigestMailer;
use App\Ops\OpsDigestMarkdown;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

const DIGEST_TOKEN = 'test-digest-token-0123456789abcdef';

beforeEach(function () {
    config(['services.ops.ingest_token' => DIGEST_TOKEN, 'app.admin_email' => 'admin@example.test']);
    $this->travelTo(CarbonImmutable::parse('2026-12-14T00:00:00Z'));
});

/** A nightly report stored as CI would have posted it. */
function digestNightly(string $at, array $checks = [], float $loadP95 = 70.0, bool $loadPassed = true): OpsReport
{
    static $id = 5000;
    $id++;

    return OpsReport::create([
        'source' => 'nightly',
        'run_id' => $id,
        'run_url' => "https://github.com/Vincent-PoC/vincent-poc/actions/runs/$id",
        'commit' => 'a71a231',
        'run_at' => $at,
        'summary' => [
            'run' => ['id' => $id],
            'k6' => [
                'load' => ['passed' => $loadPassed, 'p95_ms' => $loadP95, 'error_rate' => 0.001],
                'spike' => ['passed' => true, 'p95_ms' => 120, 'error_rate' => 0, 'spike_p95_ms' => 163],
            ],
            'checks' => $checks + ['trivy' => 'pass', 'composer_audit' => 'pass', 'gitleaks' => 'pass', 'staging_health' => 'pass', 'production_health' => 'pass'],
        ],
    ]);
}

function digestMain(string $at, int $failed = 0): OpsReport
{
    static $id = 9000;
    $id++;

    return OpsReport::create([
        'source' => 'main',
        'run_id' => $id,
        'run_url' => "https://github.com/Vincent-PoC/vincent-poc/actions/runs/$id",
        'commit' => 'caaefab1234',
        'run_at' => $at,
        'summary' => [
            'tests' => [
                'pest' => ['tests' => 200, 'failed' => $failed],
                'vitest' => ['tests' => 80, 'failed' => 0],
                'playwright' => ['tests' => 20, 'failed' => 0],
                'coverage_pct' => 98.7,
            ],
            'checks' => ['trivy_pr' => 'pass', 'gitleaks_pr' => 'pass'],
        ],
    ]);
}

function logAction(AuditAction $action, string $at): void
{
    AuditLog::create(['occurred_at' => $at, 'action' => $action]);
}

it('builds an all-clear daily report from the last 24 hours', function () {
    digestNightly('2026-12-13T20:00:00Z', loadP95: 72.4);
    digestNightly('2026-12-12T20:00:00Z', loadP95: 999); // outside the day
    digestMain('2026-12-13T09:00:00Z');
    logAction(AuditAction::LoginSucceeded, '2026-12-13T10:00:00Z');

    $digest = OpsDigest::build('daily');

    expect($digest['status'])->toBe('ok')
        ->and($digest['attention'])->toBe([])
        ->and($digest['runs'])->toBe(['main' => 1, 'nightly' => 1])
        ->and($digest['performance']['load_p95_ms'])->toBe(['last' => 72.4, 'min' => 72.4, 'max' => 72.4])
        ->and($digest['tests'])->toMatchArray(['tests' => 300, 'failed' => 0, 'coverage_pct' => 98.7, 'commit' => 'caaefab'])
        ->and(collect($digest['checks'])->firstWhere('key', 'trivy'))->toMatchArray(['runs' => 1, 'failed' => 0, 'last' => 'pass'])
        ->and($digest['admin'])->toBe(['logins' => 1, 'failed_logins' => 0]);
});

it('lists what needs attention over the week', function () {
    foreach (range(1, 3) as $day) {
        digestNightly("2026-12-1{$day}T20:00:00Z", ['composer_audit' => $day === 3 ? 'fail' : 'pass', 'gitleaks' => $day === 1 ? 'fail' : 'pass'], loadPassed: $day !== 2);
    }
    digestMain('2026-12-13T09:00:00Z', failed: 2);
    foreach (range(1, 5) as $i) {
        logAction(AuditAction::LoginFailed, "2026-12-13T0{$i}:00:00Z");
    }
    logAction(AuditAction::ImportStaged, '2026-12-12T09:00:00Z');
    logAction(AuditAction::ImportConfirmed, '2026-12-12T09:05:00Z');

    $digest = OpsDigest::build('weekly');

    expect($digest['status'])->toBe('attention')
        ->and($digest['attention'])->toBe([
            'Only 3 nightly runs in the last 7 days.',
            'The last merge to main has 2 failing tests.',
            '1 nightly k6 runs missed a threshold.',
            'composer audit (nightly) failed in its last run.',
            'Gitleaks (nightly) failed 1 times (passing again now).',
            '5 failed admin logins: check the audit log.',
        ])
        ->and($digest['data'])->toMatchArray(['uploaded' => 1, 'confirmed' => 1, 'rejected' => 0])
        ->and($digest['performance']['nightly_runs'])->toBe(3);
});

it('says when no nightly ran today', function () {
    expect(OpsDigest::build('daily')['attention'])->toBe(['No nightly run in the last 24 hours.']);
});

it('renders the report as Markdown', function () {
    digestNightly('2026-12-13T20:00:00Z', ['trivy' => 'fail']);
    digestMain('2026-12-13T09:00:00Z');

    $markdown = OpsDigestMarkdown::render(OpsDigest::build('daily'), 'production');

    expect($markdown)->toContain('# Daily operations report')
        ->toContain('EVCS Licensees, production. 13 Dec 2026, 08:00 to 14 Dec 2026, 08:00 (MYT).')
        ->toContain('- Trivy (nightly) failed in its last run.')
        ->toContain('- Trivy (nightly): **Failed** (failed 1 of 1 runs)')
        ->toContain('300 tests, 0 failed')
        ->toContain('- Load p95: 70 ms at the last run (lowest 70 ms, highest 70 ms)')
        ->toContain('- Highest load error rate: 0.10 %')
        ->toContain('- Highest spike p95 at the peak: 163 ms')
        ->toContain('- Runs that missed a threshold: 0 of 1');
});

it('shows the report to the admin only', function () {
    $this->getJson('/api/admin/ops/digest')->assertUnauthorized();

    $this->actingAs(User::factory()->owner()->create(), 'sanctum')
        ->getJson('/api/admin/ops/digest?period=weekly')
        ->assertOk()
        ->assertJsonPath('data.period', 'weekly')
        ->assertJsonPath('data.mail_configured', true)
        ->assertJsonStructure(['data' => ['from', 'to', 'status', 'attention', 'runs', 'tests', 'performance', 'checks', 'data', 'admin', 'markdown']]);
});

it('rejects an unknown period', function () {
    $this->actingAs(User::factory()->owner()->create(), 'sanctum')
        ->getJson('/api/admin/ops/digest?period=monthly')
        ->assertUnprocessable();
});

it('lets the admin email the report, and records it', function () {
    Mail::fake();
    $admin = User::factory()->owner()->create();

    $this->actingAs($admin, 'sanctum')->postJson('/api/admin/ops/digest/send', ['period' => 'daily'])
        ->assertOk()->assertJsonPath('data.sent', true);

    Mail::assertSent(OpsDigestMail::class, fn (OpsDigestMail $mail) => $mail->hasTo('admin@example.test')
        && str_contains($mail->report, '# Daily operations report'));
    $log = AuditLog::sole();
    expect($log->action)->toBe(AuditAction::OpsDigestSent)
        ->and($log->target)->toBe('daily report')
        ->and($log->user_id)->toBe($admin->id);
});

it('answers 503 to the admin while email is not set up', function () {
    Mail::fake();
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.password' => '']);

    $this->actingAs(User::factory()->owner()->create(), 'sanctum')->postJson('/api/admin/ops/digest/send', ['period' => 'daily'])
        ->assertServiceUnavailable();
    Mail::assertNothingSent();
});

it('emails the report when CI asks with the ingest token', function () {
    Mail::fake();

    $this->postJson('/api/ops/digest', ['period' => 'weekly'], ['Authorization' => 'Bearer '.DIGEST_TOKEN])
        ->assertOk()->assertJsonPath('data.sent', true)->assertJsonPath('data.period', 'weekly');

    Mail::assertSent(OpsDigestMail::class, fn (OpsDigestMail $mail) => $mail->hasTo('admin@example.test'));
    expect(AuditLog::sole()->actor)->toBe('CI');
});

it('sends nothing for CI while email is not set up', function () {
    Mail::fake();
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.password' => '']);

    $this->postJson('/api/ops/digest', ['period' => 'daily'], ['Authorization' => 'Bearer '.DIGEST_TOKEN])
        ->assertOk()->assertJsonPath('data.sent', false);
    Mail::assertNothingSent();
    expect(AuditLog::count())->toBe(0);
});

it('refuses CI requests without the right token', function () {
    Mail::fake();
    $this->postJson('/api/ops/digest', ['period' => 'daily'])->assertUnauthorized();
    $this->postJson('/api/ops/digest', ['period' => 'daily'], ['Authorization' => 'Bearer wrong'])->assertUnauthorized();
    $this->actingAs(User::factory()->create())->postJson('/api/ops/digest', ['period' => 'daily'])->assertUnauthorized();
    Mail::assertNothingSent();
});

it('turns the CI endpoint off without a token', function () {
    config(['services.ops.ingest_token' => '']);
    $this->postJson('/api/ops/digest', ['period' => 'daily'], ['Authorization' => 'Bearer anything'])->assertServiceUnavailable();
});

it('renders the email with a link to the Ops page', function () {
    config(['cors.allowed_origins' => ['https://evcs-dashboard-prod.pages.dev', 'http://localhost:3000']]);
    $digest = OpsDigest::build('daily');
    $mail = new OpsDigestMail($digest, OpsDigestMarkdown::render($digest, 'production'), OpsDigestMailer::opsUrl());

    $mail->assertHasSubject('EVCS Daily operations report: 1 to look at');
    $mail->assertSeeInHtml('https://evcs-dashboard-prod.pages.dev/admin/ops');
    $mail->assertSeeInHtml('Daily operations report');
});
