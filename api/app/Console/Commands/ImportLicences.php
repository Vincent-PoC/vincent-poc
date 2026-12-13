<?php

namespace App\Console\Commands;

use App\Audit\Audit;
use App\Audit\AuditAction;
use App\Cleaning\IssueCode;
use App\Import\LicenceImporter;
use Illuminate\Console\Command;
use Throwable;

class ImportLicences extends Command
{
    protected $signature = 'evcs:import {path : Path to the ST licence export (.xlsx)}';

    protected $description = 'Import the EVCS licence export, apply the cleaning rules and replace the site data';

    public function handle(LicenceImporter $importer): int
    {
        $path = (string) $this->argument('path');
        if (! is_file($path)) {
            $this->error("File not found: {$path}");

            return self::FAILURE;
        }

        try {
            $batch = $importer->import($path, basename($path));
        } catch (Throwable $e) {
            $this->error('Import failed: '.$e->getMessage());

            return self::FAILURE;
        }

        Audit::record(AuditAction::ImportCommand, actor: 'command line', target: Audit::import($batch), details: Audit::importDetails($batch));
        $this->info("Import #{$batch->id}: {$batch->rows_read} rows read, {$batch->rows_imported} sites stored");

        foreach ($batch->comparison['warnings'] ?? [] as $warning) {
            $this->warn('Warning: '.$warning['message']);
        }

        $counts = $batch->issue_counts ?? [];
        $this->table(['Rule', 'Rows', 'Kind'], array_map(
            fn (IssueCode $code): array => [$code->value, $counts[$code->value] ?? 0, $code->isFixed() ? 'fixed' : 'flagged'],
            IssueCode::cases(),
        ));

        $this->info("Data Health Score: {$batch->health_score}");
        $this->line(sprintf('Peak memory: %.1f MB', memory_get_peak_usage(true) / 1048576));

        return self::SUCCESS;
    }
}
