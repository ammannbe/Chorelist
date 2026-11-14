{{-- Banner of an announcement (channel "banner", resources/js/announcements.js): once on top until it is closed, also
     offline (sent when online). Same pattern as the banner "Link with …" (partials/oidc-nudge.blade.php). --}}
<section x-show="$store.announcements.enabled && $store.announcements.banner" x-cloak class="notice mt-3 space-y-2"
    :aria-label="$store.announcements.banner?.title">
    <div class="flex items-start gap-2">
        <div class="min-w-0 flex-1 space-y-1">
            <p class="font-medium" x-text="$store.announcements.banner?.title"></p>
            <p class="text-sm" x-show="$store.announcements.banner?.excerpt" x-text="$store.announcements.banner?.excerpt"></p>
        </div>
        <button type="button" class="-m-1 shrink-0 p-1 text-lg leading-none" @click="$store.announcements.dismiss($store.announcements.banner.id)" :aria-label="$t('Close')">✕</button>
    </div>
    <div class="flex flex-wrap gap-x-4 gap-y-1 text-sm">
        <a x-show="$store.announcements.banner?.in_app" :href="`#/news/${$store.announcements.banner?.id}`" class="font-medium underline" x-text="$t('Read more')"></a>
        <a x-show="$store.announcements.banner?.link" :href="$store.announcements.banner?.link" target="_blank" rel="noopener" class="font-medium underline" x-text="$t('Learn more')"></a>
    </div>
</section>
