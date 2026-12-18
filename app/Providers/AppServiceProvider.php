<?php

declare(strict_types=1);

namespace App\Providers;

use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Services\Oidc\OidcProvider;
use App\Services\Oidc\OidcService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;
use SocialiteProviders\Manager\SocialiteWasCalled;

final class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureModels();
        $this->configureAuth();
        $this->configureLivewire();
    }

    private function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(app()->isProduction());

        Model::shouldBeStrict();

        // @codeCoverageIgnoreStart
        Password::defaults(fn (): ?Password => app()->isProduction() ? Password::min(12) : null);
        // @codeCoverageIgnoreEnd
    }

    private function configureModels(): void
    {
        Model::unguard();
    }

    private function configureAuth(): void
    {
        Event::listen(function (SocialiteWasCalled $event): void {
            $oidcService = $this->app->make(OidcService::class);

            $nativeProviders = ['google', 'github'];
            foreach (array_keys($oidcService->getEnabledProviders()) as $provider) {
                if (in_array($provider, $nativeProviders, true)) {
                    continue;
                }

                $class = 'SocialiteProviders\\'.str($provider)->studly().'\\Provider';

                if (class_exists($class)) {
                    $event->extendSocialite($provider, $class);

                    continue;
                }

                if (config()->boolean('services.oidc.oidc_enabled')) {
                    $event->extendSocialite($provider, OidcProvider::class);
                }
            }
        });
    }

    private function configureLivewire(): void
    {
        // Livewire only repeats the route middleware registered here on its update requests
        Livewire::addPersistentMiddleware([
            EnsureUserIsActive::class,
            EnsureUserIsAdmin::class,
        ]);
    }
}
