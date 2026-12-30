<?php

namespace App\Observers;

use App\Enums\NasFreights\CustomerBusinessTypeEnum;
use App\Models\Company;
use App\Services\Accounting\PartyLedgerService;
use Closure;
use Throwable;

/**
 * For the observers of NAS Freights, which keeps its ledgers once per business (Transport, Import, Export).
 */
trait KeepsLedgersPerBusiness
{
    public function __construct(private PartyLedgerService $ledgers) {}

    /**
     * Do the work for every business. A failure is logged and never blocks the save, nor the work for the other
     * businesses.
     *
     * @param  Closure(Company, PartyLedgerService, CustomerBusinessTypeEnum): mixed  $work
     */
    private function forEachBusiness(Closure $work): void
    {
        $this->attempt(function () use ($work) {
            $company = Company::where('slug', 'nas-freights')->first();

            foreach ($company ? CustomerBusinessTypeEnum::cases() : [] as $type) {
                $this->attempt(fn () => $work($company, $this->ledgers->forBusiness($type->value), $type));
            }
        });
    }

    private function attempt(Closure $work): void
    {
        try {
            $work();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
