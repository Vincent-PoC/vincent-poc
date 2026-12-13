<?php

use App\Models\ImportBatch;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

uses(RefreshDatabase::class);

function fixtureUpload(string $name = 'EVCS_Full_Data_Export.xlsx'): UploadedFile
{
    return new UploadedFile(__DIR__.'/../../Fixtures/evcs-fixture.xlsx', $name, null, null, true);
}

beforeEach(function () {
    $this->admin = User::factory()->create();
});

it('stages an uploaded workbook for review without changing the live data', function () {
    $this->actingAs($this->admin, 'sanctum');

    $response = $this->post('/api/admin/imports', ['file' => fixtureUpload()], ['Accept' => 'application/json'])
        ->assertCreated();

    $batch = ImportBatch::sole();
    expect($response->json('data'))->toMatchArray([
        'id' => $batch->id,
        'filename' => 'EVCS_Full_Data_Export.xlsx',
        'status' => 'pending',
        'rows_read' => 16,
        'rows_imported' => 15,
        'health_score' => 50.0,
        'error' => null,
        'confirmed_at' => null,
    ])
        ->and($response->json('data.issue_counts.exact_duplicate'))->toBe(1)
        ->and($response->json('data.comparison.against_import_id'))->toBeNull()
        ->and($response->json('data.comparison.totals.rows'))->toBe(['before' => null, 'after' => 15])
        ->and(Site::count())->toBe(0);

    // Nothing public changes until it is confirmed.
    $this->getJson('/api/stats/overview')->assertJsonPath('meta.import_id', null);

    $this->postJson("/api/admin/imports/{$batch->id}/confirm")->assertOk()->assertJsonPath('data.status', 'completed');
    $this->getJson('/api/stats/overview')->assertJsonPath('meta.import_id', $batch->id)->assertJsonPath('data.sites', 15);
});

it('rejects files that are not xlsx', function (UploadedFile $file) {
    $this->actingAs($this->admin, 'sanctum');

    $this->post('/api/admin/imports', ['file' => $file], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('file');

    expect(ImportBatch::count())->toBe(0);
})->with([
    'csv' => fn () => UploadedFile::fake()->createWithContent('sites.csv', "a,b\n1,2\n"),
    // A real file: fake uploads take their MIME type from the name.
    'renamed text' => function () {
        $path = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($path, 'not a workbook');

        return new UploadedFile($path, 'sites.xlsx', null, null, true);
    },
    'too large' => fn () => UploadedFile::fake()->create('big.xlsx', 20481, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
]);

it('requires a file', function () {
    $this->actingAs($this->admin, 'sanctum');

    $this->postJson('/api/admin/imports')->assertUnprocessable()->assertJsonValidationErrors('file');
});

it('reports a workbook without the ST columns and keeps the current data', function () {
    importFixture();
    $this->actingAs($this->admin, 'sanctum');

    $path = tempnam(sys_get_temp_dir(), 'wb').'.xlsx';
    $sheet = new Spreadsheet;
    $sheet->getActiveSheet()->fromArray([['NAME', 'STATE'], ['A', 'B']]);
    (new Xlsx($sheet))->save($path);

    $this->post('/api/admin/imports', ['file' => new UploadedFile($path, 'other.xlsx', null, null, true)], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');

    expect(ImportBatch::latest('id')->first()->status)->toBe(ImportBatch::STATUS_FAILED)
        ->and(Site::count())->toBe(15);
});

it('allows one import at a time', function () {
    $this->actingAs($this->admin, 'sanctum');
    $lock = Cache::lock('evcs-import', 600);
    $lock->get();

    $this->post('/api/admin/imports', ['file' => fixtureUpload()], ['Accept' => 'application/json'])
        ->assertStatus(409);

    $lock->release();
    expect(ImportBatch::count())->toBe(0);
});

it('lists the import history, newest first', function () {
    importFixture();
    ImportBatch::create(['filename' => 'bad.xlsx', 'status' => ImportBatch::STATUS_FAILED, 'error' => 'boom', 'started_at' => now()]);
    $this->actingAs($this->admin, 'sanctum');

    $data = $this->getJson('/api/admin/imports')->assertOk()->json('data');

    expect(array_column($data, 'status'))->toBe(['failed', 'completed'])
        ->and($data[0])->toMatchArray(['filename' => 'bad.xlsx', 'error' => 'boom', 'health_score' => null, 'finished_at' => null])
        ->and($data[1])->toHaveKeys(['id', 'filename', 'status', 'rows_read', 'rows_imported', 'issue_counts', 'health_score', 'error', 'started_at', 'finished_at', 'confirmed_at'])
        ->and($data[1])->not->toHaveKey('comparison');
});

it('is not cached by browsers', function () {
    $this->actingAs($this->admin, 'sanctum');

    expect($this->getJson('/api/admin/imports')->headers->get('Cache-Control'))->not->toContain('public');
});

it('needs the admin token to review imports', function (string $method, string $uri) {
    $this->json($method, $uri)->assertUnauthorized();
})->with([
    ['GET', '/api/admin/imports/1'],
    ['POST', '/api/admin/imports/1/confirm'],
    ['POST', '/api/admin/imports/1/discard'],
    ['POST', '/api/admin/imports/rollback'],
]);
