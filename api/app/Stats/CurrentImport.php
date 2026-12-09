<?php

namespace App\Stats;

use App\Models\ImportBatch;
use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * The latest completed import, which the sites table holds, plus a cache keyed
 * by its id: a new import changes every key, so nothing has to be invalidated.
 * Not a singleton: each instance looks the import up once, so a new import
 * is seen by the next request even in a long-running process.
 */
final class CurrentImport
{
    /** Not in the data: outside the Energy Commission's (ST) jurisdiction. */
    public const STATES_NOT_COVERED = ['SABAH', 'SARAWAK'];

    private const CACHE_TTL_SECONDS = 3600;

    private ?ImportBatch $import = null;

    private bool $loaded = false;

    public function batch(): ?ImportBatch
    {
        if (! $this->loaded) {
            $this->import = ImportBatch::where('status', ImportBatch::STATUS_COMPLETED)->latest('id')->first();
            $this->loaded = true;
        }

        return $this->import;
    }

    /**
     * @return array{import_id: int|null, imported_at: string|null, states_not_covered: list<string>}
     */
    public function meta(): array
    {
        $batch = $this->batch();

        return [
            'import_id' => $batch?->id,
            'imported_at' => $batch?->finished_at?->toIso8601String(),
            'states_not_covered' => self::STATES_NOT_COVERED,
        ];
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $compute
     * @return T
     */
    public function remember(string $key, Closure $compute): mixed
    {
        $importId = $this->batch()->id ?? 0;

        return Cache::remember("stats:{$importId}:{$key}", self::CACHE_TTL_SECONDS, $compute);
    }
}
