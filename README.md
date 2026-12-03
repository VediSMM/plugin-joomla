# VediSMM for Joomla

VediSMM for Joomla connects Joomla editorial content to the VediSMM API at `https://vedismm.ru/api/v1`.
The plugin will normalize CMS content into the shared `DraftInput` contract, create VediSMM drafts, and let an editor explicitly schedule or publish them.

Status: `1.1.0`.

## Planned Scope

- Store the VediSMM API token only in server-side Joomla configuration.
- Map a Joomla content entity to `title`, `content`, `link`, `account_ids`, `group_ids`, and `media_ids`.
- Create drafts with a stable CMS-scoped idempotency key.
- Offer explicit draft, schedule, and publish actions. No automatic publish on content save.
- Offer native, dependent link-shortening and network-source settings, both off by default.
- Redact credentials and API tokens from logs, UI, test output, and screenshots.

Tracking choices are sent only as `options.tracking.shorten_links` and
`options.tracking.add_source`. Source attribution is available only while link
shortening is enabled; disabling shortening forces source attribution off. The
plugin sends original content and URLs unchanged and stores no generated-link
state.

Saved plugin parameters are the submission source of truth. Joomla's native
extension-save event normalizes them to `0`/`1` and clears `add_source` whenever
shortening is off, so a hidden stale value cannot reactivate later.

When source attribution is enabled, VediSMM uses each target network key. If a
non-empty `utm_source` is absent, it adds `utm_source=<network>` and preserves
any existing `utm_term`. If `utm_source` exists, it is preserved and all
existing `utm_term` values are replaced (or one is added) with exactly one
`utm_term=<network>`. Other query parameters, encoded values, their order, and
the fragment remain unchanged.

## Local Development

This repository is intentionally independent from the main VediSMM application repository.
Use the shared CMS plugin contract fixtures from `docs/cms-plugin-contract.json` in the main repository until a packaged test fixture is released here.

## Distribution

The free public listing target is Joomla Extensions Directory: https://extensions.joomla.org/
Russian documentation is available in [README.ru.md](README.ru.md).

Support: GitHub Issues.
Security reports: use this repository's GitHub Security policy, not public issues.

## Calendar readiness and CSV import

Use the [VediSMM calendar](https://vedismm.ru/app/calendar) to review which scheduled destinations may need attention. Use [CSV import](https://vedismm.ru/app/calendar/import) for full content plans. This integration continues to send individual CMS entries.

If VediSMM reports an inactive social account, open [Connected accounts](https://vedismm.ru/app/accounts), confirm the affected destination, and reconnect it if requested. Then recheck the calendar or recover only copies that VediSMM confirmed were skipped. An invalid integration API token or missing API scope is corrected in the CMS configuration, while a temporary social-network outage should be checked again later. The integration does not retry already delivered posts.

For a custom batch integration, use the [REST API reference](https://vedismm.ru/docs/api) to preview the calendar import and confirm the validated plan separately.
