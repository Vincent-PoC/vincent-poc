<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The summary CI posts after a merge to main or a nightly run
 * (scripts/ops-summary.mjs). Only the keys listed here are stored.
 */
class OpsReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the bearer token is checked by the controller
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $status = 'nullable|in:pass,fail,skip';

        $rules = [
            'source' => 'required|in:main,nightly',
            'run' => 'required|array',
            'run.id' => 'required|integer|min:1',
            'run.url' => 'required|url:https|max:255',
            'run.commit' => 'required|string|regex:/^[0-9a-f]{7,40}$/',
            'run.at' => 'required|date',
            'run.conclusion' => 'nullable|string|max:32',

            'tests' => 'nullable|array',
            'tests.coverage_pct' => 'nullable|numeric|between:0,100',

            'k6' => 'nullable|array',

            'checks' => 'nullable|array',
            'checks.trivy_pr' => $status,
            'checks.gitleaks_pr' => $status,
            'checks.trivy' => $status,
            'checks.composer_audit' => $status,
            'checks.gitleaks' => $status,
            'checks.staging_health' => $status,
            'checks.production_health' => $status,
            'gitleaks_findings' => 'nullable|integer|min:0',
        ];

        foreach (['pest', 'vitest', 'playwright'] as $suite) {
            $rules += [
                "tests.$suite" => 'nullable|array',
                "tests.$suite.tests" => "required_with:tests.$suite|integer|min:0",
                "tests.$suite.failed" => "required_with:tests.$suite|integer|min:0",
                "tests.$suite.skipped" => 'nullable|integer|min:0',
                "tests.$suite.seconds" => 'nullable|numeric|min:0',
            ];
        }

        foreach (['smoke', 'load', 'spike', 'staging_smoke'] as $test) {
            $rules += [
                "k6.$test" => 'nullable|array',
                "k6.$test.passed" => "required_with:k6.$test|boolean",
                "k6.$test.p95_ms" => 'nullable|numeric|min:0',
                "k6.$test.error_rate" => 'nullable|numeric|between:0,1',
                "k6.$test.requests" => 'nullable|integer|min:0',
                "k6.$test.max_vus" => 'nullable|integer|min:0',
            ];
        }
        $rules += [
            'k6.spike.spike_p95_ms' => 'nullable|numeric|min:0',
            'k6.spike.recovery_p95_ms' => 'nullable|numeric|min:0',
        ];

        return $rules;
    }
}
