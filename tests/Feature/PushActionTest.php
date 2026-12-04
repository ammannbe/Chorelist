<?php

namespace Tests\Feature;

use App\Models\Completion;
use App\Models\Task;
use App\Models\TaskList;
use App\Models\User;
use App\Notifications\TaskReminder;
use App\Support\PushActions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\WebPushMessage;
use Tests\TestCase;

class PushActionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private TaskList $list;

    protected function setUp(): void
    {
        parent::setUp();
        // Wednesday, 4 November 2026, 09:00 in Zurich.
        Carbon::setTestNow(Carbon::parse('2026-11-04 09:00', 'Europe/Zurich'));

        $this->user = User::factory()->create(['timezone' => 'Europe/Zurich']);
        $this->list = new TaskList(['name' => 'WG']);
        $this->list->id = (string) Str::uuid();
        $this->list->owner()->associate($this->user)->save();
        $this->list->addMember($this->user);
    }

    private function task(array $attributes = []): Task
    {
        $task = new Task(['title' => 'Bad putzen', 'points' => 3, 'mode' => 'fixed', 'rrule' => 'FREQ=WEEKLY;BYDAY=MO', 'starts_on' => '2026-11-01', ...$attributes]);
        $task->id = (string) Str::uuid();
        $task->taskList()->associate($this->list)->save();

        return $task;
    }

    private function act(string $action, Task $task, ?string $occurrence, ?User $user = null)
    {
        return $this->postJson(PushActions::url($action, $user ?? $this->user, $task, $occurrence));
    }

    public function test_done_completes_the_occurrence_for_the_user(): void
    {
        // Due since Monday 2 November (window 7 days: still open today).
        $task = $this->task();

        $this->act('done', $task, '2026-11-02')->assertOk()->assertJson(['result' => 'done']);

        $completion = Completion::find(Completion::occurrenceId($task->id, '2026-11-02'));
        $this->assertSame('done', $completion->type);
        $this->assertSame('2026-11-04', $completion->done_on->format('Y-m-d'));
        $this->assertSame(3, $completion->points);
        $this->assertTrue($completion->user->is($this->user));

        $this->act('done', $task, '2026-11-02')->assertOk()->assertJson(['result' => 'already']);
        $this->assertSame(1, Completion::count());
    }

    public function test_postpone_moves_the_occurrence_to_tomorrow(): void
    {
        $task = $this->task();

        $this->act('postpone', $task, '2026-11-02')->assertOk()->assertJson(['result' => 'done']);

        $completion = Completion::find(Completion::occurrenceId($task->id, '2026-11-02'));
        $this->assertSame('postponed', $completion->type);
        $this->assertSame('2026-11-05', $completion->postponed_to->format('Y-m-d'));
        $this->assertSame(0, $completion->points);

        $this->act('postpone', $task, '2026-11-02')->assertOk()->assertJson(['result' => 'already']);
    }

    public function test_an_occurrence_that_has_not_started_cannot_be_postponed(): void
    {
        $task = $this->task();
        $this->act('done', $task, '2026-11-02')->assertOk();

        $this->act('postpone', $task, '2026-11-09')->assertStatus(422);
        $this->assertSame(1, Completion::count());
    }

    public function test_on_demand_task_is_done_once_per_notification(): void
    {
        $task = $this->task(['mode' => 'on_demand', 'rrule' => null, 'remind_after_days' => 3]);

        $this->act('done', $task, null)->assertOk()->assertJson(['result' => 'done']);
        $this->act('done', $task, null)->assertOk()->assertJson(['result' => 'already']);
        $this->assertSame(1, Completion::count());
        $this->assertNull(Completion::first()->occurrence);
    }

    public function test_an_outdated_notification_is_refused(): void
    {
        // The next occurrence is open since Monday; a button of an older notification names a past one.
        $task = $this->task();

        $this->act('done', $task, '2026-10-26')->assertStatus(409)->assertJson(['result' => 'outdated']);
        $this->assertSame(0, Completion::count());
    }

    public function test_a_changed_url_is_refused(): void
    {
        $task = $this->task();
        $url = PushActions::url('done', $this->user, $task, '2026-11-02');

        $this->postJson(str_replace('2026-11-02', '2026-11-01', $url))->assertForbidden();
        $this->postJson(preg_replace('/signature=[0-9a-f]+/', 'signature=abc', $url))->assertForbidden();
        $this->travel(PushActions::VALID_DAYS + 1)->days();
        $this->postJson($url)->assertForbidden();
        $this->assertSame(0, Completion::count());
    }

    public function test_users_without_access_to_the_list_are_refused(): void
    {
        $task = $this->task();
        $stranger = User::factory()->create();

        $this->act('done', $task, '2026-11-02', $stranger)->assertForbidden();
        $this->assertSame(0, Completion::count());
    }

    public function test_the_push_notification_carries_the_buttons(): void
    {
        $task = $this->task();
        $state = ['occurrence' => '2026-11-02', 'start' => '2026-11-02', 'due' => '2026-11-09', 'status' => 'due', 'last_done' => null];

        $payload = $this->payload(new TaskReminder($task, 'before', $state, 0));
        $this->assertSame(['done', 'postpone'], array_column($payload['actions'], 'action'));
        $this->assertSame(['done', 'postpone'], array_keys($payload['data']['actions']));
        $this->postJson($payload['data']['actions']['done'])->assertOk();

        // Not started yet: only "Done".
        $payload = $this->payload(new TaskReminder($task, 'before', [...$state, 'occurrence' => '2026-11-09'], 5));
        $this->assertSame(['done'], array_column($payload['actions'], 'action'));

        // On demand tasks have no occurrence to postpone.
        $payload = $this->payload(new TaskReminder($task, 'on_demand', ['occurrence' => null, 'start' => null, 'due' => null, 'status' => 'on_demand', 'last_done' => null], 5));
        $this->assertSame(['done'], array_column($payload['actions'], 'action'));
    }

    private function payload(TaskReminder $notification): array
    {
        /** @var WebPushMessage $message */
        $message = $notification->toWebPush($this->user, $notification);

        return $message->toArray();
    }
}
