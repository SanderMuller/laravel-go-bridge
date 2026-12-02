<?php declare(strict_types=1);

namespace SanderMuller\LaravelGoBridge;

use Illuminate\Contracts\Queue\Job;
use InvalidArgumentException;
use SanderMuller\LaravelGoBridge\Events\GoCallbackReceived;

/**
 * The only job a `go-callbacks` connection runs: each message there is rewritten into this job
 * (see CallbackPayload), which fires a GoCallbackReceived event. Laravel doesn't delete a plain
 * "Class@method" job after it runs, so fire() does.
 */
final class GoCallback
{
    /**
     * @param  array<array-key, mixed>  $data
     */
    public function fire(Job $job, array $data): void
    {
        $name = $data['name'] ?? null;
        $payload = $data['data'] ?? [];
        $problem = $data['problem'] ?? null;

        // Never put the message's values in the exception: it lands in failed_jobs and the logs.
        if (is_string($problem)) {
            throw new InvalidArgumentException("Invalid Go callback: {$problem}.");
        }

        if (! is_string($name) || $name === '' || ! is_array($payload)) {
            throw new InvalidArgumentException('A Go callback needs a "name" string and a "data" object.');
        }

        /** @var array<string, mixed> $payload */
        event(new GoCallbackReceived($name, $payload));

        $job->delete();
    }
}
