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
        $this->assertSame(4, substr_count($html, 'bottom-[calc(0.75rem+var(--tab-bar-space)+env(safe-area-inset-bottom))]'));
        $this->assertStringNotContainsString('bottom-[calc(0.75rem+env(safe-area-inset-bottom))]', $html);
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
