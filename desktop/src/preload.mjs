import { contextBridge, ipcRenderer } from 'electron';

contextBridge.exposeInMainWorld('lacakwaskitha', {
    platform: process.platform,
    getInitialStatus: () => ipcRenderer.invoke('sidecars:status'),
    onStatus: (callback) => {
        const listener = (_event, payload) => callback(payload);

        ipcRenderer.on('sidecars:status', listener);

        return () => ipcRenderer.removeListener('sidecars:status', listener);
    },
});
