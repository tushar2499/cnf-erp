<?php

namespace App\Http\Requests\Chevron\Job;

use App\Models\Chevron\ChevronJob;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreJobRequest extends FormRequest
{
    use ValidatesJobLines;

    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('cnf.job.create');
    }

    public function rules(): array
    {
        $transport = $this->input('job_category') === ChevronJob::CATEGORY_TRANSPORT;

        return [
            'job_category'     => ['sometimes', 'required', Rule::in(ChevronJob::categories())],
            'supplier_id'      => ['nullable', 'integer', 'exists:chevron_suppliers,id'],
            'job_type_id'      => ['required'],
            'port_id'          => ['required'],
            'party_name'       => ['required', 'string', 'max:255'],
            'goods_name'       => [$transport ? 'nullable' : 'required', 'string', 'max:255'],
            'job_date'         => ['required', 'date'],
            'hbi_hawb_no'      => [$transport ? 'nullable' : 'required', 'string', 'max:255', 'unique:chevron_jobs,hbi_hawb_no'],
            'bl_no'            => ['nullable', 'string', 'max:255'],
            'received_amount'  => ['nullable', 'numeric', 'min:0'],
            'assessable_value' => ['nullable', 'numeric', 'min:0'],
        ] + $this->lineRules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'job_category.required' => 'Choose whether this is a regular job or a transport job.',
            'job_category.in'       => 'Choose whether this is a regular job or a transport job.',
        ];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to create jobs.');
    }
}
