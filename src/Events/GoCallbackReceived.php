<?php declare(strict_types=1);

namespace SanderMuller\LaravelGoBridge\Events;

use Illuminate\Foundation\Events\Dispatchable;

final readonly class GoCallbackReceived
{
    use Dispatchable;

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(public string $name, public array $data) {}
}
