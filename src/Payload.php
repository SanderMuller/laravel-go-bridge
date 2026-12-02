<?php declare(strict_types=1);

namespace SanderMuller\LaravelGoBridge;

use Illuminate\Support\Facades\Date;

/**
 * Laravel Go's job payload (go.laravel.com v0.1.x, `queue/payload.go`).
 *
 * The worker finds the job by `job`, the name its `JobName()` method returns, and
 * decodes `data` into the job struct's fields. The format is internal to Laravel Go, so a
 * worker on a newer payload version fails these jobs instead of misreading them.
 */
final class Payload
{
    public const int VERSION = 1;

    /**
     * @param  array<string, mixed>  $data
     */
    public static function encode(string $id, string $job, array $data): string
    {
        return json_encode([
            'version' => self::VERSION,
            'id' => $id,
            'job' => $job,
            // A Go struct decodes from a JSON object, and PHP encodes an empty array as `[]`.
            'data' => (object) $data,
            'dispatched_at' => Date::now()->getTimestamp(),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
