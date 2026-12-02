<?php declare(strict_types=1);

use Aws\Sqs\SqsClient;
use Illuminate\Support\Facades\Queue;
use SanderMuller\LaravelGoBridge\Callbacks\GoCallbackDatabaseQueue;
use SanderMuller\LaravelGoBridge\Callbacks\GoCallbackSqsJob;
use SanderMuller\LaravelGoBridge\Callbacks\GoCallbackSqsQueue;
use SanderMuller\LaravelGoBridge\Exceptions\MisconfiguredBridge;
use SanderMuller\LaravelGoBridge\GoCallback;
use SanderMuller\LaravelGoBridge\Tests\Fixtures\Gadget;

/**
 * @param  array<string, mixed>  $config
 */
function sqsCallbacks(array $config = []): void
{
    config(['queue.connections.go-callbacks-sqs' => $config + [
        'driver' => 'go-callbacks',
        'via' => 'sqs',
        'key' => 'key',
        'secret' => 'secret',
        'region' => 'eu-west-1',
        'prefix' => 'https://sqs.eu-west-1.amazonaws.com/123456789012',
        'queue' => 'go-callbacks',
    ]]);
}

/**
 * @param  array<string, mixed>  $body
 */
function sqsQueueReceiving(array $body): GoCallbackSqsQueue
{
    $sqs = Mockery::mock(SqsClient::class);
    $sqs->expects('receiveMessage')
        ->with(['QueueUrl' => 'https://sqs.eu-west-1.amazonaws.com/1/go-callbacks', 'MessageSystemAttributeNames' => ['ApproximateReceiveCount']])
        ->andReturn(['Messages' => [[
            'MessageId' => 'm-1',
            'ReceiptHandle' => 'r-1',
            'Attributes' => ['ApproximateReceiveCount' => '2'],
            'Body' => json_encode($body),
        ]]]);
    $sqs->allows('deleteMessage');

    $queue = new GoCallbackSqsQueue($sqs, 'go-callbacks', 'https://sqs.eu-west-1.amazonaws.com/1');
    $queue->setContainer(app());

    return $queue;
}

beforeEach(fn () => Gadget::reset());

it('builds a callback-only database queue', function (): void {
    config(['queue.connections.go-callbacks.table' => 'other_callbacks', 'queue.connections.go-callbacks.retry_after' => '600']);

    $queue = Queue::connection('go-callbacks');

    expect($queue)->toBeInstanceOf(GoCallbackDatabaseQueue::class)
        ->and(new ReflectionProperty(GoCallbackDatabaseQueue::class, 'table')->getValue($queue))->toBe('other_callbacks')
        ->and(new ReflectionProperty(GoCallbackDatabaseQueue::class, 'retryAfter')->getValue($queue))->toBe(600);
});

it('builds a callback-only SQS queue', function (): void {
    sqsCallbacks(['suffix' => '-test']);

    $queue = Queue::connection('go-callbacks-sqs');

    expect($queue)->toBeInstanceOf(GoCallbackSqsQueue::class)
        ->and(new ReflectionMethod(GoCallbackSqsQueue::class, 'getQueue')->invoke($queue, null))->toBe('https://sqs.eu-west-1.amazonaws.com/123456789012/go-callbacks-test');
});

it('refuses SQS overflow on a callback connection', function (): void {
    sqsCallbacks(['overflow' => ['enabled' => true, 'store' => 'array']]);

    Queue::connection('go-callbacks-sqs');
})->throws(MisconfiguredBridge::class, "can't use SQS overflow");

it('refuses a callback connection without a known "via"', function (): void {
    config(['queue.connections.go-callbacks-redis' => ['driver' => 'go-callbacks', 'via' => 'redis']]);

    Queue::connection('go-callbacks-redis');
})->throws(MisconfiguredBridge::class, 'got "redis"');

it('refuses a callback option of the wrong type', function (string $option, mixed $value): void {
    config(["queue.connections.go-callbacks.{$option}" => $value]);

    Queue::connection('go-callbacks');
})->throws(MisconfiguredBridge::class, 'The go-callbacks option')->with([
    'queue' => ['queue', ['default']],
    'table' => ['table', 1],
    'retry_after' => ['retry_after', 'ninety'],
]);

it('turns an SQS message into a GoCallback job', function (): void {
    $job = sqsQueueReceiving([
        'job' => Gadget::class . '@fire',
        'data' => ['name' => 'export.finished', 'data' => ['export_id' => 7], 'command' => 'O:8:"stdClass":0:{}'],
    ])->pop();

    expect($job)->toBeInstanceOf(GoCallbackSqsJob::class)
        ->and($job?->attempts())->toBe(2)
        ->and($job?->payload())->toMatchArray([
            'job' => GoCallback::class . '@fire',
            'data' => ['name' => 'export.finished', 'data' => ['export_id' => 7]],
        ]);
});

it('never unserializes a command when an SQS callback fails', function (): void {
    $job = sqsQueueReceiving([
        'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
        'data' => ['commandName' => Gadget::class, 'command' => serialize(new Gadget())],
    ])->pop();

    $job?->fail(new RuntimeException('failed'));

    expect(Gadget::$woken)->toBeFalse()
        ->and($job?->isDeleted())->toBeTrue()
        ->and($job?->payload()['job'])->toBe(GoCallback::class . '@fire');
});

it('returns nothing when SQS has no message', function (): void {
    $sqs = Mockery::mock(SqsClient::class);
    $sqs->expects('receiveMessage')->andReturn(['Messages' => null]);

    expect(new GoCallbackSqsQueue($sqs, 'go-callbacks')->pop())->toBeNull();
});
