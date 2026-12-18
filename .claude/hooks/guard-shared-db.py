"""PreToolUse hook (Bash): local development and Render share ONE Neon database through DB_URL in
sfk-platform/.env, so an artisan command that changes the database would change the shared data.

Blocks migrate (and :fresh / :refresh / :reset / :rollback / :install), db:wipe, db:seed and legacy:import unless
the command clears DB_URL for a one-off container (`docker compose run ... -e DB_URL= app php artisan ...`), which
points it at the local `pgsql` service. Read-only commands (migrate:status, tests) pass.
"""
import json
import re
import sys

try:
    command = (json.load(sys.stdin).get("tool_input") or {}).get("command") or ""
except ValueError:
    sys.exit(0)

writes = re.search(
    r"\bartisan\s+(?:-\S+\s+)*(migrate(?::(?:fresh|refresh|reset|rollback|install))?|db:wipe|db:seed|legacy:import)(?![\w:-])",
    command,
)
local = re.search(r"(?:^|\s)-e\s+DB_URL=(?=\s)", command)

if writes and not local:
    sys.stderr.write(
        f"Blocked: `artisan {writes.group(1)}` would write to the shared Neon database (DB_URL in sfk-platform/.env, "
        "also used by Render). Ask the user first. For the local database run it in a one-off container: "
        "MSYS_NO_PATHCONV=1 docker compose run --rm --no-deps -T -e DB_URL= app php artisan ...\n"
    )
    sys.exit(2)
sys.exit(0)
