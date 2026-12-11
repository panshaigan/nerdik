#!/usr/bin/env bash
# Concurrent PHP built-in server for GitHub Actions Playwright.
#
# Use php -S directly. Laravel's ServeCommand watcher drops extra CLI-server
# workers unless pcntl/posix (or --no-reload) is available, and Livewire then
# deadlocks on overlapping requests. PHP_CLI_SERVER_WORKERS is set on php -S.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
HOST="${E2E_SERVER_HOST:-127.0.0.1}"
PORT="${E2E_SERVER_PORT:-8000}"
WORKERS="${PHP_CLI_SERVER_WORKERS:-8}"
ROUTER="${ROOT}/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php"

if [[ ! -f "$ROUTER" ]]; then
    echo "Laravel server router not found at ${ROUTER}" >&2
    exit 1
fi

export PHP_CLI_SERVER_WORKERS="${WORKERS}"
cd "${ROOT}/public"
exec php -S "${HOST}:${PORT}" "$ROUTER"
