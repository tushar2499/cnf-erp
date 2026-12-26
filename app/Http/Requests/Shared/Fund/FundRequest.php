<?php

namespace App\Http\Requests\Shared\Fund;

use App\Models\Accounting\AccFund;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Permission check of the shared fund screen. The company comes from the panel's controller, never from input.
 */
abstract class FundRequest extends FormRequest
{
    abstract protected function ability(): string;

    public function companySlug(): string
    {
        return $this->route()->getControllerClass()::COMPANY_SLUG;
    }

    public function authorize(): bool
    {
        $permission = AccFund::PANELS[$this->companySlug()]['permission'];

        return $this->user() && (! $permission || $this->user()->hasPermission($permission.'.'.$this->ability()));
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to '.($this->ability() === 'list' ? 'view' : $this->ability()).' accounts.');
    }

    /**
     * A fund of another company does not exist for this panel.
     */
    protected function ownFund(): ?AccFund
    {
        $fund = $this->route('fund');
        if ($fund) {
            abort_unless(AccFund::forSlug($this->companySlug())->whereKey($fund->id)->exists(), 404);
        }

        return $fund;
    }
}
