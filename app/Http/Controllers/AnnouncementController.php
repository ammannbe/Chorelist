<?php

namespace App\Http\Controllers;

use App\Announcements\AnnouncementDelivery;
use App\Announcements\Announcements;
use App\Models\Announcement;
use App\Models\AnnouncementRead;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Announcements of the AccountManager in the app (ANNOUNCEMENTS_DRIVER=account-manager): bell + "News" (in_app) and
 * the banner. The app shell keeps the last answer on the device (offline readable, resources/js/announcements.js)
 * and sends read/dismissed when online. Unsubscribing from the mails works without login (signed link).
 */
class AnnouncementController extends Controller
{
    /**
     * Visible announcements of the user (newest first) in their language, with read/dismissed.
     */
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! Announcements::enabled()) {
            return response()->json(['enabled' => false, 'announcements' => []]);
        }

        $announcements = Announcement::query()->visibleTo($user)->orderByDesc('publish_at')->orderByDesc('id')->limit(100)->get()
            ->filter(fn (Announcement $announcement) => $announcement->hasChannel('in_app') || $announcement->hasChannel('banner'));
        $reads = AnnouncementRead::query()->where('user_id', $user->id)->whereIn('announcement_id', $announcements->pluck('id'))->get()->keyBy('announcement_id');

        return response()->json([
            'enabled' => true,
            'announcements' => $announcements->map(fn (Announcement $announcement) => $announcement->toClient($reads->get($announcement->id)))->values()->all(),
        ]);
    }

    /**
     * Marks announcements as read (the list was opened) or dismissed (banner closed). Unknown or invisible
     * UUIDs are ignored (deleted meanwhile).
     */
    public function update(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'read' => ['sometimes', 'array', 'max:200'],
            'read.*' => ['uuid'],
            'dismissed' => ['sometimes', 'array', 'max:200'],
            'dismissed.*' => ['uuid'],
        ]);

        foreach (['read' => 'read_at', 'dismissed' => 'dismissed_at'] as $key => $column) {
            $uuids = array_map('strtolower', $validated[$key] ?? []);
            if ($uuids === []) {
                continue;
            }

            $ids = Announcement::query()->visibleTo($user)->whereIn('account_manager_uuid', $uuids)->pluck('id');
            foreach ($ids as $id) {
                $read = AnnouncementRead::query()->firstOrNew(['announcement_id' => $id, 'user_id' => $user->id]);
                $read->{$column} ??= now();
                // A dismissed banner counts as read.
                if ($column === 'dismissed_at') {
                    $read->read_at ??= now();
                }
                $read->save();
            }
        }

        return response()->noContent();
    }

    /**
     * "News by email" in the settings: all, only maintenance notices (default) or none.
     */
    public function updateEmails(Request $request): Response
    {
        $validated = $request->validate(['announcement_emails' => ['required', Rule::in(AnnouncementDelivery::EMAIL_SETTINGS)]]);

        /** @var User $user */
        $user = $request->user();
        $user->forceFill($validated)->save();

        return response()->noContent();
    }

    /**
     * Unsubscribe link of the announcement mails: confirmation page (a GET must not change anything, mail
     * scanners open links).
     */
    public function unsubscribeForm(User $user): View
    {
        return view('announcements.unsubscribe', ['user' => $user, 'done' => false]);
    }

    /**
     * Confirmed on the page or one-click by the mail client (List-Unsubscribe-Post, RFC 8058).
     */
    public function unsubscribe(Request $request, User $user): View|Response
    {
        AnnouncementDelivery::unsubscribe($user);

        if ($request->has('List-Unsubscribe')) {
            return response()->noContent();
        }

        return view('announcements.unsubscribe', ['user' => $user, 'done' => true]);
    }
}
