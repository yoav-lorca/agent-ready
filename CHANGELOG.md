# Changelog

## 3.1.4 – 2026-12-24

- New option for small servers: discovery addresses that do not exist under `/.well-known/` get an immediate "not found" without loading WordPress. It writes an `.htaccess` file in that folder only, skips addresses that another plugin serves, checks itself and undoes the change if something is wrong. Off by default.
- The check screen also looks at the cached copy of the home page, and warns when the Link headers are missing there.
- After an old catalog file is deleted from the server, the plugin writes its own copy by itself.

## 3.1.3 – 2026-12-24

- "Check again" on the Updates screen asks GitHub right away instead of using a copy that may be six hours old.
- Yoast SEO's schema aggregation endpoint is listed in the AI catalog and the API catalog when it is turned on.

## 3.1.2 – 2026-12-24

- The plugin can build and manage `/llms.txt`. Titles and descriptions come from Yoast SEO, Rank Math or AIOSEO, or from WordPress when no SEO plugin is active, and can be edited or left out per page on the settings screen. Off by default on sites that already use the plugin.
- Moving from an older version that builds its own llms.txt keeps the same sections and entries.
- On multilingual sites (Polylang, WPML) the Markdown copy of a page states the language of that page.
- robots.txt lines that an older version placed inside the `User-agent: *` group are now copied too.

## 3.0.3 – not released separately

- Agent files are cached for five minutes instead of inheriting 30 days from Apache's mod_expires, so a changed phone number or address reaches server caches such as Engintron quickly.
- Markdown sent for `Accept: text/markdown` now also tells Cloudflare APO not to store it, and carries an expired date.
- The check screen warns when a server cache is still serving an old copy of an agent file.

## 3.0.2 – 2026-12-23

- First public release: one plugin for all sites, with settings stored in the database.
- Runs next to an older version in standby, copies its data and compares the output before switching.
- Structured data is merged into the Yoast SEO entity when Yoast is active.
- The settings script is embedded in the page, so a CDN cannot serve an outdated copy.
