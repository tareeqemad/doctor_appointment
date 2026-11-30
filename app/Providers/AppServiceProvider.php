<?php

namespace App\Providers;

use App\Support\Tenancy\TenantBlueprint;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(TenantContext::class);
    }

    public function boot(): void
    {
        Blueprint::mixin(new TenantBlueprint);
    }
}
