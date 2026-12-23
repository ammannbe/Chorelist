// Tabs, routes and the "up" structure of the app shell (pure, used by app.js, tested in tests/js/navigation.test.js).
//
// The floating tab bar has the tabs Tasks («Aufgaben»), History, Statistics and Collection dates («Abfuhrtermine»,
// the upcoming dates of the tasks on specific dates, e.g. imported waste calendars). Every tab shows one view at a
// time, chosen with the list switcher on top (like Shoppinglist's «Alle Listen»): all lists (`ALL`, the landing
// view) or one list, e.g. «Alle Aufgaben» #/ or one list #/list/<id>; History #/history or #/history/<id>.
// The chosen list is carried over when switching tabs (it is part of the hash, nothing is stored).
//
// History model: Tasks is the root entry; the other tabs sit one entry above it (pushed from Tasks, replaced
// among each other, Tasks goes back), and choosing another list in the switcher replaces the current entry,
// so the system back gesture never steps through tabs or lists. «Listen verwalten» (#/lists, the former Lists tab)
// is a page with a back button to the tasks.

// All lists in the switcher («Alle Aufgaben»).
export const ALL = 'all';

// Tabs of the bar: hash of the view of all lists and of one list.
export const TABS = [
    { tab: 'tasks', label: 'Tasks', all: '#/', one: '#/list/' },
    { tab: 'history', label: 'History', all: '#/history', one: '#/history/' },
    { tab: 'stats', label: 'Statistics', all: '#/stats', one: '#/stats/' },
    { tab: 'collection', label: 'Collection dates', all: '#/collection', one: '#/collection/' },
];

// Route view => tab (the tasks of all lists are the view `home`, one list `list`).
const TAB_VIEWS = { home: 'tasks', list: 'tasks', history: 'history', stats: 'stats', collection: 'collection' };

// Every view of the app shell; other hashes go to the tasks (redirectedHash).
export const VIEWS = ['home', 'list', 'history', 'stats', 'collection', 'lists', 'task', 'new', 'edit', 'settings', 'notifications', 'absences', 'install', 'news', 'offline', 'invite-invalid'];

/** Route of a hash: `{ view, id }` (`#/` = home, `#/list/<id>`, `#/history`, `#/task/<id>` …). */
export function routeOf(hash) {
    const [, view = '', id = ''] = (hash || '#/').split('/');

    return { view: view || 'home', id: id || null };
}

/** Tab of a route view (`tasks`, `history`, `stats`, `collection`), null for the other pages (they get a back button). */
export function tabOf(view) {
    return TAB_VIEWS[view] ?? null;
}

/** Hash of a tab showing all lists (`id` null or ALL) or one list. */
export function tabHash(tab, id = null) {
    const entry = TABS.find((each) => each.tab === tab) ?? TABS[0];

    return id && id !== ALL ? `${entry.one}${id}` : entry.all;
}

/** Whether a hash is a view of a tab (tab bar shown). */
export function isTabHash(hash) {
    return tabOf(routeOf(hash).view) !== null;
}

/**
 * Hash to replace an outdated or unknown one with, else null: `#/list` without an id and unknown views go to the
 * tasks. `#/lists` (the former Lists tab) stays: it is «Listen verwalten» now.
 */
export function redirectedHash(hash) {
    const { view, id } = routeOf(hash);
    if (view === 'list' && !id) return '#/';

    return VIEWS.includes(view) ? null : '#/';
}

/**
 * What a tap on a tab does (history model above):
 * - the shown tab: nothing;
 * - Tasks: back to the tasks entry below (then replaced if another list is chosen now), else replace;
 * - another tab from Tasks: push; from another tab: replace.
 *
 * @param {object} state
 * @param {string} state.current hash shown
 * @param {string|null} state.previous hash of the previous history entry (navStack), null if unknown
 * @param {string} state.tab tab tapped
 * @param {string|null} state.id list chosen in the switcher (null/ALL = all lists)
 * @returns {{ action: 'none'|'push'|'replace'|'back', hash?: string, then?: string|null }}
 */
export function tabStep({ current, previous = null, tab, id = null }) {
    const from = tabOf(routeOf(current).view);
    if (from === tab) return { action: 'none' };
    const hash = tabHash(tab, id);
    if (tab === 'tasks') {
        if (previous && tabOf(routeOf(previous).view) === 'tasks') return { action: 'back', hash: previous, then: previous === hash ? null : hash };

        return { action: 'replace', hash };
    }

    return { action: from === 'tasks' ? 'push' : 'replace', hash };
}

/**
 * Where the back button of a task, a new task or its form leads: the tab view it was opened from (the previous
 * history entry), otherwise `fallback` (e.g. the task's list).
 */
export function overviewBack(previous, fallback) {
    return previous && isTabHash(previous) ? previous : fallback;
}
