<?php

namespace App\Http\Requests;

use App\Stats\PowerBand;
use App\Stats\SiteSearch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filters shared by the Explorer list and its CSV export.
 */
class SiteFilterRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** Search in licence number, holder, address and district. Every word must match. */
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            /** Exact state, e.g. SELANGOR. */
            'state' => ['sometimes', 'nullable', 'string', 'max:64'],
            /** Exact district, e.g. PETALING JAYA. */
            'district' => ['sometimes', 'nullable', 'string', 'max:64'],
            /** Exact (merged) licence holder name. */
            'holder' => ['sometimes', 'nullable', 'string', 'max:255'],
            /** Power band key: sites with at least one charger in this band. */
            'band' => ['sometimes', 'nullable', Rule::in(array_column(PowerBand::BANDS, 'key'))],
            'sort' => ['sometimes', Rule::in(SiteSearch::SORTABLE)],
            'dir' => ['sometimes', Rule::in(['asc', 'desc'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array{q: string|null, state: string|null, district: string|null, holder: string|null, band: string|null, sort: string, dir: string}
     */
    public function filters(): array
    {
        $value = fn (string $key): ?string => ($v = trim((string) $this->validated($key))) === '' ? null : $v;

        return [
            'q' => $value('q'),
            'state' => $value('state'),
            'district' => $value('district'),
            'holder' => $value('holder'),
            'band' => $value('band'),
            'sort' => $value('sort') ?? 'source_row',
            'dir' => $value('dir') ?? 'asc',
        ];
    }
}
