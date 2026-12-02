<?php declare(strict_types=1);

use Aws\Sqs\SqsClient;
use Illuminate\Contracts\Queue\Factory;
use Illuminate\Queue\DatabaseQueue;
use Illuminate\Queue\SqsQueue;
use Mockery\MockInterface;
use SanderMuller\LaravelGoBridge\Exceptions\MisconfiguredBridge;
use SanderMuller\LaravelGoBridge\Transports\SqsTransport;

it('sends the payload as the raw message body', function (): void {
    $sqs = partialSqsQueue();
    $sqs->expects('pushRaw')->with('{"version":1}', 'go-exports');

    $queue = Mockery::mock(Factory::class);
    $queue->expects('connection')->with('sqs')->andReturn($sqs);

    new SqsTransport($queue, 'sqs')->push('go-exports', 'id', '{"version":1}');
});

it("refuses the connection's default queue, which PHP workers read", function (string $default, string $suffix, string $queue): void {
    $sqs = partialSqsQueue($default, $suffix);
    $sqs->expects('pushRaw')->never();

    $connections = Mockery::mock(Factory::class);
    $connections->expects('connection')->with('sqs')->andReturn($sqs);

    expect(fn () => new SqsTransport($connections, 'sqs')->push($queue, 'id', '{}'))
        ->toThrow(MisconfiguredBridge::class, "The Go queue [{$queue}] is the default queue of SQS connection [sqs]");
})->with([
    'both left at default' => ['default', '', 'default'],
    'the default queue named by its URL' => ['default', '', 'https://sqs.us-east-1.amazonaws.com/123456789012/default'],
    'a default queue with another name' => ['php-jobs', '', 'php-jobs'],
    'a default queue given as a URL' => ['https://sqs.us-east-1.amazonaws.com/123456789012/default', '', 'default'],
    'a connection with a suffix' => ['default', '-production', 'default'],
]);

it('sends to the queue named default when the connection reads another one', function (): void {
    $sqs = partialSqsQueue('php-jobs');
    $sqs->expects('pushRaw')->with('{}', 'default');

    $connections = Mockery::mock(Factory::class);
    $connections->expects('connection')->with('sqs')->andReturn($sqs);

    new SqsTransport($connections, 'sqs')->push('default', 'id', '{}');
});

it("refuses a queue connection that isn't SQS", function (): void {
    $queue = Mockery::mock(Factory::class);
    $queue->expects('connection')->with('database')->andReturn(Mockery::mock(DatabaseQueue::class));

    new SqsTransport($queue, 'database')->push('go-exports', 'id', '{}');
})->throws(MisconfiguredBridge::class, "[database] isn't an SQS connection");

function partialSqsQueue(string $default = 'default', string $suffix = ''): SqsQueue&MockInterface
{
    $sqs = Mockery::mock(SqsQueue::class, [Mockery::mock(SqsClient::class), $default, 'https://sqs.us-east-1.amazonaws.com/123456789012', $suffix])->makePartial();
    assert($sqs instanceof SqsQueue);

    return $sqs;
}
