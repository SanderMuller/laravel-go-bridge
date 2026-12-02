<?php declare(strict_types=1);

use Illuminate\Contracts\Redis\Factory;
use Illuminate\Redis\Connections\Connection;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Redis;
use SanderMuller\LaravelGoBridge\Exceptions\MisconfiguredBridge;
use SanderMuller\LaravelGoBridge\Facades\GoBridge;
use SanderMuller\LaravelGoBridge\Transports\RedisTransport;
use SanderMuller\LaravelGoBridge\Transports\Transport;

/**
 * Rebuild the Redis manager and the bridge on another Redis client.
 */
function useRedisClient(string $client): void
{
    config(['database.redis.client' => $client]);

    foreach (['redis', Transport::class, SanderMuller\LaravelGoBridge\GoBridge::class] as $binding) {
        app()->forgetInstance($binding);
    }

    Facade::clearResolvedInstances();
}

function storedPayload(string $hash, string $id): string
{
    $payload = Redis::connection('go')->command('hget', [$hash, $id]);

    if (! is_string($payload)) {
        throw new RuntimeException("No payload stored for job [{$id}].");
    }

    return $payload;
}

beforeEach(function (): void {
    // Prefixed leftovers too, so a refused dispatch can be shown to write nothing.
    $redis = Redis::connection('go');
    $keys = $redis->command('keys', ['*go-bridge-test*']);

    if (is_array($keys) && $keys !== []) {
        $redis->command('del', $keys);
    }
});

it('writes the job where the Laravel Go redis driver reads it', function (string $client): void {
    useRedisClient($client);

    $id = GoBridge::dispatch('exports.statistics', ['export_id' => 42], 'go-bridge-test');

    $redis = Redis::connection('go');
    [$list, $payloads, $notify] = RedisTransport::keys('go-bridge-test');

    expect($list)->toBe('queues:{go-bridge-test}')
        ->and($redis->command('lrange', [$list, 0, -1]))->toBe([$id])
        ->and($redis->command('lrange', [$notify, 0, -1]))->toBe(['1'])
        ->and(json_decode(storedPayload($payloads, $id), true))->toMatchArray([
            'version' => 1,
            'id' => $id,
            'job' => 'exports.statistics',
            'data' => ['export_id' => 42],
        ]);
})->with(['phpredis', 'predis']);

it('returns a UUIDv7 job id', function (): void {
    expect(GoBridge::dispatch('noop', [], 'go-bridge-test'))
        ->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/');
});

it('keeps jobs in dispatch order', function (): void {
    $first = GoBridge::dispatch('noop', [], 'go-bridge-test');
    $second = GoBridge::dispatch('noop', [], 'go-bridge-test');

    expect(Redis::connection('go')->command('lrange', [RedisTransport::keys('go-bridge-test')[0], 0, -1]))->toBe([$first, $second]);
});

it('uses the configured default queue', function (): void {
    config(['laravel-go-bridge.queue' => 'go-bridge-test']);

    $id = GoBridge::dispatch('noop');

    expect(Redis::connection('go')->command('lrange', [RedisTransport::keys('go-bridge-test')[0], 0, -1]))->toBe([$id]);
});

it('refuses a Redis connection that prefixes keys', function (string $client, array $config): void {
    /** @var array<string, mixed> $config */
    config($config);
    useRedisClient($client);

    GoBridge::dispatch('noop', [], 'go-bridge-test');
})->throws(MisconfiguredBridge::class, 'prefixes keys with [pfx:]')->with(['phpredis', 'predis'])->with([
    'in the connection options' => [['database.redis.go.options.prefix' => 'pfx:']],
    'on the connection itself' => [['database.redis.go.prefix' => 'pfx:']],
    'in the global options' => [['database.redis.go.options' => [], 'database.redis.options.prefix' => 'pfx:']],
]);

it('writes nothing when it refuses a prefixed connection', function (): void {
    config(['database.redis.go.prefix' => 'pfx:']);
    useRedisClient('phpredis');

    expect(fn () => GoBridge::dispatch('noop', [], 'go-bridge-test'))
        ->toThrow(MisconfiguredBridge::class);

    config(['database.redis.go.prefix' => null]);
    useRedisClient('phpredis');
    expect(Redis::connection('go')->command('keys', ['*go-bridge-test*']))->toBe([]);
});

it('refuses a Redis client it cannot read the prefix of', function (): void {
    $connection = Mockery::mock(Connection::class);
    $connection->shouldNotReceive('command');

    $redis = Mockery::mock(Factory::class);
    $redis->allows('connection')->with('go')->andReturn($connection);

    new RedisTransport($redis, 'go')->push('go-bridge-test', 'id', '{}');
})->throws(MisconfiguredBridge::class, 'The bridge supports phpredis and Predis connections.');

it('rejects an unknown transport', function (): void {
    config(['laravel-go-bridge.transport' => 'kafka']);

    GoBridge::dispatch('noop');
})->throws(MisconfiguredBridge::class, 'got "kafka"');
