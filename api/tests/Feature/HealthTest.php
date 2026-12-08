<?php

use Spatie\Health\Checks\Checks\DatabaseCheck;
use Spatie\Health\Checks\Checks\UsedDiskSpaceCheck;
use Spatie\Health\Facades\Health;

/**
 * The real disk check reads the disk of whatever machine runs the tests, so the
 * tests swap it for one that reports a fixed percentage.
 */
function fakeDiskCheck(int $usedPercentage): UsedDiskSpaceCheck
{
    $check = new class($usedPercentage) extends UsedDiskSpaceCheck
    {
        public function __construct(private readonly int $fakePercentage)
        {
            parent::__construct();
        }

        protected function getDiskUsagePercentage(): int
        {
            return $this->fakePercentage;
        }
    };

    return $check->name('UsedDiskSpace');
}

it('registers the database and disk checks', function () {
    expect(Health::registeredChecks()->map->getName()->all())
        ->toBe(['Database', 'UsedDiskSpace']);
});

it('reports healthy when the database is reachable and the disk has space', function () {
    Health::clearChecks()->checks([DatabaseCheck::new(), fakeDiskCheck(40)]);

    $this->getJson('/health')
        ->assertOk()
        ->assertJsonStructure([
            'finishedAt',
            'checkResults' => [
                '*' => ['name', 'label', 'status', 'shortSummary'],
            ],
        ])
        ->assertJsonFragment(['name' => 'Database', 'status' => 'ok'])
        ->assertJsonFragment(['name' => 'UsedDiskSpace', 'status' => 'ok']);
});

it('returns 503 when the database is unreachable', function () {
    Health::clearChecks()->checks([DatabaseCheck::new(), fakeDiskCheck(40)]);
    config([
        'database.connections.broken' => [
            'driver' => 'pgsql',
            'host' => '127.0.0.1',
            'port' => 1,
            'database' => 'none',
            'username' => 'none',
            'password' => 'none',
        ],
        'database.default' => 'broken',
    ]);

    $this->getJson('/health')
        ->assertStatus(503)
        ->assertJsonFragment(['name' => 'Database', 'status' => 'failed']);
});

it('returns 503 when the disk is almost full', function () {
    Health::clearChecks()->checks([DatabaseCheck::new(), fakeDiskCheck(95)]);

    $this->getJson('/health')
        ->assertStatus(503)
        ->assertJsonFragment(['name' => 'UsedDiskSpace', 'status' => 'failed']);
});

it('is public and sends no session cookie', function () {
    Health::clearChecks()->checks([DatabaseCheck::new(), fakeDiskCheck(40)]);

    $response = $this->getJson('/health')->assertOk();

    expect($response->headers->getCookies())->toBeEmpty();
});
