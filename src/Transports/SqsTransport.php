<?php declare(strict_types=1);

namespace SanderMuller\LaravelGoBridge\Transports;

use Illuminate\Contracts\Queue\Factory as Queue;
use Illuminate\Queue\SqsQueue;
use SanderMuller\LaravelGoBridge\Exceptions\MisconfiguredBridge;

/**
 * Sends the payload as the SQS message body. Laravel Go's SQS driver reads a body that isn't
 * its own envelope as the payload itself.
 */
final readonly class SqsTransport implements Transport
{
    public function __construct(private Queue $queue, private string $connection) {}

    public function push(string $queue, string $id, string $payload): void
    {
        $connection = $this->queue->connection($this->connection);

        if (! $connection instanceof SqsQueue) {
            throw MisconfiguredBridge::notSqs($this->connection);
        }

        if ($connection->getQueue($queue) === $connection->getQueue(null)) {
            throw MisconfiguredBridge::sharedSqsQueue($this->connection, $queue);
        }

        $connection->pushRaw($payload, $queue);
    }
}
