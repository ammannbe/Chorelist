{{--
    Search in the task views (resources/js/task-search.js, a mixin of the root component; Shoppinglist's <x-item-search>
    is the same pattern): the magnifier (`[data-task-search-fab]`, left of the «+» on the tasks tab, in its place on the
    history and collection dates tab) opens this bar, docked at the bottom (a non-modal <dialog>: back closes it,
    layers.js; above the tab bar, on top of the on-screen keyboard with `taskSearchInset` from `watchViewport`; toasts
    move above it with `--task-search-space`). Typing filters the shown view live, combined with the filter and sort
    popovers; the shared search field keeps its ✕ («Suche leeren», hidden while the keyboard is shown), the ✕ on the
    right («Suche schliessen»), Escape and back close the bar and clear the search, an empty field that loses the focus
    closes it too. Enter (enterkeyhint «search») only hides the keyboard. Once in the app shell, root scope (x-ref).
--}}
<dialog x-ref="taskSearch" class="search-bar" data-task-search :aria-label="taskSearchLabel"
    :style="{ bottom: taskSearchInset ? `${taskSearchInset}px` : null }"
    @close="taskSearchClosed()" @keydown.escape.prevent.stop="closeTaskSearch({ focus: true })" @focusout="taskSearchBlurred()">
    <form class="search-bar-card flex items-center gap-1" role="search" @submit.prevent="$event.target.querySelector('input')?.blur()">
        <x-search-field model="taskQuery" wrapper="min-w-0 flex-1" class="h-11" data-task-search-input autocomplete="off" autocorrect="off" enterkeyhint="search"
            x-bind:placeholder="taskSearchLabel" x-bind:aria-label="taskSearchLabel" />
        <button type="button" class="icon-button m-0 shrink-0 text-stone-500" data-task-search-close @pointerdown.prevent @mousedown.prevent @click="closeTaskSearch({ focus: true })"
            :aria-label="$t('Close search')" :title="$t('Close search')">
            <svg viewBox="0 0 24 24" class="size-5" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
        </button>
    </form>
</dialog>
