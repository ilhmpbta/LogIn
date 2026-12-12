import fs from 'node:fs';
import path from 'node:path';
import { spawnPromise } from './process.mjs';
import { envForChildProcess } from './envfile.mjs';
import { appDir, paths, phpBinary } from './config.mjs';

function runArtisan(args, envPath) {
    return spawnPromise(phpBinary(), ['php-cli', 'artisan', ...args], {
        cwd: appDir(),
        env: envForChildProcess(envPath),
    });
}

export function ensureFirstRun() {
    const filePaths = paths();

    fs.mkdirSync(filePaths.base, { recursive: true });
    fs.mkdirSync(filePaths.logDir, { recursive: true });
    fs.mkdirSync(path.dirname(filePaths.database), { recursive: true });

    if (!fs.existsSync(filePaths.envFile)) {
        throw new Error(
            `Environment file not found after bootstrap: ${filePaths.envFile}`,
        );
    }

    // Keep a copy of the data-dir .env next to artisan; Laravel loads it from the
    // application root, and copying keeps the data-dir copy the single source of truth.
    fs.copyFileSync(filePaths.envFile, filePaths.releaseEnv);

    if (!fs.existsSync(filePaths.database)) {
        fs.closeSync(fs.openSync(filePaths.database, 'a'));
    }
}

export function migrateAndSeed() {
    const filePaths = paths();

    ensureFirstRun();

    return runArtisan(['migrate', '--force'], filePaths.envFile).then(() =>
        runArtisan(['db:seed', '--force'], filePaths.envFile),
    );
}

export function optimize() {
    return runArtisan(['optimize'], paths().envFile);
}
