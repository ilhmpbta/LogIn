# Agent validation release checklist

Use this checklist for the final local release gate. Record evidence in the release ticket or another agreed private location; do not commit local output.

## Preconditions

- [ ] `composer install` completed.
- [ ] `npm install` completed.
- [ ] `.env` contains `APP_AGENT_SECRET`, OpenAI gateway settings, `APP_URL`, `BROADCAST_CONNECTION=reverb`, `QUEUE_CONNECTION=database`, and `DB_CONNECTION=sqlite`.
- [ ] `database/database.sqlite` exists.
- [ ] `/usr/local/bin/logIn-block-ip` is installed and executable, or the run is explicitly recorded as not exercising firewall containment.
- [ ] The configured model passes:

    ```bash
    php docs/smoke-tests/prism-tool-calling.php
    ```

## Automated gate

- [ ] `composer ci:check` passes.
- [ ] `bash docs/smoke-tests/agent-validation.sh --run` completes successfully.
- [ ] The script reports:
    - five logs for the test IP,
    - one `RULE-SSH-01` incident,
    - incident status `MITIGATED`,
    - one completed agent run,
    - at least one persisted agent step,
    - one banned IP row.

## Browser gate

- [ ] Open the incident detail page.
- [ ] The agent thought stream renders.
- [ ] The status badge reaches `MITIGATED`.
- [ ] No browser console errors appear.
- [ ] Demo mode is off.

## Evidence

- [ ] Tool-calling smoke output.
- [ ] Validation script output.
- [ ] Screenshot of the incident page.
- [ ] Firewall verification output (`sudo ufw status` or `/tmp/login-block-ip.log`).

## Failure handling

- [ ] If the model does not call tools, do not accept the release. Switch `OPENAI_MODEL` to a known tool-capable model and rerun the smoke test.
- [ ] If the incident ends as `NEW` or `FALSE_POSITIVE`, inspect `agent_runs.execution_steps` and attach the relevant excerpt to the release ticket.
- [ ] If the incident remains `ANALYZING`, inspect the `agents` worker and provider/network logs.
- [ ] If `banned_ips` is empty, verify the firewall wrapper, sudoers entry, and the `block_ip` tool result.
- [ ] If only the browser check fails, verify Reverb, `BROADCAST_CONNECTION`, and private-channel authorization.

## Final sign-off

- [ ] All checks above pass.
- [ ] No changes were made under `resources/js/**`.
- [ ] No `.env`, SQLite database, logs, tokens, or API keys are staged.
- [ ] The release notes state whether the firewall path was verified in mock or UFW mode.
