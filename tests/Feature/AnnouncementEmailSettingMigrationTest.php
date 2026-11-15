<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The mail channel of the notification kind "announcement" and the opt-out flag become one setting
 * users.announcement_emails (all | maintenance | none).
 */
class AnnouncementEmailSettingMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_former_opt_in_and_opt_out_are_migrated(): void
    {
        $optedIn = User::factory()->create();
        $pushOnly = User::factory()->create();
        $optedOut = User::factory()->create();
        $untouched = User::factory()->create();
        $this->migration('migrate:rollback');

        $preferences = fn (array $values) => json_encode(['theme' => 'dark', ...$values]);
        DB::table('users')->where('id', $optedIn->id)->update(['preferences' => $preferences(['notifications' => ['reminder' => ['push'], 'announcement' => ['push', 'mail']]])]);
        DB::table('users')->where('id', $pushOnly->id)->update(['preferences' => $preferences(['notifications' => ['announcement' => ['push']]])]);
        DB::table('users')->where('id', $optedOut->id)->update(['preferences' => $preferences(['notifications' => ['announcement' => []], 'announcement_mail_opt_out' => true])]);
        DB::table('users')->where('id', $untouched->id)->update(['preferences' => null]);

        $this->migration('migrate');

        $this->assertSame('all', $optedIn->fresh()->announcement_emails);
        $this->assertSame(['push'], $optedIn->fresh()->preferences['notifications']['announcement'], 'push stays, mail is the setting now');
        $this->assertSame(['push'], $optedIn->fresh()->preferences['notifications']['reminder']);
        $this->assertSame('dark', $optedIn->fresh()->preferences['theme']);
        $this->assertSame('maintenance', $pushOnly->fresh()->announcement_emails);
        $this->assertSame('none', $optedOut->fresh()->announcement_emails, 'unsubscribed stays unsubscribed');
        $this->assertArrayNotHasKey('announcement_mail_opt_out', $optedOut->fresh()->preferences);
        $this->assertSame('maintenance', $untouched->fresh()->announcement_emails);
    }

    /**
     * Runs only this migration down (migrate:rollback) or up again (migrate).
     */
    private function migration(string $command): void
    {
        $this->artisan($command, ['--path' => database_path('migrations/2026_11_21_090000_add_announcement_emails_to_users_table.php'), '--realpath' => true, '--force' => true])->assertSuccessful();
    }
}
