<?php declare(strict_types=1);

namespace SanderMuller\LaravelGoBridge\Callbacks;

use Illuminate\Contracts\Queue\Queue;
use Illuminate\Database\DatabaseManager;
use Illuminate\Queue\Connectors\ConnectorInterface;
use Illuminate\Queue\Connectors\SqsConnector;
use Illuminate\Queue\SqsQueue;
use Illuminate\Support\Arr;
use Override;
use SanderMuller\LaravelGoBridge\Exceptions\MisconfiguredBridge;

/**
 * The `go-callbacks` queue driver: a database or SQS queue whose jobs can only be GoCallbacks.
 */
final readonly class GoCallbackConnector implements ConnectorInterface
{
    public function __construct(private DatabaseManager $databases) {}

    /**
     * @param  array<array-key, mixed>  $config
     */
    #[Override]
    public function connect(array $config): Queue
    {
        return match ($config['via'] ?? null) {
            'database' => $this->database($config),
            'sqs' => $this->sqs($config),
            default => throw MisconfiguredBridge::unknownCallbackDriver($config['via'] ?? null),
        };
    }

    /**
     * @param  array<array-key, mixed>  $config
     */
    private function database(array $config): GoCallbackDatabaseQueue
    {
        return new GoCallbackDatabaseQueue(
            $this->databases->connection($this->string($config, 'connection', null)),
            $this->string($config, 'table', 'go_callbacks'),
            $this->string($config, 'queue', 'default'),
            $this->integer($config, 'retry_after', 90),
            (bool) ($config['after_commit'] ?? false),
        );
    }

    /**
     * @param  array<array-key, mixed>  $config
     */
    private function sqs(array $config): GoCallbackSqsQueue
    {
        if (filter_var(Arr::get($config, 'overflow.enabled'), FILTER_VALIDATE_BOOLEAN)) {
            throw MisconfiguredBridge::callbackOverflow();
        }

        // Laravel's connector builds the client, with its credential handling for the installed version.
        $queue = new SqsConnector()->connect(Arr::except($config, ['via', 'overflow']));
        assert($queue instanceof SqsQueue);

        return new GoCallbackSqsQueue(
            $queue->getSqs(),
            $this->string($config, 'queue', 'default'),
            $this->string($config, 'prefix', ''),
            $this->string($config, 'suffix', ''),
            (bool) ($config['after_commit'] ?? false),
        );
    }

    /**
     * @template TDefault of string|null
     *
     * @param  array<array-key, mixed>  $config
     * @param  TDefault  $default
     * @return string|TDefault
     */
    private function string(array $config, string $key, ?string $default): ?string
    {
        $value = $config[$key] ?? $default;

        return is_string($value) || $value === $default ? $value : throw MisconfiguredBridge::callbackOption($key, 'a string', $value);
    }

    /**
     * @param  array<array-key, mixed>  $config
     */
    private function integer(array $config, string $key, int $default): int
    {
        $value = $config[$key] ?? $default;

        return is_int($value) || is_string($value) && ctype_digit($value) ? (int) $value : throw MisconfiguredBridge::callbackOption($key, 'a whole number', $value);
    }
}
