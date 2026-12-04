<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\Oidc\OidcProvider;
use App\Services\Oidc\OidcService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use SocialiteProviders\Manager\SocialiteWasCalled;

final class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureModels();
        $this->configureAuth();
    }

    private function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(app()->isProduction());

        Model::shouldBeStrict();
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
}
