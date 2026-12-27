import { normalizeName } from './helpers.js';

// Search inside the task views (Benjamin 2026-12-27; Shoppinglist's item-search.js is the same pattern): a magnifier
// (`.fab-search`) left of the «+» on the tasks tab («Alle Aufgaben» and one list), in its place on the history and the
// collection dates tab (no «+» there), opens a compact bar docked at the bottom (<x-task-search>, on top of the
// on-screen keyboard). Typing filters the shown view live, combined with the filter and sort of the popovers: every
// word must appear in the title, notes, category or (all lists) the list's name of a task, in the history in the
// entry's text or who did it; case and accents are ignored (ä = a). ✕, Escape, back and another view close the bar
// and clear the search. Pure helpers are tested in tests/js/task-search.test.js; the mixin is spread into the root
// component (methods and plain state only, no getters).

/** Tab views with the magnifier (statistics have no task rows). */
export const SEARCH_VIEWS = ['home', 'list', 'history', 'collection'];

/** Whether the route shows the magnifier. */
export function taskSearchable(route) {
    return SEARCH_VIEWS.includes(route?.view);
}

/** Whether a search is typed. */
export function taskSearching(query) {
    return normalizeName(query) !== '';
}

/** Whether every word of the search appears in one of the texts (case, spaces and accents ignored). */
export function textMatches(texts, query) {
    const words = normalizeName(query).split(' ').filter(Boolean);
    const text = texts.filter(Boolean).map(normalizeName).join('\n');

    return words.every((word) => text.includes(word));
}

/**
 * Whether a task matches: title, notes, category and the given list name (shown in «Alle Aufgaben»).
 *
 * @param {{ title?: string, notes?: string|null, category?: string|null }} task
 * @param {string} query
 * @param {string|null} [listName]
 */
export function taskMatches(task, query, listName = null) {
    return textMatches([task?.title, task?.notes, task?.category, listName], query);
}

/** Tasks matching the search (all of them without one); `listName(task)` names the list where it is shown. */
export function searchTasks(tasks, query, listName = () => null) {
    if (!taskSearching(query)) return tasks;

    return tasks.filter((task) => taskMatches(task, query, listName(task)));
}

/** History entries ({ text, who }) matching the search. */
export function searchEntries(entries, query) {
    if (!taskSearching(query)) return entries;

    return entries.filter((entry) => textMatches([entry.text, entry.who], query));
}

/** Height (px) the on-screen keyboard covers: window height minus the visual viewport (and its offset), 0 without the API. */
export function keyboardInset({ windowHeight, viewportHeight = null, viewportTop = 0 }) {
    if (viewportHeight === null || !windowHeight) return 0;

    return Math.max(0, Math.round(windowHeight - viewportHeight - (viewportTop || 0)));
}

/**
 * Follows the visual viewport while the bar is open: `onChange(inset)` right away and on resize/scroll. Returns a
 * function that stops it (same as Shoppinglist's quick-add.js `watchViewport`).
 *
 * @param {Window} win
 * @param {(inset: number) => void} onChange
 */
export function watchViewport(win, onChange) {
    const viewport = win.visualViewport ?? null;
    const update = () => onChange(keyboardInset({ windowHeight: win.innerHeight, viewportHeight: viewport?.height ?? null, viewportTop: viewport?.offsetTop ?? 0 }));
    update();
    viewport?.addEventListener('resize', update);
    viewport?.addEventListener('scroll', update);
    win.addEventListener('resize', update);

    return () => {
        viewport?.removeEventListener('resize', update);
        viewport?.removeEventListener('scroll', update);
        win.removeEventListener('resize', update);
    };
}

/** Root component mixin (spread: methods and plain state only, no getters). */
export function taskSearchArea({ win = globalThis.window } = {}) {
    let stopViewport = null;

    return {
        // The bar is open (the magnifier and the «+» hide), the typed search and the keyboard inset while open.
        taskSearchOpen: false,
        taskQuery: '',
        taskSearchInset: 0,

        /** Whether the search applies to the shown view (only while the bar is open). */
        taskSearchActive() {
            return this.taskSearchOpen && taskSearchable(this.route) && taskSearching(this.taskQuery);
        },
        /** Tasks of the shown view filtered by the search; in «Alle Aufgaben» the list's name counts too. */
        searchedTasks(tasks) {
            if (!this.taskSearchActive()) return tasks;
            const named = !this.list;

            return searchTasks(tasks, this.taskQuery, (task) => (named ? this.listById(task.task_list_id)?.name ?? null : null));
        },
        /** History entries filtered by the search. */
        searchedEntries(entries) {
            return this.taskSearchActive() ? searchEntries(entries, this.taskQuery) : entries;
        },

        /** The magnifier: opens the bar and focuses the field within the tap (iOS opens the keyboard only then). */
        openTaskSearch() {
            const bar = this.$refs.taskSearch;
            if (!bar) return;
            this.openPopover = null;
            this.menu = null;
            this.taskSearchOpen = true;
            if (!bar.open) bar.show();
            bar.querySelector('[data-task-search-input]')?.focus({ preventScroll: true });
            stopViewport?.();
            stopViewport = win ? watchViewport(win, (inset) => { this.taskSearchInset = inset; }) : null;
        },
        /** ✕, Escape or leaving the view: closes the bar and clears the search (the dialog's `close` event comes later). */
        closeTaskSearch({ focus = false } = {}) {
            if (this.$refs.taskSearch?.open) this.$refs.taskSearch.close();
            this.taskSearchClosed();
            if (focus) this.$nextTick(() => document.querySelector('[data-task-search-fab]')?.focus({ preventScroll: true }));
        },
        /** The dialog closed (✕, Escape, back): the search is gone, the full view shows again. */
        taskSearchClosed() {
            this.taskSearchOpen = false;
            this.taskQuery = '';
            this.taskSearchInset = 0;
            stopViewport?.();
            stopViewport = null;
        },
        /**
         * Links while the bar is open (a task of the results, a tab, the switcher's links): the bar closes first, so its
         * history entry (layers.js) is gone, then the link is followed. Otherwise the entry would stay below the new
         * page and «back» would once do nothing visible.
         */
        watchTaskSearchLinks(doc = globalThis.document) {
            doc?.addEventListener('click', (event) => {
                const bar = this.$refs.taskSearch;
                const link = event.target?.closest?.('a[href^="#"]');
                if (!this.taskSearchOpen || !link || bar?.contains(link) || !win?.history.state?.layer) return;
                event.preventDefault();
                event.stopPropagation();
                let followed = false;
                const follow = () => {
                    if (followed) return;
                    followed = true;
                    if (link.isConnected) link.click();
                    else win.location.hash = link.getAttribute('href');
                };
                win.addEventListener('popstate', () => setTimeout(follow, 0), { once: true });
                setTimeout(follow, 400);
                this.closeTaskSearch();
            }, true);
        },
        /** Focus left the bar: an empty search closes it (with text it stays docked, the view stays filtered). */
        taskSearchBlurred() {
            setTimeout(() => {
                const bar = this.$refs.taskSearch;
                if (!this.taskSearchOpen || !bar) return;
                const active = bar.ownerDocument?.activeElement ?? null;
                if (!taskSearching(this.taskQuery) && !(active && bar.contains(active))) this.closeTaskSearch();
            }, 0);
        },
    };
}
