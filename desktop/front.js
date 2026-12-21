// Server depan BisaClip desktop (dipakai main.js). Bisa diuji tanpa Electron:
//   node -e "require('./front').startFront({appDir, dataDir, phpPort, port})"
const http = require('http');
const fs = require('fs');
const path = require('path');
const cfg = { appDir: '', dataDir: '', phpPort: 0 };

/* ---------- Server depan (Node) ----------
   Server PHP bawaan hanya punya sejumlah worker tetap. Tiap <video> di editor memegang satu koneksi selama videonya
   dimuat, jadi beberapa video sekaligus menghabiskan worker PHP dan halaman/API lain ikut menunggu ("Memuat video...").
   Karena itu file statis & media (/previews, /downloads, /avatars, assets) dilayani langsung oleh Node (asinkron,
   tanpa batas worker, dukung Range), dan hanya halaman/API PHP yang diteruskan ke server PHP. */
const DENY = /^\/(storage|defaults|desktop|install|node_modules|anim\/node_modules|\.git)(\/|$)|\/\.[^/]+/i;
const MIME = { mp4: 'video/mp4', m4v: 'video/mp4', mov: 'video/quicktime', webm: 'video/webm', mkv: 'video/x-matroska',
  mp3: 'audio/mpeg', m4a: 'audio/mp4', aac: 'audio/aac', wav: 'audio/wav', ogg: 'audio/ogg', opus: 'audio/ogg',
  jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png', webp: 'image/webp', gif: 'image/gif', svg: 'image/svg+xml',
  ico: 'image/x-icon', css: 'text/css; charset=utf-8', js: 'text/javascript; charset=utf-8', mjs: 'text/javascript; charset=utf-8',
  json: 'application/json', txt: 'text/plain; charset=utf-8', vtt: 'text/vtt', srt: 'text/plain; charset=utf-8', ass: 'text/plain; charset=utf-8',
  ttf: 'font/ttf', otf: 'font/otf', woff: 'font/woff', woff2: 'font/woff2', pdf: 'application/pdf', zip: 'application/zip',
  glb: 'model/gltf-binary', hdr: 'application/octet-stream', html: 'text/html; charset=utf-8' };
const phpAgent = new http.Agent({ keepAlive: true, maxSockets: 64 });

/** File statis yang boleh dilayani Node, atau null (→ diteruskan ke PHP / router.php). */
function staticFile(urlPath) {
  if (urlPath.includes('..') || urlPath.includes('\0') || DENY.test(urlPath)) return null;
  const ext = path.extname(urlPath).slice(1).toLowerCase();
  if (!ext || ext === 'php' || !MIME[ext]) return null;
  const m = urlPath.match(/^\/(previews|downloads|avatars)(\/.*)$/);
  const file = m ? path.join(cfg.dataDir, m[1], m[2]) : path.join(cfg.appDir, urlPath);
  try { return fs.statSync(file).isFile() ? file : null; } catch { return null; }
}
function sendFile(req, res, file) {
  let st;
  try { st = fs.statSync(file); } catch { res.writeHead(404); return res.end('Not found'); }
  const size = st.size, etag = `"${Math.floor(st.mtimeMs / 1000).toString(16)}-${size.toString(16)}"`;
  const head = { 'Content-Type': MIME[path.extname(file).slice(1).toLowerCase()] || 'application/octet-stream',
    'Accept-Ranges': 'bytes', 'Last-Modified': st.mtime.toUTCString(), ETag: etag, 'Cache-Control': 'no-cache' };
  if (req.headers['if-none-match'] === etag && !req.headers.range) { res.writeHead(304, head); return res.end(); }
  let start = 0, end = size - 1, code = 200;
  const m = /bytes=(\d*)-(\d*)/.exec(req.headers.range || '');
  if (m && (m[1] !== '' || m[2] !== '')) {
    if (m[1] === '') start = Math.max(0, size - +m[2]);
    else { start = +m[1]; end = m[2] !== '' ? Math.min(+m[2], size - 1) : size - 1; }
    if (start > end || start >= size) { res.writeHead(416, { 'Content-Range': `bytes */${size}` }); return res.end(); }
    code = 206; head['Content-Range'] = `bytes ${start}-${end}/${size}`;
  }
  head['Content-Length'] = size === 0 ? 0 : end - start + 1;
  res.writeHead(code, head);
  if (req.method === 'HEAD' || size === 0) return res.end();
  const rs = fs.createReadStream(file, { start, end });
  rs.on('error', () => res.destroy());
  res.on('close', () => rs.destroy());
  rs.pipe(res);
}
function proxyPhp(req, res) {
  const up = http.request({ host: '127.0.0.1', port: cfg.phpPort, method: req.method, path: req.url, headers: req.headers, agent: phpAgent }, r => {
    res.writeHead(r.statusCode, r.rawHeaders.length ? rawToObj(r.rawHeaders) : r.headers);
    r.pipe(res);
  });
  up.on('error', () => { if (!res.headersSent) res.writeHead(502); res.end(); });
  res.on('close', () => { if (!res.writableFinished) up.destroy(); });
  req.pipe(up);
}
// Header dari PHP apa adanya (Set-Cookie bisa lebih dari satu)
function rawToObj(raw) {
  const o = {};
  for (let i = 0; i < raw.length; i += 2) {
    const k = raw[i];
    if (/^(connection|keep-alive|transfer-encoding)$/i.test(k)) continue;
    if (k.toLowerCase() === 'set-cookie') (o[k] = o[k] || []).push(raw[i + 1]); else o[k] = raw[i + 1];
  }
  return o;
}
function startFront(opts) {
  Object.assign(cfg, opts);
  const front = http.createServer((req, res) => {
    let p = '/';
    try { p = decodeURIComponent(new URL(req.url, 'http://x').pathname).replace(/\/+/g, '/'); } catch {}
    const f = (req.method === 'GET' || req.method === 'HEAD') ? staticFile(p) : null;
    if (f) sendFile(req, res, f); else proxyPhp(req, res);
  });
  front.keepAliveTimeout = 30000;
  front.requestTimeout = 0;
  front.headersTimeout = 0;
  return new Promise((res, rej) => { front.once('error', rej); front.listen(opts.port, '127.0.0.1', () => res(front)); });
}

module.exports = { startFront };
