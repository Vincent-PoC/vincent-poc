<?php

namespace App\Ops;

use App\Audit\AuditAction;
use App\Import\LicenceImporter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The daily or weekly operations report: what CI reported (tests, k6,
 * security scans, health) and what happened to the data and the admin
 * account over the last 24 hours or 7 days. Shown on the Ops page and
 * emailed to the admin. Counted in SQL over ops_reports and audit_logs.
 */
class OpsDigest
{
    public const PERIODS = ['daily' => 1, 'weekly' => 7];

    /** Checks CI reports, in the order the report lists them. */
    private const CHECKS = [
        'trivy_pr' => 'Trivy (PR)',
        'gitleaks_pr' => 'Gitleaks (PR)',
        'trivy' => 'Trivy (nightly)',
        'composer_audit' => 'composer audit (nightly)',
        'gitleaks' => 'Gitleaks (nightly)',
        'staging_health' => 'Staging /health',
        'production_health' => 'Production /health',
    ];

    /** Failed logins in the period that call for a look at the audit log. */
    private const FAILED_LOGIN_ALERT = 5;

    /** @return array<string, mixed> */
    public static function build(string $period, ?CarbonImmutable $now = null): array
    {
        if (! isset(self::PERIODS[$period])) {
            throw new InvalidArgumentException("Unknown period: {$period}");
        }
        $to = $now ?? CarbonImmutable::now();
        $from = $to->subDays(self::PERIODS[$period]);

        $runs = self::runs($from, $to);
        $checks = self::checks($from, $to);
        $performance = self::performance($from, $to);
        $tests = self::latestTests($to);
        $data = self::data($from, $to);
        $admin = self::admin($from, $to);

        $attention = [];
        $expectedNightlies = $period === 'daily' ? 1 : 5;
        if ($runs['nightly'] < $expectedNightlies) {
            $attention[] = $period === 'daily'
                ? 'No nightly run in the last 24 hours.'
                : "Only {$runs['nightly']} nightly runs in the last 7 days.";
        }
        if ($tests !== null && $tests['failed'] > 0) {
            $attention[] = "The last merge to main has {$tests['failed']} failing tests.";
        }
        if ($performance['k6_failed'] > 0) {
            $attention[] = "{$performance['k6_failed']} nightly k6 runs missed a threshold.";
        }
        foreach ($checks as $check) {
            if ($check['last'] === 'fail') {
                $attention[] = "{$check['name']} failed in its last run.";
            } elseif ($check['failed'] > 0) {
                $attention[] = "{$check['name']} failed {$check['failed']} times (passing again now).";
            }
        }
        if ($admin['failed_logins'] >= self::FAILED_LOGIN_ALERT) {
            $attention[] = "{$admin['failed_logins']} failed admin logins: check the audit log.";
        }

        return [
            'period' => $period,
            'from' => $from->toIso8601String(),
            'to' => $to->toIso8601String(),
            'status' => $attention === [] ? 'ok' : 'attention',
            'attention' => $attention,
            'runs' => $runs,
            'tests' => $tests,
            'performance' => $performance,
            'checks' => array_values($checks),
            'data' => $data,
            'admin' => $admin,
        ];
    }

    /** @return array{main: int, nightly: int} */
    private static function runs(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $row = DB::table('ops_reports')
            ->whereBetween('run_at', [$from, $to])
            ->selectRaw("count(*) filter (where source = 'main') as main, count(*) filter (where source = 'nightly') as nightly")
            ->first();

        return ['main' => (int) ($row->main ?? 0), 'nightly' => (int) ($row->nightly ?? 0)];
    }

    /** @return array<string, array{key: string, name: string, runs: int, failed: int, last: string|null}> */
    private static function checks(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $select = [];
        foreach (array_keys(self::CHECKS) as $key) {
            $select[] = "count(*) filter (where summary->'checks'->>'{$key}' in ('pass', 'fail')) as {$key}_runs";
            $select[] = "count(*) filter (where summary->'checks'->>'{$key}' = 'fail') as {$key}_failed";
            $select[] = "(array_agg(summary->'checks'->>'{$key}' order by run_at desc) filter (where summary->'checks'->>'{$key}' in ('pass', 'fail')))[1] as {$key}_last";
        }
        $row = (array) DB::table('ops_reports')->whereBetween('run_at', [$from, $to])->selectRaw(implode(', ', $select))->first();

        $checks = [];
        foreach (self::CHECKS as $key => $name) {
            $checks[$key] = [
                'key' => $key,
                'name' => $name,
                'runs' => (int) ($row["{$key}_runs"] ?? 0),
                'failed' => (int) ($row["{$key}_failed"] ?? 0),
                'last' => $row["{$key}_last"] ?? null,
            ];
        }

        return $checks;
    }

    /** @return array{nightly_runs: int, load_p95_ms: array{last: float|null, min: float|null, max: float|null}, load_error_rate_max: float|null, spike_p95_ms_max: float|null, k6_failed: int} */
    private static function performance(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $row = DB::table('ops_reports')
            ->where('source', 'nightly')
            ->whereBetween('run_at', [$from, $to])
            ->selectRaw("count(*) as runs,
                (array_agg((summary->'k6'->'load'->>'p95_ms')::float order by run_at desc) filter (where summary->'k6'->'load' is not null))[1] as load_last,
                min((summary->'k6'->'load'->>'p95_ms')::float) as load_min,
                max((summary->'k6'->'load'->>'p95_ms')::float) as load_max,
                max((summary->'k6'->'load'->>'error_rate')::float) as load_errors,
                max(coalesce(summary->'k6'->'spike'->>'spike_p95_ms', summary->'k6'->'spike'->>'p95_ms')::float) as spike_max,
                count(*) filter (where summary->'k6'->'load'->>'passed' = 'false' or summary->'k6'->'spike'->>'passed' = 'false') as k6_failed")
            ->first();

        $float = fn (mixed $value): ?float => $value === null ? null : round((float) $value, 1);

        return [
            'nightly_runs' => (int) ($row->runs ?? 0),
            'load_p95_ms' => ['last' => $float($row->load_last ?? null), 'min' => $float($row->load_min ?? null), 'max' => $float($row->load_max ?? null)],
            'load_error_rate_max' => ($row->load_errors ?? null) === null ? null : (float) $row->load_errors,
            'spike_p95_ms_max' => $float($row->spike_max ?? null),
            'k6_failed' => (int) ($row->k6_failed ?? 0),
        ];
    }

    /**
     * Tests of the last merge to main up to `$to`, wherever it falls.
     *
     * @return array{at: string, commit: string, tests: int, failed: int, coverage_pct: float|null}|null
     */
    private static function latestTests(CarbonImmutable $to): ?array
    {
        $row = DB::table('ops_reports')
            ->where('source', 'main')
            ->where('run_at', '<=', $to)
            ->orderByDesc('run_at')
            ->selectRaw("run_at, commit,
                coalesce((summary->'tests'->'pest'->>'tests')::int, 0) + coalesce((summary->'tests'->'vitest'->>'tests')::int, 0) + coalesce((summary->'tests'->'playwright'->>'tests')::int, 0) as tests,
                coalesce((summary->'tests'->'pest'->>'failed')::int, 0) + coalesce((summary->'tests'->'vitest'->>'failed')::int, 0) + coalesce((summary->'tests'->'playwright'->>'failed')::int, 0) as failed,
                (summary->'tests'->>'coverage_pct')::float as coverage_pct")
            ->first();

        if ($row === null) {
            return null;
        }

        return [
            'at' => CarbonImmutable::parse($row->run_at)->toIso8601String(),
            'commit' => substr($row->commit, 0, 7),
            'tests' => (int) $row->tests,
            'failed' => (int) $row->failed,
            'coverage_pct' => $row->coverage_pct === null ? null : (float) $row->coverage_pct,
        ];
    }

    /** @return array<string, mixed> */
    private static function data(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $live = LicenceImporter::live();
        $actions = self::actionCounts($from, $to);

        return [
            'live_import' => $live === null ? null : [
                'id' => $live->id,
                'filename' => $live->filename,
                'confirmed_at' => ($live->confirmed_at ?? $live->finished_at)?->toIso8601String(),
                'rows_imported' => (int) $live->rows_imported,
                'health_score' => $live->health_score === null ? null : (float) $live->health_score,
            ],
            'uploaded' => $actions[AuditAction::ImportStaged->value] ?? 0,
            'rejected' => $actions[AuditAction::ImportRejected->value] ?? 0,
            'confirmed' => ($actions[AuditAction::ImportConfirmed->value] ?? 0) + ($actions[AuditAction::ImportCommand->value] ?? 0),
            'discarded' => $actions[AuditAction::ImportDiscarded->value] ?? 0,
            'rolled_back' => $actions[AuditAction::ImportRolledBack->value] ?? 0,
        ];
    }

    /** @return array{logins: int, failed_logins: int} */
    private static function admin(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $actions = self::actionCounts($from, $to);

        return [
            'logins' => $actions[AuditAction::LoginSucceeded->value] ?? 0,
            'failed_logins' => $actions[AuditAction::LoginFailed->value] ?? 0,
        ];
    }

    /** @return array<string, int> */
    private static function actionCounts(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return DB::table('audit_logs')
            ->whereBetween('occurred_at', [$from, $to])
            ->groupBy('action')
            ->selectRaw('action, count(*) as n')
            ->pluck('n', 'action')
            ->map(fn (mixed $n): int => (int) $n)
            ->all();
    }
}
