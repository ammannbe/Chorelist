import { describe, expect, it } from 'vitest';
import {
    keyboardInset, searchEntries, searchTasks, taskMatches, taskSearchable, taskSearchArea, taskSearching, textMatches, watchViewport,
} from '../../resources/js/task-search.js';

const tasks = [
    { id: 'a', title: 'Bad putzen', notes: 'Auch die Fugen', category: 'Putzen', task_list_id: 'home' },
    { id: 'b', title: 'Müll rausbringen', notes: null, category: 'Entsorgung', task_list_id: 'home' },
    { id: 'c', title: 'Pflanzen giessen', notes: '', category: null, task_list_id: 'office' },
];
const names = { home: 'WG Bahnhofstrasse', office: 'Büro' };

describe('which views search', () => {
    it('the tasks, history and collection dates tab, not statistics or other pages', () => {
        for (const view of ['home', 'list', 'history', 'collection']) expect(taskSearchable({ view, id: null })).toBe(true);
        for (const view of ['stats', 'task', 'lists', 'settings', 'new']) expect(taskSearchable({ view, id: null })).toBe(false);
        expect(taskSearchable(null)).toBe(false);
    });

    it('a search needs more than spaces', () => {
        expect(taskSearching('  ')).toBe(false);
        expect(taskSearching(null)).toBe(false);
        expect(taskSearching(' bad ')).toBe(true);
    });
});

describe('matching', () => {
    it('ignores case, spaces and accents, every word must appear somewhere', () => {
        expect(textMatches(['Müll rausbringen'], 'MULL')).toBe(true);
        expect(textMatches(['Muell'], 'müll')).toBe(false);
        expect(textMatches(['Bad putzen', 'Putzen'], '  putzen   bad ')).toBe(true);
        expect(textMatches(['Bad putzen'], 'bad küche')).toBe(false);
        // Words may come from different fields, but not across them.
        expect(textMatches(['Bad', 'putzen'], 'bad putzen')).toBe(true);
        expect(textMatches(['Ba', 'd'], 'bad')).toBe(false);
    });

    it('a task by title, notes, category and the list name given', () => {
        expect(taskMatches(tasks[0], 'fugen')).toBe(true);
        expect(taskMatches(tasks[1], 'entsorgung')).toBe(true);
        expect(taskMatches(tasks[2], 'buro')).toBe(false);
        expect(taskMatches(tasks[2], 'buro', 'Büro')).toBe(true);
        expect(taskMatches({}, 'x')).toBe(false);
    });

    it('filters the tasks only with a search, keeping their order', () => {
        expect(searchTasks(tasks, '')).toBe(tasks);
        expect(searchTasks(tasks, 'en').map((task) => task.id)).toEqual(['a', 'b', 'c']);
        expect(searchTasks(tasks, 'giessen').map((task) => task.id)).toEqual(['c']);
        expect(searchTasks(tasks, 'bahnhof', (task) => names[task.task_list_id]).map((task) => task.id)).toEqual(['a', 'b']);
        expect(searchTasks(tasks, 'nichts')).toEqual([]);
    });

    it('history entries by their text and who did it', () => {
        const entries = [
            { id: 1, text: '«Bad putzen» erledigt', who: 'Anna Beispiel · WG' },
            { id: 2, text: '«Müll rausbringen» übersprungen', who: 'Du' },
        ];
        expect(searchEntries(entries, '')).toBe(entries);
        expect(searchEntries(entries, 'anna').map((entry) => entry.id)).toEqual([1]);
        expect(searchEntries(entries, 'ubersprungen').map((entry) => entry.id)).toEqual([2]);
    });
});

describe('keyboard inset', () => {
    it('is the part of the window the visual viewport does not cover', () => {
        expect(keyboardInset({ windowHeight: 800, viewportHeight: 450 })).toBe(350);
        expect(keyboardInset({ windowHeight: 800, viewportHeight: 450, viewportTop: 50 })).toBe(300);
        expect(keyboardInset({ windowHeight: 800, viewportHeight: 900 })).toBe(0);
        expect(keyboardInset({ windowHeight: 800, viewportHeight: null })).toBe(0);
    });

    it('follows the visual viewport until stopped', () => {
        const viewport = new EventTarget();
        viewport.height = 800;
        viewport.offsetTop = 0;
        const win = new EventTarget();
        win.innerHeight = 800;
        win.visualViewport = viewport;
        const seen = [];
        const stop = watchViewport(win, (inset) => seen.push(inset));
        viewport.height = 500;
        viewport.dispatchEvent(new Event('resize'));
        stop();
        viewport.height = 300;
        viewport.dispatchEvent(new Event('resize'));
        expect(seen).toEqual([0, 300]);
    });
});

describe('the root mixin', () => {
    /** The mixin with a fake bar (a non-modal dialog) and the parts of the root it reads. */
    function area(route = { view: 'list', id: 'home' }) {
        const input = { focused: false, focus() { this.focused = true; } };
        const bar = {
            open: false,
            onclose: null,
            show() { this.open = true; },
            close() { this.open = false; this.onclose?.(); },
            querySelector: () => input,
            contains: () => false,
        };
        const win = new EventTarget();
        win.innerHeight = 800;
        const state = {
            ...taskSearchArea({ win }),
            route,
            list: route.id ? { id: route.id, name: names[route.id] } : null,
            openPopover: 'filter',
            menu: { actions: [] },
            $refs: { taskSearch: bar },
            $nextTick: (fn) => fn(),
            listById: (id) => ({ id, name: names[id] }),
        };
        bar.onclose = () => state.taskSearchClosed();

        return { state, bar, input };
    }

    it('opens the bar with the field focused and closes the popovers', () => {
        const { state, bar, input } = area();
        state.openTaskSearch();
        expect(bar.open).toBe(true);
        expect(input.focused).toBe(true);
        expect(state.taskSearchOpen).toBe(true);
        expect(state.openPopover).toBeNull();
        expect(state.menu).toBeNull();
    });

    it('filters only while open with a search, in «Alle Aufgaben» also by the list name', () => {
        const { state } = area({ view: 'home', id: null });
        state.taskQuery = 'bahnhof';
        expect(state.searchedTasks(tasks)).toBe(tasks);
        state.openTaskSearch();
        state.taskQuery = 'bahnhof';
        expect(state.searchedTasks(tasks).map((task) => task.id)).toEqual(['a', 'b']);
        state.taskQuery = ' ';
        expect(state.taskSearchActive()).toBe(false);
        expect(state.searchedTasks(tasks)).toBe(tasks);
    });

    it('one list does not match by its own name (every task would)', () => {
        const { state } = area({ view: 'list', id: 'home' });
        state.openTaskSearch();
        state.taskQuery = 'bahnhof';
        expect(state.searchedTasks(tasks)).toEqual([]);
    });

    it('does not filter on views without the magnifier', () => {
        const { state } = area({ view: 'stats', id: null });
        state.openTaskSearch();
        state.taskQuery = 'bad';
        expect(state.taskSearchActive()).toBe(false);
    });

    it('closing clears the search, also when the bar is not open', () => {
        const { state, bar } = area();
        state.openTaskSearch();
        state.taskQuery = 'bad';
        state.closeTaskSearch();
        expect(bar.open).toBe(false);
        expect(state.taskSearchOpen).toBe(false);
        expect(state.taskQuery).toBe('');
        state.taskSearchOpen = true;
        state.taskQuery = 'x';
        state.closeTaskSearch();
        expect([state.taskSearchOpen, state.taskQuery]).toEqual([false, '']);
    });

    it('an empty field that loses the focus closes the bar, a search keeps it', async () => {
        const { state, bar } = area();
        state.openTaskSearch();
        state.taskQuery = 'bad';
        state.taskSearchBlurred();
        await new Promise((resolve) => setTimeout(resolve, 0));
        expect(bar.open).toBe(true);
        state.taskQuery = '';
        state.taskSearchBlurred();
        await new Promise((resolve) => setTimeout(resolve, 0));
        expect(bar.open).toBe(false);
    });
});
