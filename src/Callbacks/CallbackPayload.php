<?php declare(strict_types=1);

namespace SanderMuller\LaravelGoBridge\Callbacks;

use Illuminate\Support\Str;
use JsonException;
use SanderMuller\LaravelGoBridge\GoCallback;

/**
 * Turns whatever a writer put on a callback queue into the one job that queue runs.
 *
 * Laravel's worker trusts a job's payload: it builds the class `job` names, calls its `failed()`,
 * and `queue:retry` unserializes `data.command`. On a queue another app writes to, that hands the
 * writer code execution. So the callback queues replace the raw body itself, and the worker, the
 * failure path, the failed-job log and `queue:retry` only ever see a GoCallback with a name and
 * a data array.
 */
final class CallbackPayload
{
    public const string NOT_AN_OBJECT = 'the message is not a JSON object';

    public const string NO_NAME = 'data.name is missing or not a string';

    public const string INVALID_NAME = 'data.name may only hold letters, digits, ".", "_", ":" and "-", up to 255 characters';

    public const string DATA_NOT_AN_OBJECT = 'data.data is not a JSON object';

    public const string UNENCODABLE = 'data.data holds a number PHP cannot encode as JSON';

    public const string TOO_LARGE = 'the message is larger than 1 MiB';

    /**
     * The largest message the worker decodes, the SQS message limit. Decoding takes far more memory
     * than the message itself, and the database driver decodes before it reserves the row, so a
     * message that exhausts the worker's memory would stay first in line and stop every worker.
     */
    public const int MAX_BYTES = 1_048_576;

    /**
     * The most tries a message can ask for. Its maxTries overrides the worker's --tries, so without
     * a ceiling one message could make a failing callback run again without end.
     */
    public const int MAX_TRIES = 10;

    private const array PROBLEMS = [self::NOT_AN_OBJECT, self::NO_NAME, self::INVALID_NAME, self::DATA_NOT_AN_OBJECT, self::UNENCODABLE, self::TOO_LARGE];

    public static function canonical(mixed $body): string
    {
        if (is_string($body) && strlen($body) > self::MAX_BYTES) {
            return self::invalidPayload(self::TOO_LARGE);
        }

        $message = is_string($body) ? json_decode($body, true) : null;
        $maxTries = is_array($message) ? ($message['maxTries'] ?? null) : null;
        $maxTries = is_int($maxTries) ? min(max(1, $maxTries), self::MAX_TRIES) : null;

        try {
            $callback = self::callback($message);
            $invalid = isset($callback['data']['problem']);
            $payload = self::encode(self::base($invalid ? 1 : $maxTries) + $callback);
        } catch (JsonException) {
            return self::invalidPayload(self::UNENCODABLE);
        }

        // A release or queue:retry rewrites this output again, so it has to pass the same limit.
        return strlen($payload) > self::MAX_BYTES ? self::invalidPayload(self::TOO_LARGE) : $payload;
    }

    private static function invalidPayload(string $problem): string
    {
        return self::encode(self::base(1) + self::invalid($problem));
    }

    /**
     * @return array{uuid: string, job: string, maxTries: int|null}
     */
    private static function base(?int $maxTries): array
    {
        return ['uuid' => (string) Str::uuid(), 'job' => GoCallback::class . '@fire', 'maxTries' => $maxTries];
    }

    /**
     * @return array{displayName: string, data: array{name: string|null, data: array<array-key, mixed>, problem?: string}}
     */
    private static function callback(mixed $message): array
    {
        if (! is_array($message) || array_is_list($message) && $message !== []) {
            return self::invalid(self::NOT_AN_OBJECT);
        }

        $callback = is_array($message['data'] ?? null) ? $message['data'] : [];
        $name = $callback['name'] ?? null;
        $data = $callback['data'] ?? [];
        $problem = $callback['problem'] ?? null;

        return match (true) {
            in_array($problem, self::PROBLEMS, true) => self::invalid($problem),
            ! is_string($name) => self::invalid(self::NO_NAME),
            preg_match('/\A[A-Za-z0-9._:-]{1,255}\z/', $name) !== 1 => self::invalid(self::INVALID_NAME),
            ! is_array($data) || array_is_list($data) && $data !== [] => self::invalid(self::DATA_NOT_AN_OBJECT),
            default => ['displayName' => "go:{$name}", 'data' => ['name' => $name, 'data' => $data]],
        };
    }

    /**
     * @return array{displayName: string, data: array{name: null, data: array{}, problem: string}}
     */
    private static function invalid(string $problem): array
    {
        return ['displayName' => 'go:invalid-callback', 'data' => ['name' => null, 'data' => [], 'problem' => $problem]];
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws JsonException
     */
    private static function encode(array $payload): string
    {
        return json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
