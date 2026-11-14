<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Announcements
    |--------------------------------------------------------------------------
    |
    | "none" (default): no announcements. "account-manager": announcements are mirrored from the
    | AccountManager (contract: AccountManager docs/ANNOUNCEMENTS-API.md) with the ACCOUNT_MANAGER_*
    | values of config/households.php: sync every 15 minutes (since the last server_time), daily
    | in full, right away on the webhook announcements.changed. The app shows them (bell, banner)
    | and sends push and email to the users who opted in (App\Announcements\AnnouncementDelivery).
    |
    */

    'driver' => env('ANNOUNCEMENTS_DRIVER', 'none'),

    // Recipients per queued job (one delivery report per job).
    'batch_size' => (int) env('ANNOUNCEMENTS_BATCH_SIZE', 100),

    // Push and email only for announcements published within these hours: switching the driver on
    // (first full sync) does not send all older announcements again.
    'send_max_age_hours' => (int) env('ANNOUNCEMENTS_SEND_MAX_AGE_HOURS', 72),

];
