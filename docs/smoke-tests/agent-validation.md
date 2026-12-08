# Agent end-to-end validation

This is the final local validation for the SSH brute-force → incident → agent → firewall flow. It hits the configured LLM provider and changes the local SQLite database. Do not run it against production data.

## Preconditions

- Dependencies are installed: `composer install` and `npm install`.
- `.env` exists and contains:
    - `APP_AGENT_SECRET`
    - `OPENAI_URL`, `OPENAI_API_KEY`, and `OPENAI_MODEL`
    - `BROADCAST_CONNECTION=reverb`
    - `QUEUE_CONNECTION=database`
    - `DB_CONNECTION=sqlite`
- `database/database.sqlite` exists. The helper script recreates it.
- `/usr/local/bin/logIn-block-ip` is installed and executable. For local development on Linux or macOS, use the mock installer only after approving its system-level writes:

    ```bash
    sudo bash simulations/setup-firewall.sh --mock --php-user "$(whoami)"
    ```

    It writes `/usr/local/bin/logIn-block-ip`, `/etc/sudoers.d/logIn`, and `/tmp/login-block-ip.log`.

- The frontend is built or the Vite dev server is running.
- The configured model can call tools. Verify that separately with:

    ```bash
    php docs/smoke-tests/prism-tool-calling.php
    ```

## Automated local validation

This command destroys and recreates `database/database.sqlite`, starts Reverb, a queue worker, and a local HTTP server, sends five SSH failure events, waits for processing, and checks the database:

```bash
bash docs/smoke-tests/agent-validation.sh --run
```

The script uses a fixed documentation-range test IP, `203.0.113.240`, so it does not target a real host.

Expected result:

```text
logs=5
incidents=1 (..., MITIGATED, RULE-SSH-01)
agent_runs=1 (COMPLETED)
banned_ips=1
agent_steps=<one or more>
PASS - end-to-end agent validation satisfied the acceptance checks.
```

The script writes service logs to `storage/logs/agent-validation-*.log`. These files are ignored by Git.

## Manual validation

1. Reset the local database:

    ```bash
    php artisan migrate:fresh --seed --force
    ```

2. In separate terminals, start each process:

    ```bash
    php artisan reverb:start
    php artisan queue:work --queue=ingestion,correlation,agents
    php artisan serve
    ```

3. Send five events:

    ```bash
    python simulations/attack_simulator.py \
      --scenario ssh-brute \
      --count 5 \
      --source-ip 203.0.113.240 \
      --server auth-srv-01
    ```

4. Verify the database:

    - `logs` contains five rows for `203.0.113.240`.
    - `incidents` contains one `RULE-SSH-01` row.
    - The incident status is `MITIGATED`.
    - `agent_runs` contains one `COMPLETED` row with persisted `execution_steps`.
    - `banned_ips` contains one row for the incident.
    - The mock wrapper log or UFW output shows the block.

5. Open `/incidents/{incident_id}` in the browser.

    Confirm:

    - the thought stream renders,
    - the status badge reaches `MITIGATED`,
    - there are no console errors,
    - demo mode is off.

## Failure guide

| Symptom                                      | Likely cause                                                                                                          |
| -------------------------------------------- | --------------------------------------------------------------------------------------------------------------------- |
| Tool-calling smoke test returns no tool call | The configured model or gateway does not support tools. Try a tool-capable model via `OPENAI_MODEL`.                  |
| `401` from the simulator                     | `APP_AGENT_SECRET` differs between `.env` and the simulator.                                                          |
| `404` from telemetry                         | The app is not serving the current code or `/api/telemetry/logs` is missing.                                          |
| `422` from telemetry                         | The telemetry payload or source mapping is invalid.                                                                   |
| Logs appear but no incident                  | Check the rule seeder, `correlation` worker, and application logs.                                                    |
| Incident remains `ANALYZING`                 | Check the `agents` worker and provider/network errors.                                                                |
| Incident becomes `NEW`                       | The agent completed without performing a block; inspect `agent_runs.execution_steps`.                                 |
| `agent_runs` is missing                      | Confirm `AnalyzeIncidentJob` was dispatched and the `agents` worker consumed it.                                      |
| `banned_ips` is empty                        | Inspect the `block_ip` tool result. The executable wrapper may be missing, not executable, or not allowed by sudoers. |
| No live UI update                            | Confirm Reverb is running and `BROADCAST_CONNECTION=reverb`; check `storage/logs/laravel.log`.                        |

## Evidence to retain

Keep the command output and, where possible, a screenshot of the incident page. Store evidence outside the public repository or in an agreed private location. Do not commit local logs, `.env`, SQLite databases, API keys, or gateway credentials.
