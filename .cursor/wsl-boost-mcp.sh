#!/usr/bin/env bash
# Grok Build (Agents Window) on Windows spawns MCP from the host and does not
# expand ${workspaceFolder} in .cursor/mcp.json — use an absolute path in mcp.json
# to this script, or set a Windows user env var workspaceFolder before starting Cursor.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

export APP_ENV=local
exec ./vendor/bin/sail artisan boost:mcp