# 0004 – Model schedules on iCalendar, without a CalDAV backend; subscribe as VEVENTs

- Status: accepted
- Date: 2026-11-01
- Source: `docs/concept.md` «Entscheide» (Standard), docblock of `app/Http/Controllers/IcalController.php`, AGENTS.md «Schedule» and «Other features». Reconstructed on 2026-12-31 from git history and project docs.

## Context

Recurring chores need a recurrence format, and users want the dates in their calendar apps.

## Decision

The data model follows iCalendar: RFC 5545 RRULEs (`rlanvin/php-rrule`, `rrule` npm), due dates and reminders as days before. Calendars get a read-only iCal subscription (`/ical/<user id>-<HMAC>.ics`) where every occurrence is an all-day VEVENT from start to due date for 180 days.

## Alternatives considered

- A CalDAV backend – does not fit the offline sync, knows neither points nor "done by", and clients handle recurring VTODOs inconsistently.
- VTODOs in the subscription – calendar apps ignore VTODOs in subscriptions.

## Consequences

Only the RRULE parts in `Schedule::RULE_PARTS` are supported; invalid rules fall back to `FREQ=WEEKLY`. Completing tasks from a calendar app is not possible.
