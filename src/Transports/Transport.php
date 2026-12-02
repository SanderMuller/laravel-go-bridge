<?php declare(strict_types=1);

namespace SanderMuller\LaravelGoBridge\Transports;

interface Transport
{
    public function push(string $queue, string $id, string $payload): void;
}
