# LacakWaskitha simulator and demo utilities

This directory contains local tooling for generating security telemetry, preparing a clean demo database, and installing the local firewall block helper used by the agent.

## Prerequisites

- PHP 8.5+ and Composer
- SQLite with the PHP SQLite extension
- Python 3.10+
- Python `requests` package:

    ```bash
    pip install requests
    ```

- For firewall installation: Linux with `ufw`, root access, and `visudo`

## Initial setup

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
npm install
npm run build
```

Set these values in `.env` for local testing:

```dotenv
BROADCAST_CONNECTION=reverb
APP_AGENT_SECRET=choose-a-local-secret
REVERB_APP_ID=local
REVERB_APP_KEY=local-key
REVERB_APP_SECRET=local-secret
REVERB_HOST=localhost
REVERB_PORT=8080
REVERB_SCHEME=http
REVERB_SERVER_HOST=0.0.0.0
REVERB_SERVER_PORT=8080
VITE_REVERB_APP_KEY="${REVERB_APP_KEY}"
VITE_REVERB_HOST="${REVERB_HOST}"
VITE_REVERB_PORT="${REVERB_PORT}"
VITE_REVERB_SCHEME="${REVERB_SCHEME}"
```

`APP_AGENT_SECRET` is a shared secret for local ingestion clients. Use a different value outside local development.

## Attack simulator

The simulator posts telemetry to `/api/telemetry/logs`. It expects the same secret in `APP_AGENT_SECRET` and the `X-Agent-Token` header.

Validate generated payloads without sending them:

```bash
python simulations/attack_simulator.py --validate --scenario ssh-brute --count 5
```

Print generated payloads without sending them:

```bash
python simulations/attack_simulator.py --dry-run --scenario ssh-brute --count 5
```

Send a small SSH brute-force burst:

```bash
python simulations/attack_simulator.py --scenario ssh-brute --count 5
```

Other scenarios:

```bash
python simulations/attack_simulator.py --scenario sqli --count 2
python simulations/attack_simulator.py --scenario scan --count 10
python simulations/attack_simulator.py --scenario mixed --count 12
```

Useful flags:

- `--base-url http://localhost:8000` — override the app URL
- `--token <secret>` — override `APP_AGENT_SECRET`
- `--server auth-srv-01` — force a source server
- `--source-ip 203.0.113.10` — force a source IP
- `--delay 0.5` — delay between requests
- `--concurrent 4` — send requests concurrently
- `--quiet` — reduce output

Expected local result: a 5-event SSH burst produces authentication log rows, correlation activity, and an incident when the configured rule threshold is met. Open the incidents view to inspect the result.

## Firewall helper

`setup-firewall.sh` installs `/usr/local/bin/logIn-block-ip` and a sudoers rule that permits only that wrapper. It requires root and modifies files under `/usr/local/bin` and `/etc/sudoers.d`.

For local development without changing the system firewall:

```bash
sudo bash simulations/setup-firewall.sh --mock --php-user "$(whoami)"
```

For a Linux host using UFW:

```bash
sudo bash simulations/setup-firewall.sh --php-user www-data
```

The mock mode writes blocked IPs to `/tmp/login-block-ip.log`. The UFW mode applies `ufw deny from <ip> to any` through the installed wrapper. Review the script before running it on a shared machine.

## Reset the demo database and queues

```bash
bash simulations/demo-reset.sh
```

This clears Laravel caches, recreates `database/database.sqlite`, runs migrations and seeders, clears queued and failed jobs, and signals workers to restart. It is intentionally destructive to the local demo database.

To also reset UFW state:

```bash
bash simulations/demo-reset.sh --reset-firewall
```

This second form changes the host firewall and requires root privileges.

## Running the local application

In separate terminals:

```bash
php artisan reverb:start
php artisan queue:work --queue=ingestion,correlation,agents
php artisan serve
```

Then run the simulator in another terminal.

## Troubleshooting

| Symptom                                  | Check                                                                                                             |
| ---------------------------------------- | ----------------------------------------------------------------------------------------------------------------- |
| `401`                                    | `APP_AGENT_SECRET` in `.env` matches the simulator token and `services.ingestion.token` reads the same variable.  |
| `404`                                    | The app is serving the current code and `POST /api/telemetry/logs` is registered.                                 |
| `422`                                    | The payload is missing `host`, `source`, or `payload`, or the source is unsupported. Run with `--validate` first. |
| `5xx`                                    | Check `storage/logs/laravel.log`.                                                                                 |
| Events appear but no incident is created | Check the seeded rules, queue workers, and the `ingestion`, `correlation`, and `agents` worker output.            |
| No live UI update                        | Confirm Reverb is running and `BROADCAST_CONNECTION=reverb`.                                                      |
| Block attempt fails                      | Check `/tmp/login-block-ip.log` in mock mode, or `sudo ufw status` in UFW mode.                                   |

Do not commit `.env`, SQLite databases, logs, or locally generated artifacts.
