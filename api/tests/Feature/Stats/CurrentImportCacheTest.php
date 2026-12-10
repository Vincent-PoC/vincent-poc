<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

// CurrentImport caches the latest import; LicenceImporter clears it on success.

it('answers a cached request without querying the database', function () {
    importFixture();
    $this->getJson('/api/stats/overview')->assertOk();

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->getJson('/api/stats/overview')->assertOk();
    $this->getJson('/api/stats/overview')->assertOk();

    expect(DB::getQueryLog())->toBe([]);
});

it('serves a new import on the next request', function () {
    $first = importFixture();
    expect($this->getJson('/api/stats/overview')->json('meta.import_id'))->toBe($first->id);

    $second = importFixture();

    expect($second->id)->not->toBe($first->id)
        ->and($this->getJson('/api/stats/overview')->json('meta.import_id'))->toBe($second->id)
        ->and($this->getJson('/api/data-quality')->json('meta.import_id'))->toBe($second->id);
});

it('ignores a failed import', function () {
    $first = importFixture();
    $this->getJson('/api/stats/overview')->assertOk();

    $this->artisan('evcs:import', ['path' => __FILE__])->assertFailed();

    expect($this->getJson('/api/stats/overview')->json('meta.import_id'))->toBe($first->id);
});
