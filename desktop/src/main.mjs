import { app, BrowserWindow, ipcMain } from 'electron';
import fs from 'node:fs';
import http from 'node:http';
import { fileURLToPath } from 'node:url';
import { bootstrapEnv } from './envfile.mjs';
import { migrateAndSeed, optimize } from './firstrun.mjs';
import { createSidecarManager } from './sidecars.mjs';
import { envTemplatePath, paths, WEB_HOST, WEB_PORT } from './config.mjs';

const gotLock = app.requestSingleInstanceLock();

if (!gotLock) {
    app.quit();
} else {
    void run();
}

function waitForWeb(timeoutMs) {
    const started = Date.now();

    return new Promise((resolve, reject) => {
        const attempt = () => {
            const request = http.get(
                {
                    host: WEB_HOST,
                    port: WEB_PORT,
                    path: '/up',
                    timeout: 2000,
                },
                (response) => {
                    response.resume();

                    if (response.statusCode === 200) {
                        resolve();
                        return;
                    }

                    retry();
                },
            );

            request.on('error', retry);
            request.on('timeout', () => request.destroy());
        };

        const retry = () => {
            if (Date.now() - started > timeoutMs) {
                reject(
                    new Error(
                        `Timed out waiting for ${WEB_HOST}:${WEB_PORT} to answer /up`,
                    ),
                );
                return;
            }

            setTimeout(attempt, 500).unref();
        };

        attempt();
    });
}

async function run() {
    const filePaths = paths();

    fs.mkdirSync(filePaths.base, { recursive: true });
    fs.mkdirSync(filePaths.logDir, { recursive: true });

    bootstrapEnv(envTemplatePath(), filePaths.envFile, {
        DATA_DIR: filePaths.base,
    });

    await migrateAndSeed();
    await optimize();

    const manager = createSidecarManager((payload) => {
        for (const window of BrowserWindow.getAllWindows()) {
            window.webContents.send('sidecars:status', payload);
        }
    });

    ipcMain.handle('sidecars:status', () => manager.statuses());

    let mainWindow;

    app.whenReady().then(async () => {
        mainWindow = new BrowserWindow({
            width: 1360,
            height: 900,
            title: 'LacakWaskitha',
            show: false,
            webPreferences: {
                preload: fileURLToPath(new URL('preload.mjs', import.meta.url)),
                contextIsolation: true,
                nodeIntegration: false,
            },
        });

        mainWindow.on('closed', () => {
            mainWindow = null;
        });

        manager.startAll();

        try {
            await waitForWeb(90000);
            await mainWindow.loadURL(`http://${WEB_HOST}:${WEB_PORT}/`);
        } catch (error) {
            mainWindow.loadURL(
                `data:text/html,${encodeURIComponent(startupErrorPage(error.message))}`,
            );
        }

        mainWindow.show();
    });

    app.on('window-all-closed', () => {
        app.quit();
    });

    app.on('before-quit', async (event) => {
        if (manager.stopping) {
            return;
        }

        event.preventDefault();
        await manager.stopAll();
        app.exit();
    });
}

function startupErrorPage(message) {
    return `<!doctype html>
<html lang="en">
    <meta charset="utf-8" />
    <title>LacakWaskitha</title>
    <body style="font-family: sans-serif; padding: 2rem; line-height: 1.5">
        <h1>LacakWaskitha failed to start</h1>
        <p>The bundled PHP server did not become ready.</p>
        <pre style="background: #111; color: #eee; padding: 1rem; border-radius: 8px">${message}</pre>
        <p>Logs are in <code>${paths().logDir}</code>.</p>
    </body>
</html>`;
}
