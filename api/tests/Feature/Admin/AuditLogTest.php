<?php

use App\Audit\Audit;
use App\Audit\AuditAction;
use App\Models\AuditLog;
use App\Models\ImportBatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->owner()->create(['email' => 'admin@example.test', 'password' => bcrypt('right-password')]);
});

/** @return list<string> */
function actions(): array
{
    return AuditLog::orderBy('id')->get()->map(fn (AuditLog $log): string => $log->action->value)->all();
}

it('records successful and failed logins and log-outs', function () {
    $this->postJson('/api/admin/login', ['email' => 'someone@example.test', 'password' => 'guess'])->assertUnprocessable();
    $token = $this->postJson('/api/admin/login', ['email' => 'admin@example.test', 'password' => 'right-password'], ['User-Agent' => 'TestBrowser/1.0'])
        ->assertOk()->json('data.token');
    $this->postJson('/api/admin/logout', [], ['Authorization' => "Bearer {$token}"])->assertNoContent();

    [$failed, $login, $logout] = AuditLog::orderBy('id')->get();
    expect(actions())->toBe(['login.failed', 'login.succeeded', 'logout'])
        // A failed login keeps the email that was tried, never the password.
        ->and($failed->actor)->toBe('someone@example.test')
        ->and($failed->user_id)->toBeNull()
        ->and(json_encode($failed->getAttributes()))->not->toContain('guess')
        ->and($login->user_id)->toBe($this->admin->id)
        ->and($login->actor)->toBe('admin@example.test')
        ->and($login->user_agent)->toBe('TestBrowser/1.0')
        ->and($login->ip)->toBe('127.0.0.1')
        ->and($logout->user_id)->toBe($this->admin->id);
});

it('takes the client IP from the proxy header', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
        ->postJson('/api/admin/login', ['email' => 'admin@example.test', 'password' => 'right-password'], ['X-Forwarded-For' => '1.2.3.4, 203.0.113.9'])
        ->assertOk();

    // The proxy appends the address it saw; a spoofed entry before it is ignored.
    expect(AuditLog::sole()->ip)->toBe('203.0.113.9');
});

it('records every import action with its import', function () {
    importFixture();
    $this->actingAs($this->admin, 'sanctum');
    $upload = fn (string $file, string $name) => $this->post('/api/admin/imports', [
        'file' => new UploadedFile(__DIR__."/../../Fixtures/{$file}", $name, null, null, true),
    ], ['Accept' => 'application/json']);

    $upload('evcs-fixture.xlsx', 'same.xlsx')->assertUnprocessable();
    $first = $upload('evcs-fixture-next.xlsx', 'next.xlsx')->assertCreated()->json('data.id');
    $this->postJson("/api/admin/imports/{$first}/discard")->assertOk();
    $second = $upload('evcs-fixture-next.xlsx', 'next.xlsx')->assertCreated()->json('data.id');
    $this->postJson("/api/admin/imports/{$second}/confirm")->assertOk();
    $this->postJson('/api/admin/imports/rollback')->assertOk();

    expect(actions())->toBe([
        'import.command', 'import.rejected', 'import.staged', 'import.discarded', 'import.staged', 'import.confirmed', 'import.rolled_back',
    ]);

    $logs = AuditLog::orderBy('id')->get();
    expect($logs[0]->actor)->toBe('command line')
        ->and($logs[1]->details)->toMatchArray(['filename' => 'same.xlsx'])
        ->and($logs[1]->details['reason'])->toContain('identical to the live import')
        ->and($logs[2]->target)->toBe("import #{$first}")
        ->and($logs[2]->details)->toMatchArray(['filename' => 'next.xlsx', 'rows_read' => 15, 'rows_imported' => 14])
        ->and($logs[2]->details['warnings'])->toBeGreaterThan(0)
        ->and($logs[5]->target)->toBe("import #{$second}")
        ->and($logs[5]->user_id)->toBe($this->admin->id)
        ->and($logs[6]->details)->toMatchArray(['from_import' => $second, 'to_import' => ImportBatch::min('id')]);
});

it('records a workbook that is not an ST export', function () {
    $this->actingAs($this->admin, 'sanctum');
    $path = tempnam(sys_get_temp_dir(), 'wb').'.xlsx';
    $book = new Spreadsheet;
    $book->getActiveSheet()->fromArray([['NAME', 'STATE'], ['A', 'B']]);
    (new Xlsx($book))->save($path);

    $this->post('/api/admin/imports', ['file' => new UploadedFile($path, 'other.xlsx', null, null, true)], ['Accept' => 'application/json'])
        ->assertUnprocessable();

    $log = AuditLog::sole();
    expect($log->action)->toBe(AuditAction::ImportRejected)
        ->and($log->details['filename'])->toBe('other.xlsx')
        ->and($log->details['reason'])->toContain('Missing column');
});

it('lists the log newest first, filtered by action', function () {
    $this->postJson('/api/admin/login', ['email' => 'nobody@example.test', 'password' => 'x'])->assertUnprocessable();
    $this->actingAs($this->admin, 'sanctum');
    Audit::record(AuditAction::Logout, $this->admin);

    $response = $this->getJson('/api/admin/audit-logs')->assertOk();
    expect(array_column($response->json('data'), 'action'))->toBe(['logout', 'login.failed'])
        ->and($response->json('data.0'))->toHaveKeys(['id', 'occurred_at', 'action', 'actor', 'target', 'details', 'ip', 'user_agent'])
        ->and($response->json('meta'))->toMatchArray(['page' => 1, 'per_page' => 50, 'total' => 2, 'last_page' => 1])
        ->and($response->json('meta.actions'))->toContain('import.confirmed');

    $this->getJson('/api/admin/audit-logs?action=login.failed')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.actor', 'nobody@example.test');
    $this->getJson('/api/admin/audit-logs?action=deleted.everything')->assertUnprocessable()->assertJsonValidationErrors('action');
});

it('exports the log as CSV, filtered by action, and records the export', function () {
    $this->postJson('/api/admin/login', ['email' => '=cmd@example.test', 'password' => 'x'])->assertUnprocessable();
    $this->actingAs($this->admin, 'sanctum');
    Audit::record(AuditAction::ImportRowEdited, $this->admin, target: 'import #3', details: ['source_row' => 7, 'changes' => ['state' => ['from' => 'Johor', 'to' => 'JOHOR']]]);

    $response = $this->get('/api/admin/audit-logs/export')->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    expect($response->headers->get('Content-Disposition'))->toContain('evcs-audit-log-');

    $lines = explode("\n", trim(substr($response->streamedContent(), 3)));
    expect($lines[0])->toBe('occurred_at,action,actor,target,details,ip,user_agent')
        ->and($lines)->toHaveCount(4) // header, the export itself, the edit, the failed login
        ->and($lines[1])->toContain('audit.exported')
        ->and($lines[2])->toContain('import.row_edited,admin@example.test,"import #3","{""changes"":{""state"":{""to"":""JOHOR"",""from"":""Johor""}},""source_row"":7}"') // jsonb orders the keys
        ->and($lines[3])->toContain("login.failed,'=cmd@example.test"); // a formula is defused

    $filtered = $this->get('/api/admin/audit-logs/export?action=login.failed')->assertOk()->streamedContent();
    expect(explode("\n", trim($filtered)))->toHaveCount(2)
        ->and(AuditLog::where('action', 'audit.exported')->latest('id')->first()->details)->toBe(['action' => 'login.failed']);

    $this->get('/api/admin/audit-logs/export?action=nope', ['Accept' => 'application/json'])->assertUnprocessable();
});

it('needs the admin token to read the log', function () {
    $this->getJson('/api/admin/audit-logs')->assertUnauthorized();
    $this->getJson('/api/admin/audit-logs/export')->assertUnauthorized();
});

it('cannot change or delete an entry', function () {
    $log = Audit::record(AuditAction::Logout, $this->admin);

    expect(fn () => $log->update(['actor' => 'someone else']))->toThrow(LogicException::class)
        ->and(fn () => $log->delete())->toThrow(LogicException::class)
        ->and(AuditLog::sole()->actor)->toBe('admin@example.test');
});

it('keeps entries for a year', function () {
    DB::table('audit_logs')->insert([
        ['occurred_at' => now()->subDays(Audit::KEEP_DAYS + 1), 'action' => 'logout'],
        ['occurred_at' => now()->subDays(Audit::KEEP_DAYS - 1), 'action' => 'logout'],
    ]);

    Audit::record(AuditAction::Logout, $this->admin);

    expect(AuditLog::count())->toBe(2);
});
