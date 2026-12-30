<?php

namespace App\Providers;

use App\Models\Accounting\AccFund;
use App\Models\Chevron\ChevronBranch;
use App\Models\Chevron\ChevronCustomer;
use App\Models\NasFreights\NasFreightsBranch;
use App\Models\NasFreights\NasFreightsCustomer;
use App\Observers\AccFundObserver;
use App\Observers\ChevronBranchObserver;
use App\Observers\ChevronCustomerObserver;
use App\Observers\NasFreightsBranchObserver;
use App\Observers\NasFreightsCustomerObserver;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        ChevronCustomer::observe(ChevronCustomerObserver::class);
        AccFund::observe(AccFundObserver::class);
        ChevronBranch::observe(ChevronBranchObserver::class);
        NasFreightsCustomer::observe(NasFreightsCustomerObserver::class);
        NasFreightsBranch::observe(NasFreightsBranchObserver::class);
    }
}
