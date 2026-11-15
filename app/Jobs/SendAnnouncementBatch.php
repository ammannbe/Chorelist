<?php

namespace App\Jobs;

use App\Announcements\AnnouncementDelivery;
use App\Households\AccountManagerClient;
use App\Households\AccountManagerUnavailable;
use App\Mail\AnnouncementMail;
use App\Models\Announcement;
use App\Models\User;
use App\Notifications\AnnouncementPush;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Minishlink\WebPush\MessageSentReport;
use NotificationChannels\WebPush\WebPushChannel;
use Throwable;

/**
 * Sends an announcement to one batch of users through one channel. Every user is claimed in
 * announcement_deliveries first (unique per announcement, user and channel), so a retried job or an overlapping
 * run never sends twice. Then the numbers of the batch go to the AccountManager (ANNOUNCEMENTS-API.md 3.3, the
 * batch id makes a repeated report replace the numbers; failures only logged).
 */
class SendAnnouncementBatch implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @param  list<int>  $userIds
     */
    public function __construct(public int $announcementId, public string $channel, public array $userIds, public string $batch) {}

    public function handle(AccountManagerClient $client): void
    {
        $announcement = Announcement::query()->find($this->announcementId);
        // Withdrawn or expired meanwhile: nothing more is sent.
        if ($announcement === null || ! $announcement->isLive()) {
            return;
        }

        foreach (User::query()->whereKey($this->userIds)->get() as $user) {
            if (! AnnouncementDelivery::wants($user, $announcement, $this->channel)) {
                continue;
            }

            $claimed = DB::table('announcement_deliveries')->insertOrIgnore([
                'announcement_id' => $announcement->id,
                'user_id' => $user->id,
                'channel' => $this->channel,
                'batch' => $this->batch,
                'status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ]) > 0;
            if (! $claimed) {
                continue;
            }

            $status = $this->send($user, $announcement) ? 'sent' : 'failed';

            DB::table('announcement_deliveries')
                ->where(['announcement_id' => $announcement->id, 'user_id' => $user->id, 'channel' => $this->channel])
                ->update(['status' => $status, 'updated_at' => now()]);
        }

        $this->report($client, $announcement);
    }

    private function send(User $user, Announcement $announcement): bool
    {
        try {
            if ($this->channel === 'email') {
                Mail::to($user)->send(new AnnouncementMail($announcement, $user));

                return true;
            }

            /** @var list<MessageSentReport> $reports */
            $reports = app(WebPushChannel::class)->send($user, new AnnouncementPush($announcement));

            // Delivered to at least one device; expired subscriptions are removed by the package.
            return collect($reports)->contains(fn (MessageSentReport $report) => $report->isSuccess());
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }

    private function report(AccountManagerClient $client, Announcement $announcement): void
    {
        /** @var array<string, int> $counts */
        $counts = DB::table('announcement_deliveries')->where('batch', $this->batch)
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->all();

        $sent = (int) ($counts['sent'] ?? 0);
        $failed = (int) ($counts['failed'] ?? 0);
        if ($sent + $failed === 0) {
            return;
        }

        try {
            $client->reportDelivery($announcement->account_manager_uuid, $this->channel, $sent, $failed, $this->batch);
        } catch (AccountManagerUnavailable $exception) {
            Log::warning('Announcements: delivery report failed (overview only).', ['announcement' => $announcement->account_manager_uuid, 'error' => $exception->getMessage()]);
        }
    }
}
