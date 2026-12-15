<?php
// Compress gambar & video: perkecil ukuran file dengan kualitas tetap enak dilihat (level Ringan / Seimbang / Kuat),
// resolusi bisa dibatasi. API: compress_api.php, proses: tools/media_job.php (+ tools/compress_image.py untuk gambar).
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
<title>Compress · BisaClip</title>
<link rel="stylesheet" href="assets/app.css?v=<?= filemtime(__DIR__ . '/assets/app.css') ?>">
<style>
  .eyebrow { font-size: 12px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; margin-bottom: 4px; }
  /* Pengaturan (dropdown) */
  .fpick { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; }
  .fl { display: block; margin-bottom: 6px; font-size: 12px; font-weight: 600; color: var(--muted); }
  .fsel { position: relative; min-width: 0; }
  .fsel > button { display: flex; align-items: center; justify-content: space-between; gap: 10px; width: 100%; height: 48px; padding: 0 14px;
    border: 1px solid var(--border-strong); border-radius: 12px; background: var(--surface-2); color: var(--text); font: inherit; cursor: pointer;
    transition: border-color .15s, box-shadow .15s, background .15s; }
  .fsel > button:hover { background: var(--surface-3); }
  .fsel.open > button { border-color: var(--accent); box-shadow: var(--ring); }
  .fv { display: flex; align-items: baseline; gap: 8px; min-width: 0; overflow: hidden; white-space: nowrap; }
  .fv b { font-size: 14.5px; font-weight: 700; }
  .fv small { font-size: 12px; color: var(--muted); overflow: hidden; text-overflow: ellipsis; }
  .fsel > button > .i { width: 16px; height: 16px; color: var(--muted); flex: none; transition: transform .2s; }
  .fsel.open > button > .i { transform: rotate(180deg); }
  .fmenu { position: absolute; z-index: 20; top: calc(100% + 6px); left: 0; right: 0; padding: 6px; border: 1px solid var(--border-strong); border-radius: 12px;
    background: var(--surface-2); box-shadow: 0 16px 40px -12px rgba(0, 0, 0, .8); animation: fm-in .14s ease-out; }
  @keyframes fm-in { from { opacity: 0; transform: translateY(-4px); } }
  .fmenu button { display: flex; align-items: center; gap: 10px; width: 100%; padding: 9px 10px; border: 0; border-radius: 8px;
    background: transparent; color: var(--text-2); font: inherit; font-size: 14px; cursor: pointer; text-align: left; }
  .fmenu button b { font-weight: 700; white-space: nowrap; }
  .fmenu button small { margin-left: auto; color: var(--muted); font-size: 12px; white-space: nowrap; }
  .fmenu button:hover { background: var(--surface-3); color: var(--text); }
  .fmenu button.on { background: var(--accent-soft); color: var(--accent-fg); }
  .fmenu button.on small { color: var(--accent-fg); opacity: .8; }
  .fmenu button .i, .fmenu button .ck { width: 14px; height: 14px; flex: none; }
  .fnote { margin: 10px 0 0; font-size: 12px; color: var(--muted); }
  @media (max-width: 640px) { .fpick { grid-template-columns: 1fr; } }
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

  .opts { display: grid; gap: 14px; margin-top: 14px; }
  .opt-l { font-size: 12px; font-weight: 600; color: var(--text-2); margin-bottom: 6px; display: flex; gap: 6px; align-items: baseline; }
  .opt-l small { font-weight: 400; color: var(--muted); }
  .scale { margin-top: 0; flex-wrap: wrap; }
  .save { color: #4fd28a; font-weight: 600; }
  .save.none { color: var(--muted); font-weight: 500; }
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
    <h1>Compress gambar & video</h1>
    <p>Perkecil ukuran file gambar & video, kualitas tetap bagus.</p>
  </div>

  <section class="card sec">
    <div class="fpick">
      <div class="fsel" data-pick="level"><span class="fl">Tingkat kompres</span>
        <button type="button" aria-haspopup="listbox" aria-expanded="false"><span class="fv"><b></b><small></small></span><?= icon('chevron-down') ?></button>
        <div class="fmenu" role="listbox" aria-label="Tingkat kompres" hidden></div></div>
      <div class="fsel" data-pick="max_side"><span class="fl">Ukuran maksimal</span>
        <button type="button" aria-haspopup="listbox" aria-expanded="false"><span class="fv"><b></b><small></small></span><?= icon('chevron-down') ?></button>
        <div class="fmenu" role="listbox" aria-label="Ukuran maksimal" hidden></div></div>
      <div class="fsel" data-pick="format"><span class="fl">Format gambar</span>
        <button type="button" aria-haspopup="listbox" aria-expanded="false"><span class="fv"><b></b><small></small></span><?= icon('chevron-down') ?></button>
        <div class="fmenu" role="listbox" aria-label="Format gambar" hidden></div></div>
    </div>
    <label class="drop" id="drop">
      <?= icon('upload') ?>
      <b>Unggah gambar atau video</b>
      <small>Gambar maks. 50 MB · Video maks. 2 GB</small>
      <input type="file" id="file" accept="image/jpeg,image/png,image/webp,video/mp4,video/quicktime,video/webm,video/x-m4v,.mkv,.avi" multiple hidden>
    </label>
  </section>

  <section class="card sec">
    <h2>Hasil</h2>
    <div class="list" id="list"><div class="empty"><span class="spin"></span></div></div>
  </section>
</div>

<div class="player-wrap" id="player" hidden>
  <div class="cmp-box"><video id="player-v" controls playsinline></video><img id="player-i" alt="" style="display:none;max-width:min(1100px,100%);max-height:calc(100vh - 110px);border-radius:12px">
    <div class="cmp-bar"><span id="player-t"></span><button class="btn sm" type="button" id="player-close"><?= icon('x') ?> Tutup</button></div></div>
</div>

<script src="assets/common.js?v=<?= filemtime(__DIR__ . '/assets/common.js') ?>"></script>
<script>
const API = 'compress_api.php';
const LBL = { light: 'Ringan', medium: 'Seimbang', strong: 'Kuat' };
let opt = { level: 'medium', max_side: '0', format: 'auto' }, items = [], timer = 0;
try { opt = { ...opt, ...JSON.parse(store.get('compress-opt') || '{}') }; } catch {}
const kb = b => !b ? '0 KB' : b >= 1073741824 ? (b / 1073741824).toFixed(2) + ' GB' : b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : b < 1024 ? b + ' B' : Math.round(b / 1024) + ' KB';
const fileUrl = (id, which, extra = '') => `${API}?action=file&id=${id}&which=${which}${extra}`;
const isVid = it => it.type === 'video';

// Pilihan dropdown: [nilai, nama, keterangan singkat]
const CHOICES = {
  level: [['light', 'Ringan', 'Kualitas terbaik'], ['medium', 'Seimbang', 'Disarankan'], ['strong', 'Kuat', 'File terkecil']],
  max_side: [['0', 'Asli', 'Tidak diubah'], ['2560', '2560 px', '2K'], ['1920', '1920 px', '1080p'], ['1280', '1280 px', '720p']],
  format: [['auto', 'Otomatis', 'PNG → WEBP'], ['jpg', 'JPG', 'Paling umum'], ['webp', 'WEBP', 'Paling kecil'], ['png', 'PNG', 'Lossless']],
};
const choice = k => CHOICES[k].find(c => c[0] === String(opt[k])) || CHOICES[k][0];
function paintOpts() {
  document.querySelectorAll('[data-pick]').forEach(el => {
    const [, name, note] = choice(el.dataset.pick);
    el.querySelector('.fv b').textContent = name;
    el.querySelector('.fv small').textContent = note;
  });
}
const closePick = () => document.querySelectorAll('.fsel.open').forEach(el => {
  el.classList.remove('open'); el.querySelector('.fmenu').hidden = true; el.querySelector('button').setAttribute('aria-expanded', 'false');
});
document.querySelectorAll('[data-pick]').forEach(el => {
  const k = el.dataset.pick, menu = el.querySelector('.fmenu');
  el.querySelector(':scope > button').onclick = () => {
    const was = el.classList.contains('open');
    closePick();
    if (was) return;
    const cur = choice(k)[0];
    menu.innerHTML = CHOICES[k].map(([v, name, note]) => `<button type="button" role="option" data-v="${v}" class="${v === cur ? 'on' : ''}" aria-selected="${v === cur}">
      <b>${name}</b><small>${note}</small>${v === cur ? ic('check') : '<span class="ck"></span>'}</button>`).join('');
    el.classList.add('open'); menu.hidden = false; el.querySelector('button').setAttribute('aria-expanded', 'true');
  };
  menu.onclick = e => {
    const b = e.target.closest('[data-v]');
    if (!b) return;
    opt[k] = b.dataset.v;
    store.set('compress-opt', JSON.stringify(opt));
    closePick(); paintOpts(); paint();
  };
});
document.addEventListener('click', e => { if (!e.target.closest('.fsel')) closePick(); });
document.addEventListener('keydown', e => { if (e.key === 'Escape') closePick(); });
paintOpts();

async function call(action, body) {
  const r = await fetch(`${API}?action=${action}`, { method: body ? 'POST' : 'GET', body });
  const d = await r.json().catch(() => ({ error: 'Respons server tidak valid.' }));
  if (!r.ok || d.error) throw new Error(d.error || 'Gagal');
  return d;
}

function row(it) {
  const vid = isVid(it), busy = it.state === 'queued' || it.state === 'running';
  const pct = it.size && it.bytes ? Math.round((1 - it.size / it.bytes) * 100) : 0;
  const result = it.state !== 'done' ? '' : it.same || pct <= 0
    ? ` → <span class="save none">sudah optimal</span>` : ` → <b>${kb(it.size)}</b> <span class="save">−${pct}%</span>`;
  const st = it.state === 'done'
    ? `<div class="st ok">${ic('check')} Selesai <span class="sep">· ${LBL[it.level] || ''}${it.max_side > 0 ? ' · maks. ' + it.max_side + ' px' : ''}${!vid && it.out_ext ? ' · ' + it.out_ext.toUpperCase() : ''}</span></div>`
    : it.state === 'error' ? `<div class="st err">${esc(it.msg || 'Gagal')}</div>`
    : `<div class="st"><span class="bar"><i style="width:${it.state === 'queued' ? 0 : it.progress}%"></i></span>${esc(it.msg)}${it.state === 'running' ? ` ${Math.round(it.progress)}%` : ''}</div>`;
  const thumb = !it.w ? '<span class="th"></span>' : vid
    ? `<span class="thw"><img class="th" src="${fileUrl(it.id, 'thumb')}" alt="" loading="lazy" ${it.state === 'done' ? 'data-play' : ''}><span class="vbadge">${fmtDur(it.dur || 0)}</span></span>`
    : `<img class="th" src="${fileUrl(it.id, 'in')}" alt="" loading="lazy" ${it.state === 'done' ? 'data-play' : ''}>`;
  const dims = it.state === 'done' && it.ow && (it.ow !== it.w || it.oh !== it.h) ? ` · ${it.w}×${it.h} → ${it.ow}×${it.oh}` : it.w ? ` · ${it.w}×${it.h}` : '';
  return `<div class="item" data-id="${it.id}">
    ${thumb}
    <div><div class="n" title="${esc(it.name)}">${esc(it.name)}</div>
      <div class="dim">${it.w ? `${kb(it.bytes)}${result}${dims}` : 'Mengunggah…'}</div>${st}</div>
    <div class="acts">
      ${it.state === 'done' ? `<a class="btn sm primary" href="${fileUrl(it.id, 'out', '&dl=1')}">${ic('download')} Unduh</a>
        <button class="btn sm" type="button" data-play>${ic(vid ? 'play' : 'eye')} ${vid ? 'Putar' : 'Lihat'}</button>` : ''}
      ${it.state === 'error' || it.state === 'done' ? `<button class="btn sm ghost" type="button" data-retry title="Kompres ulang dengan pengaturan di atas (${LBL[opt.level]})">${ic('refresh')} <span class="lbl">${it.state === 'error' ? 'Coba lagi' : 'Ulang'}</span></button>` : ''}
      <span class="grow"></span>
      ${!busy ? `<button class="btn sm ghost danger" type="button" data-del aria-label="Hapus" title="Hapus">${ic('trash')}</button>` : ''}
    </div>
  </div>`;
}

function paint() {
  $('list').innerHTML = items.length ? items.map(row).join('')
    : '<div class="empty"><b>Belum ada file</b>Gambar & video yang kamu kompres akan muncul di sini.</div>';
}

async function load() {
  clearTimeout(timer);
  try { items = (await call('list')).items; paint(); } catch (e) { toast(e.message); }
  if (items.some(x => x.state === 'queued' || x.state === 'running')) timer = setTimeout(load, 1500);
}

const isVideoFile = f => /^video\//.test(f.type) || /\.(mp4|mov|m4v|webm|mkv|avi)$/i.test(f.name);
const isImageFile = f => /^image\/(jpeg|png|webp)$/.test(f.type);
async function upload(files) {
  for (const f of files) {
    const vid = isVideoFile(f);
    if (vid && f.size > 2 * 1073741824) { toast(`${f.name}: ukuran video maksimal 2 GB.`); continue; }
    if (!vid && f.size > 50 * 1048576) { toast(`${f.name}: ukuran gambar maksimal 50 MB.`); continue; }
    const tmp = { id: 'up' + Math.random().toString(16).slice(2, 8), name: f.name.replace(/\.[^.]+$/, ''), w: 0, state: 'running', progress: 0, msg: 'Mengunggah…' };
    items.unshift(tmp); paint();
    try {
      let d;
      if (vid) {
        d = await uploadChunked(`${API}?action=upload`, f, opt, p => { tmp.progress = p; paint(); });
      } else {
        const fd = new FormData();
        fd.append('file', f);
        Object.entries(opt).forEach(([k, v]) => fd.append(k, v));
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
drop.addEventListener('drop', e => { const f = [...e.dataTransfer.files].filter(x => isImageFile(x) || isVideoFile(x)); if (f.length) upload(f); else toast('Format harus gambar (JPG, PNG, WEBP) atau video (MP4, MOV, WEBM).'); });

$('list').addEventListener('click', async e => {
  const el = e.target.closest('[data-retry],[data-del],[data-play]'), id = e.target.closest('.item')?.dataset.id;
  if (!el || !id || id.startsWith('up')) return;
  const fd = new FormData(); fd.append('id', id);
  try {
    if (el.hasAttribute('data-retry')) { Object.entries(opt).forEach(([k, v]) => fd.append(k, v)); await call('retry', fd); load(); }
    else if (el.hasAttribute('data-del')) {
      if (!await bcConfirm({ title: 'Hapus file ini?', text: 'File asli beserta hasil kompresnya dihapus.' })) return;
      await call('delete', fd); items = items.filter(x => x.id !== id); paint();
    } else openPlayer(id);
  } catch (err) { toast(err.message); }
});

/* Lihat / putar hasil */
function openPlayer(id) {
  const it = items.find(x => x.id === id);
  if (!it) return;
  const v = $('player-v'), im = $('player-i');
  v.style.display = isVid(it) ? '' : 'none';
  im.style.display = isVid(it) ? 'none' : '';
  if (isVid(it)) { v.src = fileUrl(id, 'out'); v.play().catch(() => {}); } else im.src = fileUrl(id, 'out');
  $('player-t').textContent = `${it.name} · ${kb(it.size)}`;
  $('player').hidden = false;
}
const closePlayer = () => { const v = $('player-v'); v.pause(); v.removeAttribute('src'); v.load(); $('player').hidden = true; };
$('player-close').onclick = closePlayer;
$('player').addEventListener('click', e => { if (e.target === $('player')) closePlayer(); });
document.addEventListener('keydown', e => { if (e.key === 'Escape' && !$('player').hidden) closePlayer(); });

load();
</script>
</body>
</html>
