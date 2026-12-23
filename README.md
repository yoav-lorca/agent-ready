# Agent Ready

A WordPress plugin that makes a site readable for AI agents. By [Lorca Digital](https://www.lorca.co.il).

One code base for every site: all texts and facts are stored in the site's own settings, never in the code.

## What it adds

- A Markdown version of every page and product (add `.md` to the URL), and optionally `Accept: text/markdown`
- `/agents.md`, an Agent Skill, an AI catalog, an API catalog and `/docs/api`
- `Link` headers, read-only WebMCP tools and structured data merged into the existing entity
- A Hebrew settings screen with before/after confirmation, history, restore and JSON export/import
- A safety probe that keeps Markdown out of shared caches, and turns the feature off if visitors ever receive it

## Install

Download `llm-agent-ready.zip` from the [latest release](https://github.com/yoav-lorca/agent-ready/releases/latest), then in WordPress go to Plugins → Add New → Upload Plugin.
Requires WordPress 6.2+ and PHP 7.4+. Until the settings are saved, the plugin changes nothing on the site.

## Updates

New releases appear on the normal WordPress updates screen. They are never installed automatically: an administrator has to click.

## Releasing a version

1. Change `Version` and `VERSION` in `llm-agent-ready/llm-agent-ready.php`, and add a line to `CHANGELOG.md`.
2. Run `sh build.sh`.
3. Create a release tagged `vX.Y.Z` and attach `llm-agent-ready.zip` under exactly that name.

Never commit client names, texts, exported settings or credentials to this repository.
