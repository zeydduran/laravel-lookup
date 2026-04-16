<?php

declare(strict_types=1);

namespace Zyd\Lookup\Providers;

use Illuminate\Support\ServiceProvider;
use Zyd\Lookup\LookupFactory;

class LookupServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../config/lookup.php', 'lookup');

        $this->app->singleton(LookupFactory::class, function (): LookupFactory {
            return new LookupFactory;
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../../config/lookup.php' => config_path('lookup.php'),
            ], 'lookup-config');
        }
    }
}
