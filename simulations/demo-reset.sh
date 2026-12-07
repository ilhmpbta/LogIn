#!/usr/bin/env bash
set -euo pipefail

RESET_FIREWALL=0

while [[ $# -gt 0 ]]; do
    case "$1" in
        --reset-firewall)
            RESET_FIREWALL=1
            shift
            ;;
        --help)
            echo "Usage: bash $0 [--reset-firewall]"
            exit 0
            ;;
        *)
            echo "Unknown option: $1" >&2
            exit 1
            ;;
    esac
done

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

[[ -f artisan ]] || { echo "artisan not found in $ROOT." >&2; exit 1; }

required_migrations=(
    "*_create_logs_table.php"
    "*_create_rules_table.php"
    "*_create_incidents_table.php"
    "*_create_banned_ips_table.php"
)

for pattern in "${required_migrations[@]}"; do
    compgen -G "database/migrations/${pattern}" >/dev/null || {
        echo "Missing required migration matching: $pattern" >&2
        exit 1
    }
done

if [[ -f .env ]]; then
    if ! grep -q '^APP_AGENT_SECRET=' .env; then
        echo "WARNING: .env is missing APP_AGENT_SECRET." >&2
    fi
    if ! grep -q '^BROADCAST_CONNECTION=reverb$' .env; then
        echo "WARNING: .env BROADCAST_CONNECTION is not set to reverb." >&2
    fi
else
    echo "WARNING: .env not found. Copy .env.example to .env first." >&2
fi

echo "Clearing application caches..."
php artisan optimize:clear

mkdir -p database
touch database/database.sqlite

echo "Rebuilding the local database..."
php artisan migrate:fresh --seed --force

echo "Clearing queued jobs..."
php artisan queue:clear --queue=ingestion,correlation,agents,default || true
php artisan queue:flush || true
php artisan queue:restart || true

echo "Restarting Reverb workers..."
php artisan reverb:restart || true

if [[ $RESET_FIREWALL -eq 1 ]]; then
    if ! command -v ufw >/dev/null 2>&1; then
        echo "ufw is not installed; skipping firewall reset." >&2
    else
        echo "Resetting firewall..."
        sudo ufw --force reset
        sudo ufw --force enable
    fi
fi

echo "Demo state reset complete."
echo "Restart foreground Reverb and queue workers before testing."
