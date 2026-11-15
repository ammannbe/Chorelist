// Announcements of the AccountManager (ANNOUNCEMENTS_DRIVER=account-manager, App\Http\Controllers\AnnouncementController):
// bell with the unread count and "News" (#/news), and a banner on top until it is closed.
// Offline: the last answer of GET /announcements is kept on the device (localStorage, per account), so the news stay
// readable; reading and closing work offline too and are sent when online (POST /announcements/reads). The images are
// cached by the service worker (vite.config.js, runtime cache "announcement-images").
// Not in RxDB: the announcements are read only and tiny, and the read state is the only thing the client changes.

export const ANNOUNCEMENTS_KEY = 'chorelist.announcements';

/**
 * The stored state for the account ({email, items, pending: {read, dismissed}}), empty for another account.
 */
export function readState(storage, email) {
    let state = null;
    try {
        state = JSON.parse(storage.getItem(ANNOUNCEMENTS_KEY) ?? 'null');
    } catch {
        state = null;
    }
    if (!state || !email || state.email !== email) return { email: email ?? null, items: [], pending: { read: [], dismissed: [] } };

    return { email, items: state.items ?? [], pending: { read: state.pending?.read ?? [], dismissed: state.pending?.dismissed ?? [] } };
}

/**
 * The server's answer with the changes of this device that are not sent yet.
 */
export function mergePending(items, pending) {
    return items.map((item) => ({
        ...item,
        read: item.read || pending.read.includes(item.id) || pending.dismissed.includes(item.id),
        dismissed: item.dismissed || pending.dismissed.includes(item.id),
    }));
}

export function isExpired(announcement, now = Date.now()) {
    return Boolean(announcement.expires_at) && announcement.expires_at <= now;
}

/** Announcements of "News" (channel in_app), newest first; expired ones are hidden also offline. */
export function newsItems(items, now = Date.now()) {
    return items.filter((item) => item.in_app && !isExpired(item, now)).sort((a, b) => b.published_at - a.published_at);
}

export function unreadCount(items, now = Date.now()) {
    return newsItems(items, now).filter((item) => !item.read).length;
}

/** The banner shown now: the newest one not closed yet (one at a time, same as Shoppinglist). */
export function bannerItem(items, now = Date.now()) {
    return items.filter((item) => item.banner && !item.dismissed && !isExpired(item, now))
        .sort((a, b) => b.published_at - a.published_at)[0] ?? null;
}

export function createAnnouncementsStore(api, { storage = globalThis.localStorage } = {}) {
    let loading = false;
    let sending = false;

    return {
        enabled: false,
        email: null,
        items: [],
        pending: { read: [], dismissed: [] },
        // Unread when "News" was opened (or arriving while it is open): marked "New" until it is opened again.
        fresh: [],
        now: Date.now(),

        get unread() {
            return unreadCount(this.items, this.now);
        },

        get news() {
            return newsItems(this.items, this.now);
        },

        get banner() {
            return bannerItem(this.items, this.now);
        },

        /**
         * The user of /me (or the last known one offline) changed: show the stored state, then refresh.
         */
        connect(user) {
            this.enabled = Boolean(user?.announcements);
            if (!user?.email) {
                this.email = null;
                this.items = [];
                this.fresh = [];
                return;
            }
            if (this.email !== user.email) {
                const state = readState(storage, user.email);
                this.email = user.email;
                this.pending = state.pending;
                this.items = mergePending(state.items, state.pending);
                this.fresh = [];
            }
            if (this.enabled) this.refresh();
        },

        save() {
            try {
                storage.setItem(ANNOUNCEMENTS_KEY, JSON.stringify({ email: this.email, items: this.items, pending: this.pending }));
            } catch {
                // Private mode: kept until the next start.
            }
        },

        async refresh() {
            this.now = Date.now();
            if (loading || !this.email || !navigator.onLine) return;
            loading = true;
            try {
                await this.flush();
                const answer = await api.get('/announcements');
                this.enabled = Boolean(answer?.enabled);
                this.items = mergePending(answer?.announcements ?? [], this.pending);
                this.save();
            } catch {
                // Offline or server down: the stored state stays.
            } finally {
                loading = false;
            }
        },

        mark(ids, key) {
            const changed = ids.filter((id) => !this.pending[key].includes(id));
            if (!changed.length) return;
            this.pending = { ...this.pending, [key]: [...this.pending[key], ...changed] };
            this.items = mergePending(this.items, this.pending);
            this.save();
            this.flush();
        },

        /** "News" was opened: the unread ones become the fresh ones and all are read. */
        openNews() {
            this.fresh = [];
            this.markAllRead();
        },

        /** While "News" is open: all shown ones are read, the unread ones are added to the fresh ones. */
        markAllRead() {
            const unread = this.news.filter((item) => !item.read).map((item) => item.id);
            if (unread.length) this.fresh = [...new Set([...this.fresh, ...unread])];
            this.mark(unread, 'read');
        },

        dismiss(id) {
            this.mark([id], 'dismissed');
        },

        /**
         * Sends what was read or closed on this device; failures are retried on the next refresh.
         */
        async flush() {
            const pending = this.pending;
            if (sending || !navigator.onLine || (!pending.read.length && !pending.dismissed.length)) return;
            sending = true;
            try {
                await api.post('/announcements/reads', { read: pending.read, dismissed: pending.dismissed });
                // Changes made while sending stay pending.
                this.pending = {
                    read: this.pending.read.filter((id) => !pending.read.includes(id)),
                    dismissed: this.pending.dismissed.filter((id) => !pending.dismissed.includes(id)),
                };
                this.save();
            } catch {
                // Kept for the next try.
            } finally {
                sending = false;
            }
        },
    };
}
