<?php

namespace App\Services;

use App\Models\Household;
use App\Models\Membership;
use App\Models\TaskList;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Deletes an account ("Delete account" in the settings, the webhooks user.deleted and app_user.deleted of the
 * AccountManager, docs/ENTITLEMENTS-API.md 5.2):
 *
 * - own lists without other members are deleted for good (with their tasks, completions and history: no other
 *   device needs a tombstone); shared ones follow the mode of this deletion (mode():
 *   `shared_content` of the webhooks, otherwise DEFAULT_MODE): "delete" deletes them for all members (the
 *   deleted list stays as tombstone, `owner_id` becomes null, so the members' devices drop it), "transfer" hands
 *   them over to another member (direct members first, then the longest membership, then the lowest user id);
 * - memberships in other users' lists end like leaving; completions there stay (without the user), so their
 *   ranking keeps its history;
 * - households are left: another member takes over as admin, empty households are deleted (mirrored ones: only
 *   leaving, the AccountManager decides);
 * - sessions (database driver), password reset tokens and push subscriptions go; passkeys, absences, invitations
 *   and the entitlement snapshot cascade with the user.
 */
class UserDeletion
{
    public const TRANSFER = 'transfer';

    public const DELETE = 'delete';

    /**
     * Without a choice (settings, webhooks without `shared_content`): shared lists are deleted for all members,
     * as before the choice existed.
     */
    public const DEFAULT_MODE = self::DELETE;

    /**
     * The mode for shared lists: a valid choice wins, anything else (null, unknown values of later extensions)
     * is the default.
     */
    public static function mode(?string $choice = null): string
    {
        return in_array($choice, [self::TRANSFER, self::DELETE], true) ? $choice : self::DEFAULT_MODE;
    }

    /**
     * @param  string|null  $sharedContent  "transfer" | "delete" chosen for this deletion; null = DEFAULT_MODE
     */
    public function delete(User $user, ?string $sharedContent = null): void
    {
        $transfer = self::mode($sharedContent) === self::TRANSFER;

        DB::transaction(function () use ($user, $transfer) {
            // Lists first: leaving the households afterwards unshares only the lists the user still owns.
            TaskList::where('owner_id', $user->id)->get()->each(fn (TaskList $list) => $this->handOverOrDelete($list, $user, $transfer));
            $user->households()->get()->each(fn (Household $household) => $household->removeUser($user, handOver: ! $household->isMirrored()));
            $user->memberships()->get()->each(fn (Membership $membership) => $membership->taskList?->removeMember($user));

            // Other devices are signed out (database session driver).
            if (config('session.driver') === 'database') {
                DB::connection(config('session.connection'))
                    ->table(config('session.table', 'sessions'))
                    ->where('user_id', $user->id)
                    ->delete();
            }

            DB::table(config('auth.passwords.users.table', 'password_reset_tokens'))->where('email', $user->email)->delete();
            // Morph relation without foreign key.
            $user->pushSubscriptions()->delete();

            $user->delete();
        });
    }

    private function handOverOrDelete(TaskList $list, User $user, bool $transfer): void
    {
        $next = Membership::where('task_list_id', $list->id)
            ->where('user_id', '!=', $user->id)
            ->orderByDesc('direct')
            ->orderBy('created_at')
            ->orderBy('user_id')
            ->first();

        if ($next === null) {
            // Private: tasks, completions, activities and invitations cascade.
            $list->forceDelete();

            return;
        }

        if (! $transfer) {
            // Deleted for everybody; owner_id becomes null with the user, the list stays as tombstone.
            $list->delete();
            $list->touchForMembers();

            return;
        }

        $list->owner_id = $next->user_id;
        $list->version++;
        $list->save();

        // The new owner keeps the list even if a household share ends later.
        $next->direct = true;
        $next->save();

        $list->memberships()->where('user_id', $user->id)->delete();
        $list->touchForMembers();
    }
}
