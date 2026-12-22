<?php

namespace App\Console\Commands;

use App\Import\ExcludedRows;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RestoreExcludedRows extends Command
{
    protected $signature = 'evcs:restore-excluded-rows {--all : Every kept import, not only the live and pending one}';

    protected $description = 'Read rows an admin left out again from the kept Excel file, so "Original data" counts them';

    public function handle(): int
    {
        $result = DB::transaction(fn (): array => ExcludedRows::restoreMissing((bool) $this->option('all')));
        $this->info("Restored {$result['restored']} left-out rows; {$result['skipped']} could not be matched to the kept file.");

        return self::SUCCESS;
    }
}
