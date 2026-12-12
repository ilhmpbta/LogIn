import { contextBridge, ipcRenderer } from 'electron';

contextBridge.exposeInMainWorld('lacakwaskithaSettings', {
    load: () => ipcRenderer.invoke('settings:load'),
    save: (values) => ipcRenderer.invoke('settings:save', values),
    close: () => ipcRenderer.send('settings:close'),
});
