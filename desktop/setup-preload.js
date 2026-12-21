// Jembatan aman antara setup.html dan main.js (unduhan model Whisper pertama kali)
const { contextBridge, ipcRenderer } = require('electron');
contextBridge.exposeInMainWorld('setup', {
  start: () => ipcRenderer.send('setup-start'),
  skip: () => ipcRenderer.send('setup-skip'),
  onProgress: fn => ipcRenderer.on('setup-progress', (e, v) => fn(v)),
  onError: fn => ipcRenderer.on('setup-error', (e, v) => fn(v)),
});
