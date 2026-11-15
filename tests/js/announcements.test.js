import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
    ANNOUNCEMENTS_KEY, bannerItem, createAnnouncementsStore, mergePending, newsItems, readState, unreadCount,
} from '../../resources/js/announcements.js';

const now = Date.UTC(2026, 10, 14, 12);
const item = (id, extra = {}) => ({ id, title: id, in_app: true, banner: false, published_at: now - 1000, expires_at: null, read: false, dismissed: false, ...extra });

function memoryStorage(initial = {}) {
    const values = { ...initial };

    return {
        values,
        getItem: (key) => values[key] ?? null,
        setItem: (key, value) => { values[key] = value; },
        removeItem: (key) => { delete values[key]; },
    };
}

describe('pure helpers', () => {
    it('counts unread news of the bell only', () => {
        expect(unreadCount([item('a'), item('b', { read: true }), item('c', { in_app: false, banner: true })])).toBe(1);
    });

    it('lists in-app news newest first and hides expired ones', () => {
        const items = [
            item('old', { published_at: now - 5000 }),
            item('new', { published_at: now - 100 }),
            item('banner-only', { in_app: false, banner: true }),
            item('expired', { expires_at: now - 1 }),
        ];
        expect(newsItems(items, now).map((each) => each.id)).toEqual(['new', 'old']);
        expect(unreadCount(items, now)).toBe(2);
    });

    it('shows the newest banner that was not closed (same as Shoppinglist)', () => {
        const items = [
            item('a', { banner: true, published_at: now - 5000 }),
            item('b', { banner: true, published_at: now - 100, dismissed: true }),
            item('c', { banner: true, published_at: now - 200, expires_at: now - 1 }),
            item('d', { published_at: now }),
        ];
        expect(bannerItem(items, now)?.id).toBe('a');
        expect(bannerItem([item('x')], now)).toBeNull();
    });

    it('keeps changes of this device that the server does not know yet', () => {
        const merged = mergePending([item('a'), item('b')], { read: ['a'], dismissed: ['b'] });
        expect(merged.map(({ read, dismissed }) => [read, dismissed])).toEqual([[true, false], [true, true]]);
    });

    it('ignores the stored state of another account', () => {
        const storage = memoryStorage({ [ANNOUNCEMENTS_KEY]: JSON.stringify({ email: 'anna@example.com', items: [item('a')], pending: { read: ['a'], dismissed: [] } }) });
        expect(readState(storage, 'anna@example.com').items).toHaveLength(1);
        expect(readState(storage, 'ben@example.com').items).toEqual([]);
    });
});

describe('store', () => {
    let online = true;

    beforeEach(() => {
        online = true;
        vi.stubGlobal('navigator', { get onLine() { return online; } });
    });

    afterEach(() => vi.unstubAllGlobals());

    const user = { email: 'anna@example.com', announcements: true };

    it('shows the stored news offline and marks them read on the device', async () => {
        online = false;
        const storage = memoryStorage({ [ANNOUNCEMENTS_KEY]: JSON.stringify({ email: user.email, items: [item('a'), item('b', { banner: true })], pending: { read: [], dismissed: [] } }) });
        const api = { get: vi.fn(), post: vi.fn() };
        const store = createAnnouncementsStore(api, { storage });

        store.connect(user);
        expect(store.unread).toBe(2);
        expect(store.banner.id).toBe('b');

        store.markAllRead();
        store.dismiss('b');

        expect(store.unread).toBe(0);
        expect(store.banner).toBeNull();
        expect(api.get).not.toHaveBeenCalled();
        expect(api.post).not.toHaveBeenCalled();
        expect(JSON.parse(storage.values[ANNOUNCEMENTS_KEY]).pending).toEqual({ read: ['a', 'b'], dismissed: ['b'] });
    });

    it('sends pending changes before loading the news, then keeps the answer', async () => {
        const storage = memoryStorage({ [ANNOUNCEMENTS_KEY]: JSON.stringify({ email: user.email, items: [item('a')], pending: { read: ['a'], dismissed: [] } }) });
        const api = {
            post: vi.fn().mockResolvedValue(null),
            get: vi.fn().mockResolvedValue({ enabled: true, announcements: [item('a', { read: true }), item('c')] }),
        };
        const store = createAnnouncementsStore(api, { storage });

        store.connect(user);
        await vi.waitFor(() => expect(store.items).toHaveLength(2));

        expect(api.post).toHaveBeenCalledWith('/announcements/reads', { read: ['a'], dismissed: [] });
        expect(store.pending).toEqual({ read: [], dismissed: [] });
        expect(store.unread).toBe(1);
        expect(JSON.parse(storage.values[ANNOUNCEMENTS_KEY]).items.map((each) => each.id)).toEqual(['a', 'c']);
    });

    it('keeps pending changes when sending fails', async () => {
        const api = { post: vi.fn().mockRejectedValue(new Error('offline')), get: vi.fn().mockResolvedValue({ enabled: true, announcements: [item('a')] }) };
        const store = createAnnouncementsStore(api, { storage: memoryStorage() });
        store.connect(user);
        await vi.waitFor(() => expect(store.items).toHaveLength(1));

        store.markAllRead();
        await store.flush();

        expect(store.pending.read).toEqual(['a']);
        expect(store.unread).toBe(0);
    });

    it('marks the unread news as fresh when they are opened, until they are opened again', async () => {
        online = false;
        const storage = memoryStorage({ [ANNOUNCEMENTS_KEY]: JSON.stringify({ email: user.email, items: [item('a'), item('b', { read: true })], pending: { read: [], dismissed: [] } }) });
        const store = createAnnouncementsStore({ get: vi.fn(), post: vi.fn() }, { storage });
        store.connect(user);

        store.openNews();
        expect(store.fresh).toEqual(['a']);
        expect(store.unread).toBe(0);

        // Arriving while open: read and fresh too.
        store.items = [item('c'), ...store.items];
        store.markAllRead();
        expect(store.fresh).toEqual(['a', 'c']);

        store.openNews();
        expect(store.fresh).toEqual([]);
    });

    it('stays empty without the feature', () => {
        const api = { get: vi.fn(), post: vi.fn() };
        const store = createAnnouncementsStore(api, { storage: memoryStorage() });
        store.connect({ email: user.email, announcements: false });

        expect(store.enabled).toBe(false);
        expect(api.get).not.toHaveBeenCalled();
    });
});
