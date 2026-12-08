#!/usr/bin/env bash
set -euo pipefail

if [[ "${1:-}" == "--help" || "${1:-}" == "-h" ]]; then
    cat <<'USAGE'
Usage: bash docs/smoke-tests/agent-validation.sh --run

Runs the local end-to-end validation. This command:
  - destroys and recreates database/database.sqlite,
  - starts Reverb, a queue worker, and the HTTP server,
  - sends live telemetry from simulations/attack_simulator.py,
  - calls the configured LLM provider,
  - requires the block_ip tool to succeed.

Use --keep-services only for debugging; normally the script stops its processes.
USAGE
    exit 0
fi

if [[ "${1:-}" != "--run" ]]; then
    echo "Refusing to run without --run because this resets the local demo database." >&2
    echo "Run with --help for details." >&2
    exit 2
fi

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT"

PORT="${AGENT_VALIDATION_PORT:-8123}"
WAIT_SECONDS="${AGENT_VALIDATION_WAIT_SECONDS:-90}"
BASE_URL="http://127.0.0.1:${PORT}"
ATTACK_IP="203.0.113.240"
LOG_DIR="storage/logs"
mkdir -p "$LOG_DIR"

for command in php python3 curl sqlite3; do
    if ! command -v "$command" >/dev/null 2>&1; then
        echo "Missing required command: $command" >&2
        exit 1
    fi
done

if [[ ! -x /usr/local/bin/logIn-block-ip ]]; then
    echo "Missing executable /usr/local/bin/logIn-block-ip." >&2
    echo "Install the mock or UFW wrapper first; without it block_ip cannot succeed." >&2
    exit 1
fi

if [[ ! -f database/database.sqlite ]]; then
    touch database/database.sqlite
fi

echo "Resetting the local database..."
php artisan migrate:fresh --seed --force

if [[ -f .env ]]; then
    set -a
    # shellcheck disable=SC1091
    . ./.env
    set +a
fi

if [[ -z "${APP_AGENT_SECRET:-}" ]]; then
    echo "APP_AGENT_SECRET is not set in .env or the environment." >&2
    exit 1
fi

reverb_pid=""
queue_pid=""
server_pid=""

cleanup() {
    for pid in "$server_pid" "$queue_pid" "$reverb_pid"; do
        if [[ -n "$pid" ]] && kill -0 "$pid" 2>/dev/null; then
            kill "$pid" 2>/dev/null || true
        fi
    done
}
trap cleanup EXIT INT TERM

echo "Starting Reverb..."
php artisan reverb:start >"$LOG_DIR/agent-validation-reverb.log" 2>&1 &
reverb_pid=$!

echo "Starting queue worker..."
php artisan queue:work --queue=ingestion,correlation,agents --tries=1 --timeout=60 \
    >"$LOG_DIR/agent-validation-queue.log" 2>&1 &
queue_pid=$!

echo "Starting HTTP server on ${BASE_URL}..."
php artisan serve --host=127.0.0.1 --port="$PORT" >"$LOG_DIR/agent-validation-serve.log" 2>&1 &
server_pid=$!

for attempt in $(seq 1 30); do
    if curl --fail --silent "$BASE_URL/up" >/dev/null; then
        break
    fi

    if ! kill -0 "$server_pid" 2>/dev/null; then
        echo "HTTP server stopped unexpectedly. See $LOG_DIR/agent-validation-serve.log" >&2
        exit 1
    fi

    sleep 1

    if [[ "$attempt" == "30" ]]; then
        echo "HTTP server did not become ready. See $LOG_DIR/agent-validation-serve.log" >&2
        exit 1
    fi
done

echo "Sending five SSH failure events..."
python3 simulations/attack_simulator.py \
    --base-url "$BASE_URL" \
    --token "$APP_AGENT_SECRET" \
    --scenario ssh-brute \
    --count 5 \
    --source-ip "$ATTACK_IP" \
    --server auth-srv-01 \
    --delay 0.2

echo "Waiting ${WAIT_SECONDS}s for correlation and agent execution..."
sleep "$WAIT_SECONDS"

php -r '
$db = new PDO("sqlite:" . $argv[1]);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$ip = $argv[2];

$countStatement = $db->prepare("SELECT COUNT(*) FROM logs WHERE source_ip = ?");
$countStatement->execute([$ip]);
$logCount = (int) $countStatement->fetchColumn();

$incident = $db->prepare("SELECT incident_id, status, triggered_rule_id FROM incidents WHERE attacker_ip = ? ORDER BY created_at DESC LIMIT 1");
$incident->execute([$ip]);
$incidentRow = $incident->fetch(PDO::FETCH_ASSOC);

$runRow = null;
$bannedCount = 0;
if ($incidentRow) {
    $run = $db->prepare("SELECT status, execution_steps FROM agent_runs WHERE incident_id = ? ORDER BY id DESC LIMIT 1");
    $run->execute([$incidentRow["incident_id"]]);
    $runRow = $run->fetch(PDO::FETCH_ASSOC) ?: null;

    $banned = $db->prepare("SELECT COUNT(*) FROM banned_ips WHERE incident_id = ?");
    $banned->execute([$incidentRow["incident_id"]]);
    $bannedCount = (int) $banned->fetchColumn();
}

$summary = $incidentRow
    ? "1 ({$incidentRow["incident_id"]}, {$incidentRow["status"]}, {$incidentRow["triggered_rule_id"]})"
    : "0";
echo "logs={$logCount}\n";
echo "incidents={$summary}\n";
echo "agent_runs=" . ($runRow ? "1 ({$runRow["status"]})" : "0") . "\n";
echo "banned_ips={$bannedCount}\n";

$steps = $runRow ? json_decode($runRow["execution_steps"] ?? "[]", true) : [];
echo "agent_steps=" . (is_array($steps) ? count($steps) : 0) . "\n";

$failed = [];
if ($logCount !== 5) { $failed[] = "expected 5 logs"; }
if (! $incidentRow) { $failed[] = "expected one incident"; }
if ($incidentRow && $incidentRow["triggered_rule_id"] !== "RULE-SSH-01") { $failed[] = "unexpected rule"; }
if ($incidentRow && $incidentRow["status"] !== "MITIGATED") { $failed[] = "incident status is not MITIGATED"; }
if (! $runRow || $runRow["status"] !== "COMPLETED") { $failed[] = "agent run did not complete"; }
if (! is_array($steps) || $steps === []) { $failed[] = "agent run has no persisted steps"; }
if ($bannedCount !== 1) { $failed[] = "expected one banned IP row"; }

if ($failed !== []) {
    fwrite(STDERR, "FAIL: " . implode("; ", $failed) . "\n");
    exit(1);
}

echo "PASS - end-to-end agent validation satisfied the acceptance checks.\n";
' "$ROOT/database/database.sqlite" "$ATTACK_IP"

echo "Logs written to:"
echo "  $LOG_DIR/agent-validation-reverb.log"
echo "  $LOG_DIR/agent-validation-queue.log"
echo "  $LOG_DIR/agent-validation-serve.log"
echo "Open http://localhost:8000 or your configured app URL and inspect the incident UI before finishing validation."
