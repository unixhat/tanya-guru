<?php

namespace App\Providers;

use Carbon\Carbon;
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
        // School wording: "pekan", not Carbon's default "minggu", in every relative date.
        $translator = Carbon::getTranslator();
        $translator->setMessages('id', array_merge($translator->getMessages('id') ?: [], [
            'week' => ':count pekan',
            'a_week' => '{1}sepekan|[-Inf,Inf]:count pekan',
            'w' => ':count pekan',
        ]));
    }
}
