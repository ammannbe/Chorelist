<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * The cached app shell (resources/views/app.blade.php): floating tab bar, the bottom stack and the update notice.
 * Behaviour is tested in tests/js (tab-bar, update-notice); this checks the markup.
 */
class AppShellTest extends TestCase
{
    public function test_the_tabs_are_a_floating_bar_at_the_bottom(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('data-tab-bar class="tab-bar"', $html);
        $this->assertStringContainsString('x-show="showTabBar"', $html);
        $this->assertStringContainsString("'has-tab-bar': showTabBar", $html);
        // The tabs are no longer part of the header.
        $header = substr($html, strpos($html, '<header'), strpos($html, '</header>') - strpos($html, '<header'));
        $this->assertStringNotContainsString('class="tab"', $header);
        $this->assertStringNotContainsString('data-tab-bar', $header);
        // Page, "New task" button, toasts and the install hint keep room for it.
        $this->assertStringContainsString('pb-[calc(6rem+var(--tab-bar-space)+env(safe-area-inset-bottom))]', $html);
        $this->assertStringContainsString('bottom-[calc(1rem+var(--tab-bar-space)+env(safe-area-inset-bottom))]', $html);
        $this->assertStringContainsString("'bottom-[calc(5rem+var(--tab-bar-space)+env(safe-area-inset-bottom))]'", $html);
        // Toasts, the update notice and the install hint also move above the open search bar (--task-search-space).
        $this->assertSame(4, substr_count($html, 'bottom-[calc(0.75rem+var(--tab-bar-space)+var(--task-search-space,0px)+env(safe-area-inset-bottom))]'));
        $this->assertStringNotContainsString('bottom-[calc(0.75rem+env(safe-area-inset-bottom))]', $html);
    }

    public function test_one_tasks_view_with_a_list_switcher_replaces_upcoming_and_lists(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        $nav = substr($html, strpos($html, 'data-tab-bar'), strpos($html, '</nav>', strpos($html, 'data-tab-bar')) - strpos($html, 'data-tab-bar'));

        // Switcher on top of the tabs («Alle Aufgaben» / one list) with the «…» of the shown list (navigation.js, view-switcher.js).
        $this->assertStringContainsString('x-data="viewSwitcher({ value: () => viewId', $html);
        $this->assertStringContainsString('menu: () => switcherMenu', $html);
        // Tabs: tasks, history, statistics, collection dates; Upcoming and Lists are gone, the lists are managed on #/lists.
        foreach (['tasks', 'history', 'stats', 'collection'] as $tab) {
            $this->assertStringContainsString("@click.prevent=\"openTab('{$tab}')\"", $nav);
        }
        $this->assertStringNotContainsString("\$t('Upcoming')", $html);
        $this->assertStringNotContainsString("\$t('Lists')", $nav);
        $this->assertSame(4, substr_count($nav, 'class="tab"'));
        $this->assertStringContainsString('x-text="$t(\'Manage lists\')"', $html);
    }

    public function test_filter_and_sort_are_icon_buttons_with_a_popover_next_to_the_switcher(): void
    {
        $html = html_entity_decode($this->get('/')->assertOk()->getContent(), ENT_QUOTES);

        // <x-popover>: 44 px icon button with aria-expanded and a dot while active, the panel closes outside and on Escape.
        foreach (['filter', 'sort'] as $name) {
            $this->assertStringContainsString("data-{$name}-button class=\"icon-button relative", $html);
            $this->assertStringContainsString(":aria-expanded=\"openPopover === '{$name}'\"", $html);
            $this->assertStringContainsString("@click.outside=\"openPopover === '{$name}' && closePopover()\"", $html);
            $this->assertStringContainsString("@keydown.escape.stop=\"openPopover === '{$name}' && closePopover(true)\"", $html);
        }
        $this->assertStringContainsString('active="categoryFilter !== \'\'"', file_get_contents(resource_path('views/app.blade.php')));
        $this->assertStringContainsString('x-show="taskSortActive"', $html);
        $this->assertStringContainsString('@click="resetHistoryFilter(); closePopover(true)"', $html);
        // The former inline controls are gone: category chips, history selects above the timeline, "Sort: A–Z".
        $this->assertStringNotContainsString(":aria-label=\"\$t('Filter by category')\"", $html);
        $this->assertStringNotContainsString("\$t('Sort:')", $html);
        $this->assertSame(1, substr_count($html, 'x-model="historyFilter.member"'));
    }

    public function test_the_task_views_are_searched_from_a_magnifier_next_to_the_plus(): void
    {
        $html = html_entity_decode($this->get('/')->assertOk()->getContent(), ENT_QUOTES);
        $css = file_get_contents(resource_path('css/app.css'));

        // The magnifier (task-search.js): left of the «+» on the tasks tab, in its place on history/collection dates.
        $this->assertStringContainsString('x-show="showTaskSearchFab" data-task-search-fab class="fab-search" @click="openTaskSearch()"', $html);
        $this->assertStringContainsString("tab !== 'tasks' && 'fab-search-end'", $html);
        $this->assertStringContainsString(':aria-label="taskSearchLabel"', $html);
        $this->assertStringContainsString('right: calc(max(1rem, env(safe-area-inset-right)) + 4rem);', $css);
        // Both round buttons hide while the bar is open; the bar is a non-modal dialog docked above the tab bar.
        $this->assertStringContainsString('(!route.id || list) && !taskSearchOpen" :href=', $html);
        $this->assertStringContainsString('<dialog x-ref="taskSearch" class="search-bar" data-task-search', $html);
        $this->assertStringContainsString('@close="taskSearchClosed()"', $html);
        $this->assertStringContainsString('@keydown.escape.prevent.stop="closeTaskSearch({ focus: true })"', $html);
        $this->assertStringContainsString('role="search"', $html);
        $this->assertStringContainsString("'has-task-search': taskSearchOpen", $html);
        // The shared search field with its ✕ and a 44 px close button.
        $this->assertStringContainsString('type="search" x-model="taskQuery"', $html);
        $this->assertStringContainsString('data-search-clear x-show="searchClearShown(taskQuery)"', $html);
        $this->assertStringContainsString('class="icon-button m-0 shrink-0 text-stone-500" data-task-search-close', $html);
        // Nothing found: «Alle Aufgaben», one list, collection dates and the history.
        $this->assertSame(3, substr_count($html, 'data-task-search-empty'));
        $this->assertStringContainsString('null === null && taskSearchActive() ? nothingFound', $html);
    }

    public function test_touch_targets_are_at_least_44_px(): void
    {
        $html = $this->get('/')->getContent();
        $css = file_get_contents(resource_path('css/app.css'));

        // Buttons, icon buttons and the 36 px pills with a 44 px hit area (app.css).
        $this->assertMatchesRegularExpression('/\.button \{\s*@apply inline-flex min-h-11/', $css);
        $this->assertStringContainsString('@apply -m-1 grid size-11', $css);
        $this->assertStringContainsString('.touch-target::before', $css);
        $this->assertStringContainsString('.filter-chip::before', $css);
        // Wrapped pill rows keep 8 px between them, so the hit areas do not overlap.
        $this->assertStringContainsString('class="mb-2 flex flex-wrap gap-2" role="group" :aria-label="$t(\'Period\')"', $html);
        $this->assertStringNotContainsString('flex-wrap items-center gap-1.5', $html);
        // Small text actions of a task and the undo button.
        $this->assertStringContainsString('class="touch-target text-red-700 underline" @click="deleteTask(task)"', $html);
        $this->assertStringContainsString('class="-mx-1 min-h-11 shrink-0 px-1 font-semibold text-sky-300 uppercase"', $html);
    }

    public function test_dialogs_have_a_close_button_and_the_same_footer(): void
    {
        $html = $this->get('/')->getContent();

        // <x-dialog-header>: list (edit, share), ask, complete, postpone, template and waste dialogs.
        $this->assertSame(7, substr_count($html, ':title="$t(\'Close\')">✕</button>'));
        // Every footer: the dialogs above and the three account dialogs; the secondary button left, the primary right.
        $this->assertSame(10, substr_count($html, 'class="dialog-footer"'));
        $this->assertStringNotContainsString('flex justify-end gap-2', $html);
        // Delete/leave list is a text row above the footer, not below it.
        $listDialog = strpos($html, 'x-ref="listDialog"');
        $this->assertLessThan(
            strpos($html, 'class="dialog-footer"', $listDialog),
            strpos($html, '@click="deleteList(dialogList.id)"', $listDialog),
        );
        $this->assertStringContainsString('.dark .dialog::backdrop', file_get_contents(resource_path('css/app.css')));
    }

    public function test_the_update_notice_can_be_postponed_and_does_not_block(): void
    {
        $html = $this->get('/')->getContent();

        $this->assertStringContainsString('x-show="$store.update.visible', $html);
        $this->assertStringContainsString('$store.update.later()', $html);
        $this->assertMatchesRegularExpression('/data-update-notice class="pointer-events-none fixed/', $html);
        // The install hint waits while it shows, the "New task" button moves up.
        $this->assertStringContainsString('!$store.notice.text && !$store.update.visible" x-transition', $html);
        $this->assertStringContainsString('$store.notice.text || $store.update.visible) &&', $html);
    }
}
