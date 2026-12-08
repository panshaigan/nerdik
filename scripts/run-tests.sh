#!/usr/bin/env bash
# Run PHPUnit via Sail with an explicit scope (file, directory, or --filter).
#
# Refuses a bare full-suite run unless you pass --all (CI-style parity).
# Use this from agents and nested shells so argv is not lost through Make ARGS=
# or PowerShell → WSL quoting.
#
# Examples:
#   ./scripts/run-tests.sh tests/Feature/Discussions/DiscussionPostStreamTest.php
#   ./scripts/run-tests.sh --filter=DiscussionPostStreamTest
#   ./scripts/run-tests.sh --filter='FooTest|BarTest'
#   ./scripts/run-tests.sh --all
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PASSTHROUGH="${ROOT}/scripts/make-passthrough.sh"

if [[ ! -x "$PASSTHROUGH" ]]; then
    echo "Missing or non-executable: ${PASSTHROUGH}" >&2
    exit 1
fi

if [[ $# -eq 0 ]]; then
    cat >&2 <<'EOF'
Usage: ./scripts/run-tests.sh <scope...>
       ./scripts/run-tests.sh --all [extra phpunit args]

Scope (pick at least one of):
  tests/Feature/SomeTest.php
  tests/Feature/SomeDir
  --filter=SomeTest
  --filter='FooTest|BarTest'

Full suite (intentional only):
  ./scripts/run-tests.sh --all

Prefer over: make test ARGS='--filter=…' from Windows or wsl -e bash -lc '…'
Use instead: make -- test tests/Feature/SomeTest.php   (from a normal WSL shell)
EOF
    exit 2
fi

if [[ "$1" == "--all" ]]; then
    shift
    exec "$PASSTHROUGH" test "$@"
fi

exec "$PASSTHROUGH" test "$@"