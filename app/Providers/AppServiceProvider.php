<?php

namespace App\Providers;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // مدیر کل سامانه به همه مجوزها دسترسی دارد.
        Gate::before(fn ($user) => $user->hasRole('super-admin') ? true : null);
    }
}
