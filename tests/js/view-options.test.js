import { describe, expect, it } from 'vitest';
import { compareEntries, DEFAULT_HISTORY_FILTER, DEFAULT_TASK_SORT, historyFilterActive, normalizeTaskSort } from '../../resources/js/view-options.js';

const entry = (title, points, due, lastDone = null) => ({ task: { title, points }, state: { due, start: due, last_done: lastDone } });
const titles = (entries) => entries.map((each) => each.task.title);

describe('task sort', () => {
    const entries = [entry('Bad putzen', 4, '2026-12-28'), entry('Abstauben', 3, '2026-12-25'), entry('Küche', 4, '2026-12-24')];

    it('defaults to the due date for unknown values', () => {
        expect(DEFAULT_TASK_SORT).toBe('due');
        expect(normalizeTaskSort('points')).toBe('points');
        expect(normalizeTaskSort('nonsense')).toBe('due');
        expect(normalizeTaskSort(null)).toBe('due');
    });

    it('sorts by due date, then title', () => {
        expect(titles([...entries].sort(compareEntries('due', 'week')))).toEqual(['Küche', 'Abstauben', 'Bad putzen']);
    });

    it('sorts on demand tasks by the last time done (longest ago first)', () => {
        const onDemand = [entry('B', 1, null, '2026-12-20'), entry('A', 1, null, '2026-12-01')];
        expect(titles(onDemand.sort(compareEntries('due', 'on_demand')))).toEqual(['A', 'B']);
    });

    it('sorts by title or by points (most first, ties by due date)', () => {
        expect(titles([...entries].sort(compareEntries('name', 'week', 'de-CH')))).toEqual(['Abstauben', 'Bad putzen', 'Küche']);
        expect(titles([...entries].sort(compareEntries('points', 'week')))).toEqual(['Küche', 'Bad putzen', 'Abstauben']);
    });
});

describe('history filter', () => {
    it('is active when it differs from the default', () => {
        expect(historyFilterActive(DEFAULT_HISTORY_FILTER)).toBe(false);
        expect(historyFilterActive({ ...DEFAULT_HISTORY_FILTER, member: 'anna@example.com' })).toBe(true);
        expect(historyFilterActive({ ...DEFAULT_HISTORY_FILTER, task: 'abc' })).toBe(true);
        expect(historyFilterActive({ ...DEFAULT_HISTORY_FILTER, missed: false })).toBe(true);
    });
});
