import { describe, expect, it } from 'vitest';
import { ALL, isTabHash, overviewBack, redirectedHash, routeOf, tabHash, tabOf, tabStep, TABS } from '../../resources/js/navigation.js';

describe('routes and tabs', () => {
    it('parses hashes into a view and an id', () => {
        expect(routeOf('')).toEqual({ view: 'home', id: null });
        expect(routeOf('#/')).toEqual({ view: 'home', id: null });
        expect(routeOf('#/list/abc')).toEqual({ view: 'list', id: 'abc' });
        expect(routeOf('#/history')).toEqual({ view: 'history', id: null });
        expect(routeOf('#/stats/abc')).toEqual({ view: 'stats', id: 'abc' });
    });

    it('maps the views to the tabs, other pages have none', () => {
        expect(tabOf('home')).toBe('tasks');
        expect(tabOf('list')).toBe('tasks');
        expect(tabOf('history')).toBe('history');
        expect(tabOf('stats')).toBe('stats');
        expect(tabOf('collection')).toBe('collection');
        for (const view of ['lists', 'task', 'new', 'edit', 'settings', 'news', 'offline']) expect(tabOf(view)).toBeNull();
        expect(TABS.map((tab) => tab.tab)).toEqual(['tasks', 'history', 'stats', 'collection']);
    });

    it('builds the hash of a tab for all lists or one list', () => {
        expect(tabHash('tasks')).toBe('#/');
        expect(tabHash('tasks', ALL)).toBe('#/');
        expect(tabHash('tasks', 'abc')).toBe('#/list/abc');
        expect(tabHash('history', null)).toBe('#/history');
        expect(tabHash('history', 'abc')).toBe('#/history/abc');
        expect(tabHash('stats', 'abc')).toBe('#/stats/abc');
        expect(tabHash('collection')).toBe('#/collection');
        expect(tabHash('collection', 'abc')).toBe('#/collection/abc');
        expect(isTabHash('#/stats')).toBe(true);
        expect(isTabHash('#/lists')).toBe(false);
        expect(isTabHash('#/task/abc')).toBe(false);
    });

    it('redirects outdated and unknown hashes to the tasks, keeps the former Lists tab as «Listen verwalten»', () => {
        expect(redirectedHash('#/list')).toBe('#/');
        expect(redirectedHash('#/list/')).toBe('#/');
        expect(redirectedHash('#/upcoming')).toBe('#/');
        expect(redirectedHash('#/lists')).toBeNull();
        expect(redirectedHash('#/list/abc')).toBeNull();
        expect(redirectedHash('#/history/abc')).toBeNull();
        expect(redirectedHash('#/collection')).toBeNull();
        expect(redirectedHash('#/task/abc')).toBeNull();
        expect(redirectedHash('#/settings')).toBeNull();
        expect(redirectedHash('')).toBeNull();
    });
});

describe('tabStep', () => {
    it('does nothing on the shown tab', () => {
        expect(tabStep({ current: '#/', tab: 'tasks' })).toEqual({ action: 'none' });
        expect(tabStep({ current: '#/list/abc', tab: 'tasks', id: 'abc' })).toEqual({ action: 'none' });
        expect(tabStep({ current: '#/history/abc', tab: 'history', id: 'abc' })).toEqual({ action: 'none' });
    });

    it('pushes another tab from the tasks, with the chosen list', () => {
        expect(tabStep({ current: '#/', previous: null, tab: 'history' })).toEqual({ action: 'push', hash: '#/history' });
        expect(tabStep({ current: '#/list/abc', tab: 'stats', id: 'abc' })).toEqual({ action: 'push', hash: '#/stats/abc' });
    });

    it('replaces between the other tabs', () => {
        expect(tabStep({ current: '#/history', previous: '#/', tab: 'stats' })).toEqual({ action: 'replace', hash: '#/stats' });
        expect(tabStep({ current: '#/stats/abc', previous: '#/list/abc', tab: 'collection', id: 'abc' })).toEqual({ action: 'replace', hash: '#/collection/abc' });
    });

    it('goes back to the tasks entry below, then replaces it when another list is chosen now', () => {
        expect(tabStep({ current: '#/history', previous: '#/', tab: 'tasks' })).toEqual({ action: 'back', hash: '#/', then: null });
        expect(tabStep({ current: '#/history/abc', previous: '#/', tab: 'tasks', id: 'abc' })).toEqual({ action: 'back', hash: '#/', then: '#/list/abc' });
    });

    it('replaces with the tasks when there is no tasks entry below (opened by a deep link)', () => {
        expect(tabStep({ current: '#/stats/abc', previous: null, tab: 'tasks', id: 'abc' })).toEqual({ action: 'replace', hash: '#/list/abc' });
        expect(tabStep({ current: '#/stats', previous: '#/settings', tab: 'tasks' })).toEqual({ action: 'replace', hash: '#/' });
    });
});

describe('overviewBack', () => {
    it('goes back to the tab view a task was opened from, else to the fallback', () => {
        expect(overviewBack('#/', '#/list/abc')).toBe('#/');
        expect(overviewBack('#/history', '#/list/abc')).toBe('#/history');
        expect(overviewBack('#/edit/xyz', '#/list/abc')).toBe('#/list/abc');
        expect(overviewBack(null, '#/')).toBe('#/');
    });
});
