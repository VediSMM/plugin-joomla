# VediSMM for Joomla

Version 1.4.0. Create drafts from saved content. Ordinary saves send nothing. Select networks and publishing time in VediSMM.

## Connect

1. In Joomla 6 open **System → Install → Extensions** and upload `pkg_vedismm.zip`. Install the ru-RU language pack first if you need Russian.
2. Enable **System - VediSMM** under **System → Plugins** before opening its settings.
3. [Create an API token](https://vedismm.ru/app/api) with `posts:write` permission. Paste the token and save.

Edit an article in the administrator panel. In the **VediSMM** tab set **After saving** to **Create draft in VediSMM** and save. This applies once and requires permission to edit the article.

[User guide](docs/en/guide.md) · [По-русски](README.ru.md)

## VK “Message community” button

Opt in when creating a draft. Choose a VK ID community with messages enabled and add 1–10 photos to the draft in VediSMM. The button opens the chat of the publishing community. The top-level `vk_message_button` flag is off by default and independent of link tracking. Check the VK preview before publishing.
