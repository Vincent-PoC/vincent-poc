<?php

namespace App\Console\Commands;

use App\Import\OriginalRows;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RestoreOriginalRows extends Command
{
    protected $signature = 'evcs:restore-original-rows {--all : Every kept import, not only the live and pending one}';

    protected $description = 'Read rows an admin corrected or left out again, as exported, from the kept Excel file, for "Original data"';

    public function handle(): int
    {
        $result = DB::transaction(fn (): array => OriginalRows::restoreMissing((bool) $this->option('all')));
        $this->info("Restored {$result['restored']} rows as exported; {$result['skipped']} could not be matched to the kept file.");

        return self::SUCCESS;
    }
}
