<?php declare(strict_types=1);

namespace SanderMuller\LaravelGoBridge\Callbacks;

use Illuminate\Queue\DatabaseQueue;
use Override;

final class GoCallbackDatabaseQueue extends DatabaseQueue
{
    /**
     * The record is rewritten here, not in marshalJob(): when pop() can't reserve a record, it fails
     * it through a plain DatabaseJob, which would read the original payload.
     *
     * @param  string|null  $queue
     */
    #[Override]
    protected function getNextAvailableJob($queue): ?GoCallbackJobRecord
    {
        $record = parent::getNextAvailableJob($queue);

        return $record === null ? null : new GoCallbackJobRecord($record);
    }
}
