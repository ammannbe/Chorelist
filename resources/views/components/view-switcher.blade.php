@props(['label', 'value', 'views', 'choose', 'actions' => '[]', 'menu' => '[]', 'menuLabel' => "\$t('More')"])

{{-- List switcher on top of a tab page (resources/js/view-switcher.js, same markup as Shoppinglist's): a native select
     (44 px) with the views of the tab («Alle Aufgaben», then the lists) and the actions as trailing options
     («Neue Liste …»), the «…» menu of the shown list on the right (hidden when `menu` is empty). All props are JS
     expressions of the page's scope: `value` the shown view, `views` [{ value, label }], `actions` [{ id, label, run }],
     `choose` with `view`, `menu` the actions of openMenu(). The slot adds buttons between the select and the «…»
     (filter and sort). --}}
<div {{ $attributes->merge(['class' => 'view-switcher']) }}
    x-data="viewSwitcher({ value: () => {{ $value }}, views: () => {{ $views }}, actions: () => {{ $actions }}, choose: (view) => {{ $choose }}, menu: () => {{ $menu }} })">
    <div class="flex items-center gap-2">
        <label class="min-w-0 flex-1">
            <span class="sr-only" x-text="{{ $label }}"></span>
            <select class="field h-11 w-full font-medium" :value="current" @change="changed($event)">
                <template x-for="option in switcherOptions" :key="option.value">
                    <option :value="option.value" :selected="option.value === current" :hidden="option.placeholder === true" x-text="option.label"></option>
                </template>
            </select>
        </label>
        {{ $slot }}
        <button type="button" x-show="menuActions.length" class="icon-button shrink-0 text-stone-500" @click="openMenu($el, menuActions)"
            :aria-label="{{ $menuLabel }}" :title="$t('More')" aria-haspopup="menu">
            <svg viewBox="0 0 24 24" class="size-5" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="19" cy="12" r="1.8"/></svg>
        </button>
    </div>
</div>
