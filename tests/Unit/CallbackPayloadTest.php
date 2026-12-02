<?php declare(strict_types=1);

use Illuminate\Support\Str;
use SanderMuller\LaravelGoBridge\Callbacks\CallbackPayload;
use SanderMuller\LaravelGoBridge\GoCallback;

/**
 * @return array<array-key, mixed>
 */
function canonical(mixed $body): array
{
    $payload = json_decode(CallbackPayload::canonical($body), true);

    return is_array($payload) ? $payload : [];
}

it('keeps only a callback name and data, and drops everything else', function (): void {
    $payload = canonical(json_encode([
        'uuid' => 'not-checked',
        'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
        'timeout' => 1,
        'data' => ['name' => 'export.finished', 'data' => ['export_id' => 7], 'command' => 'O:8:"stdClass":0:{}'],
    ]));

    expect(Str::isUuid($payload['uuid']))->toBeTrue()
        ->and(array_diff_key($payload, ['uuid' => true]))->toBe([
            'job' => GoCallback::class . '@fire',
            'maxTries' => null,
            'displayName' => 'go:export.finished',
            'data' => ['name' => 'export.finished', 'data' => ['export_id' => 7]],
        ]);
});

it('gives every message its own uuid', function (): void {
    $body = json_encode(['uuid' => 'same', 'data' => ['name' => 'a']]);

    expect(canonical($body)['uuid'])->not->toBe(canonical($body)['uuid']);
});

it('defaults missing callback data to an empty object', function (): void {
    expect(canonical(json_encode(['data' => ['name' => 'cache.warmed']]))['data'])
        ->toBe(['name' => 'cache.warmed', 'data' => []]);
});

it('limits maxTries to a whole number from 1 to the ceiling', function (mixed $maxTries, ?int $expected): void {
    expect(canonical(json_encode(['maxTries' => $maxTries, 'data' => ['name' => 'a']]))['maxTries'])->toBe($expected);
})->with([
    'kept' => [3, 3],
    'zero, which Laravel reads as unlimited' => [0, 1],
    'negative' => [-5, 1],
    'the ceiling' => [CallbackPayload::MAX_TRIES, CallbackPayload::MAX_TRIES],
    'above the ceiling' => [CallbackPayload::MAX_TRIES + 1, CallbackPayload::MAX_TRIES],
    'the largest integer' => [PHP_INT_MAX, CallbackPayload::MAX_TRIES],
    'a string' => ['3', null],
    'missing' => [null, null],
]);

it('turns a malformed message into a failing callback that names the problem', function (mixed $body, string $problem): void {
    expect(canonical($body))
        ->toMatchArray(['job' => GoCallback::class . '@fire', 'maxTries' => 1, 'displayName' => 'go:invalid-callback'])
        ->and(canonical($body)['data'])->toBe(['name' => null, 'data' => [], 'problem' => $problem]);
})->with([
    'not JSON' => ['O:8:"stdClass":0:{}', CallbackPayload::NOT_AN_OBJECT],
    'not a string' => [null, CallbackPayload::NOT_AN_OBJECT],
    'a JSON scalar' => ['"x"', CallbackPayload::NOT_AN_OBJECT],
    'a JSON list' => ['[1, 2]', CallbackPayload::NOT_AN_OBJECT],
    'no name' => ['{"data": {"data": {}}}', CallbackPayload::NO_NAME],
    'a number as name' => ['{"data": {"name": 1}}', CallbackPayload::NO_NAME],
    'an empty name' => ['{"data": {"name": ""}}', CallbackPayload::INVALID_NAME],
    'a name with a line break' => ['{"data": {"name": "a\nb"}}', CallbackPayload::INVALID_NAME],
    'data as a string' => ['{"data": {"name": "a", "data": "x"}}', CallbackPayload::DATA_NOT_AN_OBJECT],
    'data as a list' => ['{"data": {"name": "a", "data": [1]}}', CallbackPayload::DATA_NOT_AN_OBJECT],
    'a number JSON can hold but PHP cannot encode' => ['{"data": {"name": "a", "data": {"x": 1e999}}}', CallbackPayload::UNENCODABLE],
]);

it('tries an invalid message once, whatever maxTries it asks for', function (): void {
    expect(canonical('{"maxTries": 5, "data": {"name": "bad name"}}'))
        ->toMatchArray(['maxTries' => 1, 'displayName' => 'go:invalid-callback']);
});

it('refuses a message larger than 1 MiB', function (string $body): void {
    expect(canonical($body))
        ->toMatchArray(['maxTries' => 1, 'displayName' => 'go:invalid-callback'])
        ->and(canonical($body)['data'])->toBe(['name' => null, 'data' => [], 'problem' => CallbackPayload::TOO_LARGE]);
})->with([
    'one byte over, before it is decoded' => [str_repeat(' ', CallbackPayload::MAX_BYTES + 1)],
    'a valid message one byte over' => [paddedMessage(CallbackPayload::MAX_BYTES + 1)],
    'a rewritten form one byte over' => [validMessageOfLength(CallbackPayload::MAX_BYTES - rewriteOverhead() + 1)],
]);

it('keeps a message of exactly 1 MiB, before and after the rewrite', function (string $body): void {
    expect(canonical($body)['displayName'])->toBe('go:a');
})->with([
    'the message' => [paddedMessage(CallbackPayload::MAX_BYTES)],
    'the rewritten form' => [validMessageOfLength(CallbackPayload::MAX_BYTES - rewriteOverhead())],
]);

it('tries an unencodable message once, whatever maxTries it asks for', function (): void {
    expect(canonical('{"maxTries": 5, "data": {"name": "a", "data": {"x": 1e999}}}'))
        ->toMatchArray(['maxTries' => 1, 'displayName' => 'go:invalid-callback']);
});

it('rewrites its own output to the same callback', function (string $body): void {
    $first = canonical($body);
    $second = canonical(json_encode($first));

    expect(array_diff_key($second, ['uuid' => true]))->toBe(array_diff_key($first, ['uuid' => true]));
})->with([
    'valid' => ['{"maxTries": 2, "data": {"name": "a", "data": {"x": 1}}}'],
    'invalid' => ['{"data": {"name": "a", "data": "x"}}'],
    'too large' => [str_repeat(' ', CallbackPayload::MAX_BYTES + 1)],
    'close to the limit' => [validMessageOfLength(CallbackPayload::MAX_BYTES - 400)],
]);

function validMessageOfLength(int $bytes): string
{
    $envelope = '{"data":{"name":"a","data":{"x":""}}}';

    return substr_replace($envelope, str_repeat('x', $bytes - strlen($envelope)), -4, 0);
}

/**
 * A valid callback message of $bytes bytes, padded with a field the rewrite drops.
 */
function paddedMessage(int $bytes): string
{
    $envelope = '{"data":{"name":"a"},"padding":""}';

    return substr_replace($envelope, str_repeat('x', $bytes - strlen($envelope)), -2, 0);
}

/**
 * How many bytes the rewrite adds to a validMessageOfLength() message.
 */
function rewriteOverhead(): int
{
    return strlen(CallbackPayload::canonical(validMessageOfLength(1000))) - 1000;
}
