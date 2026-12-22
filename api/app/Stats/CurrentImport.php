<?php

namespace App\Stats;

use App\Models\ImportBatch;
use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * The latest completed import, which the sites table holds, plus a cache keyed
 * by its id: a new import changes every key, so nothing has to be invalidated.
 *
 * The import itself is cached too, so a request answered from the cache does
 * not touch the database at all (opening a Postgres connection costs more CPU
 * than the rest of such a request). LicenceImporter calls forget() once an
 * import is committed. Not a singleton: each instance reads it once, so a new
 * import is seen by the next request even in a long-running process.
 */
final class CurrentImport
{
    /** Not in the data: outside the Energy Commission's (ST) jurisdiction. */
    public const STATES_NOT_COVERED = ['SABAH', 'SARAWAK'];

    private const CACHE_TTL_SECONDS = 3600;

    /** Raise when a statistic is computed differently, so a deploy does not serve the old cached figures. */
    private const CACHE_VERSION = 3;

    private const CURRENT_KEY = 'current-import';

    private ?ImportBatch $import = null;

    public function __construct(private readonly StatsView $view) {}

    private bool $loaded = false;

    public function batch(): ?ImportBatch
    {
        if (! $this->loaded) {
            // Cached as plain attributes: the cache does not unserialize objects
            // (cache.serializable_classes). null (no import yet) is not cached,
            // so the first import is seen at once.
            $attributes = Cache::remember(
                self::CURRENT_KEY,
                self::CACHE_TTL_SECONDS,
                fn (): ?array => ImportBatch::where('status', ImportBatch::STATUS_COMPLETED)->latest('id')->first()?->getAttributes(),
            );
            $this->import = is_array($attributes) ? (new ImportBatch)->newFromBuilder($attributes) : null;
            $this->loaded = true;
        }

        return $this->import;
    }

    /** Called after an import is committed: the next request looks it up again. */
    public static function forget(): void
    {
        Cache::forget(self::CURRENT_KEY);
    }

    /**
     * @return array{import_id: int|null, imported_at: string|null, states_not_covered: list<string>, view: string}
     */
    public function meta(): array
    {
        $batch = $this->batch();

        return [
            'import_id' => $batch?->id,
            'imported_at' => $batch?->finished_at?->toIso8601String(),
            'states_not_covered' => self::STATES_NOT_COVERED,
            // Which rows were counted: st (as ST's report) or cleaned (App\Stats\StatsView).
            'view' => $this->view->view,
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

        return Cache::remember('stats:v'.self::CACHE_VERSION.":{$importId}:{$this->view->view}:{$key}", self::CACHE_TTL_SECONDS, $compute);
    }
}
