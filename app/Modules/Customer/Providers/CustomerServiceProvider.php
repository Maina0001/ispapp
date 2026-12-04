<?php

namespace Modules\Customer\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class CustomerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->loadModuleViews();
        $this->loadModuleMigrations();
        $this->loadModuleRoutes();
    }

    // ─────────────────────────────────────────────────────────────
    // Views
    // ─────────────────────────────────────────────────────────────

    protected function loadModuleViews(): void
    {
        $views = __DIR__ . '/../Resources/views';

        if (is_dir($views)) {
            $this->loadViewsFrom($views, 'customer');
        }
    }

    // ─────────────────────────────────────────────────────────────
    // Migrations
    // ─────────────────────────────────────────────────────────────

    protected function loadModuleMigrations(): void
    {
        $migrations = __DIR__ . '/../Database/Migrations';

        if (is_dir($migrations)) {
            $this->loadMigrationsFrom($migrations);
        }
    }

    // ─────────────────────────────────────────────────────────────
    // Routes
    // ─────────────────────────────────────────────────────────────

    protected function loadModuleRoutes(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        // Web routes — no prefix/middleware wrapper needed; the route file
        // declares its own (Route::prefix('portal')->middleware('web'))
        $web = __DIR__ . '/../Routes/web.php';
        if (file_exists($web)) {
            $this->loadRoutesFrom($web);
        }
        $admin = __DIR__ . '/../Routes/admin.php';
         if (file_exists($admin)) {
          $this->loadRoutesFrom($admin);
         
         }

        // API routes — wrapped in /api prefix + api middleware group.
        // Must use a closure; group() doesn't accept a file path string.
        $api = __DIR__ . '/../Routes/api.php';
        if (file_exists($api)) {
            Route::middleware('api')
                ->prefix('api')
                ->group(function () use ($api) {
                    require $api;
                });
        }
    }
    
}