<?php

namespace App\Ops;

use Carbon\CarbonImmutable;

/**
 * The digest as Markdown: the body of the email, and the file the Ops page
 * downloads. Times are Malaysia time.
 */
class OpsDigestMarkdown
{
    private const TIMEZONE = 'Asia/Kuala_Lumpur';

    /** @param  array<string, mixed>  $digest */
    public static function render(array $digest, string $environment): string
    {
        $title = $digest['period'] === 'daily' ? 'Daily operations report' : 'Weekly operations report';
        $lines = [
            "# {$title}",
            '',
            'EVCS Licensees, '.$environment.'. '.self::time($digest['from']).' to '.self::time($digest['to']).' (MYT).',
            '',
        ];

        if ($digest['status'] === 'ok') {
            $lines[] = '**All clear.** Every check passed.';
        } else {
            $lines[] = '**Needs attention:**';
            $lines[] = '';
            foreach ($digest['attention'] as $item) {
                $lines[] = "- {$item}";
            }
        }

        $runs = $digest['runs'];
        $lines[] = '';
        $lines[] = '## CI runs';
        $lines[] = '';
        $lines[] = "{$runs['main']} merges to main, {$runs['nightly']} nightly runs.";

        $tests = $digest['tests'];
        $lines[] = '';
        $lines[] = '## Tests (last merge to main)';
        $lines[] = '';
        if ($tests === null) {
            $lines[] = 'No test results reported yet.';
        } else {
            $coverage = $tests['coverage_pct'] === null ? '' : sprintf(' API coverage %.1f %%.', $tests['coverage_pct']);
            $lines[] = sprintf('%s tests, %s failed, at %s (commit %s).%s', number_format($tests['tests']), number_format($tests['failed']), self::time($tests['at']), $tests['commit'], $coverage);
        }

        $perf = $digest['performance'];
        $lines[] = '';
        $lines[] = '## Performance (nightly k6)';
        $lines[] = '';
        if ($perf['nightly_runs'] === 0) {
            $lines[] = 'No nightly load test in this period.';
        } else {
            $p95 = $perf['load_p95_ms'];
            $lines[] = sprintf('- Load p95: %s at the last run (lowest %s, highest %s)', self::ms($p95['last']), self::ms($p95['min']), self::ms($p95['max']));
            $lines[] = '- Highest load error rate: '.($perf['load_error_rate_max'] === null ? '—' : sprintf('%.2f %%', $perf['load_error_rate_max'] * 100));
            $lines[] = '- Highest spike p95 at the peak: '.self::ms($perf['spike_p95_ms_max']);
            $lines[] = sprintf('- Runs that missed a threshold: %d of %d', $perf['k6_failed'], $perf['nightly_runs']);
            $lines[] = '';
            $lines[] = 'Targets: p95 under 500 ms, errors under 1 %.';
        }

        $lines[] = '';
        $lines[] = '## Security scans and health';
        $lines[] = '';
        foreach ($digest['checks'] as $check) {
            $last = match ($check['last']) {
                'pass' => 'Passed',
                'fail' => '**Failed**',
                default => 'Not run',
            };
            $lines[] = $check['runs'] === 0
                ? "- {$check['name']}: {$last}"
                : "- {$check['name']}: {$last} (failed {$check['failed']} of {$check['runs']} runs)";
        }

        $data = $digest['data'];
        $lines[] = '';
        $lines[] = '## Data';
        $lines[] = '';
        $live = $data['live_import'];
        $lines[] = $live === null
            ? 'No import is live.'
            : sprintf('Live: import #%d (%s), %s sites, health score %s, since %s.', $live['id'], $live['filename'], number_format($live['rows_imported']), $live['health_score'] === null ? '—' : number_format($live['health_score'], 1), $live['confirmed_at'] === null ? '—' : self::time($live['confirmed_at']));
        $lines[] = sprintf('In this period: %d uploaded, %d rejected, %d confirmed, %d discarded, %d rolled back.', $data['uploaded'], $data['rejected'], $data['confirmed'], $data['discarded'], $data['rolled_back']);

        $admin = $digest['admin'];
        $lines[] = '';
        $lines[] = '## Admin';
        $lines[] = '';
        $lines[] = "{$admin['logins']} logins, {$admin['failed_logins']} failed logins.";

        return implode("\n", $lines)."\n";
    }

    private static function time(string $iso): string
    {
        return CarbonImmutable::parse($iso)->setTimezone(self::TIMEZONE)->format('j M Y, H:i');
    }

    private static function ms(?float $value): string
    {
        return $value === null ? '—' : number_format($value).' ms';
    }
}
