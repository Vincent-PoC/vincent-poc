<?php

use App\Models\ImportBatch;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Csv;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

uses(RefreshDatabase::class);

function fixtureUpload(string $name = 'EVCS_Full_Data_Export.xlsx'): UploadedFile
{
    return new UploadedFile(__DIR__.'/../../Fixtures/evcs-fixture.xlsx', $name, null, null, true);
}

/** The fixture workbook saved as CSV, as a spreadsheet would export it. */
function fixtureCsv(string $delimiter = ',', bool $bom = true): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'csv');
    $writer = new Csv(IOFactory::load(__DIR__.'/../../Fixtures/evcs-fixture.xlsx'));
    $writer->setDelimiter($delimiter)->setUseBOM($bom)->save($path);

    return new UploadedFile($path, 'EVCS_Full_Data_Export.csv', null, null, true);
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

it('stages a CSV export exactly like the workbook', function (string $delimiter, bool $bom) {
    $this->actingAs($this->admin, 'sanctum');
    $workbook = $this->post('/api/admin/imports', ['file' => fixtureUpload()], ['Accept' => 'application/json'])->assertCreated()->json('data');

    $csv = $this->post('/api/admin/imports', ['file' => fixtureCsv($delimiter, $bom)], ['Accept' => 'application/json'])->assertCreated()->json('data');

    expect($csv['filename'])->toBe('EVCS_Full_Data_Export.csv')
        ->and($csv['status'])->toBe('pending')
        ->and(array_intersect_key($csv, array_flip(['rows_read', 'rows_imported', 'health_score', 'issue_counts'])))
        ->toBe(array_intersect_key($workbook, array_flip(['rows_read', 'rows_imported', 'health_score', 'issue_counts'])));

    $this->postJson("/api/admin/imports/{$csv['id']}/confirm")->assertOk();
    $this->getJson('/api/stats/overview')->assertJsonPath('meta.import_id', $csv['id'])->assertJsonPath('data.sites', 15);

    // The kept file downloads as CSV.
    $download = $this->get("/api/admin/imports/{$csv['id']}/file")->assertOk();
    expect($download->headers->get('Content-Type'))->toStartWith('text/csv')
        ->and($download->headers->get('Content-Disposition'))->toContain('EVCS_Full_Data_Export.csv');
})->with([
    'comma, BOM' => [',', true],
    'semicolon, no BOM' => [';', false],
]);

it('reports a CSV without the ST columns and keeps the current data', function () {
    $this->actingAs($this->admin, 'sanctum');

    $this->post('/api/admin/imports', ['file' => UploadedFile::fake()->createWithContent('sites.csv', "a,b\n1,2\n")], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('file');

    expect(ImportBatch::sole()->status)->toBe(ImportBatch::STATUS_FAILED);
});

it('rejects files that are not xlsx or csv', function (UploadedFile $file) {
    $this->actingAs($this->admin, 'sanctum');

    $this->post('/api/admin/imports', ['file' => $file], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('file');

    expect(ImportBatch::count())->toBe(0);
})->with([
    'pdf' => fn () => UploadedFile::fake()->create('sites.pdf', 10, 'application/pdf'),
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
