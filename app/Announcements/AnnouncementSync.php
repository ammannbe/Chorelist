<?php

namespace App\Announcements;

use App\Households\AccountManagerClient;
use App\Households\AccountManagerUnavailable;
use App\Models\Announcement;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Mirrors the announcements of the AccountManager (ANNOUNCEMENTS-API.md 3.2): with since = server_time of the last
 * successful answer (cache), or in full (first run, daily, cache cleared): then local copies missing in the answer
 * are withdrawn. Upserts by uuid (unchanged updated_at: nothing written), withdraws the UUIDs in deleted: withdrawn
 * copies are hidden (withdrawn_at), never deleted, so one that comes back is shown again but not sent twice.
 * Afterwards push and email of newly published announcements are queued (AnnouncementDelivery).
 */
class AnnouncementSync
{
    public const CURSOR = 'announcements.server_time';

    public const LOCK = 'announcements.sync';

    public function __construct(private AccountManagerClient $client) {}

    /**
     * @return array{full: bool, saved: int, withdrawn: int, unchanged: int}
     *
     * @throws AccountManagerUnavailable
     */
    public function run(bool $full = false): array
    {
        // Webhook job, the 15 minute run and the daily full run must not apply answers out of order.
        return Cache::lock(self::LOCK, 120)->block(60, fn () => $this->sync($full));
    }

    /**
     * @return array{full: bool, saved: int, withdrawn: int, unchanged: int}
     */
    private function sync(bool $full): array
    {
        $since = $full ? null : Cache::get(self::CURSOR);
        $full = $since === null;

        $invalid = [];
        $answer = $this->client->announcements($since, $invalid);
        if ($invalid !== []) {
            Log::warning('Announcements: the AccountManager sent invalid announcements, left out.', ['uuids' => $invalid]);
        }

        $result = ['full' => $full, 'saved' => 0, 'withdrawn' => 0, 'unchanged' => 0];

        DB::transaction(function () use ($answer, $full, &$result): void {
            $existing = Announcement::query()->whereIn('account_manager_uuid', array_column($answer['data'], 'uuid'))->get()->keyBy('account_manager_uuid');

            foreach ($answer['data'] as $data) {
                $local = $existing->get($data['uuid']);
                $updatedAt = $data['updated_at'] !== null ? Carbon::parse($data['updated_at']) : null;

                // Because of ">=" an announcement may come twice: idempotent by uuid and updated_at.
                if ($local !== null && $local->withdrawn_at === null && $updatedAt !== null && $local->remote_updated_at?->equalTo($updatedAt)) {
                    $result['unchanged']++;

                    continue;
                }

                ($local ?? new Announcement(['account_manager_uuid' => $data['uuid']]))->fill([
                    'type' => $data['type'],
                    'title' => $data['title'],
                    'body_html' => $data['body_html'],
                    'excerpt' => $data['excerpt'],
                    'channels' => $data['channels'],
                    'link' => $data['link'],
                    'image_url' => $data['image_url'],
                    'publish_at' => Carbon::parse($data['publish_at']),
                    'expires_at' => $data['expires_at'] !== null ? Carbon::parse($data['expires_at']) : null,
                    'remote_updated_at' => $updatedAt,
                    // Coming back (published again, service selected again …): visible again, push_sent_at/email_sent_at stay.
                    'withdrawn_at' => null,
                ])->save();
                $result['saved']++;
            }

            $withdrawn = $full
                // The full list is complete: everything else is gone for this service.
                ? Announcement::query()->whereNotIn('account_manager_uuid', array_column($answer['data'], 'uuid'))
                : Announcement::query()->whereIn('account_manager_uuid', $answer['deleted']);
            $result['withdrawn'] = $withdrawn->whereNull('withdrawn_at')->update(['withdrawn_at' => now()]);
        });

        // Next since: always the server_time of the last successful answer (not the own clock).
        Cache::forever(self::CURSOR, $answer['server_time']);

        AnnouncementDelivery::dispatchDue();

        return $result;
    }
}
