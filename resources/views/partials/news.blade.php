{{-- "News": announcements of the AccountManager with the channel in_app (resources/js/announcements.js), readable
     offline from the copy on the device. body_html is sanitized by the AccountManager (ANNOUNCEMENTS-API.md 3.1). --}}
<section x-show="route.view === 'news'" class="space-y-4">
    <template x-if="!$store.announcements.news.length">
        <p class="py-6 text-center text-stone-500" x-text="$t('No news at the moment.')"></p>
    </template>
    <template x-for="item in $store.announcements.news" :key="item.id">
        <article :id="`news-${item.id}`" class="scroll-mt-20 space-y-3 rounded-lg border border-stone-200 bg-white p-4">
            <header class="space-y-1">
                <p class="flex flex-wrap items-center gap-2 text-xs text-stone-500">
                    <span x-text="formatNewsDate(item.published_at)"></span>
                    <span x-show="item.type === 'maintenance'" class="rounded-full bg-amber-50 px-2 py-0.5 text-amber-900" x-text="$t('Maintenance')"></span>
                    <span x-show="item.type === 'feature'" class="rounded-full bg-sky-50 px-2 py-0.5 text-sky-900" x-text="$t('New')"></span>
                </p>
                <h2 class="text-lg font-semibold" x-text="item.title"></h2>
            </header>
            <img x-show="item.image_url" :src="item.image_url" alt="" loading="lazy" class="w-full rounded-md">
            <div class="announcement-body" x-html="item.body_html"></div>
            <a x-show="item.link" :href="item.link" target="_blank" rel="noopener" class="inline-block font-medium text-sky-700 underline" x-text="$t('Learn more')"></a>
        </article>
    </template>
</section>
