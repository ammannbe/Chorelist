<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Completion;
use App\Models\Household;
use App\Models\Task;
use App\Models\TaskList;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * app_user.deleted (a moderator deletes a reported local user in the AccountManager) and `shared_content` of
 * app_user.deleted and user.deleted (contract: AccountManager docs/ENTITLEMENTS-API.md 5.2).
 */
class AccountManagerAppUserDeletionTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'f00dbabe00000000000000000000000000000000000000000000000000000000';

    private const BASE = 'https://account-manager.test/api';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        // Only the user reports: the webhook is open for them alone.
        config([
            'households.account_manager' => ['url' => 'https://account-manager.test', 'key' => 'chorelist', 'secret' => self::SECRET, 'report_shares' => false, 'report_users' => true],
            'login.local.emergency_emails' => ['admin@example.com'],
        ]);

        Http::fake(fn (HttpRequest $request) => match ($request->method()) {
            'DELETE' => Http::response(null, 204),
            default => Http::response(['ok' => true]),
        });

        $this->user = User::factory()->create(['email' => 'reported@example.com']);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $options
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

    /**
     * @param  array<string, mixed>  $options
     * @return TestResponse<Response>
     */
    private function deleteAppUser(User|string $user, ?string $email = null, ?string $sharedContent = null, array $options = []): TestResponse
    {
        $data = ['user' => ['external_id' => $user instanceof User ? (string) $user->id : $user, 'email' => $email]];

        if ($sharedContent !== null) {
            $data['shared_content'] = $sharedContent;
        }

        return $this->webhook('app_user.deleted', $data, $options);
    }

    private function createList(User $owner, string $name, User ...$members): TaskList
    {
        $list = new TaskList(['name' => $name]);
        $list->id = (string) Str::uuid();
        $list->owner()->associate($owner)->save();
        $list->addMember($owner);
        foreach ($members as $member) {
            $list->addMember($member);
        }

        return $list;
    }

    private function task(TaskList $list): Task
    {
        $task = new Task(['title' => 'Bad putzen', 'points' => 3, 'mode' => 'fixed', 'rrule' => 'FREQ=WEEKLY;BYDAY=FR', 'starts_on' => '2026-11-01']);
        $task->id = (string) Str::uuid();
        $task->taskList()->associate($list)->save();

        return $task;
    }

    private function complete(Task $task, User $user): Completion
    {
        $completion = new Completion(['occurrence' => '2026-11-06', 'done_on' => '2026-11-06', 'type' => 'done', 'points' => 3]);
        $completion->id = Completion::occurrenceId($task->id, '2026-11-06');
        $completion->task()->associate($task);
        $completion->task_list_id = $task->task_list_id;
        $completion->user_id = $user->id;
        $completion->save();

        return $completion;
    }

    private function share(TaskList $list, Household $household, User $by): void
    {
        $list->households()->attach($household, ['shared_by' => $by->id]);
        $list->syncHouseholdMembers();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function pulled(User $user, string $id): ?array
    {
        return collect($this->actingAs($user)->getJson('/sync/lists/pull')->json('documents'))->firstWhere('id', $id);
    }

    /**
     * @return list<HttpRequest>
     */
    private function reportedDeletions(User $user): array
    {
        return Http::recorded(fn (HttpRequest $request) => $request->method() === 'DELETE' && $request->url() === self::BASE.'/service-users/'.$user->id)
            ->map(fn (array $pair) => $pair[0])->values()->all();
    }

    public function test_a_local_user_is_deleted_with_the_private_contents_and_the_deletion_is_reported(): void
    {
        Log::spy();
        $member = User::factory()->create();
        $private = $this->createList($this->user, 'Privat');
        $task = $this->task($private);
        $done = $this->complete($task, $this->user);
        $shared = $this->createList($this->user, 'Geteilt', $member);
        $theirs = $this->createList($member, 'Fremd', $this->user);
        $this->user->pushSubscriptions()->create(['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc', 'public_key' => 'k', 'auth_token' => 't']);
        $eventId = (string) Str::uuid();

        // The address is compared case-insensitively.
        $this->deleteAppUser($this->user, 'Reported@Example.com', options: ['event_id' => $eventId])
            ->assertOk()->assertExactJson(['result' => 'deleted']);

        $this->assertModelMissing($this->user);
        // Private contents are gone for good.
        $this->assertNull(TaskList::withTrashed()->find($private->id));
        $this->assertNull(Task::withTrashed()->find($task->id));
        $this->assertNull(Completion::withTrashed()->find($done->id));
        $this->assertSame(0, Activity::query()->where('task_list_id', $private->id)->count());
        // Without shared_content: today's behaviour, own shared lists are deleted for all members.
        $this->assertSoftDeleted($shared);
        $this->assertTrue($this->pulled($member, $shared->id)['_deleted']);
        // Lists of others are only left.
        $this->assertNotSoftDeleted($theirs);
        $this->assertFalse($theirs->fresh()->hasMember($this->user));
        $this->assertSame(0, $this->user->pushSubscriptions()->count());
        // The AccountManager row goes away.
        $this->assertCount(1, $this->reportedDeletions($this->user));
        // Logged with the ids only.
        Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context = []) => str_contains($message, 'app_user.deleted')
            && $context['user_id'] === $this->user->id && $context['event_id'] === $eventId
            && ! str_contains((string) json_encode($context), 'reported@example.com'))->once();
    }

    public function test_unknown_users_and_replays_are_not_found(): void
    {
        $other = User::factory()->create();
        $eventId = (string) Str::uuid();

        $this->deleteAppUser('999999')->assertOk()->assertExactJson(['result' => 'not_found']);
        $this->deleteAppUser('not-a-number')->assertOk()->assertExactJson(['result' => 'not_found']);

        $this->deleteAppUser($this->user, options: ['event_id' => $eventId])->assertOk()->assertExactJson(['result' => 'deleted']);
        $this->deleteAppUser($this->user, options: ['event_id' => $eventId])->assertOk()->assertExactJson(['result' => 'not_found']);
        // A replayed event_id never deletes, whatever it names.
        $this->deleteAppUser($other, options: ['event_id' => $eventId])->assertOk()->assertExactJson(['result' => 'not_found']);
        $this->assertNotNull($other->fresh());
        // A new event for the deleted user: not found.
        $this->deleteAppUser($this->user)->assertOk()->assertExactJson(['result' => 'not_found']);
        $this->assertCount(1, $this->reportedDeletions($this->user));
    }

    public function test_refusals_are_checked_in_order_and_delete_nothing(): void
    {
        $linked = User::factory()->linked('sub-1')->create(['email' => 'linked@example.com']);
        $emergency = User::factory()->create(['email' => 'Admin@example.com']);
        $linkedEmergency = User::factory()->linked('sub-2')->create(['email' => 'admin2@example.com']);
        config(['login.local.emergency_emails' => ['admin@example.com', 'admin2@example.com']]);

        // not_found before everything.
        $this->deleteAppUser('999999', 'someone@example.com')->assertOk()->assertExactJson(['result' => 'not_found']);
        // mismatch before linked and protected.
        $this->deleteAppUser($linked, 'someone@example.com')->assertStatus(409)->assertExactJson(['result' => 'refused', 'reason' => 'mismatch']);
        $this->deleteAppUser($emergency, 'someone@example.com')->assertStatus(409)->assertExactJson(['result' => 'refused', 'reason' => 'mismatch']);
        // linked before protected.
        $this->deleteAppUser($linked, 'linked@example.com')->assertStatus(409)->assertExactJson(['result' => 'refused', 'reason' => 'linked']);
        $this->deleteAppUser($linkedEmergency)->assertStatus(409)->assertExactJson(['result' => 'refused', 'reason' => 'linked']);
        // Emergency users (case-insensitive) are protected, also without email in the event.
        $this->deleteAppUser($emergency, 'admin@example.com')->assertStatus(409)->assertExactJson(['result' => 'refused', 'reason' => 'protected']);
        $this->deleteAppUser($emergency)->assertStatus(409)->assertExactJson(['result' => 'refused', 'reason' => 'protected']);

        $this->assertNotNull($linked->fresh());
        $this->assertNotNull($emergency->fresh());
        $this->assertNotNull($linkedEmergency->fresh());

        // A refused event is not remembered: a later delivery is decided again.
        $eventId = (string) Str::uuid();
        $this->deleteAppUser($this->user, 'wrong@example.com', options: ['event_id' => $eventId])->assertStatus(409);
        $this->deleteAppUser($this->user, 'reported@example.com', options: ['event_id' => $eventId])->assertOk()->assertExactJson(['result' => 'deleted']);
    }

    public function test_invalid_signatures_and_a_closed_webhook_are_rejected(): void
    {
        $this->deleteAppUser($this->user, options: ['secret' => 'wrong'])->assertUnauthorized();
        $this->deleteAppUser($this->user, options: ['timestamp' => now()->subMinutes(10)->getTimestamp()])->assertUnauthorized();
        $this->webhook('app_user.deleted', ['user' => []])->assertUnprocessable();
        $this->assertNotNull($this->user->fresh());

        config(['households.account_manager.report_users' => false]);
        $this->deleteAppUser($this->user)->assertNotFound();
        $this->assertNotNull($this->user->fresh());
    }

    public function test_shared_content_delete_deletes_shared_lists_for_the_members(): void
    {
        $member = User::factory()->create();
        $housemate = User::factory()->create();
        $list = $this->createList($this->user, 'Geteilt', $member);
        $household = Household::create(['name' => 'WG']);
        $household->addUser($this->user, Household::ADMIN);
        $household->addUser($housemate);
        $viaHousehold = $this->createList($this->user, 'WG-Liste');
        $this->share($viaHousehold, $household, $this->user);
        $this->assertFalse($this->pulled($member, $list->id)['_deleted']);
        $this->assertFalse($this->pulled($housemate, $viaHousehold->id)['_deleted']);

        $this->deleteAppUser($this->user, sharedContent: 'delete')->assertOk()->assertExactJson(['result' => 'deleted']);

        $this->assertModelMissing($this->user);
        // Deleted for everybody; the members' devices get the deletions.
        $this->assertSoftDeleted($list);
        $this->assertSoftDeleted($viaHousehold);
        $this->assertTrue($this->pulled($member, $list->id)['_deleted']);
        $this->assertTrue($this->pulled($housemate, $viaHousehold->id)['_deleted']);
        // The household is left as before (it is no content of the user).
        $this->assertSame(Household::ADMIN, $household->fresh()->roleOf($housemate));
    }

    public function test_shared_content_transfer_hands_shared_lists_over_to_the_best_member(): void
    {
        $early = User::factory()->create();
        $late = User::factory()->create();
        $housemate = User::factory()->create();
        $household = Household::create(['name' => 'WG']);
        $household->addUser($this->user, Household::ADMIN);
        $household->addUser($housemate);

        // Household members first, then direct ones: the direct members win, the earlier one first.
        $this->travel(-3)->days();
        $list = $this->createList($this->user, 'Geteilt');
        $this->share($list, $household, $this->user);
        $this->travelBack();
        $this->travel(-2)->days();
        $list->addMember($early);
        $this->travelBack();
        $list->addMember($late);
        $completion = $this->complete($this->task($list), $this->user);
        // Only household members: the household member takes over and keeps the list.
        $viaHousehold = $this->createList($this->user, 'WG-Liste');
        $this->share($viaHousehold, $household, $this->user);
        $private = $this->createList($this->user, 'Privat');

        $this->deleteAppUser($this->user, sharedContent: 'transfer')->assertOk()->assertExactJson(['result' => 'deleted']);

        $this->assertModelMissing($this->user);
        $this->assertNotSoftDeleted($list);
        $this->assertSame($early->id, $list->fresh()->owner_id);
        $this->assertTrue($this->pulled($early, $list->id)['is_owner']);
        $this->assertFalse($this->pulled($late, $list->id)['_deleted']);
        $this->assertFalse($this->pulled($housemate, $list->id)['_deleted']);
        // History and ranking stay (without the user).
        $this->assertNull($completion->fresh()->user_id);

        $this->assertNotSoftDeleted($viaHousehold);
        $this->assertSame($housemate->id, $viaHousehold->fresh()->owner_id);
        $this->assertTrue($viaHousehold->fresh()->memberships()->where('user_id', $housemate->id)->value('direct'));
        $this->assertTrue($this->pulled($housemate, $viaHousehold->id)['is_owner']);
        // Private lists go in any mode.
        $this->assertNull(TaskList::withTrashed()->find($private->id));
    }

    public function test_the_heir_is_the_lowest_user_id_on_equal_memberships(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $this->freezeTime();
        $list = $this->createList($this->user, 'Geteilt', $second, $first);

        $this->deleteAppUser($this->user, sharedContent: 'transfer')->assertOk();

        $this->assertSame(min($first->id, $second->id), $list->fresh()->owner_id);
    }

    public function test_unknown_shared_content_is_the_default(): void
    {
        $member = User::factory()->create();
        $list = $this->createList($this->user, 'Geteilt', $member);

        $this->deleteAppUser($this->user, sharedContent: 'archive')->assertOk()->assertExactJson(['result' => 'deleted']);

        $this->assertSoftDeleted($list);
        $this->assertTrue($this->pulled($member, $list->id)['_deleted']);
    }

    public function test_user_deleted_honours_shared_content(): void
    {
        config(['entitlements.driver' => 'account-manager']);
        $linked = User::factory()->linked('sub-9')->create();
        $member = User::factory()->create();
        $handedOver = $this->createList($linked, 'Übergeben', $member);
        $kept = User::factory()->linked('sub-10')->create();
        $deleted = $this->createList($kept, 'Gelöscht', $member);

        $this->webhook('user.deleted', ['user' => ['sub' => 'sub-9'], 'shared_content' => 'transfer'])->assertNoContent();
        $this->webhook('user.deleted', ['user' => ['sub' => 'sub-10']])->assertNoContent();

        $this->assertModelMissing($linked);
        $this->assertSame($member->id, $handedOver->fresh()->owner_id);
        $this->assertFalse($this->pulled($member, $handedOver->id)['_deleted']);
        $this->assertModelMissing($kept);
        $this->assertSoftDeleted($deleted);
        $this->assertTrue($this->pulled($member, $deleted->id)['_deleted']);
        $this->assertCount(1, $this->reportedDeletions($linked));
    }
}
