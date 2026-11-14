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
 * Opt-in: the notification kind "announcement" in the settings (users.preferences.notifications.announcement,
 * default none). Email for maintenance goes to every verified address unless the user unsubscribed or turned email
 * off (preferences.announcement_mail_opt_out).
 */
class AnnouncementDelivery
{
    public const KIND = 'announcement';

    public const OPT_OUT = 'announcement_mail_opt_out';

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

                if ($announcement->publish_at->lessThan(now()->subHours(max(1, (int) config('announcements.send_max_age_hours'))))) {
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

        if (in_array('mail', $user->channelsFor(self::KIND), true)) {
            return true;
        }

        return $announcement->type === Announcement::MAINTENANCE && ! ($user->preferences[self::OPT_OUT] ?? false);
    }

    /**
     * Unsubscribe link of the mail: no more announcement mails, also no maintenance mails.
     */
    public static function unsubscribe(User $user): void
    {
        $preferences = $user->preferences ?? [];
        $channels = $user->channelsFor(self::KIND);
        $preferences['notifications'] = [...($preferences['notifications'] ?? []), self::KIND => array_values(array_diff($channels, ['mail']))];
        $preferences[self::OPT_OUT] = true;

        $user->forceFill(['preferences' => $preferences])->save();
    }
}
