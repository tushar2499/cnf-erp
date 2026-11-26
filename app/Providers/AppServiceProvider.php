<?php

namespace App\Providers;

use App\Models\Chevron\ChevronAccount;
use App\Models\Chevron\ChevronBranch;
use App\Models\Chevron\ChevronCustomer;
use App\Observers\ChevronAccountObserver;
use App\Observers\ChevronBranchObserver;
use App\Observers\ChevronCustomerObserver;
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
        ChevronAccount::observe(ChevronAccountObserver::class);
        ChevronBranch::observe(ChevronBranchObserver::class);
    }
}
