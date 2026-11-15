<?php

namespace Tests\Feature;

use App\Announcements\AnnouncementDelivery;
use App\Announcements\AnnouncementSync;
use App\Households\AccountManagerClient;
use App\Jobs\SendAnnouncementBatch;
use App\Jobs\SyncAnnouncements;
use App\Mail\AnnouncementMail;
use App\Models\Announcement;
use App\Models\AnnouncementRead;
use App\Models\User;
use App\Notifications\AnnouncementPush;
use GuzzleHttp\Psr7\Request as Psr7Request;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Minishlink\WebPush\MessageSentReport;
use NotificationChannels\WebPush\WebPushChannel;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * ANNOUNCEMENTS_DRIVER=account-manager (contract: AccountManager docs/ANNOUNCEMENTS-API.md).
 */
class AnnouncementTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'f00dbabe00000000000000000000000000000000000000000000000000000000';

    private const UUID = '019a8c1e-4b2d-7f3a-9e10-5c6d7e8f9a0b';

    /**
     * Answer of GET /api/announcements of the fake AccountManager.
     *
     * @var array{data: list<array<string, mixed>>, deleted: list<string>, server_time: string}
     */
    private array $answer = ['data' => [], 'deleted' => [], 'server_time' => '2026-11-14T10:00:00Z'];

    /**
     * Requests sent to the fake AccountManager.
     *
     * @var list<HttpRequest>
     */
    private array $requests = [];

    /**
     * Push notifications sent through the fake WebPush channel: [user id, payload].
     *
     * @var list<array{0: int, 1: array<string, mixed>}>
     */
    private array $pushes = [];

    /**
     * The fake AccountManager answers 503.
     */
    private bool $down = false;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-14 10:00');

        config([
            'announcements.driver' => 'account-manager',
            'households.account_manager' => ['url' => 'https://account-manager.test', 'key' => 'chorelist', 'secret' => self::SECRET, 'report_shares' => false],
        ]);

        Http::fake(function (HttpRequest $request) {
            $this->requests[] = $request;
            if ($this->down) {
                return Http::response('down', 503);
            }
            $path = Str::before(Str::after($request->url(), 'https://account-manager.test/api/'), '?');

            if ($request->method() === 'GET' && $path === 'announcements') {
                return Http::response($this->answer);
            }
            if ($request->method() === 'POST' && preg_match('#^announcements/[^/]+/deliveries$#', $path)) {
                return Http::response(['data' => ['channel' => $request['channel'], 'sent' => $request['sent'], 'failed' => $request['failed']]]);
            }

            return Http::response(['message' => 'Not found.'], 404);
        });

        // WebPush: records the payloads, every device succeeds.
        $this->app->instance(WebPushChannel::class, new class($this->pushes) extends WebPushChannel
        {
            /** @param  list<array{0: int, 1: array<string, mixed>}>  $pushes */
            public function __construct(private array &$pushes) {}

            public function send(mixed $notifiable, Notification $notification): array
            {
                if ($notifiable->pushSubscriptions()->doesntExist()) {
                    return [];
                }
                $this->pushes[] = [$notifiable->id, $notification->toWebPush($notifiable, $notification)->toArray()];

                return [new MessageSentReport(new Psr7Request('POST', 'https://fcm.googleapis.com/x'), new Psr7Response(201))];
            }
        });
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function announcement(array $overrides = []): array
    {
        return [
            'uuid' => self::UUID,
            'type' => 'feature',
            'title' => ['de' => 'Neu: Wochenplan', 'en' => 'New: weekly plan'],
            'body' => ['de' => 'Plane die **Woche**', 'en' => 'Plan your **week**'],
            'body_html' => ['de' => '<p>Plane die <strong>Woche</strong></p>', 'en' => '<p>Plan your <strong>week</strong></p>'],
            'excerpt' => ['de' => 'Plane die Woche', 'en' => 'Plan your week'],
            'channels' => ['in_app', 'banner'],
            'link' => 'https://help.example.com/weekly-plan',
            'image_url' => null,
            'publish_at' => '2026-11-14T09:00:00Z',
            'expires_at' => null,
            'updated_at' => '2026-11-14T09:00:00Z',
            ...$overrides,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $data
     * @param  list<string>  $deleted
     */
    private function serve(array $data, array $deleted = [], string $serverTime = '2026-11-14T10:00:00Z'): void
    {
        $this->answer = ['data' => $data, 'deleted' => $deleted, 'server_time' => $serverTime];
    }

    /**
     * @return list<HttpRequest>
     */
    private function requestsTo(string $method, string $pathPattern): array
    {
        return array_values(array_filter($this->requests, fn (HttpRequest $request) => $request->method() === $method
            && preg_match($pathPattern, Str::before(Str::after($request->url(), '/api/'), '?'))));
    }

    private function user(array $attributes = [], bool $push = false, array $channels = []): User
    {
        $user = User::factory()->create(['created_at' => '2026-01-01 00:00', ...$attributes]);
        if ($channels !== []) {
            $user->forceFill(['preferences' => ['notifications' => ['announcement' => $channels]]])->save();
        }
        if ($push) {
            $user->updatePushSubscription('https://fcm.googleapis.com/fcm/send/'.$user->id, 'key', 'token', 'aes128gcm');
        }

        return $user;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    private function webhook(string $type, array $data, array $options = []): TestResponse
    {
        $body = (string) json_encode([
            'event_id' => $options['event_id'] ?? (string) Str::uuid(),
            'type' => $type,
            'occurred_at' => now()->utc()->format('Y-m-d\TH:i:s.v\Z'),
            'data' => $data,
        ], JSON_UNESCAPED_SLASHES);
        $timestamp = (string) ($options['timestamp'] ?? now()->getTimestamp());
        $signature = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $options['secret'] ?? self::SECRET);

        return $this->call('POST', '/api/account-manager/webhook', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_ACCOUNT_MANAGER_TIMESTAMP' => $timestamp,
            'HTTP_X_ACCOUNT_MANAGER_SIGNATURE' => $options['signature'] ?? $signature,
        ], content: $body);
    }

    // ------------------------------------------------------------ sync

    public function test_the_first_sync_is_full_and_stores_the_server_time(): void
    {
        $this->serve([$this->announcement()]);

        $this->artisan('account-manager:sync-announcements')->assertSuccessful();

        $announcement = Announcement::query()->sole();
        $this->assertSame(self::UUID, $announcement->account_manager_uuid);
        $this->assertSame('New: weekly plan', $announcement->text('title', 'en'));
        $this->assertSame(['in_app', 'banner'], $announcement->channels);
        $this->assertSame('2026-11-14T10:00:00Z', Cache::get(AnnouncementSync::CURSOR));
        $this->assertArrayNotHasKey('since', $this->requestsTo('GET', '#^announcements$#')[0]->data());
    }

    public function test_later_syncs_ask_since_the_last_server_time_and_hide_deleted(): void
    {
        Announcement::query()->create($this->local(self::UUID));
        Announcement::query()->create($this->local('019a8c1e-0000-7000-8000-000000000002'));
        Cache::forever(AnnouncementSync::CURSOR, '2026-11-14T09:45:00Z');
        $this->serve([$this->announcement(['title' => ['de' => 'Geändert', 'en' => null], 'updated_at' => '2026-11-14T09:50:00Z'])], ['019a8c1e-0000-7000-8000-000000000002'], '2026-11-14T10:00:00Z');

        $this->artisan('account-manager:sync-announcements')->assertSuccessful();

        $this->assertSame('2026-11-14T09:45:00Z', $this->requestsTo('GET', '#^announcements$#')[0]['since']);
        // Hidden, not deleted.
        $this->assertSame([self::UUID], Announcement::query()->live()->pluck('account_manager_uuid')->all());
        $this->assertSame(2, Announcement::query()->count());
        // English missing: German is used.
        $this->assertSame('Geändert', Announcement::query()->live()->sole()->text('title', 'en'));
        $this->assertSame('2026-11-14T10:00:00Z', Cache::get(AnnouncementSync::CURSOR));
    }

    public function test_the_full_sync_hides_local_copies_missing_in_the_answer(): void
    {
        Announcement::query()->create($this->local('019a8c1e-0000-7000-8000-000000000002'));
        Cache::forever(AnnouncementSync::CURSOR, '2026-11-14T09:45:00Z');
        $this->serve([$this->announcement()]);

        $this->artisan('account-manager:sync-announcements --full')->assertSuccessful();

        $this->assertArrayNotHasKey('since', $this->requestsTo('GET', '#^announcements$#')[0]->data());
        $this->assertSame([self::UUID], Announcement::query()->live()->pluck('account_manager_uuid')->all());
        $this->assertNotNull(Announcement::query()->where('account_manager_uuid', '019a8c1e-0000-7000-8000-000000000002')->value('withdrawn_at'));
    }

    public function test_a_withdrawn_announcement_coming_back_is_shown_again_but_not_sent_again(): void
    {
        Mail::fake();
        $user = $this->user(['announcement_emails' => 'all'], push: true, channels: ['push']);
        $this->serve([$this->announcement(['channels' => ['in_app', 'push', 'email']])]);
        app(AnnouncementSync::class)->run();
        $this->assertCount(1, $this->pushes);
        Mail::assertSent(AnnouncementMail::class, 1);

        $this->serve([], [self::UUID], '2026-11-14T10:05:00Z');
        app(AnnouncementSync::class)->run();
        $this->actingAs($user)->getJson('/announcements')->assertJsonCount(0, 'announcements');
        $this->assertSame(1, Announcement::query()->count(), 'hidden, not deleted');

        // Published again (same updated_at as before, e.g. back from the draft state without changes).
        $this->serve([$this->announcement(['channels' => ['in_app', 'push', 'email']])], [], '2026-11-14T10:10:00Z');
        app(AnnouncementSync::class)->run();

        $this->actingAs($user)->getJson('/announcements')->assertJsonCount(1, 'announcements');
        $this->assertNull(Announcement::query()->sole()->withdrawn_at);
        $this->assertCount(1, $this->pushes);
        Mail::assertSent(AnnouncementMail::class, 1);
    }

    public function test_an_unchanged_announcement_is_not_written_again_and_invalid_ones_are_left_out(): void
    {
        $this->serve([$this->announcement(), ['uuid' => 'not-a-uuid']]);
        app(AnnouncementSync::class)->run();
        $updated = Announcement::query()->sole()->updated_at;

        Carbon::setTestNow('2026-11-14 10:05');
        $result = app(AnnouncementSync::class)->run();

        $this->assertSame(1, $result['unchanged']);
        $this->assertTrue(Announcement::query()->sole()->updated_at->equalTo($updated));
    }

    public function test_unsafe_links_and_unknown_channels_and_types_are_dropped(): void
    {
        $this->serve([$this->announcement(['link' => 'javascript:alert(1)', 'channels' => ['in_app', 'sms'], 'type' => 'party'])]);

        app(AnnouncementSync::class)->run();

        $announcement = Announcement::query()->sole();
        $this->assertNull($announcement->link);
        $this->assertSame(['in_app'], $announcement->channels);
        $this->assertSame('info', $announcement->type);
    }

    public function test_a_failing_account_manager_keeps_the_state_and_the_cursor(): void
    {
        Announcement::query()->create($this->local(self::UUID));
        Cache::forever(AnnouncementSync::CURSOR, '2026-11-14T09:45:00Z');
        $this->down = true;

        $this->artisan('account-manager:sync-announcements')->assertFailed();

        $this->assertSame(1, Announcement::query()->count());
        $this->assertSame('2026-11-14T09:45:00Z', Cache::get(AnnouncementSync::CURSOR));
    }

    public function test_the_sync_does_nothing_without_the_driver(): void
    {
        config(['announcements.driver' => 'none']);

        $this->artisan('account-manager:sync-announcements')->assertSuccessful();

        $this->assertSame([], $this->requests);
    }

    // ------------------------------------------------------------ webhook

    public function test_the_webhook_queues_a_sync_once_per_event(): void
    {
        Queue::fake();
        $event = (string) Str::uuid();
        $data = ['announcement' => ['uuid' => self::UUID, 'change' => 'published']];

        $this->webhook('announcements.changed', $data, ['event_id' => $event])->assertNoContent();
        $this->webhook('announcements.changed', $data, ['event_id' => $event])->assertNoContent();

        Queue::assertPushed(SyncAnnouncements::class, 1);
    }

    public function test_the_webhook_job_syncs_the_announcements(): void
    {
        $this->serve([$this->announcement()]);

        $this->webhook('announcements.changed', ['announcement' => ['uuid' => self::UUID, 'change' => 'created']])->assertNoContent();

        $this->assertSame(1, Announcement::query()->count());
    }

    public function test_the_webhook_refuses_a_wrong_signature_or_an_old_timestamp(): void
    {
        Queue::fake();

        $this->webhook('announcements.changed', [], ['secret' => str_repeat('0', 64)])->assertUnauthorized();
        $this->webhook('announcements.changed', [], ['timestamp' => now()->subMinutes(10)->getTimestamp()])->assertUnauthorized();

        Queue::assertNothingPushed();
    }

    public function test_the_webhook_is_closed_without_any_account_manager_feature(): void
    {
        config(['announcements.driver' => 'none', 'households.driver' => 'local', 'entitlements.driver' => 'local', 'entitlements.admin_source' => 'local']);

        $this->webhook('announcements.changed', [])->assertNotFound();
    }

    // ------------------------------------------------------------ visibility, read, dismiss

    public function test_users_see_live_announcements_in_their_language(): void
    {
        $user = $this->user(['locale' => 'en']);
        Announcement::query()->create($this->local(self::UUID));
        Announcement::query()->create($this->local('019a8c1e-0000-7000-8000-000000000002', ['expires_at' => '2026-11-14 09:30']));
        Announcement::query()->create($this->local('019a8c1e-0000-7000-8000-000000000003', ['publish_at' => '2026-11-14 11:00']));
        Announcement::query()->create($this->local('019a8c1e-0000-7000-8000-000000000004', ['channels' => ['push']]));

        $response = $this->actingAs($user)->getJson('/announcements')->assertOk();

        $response->assertJsonPath('enabled', true);
        $response->assertJsonCount(1, 'announcements');
        $response->assertJsonPath('announcements.0.id', self::UUID);
        $response->assertJsonPath('announcements.0.title', 'New: weekly plan');
        $response->assertJsonPath('announcements.0.body_html', '<p>Plan your <strong>week</strong></p>');
        $response->assertJsonPath('announcements.0.read', false);
    }

    public function test_new_users_do_not_see_older_announcements_except_maintenance(): void
    {
        $user = $this->user(['created_at' => '2026-11-14 09:30']);
        Announcement::query()->create($this->local(self::UUID));
        Announcement::query()->create($this->local('019a8c1e-0000-7000-8000-000000000002', ['type' => 'maintenance']));

        $this->actingAs($user)->getJson('/announcements')->assertOk()
            ->assertJsonCount(1, 'announcements')
            ->assertJsonPath('announcements.0.id', '019a8c1e-0000-7000-8000-000000000002');
    }

    public function test_reading_and_dismissing_is_stored_per_user(): void
    {
        $user = $this->user();
        $other = $this->user();
        $announcement = Announcement::query()->create($this->local(self::UUID));
        $banner = Announcement::query()->create($this->local('019a8c1e-0000-7000-8000-000000000002'));

        $this->actingAs($user)->postJson('/announcements/reads', ['read' => [self::UUID], 'dismissed' => ['019a8c1e-0000-7000-8000-000000000002', (string) Str::uuid7()]])->assertNoContent();

        $read = AnnouncementRead::query()->where(['user_id' => $user->id, 'announcement_id' => $announcement->id])->sole();
        $this->assertNotNull($read->read_at);
        $this->assertNull($read->dismissed_at);
        $dismissed = AnnouncementRead::query()->where(['user_id' => $user->id, 'announcement_id' => $banner->id])->sole();
        $this->assertNotNull($dismissed->dismissed_at);
        $this->assertNotNull($dismissed->read_at);

        $this->actingAs($user)->getJson('/announcements')->assertJsonPath('announcements.0.dismissed', true)->assertJsonPath('announcements.1.read', true);
        $this->actingAs($other)->getJson('/announcements')->assertJsonPath('announcements.0.read', false)->assertJsonPath('announcements.0.dismissed', false);
    }

    public function test_without_the_driver_the_app_gets_no_announcements(): void
    {
        config(['announcements.driver' => 'none']);
        Announcement::query()->create($this->local(self::UUID));

        $this->actingAs($this->user())->getJson('/announcements')->assertOk()->assertJson(['enabled' => false, 'announcements' => []]);
        $this->actingAs($this->user())->getJson('/me')->assertJsonPath('announcements', null);
    }

    // ------------------------------------------------------------ push and email

    public function test_push_goes_only_to_opted_in_users_with_a_device_and_is_reported(): void
    {
        $optedIn = $this->user(push: true, channels: ['push']);
        $this->user(push: true);
        $this->user(channels: ['push']);
        $this->serve([$this->announcement(['channels' => ['in_app', 'push']])]);

        app(AnnouncementSync::class)->run();

        $this->assertCount(1, $this->pushes);
        $this->assertSame($optedIn->id, $this->pushes[0][0]);
        $this->assertSame('Neu: Wochenplan', $this->pushes[0][1]['title']);
        $this->assertSame('Plane die Woche', $this->pushes[0][1]['body']);
        $this->assertSame('/#/news/'.self::UUID, $this->pushes[0][1]['data']['url']);

        $reports = $this->requestsTo('POST', '#^announcements/'.self::UUID.'/deliveries$#');
        $this->assertCount(1, $reports);
        $this->assertSame('push', $reports[0]['channel']);
        $this->assertSame(1, $reports[0]['sent']);
        $this->assertSame(0, $reports[0]['failed']);
        $this->assertNotEmpty($reports[0]['batch']);
    }

    public function test_email_follows_the_setting_for_verified_addresses(): void
    {
        Mail::fake();
        $optedIn = $this->user(['announcement_emails' => 'all']);
        $default = $this->user();
        $this->assertSame('maintenance', $default->fresh()->announcement_emails);
        $this->user(['email_verified_at' => null, 'announcement_emails' => 'all']);
        $optedOut = $this->user(['announcement_emails' => 'none']);

        $this->serve([
            $this->announcement(['channels' => ['email']]),
            $this->announcement(['uuid' => '019a8c1e-0000-7000-8000-000000000002', 'type' => 'maintenance', 'channels' => ['email']]),
        ]);
        app(AnnouncementSync::class)->run();

        $feature = Announcement::query()->where('account_manager_uuid', self::UUID)->sole();
        Mail::assertSent(AnnouncementMail::class, 3);
        Mail::assertSent(AnnouncementMail::class, fn (AnnouncementMail $mail) => $mail->announcement->is($feature) && $mail->hasTo($optedIn->email));
        Mail::assertSent(AnnouncementMail::class, fn (AnnouncementMail $mail) => $mail->announcement->type === 'maintenance' && $mail->hasTo($default->email));
        Mail::assertSent(AnnouncementMail::class, fn (AnnouncementMail $mail) => $mail->announcement->type === 'maintenance' && $mail->hasTo($optedIn->email));
        Mail::assertNotSent(AnnouncementMail::class, fn (AnnouncementMail $mail) => $mail->announcement->is($feature) && $mail->hasTo($default->email));
        Mail::assertNotSent(AnnouncementMail::class, fn (AnnouncementMail $mail) => $mail->hasTo($optedOut->email));

        $reports = collect($this->requestsTo('POST', '#/deliveries$#'))->map(fn (HttpRequest $request) => [$request['channel'], $request['sent']])->sortBy(1)->values()->all();
        $this->assertSame([['email', 1], ['email', 2]], $reports);
    }

    public function test_each_announcement_is_sent_per_channel_only_once(): void
    {
        Mail::fake();
        $user = $this->user(['announcement_emails' => 'all'], push: true, channels: ['push']);
        $this->serve([$this->announcement(['channels' => ['push', 'email']])]);

        app(AnnouncementSync::class)->run();
        // Changed later, synced again, an overlapping run and a repeated batch job.
        $this->serve([$this->announcement(['channels' => ['push', 'email'], 'title' => ['de' => 'Neu', 'en' => null], 'updated_at' => '2026-11-14T09:55:00Z'])]);
        app(AnnouncementSync::class)->run(full: true);
        AnnouncementDelivery::dispatchDue();
        $announcement = Announcement::query()->sole();
        (new SendAnnouncementBatch($announcement->id, 'push', [$user->id], 'again'))->handle(app(AccountManagerClient::class));

        $this->assertCount(1, $this->pushes);
        Mail::assertSent(AnnouncementMail::class, 1);
        $this->assertNotNull($announcement->push_sent_at);
        $this->assertNotNull($announcement->email_sent_at);
        $this->assertSame(2, DB::table('announcement_deliveries')->count());
    }

    public function test_old_announcements_are_not_sent_when_the_driver_is_switched_on(): void
    {
        Mail::fake();
        $this->user(['announcement_emails' => 'all'], push: true, channels: ['push']);
        $this->serve([$this->announcement(['channels' => ['push', 'email'], 'publish_at' => '2026-10-01T09:00:00Z', 'updated_at' => '2026-10-01T09:00:00Z'])]);

        app(AnnouncementSync::class)->run();

        $this->assertSame([], $this->pushes);
        Mail::assertNothingSent();
        $this->assertNotNull(Announcement::query()->sole()->push_sent_at);
    }

    public function test_only_announcements_of_the_last_seven_days_are_sent(): void
    {
        Mail::fake();
        $this->assertSame(7, config('announcements.send_max_age_days'));
        $user = $this->user(['created_at' => '2025-01-01 00:00', 'announcement_emails' => 'all']);
        $this->serve([
            $this->announcement(['channels' => ['email'], 'publish_at' => '2026-11-08T09:00:00Z', 'updated_at' => '2026-11-08T09:00:00Z']),
            $this->announcement(['uuid' => '019a8c1e-0000-7000-8000-000000000002', 'channels' => ['email'], 'publish_at' => '2026-11-07T09:00:00Z', 'updated_at' => '2026-11-07T09:00:00Z']),
        ]);

        app(AnnouncementSync::class)->run();

        Mail::assertSent(AnnouncementMail::class, 1);
        Mail::assertSent(AnnouncementMail::class, fn (AnnouncementMail $mail) => $mail->hasTo($user->email) && $mail->announcement->account_manager_uuid === self::UUID);
    }

    public function test_expired_announcements_are_not_sent_anymore(): void
    {
        $user = $this->user(push: true, channels: ['push']);
        $announcement = Announcement::query()->create($this->local(self::UUID, ['channels' => ['push'], 'expires_at' => '2026-11-14 09:59']));

        (new SendAnnouncementBatch($announcement->id, 'push', [$user->id], 'batch'))->handle(app(AccountManagerClient::class));

        $this->assertSame([], $this->pushes);
        $this->assertSame([], $this->requestsTo('POST', '#/deliveries$#'));
    }

    public function test_the_mail_has_an_unsubscribe_link_and_header(): void
    {
        $user = $this->user(['announcement_emails' => 'all']);
        $announcement = Announcement::query()->create($this->local(self::UUID, ['type' => 'maintenance']));
        $mail = new AnnouncementMail($announcement, $user);

        $url = AnnouncementMail::unsubscribeUrl($user);
        $mail->assertSeeInHtml('Woche</strong>', false);
        $mail->assertSeeInHtml(e($url), false);
        $mail->assertSeeInText('Plane die Woche');
        $mail->assertHasSubject('Neu: Wochenplan');
        $this->assertSame('<'.$url.'>', $mail->headers()->text['List-Unsubscribe']);
        $this->assertSame('List-Unsubscribe=One-Click', $mail->headers()->text['List-Unsubscribe-Post']);
    }

    public function test_a_mail_with_link_points_there(): void
    {
        $user = $this->user(['announcement_emails' => 'all']);
        $announcement = Announcement::query()->create($this->local(self::UUID, ['link' => 'https://help.example.com/weekly-plan']));
        $mail = new AnnouncementMail($announcement, $user);

        $mail->assertSeeInHtml('https://help.example.com/weekly-plan', false);
        $mail->assertSeeInText('Mehr erfahren: https://help.example.com/weekly-plan');
    }

    public function test_a_mail_without_link_opens_the_news_in_the_app(): void
    {
        $user = $this->user(['announcement_emails' => 'all']);
        $announcement = Announcement::query()->create($this->local(self::UUID, ['link' => null, 'image_url' => 'https://cdn.example.com/a.png']));
        $mail = new AnnouncementMail($announcement, $user);

        $mail->assertSeeInHtml(e(url('/#/news/'.self::UUID)), false);
        $mail->assertSeeInHtml(config('app.name').' öffnen', false);
        $mail->assertSeeInHtml('src="https://cdn.example.com/a.png"', false);
        $mail->assertSeeInText(config('app.name').' öffnen: '.url('/#/news/'.self::UUID));
    }

    public function test_the_push_of_an_announcement_without_news_opens_its_link(): void
    {
        $announcement = Announcement::query()->create($this->local(self::UUID, ['channels' => ['push'], 'link' => 'https://help.example.com/weekly-plan']));

        $this->assertSame('https://help.example.com/weekly-plan', AnnouncementPush::path($announcement));
    }

    public function test_unsubscribing_stops_all_announcement_mails(): void
    {
        $user = $this->user(['announcement_emails' => 'all'], channels: ['push']);
        $url = AnnouncementMail::unsubscribeUrl($user);

        // Opening the link changes nothing (mail scanners), confirming does.
        $this->get($url)->assertOk()->assertSee($user->email);
        $this->assertSame('all', $user->fresh()->announcement_emails);
        $this->post($url)->assertOk();

        $user->refresh();
        $this->assertSame('none', $user->announcement_emails);
        $this->assertSame(['push'], $user->channelsFor('announcement'), 'push stays as set');
        $maintenance = new Announcement(['type' => 'maintenance', 'publish_at' => now()->subHour(), 'channels' => ['email']]);
        $this->assertFalse(AnnouncementDelivery::wantsEmail($user, $maintenance));
    }

    public function test_the_one_click_unsubscribe_and_a_forged_link(): void
    {
        $user = $this->user(['announcement_emails' => 'all']);

        $this->post(AnnouncementMail::unsubscribeUrl($user), ['List-Unsubscribe' => 'One-Click'])->assertNoContent();
        $this->assertSame('none', $user->fresh()->announcement_emails);

        $other = $this->user(['announcement_emails' => 'all']);
        $this->post(str_replace('/'.$user->id.'?', '/'.$other->id.'?', AnnouncementMail::unsubscribeUrl($user)))->assertForbidden();
        $this->assertSame('all', $other->fresh()->announcement_emails);
    }

    public function test_the_email_setting_in_the_app(): void
    {
        $user = $this->user();
        $maintenance = new Announcement(['type' => 'maintenance', 'publish_at' => now()->subHour(), 'channels' => ['email']]);
        $feature = new Announcement(['type' => 'feature', 'publish_at' => now()->subHour(), 'channels' => ['email']]);
        $this->actingAs($user)->getJson('/me')->assertJsonPath('announcements', ['emails' => 'maintenance']);
        $this->assertTrue(AnnouncementDelivery::wantsEmail($user, $maintenance));
        $this->assertFalse(AnnouncementDelivery::wantsEmail($user, $feature));

        $this->actingAs($user)->putJson('/announcements/emails', ['announcement_emails' => 'all'])->assertNoContent();
        $this->assertTrue(AnnouncementDelivery::wantsEmail($user->fresh(), $feature));

        $this->actingAs($user)->putJson('/announcements/emails', ['announcement_emails' => 'none'])->assertNoContent();
        $this->assertFalse(AnnouncementDelivery::wantsEmail($user->fresh(), $maintenance));

        $this->actingAs($user)->putJson('/announcements/emails', ['announcement_emails' => 'sometimes'])->assertUnprocessable();

        // The notification kind only takes push now.
        $this->actingAs($user)->putJson('/preferences', ['notifications' => ['announcement' => ['push', 'mail']]])->assertNoContent();
        $this->assertSame(['push'], $user->fresh()->channelsFor('announcement'));
        $this->assertSame('none', $user->fresh()->announcement_emails);
    }

    public function test_the_local_driver_counts_as_none(): void
    {
        config(['announcements.driver' => 'local']);

        $this->actingAs($this->user())->getJson('/me')->assertJsonPath('announcements', null);
        $this->actingAs($this->user())->getJson('/announcements')->assertJson(['enabled' => false]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function local(string $uuid, array $overrides = []): array
    {
        return [
            'account_manager_uuid' => $uuid,
            'type' => 'feature',
            'title' => ['de' => 'Neu: Wochenplan', 'en' => 'New: weekly plan'],
            'body_html' => ['de' => '<p>Plane die <strong>Woche</strong></p>', 'en' => '<p>Plan your <strong>week</strong></p>'],
            'excerpt' => ['de' => 'Plane die Woche', 'en' => 'Plan your week'],
            'channels' => ['in_app', 'banner'],
            'publish_at' => '2026-11-14 09:00',
            'remote_updated_at' => '2026-11-14 09:00',
            ...$overrides,
        ];
    }
}
