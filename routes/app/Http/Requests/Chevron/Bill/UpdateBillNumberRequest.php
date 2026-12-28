<?php

namespace App\Http\Requests\Chevron\Bill;

use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronBranch;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The form of a changed bill number (context/plans/072): 0015_PB/RPLC/CTG/2026. The branch part stays, as it follows
 * the job.
 */
class UpdateBillNumberRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('cnf.bill.edit');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $branch = preg_quote($this->branchPart(), '#');

        return ['number' => ['required', 'string', 'max:100', 'regex:#^(?!0+[_/])\d{1,9}(?:_[A-Z0-9]{1,8})?/[^/\s]+/'.$branch.'/\d{4}$#i']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['number.regex' => 'Use the form '.$this->route('bill')->bill_no.' and keep the '.$this->branchPart().' part.'];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['number' => mb_strtoupper(trim((string) $this->input('number')))]);
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to edit bills.');
    }

    private function branchPart(): string
    {
        /** @var ChevronBill $bill */
        $bill = $this->route('bill');
        $parts = explode('/', (string) $bill->bill_no);

        return count($parts) === 4
            ? $parts[2]
            : str_replace('/', '', (string) ChevronBranch::whereKey($bill->serial_branch_id)->value('code'));
    }
}
