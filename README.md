# VediSMM for Joomla

Version 1.5.0. Create drafts from saved content. Ordinary saves send nothing. Select networks and publishing time in VediSMM.

## Connect

1. In Joomla 6 open **System → Install → Extensions** and upload `pkg_vedismm.zip`. Install the ru-RU language pack first if you need Russian.
2. Enable **System - VediSMM** under **System → Plugins** before opening its settings.
3. [Create an API token](https://vedismm.ru/app/api) with `posts:write` permission. Paste the token and save.

Edit an article in the administrator panel. In the **VediSMM** tab set **After saving** to **Create draft in VediSMM** and save. This applies once and requires permission to edit the article.

[User guide](docs/en/guide.md) · [По-русски](README.ru.md)

## VK “Message community” button

Opt in when creating a draft. Choose a VK ID community with messages enabled and add 1–10 photos to the draft in VediSMM. The button opens the chat of the publishing community. The top-level `vk_message_button` flag is off by default and independent of link tracking. Check the VK preview before publishing.

## Request limits

Authenticated requests send `plugin-joomla` in `X-VediSMM-Client`. API, MCP, SDK and plugin requests share a per-user quota. On HTTP 429, wait for the number of seconds in `Retry-After`. Check usage in the [dashboard](https://vedismm.ru/app/api).

## Audience

Choose “View audience report” in the VediSMM panel and sign in to your [workspace](https://vedismm.ru/app/audience). Review followers or members by network and account, 1/7/30-day changes, history and Excel export. Opening the link requires no token changes.

For server integrations, use `getAudienceReport` with `days` (7, 30 or 90), optional `accountId` and `page` (starting at 1). `GET /api/v1/analytics/audience-report` requires `analytics:read`. Keep the token on the server and restrict report access to the workspace owner. Request the next page when `has_more` is true. `null` means a measurement is unavailable.
