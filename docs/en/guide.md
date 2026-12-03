# VediSMM for Joomla Guide

VediSMM for Joomla is a system plugin that sends administrator-approved articles to VediSMM.

## Setup

1. Install `pkg_vedismm.zip` in Joomla Extensions.
2. Enable the System - VediSMM plugin.
3. Add a VediSMM API token in the plugin parameters.
4. Leave the token field empty to keep the saved token.

## Workflow

On the Joomla article form, choose **Create a VediSMM draft** under **After
saving** to send that saved version. The action is one-shot: ordinary saves do
not contact VediSMM. Joomla's native form token and article edit permission are
checked again before the configured API transport runs.

The plugin creates a VediSMM draft first. Scheduling and publishing are explicit authenticated administrator actions protected by Joomla ACL and form tokens.

## Tracking Links

The plugin parameters include Joomla switcher controls for **Shorten links**
and **Add network source**. Both default to off. Joomla displays the source
control only while shortening is enabled, and the request mapping always
forces source attribution off when shortening is off. Values are sent only
under `options.tracking`; the plugin neither rewrites article URLs nor stores
generated-link state.
The native extension-save event also clears a previously saved source value
when shortening is turned off, and submissions read the resulting plugin
parameters directly.

VediSMM creates a separate short link for each target network. With source
attribution enabled, if a non-empty `utm_source` is absent, VediSMM adds
`utm_source=<network>` and preserves an existing `utm_term`. If `utm_source`
exists, VediSMM preserves it and replaces every existing `utm_term` (or adds
one) with exactly one `utm_term=<network>`. Other query parameters, encoded
values, their order, and the fragment remain unchanged.

## Calendar readiness and CSV import

Use the [VediSMM calendar](https://vedismm.ru/app/calendar) to review which scheduled destinations may need attention. Use [CSV import](https://vedismm.ru/app/calendar/import) for full content plans. This integration continues to send individual CMS entries.

If VediSMM reports an inactive social account, open [Connected accounts](https://vedismm.ru/app/accounts), confirm the affected destination, and reconnect it if requested. Then recheck the calendar or recover only copies that VediSMM confirmed were skipped. An invalid integration API token or missing API scope is corrected in the CMS configuration, while a temporary social-network outage should be checked again later. The integration does not retry already delivered posts.

For a custom batch integration, use the [REST API reference](https://vedismm.ru/docs/api) to preview the calendar import and confirm the validated plan separately.
