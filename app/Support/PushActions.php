<?php

namespace App\Support;

use App\Entitlements\Entitlements;
use App\Models\Completion;
use App\Models\Task;
use App\Models\User;
use App\Sync\CompletionResource;
use Illuminate\Support\Facades\URL;
use Ramsey\Uuid\Uuid;

/**
 * Action buttons of the reminder push notifications ("Done", "Tomorrow"). The service worker cannot reach
 * the RxDB database, so it posts to a signed URL (no session, no CSRF) and the server writes the completion
 * through the same code as the sync push (CompletionResource), so rules, points, history and notifications
 * stay the same. The app picks the change up on its next pull.
 */
class PushActions
{
    public const DONE = 'done';

    public const POSTPONE = 'postpone';

    public const ACTIONS = [self::DONE, self::POSTPONE];

    /** How long the buttons of a notification work. */
    public const VALID_DAYS = 3;

    /**
     * Signed URL of an action for exactly this user, task and occurrence (null: on demand task).
     */
    public static function url(string $action, User $user, Task $task, ?string $occurrence): string
    {
        return URL::temporarySignedRoute('push-actions.store', now()->addDays(self::VALID_DAYS), array_filter([
            'action' => $action,
            'user' => $user->id,
            'task' => $task->id,
            'occurrence' => $occurrence,
        ], fn ($value) => $value !== null));
    }

    /**
     * @return array{0: int, 1: string} HTTP status and result: `done`, `already`, `outdated` (the task moved
     *                                  on since the notification), `refused`
     */
    public static function perform(User $user, Task $task, string $action, ?string $occurrence): array
    {
        if (! $user->hasVerifiedEmail() || ! Entitlements::allowsAccess($user)
            || $task->trashed() || $task->archived
            || ! $user->accessibleListIds()->whereKey($task->task_list_id)->exists()) {
            return [403, 'refused'];
        }

        $id = $occurrence !== null ? Completion::occurrenceId($task->id, $occurrence) : null;
        $existing = $id !== null ? Completion::withTrashed()->find($id) : null;
        $today = Schedule::today($user->timezone);
        $tomorrow = Schedule::addDays($today, 1);

        if ($existing !== null && (in_array($existing->type, Completion::SCORED, true)
            || ($action === self::POSTPONE && $existing->type === 'postponed' && $existing->postponed_to?->format('Y-m-d') >= $tomorrow))) {
            return [200, 'already'];
        }

        [$plain, $completions] = Schedule::fromModel($task->loadMissing('completions'));
        $state = Schedule::state($plain, $completions, $today);
        if (($state['occurrence'] ?? null) !== $occurrence) {
            return [409, 'outdated'];
        }

        if ($action === self::POSTPONE && ($occurrence === null || $occurrence >= $tomorrow)) {
            return [422, 'refused'];
        }
        if ($id === null) {
            // On demand: done today already (a replayed button), otherwise one completion per last done date.
            if (($state['last_done'] ?? null) === $today) {
                return [200, 'already'];
            }
            $id = Uuid::uuid5(Uuid::NAMESPACE_URL, "{$task->id}:push:".($state['last_done'] ?? 'never'))->toString();
            $existing = Completion::withTrashed()->find($id);
            if ($existing !== null && in_array($existing->type, Completion::SCORED, true)) {
                return [200, 'already'];
            }
        }

        $conflicts = (new CompletionResource)->push($user, [[
            'assumedMasterState' => $existing ? ['version' => $existing->version] : null,
            'newDocumentState' => [
                'id' => $id,
                'task_id' => $task->id,
                'user_email' => $user->email,
                'occurrence' => $occurrence,
                'done_on' => $today,
                'type' => $action === self::POSTPONE ? 'postponed' : 'done',
                'postponed_to' => $action === self::POSTPONE ? $tomorrow : null,
                'note' => null,
                'version' => ($existing?->version ?? 0) + 1,
            ],
        ]]);

        return $conflicts === [] ? [200, 'done'] : [409, 'outdated'];
    }
}
