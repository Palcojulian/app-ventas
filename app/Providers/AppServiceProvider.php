<?php

namespace App\Providers;

use App\Actions\Auth\LoginUserAction;
use App\Actions\Categorias\CreateCategoriaAction;
use App\Actions\Categorias\DeleteCategoriaAction;
use App\Actions\Categorias\UpdateCategoriaAction;
use App\Models\User;
use App\Queries\Categorias\GetAllCategorias;
use App\Queries\Categorias\GetCategoriaById;
use App\Services\Auth\AuthService;
use App\Services\Bot\FlowRegistry;
use App\Services\Bot\Flows\ConsultarStockFlow;
use App\Services\Bot\Flows\ListarVentasFlow;
use App\Services\Bot\Flows\RegistrarVentaFlow;
use App\Services\Categorias\CategoriaService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CategoriaService::class, function ($app) {
            return new CategoriaService(
                $app->make(GetAllCategorias::class),
                $app->make(GetCategoriaById::class),
                $app->make(CreateCategoriaAction::class),
                $app->make(UpdateCategoriaAction::class),
                $app->make(DeleteCategoriaAction::class),
            );
        });

        $this->app->singleton(AuthService::class, function ($app) {
            return new AuthService(
                $app->make(LoginUserAction::class),
            );
        });

        $this->app->singleton(FlowRegistry::class, function ($app) {
            return new FlowRegistry([
                $app->make(ConsultarStockFlow::class),
                $app->make(ListarVentasFlow::class),
                $app->make(RegistrarVentaFlow::class),
            ]);
        });
    }

    public function boot(): void
    {
        Gate::define('bot.vincular', function (User $user): bool {
            return $user->hasAnyRole(['admin', 'vendedor']);
        });

        Gate::define('bot.ver-costos', function (User $user): bool {
            return $user->hasRole('admin');
        });

        Gate::define('usuarios.gestionar', function (User $user): bool {
            return $user->hasRole('admin');
        });

        RateLimiter::for('bot-webhook', function (Request $request): Limit {
            return Limit::perMinute(120)->by($request->ip());
        });
    }
}
