<?php declare(strict_types=1);

namespace SanderMuller\LaravelGoBridge\Tests;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Orchestra\Testbench\Attributes\WithMigration;
use Orchestra\Testbench\TestCase as Orchestra;
use Override;
use SanderMuller\LaravelGoBridge\LaravelGoBridgeServiceProvider;

#[WithMigration('queue')]
abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    /**
     * @return list<class-string>
     */
    #[Override]
    protected function getPackageProviders($app): array
    {
        return [LaravelGoBridgeServiceProvider::class];
    }

    #[Override]
    protected function defineEnvironment($app): void
    {
        $app->make(Repository::class)->set([
            'database.redis.go' => [
                'host' => $this->environment('REDIS_HOST', '127.0.0.1'),
                'port' => $this->environment('REDIS_PORT', '6379'),
                'database' => $this->environment('GO_BRIDGE_TEST_REDIS_DB', '15'),
                'options' => ['prefix' => ''],
            ],
            'queue.default' => 'database',
            'queue.failed.driver' => 'database-uuids',
            'queue.failed.database' => 'testing',
            'queue.connections.go-callbacks' => [
                'driver' => 'go-callbacks',
                'via' => 'database',
                'table' => 'go_callbacks',
                'queue' => 'default',
            ],
        ]);
    }

    #[Override]
    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
    }

    private function environment(string $key, string $default): string
    {
        $value = getenv($key);

        return is_string($value) && $value !== '' ? $value : $default;
    }
}
