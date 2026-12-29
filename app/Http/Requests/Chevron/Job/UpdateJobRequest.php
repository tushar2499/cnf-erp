<?php

namespace App\Http\Requests\Chevron\Job;

use App\Models\Chevron\ChevronJob;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateJobRequest extends FormRequest
{
    use ValidatesJobLines;

    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('cnf.job.edit');
    }

    public function rules(): array
    {
        $job = $this->route('job');
        $rootId = $job?->parent_job_id ?? $job?->id;
        $familyIds = ChevronJob::where('id', $rootId)
            ->orWhere('parent_job_id', $rootId)
            ->pluck('id');

        // The stored category decides, not the posted one: a job keeps its CF_ or TR_ number series.
        $transport = $job instanceof ChevronJob
            ? $job->isTransport()
            : $this->input('job_category') === ChevronJob::CATEGORY_TRANSPORT;

        return [
            'job_category'     => [
                'sometimes',
                Rule::in(ChevronJob::categories()),
                function (string $attribute, mixed $value, \Closure $fail) use ($job) {
                    if ($job instanceof ChevronJob && $value !== $job->job_category) {
                        $fail('The job category cannot be changed after the job is created.');
                    }
                },
            ],
            'job_type_id'      => ['required'],
            'supplier_id'      => ['nullable', 'integer', 'exists:chevron_suppliers,id'],
            'port_id'          => ['required'],
            'party_name'       => ['required', 'string', 'max:255'],
            'goods_name'       => [$transport ? 'nullable' : 'required', 'string', 'max:255'],
            'job_date'         => ['required', 'date'],
            'hbi_hawb_no'      => [
                $transport ? 'nullable' : 'required', 'string', 'max:255',
                Rule::unique('chevron_jobs', 'hbi_hawb_no')->where(fn ($q) => $q->whereNotIn('id', $familyIds)),
            ],
            'bl_no'            => ['nullable', 'string', 'max:255'],
            'received_amount'  => ['nullable', 'numeric', 'min:0'],
            'assessable_value' => ['nullable', 'numeric', 'min:0'],
        ] + $this->lineRules();
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to edit jobs.');
    }
}
