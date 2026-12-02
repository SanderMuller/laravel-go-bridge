<?php declare(strict_types=1);

use Illuminate\Support\Facades\Date;
use SanderMuller\LaravelGoBridge\Payload;

it('encodes the fields Laravel Go reads, in its order', function (): void {
    Date::setTestNow('2026-12-01 12:00:00');

    $payload = json_decode(Payload::encode('01a233a2-6674-7def-87ec-8acf8b9cfed1', 'exports.statistics', ['export_id' => 42]), true);

    expect($payload)->toBe([
        'version' => 1,
        'id' => '01a233a2-6674-7def-87ec-8acf8b9cfed1',
        'job' => 'exports.statistics',
        'data' => ['export_id' => 42],
        'dispatched_at' => 1_796_126_400,
    ]);
});

it('encodes empty data as a JSON object', function (): void {
    expect(Payload::encode('id', 'noop', []))->toContain('"data":{}');
});

it('encodes a list inside data as a JSON array', function (): void {
    expect(Payload::encode('id', 'import', ['viewer_ids' => [1, 2]]))->toContain('"data":{"viewer_ids":[1,2]}');
});
