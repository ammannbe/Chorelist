<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Announcement emails: one setting instead of the mail channel of the notification kind "announcement" plus the
     * opt-out flag (same model as Shoppinglist and RecipeManager): users.announcement_emails all | maintenance
     * (default) | none. Mail checked → all, unsubscribed (opt-out) → none, else maintenance. Push stays a channel of
     * the notification kind.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('announcement_emails', 20)->default('maintenance');
        });

        DB::table('users')->whereNotNull('preferences')->orderBy('id')->each(function (object $user): void {
            $preferences = json_decode((string) $user->preferences, true);
            if (! is_array($preferences)) {
                return;
            }

            $channels = $preferences['notifications']['announcement'] ?? null;
            $optedOut = (bool) ($preferences['announcement_mail_opt_out'] ?? false);
            $setting = match (true) {
                is_array($channels) && in_array('mail', $channels, true) => 'all',
                $optedOut => 'none',
                default => 'maintenance',
            };

            if (is_array($channels)) {
                $preferences['notifications']['announcement'] = array_values(array_diff($channels, ['mail']));
            }
            unset($preferences['announcement_mail_opt_out']);

            DB::table('users')->where('id', $user->id)->update([
                'announcement_emails' => $setting,
                'preferences' => json_encode($preferences),
            ]);
        });
    }

    public function down(): void
    {
        DB::table('users')->whereIn('announcement_emails', ['all', 'none'])->orderBy('id')->each(function (object $user): void {
            $preferences = json_decode((string) ($user->preferences ?? 'null'), true) ?: [];

            if ($user->announcement_emails === 'all') {
                $channels = $preferences['notifications']['announcement'] ?? [];
                $preferences['notifications']['announcement'] = array_values(array_unique([...$channels, 'mail']));
            } else {
                $preferences['announcement_mail_opt_out'] = true;
            }

            DB::table('users')->where('id', $user->id)->update(['preferences' => json_encode($preferences)]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('announcement_emails');
        });
    }
};
