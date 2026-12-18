<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

// `?view=st` counts every row of the export, as the Energy Commission's own
// report does; `cleaned` (the default) leaves out the exact duplicates.
beforeEach(function () {
    $this->batch = importFixture();
    $this->duplicates = $this->getJson('/api/data-quality')->json('data.reconciliation.duplicates');
    expect($this->duplicates['rows'])->toBeGreaterThan(0);
});

it('counts the exact duplicates again with view=st', function () {
    $cleaned = $this->getJson('/api/stats/overview')->assertOk()->assertJsonPath('meta.view', 'cleaned')->json('data');
    $st = $this->getJson('/api/stats/overview?view=st')->assertOk()->assertJsonPath('meta.view', 'st')->json('data');

    expect($st['sites'])->toBe($this->batch->rows_read)
        ->and($st['sites'])->toBe($cleaned['sites'] + $this->duplicates['rows'])
        ->and($st['units_ac'])->toBe($cleaned['units_ac'] + $this->duplicates['units_ac'])
        ->and($st['units_dc'])->toBe($cleaned['units_dc'] + $this->duplicates['units_dc'])
        // Original (st) counts each row as a licence; cleaned counts distinct licence numbers.
        ->and($st['licences'])->toBe($st['sites'])
        ->and($cleaned['licences'])->toBeLessThan($cleaned['sites']);

    $this->getJson('/api/stats/overview?view=cleaned')->assertJsonPath('data', $cleaned);
});

it('counts licences by row in view=st on every endpoint', function () {
    $sites = $this->getJson('/api/stats/overview?view=st')->json('data.sites');

    expect(collect($this->getJson('/api/stats/states?view=st')->json('data'))->sum('licences'))->toBe($sites)
        ->and($this->getJson('/api/stats/breakdown?by=state&measure=licences&view=st')->json('data.total'))->toEqual($sites);
});

it('gives the same totals on every stats endpoint in a view', function (string $view) {
    $units = $this->getJson("/api/stats/overview?view={$view}")->json('data.units');

    expect(collect($this->getJson("/api/stats/states?view={$view}")->json('data'))->sum('units'))->toBe($units)
        ->and($this->getJson("/api/stats/breakdown?by=state&measure=units&view={$view}")->json('data.total'))->toEqual($units)
        ->and((int) $this->getJson("/api/stats/operators?limit=5&view={$view}")->json('data.total'))->toBe($units);
    $this->getJson("/api/stats/power-bands?view={$view}")->assertOk()->assertJsonPath('meta.view', $view);
    $this->getJson("/api/stats/trend?view={$view}")->assertOk()->assertJsonPath('meta.view', $view);
})->with(['st', 'cleaned']);

it('lists each duplicate row under its own row number, flagged', function () {
    $cleaned = $this->getJson('/api/sites?per_page=100')->assertOk()->json('meta.total');
    $response = $this->getJson('/api/sites?per_page=100&view=st')->assertOk()->assertJsonPath('meta.view', 'st');

    expect($response->json('meta.total'))->toBe($cleaned + $this->duplicates['rows']);
    $rows = collect($response->json('data'));
    $copies = $rows->filter(fn (array $r): bool => in_array('exact_duplicate', $r['flags'], true));
    expect($copies)->toHaveCount($this->duplicates['rows'])
        ->and($rows->pluck('id')->unique())->toHaveCount($rows->count())
        ->and($rows->pluck('source_row')->unique())->toHaveCount($rows->count());

    // Counted as CSV records: an address may hold a line break.
    $lines = function (string $query): int {
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $this->get("/api/sites/export{$query}")->assertOk()->streamedContent());
        rewind($stream);
        $records = 0;
        while (fgetcsv($stream, escape: '') !== false) {
            $records++;
        }

        return $records;
    };
    expect($lines('?view=st') - $lines(''))->toBe($this->duplicates['rows']);
});

it('refuses an unknown view', function (string $path) {
    $this->getJson("{$path}?view=raw")->assertUnprocessable()->assertJsonValidationErrors('view');
})->with(['/api/stats/overview', '/api/stats/breakdown', '/api/sites', '/api/sites/export']);

it('answers Ask questions from the chosen view, cached apart', function () {
    config(['services.ai.key' => 'test-key', 'services.ai.base_url' => 'https://ai.test/v1', 'services.ai.model' => 'test-model', 'services.ai.daily_limit' => 10]);
    Http::fake(['https://ai.test/v1/chat/completions' => Http::sequence()
        ->push(['choices' => [['message' => ['role' => 'assistant', 'content' => null, 'tool_calls' => [['id' => 'c1', 'type' => 'function', 'function' => ['name' => 'get_overview', 'arguments' => '{}']]]]]]])
        ->push(['choices' => [['message' => ['role' => 'assistant', 'content' => 'Cleaned.']]]])
        ->push(['choices' => [['message' => ['role' => 'assistant', 'content' => null, 'tool_calls' => [['id' => 'c1', 'type' => 'function', 'function' => ['name' => 'get_overview', 'arguments' => '{}']]]]]]])
        ->push(['choices' => [['message' => ['role' => 'assistant', 'content' => 'As ST.']]]])]);

    $cleaned = $this->postJson('/api/ask', ['question' => 'How many units?'])->assertOk();
    $st = $this->postJson('/api/ask', ['question' => 'How many units?', 'view' => 'st'])->assertOk()
        ->assertJsonPath('data.cached', false)
        ->assertJsonPath('meta.view', 'st');

    expect($st->json('data.queries.0.result.kpis.units'))
        ->toBe($cleaned->json('data.queries.0.result.kpis.units') + $this->duplicates['units_ac'] + $this->duplicates['units_dc']);
});
