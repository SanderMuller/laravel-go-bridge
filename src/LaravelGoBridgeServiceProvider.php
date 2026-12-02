<?php declare(strict_types=1);

namespace SanderMuller\LaravelGoBridge;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Queue\Factory as Queue;
use Illuminate\Contracts\Redis\Factory as Redis;
use Illuminate\Database\DatabaseManager;
use Illuminate\Queue\QueueManager;
use Illuminate\Support\ServiceProvider;
use Override;
use SanderMuller\LaravelGoBridge\Callbacks\GoCallbackConnector;
use SanderMuller\LaravelGoBridge\Exceptions\MisconfiguredBridge;
use SanderMuller\LaravelGoBridge\Transports\RedisTransport;
use SanderMuller\LaravelGoBridge\Transports\SqsTransport;
use SanderMuller\LaravelGoBridge\Transports\Transport;

final class LaravelGoBridgeServiceProvider extends ServiceProvider
{
    #[Override]
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/laravel-go-bridge.php', 'laravel-go-bridge');

        $this->app->singleton(Transport::class, fn (Application $app): Transport => $this->transport($app));

        $this->app->singleton(GoBridge::class, fn (Application $app): GoBridge => new GoBridge(
            $app->make(Transport::class),
            $app->make(Config::class)->string('laravel-go-bridge.queue'),
        ));
    }

    public function boot(): void
    {
        $this->callAfterResolving('queue', function (QueueManager $queue, Application $app): void {
            $queue->addConnector('go-callbacks', fn (): GoCallbackConnector => new GoCallbackConnector($app->make(DatabaseManager::class)));
        });

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/laravel-go-bridge.php' => config_path('laravel-go-bridge.php'),
            ], 'laravel-go-bridge-config');

            $this->publishesMigrations([
                __DIR__ . '/../database/migrations' => database_path('migrations'),
            ], 'laravel-go-bridge-migrations');
        }
    }

    private function transport(Application $app): Transport
    {
        $config = $app->make(Config::class);

        return match ($transport = $config->get('laravel-go-bridge.transport')) {
            'redis' => new RedisTransport($app->make(Redis::class), $config->string('laravel-go-bridge.redis.connection')),
            'sqs' => new SqsTransport($app->make(Queue::class), $config->string('laravel-go-bridge.sqs.connection')),
            default => throw MisconfiguredBridge::unknownTransport($transport),
        };
    }
}
