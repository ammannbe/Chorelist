<?php

namespace App\Console\Commands;

use App\Announcements\Announcements;
use App\Announcements\AnnouncementSync;
use App\Households\AccountManagerUnavailable;
use Illuminate\Console\Command;

/**
 * ANNOUNCEMENTS_DRIVER=account-manager: every 15 minutes since the last server_time, daily in full (--full),
 * fallback for lost webhooks (announcements.changed queues App\Jobs\SyncAnnouncements).
 */
class SyncAnnouncements extends Command
{
    protected $signature = 'account-manager:sync-announcements {--full : Fetch all announcements (no since), hide local copies that are gone}';

    protected $description = 'Mirror the announcements of the AccountManager (ANNOUNCEMENTS_DRIVER=account-manager)';

    public function handle(AnnouncementSync $sync): int
    {
        if (! Announcements::enabled()) {
            $this->components->info('Announcements are not mirrored (ANNOUNCEMENTS_DRIVER, ACCOUNT_MANAGER_*).');

            return self::SUCCESS;
        }

        try {
            $result = $sync->run((bool) $this->option('full'));
        } catch (AccountManagerUnavailable $exception) {
            // The last state stays; the next run with the last server_time catches up.
            $this->components->warn($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info(sprintf('%s sync: %d saved, %d unchanged, %d withdrawn.', $result['full'] ? 'Full' : 'Incremental', $result['saved'], $result['unchanged'], $result['withdrawn']));

        return self::SUCCESS;
    }
}
