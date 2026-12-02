<?php declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use SanderMuller\LaravelGoBridge\Callbacks\CallbackPayload;
use SanderMuller\LaravelGoBridge\Events\GoCallbackReceived;
use SanderMuller\LaravelGoBridge\GoCallback;
use SanderMuller\LaravelGoBridge\Tests\Fixtures\Gadget;

/**
 * @param  array<string, mixed>  $message
 */
function pushToCallbacks(array $message): void
{
    Queue::connection('go-callbacks')->pushRaw((string) json_encode($message + ['maxTries' => 1]));
}

/**
 * @return array<array-key, mixed>
 */
function failedPayload(): array
{
    $payload = json_decode(failedColumn('payload'), true);

    return is_array($payload) ? $payload : [];
}

function failedColumn(string $column): string
{
    $value = DB::table('failed_jobs')->value($column);

    return is_string($value) ? $value : '';
}

function workCallbacks(): void
{
    Artisan::call('queue:work', ['connection' => 'go-callbacks', '--stop-when-empty' => true]);
}

/**
 * A message that runs code when Laravel trusts it: failing or retrying it unserializes the Gadget.
 *
 * @return array<string, mixed>
 */
function gadgetMessage(): array
{
    return [
        'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
        'data' => ['commandName' => Gadget::class, 'command' => serialize(new Gadget())],
    ];
}

beforeEach(function (): void {
    Gadget::reset();
    Event::fake([GoCallbackReceived::class]);
});

it('fires an event for a callback from Go and deletes the job', function (): void {
    pushToCallbacks(['data' => ['name' => 'export.finished', 'data' => ['export_id' => 7]]]);

    workCallbacks();

    Event::assertDispatched(
        GoCallbackReceived::class,
        fn (GoCallbackReceived $event): bool => $event->name === 'export.finished' && $event->data === ['export_id' => 7],
    );
    expect(DB::table('go_callbacks')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0);
});

it('runs a callback whatever class the message names', function (): void {
    pushToCallbacks([
        'job' => Gadget::class . '@fire',
        'data' => ['name' => 'export.finished', 'data' => []],
    ]);

    workCallbacks();

    expect(Gadget::$called)->toBeFalse();
    Event::assertDispatched(GoCallbackReceived::class, fn (GoCallbackReceived $event): bool => $event->name === 'export.finished');
});

it('never unserializes a command, not even when the failed job is retried', function (): void {
    pushToCallbacks(gadgetMessage());

    workCallbacks();
    $stored = failedPayload();
    Artisan::call('queue:retry', ['id' => ['all']]);
    workCallbacks();

    expect(Gadget::$woken)->toBeFalse()
        ->and($stored['job'])->toBe(GoCallback::class . '@fire')
        ->and($stored['data'])->toBe(['name' => null, 'data' => [], 'problem' => CallbackPayload::NO_NAME])
        ->and(DB::table('failed_jobs')->count())->toBe(1)
        ->and(failedColumn('payload'))->not->toBe(json_encode($stored));
    Event::assertNotDispatched(GoCallbackReceived::class);
});

it('never unserializes a command when a record cannot be reserved', function (): void {
    pushToCallbacks(gadgetMessage());
    DB::statement("CREATE TRIGGER refuse_reservation BEFORE UPDATE ON go_callbacks BEGIN SELECT RAISE(ABORT, 'refused'); END");

    expect(fn () => Queue::connection('go-callbacks')->pop())->toThrow(Exception::class, 'refused')
        ->and(Gadget::$woken)->toBeFalse()
        ->and(DB::table('go_callbacks')->count())->toBe(0);
});

it('fails an invalid callback with the problem, not its values', function (): void {
    pushToCallbacks(['data' => ['data' => ['email' => 'viewer@example.com']]]);

    workCallbacks();

    expect(failedColumn('exception'))->toContain('Invalid Go callback: ' . CallbackPayload::NO_NAME . '.')
        ->not->toContain('viewer@example.com');
    Event::assertNotDispatched(GoCallbackReceived::class);
});

it('logs every failed callback, also when messages share or lack a uuid', function (): void {
    Queue::connection('go-callbacks')->pushRaw('not json');
    Queue::connection('go-callbacks')->pushRaw('not json');
    pushToCallbacks(['uuid' => 'same', 'data' => []]);
    pushToCallbacks(['uuid' => 'same', 'data' => []]);

    workCallbacks();

    expect(DB::table('failed_jobs')->count())->toBe(4)
        ->and(DB::table('failed_jobs')->distinct()->count('uuid'))->toBe(4)
        ->and(DB::table('go_callbacks')->count())->toBe(0);
});

it('fails an invalid callback once, whatever maxTries it asks for', function (): void {
    Queue::connection('go-callbacks')->pushRaw('{"data":{"name":"bad name"},"maxTries":9223372036854775807}');

    Artisan::call('queue:work', ['connection' => 'go-callbacks', '--max-jobs' => 5, '--stop-when-empty' => true]);

    expect(DB::table('failed_jobs')->count())->toBe(1)
        ->and(DB::table('go_callbacks')->count())->toBe(0);
});

it('fails a callback larger than 1 MiB as too large, and runs the next one', function (): void {
    Queue::connection('go-callbacks')->pushRaw('[' . str_repeat('1,', CallbackPayload::MAX_BYTES / 2) . '1]');
    pushToCallbacks(['data' => ['name' => 'export.finished']]);

    workCallbacks();

    expect(failedColumn('exception'))->toContain('Invalid Go callback: ' . CallbackPayload::TOO_LARGE . '.')
        ->and(DB::table('go_callbacks')->count())->toBe(0);
    Event::assertDispatched(GoCallbackReceived::class, fn (GoCallbackReceived $event): bool => $event->name === 'export.finished');
});
