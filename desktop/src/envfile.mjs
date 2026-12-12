import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';

export function parseEnvFile(content) {
    const values = {};

    for (const rawLine of content.split(/\r?\n/)) {
        const line = rawLine.trim();

        if (line === '' || line.startsWith('#')) {
            continue;
        }

        const separator = line.indexOf('=');

        if (separator < 0) {
            continue;
        }

        const key = line.slice(0, separator).trim();
        let value = line.slice(separator + 1).trim();

        if (value.startsWith('"') && value.endsWith('"') && value.length > 1) {
            value = value.slice(1, -1);
        }

        values[key] = value;
    }

    return values;
}

export function readEnvFile(envPath) {
    return parseEnvFile(fs.readFileSync(envPath, 'utf8'));
}

function randomSecret(bytes) {
    return crypto.randomBytes(bytes).toString('base64url');
}

export function bootstrapEnv(templatePath, targetPath, substitutions) {
    if (fs.existsSync(targetPath)) {
        return false;
    }

    fs.mkdirSync(path.dirname(targetPath), { recursive: true });

    let content = fs.readFileSync(templatePath, 'utf8');

    for (const [key, value] of Object.entries(substitutions)) {
        content = content.replaceAll(`{{${key}}}`, value);
    }

    const values = parseEnvFile(content);

    if (!values['APP_KEY'] || values['APP_KEY'].startsWith('base64:')) {
        // keep the template value when it is already a real key
        if (!values['APP_KEY'] || values['APP_KEY'] === '') {
            values['APP_KEY'] = `base64:${randomSecret(32)}`;
        }
    }

    if (!values['APP_AGENT_SECRET']) {
        values['APP_AGENT_SECRET'] = randomSecret(32);
    }

    const body = Object.entries(values)
        .map(([key, value]) => `${key}=${value}`)
        .join('\n');

    fs.writeFileSync(targetPath, `${body}\n`, { mode: 0o600 });

    return true;
}

export function envForChildProcess(envPath) {
    return { ...process.env, ...readEnvFile(envPath) };
}

export function updateEnvValues(envPath, entries) {
    const lines = fs.existsSync(envPath)
        ? fs.readFileSync(envPath, 'utf8').split(/\r?\n/)
        : [];

    for (const [key, value] of Object.entries(entries)) {
        const pattern = new RegExp(`^${key}=`);
        const next = `${key}=${value}`;
        const index = lines.findIndex((line) => pattern.test(line));

        if (index >= 0) {
            lines[index] = next;
            continue;
        }

        lines.push(next);
    }

    const body = `${lines
        .filter((line) => line !== '' || true)
        .join('\n')
        .replace(/\n{3,}/g, '\n\n')}\n`;
    fs.writeFileSync(envPath, body, { mode: 0o600 });
}
