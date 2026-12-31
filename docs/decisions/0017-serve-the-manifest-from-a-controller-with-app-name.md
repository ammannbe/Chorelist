# 0017 – Serve the web app manifest from a controller with `APP_NAME`

- Status: accepted
- Date: 2026-12-24
- Source: PR #4 (merge `cb2ef8b`, commit `de28d9c`), AGENTS.md «PWA, UI patterns, deployment» (App name), `ManifestTest`. Reconstructed on 2026-12-31 from git history and project docs.

## Context

The static `public/site.webmanifest` had a hardcoded app name, so an instance with another `APP_NAME` showed the wrong name on the home screen.

## Decision

`ManifestController` serves `/manifest.webmanifest` with `APP_NAME` (`short_name` = optional `APP_SHORT_NAME`), `no-cache` + ETag, no session. The service worker uses a NetworkFirst runtime cache `manifest` and does not precache it, so a changed name needs no build. `public/site.webmanifest` stays only the template for icons, colours, `id`, `start_url`, `scope`; `id: "/"` must stay so installed apps are not treated as new apps.

## Consequences

`npm run favicon` rewrites the manifest link and the title in `partials/favicon.blade.php`; put them back, `ManifestTest` fails otherwise.
