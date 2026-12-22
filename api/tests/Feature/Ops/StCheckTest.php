<?php

use App\Audit\AuditAction;
use App\Mail\StCheckFailedMail;
use App\Models\AuditLog;
use App\Models\ImportBatch;
use App\Models\StCheck;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Csv;

uses(RefreshDatabase::class);

const ST_RUNS_URL = 'https://api.github.com/repos/Vincent-PoC/vincent-poc/actions/workflows/st-check.yml/runs*';
const ST_DISPATCH_URL = 'https://api.github.com/repos/Vincent-PoC/vincent-poc/actions/workflows/st-check.yml/dispatches';

/** The fixture workbook as the CSV st-check.yml posts, optionally with one cell changed. */
function stCsv(?string $cell = null, ?string $value = null): UploadedFile
{
    $book = IOFactory::load(__DIR__.'/../../Fixtures/evcs-fixture.xlsx');
    if ($cell !== null) {
        $book->getActiveSheet()->setCellValue($cell, $value);
    }
    $path = tempnam(sys_get_temp_dir(), 'st');
    (new Csv($book))->save($path);

    return new UploadedFile($path, 'st-export.csv', 'text/csv', null, true);
}

function postStCheck(array $data): TestResponse
{
    return test()->post('/api/ops/st-check', $data, ['Authorization' => 'Bearer test-ops-token', 'Accept' => 'application/json']);
}

beforeEach(function () {
    config([
        'services.ops.ingest_token' => 'test-ops-token',
        'services.ops.github_token' => 'test-github-token',
        'services.ops.github_repo' => 'Vincent-PoC/vincent-poc',
        'app.admin_email' => 'admin@example.test',
    ]);
    $this->admin = User::factory()->owner()->create();
});

it('needs the ops token', function () {
    $this->post('/api/ops/st-check', ['status' => 'failed', 'message' => 'x'], ['Accept' => 'application/json'])->assertUnauthorized();
    config(['services.ops.ingest_token' => '']);
    postStCheck(['status' => 'failed', 'message' => 'x'])->assertServiceUnavailable();
    expect(StCheck::count())->toBe(0);
});

it('validates what CI sends', function () {
    postStCheck(['status' => 'ok'])->assertUnprocessable()->assertJsonValidationErrors('file');
    postStCheck(['status' => 'failed'])->assertUnprocessable()->assertJsonValidationErrors('message');
    postStCheck(['status' => 'maybe'])->assertUnprocessable()->assertJsonValidationErrors('status');
});

it('finds no change when ST has the live data, and leaves a pending import alone', function () {
    $live = importFixture();
    $pending = $this->actingAs($this->admin, 'sanctum')
        ->post('/api/admin/imports', ['file' => stCsv('C3', 'SOMEONE ELSE SDN BHD')], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

    postStCheck(['status' => 'ok', 'file' => stCsv(), 'run_url' => 'https://github.com/Vincent-PoC/vincent-poc/actions/runs/1'])
        ->assertCreated()
        ->assertJsonPath('data.status', 'unchanged')
        ->assertJsonPath('data.against_import_id', $live->id)
        ->assertJsonPath('data.licences.added', 0)
        ->assertJsonPath('data.licences.removed', 0)
        ->assertJsonPath('data.licences.changed', 0)
        ->assertJsonPath('data.can_review', false);

    // The comparison was rolled back: the admin's pending import is still there, and nothing else.
    expect(ImportBatch::find($pending)->status)->toBe(ImportBatch::STATUS_PENDING)
        ->and(ImportBatch::count())->toBe(2)
        ->and(StCheck::sole()->content)->toBeNull();
    $this->getJson('/api/stats/overview')->assertJsonPath('meta.import_id', $live->id);
});

it('keeps the data of a check that found changes, for the admin to review', function () {
    $live = importFixture();

    postStCheck(['status' => 'ok', 'file' => stCsv('C3', 'SOMEONE ELSE SDN BHD')])
        ->assertCreated()
        ->assertJsonPath('data.status', 'changed')
        ->assertJsonPath('data.licences.changed', 1)
        ->assertJsonPath('data.can_review', true);
    expect(ImportBatch::count())->toBe(1);

    $check = StCheck::sole();
    $this->actingAs($this->admin, 'sanctum')->getJson('/api/admin/st-check')->assertOk()
        ->assertJsonPath('data.can_run', true)
        ->assertJsonPath('data.latest.id', $check->id)
        ->assertJsonPath('data.latest.stale', false)
        ->assertJsonPath('data.reviewable.id', $check->id);

    $staged = $this->actingAs($this->admin, 'sanctum')->postJson("/api/admin/st-check/{$check->id}/review")
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.comparison.licences.changed', 1)
        ->json('data');
    expect($staged['filename'])->toStartWith('st-website-')
        ->and(AuditLog::where('action', AuditAction::ImportStaged)->sole()->details['source'])->toBe("ST website check #{$check->id}");
    // Still the live import until the admin confirms it.
    $this->getJson('/api/stats/overview')->assertJsonPath('meta.import_id', $live->id);

    // Confirmed: nothing left to review, and the next check of the same data is quick and unchanged.
    $this->actingAs($this->admin, 'sanctum')->postJson("/api/admin/imports/{$staged['id']}/confirm")->assertOk();
    $this->actingAs($this->admin, 'sanctum')->getJson('/api/admin/st-check')->assertOk()
        ->assertJsonPath('data.latest.imported', true)
        ->assertJsonPath('data.latest.can_review', false)
        ->assertJsonPath('data.reviewable', null);
    postStCheck(['status' => 'ok', 'file' => stCsv('C3', 'SOMEONE ELSE SDN BHD')])->assertCreated()
        ->assertJsonPath('data.status', 'unchanged')->assertJsonPath('data.against_import_id', $staged['id']);
});

it('keeps only the newest check data, and a failure does not hide changes', function () {
    importFixture();
    postStCheck(['status' => 'ok', 'file' => stCsv('C3', 'FIRST SDN BHD')])->assertCreated();
    $second = postStCheck(['status' => 'ok', 'file' => stCsv('C3', 'SECOND SDN BHD')])->assertCreated()->json('data.id');
    Mail::fake();
    postStCheck(['status' => 'failed', 'message' => 'The table did not load'])->assertCreated();

    expect(StCheck::whereNotNull('content')->pluck('id')->all())->toBe([$second]);
    $this->actingAs($this->admin, 'sanctum')->getJson('/api/admin/st-check')->assertOk()
        ->assertJsonPath('data.latest.status', 'failed')
        ->assertJsonPath('data.reviewable.id', $second);
});

it('refuses to review a check without changes', function () {
    importFixture();
    $id = postStCheck(['status' => 'ok', 'file' => stCsv()])->assertCreated()->json('data.id');

    $this->actingAs($this->admin, 'sanctum')->postJson("/api/admin/st-check/{$id}/review")->assertConflict();
    expect(ImportBatch::count())->toBe(1);
});

it('stores a failure and emails the admin', function () {
    Mail::fake();

    postStCheck(['status' => 'failed', 'message' => 'The ST table did not load in 60 s', 'run_url' => 'https://github.com/Vincent-PoC/vincent-poc/actions/runs/9'])
        ->assertCreated()->assertJsonPath('data.status', 'failed')->assertJsonPath('data.error', 'The ST table did not load in 60 s');

    Mail::assertSent(StCheckFailedMail::class, fn (StCheckFailedMail $mail) => $mail->hasTo('admin@example.test')
        && str_contains($mail->body, 'The ST table did not load in 60 s') && str_contains($mail->body, 'actions/runs/9'));
});

it('records an unreadable file as a failure', function () {
    Mail::fake();
    $path = tempnam(sys_get_temp_dir(), 'st');
    file_put_contents($path, "not,the,register\n1,2,3\n");

    postStCheck(['status' => 'ok', 'file' => new UploadedFile($path, 'st-export.csv', 'text/csv', null, true)])
        ->assertCreated()->assertJsonPath('data.status', 'failed');
    expect(StCheck::sole()->error)->toStartWith('ST’s data could not be read');
    Mail::assertSent(StCheckFailedMail::class);
});

it('waits for a running import action', function () {
    $lock = Cache::lock('evcs-import', 60);
    $lock->get();

    postStCheck(['status' => 'ok', 'file' => stCsv()])->assertConflict();
    expect(StCheck::count())->toBe(0);
    $lock->release();
});

it('starts a check on GitHub and records it', function () {
    Http::fake([
        ST_RUNS_URL => Http::response(['workflow_runs' => [['status' => 'completed']]]),
        ST_DISPATCH_URL => Http::response(null, 204),
    ]);

    $this->actingAs($this->admin, 'sanctum')->postJson('/api/admin/st-check/run')->assertStatus(202);

    Http::assertSent(fn (HttpRequest $r) => $r->url() === ST_DISPATCH_URL && $r['inputs'] === ['requested_by' => "admin #{$this->admin->id}"]);
    expect(AuditLog::sole()->action)->toBe(AuditAction::StCheckStarted);
});

it('does not start a second check while one runs', function () {
    Http::fake([ST_RUNS_URL => Http::response(['workflow_runs' => [['status' => 'in_progress']]])]);

    $this->actingAs($this->admin, 'sanctum')->postJson('/api/admin/st-check/run')->assertConflict();
    Http::assertNotSent(fn (HttpRequest $r) => $r->url() === ST_DISPATCH_URL);
});

it('cannot start a check without the GitHub token', function () {
    config(['services.ops.github_token' => '']);
    Http::fake();

    $this->actingAs($this->admin, 'sanctum')->getJson('/api/admin/st-check')->assertOk()->assertJsonPath('data.can_run', false)->assertJsonPath('data.latest', null);
    $this->actingAs($this->admin, 'sanctum')->postJson('/api/admin/st-check/run')->assertServiceUnavailable();
    Http::assertNothingSent();
});

it('is for admins with the Data management page', function () {
    $this->getJson('/api/admin/st-check')->assertUnauthorized();
    $this->postJson('/api/admin/st-check/run')->assertUnauthorized();
    $this->postJson('/api/admin/st-check/1/review')->assertUnauthorized();

    $other = User::factory()->create(['permissions' => ['ops']]);
    $this->actingAs($other, 'sanctum')->getJson('/api/admin/st-check')->assertForbidden();
    $this->actingAs($other, 'sanctum')->postJson('/api/admin/st-check/run')->assertForbidden();
});
