<?php

use App\Audit\AuditAction;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

const RUNS_URL = 'https://api.github.com/repos/Vincent-PoC/vincent-poc/actions/workflows/nightly.yml/runs*';
const DISPATCH_URL = 'https://api.github.com/repos/Vincent-PoC/vincent-poc/actions/workflows/nightly.yml/dispatches';

/** A GitHub workflow run as the API lists it. */
function ghRun(int $id, string $status, ?string $conclusion = null, string $event = 'schedule'): array
{
    return [
        'id' => $id, 'event' => $event, 'status' => $status, 'conclusion' => $conclusion,
        'display_title' => 'Nightly', 'html_url' => "https://github.com/Vincent-PoC/vincent-poc/actions/runs/{$id}",
        'created_at' => '2026-12-15T18:00:00Z',
    ];
}

beforeEach(function () {
    config(['services.ops.github_token' => 'test-github-token', 'services.ops.github_repo' => 'Vincent-PoC/vincent-poc']);
    $this->admin = User::factory()->owner()->create();
});

it('lists the latest nightly runs and the limits', function () {
    Http::fake([RUNS_URL => Http::response(['workflow_runs' => [ghRun(2, 'in_progress', null, 'workflow_dispatch'), ghRun(1, 'completed', 'success')]])]);

    $this->actingAs($this->admin, 'sanctum')->getJson('/api/admin/ops/load-test')->assertOk()
        ->assertJsonPath('data.configured', true)
        ->assertJsonPath('data.max_vus', 200)
        ->assertJsonPath('data.defaults.load_vus', 80)
        ->assertJsonPath('data.runs.0.event', 'workflow_dispatch')
        ->assertJsonPath('data.runs.1.conclusion', 'success')
        ->assertJsonPath('data.error', null);

    Http::assertSent(fn (HttpRequest $r) => $r->hasHeader('Authorization', 'Bearer test-github-token'));
});

it('says so when it is not set up, without calling GitHub', function () {
    config(['services.ops.github_token' => '']);
    Http::fake();

    $this->actingAs($this->admin, 'sanctum')->getJson('/api/admin/ops/load-test')->assertOk()
        ->assertJsonPath('data.configured', false)->assertJsonPath('data.runs', []);
    $this->actingAs($this->admin, 'sanctum')->postJson('/api/admin/ops/load-test', ['load_vus' => 80, 'spike_vus' => 120])
        ->assertServiceUnavailable();
    Http::assertNothingSent();
});

it('starts the nightly with the chosen VUs and records it', function () {
    Http::fake([
        RUNS_URL => Http::response(['workflow_runs' => [ghRun(1, 'completed', 'success')]]),
        DISPATCH_URL => Http::response(null, 204),
    ]);

    $this->actingAs($this->admin, 'sanctum')->postJson('/api/admin/ops/load-test', ['load_vus' => 150, 'spike_vus' => 200])
        ->assertStatus(202)->assertJsonPath('data.started', true);

    Http::assertSent(fn (HttpRequest $r) => $r->url() === DISPATCH_URL && $r['ref'] === 'main'
        && $r['inputs'] === ['load_vus' => '150', 'spike_vus' => '200', 'requested_by' => "admin #{$this->admin->id}"]);
    $log = AuditLog::sole();
    expect($log->action)->toBe(AuditAction::OpsLoadTestStarted)
        ->and($log->details)->toEqual(['load_vus' => 150, 'spike_vus' => 200]);
});

it('waits for a run that has not finished', function () {
    Http::fake([RUNS_URL => Http::response(['workflow_runs' => [ghRun(3, 'queued')]])]);

    $this->actingAs($this->admin, 'sanctum')->postJson('/api/admin/ops/load-test', ['load_vus' => 80, 'spike_vus' => 120])
        ->assertConflict();
    Http::assertNotSent(fn (HttpRequest $r) => $r->url() === DISPATCH_URL);
    expect(AuditLog::count())->toBe(0);
});

it('reports a GitHub refusal', function () {
    Http::fake([
        RUNS_URL => Http::response(['workflow_runs' => []]),
        DISPATCH_URL => Http::response(['message' => 'Resource not accessible'], 403),
    ]);

    $this->actingAs($this->admin, 'sanctum')->postJson('/api/admin/ops/load-test', ['load_vus' => 80, 'spike_vus' => 120])
        ->assertServiceUnavailable()->assertJsonPath('message', fn (string $m) => str_contains($m, '(403)'));
});

it('says why the runs could not be read', function () {
    Http::fake([RUNS_URL => Http::response([], 401)]);

    $this->actingAs($this->admin, 'sanctum')->getJson('/api/admin/ops/load-test')->assertOk()
        ->assertJsonPath('data.runs', [])->assertJsonPath('data.error', fn (string $m) => str_contains($m, '(401)'));
});

it('keeps VUs within the limits', function () {
    Http::fake();

    $this->actingAs($this->admin, 'sanctum')->postJson('/api/admin/ops/load-test', ['load_vus' => 500, 'spike_vus' => 5])
        ->assertUnprocessable()->assertJsonValidationErrors(['load_vus', 'spike_vus']);
    Http::assertNothingSent();
});

it('needs the Ops page', function () {
    $admin = User::factory()->create(['permissions' => ['imports']]);

    $this->getJson('/api/admin/ops/load-test')->assertUnauthorized();
    $this->actingAs($admin, 'sanctum')->getJson('/api/admin/ops/load-test')->assertForbidden();
    $this->actingAs($admin, 'sanctum')->postJson('/api/admin/ops/load-test', ['load_vus' => 80, 'spike_vus' => 120])->assertForbidden();
});
