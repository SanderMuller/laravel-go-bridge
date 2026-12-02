<?php declare(strict_types=1);

namespace SanderMuller\LaravelGoBridge\Exceptions;

use InvalidArgumentException;

final class MisconfiguredBridge extends InvalidArgumentException
{
    public static function unknownTransport(mixed $transport): self
    {
        return new self(sprintf('laravel-go-bridge.transport must be "redis" or "sqs", got %s.', json_encode($transport, JSON_THROW_ON_ERROR)));
    }

    public static function prefixedRedis(string $connection, string $prefix): self
    {
        return new self("Redis connection [{$connection}] prefixes keys with [{$prefix}], but Laravel Go reads unprefixed queue keys. Set 'options.prefix' to '' on this connection, and don't give it a 'prefix' key.");
    }

    public static function unsupportedRedisClient(string $connection, string $class): self
    {
        return new self("Redis connection [{$connection}] is a [{$class}]. The bridge supports phpredis and Predis connections.");
    }

    public static function notSqs(string $connection): self
    {
        return new self("Queue connection [{$connection}] isn't an SQS connection.");
    }

    public static function sharedSqsQueue(string $connection, string $queue): self
    {
        return new self("The Go queue [{$queue}] is the default queue of SQS connection [{$connection}], which PHP workers read. Give the Go worker its own queue: set GO_BRIDGE_QUEUE or pass another queue to dispatch(), and point the Go app's SQS_QUEUE at the same name.");
    }

    public static function callbackOption(string $key, string $expected, mixed $value): self
    {
        return new self("The go-callbacks option [{$key}] must be {$expected}, got [" . get_debug_type($value) . '].');
    }

    public static function callbackOverflow(): self
    {
        return new self("A go-callbacks connection can't use SQS overflow: a message could point the worker at any key in the overflow cache store.");
    }

    public static function unknownCallbackDriver(mixed $via): self
    {
        return new self(sprintf('A go-callbacks queue connection needs "via" set to "database" or "sqs", got %s.', json_encode($via, JSON_THROW_ON_ERROR)));
    }
}
