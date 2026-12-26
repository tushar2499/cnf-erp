<?php

namespace App\Http\Requests\Chevron\JobType;

use App\Models\Chevron\ChevronBranch;

/**
 * The prefix table of the job type form: series[{branch id}][job_prefix|bill_prefix]. Blank means 00.
 */
trait ValidatesSeries
{
    /**
     * @return array<string, list<string>>
     */
    protected function seriesRules(): array
    {
        return [
            'series'               => ['sometimes', 'array:'.ChevronBranch::pluck('id')->implode(',')],
            'series.*.job_prefix'  => ['nullable', 'digits:2'],
            'series.*.bill_prefix' => ['nullable', 'digits:2'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'series.*.job_prefix.digits'  => 'Enter 2 digits, or leave blank.',
            'series.*.bill_prefix.digits' => 'Enter 2 digits, or leave blank.',
        ];
    }
}
