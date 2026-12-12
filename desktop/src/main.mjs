import {
    app,
    BrowserWindow,
    Menu,
    Tray,
    ipcMain,
    nativeImage,
    shell,
} from 'electron';
import fs from 'node:fs';
import http from 'node:http';
import { fileURLToPath } from 'node:url';
import { bootstrapEnv, updateEnvValues } from './envfile.mjs';
import { migrateAndSeed, optimize } from './firstrun.mjs';
import { createSidecarManager } from './sidecars.mjs';
import { envTemplatePath, paths, WEB_HOST, WEB_PORT } from './config.mjs';

const gotLock = app.requestSingleInstanceLock();

const TRAY_ICON =
    'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAACAAAAAgCAYAAABzenr0AAAAO0lEQVR42mNgGAWjYLABdhFBqqBRi+hmkcDORiLRkLMIVxCNWjQCEwOtLRotggahRaNgFIyCUTAK6A0AnxykUY8CB4UAAAAASUVORK5CYII=';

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

async function run() {
    const filePaths = paths();

    fs.mkdirSync(filePaths.base, { recursive: true });
    fs.mkdirSync(filePaths.logDir, { recursive: true });

    bootstrapEnv(envTemplatePath(), filePaths.envFile, {
        DATA_DIR: filePaths.base,
    });

    const manager = createSidecarManager((payload) => {
        for (const window of BrowserWindow.getAllWindows()) {
            window.webContents.send('sidecars:status', payload);
        }
    });

    ipcMain.handle('sidecars:status', () => manager.statuses());
    ipcMain.on('settings:close', () => settingsWindow?.close());
    ipcMain.handle('settings:load', () => {
        const values = readSettingsFromEnv(filePaths.envFile);

        return values;
    });
    ipcMain.handle('settings:save', (_event, values) => {
        updateEnvValues(filePaths.envFile, {
            OPENAI_URL: values.openaiUrl ?? '',
            OPENAI_API_KEY: values.openaiApiKey ?? '',
            OPENAI_MODEL: values.openaiModel ?? '',
        });

        return { saved: true };
    });

    let mainWindow = null;
    let settingsWindow = null;
    let tray = null;

    function showMainWindow() {
        if (mainWindow) {
            mainWindow.show();
            mainWindow.focus();
        }
    }

    function openSettings() {
        if (settingsWindow) {
            settingsWindow.focus();
            return;
        }

        settingsWindow = new BrowserWindow({
            width: 520,
            height: 380,
            title: 'LacakWaskitha — LLM settings',
            parent: mainWindow ?? undefined,
            modal: true,
            resizable: false,
            webPreferences: {
                preload: fileURLToPath(
                    new URL('settings-preload.mjs', import.meta.url),
                ),
                contextIsolation: true,
                nodeIntegration: false,
            },
        });

        settingsWindow.on('closed', () => {
            settingsWindow = null;
        });

        void settingsWindow.loadFile(
            fileURLToPath(new URL('settings.html', import.meta.url)),
        );
    }

    function buildTray() {
        tray = new Tray(nativeImage.createFromDataURL(TRAY_ICON));
        tray.setToolTip('LacakWaskitha');

        tray.on('click', () => showMainWindow());

        tray.setContextMenu(
            Menu.buildFromTemplate([
                { label: 'Show LacakWaskitha', click: showMainWindow },
                { type: 'separator' },
                { label: 'LLM settings…', click: openSettings },
                {
                    label: 'Open logs folder',
                    click: () => shell.openPath(filePaths.logDir),
                },
                {
                    label: 'Open data folder',
                    click: () => shell.openPath(filePaths.base),
                },
                { type: 'separator' },
                {
                    label: 'Quit',
                    click: async () => {
                        await manager.stopAll();
                        app.exit();
                    },
                },
            ]),
        );
    }

    try {
        await migrateAndSeed();
        await optimize();
    } catch (error) {
        void app.whenReady().then(() => {
            const window = new BrowserWindow({
                width: 720,
                height: 420,
                show: false,
            });
            void window.loadURL(
                `data:text/html,${encodeURIComponent(startupErrorPage(error.message))}`,
            );
            window.show();
        });
        throw error;
    }

    void app.whenReady().then(async () => {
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

        mainWindow.on('close', (event) => {
            if (app.isQuitting) {
                return;
            }

            // Keep monitoring in the tray; closing the window hides it.
            event.preventDefault();
            mainWindow.hide();
        });

        mainWindow.on('closed', () => {
            mainWindow = null;
        });

        buildTray();
        manager.startAll();

        try {
            await waitForWeb(90000);
            await mainWindow.loadURL(`http://${WEB_HOST}:${WEB_PORT}/`);
        } catch (error) {
            void mainWindow.loadURL(
                `data:text/html,${encodeURIComponent(startupErrorPage(error.message))}`,
            );
        }

        mainWindow.show();

        const settings = readSettingsFromEnv(filePaths.envFile);

        if (!settings.openaiApiKey) {
            openSettings();
        }
    });

    app.on('activate', () => showMainWindow());

    app.on('before-quit', async (event) => {
        if (manager.stopping) {
            return;
        }

        app.isQuitting = true;
        event.preventDefault();
        await manager.stopAll();
        app.exit();
    });
}

function readSettingsFromEnv(envPath) {
    if (!fs.existsSync(envPath)) {
        return { openaiUrl: '', openaiApiKey: '', openaiModel: '' };
    }

    const content = fs.readFileSync(envPath, 'utf8');
    const value = (key) =>
        content.match(new RegExp(`^${key}=(.*)$`, 'm'))?.[1] ?? '';

    return {
        openaiUrl: value('OPENAI_URL'),
        openaiApiKey: value('OPENAI_API_KEY'),
        openaiModel: value('OPENAI_MODEL'),
    };
}
