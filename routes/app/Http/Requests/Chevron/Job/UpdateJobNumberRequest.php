<?php

namespace App\Http\Requests\Chevron\Job;

use App\Models\Chevron\ChevronBranch;
use App\Models\Chevron\ChevronJob;
use App\Models\Chevron\ChevronJobType;
use App\Models\Chevron\ChevronJobTypeSeries;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The form of a changed job number (context/plans/072). It keeps the series of the job (CF or TR) and names the job's
 * own type and branch.
 */
class UpdateJobNumberRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('cnf.job.edit');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $parentOnly = function (string $attribute, mixed $value, Closure $fail): void {
            if ($this->route('job')->followsParentNumber()) {
                $fail('A partial job number cannot be changed. Change the parent job number.');
            }
        };

        return ['number' => ['bail', 'required', 'string', 'max:100', $parentOnly, 'regex:'.$this->pattern()]];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        /** @var ChevronJob $job */
        $job = $this->route('job');
        $series = $job->isTransport() ? 'TR' : 'CF';
        $example = $series.'_'.($job->jobType?->code ?? 'IM').($job->branch?->code ?? 'CTG').'-'.now()->year.'-'.($series === 'TR' ? ChevronBranch::transportPrefix((int) $job->branch_id, 'job_prefix').'0001' : '000001');

        return ['number.regex' => 'Use the form '.$example.'.'];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['number' => mb_strtoupper(trim((string) $this->input('number')))]);
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to edit jobs.');
    }

    private function pattern(): string
    {
        /** @var ChevronJob $job */
        $job = $this->route('job');
        // A transport job numbered before the prefix changed still starts with 20.
        [$series, $serial] = $job->isTransport()
            ? ['TR', '(?:'.ChevronJobTypeSeries::TRANSPORT_PREFIX.'|'.ChevronBranch::transportPrefix((int) $job->branch_id, 'job_prefix').')\d{4,}']
            : ['CF', '\d{6,}'];
        $types = $job->jobType?->code ? [$job->jobType->code] : ChevronJobType::pluck('code')->filter()->all();
        $types = implode('|', array_map(fn (string $code) => preg_quote($code, '/'), $types));
        $branch = $job->branch?->code ? preg_quote($job->branch->code, '/') : '[A-Z]+';

        return "/^{$series}_(?:{$types}){$branch}-\\d{4}-{$serial}$/i";
    }
}
