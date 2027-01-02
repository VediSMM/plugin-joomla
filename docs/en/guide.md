# VediSMM for Joomla

Version 1.7.0. Create drafts from saved content. Ordinary saves send nothing. Select networks and publishing time in VediSMM.

## Connect

1. In Joomla 6 open **System → Install → Extensions** and upload `pkg_vedismm.zip`. Install the ru-RU language pack first if you need Russian.
2. Enable **System - VediSMM** under **System → Plugins** before opening its settings.
3. [Create an API token](https://vedismm.ru/app/api) with `posts:write` permission. Paste the token and save.

The token is stored in Joomla plugin parameters. Saving settings makes no API request. The first draft tests the token. Leave the token field blank to keep the saved token, enter a replacement or select **Remove saved token** and save. Revoke unused tokens in your workspace separately.

## Create your first draft

Edit an article in the administrator panel. In the **VediSMM** tab set **After saving** to **Create draft in VediSMM** and save. This applies once and requires permission to edit the article.

The plugin sends the title, the introduction and full text as plain text, the content URL and link settings to `https://vedismm.ru/api/v1/posts`. Add media in your workspace. Readers need access to the linked page.

After confirmation, choose **Open draft**. If confirmation is missing, check your drafts before retrying. Ask the administrator to check the token and `posts:write` permission if access is denied.

## Links and UTM tags

Both options default to off. Enable **Shorten links** in plugin settings for separate links per network. This enables **Add network source**. An empty or missing `utm_source` receives the network name while `utm_term` is preserved. If `utm_source` is already set, VediSMM keeps it and replaces any existing `utm_term` values with one network name.

[Accounts](https://vedismm.ru/app/accounts) · [Calendar](https://vedismm.ru/app/calendar) · [Import CSV](https://vedismm.ru/app/calendar/import)

## VK “Message community” button

Opt in when creating a draft. Choose a VK ID community with messages enabled and add 1–10 photos to the draft in VediSMM. The button opens the chat of the publishing community. The top-level `vk_message_button` flag is off by default and independent of link tracking. Check the VK preview before publishing.

## Audience

Choose “View audience report” in the VediSMM panel and sign in to your [workspace](https://vedismm.ru/app/audience). Review followers or members by network and account, 1/7/30-day changes, history and Excel export. Opening the link requires no token changes.

For server integrations, use `getAudienceReport` with `days` (7, 30 or 90), optional `accountId` and `page` (starting at 1). `GET /api/v1/analytics/audience-report` requires `analytics:read`. Keep the token on the server and restrict report access to the workspace owner. Request the next page when `has_more` is true. `null` means a measurement is unavailable.

<!-- vedismm:begin -->
## Agency client sites

Ask the owner to enable ChatGPT and API under agency access. In the agency client list choose Site token. Use it as the server-side Bearer token for this site only. Isolate configuration per client. Check destinations and start with a draft. Reset stored destination, project and post IDs when switching clients. Stop queued retries after revocation and obtain a new token after renewed consent. Never send credentials to chat or browser code.

## Drafts for one VK community

Create a community-scoped VediSMM token in [API settings](https://vedismm.ru/app/api). Set `VEDISMM_VK_ACCOUNT_ID` on the CMS server to the VediSMM connection ID shown there, for example `42`. Restart the CMS process. Keep the VK community key in VediSMM. Use only the VediSMM token in this plugin.

Create a draft and check its destination in VediSMM. This setting fills an empty selection for drafts only. A conflicting account, an account group or an invalid ID stops the request. Change both the ID and the token when switching communities. For multiple networks, remove the setting and use a suitable workspace token. A community token cannot read analytics.

All integration sessions and tokens in a workspace share 120 requests per minute and 3000 per hour. On HTTP 429, wait for `Retry-After`. [Access rules and examples](https://vedismm.ru/docs/api#vk-community-token)

For Threads, check the individual destination in VediSMM. If sign-in has expired, reconnect through OAuth. Verify uncertain delivery in the profile before retrying.

## RSS and Atom

Open RSS setup in the plugin and sign in as the workspace owner. Verify the public HTTPS feed URL, destinations and examples. Start in draft mode. Disable automatic plugin submissions for the same content to prevent duplicates. Manage feeds at https://vedismm.ru/app/rss.
<!-- vedismm:end -->
