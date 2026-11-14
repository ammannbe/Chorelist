<?php

namespace App\Notifications;

use App\Models\Announcement;
use App\Models\User;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Push of an announcement (title and excerpt in the user's language), sent by App\Jobs\SendAnnouncementBatch
 * through the WebPush channel directly (it needs the delivery reports). Opens the "News" of the app.
 */
class AnnouncementPush extends Notification
{
    public function __construct(private Announcement $announcement) {}

    public function toWebPush(User $notifiable, Notification $notification): WebPushMessage
    {
        $locale = $notifiable->preferredLocale() ?? config('app.locale');

        return (new WebPushMessage)
            ->title($this->announcement->text('title', $locale))
            ->body($this->announcement->text('excerpt', $locale))
            ->icon('/web-app-manifest-192x192.png')
            ->badge('/favicon-96x96.png')
            ->tag('announcement-'.$this->announcement->account_manager_uuid)
            ->data(['url' => '/#/news/'.$this->announcement->account_manager_uuid]);
    }
}
