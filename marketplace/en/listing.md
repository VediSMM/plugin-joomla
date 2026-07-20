# VediSMM for Joomla

Send Joomla articles to VediSMM as drafts, scheduled posts, or explicit publish jobs.

This system plugin requires a VediSMM account and sends server-side requests to `https://vedismm.ru/api/v1`. It stores the API token in plugin parameters, keeps the token hidden on later form renders, checks Joomla ACL and form tokens, and uses stable idempotency keys to avoid duplicate drafts.

Highlights:

- Default action creates a draft only.
- Schedule and publish are explicit administrator actions.
- English and Russian documentation and language files included.
