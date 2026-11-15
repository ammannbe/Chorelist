<?php

namespace App\Announcements;

use App\Jobs\SendAnnouncement;
use App\Models\Announcement;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Push and email of announcements (ANNOUNCEMENTS-API.md 5): once per announcement and channel, claimed with
 * push_sent_at/email_sent_at (an atomic update, safe against overlapping runs), then queued in batches
 * (SendAnnouncement → SendAnnouncementBatch) and once per user (announcement_deliveries). Nothing after expires_at.
 *
 * Push: the push channel of the notification kind "announcement" (users.preferences.notifications.announcement,
 * default off) and a device. Email (same setting as Shoppinglist and RecipeManager): verified addresses with
 * users.announcement_emails "all", maintenance notices also "maintenance" (the default); "none" = unsubscribed (the
 * link in the mail). Only announcements published at most send_max_age_days ago are sent.
 */
class AnnouncementDelivery
{
    public const KIND = 'announcement';

    /** Email setting of the users (users.announcement_emails). */
    public const EMAILS_ALL = 'all';

    public const EMAILS_MAINTENANCE = 'maintenance';

    public const EMAILS_NONE = 'none';

    public const EMAIL_SETTINGS = [self::EMAILS_ALL, self::EMAILS_MAINTENANCE, self::EMAILS_NONE];

    /**
     * Channels of the API (3.3) and the claim column per channel.
     */
    public const CHANNELS = ['push' => 'push_sent_at', 'email' => 'email_sent_at'];

    /**
     * Queues push and email of the live announcements that were not sent yet.
     */
    public static function dispatchDue(): void
    {
        foreach (self::CHANNELS as $channel => $column) {
            $due = Announcement::query()->live()->whereNull($column)->get()
                ->filter(fn (Announcement $announcement) => $announcement->hasChannel($channel));

            foreach ($due as $announcement) {
                // Only one run wins the claim.
                if (Announcement::query()->whereKey($announcement->id)->whereNull($column)->update([$column => now()]) === 0) {
                    continue;
                }

                if ($announcement->publish_at->lessThan(now()->subDays(max(1, (int) config('announcements.send_max_age_days'))))) {
                    Log::info("Announcements: {$announcement->account_manager_uuid} is too old for {$channel}, not sent.");

                    continue;
                }

                SendAnnouncement::dispatch($announcement->id, $channel);
            }
        }
    }

    /**
     * The user gets the announcement through the channel.
     */
    public static function wants(User $user, Announcement $announcement, string $channel): bool
    {
        if (! $announcement->isVisibleTo($user)) {
            return false;
        }

        return match ($channel) {
            'push' => self::wantsPush($user),
            'email' => self::wantsEmail($user, $announcement),
            default => false,
        };
    }

    public static function wantsPush(User $user): bool
    {
        return in_array('push', $user->channelsFor(self::KIND), true);
    }

    public static function wantsEmail(User $user, Announcement $announcement): bool
    {
        if (! $user->hasVerifiedEmail()) {
            return false;
        }

        return in_array($user->announcement_emails ?? self::EMAILS_MAINTENANCE, self::emailSettingsFor($announcement), true);
    }

    /**
     * Settings that get the announcement by email: maintenance notices with "all" and "maintenance", the rest only
     * with "all".
     *
     * @return list<string>
     */
    public static function emailSettingsFor(Announcement $announcement): array
    {
        return $announcement->type === Announcement::MAINTENANCE ? [self::EMAILS_ALL, self::EMAILS_MAINTENANCE] : [self::EMAILS_ALL];
    }

    /**
     * Unsubscribe link of the mail: no more announcement mails, also no maintenance mails.
     */
    public static function unsubscribe(User $user): void
    {
        $user->forceFill(['announcement_emails' => self::EMAILS_NONE])->save();
    }
}
