// BisaClip desktop (macOS): membungkus aplikasi web PHP BisaClip jadi aplikasi biasa.
// - Server PHP bawaan (php -S + desktop/router.php) dinyalakan di port kosong 127.0.0.1, lalu dibuka di jendela aplikasi.
// - Kode aplikasi ada di dalam BisaClip.app (hanya-baca); data user di ~/Library/Application Support/BisaClip
//   (dikirim ke PHP lewat BISACLIP_DATA). Tool bawaan (php, ffmpeg, yt-dlp, whisper-cli, node, python) di BISACLIP_BIN.
// - Jendela ditutup → aplikasi tetap jalan (ikon menu bar) selama masih ada video yang diproses. Keluar (⌘Q) mematikan semuanya.
// - Pertama kali dibuka: model Whisper (subtitle) diunduh dengan progres (lihat setup.html).

const { app, BrowserWindow, Menu, Tray, shell, dialog, ipcMain, nativeImage } = require('electron');
const { spawn, execFileSync } = require('child_process');
const path = require('path');
const fs = require('fs');
const net = require('net');
const http = require('http');
const https = require('https');

const DEV = !app.isPackaged;
const APP_DIR = DEV ? path.resolve(__dirname, '..') : path.join(process.resourcesPath, 'app');
const BIN_DIR = DEV ? path.join(__dirname, 'vendor', 'mac-arm64', 'bin') : path.join(process.resourcesPath, 'bin');
// Data user dipisah dari cache Chromium milik Electron (yang juga ada di folder userData)
const DATA_DIR = path.join(app.getPath('userData'), 'Data');   // ~/Library/Application Support/BisaClip/Data
const MODEL = {
  file: path.join(DATA_DIR, 'storage', 'models', 'ggml-large-v3-turbo-q5_0.bin'),
  url: 'https://huggingface.co/ggerganov/whisper.cpp/resolve/main/ggml-large-v3-turbo-q5_0.bin',
  size: 574041195,
};
const SKIP_FLAG = path.join(DATA_DIR, 'storage', 'setup-skip-model');

let server = null, port = 0, phpPort = 0, front = null, win = null, tray = null, quitting = false, setupWin = null;

// Uji otomatis: BISACLIP_SHOT=<folder> → tiap jendela menyimpan tangkapan layarnya sendiri (setup.png / main.png)
function testShot(w, name) {
  const dir = process.env.BISACLIP_SHOT;
  if (!dir) return;
  w.webContents.once('did-finish-load', () => setTimeout(async () => {
    try { fs.writeFileSync(path.join(dir, name + '.png'), (await w.webContents.capturePage()).toPNG()); } catch {}
  }, 2500));
}

if (!app.requestSingleInstanceLock()) app.quit();
app.on('second-instance', () => showMain());

/* ---------- Server PHP ---------- */
function phpBin() {
  const own = path.join(BIN_DIR, 'php');
  if (fs.existsSync(own)) return own;
  if (DEV && fs.existsSync('/Applications/XAMPP/xamppfiles/bin/php')) return '/Applications/XAMPP/xamppfiles/bin/php';
  throw new Error('PHP bawaan aplikasi tidak ditemukan: ' + own);
}
function freePort() {
  return new Promise((res, rej) => {
    const s = net.createServer();
    s.unref();
    s.on('error', rej);
    s.listen(0, '127.0.0.1', () => { const p = s.address().port; s.close(() => res(p)); });
  });
}
function phpEnv() {
  const pathDirs = [BIN_DIR, path.join(BIN_DIR, 'node', 'bin'), '/usr/bin', '/bin', '/usr/sbin', '/sbin'];
  return {
    ...process.env,
    BISACLIP_DATA: DATA_DIR,
    BISACLIP_BIN: fs.existsSync(path.join(BIN_DIR, 'php')) ? BIN_DIR : '',   // mode pengembangan tanpa vendor: tool dari Homebrew
    PATH: pathDirs.join(':'),
    PHP_CLI_SERVER_WORKERS: '16',  // beberapa request sekaligus (polling + unggah); file video dilayani langsung oleh Node (lihat startFront)
    LANG: 'en_US.UTF-8', LC_ALL: 'en_US.UTF-8',
  };
}
async function startServer() {
  for (const d of ['storage', 'downloads', 'previews', 'avatars']) fs.mkdirSync(path.join(DATA_DIR, d), { recursive: true });
  phpPort = await freePort();
  const ini = ['memory_limit=2G', 'max_execution_time=0', 'upload_max_filesize=600M', 'post_max_size=600M',
    'display_errors=0', 'log_errors=1', 'error_log=' + path.join(DATA_DIR, 'storage', 'php-error.log'), 'date.timezone=Asia/Jakarta'];
  const args = [...ini.flatMap(x => ['-d', x]), '-S', `127.0.0.1:${phpPort}`, '-t', APP_DIR, path.join(APP_DIR, 'desktop', 'router.php')];
  const log = fs.openSync(path.join(DATA_DIR, 'storage', 'server.log'), 'a');
  killStale();
  // Grup proses sendiri (detached): server PHP + worker-worker anaknya (PHP_CLI_SERVER_WORKERS) dimatikan sekaligus
  server = spawn(phpBin(), args, { cwd: APP_DIR, env: phpEnv(), stdio: ['ignore', log, log], detached: true });
  fs.writeFileSync(PID_FILE, String(server.pid));
  server.on('exit', code => {
    server = null;
    if (!quitting) {
      dialog.showErrorBox('BisaClip berhenti', `Server BisaClip berhenti (kode ${code}). Buka ulang aplikasinya.\nLog: ${path.join(DATA_DIR, 'storage', 'server.log')}`);
      app.exit(1);
    }
  });
  // Tunggu server siap (maks 20 detik)
  for (let i = 0; i < 100; i++) {
    if (await ping()) { await startFront(); return; }
    await new Promise(r => setTimeout(r, 200));
  }
  throw new Error('Server BisaClip tidak merespons.');
}

async function startFront() {
  port = await freePort();
  front = await require('./front').startFront({ appDir: APP_DIR, dataDir: DATA_DIR, phpPort, port });
}
// Server dari sesi sebelumnya yang tidak sempat dimatikan (aplikasi crash / dipaksa berhenti)
const PID_FILE = path.join(DATA_DIR, 'storage', 'server.pid');
function killStale() {
  let pid = 0;
  try { pid = parseInt(fs.readFileSync(PID_FILE, 'utf8'), 10); } catch { return; }
  if (!pid) return;
  try {
    const cmd = execFileSync('/bin/ps', ['-o', 'command=', '-p', String(pid)], { encoding: 'utf8' });
    if (cmd.includes('router.php')) process.kill(-pid, 'SIGTERM');
  } catch {}
}
function stopServer() {
  try { front?.close(); front?.closeAllConnections?.(); } catch {}
  if (!server) return;
  try { process.kill(-server.pid, 'SIGTERM'); } catch { try { server.kill('SIGTERM'); } catch {} }
  try { fs.unlinkSync(PID_FILE); } catch {}
}

function ping() {
  return new Promise(res => {
    const rq = http.get({ host: '127.0.0.1', port: phpPort, path: '/api.php?action=ping', timeout: 1500 }, r => { r.resume(); res(true); });
    rq.on('error', () => res(false));
    rq.on('timeout', () => { rq.destroy(); res(false); });
  });
}

/* ---------- Proses latar (worker, render, ffmpeg) ---------- */
// Semua proses yang dijalankan BisaClip memakai path di dalam aplikasi / folder data. Server PHP sendiri tidak dihitung.
function bgProcs() {
  let out = '';
  try { out = execFileSync('/bin/ps', ['-axo', 'pid=,ppid=,command='], { encoding: 'utf8', maxBuffer: 16 << 20 }); } catch { return []; }
  const rows = out.split('\n').map(l => l.trim().match(/^(\d+)\s+(\d+)\s+(.*)$/)).filter(Boolean).map(m => ({ pid: +m[1], ppid: +m[2], cmd: m[3] }));
  const kids = new Map();
  for (const r of rows) { if (!kids.has(r.ppid)) kids.set(r.ppid, []); kids.get(r.ppid).push(r); }
  const roots = rows.filter(r => r.pid !== process.pid && r.pid !== server?.pid && !r.cmd.includes(' -S 127.0.0.1:')
    && (r.cmd.includes(APP_DIR + '/') || r.cmd.includes(DATA_DIR + '/')) && /(^|\/)(php|node|ffmpeg|ffprobe|yt-dlp|whisper-cli|python3?)\b/.test(r.cmd));
  const all = new Map();
  const walk = r => { if (all.has(r.pid)) return; all.set(r.pid, r); for (const k of kids.get(r.pid) || []) walk(k); };
  roots.forEach(walk);
  return [...all.values()];
}
const busyCount = () => bgProcs().filter(r => /worker\.php|render|remotion/.test(r.cmd)).length;
function killBg() {
  for (const r of bgProcs()) { try { process.kill(r.pid, 'SIGTERM'); } catch {} }
}

/* ---------- Jendela ---------- */
function createMain() {
  win = new BrowserWindow({
    width: 1440, height: 920, minWidth: 980, minHeight: 640, show: false, backgroundColor: '#0d0f14', title: 'BisaClip',
    webPreferences: { contextIsolation: true, sandbox: true, spellcheck: false },
  });
  testShot(win, 'main');
  win.loadURL(`http://127.0.0.1:${port}/`);
  win.once('ready-to-show', () => win.show());
  // Link ke luar (YouTube, sumber berita, dll.) dibuka di browser biasa; halaman BisaClip lain tetap di aplikasi
  const internal = u => u.startsWith(`http://127.0.0.1:${port}/`);
  win.webContents.setWindowOpenHandler(({ url }) => {
    if (internal(url)) return { action: 'allow', overrideBrowserWindowOptions: { width: 1280, height: 860 } };
    shell.openExternal(url);
    return { action: 'deny' };
  });
  win.webContents.on('will-navigate', (e, url) => { if (!internal(url)) { e.preventDefault(); shell.openExternal(url); } });
  // Unduhan (hasil render, ZIP, dll.): langsung ke ~/Downloads, Finder dibuka setelah selesai
  win.webContents.session.on('will-download', (e, item) => {
    item.setSavePath(uniquePath(path.join(app.getPath('downloads'), item.getFilename())));
    item.once('done', (ev, state) => { if (state === 'completed') shell.showItemInFolder(item.getSavePath()); });
  });
  win.on('close', e => {
    if (quitting) return;
    // Mac: tutup jendela = aplikasi tetap jalan. Kalau ada proses, beri tahu lewat ikon menu bar.
    if (busyCount() > 0) { ensureTray(); }
  });
  win.on('closed', () => { win = null; });
}
function uniquePath(p) {
  if (!fs.existsSync(p)) return p;
  const { dir, name, ext } = path.parse(p);
  for (let i = 2; ; i++) { const q = path.join(dir, `${name} (${i})${ext}`); if (!fs.existsSync(q)) return q; }
}
function showMain() {
  if (setupWin) return setupWin.focus();
  if (!win) createMain(); else { if (win.isMinimized()) win.restore(); win.show(); win.focus(); }
}
function ensureTray() {
  if (tray) return;
  const icon = nativeImage.createFromPath(path.join(__dirname, 'assets', 'trayTemplate.png'));
  tray = new Tray(icon.isEmpty() ? nativeImage.createEmpty() : icon);
  if (icon.isEmpty()) tray.setTitle('BisaClip');
  const refresh = () => {
    const n = busyCount();
    tray.setToolTip(n ? `BisaClip: ${n} proses berjalan` : 'BisaClip');
    tray.setContextMenu(Menu.buildFromTemplate([
      { label: n ? `${n} proses sedang berjalan` : 'Tidak ada proses berjalan', enabled: false },
      { type: 'separator' },
      { label: 'Buka BisaClip', click: showMain },
      { label: 'Keluar', click: () => app.quit() },
    ]));
  };
  refresh();
  setInterval(refresh, 5000).unref();
}

function buildMenu() {
  Menu.setApplicationMenu(Menu.buildFromTemplate([
    { role: 'appMenu', submenu: [{ role: 'about', label: 'Tentang BisaClip' }, { type: 'separator' },
      { label: 'Buka folder data', click: () => shell.openPath(DATA_DIR) },
      { label: 'Buka folder hasil video', click: () => shell.openPath(path.join(DATA_DIR, 'downloads')) },
      { type: 'separator' }, { role: 'hide', label: 'Sembunyikan BisaClip' }, { role: 'hideOthers' }, { role: 'unhide' },
      { type: 'separator' }, { role: 'quit', label: 'Keluar dari BisaClip' }] },
    { role: 'editMenu' },   // tanpa menu Edit, ⌘C / ⌘V tidak jalan di Mac
    { label: 'Tampilan', submenu: [{ role: 'reload', label: 'Muat ulang' }, { role: 'forceReload' }, { type: 'separator' },
      { role: 'resetZoom' }, { role: 'zoomIn' }, { role: 'zoomOut' }, { type: 'separator' }, { role: 'togglefullscreen' },
      ...(DEV ? [{ role: 'toggleDevTools' }] : [])] },
    { role: 'windowMenu' },
  ]));
}

/* ---------- Unduhan model pertama kali ---------- */
const modelReady = () => { try { return fs.statSync(MODEL.file).size >= MODEL.size * 0.98; } catch { return false; } };
function runSetup() {
  return new Promise(resolve => {
    setupWin = new BrowserWindow({ width: 520, height: 340, resizable: false, minimizable: false, maximizable: false, title: 'BisaClip',
      backgroundColor: '#0d0f14', webPreferences: { preload: path.join(__dirname, 'setup-preload.js'), contextIsolation: true, sandbox: true } });
    testShot(setupWin, 'setup');
    setupWin.loadFile(path.join(__dirname, 'setup.html'));
    let req = null, done = false;
    const finish = () => { if (done) return; done = true; req?.destroy(); const w = setupWin; setupWin = null; w?.destroy(); resolve(); };
    setupWin.on('closed', () => { if (!done) { done = true; setupWin = null; req?.destroy(); app.quit(); } });
    ipcMain.removeAllListeners('setup-skip');
    ipcMain.on('setup-skip', () => { fs.mkdirSync(path.dirname(SKIP_FLAG), { recursive: true }); fs.writeFileSync(SKIP_FLAG, '1'); finish(); });
    ipcMain.removeAllListeners('setup-start');
    ipcMain.on('setup-start', () => {
      fs.mkdirSync(path.dirname(MODEL.file), { recursive: true });
      const part = MODEL.file + '.part';
      const send = (ch, v) => setupWin?.webContents.send(ch, v);
      const get = (url, hops = 0) => {
        let have = 0; try { have = fs.statSync(part).size; } catch {}
        req = https.get(url, { headers: { 'User-Agent': 'BisaClip-Desktop', ...(have ? { Range: `bytes=${have}-` } : {}) } }, res => {
          if ([301, 302, 303, 307, 308].includes(res.statusCode) && res.headers.location && hops < 6) { res.resume(); return get(new URL(res.headers.location, url).href, hops + 1); }
          if (res.statusCode === 416) { res.resume(); fs.renameSync(part, MODEL.file); return finish(); }
          if (res.statusCode !== 200 && res.statusCode !== 206) { res.resume(); return send('setup-error', `Server mengembalikan kode ${res.statusCode}.`); }
          const append = res.statusCode === 206;
          let got = append ? have : 0;
          const out = fs.createWriteStream(part, { flags: append ? 'a' : 'w' });
          let last = 0;
          res.on('data', b => { got += b.length; const now = Date.now(); if (now - last > 250) { last = now; send('setup-progress', { got, total: MODEL.size }); } });
          res.pipe(out);
          out.on('finish', () => {
            if (got < MODEL.size * 0.98) return send('setup-error', 'Unduhan terputus. Klik Coba lagi untuk melanjutkan.');
            fs.renameSync(part, MODEL.file);
            send('setup-progress', { got: MODEL.size, total: MODEL.size });
            setTimeout(finish, 400);
          });
          res.on('error', () => send('setup-error', 'Koneksi terputus. Klik Coba lagi untuk melanjutkan.'));
        });
        req.on('error', () => send('setup-error', 'Tidak bisa terhubung. Periksa internet lalu klik Coba lagi.'));
      };
      get(MODEL.url);
    });
  });
}

/* ---------- Siklus aplikasi ---------- */
app.whenReady().then(async () => {
  buildMenu();
  try {
    if (!modelReady() && !fs.existsSync(SKIP_FLAG)) await runSetup();
    await startServer();
  } catch (e) {
    dialog.showErrorBox('BisaClip gagal dibuka', String(e.message || e));
    return app.exit(1);
  }
  createMain();
});
app.on('activate', showMain);   // klik ikon di Dock
app.on('window-all-closed', () => { /* Mac: tetap jalan */ });
app.on('before-quit', e => {
  if (quitting) return;
  const n = busyCount();
  if (n > 0) {
    const r = dialog.showMessageBoxSync({ type: 'warning', buttons: ['Keluar & hentikan', 'Batal'], defaultId: 1, cancelId: 1,
      message: `${n} proses BisaClip masih berjalan`, detail: 'Video yang sedang dibuat / dirender akan berhenti kalau aplikasi ditutup. Tutup jendela saja (bukan Keluar) supaya proses tetap jalan.' });
    if (r !== 0) { e.preventDefault(); return; }
  }
  quitting = true;
  killBg();
  stopServer();
});
app.on('will-quit', stopServer);
// Dihentikan dari luar (kill / logout): tetap bersih-bersih
for (const sig of ['SIGTERM', 'SIGINT', 'SIGHUP']) process.on(sig, () => { quitting = true; killBg(); stopServer(); app.exit(0); });
