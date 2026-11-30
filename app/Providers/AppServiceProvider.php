<?php

namespace App\Providers;

use App\Support\Tenancy\TenantBlueprint;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Blueprint::mixin(new TenantBlueprint);
    }
}
