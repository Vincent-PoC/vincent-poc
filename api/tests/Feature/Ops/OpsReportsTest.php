<?php

use App\Models\OpsReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

const OPS_TOKEN = 'test-ops-token-0123456789abcdef';

beforeEach(function () {
    config(['services.ops.ingest_token' => OPS_TOKEN]);
});

/** @return array<string, mixed> */
function nightlyReport(int $runId = 101, string $at = '2026-12-11T18:20:00Z', float $loadP95 = 69.4): array
{
    return [
        'source' => 'nightly',
        'run' => ['id' => $runId, 'url' => "https://github.com/Vincent-PoC/vincent-poc/actions/runs/$runId", 'commit' => 'a71a231', 'at' => $at, 'conclusion' => 'success'],
        'k6' => [
            'load' => ['passed' => true, 'p95_ms' => $loadP95, 'error_rate' => 0, 'requests' => 41000, 'max_vus' => 80],
            'spike' => ['passed' => true, 'p95_ms' => 120.5, 'error_rate' => 0.001, 'requests' => 30000, 'max_vus' => 120, 'spike_p95_ms' => 163, 'recovery_p95_ms' => 30],
            'staging_smoke' => ['passed' => true, 'p95_ms' => 210, 'error_rate' => 0, 'requests' => 60, 'max_vus' => 2],
        ],
        'checks' => ['trivy' => 'pass', 'composer_audit' => 'pass', 'gitleaks' => 'pass', 'staging_health' => 'pass', 'production_health' => 'skip'],
        'gitleaks_findings' => 0,
        'unexpected' => 'dropped',
    ];
}

/** @return array<string, mixed> */
function mainReport(int $runId = 202): array
{
    return [
        'source' => 'main',
        'run' => ['id' => $runId, 'url' => "https://github.com/Vincent-PoC/vincent-poc/actions/runs/$runId", 'commit' => '9ff82e6', 'at' => '2026-12-11T09:00:00Z'],
        'tests' => [
            'pest' => ['tests' => 160, 'failed' => 0, 'skipped' => 0, 'seconds' => 41.2],
            'vitest' => ['tests' => 41, 'failed' => 0],
            'playwright' => ['tests' => 15, 'failed' => 0, 'skipped' => 0],
            'coverage_pct' => 99.1,
        ],
        'k6' => ['smoke' => ['passed' => true, 'p95_ms' => 40, 'error_rate' => 0, 'requests' => 58, 'max_vus' => 2]],
        'checks' => ['trivy_pr' => 'pass', 'gitleaks_pr' => 'pass'],
    ];
}

function postReport(array $body, ?string $token = OPS_TOKEN): TestResponse
{
    $headers = $token === null ? [] : ['Authorization' => "Bearer $token"];

    return test()->postJson('/api/ops/reports', $body, $headers);
}

it('stores a report posted with the ingest token, keeping only known keys', function () {
    postReport(nightlyReport())->assertCreated()
        ->assertJsonPath('data.source', 'nightly')
        ->assertJsonPath('data.run_id', 101)
        ->assertJsonPath('data.commit', 'a71a231')
        ->assertJsonPath('data.summary.k6.load.p95_ms', 69.4);

    $report = OpsReport::sole();
    expect($report->summary)->not->toHaveKey('unexpected')
        ->and($report->summary['checks']['production_health'])->toBe('skip');
});

it('replaces the summary when the same run reports again', function () {
    postReport(nightlyReport())->assertCreated();
    postReport(nightlyReport(loadP95: 80.0))->assertOk();

    expect(OpsReport::count())->toBe(1)
        ->and(OpsReport::sole()->summary['k6']['load']['p95_ms'])->toEqual(80.0);
});

it('refuses posts without the right token', function (?string $token) {
    postReport(nightlyReport(), $token)->assertUnauthorized();

    expect(OpsReport::count())->toBe(0);
})->with(['no token' => null, 'wrong token' => 'not-the-token']);

it('is switched off while no token is configured', function () {
    config(['services.ops.ingest_token' => '']);

    postReport(nightlyReport(), '')->assertStatus(503);
    postReport(nightlyReport(), 'anything')->assertStatus(503);
});

it('does not accept an admin session in place of the token', function () {
    $this->actingAs(User::factory()->owner()->create(), 'sanctum');

    postReport(nightlyReport(), null)->assertUnauthorized();
});

it('validates the summary', function (array $change, string $field) {
    postReport(array_replace_recursive(nightlyReport(), $change))
        ->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'source' => [['source' => 'weekly'], 'source'],
    'commit' => [['run' => ['commit' => 'not a sha']], 'run.commit'],
    'url' => [['run' => ['url' => 'javascript:alert(1)']], 'run.url'],
    'status' => [['checks' => ['trivy' => 'green']], 'checks.trivy'],
    'error rate' => [['k6' => ['load' => ['error_rate' => 2]]], 'k6.load.error_rate'],
]);

it('prunes reports older than the retention period', function () {
    postReport(nightlyReport(1, now()->subDays(OpsReport::KEEP_DAYS + 1)->toIso8601String()))->assertCreated();
    postReport(nightlyReport(2, now()->toIso8601String()))->assertCreated();

    expect(OpsReport::pluck('run_id')->all())->toBe([2]);
});

it('serves the latest reports and the nightly trend to the admin', function () {
    postReport(nightlyReport(1, '2026-12-09T18:20:00Z', 60.0));
    postReport(nightlyReport(2, '2026-12-10T18:20:00Z', 70.0));
    postReport(mainReport());

    $this->actingAs(User::factory()->owner()->create(), 'sanctum');

    $this->getJson('/api/admin/ops')->assertOk()
        ->assertJsonPath('data.nightly.run_id', 2)
        ->assertJsonPath('data.main.run_id', 202)
        ->assertJsonPath('data.main.summary.tests.coverage_pct', 99.1)
        ->assertJsonCount(2, 'data.trend')
        ->assertJsonPath('data.trend.0.load_p95_ms', 60)
        ->assertJsonPath('data.trend.1.load_p95_ms', 70)
        ->assertJsonPath('data.trend.1.spike_p95_ms', 120.5)
        ->assertJsonStructure(['data' => ['trend' => [['run_at', 'commit', 'run_url', 'load_p95_ms', 'load_error_rate', 'spike_p95_ms', 'spike_error_rate']]]]);
});

it('returns empty data before any report', function () {
    $this->actingAs(User::factory()->owner()->create(), 'sanctum');

    $this->getJson('/api/admin/ops')->assertOk()
        ->assertExactJson(['data' => ['main' => null, 'nightly' => null, 'trend' => []]]);
});

it('keeps the ops summary behind admin login', function () {
    $this->getJson('/api/admin/ops')->assertUnauthorized();
});
