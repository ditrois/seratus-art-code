<?php

namespace App\Providers;

use App\Models\User;
use App\Policies\UserPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        User::class => UserPolicy::class,
    ];

    /**
     * Register any authentication / authorization services.
     *
     * @return void
     */
    public function boot()
    {
        $this->registerPolicies();

        Gate::define('read-finance', fn (User $user) => $user->hasAnyRole(['operator', 'admin', 'superadmin']));
        Gate::define('write-finance', fn (User $user) => $user->hasAnyRole(['admin', 'superadmin']));
        Gate::define('manage-finance-settings', fn (User $user) => $user->hasAnyRole(['admin', 'superadmin']));
        Gate::define('import-transactions', fn (User $user) => $user->hasAnyRole(['admin', 'superadmin']));
        Gate::define('manage-users', fn (User $user) => $user->hasAnyRole(['admin', 'superadmin']));
        Gate::define('manage-access', fn (User $user) => $user->hasRole('superadmin'));
    }
}
