# 0006 – Implement the schedule rules twice (PHP and JS) with one shared fixture

- Status: accepted
- Date: 2026-11-01
- Source: AGENTS.md «Schedule» and «Rules» ("Schedule changes always in both implementations plus a fixture case"), `app/Support/Schedule.php`, `resources/js/schedule.js`, `tests/fixtures/schedule.json`. Reconstructed on 2026-12-31 from git history and project docs.

## Context

The device shows due dates and suggestions from the local database (see [0001](0001-build-an-offline-first-pwa-without-spa-or-livewire.md)); the server needs the same dates for reminders, plausibility checks and the iCal feed.

## Decision

One implementation per side with the same rules: `app/Support/Schedule.php` and `resources/js/schedule.js`. `tests/fixtures/schedule.json` is run by both test suites (`tests/Unit/ScheduleTest.php`, `tests/js/schedule.test.js`).

## Alternatives considered

- One implementation only – not recorded as considered; the duplication looks redundant but is deliberate.

## Consequences

Every rule change needs both implementations and a new fixture case, otherwise device and server disagree on due dates.
