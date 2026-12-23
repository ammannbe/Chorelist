@props(['name', 'label', 'active' => 'false', 'icon' => 'filter'])

{{-- Filter or sort button next to the list switcher with a compact popover below it (app.js `togglePopover`, one open
     at a time, `openPopover`): a 44 px icon button with aria-expanded, a dot while `active` (a choice other than the
     default), closed by a tap outside, Escape (focus back to the button), the back gesture (layers.js) and a route
     change. The slot is the panel (radio groups, selects, a «Zurücksetzen» row). `label`/`active` are JS expressions. --}}
<div {{ $attributes->merge(['class' => 'relative shrink-0']) }} x-id="['popover']"
    @click.outside="openPopover === '{{ $name }}' && closePopover()" @keydown.escape.stop="openPopover === '{{ $name }}' && closePopover(true)">
    <button type="button" data-{{ $name }}-button class="icon-button relative text-stone-600" :class="openPopover === '{{ $name }}' && 'bg-stone-100'"
        @click="togglePopover('{{ $name }}', $el)" :aria-expanded="openPopover === '{{ $name }}'" :aria-controls="$id('popover')"
        :aria-label="({{ $active }}) ? `${ {{ $label }} } (${$t('active')})` : {{ $label }}" :title="{{ $label }}">
        @if ($icon === 'sort')
            <svg viewBox="0 0 24 24" class="size-6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 4v16M3.5 16.5L7 20l3.5-3.5"/><path d="M17 20V4M13.5 7.5L17 4l3.5 3.5"/></svg>
        @else
            <svg viewBox="0 0 24 24" class="size-6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h16l-6.2 7.4V18l-3.6 2v-7.6z"/></svg>
        @endif
        <span x-show="{{ $active }}" class="absolute top-2 right-2 size-2.5 rounded-full bg-sky-600 ring-2 ring-white" aria-hidden="true"></span>
    </button>
    <div x-show="openPopover === '{{ $name }}'" x-transition.opacity.duration.100ms data-popover-panel :id="$id('popover')" role="group" :aria-label="{{ $label }}"
        class="absolute top-full right-0 z-30 mt-2 max-h-[min(28rem,65dvh)] w-72 max-w-[calc(100vw-1.5rem)] space-y-3 overflow-y-auto rounded-lg border border-stone-200 bg-white p-3 text-sm shadow-lg">
        {{ $slot }}
    </div>
</div>
