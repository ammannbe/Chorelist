# 0014 – Run push notification buttons through a signed URL on the server

- Status: accepted
- Date: 2026-12-04
- Source: commit `da24efb`, AGENTS.md «Notifications» (Push buttons), `App\Support\PushActions`, `public/push-sw.js`. Reconstructed on 2026-12-31 from git history and project docs.

## Context

Reminder pushes got the buttons «Done» and «Tomorrow». Everywhere else the app writes only to the local RxDB database, but the service worker cannot reach RxDB.

## Decision

The service worker posts to a signed URL (`PushActions::url()`, route `push-actions.store`, valid 3 days, no session/CSRF; fixes user, task and occurrence). The server writes the completion through `CompletionResource::push()` with the same rules, points, history and notifications. Replayed buttons answer `already`, a moved-on task `outdated` (409), then the app opens at the task.

## Consequences

The buttons need a connection; the change reaches the device on the next pull. Not shown on iOS/Firefox, where the tap opens the task. Covered by `PushActionTest`.
