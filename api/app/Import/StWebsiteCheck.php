<?php

namespace App\Import;

use App\Http\Controllers\Admin\ImportLock;
use App\Mail\StCheckFailedMail;
use App\Models\ImportBatch;
use App\Models\StCheck;
use App\Ops\OpsDigestMailer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use PhpOffice\PhpSpreadsheet\Reader\Exception as UnreadableWorkbook;

/**
 * The daily check of ST's website. st-check.yml fetches the licence register
 * from ST's Looker Studio report as CSV and posts it here. It is compared
 * with the live import the way an upload is, but nothing is kept: the staging
 * runs in a transaction that is rolled back, so a pending import an admin is
 * working on is never touched. Only the comparison's counts are stored, and
 * the CSV when it differs, for the admin to review (review()), which stages
 * it like an upload. A failed fetch is stored and emailed to the admin.
 */
final class StWebsiteCheck
{
    /** Checks kept; older ones are deleted. */
    public const KEEP = 60;

    public function __construct(private readonly LicenceImporter $importer) {}

    /**
     * @throws ImportBusy while another import action runs
     */
    public function record(string $csv, ?string $runUrl = null): StCheck
    {
        $hash = hash('sha256', $csv);
        $live = LicenceImporter::live();

        $lock = Cache::lock(ImportLock::KEY, 600);
        if (! $lock->get()) {
            throw new ImportBusy('Another import action was running');
        }

        $unreadable = null;
        try {
            if ($live?->file_hash !== null && hash_equals($live->file_hash, $hash)) {
                // The very file the live import was made from.
                $result = ['licences' => ['added' => 0, 'removed' => 0, 'changed' => 0], 'totals' => null];
                $rows = (int) $live->rows_read;
            } else {
                [$result, $rows] = $this->compare($csv);
            }
        } catch (InvalidSourceFile|UnreadableWorkbook $e) {
            $unreadable = $e instanceof InvalidSourceFile ? $e->getMessage() : 'not a readable CSV file';
        } finally {
            $lock->release();
        }

        if ($unreadable !== null) {
            return $this->fail("ST’s data could not be read: {$unreadable}", $runUrl);
        }

        $changed = self::differs($result);
        $check = StCheck::create([
            'status' => $changed ? StCheck::STATUS_CHANGED : StCheck::STATUS_UNCHANGED,
            'file_hash' => $hash,
            'rows' => $rows,
            'against_import_id' => $live?->id,
            'result' => $result,
            'content' => $changed ? base64_encode($csv) : null,
            'run_url' => $runUrl,
            'checked_at' => now(),
        ]);
        self::prune($check);

        return $check;
    }

    /** Stores a failed fetch and emails it to the admin when mail is set up. */
    public function fail(string $message, ?string $runUrl = null): StCheck
    {
        $check = StCheck::create([
            'status' => StCheck::STATUS_FAILED,
            'error' => mb_substr($message, 0, 1000),
            'run_url' => $runUrl,
            'checked_at' => now(),
        ]);
        self::prune($check, keepContent: true);

        $to = OpsDigestMailer::recipient();
        if (OpsDigestMailer::configured() && $to !== null) {
            $page = OpsDigestMailer::opsUrl();
            $lines = [
                'The daily check of ST’s website for a newer EVCS licence register failed ('.OpsDigestMailer::environment().').',
                '',
                $check->error,
                '',
                'The live data is unchanged. Try again with “Check ST now” on the Data management page'.($page === null ? '.' : ': '.str_replace('/admin/ops', '/admin', $page)),
            ];
            if ($runUrl !== null) {
                $lines[] = "GitHub Actions run: {$runUrl}";
            }
            Mail::to($to)->send(new StCheckFailedMail(implode("\n", $lines)));
        }

        return $check;
    }

    /**
     * Stages the CSV of a check that found changes, like an upload that
     * replaces the live data. A pending import is discarded, as an upload would.
     *
     * @throws ImportStateConflict when the check has nothing to review
     * @throws ImportBusy while another import action runs
     */
    public function review(StCheck $check): ImportBatch
    {
        if ($check->status !== StCheck::STATUS_CHANGED || $check->content === null) {
            throw new ImportStateConflict('This check has no changes to review. Check ST again for the latest data.');
        }

        $lock = Cache::lock(ImportLock::KEY, 600);
        if (! $lock->get()) {
            throw new ImportBusy('Another import action is running');
        }

        $path = (string) tempnam(sys_get_temp_dir(), 'st');
        try {
            file_put_contents($path, (string) base64_decode($check->content, true));

            return $this->importer->stage($path, 'st-website-'.$check->checked_at->format('Y-m-d').'.csv');
        } finally {
            @unlink($path);
            $lock->release();
        }
    }

    /**
     * Stages the CSV in a transaction that is rolled back, and keeps the comparison.
     *
     * @return array{0: array<string, mixed>, 1: int}
     */
    private function compare(string $csv): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'st');
        file_put_contents($path, $csv);

        DB::beginTransaction();
        try {
            $batch = $this->importer->stage($path, 'st-website.csv');
            $comparison = (array) $batch->comparison;

            return [[
                'licences' => $comparison['licences'] ?? null,
                'totals' => $comparison['totals'] ?? null,
            ], (int) $batch->rows_read];
        } finally {
            DB::rollBack();
            @unlink($path);
        }
    }

    /** @param  array<string, mixed>  $result */
    private static function differs(array $result): bool
    {
        $licences = (array) ($result['licences'] ?? []);
        if (($licences['added'] ?? 0) > 0 || ($licences['removed'] ?? 0) > 0 || ($licences['changed'] ?? 0) > 0) {
            return true;
        }
        $rows = (array) (($result['totals'] ?? [])['rows'] ?? []);

        return isset($rows['before'], $rows['after']) && $rows['before'] !== $rows['after'];
    }

    /**
     * The latest check that found changes and still has its CSV: what the admin
     * can review. A failed check after it does not hide it.
     */
    public static function reviewable(): ?StCheck
    {
        return StCheck::where('status', StCheck::STATUS_CHANGED)->whereNotNull('content')->latest('id')->first();
    }

    /** Keeps the latest checks, and the CSV only on the newest check that did not fail. */
    private static function prune(StCheck $latest, bool $keepContent = false): void
    {
        if (! $keepContent) {
            StCheck::where('id', '<', $latest->id)->whereNotNull('content')->update(['content' => null]);
        }
        $cutoff = StCheck::orderByDesc('id')->skip(self::KEEP)->value('id');
        if ($cutoff !== null) {
            StCheck::where('id', '<=', $cutoff)->delete();
        }
    }
}
