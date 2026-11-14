<?php

namespace App\Jobs;

use App\Announcements\Announcements;
use App\Announcements\AnnouncementSync;
use App\Households\AccountManagerUnavailable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Started by the webhook announcements.changed: fetches the changes since the last server_time. Several webhooks
 * in a row queue it once; a failure waits for the next run (every 15 minutes).
 */
class SyncAnnouncements implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 300;

    public function handle(AnnouncementSync $sync): void
    {
        if (! Announcements::enabled()) {
            return;
        }

        try {
            $sync->run();
        } catch (AccountManagerUnavailable $exception) {
            Log::warning('Announcements: sync after a webhook failed, the scheduled sync catches up.', ['error' => $exception->getMessage()]);
        }
    }
}
