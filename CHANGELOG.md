# Changelog

## 3.0.2 – 2026-12-23

- First public release: one plugin for all sites, with settings stored in the database.
- Runs next to an older version in standby, copies its data and compares the output before switching.
- Structured data is merged into the Yoast SEO entity when Yoast is active.
- The settings script is embedded in the page, so a CDN cannot serve an outdated copy.
