<?php

use App\Announcements\AnnouncementDelivery;
use App\Announcements\Announcements;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\Auth\OidcController;
use App\Http\Controllers\HouseholdController;
use App\Http\Controllers\HouseholdInvitationController;
use App\Http\Controllers\HouseholdMemberController;
use App\Http\Controllers\IcalController;
use App\Http\Controllers\InviteController;
use App\Http\Controllers\ListHouseholdController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\ManifestController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\PreferenceController;
use App\Http\Controllers\PushActionController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\SyncController;
use App\Models\Household;
use App\Support\PushActions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// App shell: public and cacheable by the service worker, all data is loaded client side.
Route::view('/', 'app')->name('home');

// Web app manifest with APP_NAME (public/site.webmanifest is the template). No session: browsers fetch it without
// cookies and often.
Route::get('manifest.webmanifest', ManifestController::class)->withoutMiddleware('web')->name('manifest');

Route::put('locale', [LocaleController::class, 'update'])->name('locale.update');

// Optional OpenID Connect login (config/login.php).
Route::middleware('throttle:20,1')->group(function () {
    Route::get('auth/oidc/redirect', [OidcController::class, 'redirect'])->name('oidc.redirect');
    Route::get('auth/oidc/callback', [OidcController::class, 'callback'])->name('oidc.callback');
});

// Calendar subscription, authenticated by the secret token in the URL.
Route::get('ical/{token}.ics', [IcalController::class, 'show'])->middleware('throttle:60,1')->name('ical.show');

// Unsubscribe link of the announcement mails (signed, no login). The POST is also the one-click unsubscribe of mail
// clients (List-Unsubscribe-Post), so it is excluded from the CSRF check (bootstrap/app.php).
Route::middleware(['signed', 'throttle:20,1'])->group(function () {
    Route::get('announcements/unsubscribe/{user}', [AnnouncementController::class, 'unsubscribeForm'])->name('announcements.unsubscribe');
    Route::post('announcements/unsubscribe/{user}', [AnnouncementController::class, 'unsubscribe'])->name('announcements.unsubscribe.store');
});

// Buttons of the reminder notifications (public/push-sw.js): signed URL instead of session and CSRF (bootstrap/app.php).
Route::post('push-actions/{action}/{user}/{task}', [PushActionController::class, 'store'])
    ->whereIn('action', PushActions::ACTIONS)
    ->middleware(['signed', 'throttle:30,1'])
    ->name('push-actions.store');

Route::middleware('auth')->group(function () {
    Route::get('me', fn (Request $request) => [
        'email' => $request->user()->email,
        'name' => $request->user()->name,
        // Profile picture from the OIDC login (App\Auth\OidcAvatar), linked accounts only; the app shell shows it.
        'avatar_url' => $request->user()->isLinkedToOidc() ? $request->user()->avatar_url : null,
        'verified' => $request->user()->hasVerifiedEmail(),
        // Linked to the OIDC login: no password and no passkeys (App\Auth\OidcAccount).
        'linked' => $request->user()->isLinkedToOidc(),
        // "Manage account" in the settings (AccountController).
        'account' => AccountController::state($request->user()),
        // Result of a redirect to the provider (linking, confirming), shown once by the settings.
        'notice' => $request->session()->pull(AccountController::NOTICE),
        'locale' => $request->user()->locale,
        'timezone' => $request->user()->timezone,
        'preferences' => $request->user()->preferences(),
        'notification_kinds' => PreferenceController::NOTIFICATIONS,
        'vapid_public_key' => config('webpush.vapid.public_key'),
        'push_devices' => $request->user()->pushSubscriptions()->count(),
        'ical_url' => IcalController::url($request->user()),
        // For sharing lists with a household, and a hint about open invitations.
        'households' => $request->user()->households()->orderBy('name')->get()
            ->map(fn (Household $household) => ['id' => $household->uuid, 'name' => $household->name, 'role' => $household->pivot->role])->all(),
        'household_invitations' => $request->user()->householdInvitations()->count(),
        // Announcements of the AccountManager (bell, banner, push via the notification kind "announcement", email
        // setting), null without the driver.
        'announcements' => Announcements::enabled() ? ['emails' => $request->user()->announcement_emails ?? AnnouncementDelivery::EMAILS_MAINTENANCE] : null,
    ])->name('me');
    Route::put('preferences', [PreferenceController::class, 'update'])->name('preferences.update');

    // "Manage account" in the settings (JSON, needs a connection); the former account page redirects there.
    Route::get('account', [AccountController::class, 'show'])->name('account');
    Route::delete('account', [AccountController::class, 'destroy'])->middleware('throttle:5,1')->name('account.destroy');
    Route::get('account/passkeys', [AccountController::class, 'passkeys'])->name('account.passkeys');
    Route::post('account/oidc', [OidcController::class, 'link'])->middleware('throttle:5,1')->name('oidc.link');
    Route::delete('account/oidc', [OidcController::class, 'destroy'])->name('oidc.unlink');
    // "Later" on the banner "Link with …" (AUTH_OIDC_NUDGE).
    Route::post('account/oidc-nudge', [AccountController::class, 'dismissOidcNudge'])->middleware('throttle:30,1')->name('oidc.nudge.dismiss');

    // Announcements (bell, banner): offline the app shows the last answer kept on the device.
    Route::get('announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
    Route::post('announcements/reads', [AnnouncementController::class, 'update'])->middleware('throttle:60,1')->name('announcements.reads');
    Route::put('announcements/emails', [AnnouncementController::class, 'updateEmails'])->middleware('throttle:30,1')->name('announcements.emails');

    // Invitation links work before the email address is verified (the link proves the invitation).
    Route::get('invite/{token}', [InviteController::class, 'show'])->name('invites.show');
    Route::post('invite/{token}', [InviteController::class, 'accept'])->middleware('throttle:20,1')->name('invites.accept');

    Route::middleware('verified')->group(function () {
        Route::get('sync/{collection}/pull', [SyncController::class, 'pull'])->name('sync.pull');
        Route::post('sync/{collection}/push', [SyncController::class, 'push'])->name('sync.push');

        Route::post('lists/{list}/members', [MemberController::class, 'store'])->middleware('throttle:20,1')->name('members.store');
        Route::delete('lists/{list}/members/{email}', [MemberController::class, 'destroy'])->name('members.destroy');
        Route::post('lists/{list}/invites', [InviteController::class, 'store'])->middleware('throttle:20,1')->name('invites.store');
        Route::delete('lists/{list}/invites', [InviteController::class, 'destroy'])->name('invites.destroy');
        Route::post('lists/{list}/households', [ListHouseholdController::class, 'store'])->name('list-households.store');
        Route::delete('lists/{list}/households/{household}', [ListHouseholdController::class, 'destroy'])->name('list-households.destroy');

        // Households (server rendered, config/households.php).
        Route::get('households', [HouseholdController::class, 'index'])->name('households.index');
        Route::post('households', [HouseholdController::class, 'store'])->middleware('throttle:20,1')->name('households.store');
        Route::get('households/{household}', [HouseholdController::class, 'show'])->name('households.show');
        Route::patch('households/{household}', [HouseholdController::class, 'update'])->name('households.update');
        Route::delete('households/{household}', [HouseholdController::class, 'destroy'])->name('households.destroy');
        Route::patch('households/{household}/members/{member}', [HouseholdMemberController::class, 'update'])->name('households.members.update');
        Route::delete('households/{household}/members/{member}', [HouseholdMemberController::class, 'destroy'])->name('households.members.destroy');
        Route::post('households/{household}/invitations', [HouseholdInvitationController::class, 'store'])->middleware('throttle:20,1')->name('households.invitations.store');
        Route::delete('households/{household}/invitations/{invitation}', [HouseholdInvitationController::class, 'destroy'])->name('households.invitations.destroy');
        // Invitations for the user: link in the mail, or from the households page.
        Route::get('household-invitations/{token}', [HouseholdInvitationController::class, 'show'])->name('household-invitations.show');
        Route::post('household-invitations/{token}', [HouseholdInvitationController::class, 'acceptToken'])->middleware('throttle:20,1')->name('household-invitations.accept-token');
        Route::post('household-invitations/{invitation}/accept', [HouseholdInvitationController::class, 'acceptOpen'])->middleware('throttle:20,1')->name('household-invitations.accept');
        Route::delete('household-invitations/{invitation}', [HouseholdInvitationController::class, 'decline'])->name('household-invitations.decline');

        Route::post('push-subscriptions', [PushSubscriptionController::class, 'store'])->name('push.store');
        Route::delete('push-subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push.destroy');

        Route::post('ical', [IcalController::class, 'store'])->name('ical.store');
        Route::delete('ical', [IcalController::class, 'destroy'])->name('ical.destroy');
    });
});
