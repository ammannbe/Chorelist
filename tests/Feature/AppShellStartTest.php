<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * The cached app shell (resources/views/app.blade.php) has every view at once: hidden views and collapsed rows must not
 * be built (`x-if` instead of only `x-show`), otherwise the start and every change get slower with the data.
 */
class AppShellStartTest extends TestCase
{
    public function test_hidden_views_and_collapsed_rows_are_not_built(): void
    {
        $html = html_entity_decode($this->get('/')->assertOk()->getContent(), ENT_QUOTES);

        // Views with rows are only built while shown; `list` (the list chosen in the switcher) is set in every tab.
        foreach (["route.view === 'home'", "route.view === 'lists'", "list && route.view === 'list'",
            "route.view === 'history' && (list || !route.id)", "route.view === 'stats' && !route.id", "list && route.view === 'stats'",
            "route.view === 'collection' && (list || !route.id)", 'showTabs && lists.length', 'showTabs && route.id && !list'] as $condition) {
            $this->assertStringContainsString("<template x-if=\"{$condition}\">", $html);
        }
        $this->assertStringNotContainsString('<template x-if="list">', $html);
        $this->assertStringNotContainsString('<template x-if="!list">', $html);

        // Archived tasks only while expanded.
        $this->assertStringContainsString('<template x-if="showArchived || taskSearchActive()">', $html);
        $this->assertStringNotContainsString('x-show="showArchived"', $html);
    }
}
