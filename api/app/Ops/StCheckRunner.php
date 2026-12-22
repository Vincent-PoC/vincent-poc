<?php

namespace App\Ops;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Starts st-check.yml on GitHub Actions now (the "Check ST now" button):
 * it fetches ST's licence register and posts it to /api/ops/st-check on
 * staging and production. Off while GITHUB_ACTIONS_TOKEN is not set.
 */
final class StCheckRunner
{
    public const WORKFLOW = 'st-check.yml';

    private const UNFINISHED = ['queued', 'in_progress', 'waiting', 'requested', 'pending'];

    public static function configured(): bool
    {
        return LoadTestRunner::configured();
    }

    /**
     * @throws LoadTestUnavailable when GitHub does not answer or refuses
     * @throws LoadTestBusy when a check is queued or running
     */
    public static function start(string $requestedBy): void
    {
        $runs = (array) self::send(fn (PendingRequest $http) => $http->get(self::url('runs'), ['per_page' => 5]))->json('workflow_runs', []);
        foreach ($runs as $run) {
            if (in_array($run['status'] ?? '', self::UNFINISHED, true)) {
                throw new LoadTestBusy('A check of ST’s website is already running. Its result shows here in about 3 minutes.');
            }
        }

        self::send(fn (PendingRequest $http) => $http->post(self::url('dispatches'), [
            'ref' => 'main',
            'inputs' => ['requested_by' => $requestedBy],
        ]));
    }

    private static function url(string $path): string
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
