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

/** Announcements of the bell (channel in_app), newest first as delivered. */
export function newsItems(items) {
    return items.filter((item) => item.in_app);
}

export function unreadCount(items) {
    return newsItems(items).filter((item) => !item.read).length;
}

/** The banner shown now: the oldest open one, so several are shown one after the other. */
export function currentBanner(items) {
    return [...items].reverse().find((item) => item.banner && !item.dismissed) ?? null;
}

export function createAnnouncementsStore(api, { storage = globalThis.localStorage } = {}) {
    let loading = false;
    let sending = false;

    return {
        enabled: false,
        email: null,
        items: [],
        pending: { read: [], dismissed: [] },

        get unread() {
            return unreadCount(this.items);
        },

        get news() {
            return newsItems(this.items);
        },

        get banner() {
            return currentBanner(this.items);
        },

        /**
         * The user of /me (or the last known one offline) changed: show the stored state, then refresh.
         */
        connect(user) {
            this.enabled = Boolean(user?.announcements);
            if (!user?.email) {
                this.email = null;
                this.items = [];
                return;
            }
            if (this.email !== user.email) {
                const state = readState(storage, user.email);
                this.email = user.email;
                this.pending = state.pending;
                this.items = mergePending(state.items, state.pending);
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

        /** The list was opened: everything in it counts as read. */
        markAllRead() {
            this.mark(this.news.filter((item) => !item.read).map((item) => item.id), 'read');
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
