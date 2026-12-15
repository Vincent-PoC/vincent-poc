<?php

use App\Models\ImportBatch;
use App\Models\ImportIssue;
use App\Models\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

uses(RefreshDatabase::class);

const FIXTURE = __DIR__.'/../../Fixtures/evcs-fixture.xlsx';

it('imports the fixture and counts every cleaning rule', function () {
    $this->artisan('evcs:import', ['path' => FIXTURE])
        ->expectsOutputToContain('16 rows read, 15 sites stored')
        ->assertSuccessful();

    $batch = ImportBatch::sole();
    expect($batch->status)->toBe('completed')
        ->and($batch->rows_read)->toBe(16)
        ->and($batch->rows_imported)->toBe(15)
        ->and($batch->issue_counts)->toEqual([
            'duplicate_licence' => 2,
            'exact_duplicate' => 1,
            'spec_unparsed' => 2,
            'kw_mismatch' => 1,
            'validity_format_fixed' => 2,
            'date_invalid' => 2,
            'licence_prefix_fixed' => 2,
            'name_alias_applied' => 1,
            'manual_fix' => 0,
            'row_excluded' => 0,
            'row_added' => 0,
        ])
        // Rows 3, 4, 5, 6, 7, 8, 11, 12 carry a flagged issue: (16 - 8) / 16.
        ->and($batch->health_score)->toBe('50.0');
});

it('stores the cleaned values the KPIs are computed from', function () {
    $this->artisan('evcs:import', ['path' => FIXTURE])->assertSuccessful();

    // sites = rows after exact duplicates; licences = distinct normalised numbers.
    expect(Site::count())->toBe(15)
        ->and(Site::distinct()->count('licence_no'))->toBe(14)
        ->and((int) Site::sum(DB::raw('units_ac + units_dc')))->toBe(29)
        ->and((float) Site::sum('capacity_kw'))->toBe(1229.0);

    $bySourceRow = Site::all()->keyBy('source_row');
    expect($bySourceRow[13]->licence_no)->toBe('LA 12/1/16/10 (D-EVCS)')
        ->and($bySourceRow[15]->holder_name)->toBe('EV CONNECTION SDN BHD')
        ->and($bySourceRow[15]->district)->toBe('BATU FERRINGHI')
        ->and($bySourceRow[9]->valid_from?->toDateString())->toBe('2025-07-02')
        ->and($bySourceRow[11]->valid_from)->toBeNull()
        ->and($bySourceRow[6]->spec_parsed)->toBeFalse()
        ->and($bySourceRow[16]->chargers)->toEqual([
            ['type' => 'DC', 'kw' => 60.0, 'units' => 1],
            ['type' => 'AC', 'kw' => 11.0, 'units' => 2],
        ])
        ->and($bySourceRow[17]->licence_no)->toBe('ST(IP/JPE/L)12/1/16/1234')
        ->and($bySourceRow)->not->toHaveKey(3);

    expect(ImportIssue::where('code', 'exact_duplicate')->sole()->source_row)->toBe(3);
});

it('replaces the previous import', function () {
    $this->artisan('evcs:import', ['path' => FIXTURE])->assertSuccessful();
    $this->artisan('evcs:import', ['path' => FIXTURE])->assertSuccessful();

    $latest = ImportBatch::latest('id')->first();
    expect(ImportBatch::count())->toBe(2)
        ->and(Site::count())->toBe(15)
        ->and(Site::distinct()->pluck('import_id')->all())->toBe([$latest->id])
        // Issue history of the first import is kept.
        ->and(ImportIssue::distinct()->count('import_id'))->toBe(2);
});

it('fails without touching the current data when a column is missing', function () {
    $this->artisan('evcs:import', ['path' => FIXTURE])->assertSuccessful();

    $path = tempnam(sys_get_temp_dir(), 'evcs').'.xlsx';
    $sheet = (new Spreadsheet)->getActiveSheet();
    $sheet->fromArray([['BIL.', 'NO. LESEN'], ['1', 'LA 1/1/1/1 (D-EVCS)']]);
    (new Xlsx($sheet->getParent()))->save($path);

    $this->artisan('evcs:import', ['path' => $path])
        ->expectsOutputToContain('Missing column(s)')
        ->assertFailed();

    $failed = ImportBatch::latest('id')->first();
    expect($failed->status)->toBe('failed')
        ->and($failed->error)->toContain('NEGERI')
        ->and(Site::count())->toBe(15)
        ->and(Site::distinct()->pluck('import_id')->all())->toBe([ImportBatch::oldest('id')->first()->id]);

    unlink($path);
});

it('fails when the file does not exist', function () {
    $this->artisan('evcs:import', ['path' => '/nope/missing.xlsx'])
        ->expectsOutputToContain('File not found')
        ->assertFailed();

    expect(ImportBatch::count())->toBe(0);
});
