<?php

namespace Tests\Feature;

use Tests\TestCase;

class ManifestTest extends TestCase
{
    public function test_the_manifest_carries_the_app_name(): void
    {
        config(['app.name' => 'Ämtli', 'app.short_name' => null]);

        $response = $this->get('/manifest.webmanifest');

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/manifest+json')
            ->assertHeaderMissing('Set-Cookie');
        $manifest = $response->json();
        $this->assertSame('Ämtli', $manifest['name']);
        $this->assertSame('Ämtli', $manifest['short_name']);
        $this->assertStringNotContainsString('Chorelist', $response->getContent());

        // Everything else comes from public/site.webmanifest, the id keeps existing installations.
        $template = json_decode(file_get_contents(public_path('site.webmanifest')), true);
        $this->assertSame('/', $manifest['id']);
        foreach (['id', 'start_url', 'scope', 'display', 'theme_color', 'background_color', 'icons'] as $key) {
            $this->assertSame($template[$key], $manifest[$key], $key);
        }
    }

    public function test_an_optional_short_name(): void
    {
        config(['app.name' => 'Ämtli im Narrenhaus', 'app.short_name' => 'Ämtli']);

        $manifest = $this->get('/manifest.webmanifest')->json();

        $this->assertSame('Ämtli im Narrenhaus', $manifest['name']);
        $this->assertSame('Ämtli', $manifest['short_name']);
        $this->get('/')->assertSee('<meta name="apple-mobile-web-app-title" content="Ämtli" />', false);
    }

    public function test_the_manifest_is_revalidated_with_an_etag(): void
    {
        $etag = $this->get('/manifest.webmanifest')->headers->get('ETag');

        $this->assertNotEmpty($etag);
        $this->get('/manifest.webmanifest', ['If-None-Match' => $etag])->assertStatus(304);

        config(['app.name' => 'Ämtli']);
        $this->get('/manifest.webmanifest', ['If-None-Match' => $etag])->assertOk();
    }

    public function test_pages_link_the_manifest_and_use_the_app_name(): void
    {
        config(['app.name' => 'Ämtli', 'app.short_name' => null]);

        foreach (['/', '/login'] as $page) {
            $html = $this->get($page)->assertOk()->getContent();

            $this->assertSame(1, substr_count($html, 'rel="manifest"'), $page);
            $this->assertStringContainsString('<link rel="manifest" href="/manifest.webmanifest" />', $html, $page);
            $this->assertStringContainsString('<meta name="apple-mobile-web-app-title" content="Ämtli" />', $html, $page);
            $this->assertStringContainsString('<meta name="application-name" content="Ämtli">', $html, $page);
            $this->assertStringContainsString('<meta property="og:site_name" content="Ämtli">', $html, $page);
            $this->assertMatchesRegularExpression('/<title>(.* – )?Ämtli<\/title>/', $html, $page);
            $this->assertStringNotContainsString('Chorelist', $html, $page);
        }
    }
}
