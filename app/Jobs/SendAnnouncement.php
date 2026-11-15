<?php

namespace App\Jobs;

use App\Announcements\AnnouncementDelivery;
use App\Models\Announcement;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;

/**
 * Splits the recipients of an announcement for one channel (push, email) into batches of
 * config('announcements.batch_size'); each batch is its own job with its own batch id (delivery report).
 */
class SendAnnouncement implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $announcementId, public string $channel) {}

    public function handle(): void
    {
        $announcement = Announcement::query()->find($this->announcementId);
        if ($announcement === null || ! $announcement->isLive()) {
            return;
        }

        $size = max(1, (int) config('announcements.batch_size'));
        $batch = [];

        $this->recipients($announcement)->chunkById(500, function (Collection $users) use ($announcement, $size, &$batch): void {
            foreach ($users as $user) {
                /** @var User $user */
                if (! AnnouncementDelivery::wants($user, $announcement, $this->channel)) {
                    continue;
                }
                $batch[] = $user->id;
                if (count($batch) >= $size) {
                    $this->dispatchBatch($batch);
                    $batch = [];
                }
            }
        });

        if ($batch !== []) {
            $this->dispatchBatch($batch);
        }
    }

    /**
     * @return Builder<User>
     */
    private function recipients(Announcement $announcement): Builder
    {
        return User::query()
            ->when($this->channel === 'push', fn (Builder $query) => $query->whereHas('pushSubscriptions'))
            ->when($this->channel === 'email', fn (Builder $query) => $query->whereNotNull('email_verified_at')
                ->whereIn('announcement_emails', AnnouncementDelivery::emailSettingsFor($announcement)))
            // New users do not get announcements published before their registration, except maintenance.
            ->when($announcement->type !== Announcement::MAINTENANCE, fn (Builder $query) => $query->where('created_at', '<=', $announcement->publish_at));
    }

    /**
     * @param  list<int>  $userIds
     */
    private function dispatchBatch(array $userIds): void
    {
        SendAnnouncementBatch::dispatch($this->announcementId, $this->channel, $userIds, (string) Str::uuid7());
    }
}
