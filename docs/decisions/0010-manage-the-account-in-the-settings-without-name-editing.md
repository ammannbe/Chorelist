# 0010 – Manage the account at the bottom of the settings; no name editing

- Status: accepted
- Date: 2026-11-07
- Source: commit `64bd265` (body), merge `de6a3f4`, AGENTS.md «Manage account in the settings». Reconstructed on 2026-12-31 from git history and project docs.

## Context

The app had a separate `/account` page; Shoppinglist manages the account in its settings.

## Decision

Same as Shoppinglist: "Manage account" at the bottom of the settings (log out, link/unlink in dialogs, AccountManager profile for linked accounts, e-mail/password and passkeys for local ones, delete last). Endpoints answer JSON, the section is disabled offline, `/account` redirects to `/#/settings`. The name is not editable: linked accounts take the provider's name on every login; local accounts keep the one from the registration. Changing the e-mail needs the current password.

## Alternatives considered

- Keeping the `/account` page – replaced by this change.

## Consequences

Names are what the members see in lists, history and notifications; a wrong local name cannot be fixed in the app. Names set on the former account page stay.
