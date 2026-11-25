<?php

namespace App\Providers;

use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The policy mappings for the application.
     *
     * @var array
     */
    protected $policies = [
        // 'App\Models\Model' => 'App\Policies\ModelPolicy',
    ];

    /**
     * Register any authentication / authorization services.
     *
     * @return void
     */
    public function boot()
    {
        $this->registerPolicies();

        // Panel roles (config/roles.php): @can('billing.void') etc.
        // Abilities that are not panel permissions fall through to other gates.
        Gate::before(function ($user, string $ability) {
            if (\App\Support\Roles::isPermission($ability)) {
                return \App\Support\Roles::allows($user, $ability);
            }

            return null;
        });
    }
}
