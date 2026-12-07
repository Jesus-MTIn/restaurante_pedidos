<?php

namespace App\Providers;

use App\Contracts\PublicadorEnrutado;
use App\Contracts\PublicadorMensajes;
use App\Models\Pedido;
use App\Policies\PedidoPolicy;
use App\Services\Mensajeria\NullPublicadorEnrutado;
use App\Services\Mensajeria\RabbitMQPublisher;
use App\Services\Mensajeria\RabbitMQRoutingPublisher;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(PublicadorMensajes::class, RabbitMQPublisher::class);

        $this->app->bind(PublicadorEnrutado::class, function ($app) {
            if ($app->runningUnitTests()) {
                return new NullPublicadorEnrutado();
            }

            return $app->make(RabbitMQRoutingPublisher::class);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Pedido::class, PedidoPolicy::class);
    }
}
