// Jembatan kecil untuk halaman BisaClip di aplikasi desktop: hanya fitur Update aplikasi (lihat main.js).
const { contextBridge, ipcRenderer } = require('electron');
contextBridge.exposeInMainWorld('bisaclipDesktop', {
  check: force => ipcRenderer.invoke('upd-check', !!force),
  install: onProgress => {
    const h = (e, v) => onProgress && onProgress(v);
    ipcRenderer.on('upd-progress', h);
    return ipcRenderer.invoke('upd-install').finally(() => ipcRenderer.removeListener('upd-progress', h));
  },
  restart: () => ipcRenderer.invoke('upd-restart'),
});
