<?php

namespace App\Ops;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Starts the nightly workflow (load and spike tests, scans, health checks) on
 * GitHub Actions with the VUs an admin chose on the Ops page, and lists the
 * runs started that way. Its results reach the Ops page like any nightly's,
 * through ops-report.yml. Off while GITHUB_ACTIONS_TOKEN is not set.
 */
final class LoadTestRunner
{
    public const WORKFLOW = 'nightly.yml';

    public const MIN_VUS = 10;

    /** The 2-vCPU runner of a private repo tops out at about 143 req/s; 200 VUs need about 240. */
    public const MAX_VUS = 200;

    public const DEFAULTS = ['load_vus' => 80, 'spike_vus' => 120];

    /** Run states GitHub reports before a run has finished. */
    private const UNFINISHED = ['queued', 'in_progress', 'waiting', 'requested', 'pending'];

    public static function configured(): bool
    {
        return (string) config('services.ops.github_token') !== '';
    }

    /**
     * The latest nightly runs, newest first.
     *
     * @return list<array{id: int, event: string, status: string, conclusion: string|null, title: string, url: string, created_at: string}>
     *
     * @throws LoadTestUnavailable when GitHub does not answer
     */
    public static function runs(int $limit = 10): array
    {
        $response = self::send(fn (PendingRequest $http) => $http->get(self::workflowUrl('runs'), ['per_page' => $limit]));

        return array_map(fn (array $run): array => [
            'id' => (int) $run['id'],
            'event' => (string) $run['event'],
            'status' => (string) $run['status'],
            'conclusion' => $run['conclusion'] ?? null,
            'title' => (string) ($run['display_title'] ?? 'Nightly'),
            'url' => (string) $run['html_url'],
            'created_at' => (string) $run['created_at'],
        ], array_values((array) $response->json('workflow_runs', [])));
    }

    /**
     * Starts the nightly on main, unless one is queued or running.
     *
     * @throws LoadTestUnavailable when GitHub does not answer or refuses
     * @throws LoadTestBusy when a nightly run has not finished
     */
    public static function start(int $loadVus, int $spikeVus, string $requestedBy): void
    {
        if (collect(self::runs())->contains(fn (array $run): bool => in_array($run['status'], self::UNFINISHED, true))) {
            throw new LoadTestBusy('A nightly run is already queued or running. Try again when it has finished.');
        }

        self::send(fn (PendingRequest $http) => $http->post(self::workflowUrl('dispatches'), [
            'ref' => 'main',
            'inputs' => [
                'load_vus' => (string) $loadVus,
                'spike_vus' => (string) $spikeVus,
                'requested_by' => $requestedBy,
            ],
        ]));
    }

    private static function workflowUrl(string $path): string
    {
        return 'https://api.github.com/repos/'.config('services.ops.github_repo').'/actions/workflows/'.self::WORKFLOW."/{$path}";
    }

    /**
     * @param  callable(PendingRequest): Response  $call
     */
    private static function send(callable $call): Response
    {
        $http = Http::withToken((string) config('services.ops.github_token'))
            ->withHeaders(['Accept' => 'application/vnd.github+json', 'X-GitHub-Api-Version' => '2022-11-28'])
            ->timeout(15);

        try {
            $response = $call($http);
        } catch (ConnectionException) {
            throw new LoadTestUnavailable('GitHub did not answer. Try again in a minute.');
        }
        if ($response->failed()) {
            throw new LoadTestUnavailable("GitHub refused the request ({$response->status()}). Check that GITHUB_ACTIONS_TOKEN can read and write Actions on the repository.");
        }

        return $response;
    }
}
