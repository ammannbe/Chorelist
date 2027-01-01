import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';
import { VitePWA } from 'vite-plugin-pwa';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/auth.js'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        tailwindcss(),
        // Service worker and manifest live in public/ (scope "/"), the assets in public/build.
        VitePWA({
            outDir: 'public',
            buildBase: '/',
            scope: '/',
            // A new version waits until the user reloads (hint in the app) or restarts the app.
            registerType: 'prompt',
            injectRegister: false,
            // Favicons and public/site.webmanifest come from `npm run favicon` (RealFaviconGenerator); the app links
            // /manifest.webmanifest (ManifestController: the same file with APP_NAME).
            manifest: false,
            workbox: {
                globDirectory: 'public',
                // Every precached file must exist on the server, one 404 aborts the whole installation.
                globPatterns: [
                    'build/**/*.{js,css,woff,woff2,svg,png,webp}',
                    'favicon.ico',
                    'favicon-96x96.png',
                    'apple-touch-icon.png',
                    'web-app-manifest-*.png',
                ],
                // Favicon URLs carry a cache busting ?v=<hash>.
                ignoreURLParametersMatching: [/^v$/],
                // The app shell is rendered by Laravel; a new revision on every build updates it.
                additionalManifestEntries: [{ url: '/', revision: Date.now().toString() }],
                navigateFallback: '/',
                navigateFallbackAllowlist: [/^\/$/],
                // Other pages (login, password reset, …) need the server; offline they fall back to the app shell.
                runtimeCaching: [{
                    // Manifest with APP_NAME (ManifestController): not precached, so a changed name needs no new build.
                    urlPattern: ({ url }) => url.origin === self.location.origin && url.pathname === '/manifest.webmanifest',
                    handler: 'NetworkFirst',
                    options: { cacheName: 'manifest', expiration: { maxEntries: 1 } },
                }, {
                    urlPattern: ({ request }) => request.mode === 'navigate',
                    handler: 'NetworkOnly',
                    options: { precacheFallback: { fallbackURL: '/' } },
                }, {
                    // Images of announcements (AccountManager, image_url changes with the image): readable offline.
                    // Same origin only: cross-origin images (the profile picture on the OIDC issuer) get no route,
                    // so they are never cached (no opaque entries) and fall back to the initials offline.
                    urlPattern: ({ request, url, sameOrigin }) => sameOrigin && request.destination === 'image' && /\/announcements\/[^/]+\/image$/.test(url.pathname),
                    handler: 'CacheFirst',
                    options: {
                        cacheName: 'announcement-images',
                        expiration: { maxEntries: 50, maxAgeSeconds: 180 * 24 * 60 * 60 },
                        cacheableResponse: { statuses: [0, 200] },
                    },
                }],
                cleanupOutdatedCaches: true,
                // Push notifications (public/push-sw.js).
                importScripts: ['/push-sw.js'],
            },
        }),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
