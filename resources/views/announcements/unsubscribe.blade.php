{{-- Unsubscribe link of the announcement mails (signed, App\Http\Controllers\AnnouncementController). --}}
<x-guest-layout :title="__('News by email')">
    @if ($done)
        <p class="mb-6 text-sm">{{ __('You no longer get news of :app by email.', ['app' => config('app.name')]) }}</p>
        <p class="text-sm text-stone-500">{{ __('You can turn them on again in the notification settings of the app.') }}</p>
    @else
        <p class="mb-2 text-sm">{{ __('Unsubscribe :email from the news of :app by email?', ['email' => $user->email, 'app' => config('app.name')]) }}</p>
        <p class="mb-6 text-sm text-stone-500">{{ __('This also stops the maintenance notices. Reminders and other notifications stay as set.') }}</p>

        {{-- Same signed URL; the route also takes the one-click POST of mail clients (no CSRF token there). --}}
        <form method="POST" action="{{ request()->fullUrl() }}">
            @csrf
            <x-button>{{ __('Unsubscribe') }}</x-button>
        </form>
    @endif

    <p class="mt-6 text-sm">
        <a class="underline" href="/">{{ __('Open :app', ['app' => config('app.name')]) }}</a>
    </p>
</x-guest-layout>
