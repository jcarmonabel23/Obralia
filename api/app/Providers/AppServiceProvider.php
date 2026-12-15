<?php

namespace App\Providers;

use App\Http\Middleware\AuthenticateWeb;
use App\Http\Middleware\RequireModulePermission;
use App\Support\Context\RequestContext;
use App\Support\Web\Ui;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\AliasLoader;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(RequestContext::class, fn () => new RequestContext);
        $this->app->scoped(\App\Services\Companies\ParameterService::class);
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());
        Model::preventLazyLoading(false);

        // Límite por IP en autenticación (además del bloqueo por cuenta).
        RateLimiter::for('auth', fn (Request $r) => Limit::perMinute((int) config('obralia.security.ip_attempts_per_minute'))->by('auth|'.$r->ip()));
        RateLimiter::for('api', fn (Request $r) => Limit::perMinute(600)->by(($r->bearerToken() ? substr(hash('sha256', $r->bearerToken()), 0, 16) : $r->ip())));
        RateLimiter::for('export', fn (Request $r) => Limit::perMinute(20)->by('export|'.$r->ip()));

        // Interfaz web: las acciones de Livewire pasan por la misma autenticación y vuelven a validar el
        // permiso del módulo de la página que las originó.
        AliasLoader::getInstance()->alias('Ui', Ui::class);
        Livewire::setUpdateRoute(fn ($handle) => Route::post('/livewire/update', $handle)->middleware(['web', 'auth.web']));
        Livewire::addPersistentMiddleware([RequireModulePermission::class]);
    }
}
