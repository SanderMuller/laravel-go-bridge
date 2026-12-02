<?php declare(strict_types=1);

namespace SanderMuller\LaravelGoBridge\Tests\Fixtures;

use Illuminate\Contracts\Queue\Job;

/**
 * Stands in for an attacker's classes: records whether a queue message managed to unserialize it
 * or to call one of its methods.
 */
final class Gadget
{
    public static bool $woken = false;

    public static bool $called = false;

    public function __wakeup(): void
    {
        self::$woken = true;
    }

    public function fire(Job $job): void
    {
        self::$called = true;
        $job->delete();
    }

    public static function reset(): void
    {
        self::$woken = false;
        self::$called = false;
    }
}
