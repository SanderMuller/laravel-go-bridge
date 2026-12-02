<?php declare(strict_types=1);

namespace SanderMuller\LaravelGoBridge;

use Illuminate\Support\Str;
use SanderMuller\LaravelGoBridge\Transports\Transport;

final readonly class GoBridge
{
    public function __construct(private Transport $transport, private string $defaultQueue) {}

    /**
     * Queue a job for the Laravel Go worker.
     *
     * @param  string  $job  The name the Go job returns from `JobName()`.
     * @param  array<string, mixed>  $data  The Go job struct's fields. Send ids, not records.
     * @return string The job id, a UUIDv7.
     */
    public function dispatch(string $job, array $data = [], ?string $queue = null): string
    {
        $id = (string) Str::uuid7();

        $this->transport->push($queue ?? $this->defaultQueue, $id, Payload::encode($id, $job, $data));

        return $id;
    }
}
