<?php declare(strict_types=1);

namespace SanderMuller\LaravelGoBridge\Transports;

use Illuminate\Contracts\Redis\Factory as Redis;
use Illuminate\Redis\Connections\Connection;
use Illuminate\Redis\Connections\PhpRedisConnection;
use Illuminate\Redis\Connections\PredisConnection;
use Predis\ClientInterface;
use Predis\Command\Processor\KeyPrefixProcessor;
use RedisCluster;
use SanderMuller\LaravelGoBridge\Exceptions\MisconfiguredBridge;

/**
 * Writes jobs the way Laravel Go's redis driver does (`queue/redisqueue/redisqueue.go`): the
 * payload in a hash under the job id, the id at the end of the queue list, and a token on the
 * `notify` list that wakes a blocked worker. The queue name is a hash tag, so a cluster keeps the
 * keys together.
 */
final readonly class RedisTransport implements Transport
{
    private const string PUSH = <<<'LUA'
        redis.call('hset', KEYS[2], ARGV[1], ARGV[2])
        redis.call('rpush', KEYS[1], ARGV[1])
        redis.call('rpush', KEYS[3], 1)
        LUA;

    public function __construct(private Redis $redis, private string $connection) {}

    public function push(string $queue, string $id, string $payload): void
    {
        $connection = $this->redis->connection($this->connection);
        $this->refusePrefixedKeys($connection);
        $arguments = [...self::keys($queue), $id, $payload];

        // phpredis and Predis order EVAL's arguments differently; PhpRedisConnection::eval takes
        // Predis' order, and a Predis connection passes the command straight through.
        if ($connection instanceof PhpRedisConnection) {
            $connection->eval(self::PUSH, 3, ...$arguments);

            return;
        }

        $connection->command('eval', [self::PUSH, 3, ...$arguments]);
    }

    /**
     * @return array{string, string, string} The queue list, the payload hash and the notify list.
     */
    public static function keys(string $queue): array
    {
        return ["queues:{{$queue}}", "queues:{{$queue}}:payloads", "queues:{{$queue}}:notify"];
    }

    /**
     * Both clients prefix the keys a Lua script is given, which would hide the job from the Go
     * worker. The prefix is read from the client, because Laravel takes it from more than one place
     * in the config.
     */
    private function refusePrefixedKeys(Connection $connection): void
    {
        $prefix = match (true) {
            $connection instanceof PhpRedisConnection => $this->phpRedisPrefix($connection),
            $connection instanceof PredisConnection => $this->predisPrefix($connection),
            default => throw MisconfiguredBridge::unsupportedRedisClient($this->connection, $connection::class),
        };

        if (is_string($prefix) && $prefix !== '') {
            throw MisconfiguredBridge::prefixedRedis($this->connection, $prefix);
        }
    }

    private function phpRedisPrefix(PhpRedisConnection $connection): mixed
    {
        $client = $connection->client();

        return $client instanceof \Redis || $client instanceof RedisCluster
            ? $client->getOption(\Redis::OPT_PREFIX)
            : throw MisconfiguredBridge::unsupportedRedisClient($this->connection, get_debug_type($client));
    }

    private function predisPrefix(PredisConnection $connection): string
    {
        $client = $connection->client();
        $processor = $client instanceof ClientInterface
            ? $client->getOptions()->prefix
            : throw MisconfiguredBridge::unsupportedRedisClient($this->connection, get_debug_type($client));

        return match (true) {
            $processor === null => '',
            $processor instanceof KeyPrefixProcessor => $processor->getPrefix(),
            default => throw MisconfiguredBridge::unsupportedRedisClient($this->connection, get_debug_type($processor)),
        };
    }
}
