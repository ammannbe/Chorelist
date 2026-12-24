import { describe, expect, it, vi } from 'vitest';
import { ACTION_PREFIX, switcherChoice, switcherOptions, viewSwitcher } from '../../resources/js/view-switcher.js';

const views = [{ value: 'all', label: 'Alle Aufgaben' }, { value: 'a', label: 'Haushalt' }];
const actions = [{ id: 'new', label: 'Neue Liste …', run: vi.fn() }];

describe('switcherOptions', () => {
    it('lists the views, then the actions', () => {
        expect(switcherOptions(views, actions, 'all')).toEqual([
            ...views,
            { value: `${ACTION_PREFIX}new`, label: 'Neue Liste …', action: true },
        ]);
    });

    it('adds a hidden placeholder for a list that is not on the device', () => {
        expect(switcherOptions(views, [], 'gone')[0]).toEqual({ value: 'gone', label: '–', placeholder: true });
    });
});

describe('switcherChoice', () => {
    it('runs actions and switches views', () => {
        expect(switcherChoice(`${ACTION_PREFIX}new`, actions, 'all')).toEqual({ action: actions[0], view: null });
        expect(switcherChoice('a', actions, 'all')).toEqual({ action: null, view: 'a' });
        expect(switcherChoice('all', actions, 'all')).toEqual({ action: null, view: null });
    });
});

describe('viewSwitcher', () => {
    it('keeps the shown view selected when an action runs', () => {
        const choose = vi.fn();
        const run = vi.fn();
        const switcher = viewSwitcher({ value: () => 'all', views: () => views, actions: () => [{ id: 'new', label: 'Neu', run }], choose });
        const target = { value: `${ACTION_PREFIX}new` };
        switcher.changed({ target });
        expect(run).toHaveBeenCalled();
        expect(choose).not.toHaveBeenCalled();
        expect(target.value).toBe('all');
        switcher.changed({ target: { value: 'a' } });
        expect(choose).toHaveBeenCalledWith('a');
    });
});
