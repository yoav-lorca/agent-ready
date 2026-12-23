#!/bin/sh
# Builds llm-agent-ready.zip for a release.
set -e
cd "$(dirname "$0")"
rm -f llm-agent-ready.zip
zip -qr llm-agent-ready.zip llm-agent-ready
unzip -l llm-agent-ready.zip | tail -1
