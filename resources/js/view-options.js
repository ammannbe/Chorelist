// Filter and sort of the tab views (pure, used by app.js, tested in tests/js/view-options.test.js). The filter and
// sort buttons next to the list switcher open a popover (`<x-popover>`); a dot on the button shows a choice that
// differs from the default, «Zurücksetzen» returns to it.

// Order of the tasks within a group (device only, localStorage TASK_SORT_KEY): by due date (default), title, points.
export const TASK_SORT_KEY = 'chorelist.task-sort';
export const TASK_SORTS = ['due', 'name', 'points'];
export const DEFAULT_TASK_SORT = 'due';

/** A stored task sort, the default for unknown values. */
export function normalizeTaskSort(value) {
    return TASK_SORTS.includes(value) ? value : DEFAULT_TASK_SORT;
}

/**
 * Comparator of the entries ({ task, state }) of a group: `due` by due date (on demand: longest not done first),
 * `name` by title, `points` most points first; ties by due date, then title.
 *
 * @param {string} sort TASK_SORTS
 * @param {string} group group key (grouped() in app.js), `on_demand` has no due date
 * @param {string} [locale] for the titles, e.g. 'de-CH'
 */
export function compareEntries(sort, group, locale = undefined) {
    const title = (a, b) => a.task.title.localeCompare(b.task.title, locale);
    const due = (entry) => entry.state.due ?? entry.state.start ?? entry.state.last_done ?? '';
    const byDue = (a, b) => (group === 'on_demand'
        ? (a.state.last_done ?? '').localeCompare(b.state.last_done ?? '')
        : due(a).localeCompare(due(b))) || title(a, b);
    if (sort === 'name') return (a, b) => title(a, b) || byDue(a, b);
    if (sort === 'points') return (a, b) => (b.task.points ?? 0) - (a.task.points ?? 0) || byDue(a, b);

    return byDue;
}

// Filter of the history tab (member, task, missed dates), reset when another view is shown.
export const DEFAULT_HISTORY_FILTER = Object.freeze({ member: '', task: '', missed: true });

/** Whether the history filter differs from the default (dot on the filter button). */
export function historyFilterActive(filter) {
    return Boolean(filter?.member || filter?.task || filter?.missed === false);
}
