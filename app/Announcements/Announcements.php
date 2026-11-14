<?php

namespace App\Announcements;

use App\Households\AccountManagerClient;

/**
 * ANNOUNCEMENTS_DRIVER (config/announcements.php): "account-manager" mirrors the announcements of the AccountManager
 * (contract: AccountManager docs/ANNOUNCEMENTS-API.md); "none" (also "local" or empty) shows none.
 */
class Announcements
{
    public const DRIVER = 'account-manager';

    public static function enabled(): bool
    {
        return config('announcements.driver') === self::DRIVER && AccountManagerClient::configured();
    }
}
