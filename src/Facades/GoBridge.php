<?php declare(strict_types=1);

namespace SanderMuller\LaravelGoBridge\Facades;

use Illuminate\Support\Facades\Facade;
use Override;

/**
 * @method static string dispatch(string $job, array<string, mixed> $data = [], ?string $queue = null)
 *
 * @see \SanderMuller\LaravelGoBridge\GoBridge
 */
final class GoBridge extends Facade
{
    #[Override]
    protected static function getFacadeAccessor(): string
    {
        return \SanderMuller\LaravelGoBridge\GoBridge::class;
    }
}
