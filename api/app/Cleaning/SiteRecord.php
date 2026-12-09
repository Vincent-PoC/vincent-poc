<?php

namespace App\Cleaning;

/**
 * One spreadsheet row on its way through the cleaning rules. $raw keeps the
 * source values (English keys, see App\Import\SourceColumns); the public
 * properties hold the cleaned values that rules read and update.
 */
final class SiteRecord
{
    public string $licenceNo;

    public string $holderName;

    public string $district;

    public string $validity;

    public ?string $validFrom = null;

    public ?string $validTo = null;

    public bool $specParsed = false;

    public ?float $specKw = null;

    /** @var list<array{type: 'AC'|'DC', kw: float, units: int}> */
    public array $chargers = [];

    /** Set by ExactDuplicateRule: the row is reported but not stored. */
    public bool $excluded = false;

    /**
     * @param  array<string, string>  $raw
     */
    public function __construct(
        public readonly int $sourceRow,
        public readonly array $raw,
    ) {
        $this->licenceNo = $raw['licence_no'] ?? '';
        $this->holderName = $raw['holder_name'] ?? '';
        $this->district = $raw['district'] ?? '';
        $this->validity = $raw['validity'] ?? '';
    }

    public function int(string $key): int
    {
        return (int) round((float) ($this->raw[$key] ?? 0));
    }

    public function float(string $key): float
    {
        return (float) ($this->raw[$key] ?? 0);
    }
}
