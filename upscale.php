<?php
// Upscale gambar & video: perbesar 2x / 4x dengan AI super-resolution (Apple di Mac, Real-ESRGAN di Windows/Linux untuk gambar).
// API: upscale_api.php, proses: tools/upscale_image.py (gambar) & tools/media_job.php (video).
require __DIR__ . '/config.php';
require_local();
ensure_dirs();
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="dark">
<meta name="theme-color" content="#0a0b0d">
<link rel="icon" type="image/png" href="assets/favicon-32.png">
<title>Upscale · BisaClip</title>
<link rel="stylesheet" href="assets/app.css?v=<?= filemtime(__DIR__ . '/assets/app.css') ?>">
<style>
  .eyebrow { font-size: 12px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; margin-bottom: 4px; }
  .head { padding: 18px 20px; background: linear-gradient(120deg, rgba(0, 88, 211, .14), transparent 55%), var(--surface); }
  .head h1 { font-size: 20px; margin: 0 0 4px; }
  .head p { margin: 0; font-size: 13px; color: var(--muted); line-height: 1.5; }
  .sec { margin-top: 18px; padding: 20px; }
  .sec h2 { font-size: 16px; margin: 0 0 4px; }
  .sec > p { margin: 0; font-size: 13px; color: var(--muted); }
  .scale { display: flex; gap: 4px; margin-top: 14px; padding: 4px; border: 1px solid var(--border); border-radius: 12px; background: var(--surface-2); width: fit-content; }
  .scale button { display: flex; flex-direction: column; align-items: flex-start; gap: 1px; padding: 8px 16px; border: 0; border-radius: 9px; background: transparent;
    color: var(--muted); font: inherit; cursor: pointer; text-align: left; }
  .scale button b { font-size: 15px; color: inherit; }
  .scale button small { font-size: 11.5px; }
  .scale button:hover { color: var(--text); }
  .scale button.on { background: var(--accent-soft); color: var(--accent-fg); }
  .drop { display: grid; place-items: center; gap: 8px; margin-top: 14px; padding: 34px 16px; border: 1.5px dashed var(--border-strong); border-radius: 14px;
    text-align: center; color: var(--muted); cursor: pointer; transition: border-color .15s, background .15s; }
  .drop:hover, .drop.over { border-color: var(--accent); background: var(--accent-soft); color: var(--text-2); }
  .drop .i { width: 28px; height: 28px; color: var(--accent-fg); }
  .drop b { color: var(--text); font-size: 15px; }
  .drop small { font-size: 12px; }
  .vnote { display: flex; gap: 8px; align-items: flex-start; margin: 12px 0 0 !important; font-size: 12.5px !important; line-height: 1.5; }
  .vnote .i { flex: none; width: 14px; height: 14px; margin-top: 2px; color: var(--accent-fg); }
  .item .vbadge { position: absolute; left: 4px; bottom: 4px; padding: 1px 5px; border-radius: 5px; background: rgba(0, 0, 0, .7); color: #fff; font-size: 10.5px; font-weight: 600; }
  .item .thw { position: relative; width: 64px; height: 64px; }
  .player-wrap { position: fixed; inset: 0; z-index: 50; display: grid; place-items: center; padding: 16px; background: rgba(0, 0, 0, .85); }
  .player-wrap[hidden] { display: none; }
  .player-wrap video { display: block; max-width: min(1100px, 100%); max-height: calc(100vh - 110px); border-radius: 12px; background: #000; }
  .warn { margin-top: 12px; padding: 10px 12px; border-radius: 10px; background: rgba(242, 153, 74, .12); color: #f5b97a; font-size: 12.5px; }
  .list { display: grid; gap: 10px; margin-top: 14px; }
  .item { display: grid; grid-template-columns: 64px minmax(0, 1fr) auto; gap: 14px; align-items: center; padding: 10px 12px 10px 10px;
    border: 1px solid var(--border); border-radius: 14px; background: var(--surface-2); }
  .item > * { min-width: 0; }
  .item .th { display: block; width: 64px; height: 64px; border-radius: 10px; object-fit: cover; background: var(--surface-3); }
  .item .th[data-cmp] { cursor: zoom-in; }
  .item .n { font-weight: 600; font-size: 14px; line-height: 1.3; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .item .dim { margin-top: 2px; font-size: 12.5px; color: var(--muted); font-variant-numeric: tabular-nums; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .item .dim b { color: var(--text-2); font-weight: 600; }
  .item .st { display: flex; align-items: center; gap: 6px; margin-top: 6px; font-size: 12px; line-height: 1; color: var(--muted); white-space: nowrap; }
  .item .st .i { width: 13px; height: 13px; flex: none; }
  .item .st.err { color: #ff8a80; white-space: normal; line-height: 1.4; }
  .item .st.ok { color: #4fd28a; }
  .item .st .sep { color: var(--muted); }
  .bar { flex: 1; max-width: 200px; height: 6px; border-radius: 999px; background: var(--surface-3); overflow: hidden; }
  .bar i { display: block; height: 100%; background: var(--accent); transition: width .4s; }
  .item .acts { display: flex; gap: 6px; align-items: center; justify-content: flex-end; }
  .item .acts .btn { white-space: nowrap; }
  .pill-ai, .pill-lz { font-size: 10.5px; font-weight: 700; letter-spacing: .02em; padding: 3px 6px; border-radius: 6px; line-height: 1; }
  .pill-ai { background: rgba(79, 210, 138, .14); color: #4fd28a; }
  .pill-lz { background: var(--surface-3); color: var(--muted); }
  /* Bandingkan sebelum / sesudah */
  .cmp-wrap { position: fixed; inset: 0; z-index: 50; display: grid; place-items: center; padding: 16px; background: rgba(0, 0, 0, .82); }
  .cmp-wrap[hidden] { display: none; }
  .cmp { position: relative; max-width: min(1100px, 100%); max-height: calc(100vh - 110px); overflow: hidden; border-radius: 12px; user-select: none; touch-action: none; cursor: ew-resize; }
  .cmp img { display: block; max-width: 100%; max-height: calc(100vh - 110px); }
  .cmp .before { position: absolute; inset: 0; overflow: hidden; }
  .cmp .before img { width: 100%; height: 100%; object-fit: fill; image-rendering: auto; }
  .cmp .line { position: absolute; top: 0; bottom: 0; width: 2px; margin-left: -1px; background: #fff; box-shadow: 0 0 8px rgba(0, 0, 0, .6); }
  .cmp .tag { position: absolute; top: 10px; padding: 3px 8px; border-radius: 6px; background: rgba(0, 0, 0, .6); color: #fff; font-size: 12px; font-weight: 600; }
  .cmp-bar { display: flex; gap: 8px; align-items: center; margin-top: 10px; color: var(--muted); font-size: 12.5px; }
  .cmp-box { display: grid; justify-items: center; }
  @media (max-width: 640px) {
    .item { grid-template-columns: 56px minmax(0, 1fr); gap: 12px; }
    .item .th { width: 56px; height: 56px; }
    .item .acts { grid-column: 1 / -1; justify-content: flex-start; padding-top: 10px; border-top: 1px solid var(--border); }
    .item .acts .grow { flex: 1; }
    .item .acts { gap: 4px; }
    .item .acts .lbl { display: none; }
  }
</style>
</head>
<body>
<div class="wrap narrow">
  <header class="topbar">
    <a class="back" href="index.php" title="Kembali ke Beranda" aria-label="Kembali ke Beranda"><?= icon('arrow-left') ?></a>
    <a class="brand" href="index.php"><img src="assets/logo-96.png" alt=""><span><b>Bisa</b>Clip</span></a>
  </header>

  <div class="card head">
    <div class="eyebrow"><span class="grad-text">Tool</span></div>
    <h1>Upscale gambar & video</h1>
    <p>Perbesar foto atau video 2x / 4x supaya tetap tajam, misalnya untuk thumbnail, poster, atau footage beresolusi rendah yang dipasang di clip.</p>
  </div>

  <section class="card sec">
    <h2>Unggah gambar atau video</h2>
    <p>Gambar JPG / PNG / WEBP maks. 30 MB. Video MP4 / MOV / WEBM maks. 500 MB & 10 menit. Bisa pilih banyak sekaligus, diproses satu per satu.</p>
    <div class="scale" role="radiogroup" aria-label="Skala upscale">
      <button type="button" data-scale="2" role="radio"><b>2x</b><small>Lebih cepat</small></button>
      <button type="button" data-scale="4" role="radio"><b>4x</b><small>Paling besar</small></button>
    </div>
    <label class="drop" id="drop">
      <?= icon('upload') ?>
      <b>Klik atau tarik gambar / video ke sini</b>
      <small>Hasil gambar maks. 8192 px, video maks. 4K (3840 px)</small>
      <input type="file" id="file" accept="image/jpeg,image/png,image/webp,video/mp4,video/quicktime,video/webm,video/x-m4v,.mkv,.avi" multiple hidden>
    </label>
    <div class="warn" id="noai" hidden>AI upscale tidak tersedia di komputer ini, gambar diperbesar dengan cara biasa (Lanczos + dipertajam).</div>
    <p class="vnote"><?= icon('sparkles') ?> Video kecil (sisi terpanjang ≤ 960 px) diperbesar dengan AI per frame<?= IS_MAC ? '' : ' (khusus Mac)' ?>. Video yang lebih besar diperbesar dengan penskalaan tajam (Lanczos + dipertajam).</p>
  </section>

  <section class="card sec">
    <h2>Hasil</h2>
    <div class="list" id="list"><div class="empty"><span class="spin"></span></div></div>
  </section>
</div>

<div class="player-wrap" id="player" hidden>
  <div class="cmp-box"><video id="player-v" controls playsinline></video>
    <div class="cmp-bar"><span id="player-t"></span><button class="btn sm" type="button" id="player-close"><?= icon('x') ?> Tutup</button></div></div>
</div>

<div class="cmp-wrap" id="cmp" hidden>
  <div class="cmp-box">
    <div class="cmp" id="cmp-view">
      <img id="cmp-after" alt="Sesudah">
      <div class="before" id="cmp-before"><img id="cmp-before-img" alt="Sebelum"></div>
      <div class="line" id="cmp-line"></div>
      <span class="tag" style="left:10px">Sebelum</span><span class="tag" style="right:10px">Sesudah</span>
    </div>
    <div class="cmp-bar"><span>Geser untuk membandingkan</span><button class="btn sm" type="button" id="cmp-close"><?= icon('x') ?> Tutup</button></div>
  </div>
</div>

<script src="assets/common.js?v=<?= filemtime(__DIR__ . '/assets/common.js') ?>"></script>
<script>
const API = 'upscale_api.php';
let scale = +(store.get('upscale-scale') || 2) === 4 ? 4 : 2, items = [], timer = 0;
const kb = b => !b ? '' : b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.round(b / 1024) + ' KB';
const fileUrl = (id, which, extra = '') => `${API}?action=file&id=${id}&which=${which}${extra}`;

function paintScale() {
  document.querySelectorAll('[data-scale]').forEach(b => { const on = +b.dataset.scale === scale; b.classList.toggle('on', on); b.setAttribute('aria-checked', on); });
}
document.querySelectorAll('[data-scale]').forEach(b => b.onclick = () => { scale = +b.dataset.scale; store.set('upscale-scale', scale); paintScale(); });
paintScale();

async function call(action, body) {
  const r = await fetch(`${API}?action=${action}`, { method: body ? 'POST' : 'GET', body });
  const d = await r.json().catch(() => ({ error: 'Respons server tidak valid.' }));
  if (!r.ok || d.error) throw new Error(d.error || 'Gagal');
  return d;
}

const isVid = it => it.type === 'video';
const even = v => Math.max(2, Math.round(v / 2) * 2);
function row(it) {
  const vid = isVid(it), lim = vid ? 3840 : 8192;
  const tw = it.w * it.scale, th = it.h * it.scale, cap = Math.max(tw, th) > lim ? lim / Math.max(tw, th) : 1;
  const ow = it.ow || (vid ? even(tw * cap) : Math.floor(it.w * cap) * it.scale), oh = it.oh || (vid ? even(th * cap) : Math.floor(it.h * cap) * it.scale);
  const busy = it.state === 'queued' || it.state === 'running';
  const st = it.state === 'done'
    ? `<div class="st ok">${ic('check')} Selesai <span class="sep">· ${kb(it.size)}</span> <span class="${it.ai ? 'pill-ai' : 'pill-lz'}">${it.ai ? 'AI' : 'Biasa'}</span></div>`
    : it.state === 'error' ? `<div class="st err">${esc(it.msg || 'Gagal')}</div>`
    : `<div class="st"><span class="bar"><i style="width:${it.state === 'queued' ? 0 : it.progress}%"></i></span>${esc(it.msg)}${it.state === 'running' ? ` ${Math.round(it.progress)}%` : ''}</div>`;
  const thumb = !it.w ? '<span class="th"></span>' : vid
    ? `<span class="thw"><img class="th" src="${fileUrl(it.id, 'thumb')}" alt="" loading="lazy" ${it.state === 'done' ? 'data-play' : ''}><span class="vbadge">${fmtDur(it.dur || 0)}</span></span>`
    : `<img class="th" src="${fileUrl(it.id, 'in')}" alt="" loading="lazy" ${it.state === 'done' ? 'data-cmp' : ''}>`;
  return `<div class="item" data-id="${it.id}">
    ${thumb}
    <div><div class="n" title="${esc(it.name)}">${esc(it.name)}</div>
      <div class="dim">${it.w ? `${it.w}×${it.h} → <b>${ow}×${oh}</b> · ${it.scale}x${vid ? ' · video' : ''}` : 'Mengunggah…'}</div>${st}</div>
    <div class="acts">
      ${it.state === 'done' ? `<a class="btn sm primary" href="${fileUrl(it.id, 'out', '&dl=1')}">${ic('download')} Unduh</a>
        ${vid ? `<button class="btn sm" type="button" data-play>${ic('play')} Putar</button>` : `<button class="btn sm" type="button" data-cmp>${ic('eye')} Bandingkan</button>`}` : ''}
      ${it.state === 'error' ? `<button class="btn sm" type="button" data-retry="${it.scale}">${ic('refresh')} Coba lagi</button>` : ''}
      ${it.state === 'done' ? `<button class="btn sm ghost" type="button" data-retry="${it.scale === 2 ? 4 : 2}" title="Proses ulang dengan skala ${it.scale === 2 ? 4 : 2}x">${ic('refresh')} <span class="lbl">Jadikan </span>${it.scale === 2 ? 4 : 2}x</button>` : ''}
      <span class="grow"></span>
      ${!busy ? `<button class="btn sm ghost danger" type="button" data-del aria-label="Hapus" title="Hapus">${ic('trash')}</button>` : ''}
    </div>
  </div>`;
}

function paint() {
  $('list').innerHTML = items.length ? items.map(row).join('')
    : '<div class="empty"><b>Belum ada file</b>Gambar & video yang kamu upscale akan muncul di sini.</div>';
}

async function load() {
  clearTimeout(timer);
  try {
    const d = await call('list');
    items = d.items;
    $('noai').hidden = d.ai;
    paint();
  } catch (e) { toast(e.message); }
  if (items.some(x => x.state === 'queued' || x.state === 'running')) timer = setTimeout(load, 1500);
}

const VIDEO_RE = /^video\//, VIDEO_EXT = /\.(mp4|mov|m4v|webm|mkv|avi)$/i;
const isVideoFile = f => VIDEO_RE.test(f.type) || VIDEO_EXT.test(f.name);
async function upload(files) {
  for (const f of files) {
    const vid = isVideoFile(f);
    if (vid && f.size > 500 * 1048576) { toast(`${f.name}: ukuran video maksimal 500 MB.`); continue; }
    const tmp = { id: 'up' + Math.random().toString(16).slice(2, 8), name: f.name.replace(/\.[^.]+$/, ''), w: 0, h: 0, scale, state: 'running', progress: 0, msg: 'Mengunggah…' };
    items.unshift(tmp); paint();
    try {
      let d;
      if (vid) {
        // Video diunggah per potongan (batas upload PHP tidak berlaku)
        d = await uploadChunked(`${API}?action=upload`, f, { scale }, p => { tmp.progress = p; tmp.msg = 'Mengunggah…'; paint(); });
      } else {
        const fd = new FormData();
        fd.append('file', f);
        fd.append('scale', scale);
        d = await call('upload', fd);
      }
      items[items.indexOf(tmp)] = d.item;
    } catch (e) {
      items.splice(items.indexOf(tmp), 1);
      toast(`${f.name}: ${e.message}`);
    }
    paint();
  }
  load();
}

$('file').onchange = e => { const f = [...e.target.files]; e.target.value = ''; if (f.length) upload(f); };
const drop = $('drop');
['dragenter', 'dragover'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.add('over'); }));
['dragleave', 'drop'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.remove('over'); }));
drop.addEventListener('drop', e => { const f = [...e.dataTransfer.files].filter(x => /^image\/(jpeg|png|webp)$/.test(x.type) || isVideoFile(x)); if (f.length) upload(f); else toast('Format harus gambar (JPG, PNG, WEBP) atau video (MP4, MOV, WEBM).'); });

$('list').addEventListener('click', async e => {
  const el = e.target.closest('[data-retry],[data-del],[data-cmp],[data-play]'), id = e.target.closest('.item')?.dataset.id;
  if (!el || !id || id.startsWith('up')) return;
  const fd = new FormData(); fd.append('id', id);
  try {
    if (el.dataset.retry) { fd.append('scale', el.dataset.retry); await call('retry', fd); load(); }
    else if (el.hasAttribute('data-del')) {
      if (!await bcConfirm({ title: 'Hapus file ini?', text: 'File asli beserta hasil upscale-nya dihapus.' })) return;
      await call('delete', fd); items = items.filter(x => x.id !== id); paint();
    } else if (el.hasAttribute('data-play')) openPlayer(id);
    else openCmp(id);
  } catch (err) { toast(err.message); }
});

/* Bandingkan sebelum / sesudah: gambar asli diregangkan ke ukuran hasil, garis pembatas digeser */
function setCut(p) {
  p = Math.max(0, Math.min(1, p));
  $('cmp-before').style.clipPath = `inset(0 ${(1 - p) * 100}% 0 0)`;
  $('cmp-line').style.left = p * 100 + '%';
}
function openCmp(id) {
  $('cmp-after').src = fileUrl(id, 'out');
  $('cmp-before-img').src = fileUrl(id, 'in');
  setCut(0.5);
  $('cmp').hidden = false;
}
const view = $('cmp-view');
const cut = e => { const r = view.getBoundingClientRect(); setCut((e.clientX - r.left) / r.width); };
view.addEventListener('pointerdown', e => { view.setPointerCapture(e.pointerId); cut(e); });
view.addEventListener('pointermove', e => { if (e.buttons) cut(e); });
$('cmp-close').onclick = () => { $('cmp').hidden = true; };
/* Putar hasil video */
function openPlayer(id) {
  const it = items.find(x => x.id === id);
  $('player-v').src = fileUrl(id, 'out');
  $('player-t').textContent = it ? `${it.name} · ${it.ow}×${it.oh}` : '';
  $('player').hidden = false;
  $('player-v').play().catch(() => {});
}
const closePlayer = () => { $('player-v').pause(); $('player-v').removeAttribute('src'); $('player-v').load(); $('player').hidden = true; };
$('player-close').onclick = closePlayer;
$('player').addEventListener('click', e => { if (e.target === $('player')) closePlayer(); });
document.addEventListener('keydown', e => { if (e.key === 'Escape' && !$('player').hidden) closePlayer(); });
$('cmp').addEventListener('click', e => { if (e.target === $('cmp')) $('cmp').hidden = true; });
document.addEventListener('keydown', e => { if (e.key === 'Escape') $('cmp').hidden = true; });

load();
</script>
</body>
</html>
