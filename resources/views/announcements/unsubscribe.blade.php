{{-- Unsubscribe link of the announcement mails (signed, App\Http\Controllers\AnnouncementController). --}}
<x-guest-layout :title="__('News by email')">
    @if ($done)
        <p class="mb-6 text-sm">{{ __('You will no longer get news by email from :app, also no maintenance notices.', ['app' => config('app.name')]) }}</p>
        <p class="text-sm text-stone-500">{{ __('You can turn them on again in the settings of the app.') }}</p>
    @else
        <p class="mb-2 text-sm">{{ __('Unsubscribe :email from news by email (including maintenance notices)?', ['email' => $user->email]) }}</p>
        <p class="mb-6 text-sm text-stone-500">{{ __('Reminders and other notifications stay as set.') }}</p>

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
