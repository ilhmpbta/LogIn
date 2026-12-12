# Deployment

This repository includes two Ansible playbooks for a single Ubuntu/Debian
host running Nginx, PHP-FPM, SQLite, Reverb, and database queue workers:

- `ansible/provision.yml` installs the required host packages.
- `ansible/playbook.yml` deploys an immutable release, runs migrations against
  the shared SQLite database, atomically switches `current`, reloads PHP-FPM,
  and restarts the Reverb and queue services.

The provisioning playbook is a one-time host setup step. Do not run it as part
of every application deployment.

## Assumptions

- Ubuntu or Debian with `systemd`, `apt`, and outbound HTTPS access for package
  repositories.
- PHP 8.5 is available through the configured PHP repository. Ubuntu hosts use
  the Ondřej PPA; Debian hosts use the SURY PHP repository.
- Node 22 is installed from NodeSource.
- The application listens at `/var/www/login` unless overridden.
- The SSH account in `DEPLOY_USER` can write to `/var/www/login` and run the
  required systemctl commands through passwordless sudo. The deployment uses
  that account by default; it does not require a separate `deploy` account.
  To use a dedicated account, create it first and pass
  `-e deploy_user=<account>` or set `deploy_user` in the inventory.
- TLS is terminated by Nginx or an upstream proxy. The included Nginx template
  is HTTP-only so it can be adapted safely.
- `/usr/local/bin/logIn-block-ip` is installed separately if agent firewall
  blocking is required in production. The deployment does not install it.

## Server layout

```text
/var/www/login/
  current -> releases/<timestamp>-<sha>
  releases/
  shared/
    .env
    database/database.sqlite
    storage/
    backups/
```

`shared/.env`, `shared/storage`, and the SQLite database are linked into each
release. Never commit the real `shared/.env`.

## One-time host setup

There are two ways to provision the host. They are equivalent; choose one.

### Option A: run it from a machine with Ansible

It installs Nginx, PHP 8.5 and required extensions, Node 22, Composer, Git, and
SQLite, then enables PHP-FPM and Nginx:

```bash
ansible-playbook -i "$DEPLOY_HOST," -u "$DEPLOY_USER" --private-key ~/.ssh/deploy_key ansible/provision.yml
```

If your sudo user requires a password, add `--ask-become-pass`.

### Option B: provision through GitHub Actions

A push to any branch matching `deploy/**` runs the `Provision production host`
job after CI passes. This job runs `ansible/provision.yml` against the
`production` environment and does **not** deploy the application.

Use this to validate a provisioning change before merging it to `main`:

```bash
git switch -c deploy/provision-host
git add ansible/provision.yml .github/workflows/tests.yml docs/deployment.md
git commit -m "chore(deploy): provision production host"
git push -u origin deploy/provision-host
```

Configure the `production` environment to require reviewer approval. This makes
the provision run an explicit, audited production action. Do not push unrelated
changes to a `deploy/**` branch.

The provisioning playbook does not create SSH users, secrets, firewall rules,
or the production Nginx virtual host. Create the shared directory layout. The
The SSH user in `DEPLOY_USER` is passed to the deployment as `deploy_user`; no separate `deploy` account is
required unless you explicitly set `deploy_user`:

```bash
# Optional: only needed when you want a dedicated deploy account.
# sudo useradd --system --create-home --shell /bin/bash deploy

sudo mkdir -p /var/www/login/{releases,shared/{database,storage,backups}}
sudo chown -R "<ssh-user>:www-data" /var/www/login
sudo chmod -R 2775 /var/www/login
sudo -u "<ssh-user>" touch /var/www/login/shared/database/database.sqlite
```

Create `/var/www/login/shared/.env` with production values. At minimum:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://soc.example.com
APP_KEY=base64:...
APP_AGENT_SECRET=...
DB_CONNECTION=sqlite
DB_DATABASE=/var/www/login/shared/database/database.sqlite
QUEUE_CONNECTION=database
CACHE_STORE=database
BROADCAST_CONNECTION=reverb
REVERB_APP_ID=...
REVERB_APP_KEY=...
REVERB_APP_SECRET=...
REVERB_HOST=soc.example.com
REVERB_PORT=443
REVERB_SCHEME=https
REVERB_SERVER_HOST=127.0.0.1
REVERB_SERVER_PORT=8080
VITE_REVERB_APP_KEY="${REVERB_APP_KEY}"
VITE_REVERB_HOST="${REVERB_HOST}"
VITE_REVERB_PORT="${REVERB_PORT}"
VITE_REVERB_SCHEME="${REVERB_SCHEME}"
OPENAI_URL=...
OPENAI_API_KEY=...
OPENAI_MODEL=...
```

The frontend reads `VITE_REVERB_*` at build time. The playbook builds on the
server so the build sees the shared production `.env`.

Set ownership and permissions:

```bash
sudo chown -R "<ssh-user>:www-data" /var/www/login/shared
sudo find /var/www/login/shared -type d -exec chmod 2775 {} \;
sudo find /var/www/login/shared -type f -exec chmod 0660 {} \;
```

## Nginx

Enable the template with:

```bash
sudo cp ansible/templates/nginx-login.conf.j2 /tmp/login.conf
sudo $EDITOR /tmp/login.conf
sudo cp /tmp/login.conf /etc/nginx/sites-available/login.conf
sudo ln -s /etc/nginx/sites-available/login.conf /etc/nginx/sites-enabled/login.conf
sudo nginx -t
sudo systemctl reload nginx
```

The template expects the Reverb process on `127.0.0.1:8080` and proxies
`/app` with WebSocket upgrade headers. Replace `example.example.tld` and the
PHP-FPM socket path before enabling it, or set `manage_nginx: true` in
`ansible/group_vars/all.yml` after replacing the example values.

TLS certificates are intentionally not managed by the playbook. Use your
normal certificate automation.

## Firewall wrapper

If block actions are required on the host, install the wrapper manually:

```bash
sudo bash simulations/setup-firewall.sh --php-user www-data
```

For a non-production Linux host, use `--mock` instead. Do not run this step
against production until the impact is understood.

## GitHub Actions setup

The `.github/workflows/tests.yml` workflow runs checks on pull requests,
provisions the production host from `deploy/**` branches, and deploys `main`.

Create a GitHub environment named `production` and add these environment
secrets. Both the provisioning job and the deploy job use the same environment.
`DEPLOY_PATH` and `DEPLOY_HEALTH_URL` are optional environment variables
(`vars`), not secrets.

Workflow triggers:

- pull requests to `main`: run checks only.
- pushes to `deploy/**`: run checks, then provision the production host.
- pushes to `main`: run checks, then deploy the application to production.

| Setting              | Meaning                                                                                           |
| -------------------- | ------------------------------------------------------------------------------------------------- |
| `DEPLOY_HOST`        | Hostname or IP of the production server (secret)                                                  |
| `DEPLOY_USER`        | SSH user used for deployment; the deploy uses this account and does not create one (secret)       |
| `DEPLOY_SSH_KEY`     | Private SSH key for that user (secret)                                                            |
| `DEPLOY_KNOWN_HOSTS` | Known hosts entry for the target (secret)                                                         |
| `DEPLOY_PATH`        | Optional variable; defaults to `/var/www/login`                                                   |
| `DEPLOY_HEALTH_URL`  | Optional variable; public `/up` URL checked after deploy. When unset, the health check is skipped |

Optionally set the environment protection rules to require manual approval
before deployment. The workflow does not run on pull requests.

The deploy job uses the commit SHA that triggered the workflow. It does not
deploy unreviewed code unless that commit has already passed the `test` job and
reached `main`.

## First deployment

1. Provision the host with one of the two options above. If using the
   `deploy/**` workflow, push a dedicated `deploy/provision-host` branch and
   approve the `production` environment run.
2. Create the shared directories if they do not already exist.
3. Create `shared/.env` with production values.
4. Create an empty `shared/database/database.sqlite`.
5. Configure GitHub environment secrets.
6. Merge to `main`, or dispatch the workflow manually from a branch that
   contains the fix under test:

    ```bash
    gh workflow run CI/CD --ref <branch> -f action=deploy
    ```

    A manual dispatch runs the chosen job (`deploy` or `provision`) against the
    selected branch. Dispatching `provision` re-applies the host provisioning;
    dispatching `deploy` deploys that branch's code. Note that GitHub only
    exposes `workflow_dispatch` once the version of the workflow containing it
    exists on the default branch.

7. Watch the deploy logs. When `DEPLOY_HEALTH_URL` is set, the playbook ends
   with a health check against that URL (typically `/up`); otherwise the check
   is skipped.

## Subsequent deployments

Every push to `main` that passes CI deploys the merge commit. The playbook:

1. checks out the exact commit into a new release directory;
2. links the shared `.env`, storage directory, and SQLite database;
3. installs production Composer dependencies;
4. runs `npm ci` and `npm run build` on the target;
5. backs up the SQLite database;
6. runs `php artisan migrate --force`;
7. optimizes Laravel caches;
8. atomically switches `current`;
9. reloads PHP-FPM and restarts Reverb and the queue worker;
10. prunes old releases, keeping five.

## Rollback

The playbook keeps prior releases. To roll back application code:

```bash
ssh <ssh-user>@host
cd /var/www/login
ls -1dt releases/*
ln -sfn /var/www/login/releases/<previous-release> current
sudo systemctl reload php8.5-fpm
sudo systemctl restart login-reverb login-queue
```

This does not reverse database migrations. Restore the SQLite backup taken
before the failed deployment if a migration must be rolled back:

```bash
sudo systemctl stop login-queue login-reverb
cp -a /var/www/login/shared/backups/database-<timestamp>.sqlite \
  /var/www/login/shared/database/database.sqlite
sudo systemctl restart login-reverb login-queue
sudo systemctl reload php8.5-fpm
```

Take another backup before restoring either file.

## Smoke checks

After deployment:

```bash
curl -fsS https://soc.example.com/up
php artisan migrate:status
systemctl status login-reverb login-queue --no-pager
```

Then sign in and confirm:

- the dashboard shows persisted logs and incidents;
- `/logs` and `/incidents` render without a WebSocket connection;
- live logs/incidents appear when Reverb is running;
- the incident page shows persisted agent steps;
- `/rules` toggles persist after refresh;
- the browser console has no WebSocket or CSP errors.

## Post-deployment steps (first deploy only)

The deploy playbook migrates the database but does **not** seed it, and it
does **not** configure an Nginx virtual host. After the first deployment, on
the target host as the deploy user (or with sudo where noted):

1. Sign in is not possible yet — the seeder has not run. Seed once:

    ```bash
    cd /var/www/login/current
    php artisan db:seed --force
    ```

    This creates the demo account `soc@lacakwaskitha.test` / `password` and the default
    detection rules. The seeder is idempotent (rules are matched by `rule_id`),
    so re-running it is safe.

2. Change the demo password immediately (tinker), or create your own account
   before exposing the host:

    ```bash
    php artisan tinker
    ```

3. Install the Nginx virtual host so the app answers on port 80/443. The
   deploy playbook does not manage one by default. Copy
   `ansible/templates/nginx-login.conf.j2`, replace `example.example.tld`
   (or use `default_server` for a bare-IP install), set the correct
   `fastcgi_pass` socket (`ls /run/php/`), enable it, and reload nginx:

    ```bash
    sudo cp /etc/nginx/sites-available/login.conf /etc/nginx/sites-available/login.conf.bak
    sudo nginx -t && sudo systemctl reload nginx
    ```

    To have the playbook manage the vhost instead, set `app_domain` (and
    `php_socket` if it differs) in `group_vars/all.yml` and set
    `manage_nginx: true` before deploying.

4. Point `APP_URL` in `/var/www/login/shared/.env` at the real URL and confirm
   `APP_KEY` is set; then run `php artisan config:cache` if it was not
   rebuilt by the deployment.

5. Verify end to end: `curl -fsS http://<host>/up`, then sign in at the app
   URL and confirm the dashboard, `/logs`, `/incidents`, and `/rules` render
   and that Reverb pushes live updates (`systemctl status login-reverb
login-queue`).

6. If agents should be allowed to block IPs, the server also needs the
   `/usr/local/bin/logIn-block-ip` firewall wrapper (installed separately,
   not by the deploy).
