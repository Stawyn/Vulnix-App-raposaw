const { contextBridge, ipcRenderer } = require('electron')

contextBridge.exposeInMainWorld('installer', {
    getDefaultPath:  ()           => ipcRenderer.invoke('get-default-path'),
    install:         (installPath) => ipcRenderer.invoke('install', installPath),
    launchApp:       (exePath)    => ipcRenderer.invoke('launch-app', exePath),
    closeWindow:     ()           => ipcRenderer.send('close-window'),
    onProgress:      (cb)         => ipcRenderer.on('install-progress', (_, data) => cb(data)),
})
