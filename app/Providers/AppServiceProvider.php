<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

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
        // Livewire update ucu varsayılan olarak yalnızca `web` grubunda;
        // müşteri verisi taşıyan bileşenler giriş yapmadan güncellenmesin.
        // Çerçeve `web` ve RequireLivewireHeaders middleware'lerini
        // eksikse ekler; burada yalnızca `auth` ekleniyor.
        Livewire::setUpdateRoute(function ($handle, $updateRoute) {
            return Route::post($updateRoute, $handle)->middleware('auth');
        });
    }
}
