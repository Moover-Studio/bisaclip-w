<?php
// Halaman Brand kit, dua tab:
//  - Brand kit: aset VISUAL per brand = template headline khas brand (template kode di assets/gfx.js, properti brand)
//    + logo. Hanya laptop pemilik yang bisa membuat / mengubah; laptop tim melihat & memakai saja.
//  - Preset: resep editing yang dibuat di editor (menu Preset → +): ganti nama, hapus, pilih Brand kit-nya.
//    Logo preset = logo Brand kit yang dipilih (diaktifkan per clip di editor: menu Preset → Setting preset).
// API: brandkit_api.php?action=list / kit_create / kit_rename / kit_delete,
//      api.php?action=bk_logo_add / bk_logo_update / bk_logo_delete / presets / preset_kit / preset_rename / preset_delete.
require __DIR__ . '/config.php';
require_once __DIR__ . '/brandkit_lib.php';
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
<title>Brand kit · BisaClip</title>
<link rel="stylesheet" href="assets/app.css?v=<?= filemtime(__DIR__ . '/assets/app.css') ?>">
<style>
  /* Font template grafik (preview headline sama dengan editor) */
  @font-face { font-family: "Clip Montserrat"; src: url("assets/fonts/montserrat.ttf") format("truetype"); font-display: swap; }
  @font-face { font-family: "Clip Bebas Neue"; src: url("assets/fonts/bebas-neue.ttf") format("truetype"); font-display: swap; }
  @font-face { font-family: "Clip Poppins"; src: url("assets/fonts/poppins.ttf") format("truetype"); font-display: swap; }
<?php foreach (['montserrat' => 'Montserrat', 'poppins' => 'Poppins', 'inter' => 'Inter'] as $fk => $fl) foreach ([400, 500, 600, 700, 800, 900] as $fw): ?>
  @font-face { font-family: "ClipW <?= $fl ?>"; src: url("assets/fonts/<?= $fk ?>-w<?= $fw ?>.ttf") format("truetype"); font-weight: <?= $fw ?>; font-display: swap; }
<?php endforeach ?>
  .wrap.mid { max-width: 1100px; }
  .head { display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; padding: 18px 20px; margin-bottom: 18px;
    background: linear-gradient(120deg, rgba(0, 88, 211, .14), transparent 55%), var(--surface); }
  .head h1 { font-size: 20px; margin: 0 0 4px; }
  .head p { margin: 0; font-size: 13px; color: var(--muted); max-width: 640px; line-height: 1.5; }
  .eyebrow { font-size: 11.5px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; margin-bottom: 4px; }
  .bar { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 14px; }
  .bar p { margin: 0; font-size: 13px; color: var(--muted); }
  .new { display: flex; gap: 8px; }
  .new .input { width: 220px; height: 36px; }
  .note { display: flex; gap: 8px; align-items: center; padding: 10px 14px; border-radius: 12px; background: var(--surface-2); font-size: 12.5px; color: var(--text-2); margin-bottom: 14px; }
  .note .i { width: 15px; height: 15px; flex: none; color: var(--muted); }
  .list { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 500px), 1fr)); gap: 16px; }
  .pc { display: grid; grid-template-columns: 150px minmax(0, 1fr); gap: 18px; padding: 16px; }
  /* Mini layar 9:16: grafik & media, contoh subtitle, logo (garis putus-putus) */
  .pv { position: relative; width: 150px; aspect-ratio: 9 / 16; border-radius: 12px; overflow: hidden; align-self: start;
    background: linear-gradient(165deg, #3a4150, #161a21 72%); box-shadow: inset 0 0 0 1px var(--border); }
  .pv img { position: absolute; transform: translate(-50%, -50%); height: auto; max-width: none; pointer-events: none; }
  .pv img.lg { outline: 1px dashed rgba(255, 255, 255, .55); outline-offset: 2px; }
  .pv .sb { position: absolute; left: 0; right: 0; transform: translateY(-50%); text-align: center; font: 900 13px "Arial Black", sans-serif;
    text-shadow: 0 1px 3px #000; }
  .bd { min-width: 0; display: flex; flex-direction: column; gap: 10px; }
  .nm-row { display: flex; align-items: center; gap: 8px; }
  .nm { flex: 1; min-width: 0; font: inherit; font-size: 16px; font-weight: 700; color: var(--text); background: none; border: 1px solid transparent;
    border-radius: 8px; padding: 5px 8px; margin-left: -8px; }
  .nm:not([readonly]):hover { border-color: var(--border); }
  .nm:not([readonly]):focus { outline: none; border-color: var(--accent); background: var(--surface-2); }
  .nm[readonly] { cursor: default; }
  .ib { flex: none; width: 32px; height: 32px; display: grid; place-items: center; border: 0; border-radius: 9px; background: none; color: var(--muted); cursor: pointer; }
  .ib:hover { background: rgba(229, 72, 77, .14); color: #f87171; }
  .ib .i { width: 16px; height: 16px; }
  .meta { font-size: 12px; color: var(--muted); }
  .chips { display: flex; gap: 5px; flex-wrap: wrap; }
  .chips span { display: inline-flex; align-items: center; gap: 4px; padding: 2px 8px; border-radius: 999px; background: var(--surface-2); font-size: 11.5px; color: var(--text-2); }
  .chips i { width: 9px; height: 9px; border-radius: 50%; }
  .sec-t { display: flex; align-items: center; justify-content: space-between; margin-top: 4px; font-size: 11.5px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--muted); }
  .pc.one { grid-template-columns: minmax(0, 1fr); }
  .tpls { display: flex; gap: 12px; flex-wrap: wrap; }
  .tpls .pv { width: 170px; }
  .empty-s { font-size: 12.5px; color: var(--muted); line-height: 1.5; padding: 10px 12px; border-radius: 12px; background: var(--surface-2); }
  .logos { display: flex; flex-direction: column; gap: 8px; }
  .lg-row { display: grid; grid-template-columns: 44px minmax(0, 1fr) auto; gap: 10px; align-items: center; padding: 8px; border-radius: 12px; background: var(--surface-2); }
  .lg-th { width: 44px; height: 44px; border-radius: 9px; display: grid; place-items: center; padding: 4px;
    background: repeating-conic-gradient(#2a2d33 0 25%, #1f2227 0 50%) 50% / 10px 10px; }
  .lg-th img { max-width: 100%; max-height: 100%; object-fit: contain; }
  .lg-c { min-width: 0; display: flex; flex-direction: column; gap: 6px; }
  .lg-c b { font-size: 12.5px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .lg-c small { font-size: 11.5px; color: var(--muted); }
  .lg-ctl { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
  .lg-ctl select, .kit-sel select { height: 30px; padding: 0 34px 0 10px; background-position: right 11px center; font-size: 12px; width: auto; }
  .lg-ctl input[type=range] { width: 110px; }
  .lg-ctl output { font-size: 11.5px; color: var(--muted); min-width: 34px; }
  .add-lg { display: flex; align-items: center; justify-content: center; gap: 6px; height: 38px; border: 1.5px dashed var(--border-strong); border-radius: 12px;
    color: var(--muted); font-size: 12.5px; font-weight: 600; cursor: pointer; transition: border-color .15s, color .15s; }
  .add-lg:hover, .add-lg.over { border-color: var(--accent); color: var(--accent-fg); }
  .add-lg .i { width: 15px; height: 15px; }
  .kit-sel { display: flex; align-items: center; gap: 10px; font-size: 12.5px; color: var(--muted); }
  .kit-sel select { max-width: 100%; }
  .mini-lg { display: flex; gap: 6px; flex-wrap: wrap; }
  .mini-lg span { display: inline-flex; align-items: center; gap: 6px; padding: 3px 8px 3px 3px; border-radius: 999px; background: var(--surface-2); font-size: 11.5px; color: var(--text-2); }
  .mini-lg img { width: 22px; height: 22px; object-fit: contain; border-radius: 6px; background: repeating-conic-gradient(#2a2d33 0 25%, #1f2227 0 50%) 50% / 8px 8px; }
  /* Galeri Brand kit: kartu seragam, preview layar 9:16 (headline + logo di posisi aslinya) */
  .kbar { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 14px; }
  .kbar .srch { position: relative; flex: 1; min-width: 200px; max-width: 340px; }
  .kbar .srch .i { position: absolute; left: 11px; top: 50%; transform: translateY(-50%); width: 15px; height: 15px; color: var(--muted); pointer-events: none; }
  .kbar .srch input { width: 100%; height: 36px; padding-left: 34px; }
  .kbar .cnt { font-size: 12.5px; color: var(--muted); margin-right: auto; }
  .kgrid { display: grid; grid-template-columns: repeat(auto-fill, minmax(178px, 1fr)); gap: 14px; align-items: start; }
  .kc { padding: 10px; display: flex; flex-direction: column; gap: 9px; transition: border-color .15s, transform .15s; }
  .kc:hover { border-color: var(--border-strong); }
  .kpv { position: relative; width: 100%; aspect-ratio: 9 / 16; border-radius: 10px; overflow: hidden;
    background: linear-gradient(165deg, #3a4150, #161a21 72%); box-shadow: inset 0 0 0 1px var(--border); }
  .kpv img { position: absolute; transform: translate(-50%, -50%); height: auto; max-width: none; pointer-events: none; }
  .kpv .none { position: absolute; inset: auto 10px 14% 10px; text-align: center; font-size: 11.5px; color: var(--muted); line-height: 1.4; }
  .kpv .more { position: absolute; right: 7px; top: 7px; padding: 2px 7px; border-radius: 999px; background: rgba(0, 0, 0, .6); font-size: 11px; font-weight: 600; color: #fff; }
  .kstrip { display: flex; gap: 6px; overflow-x: auto; }
  .kstrip button { flex: none; width: 34px; aspect-ratio: 9 / 16; border-radius: 6px; overflow: hidden; position: relative; padding: 0; cursor: pointer;
    border: 1.5px solid transparent; background: linear-gradient(165deg, #3a4150, #161a21 72%); }
  .kstrip button.on { border-color: var(--accent); }
  .kstrip img { position: absolute; transform: translate(-50%, -50%); height: auto; max-width: none; }
  .kc .nm-row { gap: 4px; }
  .kc .nm { font-size: 14px; padding: 3px 6px; margin-left: -6px; }
  .kc .ib { width: 28px; height: 28px; }
  .kc .ib .i { width: 14px; height: 14px; }
  .ktags { display: flex; gap: 5px; flex-wrap: wrap; margin-top: -4px; }
  .ktags span { padding: 2px 8px; border-radius: 999px; background: var(--surface-2); font-size: 11px; color: var(--text-2); }
  .ktags span.off { color: var(--muted); background: none; box-shadow: inset 0 0 0 1px var(--border); }
  .kset { border-top: 1px solid var(--border); padding-top: 8px; }
  .kset summary { cursor: pointer; font-size: 12px; font-weight: 600; color: var(--muted); list-style: none; display: flex; align-items: center; justify-content: space-between; }
  .kset summary::-webkit-details-marker { display: none; }
  .kset summary::after { content: '▾'; font-size: 11px; }
  .kset[open] summary::after { content: '▴'; }
  .kset[open] summary { margin-bottom: 8px; }
  .kset .lg-row { grid-template-columns: 34px minmax(0, 1fr) auto; gap: 8px; padding: 6px; }
  .kset .lg-c { grid-column: 1 / -1; grid-row: 2; }
  .kset .lg-row > .ib { grid-column: 3; grid-row: 1; }
  .kset .lg-th { width: 34px; height: 34px; }
  .kset .lg-ctl { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 6px 8px; align-items: center; }
  .kset .lg-ctl select { grid-column: 1 / -1; width: 100%; padding-right: 26px; background-position: right 8px center; }
  .kset .lg-ctl input[type=range] { width: 100%; min-width: 0; }
  .kset .lg-ctl output { min-width: 30px; text-align: right; }
  .kset .add-lg { height: 32px; font-size: 12px; }
  .kgrid .nores { grid-column: 1 / -1; }
  @media (max-width: 560px) { .kgrid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; } .kbar .srch { max-width: none; } }
  .empty-box { padding: 40px 20px; text-align: center; color: var(--muted); font-size: 13.5px; line-height: 1.6; }
  .empty-box b { color: var(--text); }
  @media (max-width: 560px) { .pc { grid-template-columns: 96px minmax(0, 1fr); gap: 12px; padding: 12px; } .pv { width: 96px; }
    .lg-ctl input[type=range] { width: 90px; } .new .input { width: 100%; } .new { width: 100%; } }
</style>
</head>
<body>
<div class="wrap mid">
  <header class="topbar">
    <a class="back" href="index.php" title="Kembali ke Beranda" aria-label="Kembali ke Beranda"><?= icon('arrow-left') ?></a>
    <a class="brand" href="index.php"><img src="assets/logo-96.png" alt=""><span><b>Bisa</b>Clip</span></a>
  </header>
  <div class="card head">
    <div>
      <div class="eyebrow"><span class="grad-text">Brand kit & preset</span></div>
      <h1>Brand kit</h1>
      <p><b>Brand kit</b> berisi visual brand: template headline khas brand dan logo. <b>Preset</b> adalah resep editing
        (subtitle, grafik, musik, filter) yang memakai satu Brand kit.</p>
    </div>
  </div>
  <div class="tabs" id="tabs" role="tablist">
    <button class="tab" data-tab="kit" role="tab">Brand kit<span class="count" id="n-kit"></span></button>
    <button class="tab" data-tab="preset" role="tab">Preset<span class="count" id="n-preset"></span></button>
  </div>
  <section id="pane-kit"></section>
  <section id="pane-preset" hidden></section>
</div>

<script src="assets/common.js?v=<?= filemtime(__DIR__ . '/assets/common.js') ?>"></script>
<?= brandkit_script() ?>
<script src="assets/gfx.js?v=<?= filemtime(__DIR__ . '/assets/gfx.js') ?>"></script>
<script>
let BK = window.BRAND_KIT || { kits: [], items: [], can_edit: false }, presets = [], tab = 'kit';
const OWNER = !!BK.can_edit;
const thumbs = {};
// Posisi logo di layar 1080x1920 (pusat x, y & lebar dalam pecahan layar) — sama dengan presetLogoPlace() di editor
const LOGO_POS = [['tl', 'Kiri atas'], ['tc', 'Tengah atas'], ['tr', 'Kanan atas'], ['bl', 'Kiri bawah'], ['bc', 'Tengah bawah'], ['br', 'Kanan bawah']];
function logoPlace(l) {
  const w = l.w || 0.22, hf = w * 1080 / (l.ar || 1) / 1920, mx = 0.05, my = 0.035;
  const x = l.pos?.[1] === 'l' ? mx + w / 2 : l.pos?.[1] === 'c' ? 0.5 : 1 - mx - w / 2;
  const y = l.pos?.[0] === 'b' ? 1 - my - hf / 2 : my + hf / 2;
  return { x: Math.round(x * 1e4) / 1e4, y: Math.round(y * 1e4) / 1e4, w };
}
const kitLogos = id => (BK.items || []).filter(it => it.kit === id && it.kind === 'logo' && !it.deleted && it.pos);
const kitTpls = id => Object.entries(GFX).filter(([, t]) => t.brand === id);
const GFX_PLACE = { x: 0.5, y: 0.3, w: 0.84 };   // posisi bawaan grafik baru di editor; template brand pakai t.place (bawah layar)
const img = (src, m, cls = '') => `<img class="${cls}" src="previews/overlays/${esc(src)}" alt="" style="left:${m.x * 100}%;top:${m.y * 100}%;width:${m.w * 100}%;opacity:${(m.opacity ?? 100) / 100}">`;

async function bk(action, body) {
  const res = await fetch('brandkit_api.php?action=' + action, body ? { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) } : {});
  const d = await res.json().catch(() => ({ error: 'Terjadi kesalahan di aplikasi.' }));
  if (!res.ok || d.error) throw new Error(d.error || 'Terjadi kesalahan.');
  return d;
}

/* ---------- Tab Brand kit ---------- */
// Galeri: satu kartu per brand (urut abjad) — preview layar 9:16 berisi headline & logo di posisi aslinya.
// Laptop tim: kartu bersih (lihat saja). Laptop pemilik: nama bisa diganti, hapus, dan "Atur logo" (posisi, ukuran, unggah).
let kq = '';
const kitSel = {};   // template yang sedang dipreview per brand (kalau brand punya lebih dari satu)
const tplImg = (key, t) => { const pl = t.place || GFX_PLACE;
  return `<img class="hl" data-tk="${esc(key)}" alt="" style="left:${pl.x * 100}%;top:${pl.y * 100}%;width:${pl.w * 100}%"${thumbs[key] ? ` src="${thumbs[key]}"` : ' hidden'}>`; };
function kitCard(k) {
  const logos = kitLogos(k.id), tpls = kitTpls(k.id), np = presets.filter(p => p.kit === k.id).length;
  const cur = tpls.find(([key]) => key === kitSel[k.id]) || tpls[0];
  const lgImgs = logos.map(l => img(l.file, { ...logoPlace(l), opacity: l.opacity }, '')).join('');
  return `<div class="card kc" data-k="${k.id}" data-name="${esc(k.name.toLowerCase())}">
    <div class="kpv">${lgImgs}${cur ? tplImg(...cur) : `<div class="none">Belum ada template headline</div>`}</div>
    ${tpls.length > 1 ? `<div class="kstrip">${tpls.map(([key, t]) => `<button type="button" data-tsel="${esc(key)}" class="${key === cur[0] ? 'on' : ''}" title="${esc(t.name)}" aria-label="${esc(t.name)}">${tplImg(key, t)}</button>`).join('')}</div>` : ''}
    <div class="nm-row">${OWNER ? `<input class="nm" value="${esc(k.name)}" maxlength="50" spellcheck="false" aria-label="Nama brand" title="Klik untuk ganti nama">
        <button class="ib" data-kdel title="Hapus Brand kit" aria-label="Hapus Brand kit">${ic('trash')}</button>`
      : `<input class="nm" value="${esc(k.name)}" readonly tabindex="-1" aria-label="Nama brand">`}</div>
    <div class="ktags">${tpls.length ? `<span>${tpls.length > 1 ? tpls.length + ' headline' : esc(cur[1].name)}</span>` : '<span class="off">Tanpa headline</span>'}
      ${logos.length ? `<span>${logos.length > 1 ? logos.length + ' logo' : 'Logo'}</span>` : ''}
      ${OWNER && np ? `<span>${np} preset</span>` : ''}</div>
    ${OWNER ? `<details class="kset"${k.id === openSet ? ' open' : ''}><summary>Atur logo${logos.length ? ` (${logos.length})` : ''}</summary><div class="logos">${logos.map(l => `<div class="lg-row" data-l="${l.id}">
        <span class="lg-th"><img src="previews/overlays/${esc(l.file)}" alt=""></span>
        <div class="lg-c"><div class="lg-ctl"><select class="input" data-pos aria-label="Posisi logo">${LOGO_POS.map(([p, n]) => `<option value="${p}" ${l.pos === p ? 'selected' : ''}>${n}</option>`).join('')}</select>
          <input type="range" data-w min="5" max="60" step="1" value="${Math.round((l.w || 0.22) * 100)}" aria-label="Ukuran logo"><output>${Math.round((l.w || 0.22) * 100)}%</output></div></div>
        <button class="ib" data-ldel title="Hapus logo" aria-label="Hapus logo">${ic('trash')}</button></div>`).join('')}
      <label class="add-lg">${ic('upload')} Unggah logo<input type="file" data-up accept="image/png,image/jpeg,image/webp" multiple hidden></label></div></details>` : ''}
  </div>`;
}
let openSet = null;   // kartu yang "Atur logo"-nya terbuka tetap terbuka setelah digambar ulang
function renderKits() {
  $('n-kit').textContent = BK.kits.length || '';
  const form = OWNER ? `<form class="new" id="new-kit"><input class="input" id="new-name" maxlength="50" placeholder="Nama brand baru" autocomplete="off">
      <button class="btn primary" type="submit">${ic('plus')} Buat Brand kit</button></form>` : '';
  const head = `<div class="bar"><p>${OWNER ? 'Satu Brand kit per brand / akun. Template headline khas brand dibuat dari desain atau capture yang kamu kirim.'
      : 'Visual brand siap pakai: pilih lewat menu <b>Brand kit</b> di editor clip, atau lewat preset.'}</p></div>`;
  if (!BK.kits.length) {
    $('pane-kit').innerHTML = head + (form ? `<div class="kbar">${form}</div>` : '') + `<div class="card empty-box"><b>Belum ada Brand kit</b><br>${OWNER ? 'Isi nama brand di atas, lalu klik <b>Buat Brand kit</b>.' : 'Brand kit dari pemilik akan muncul di sini setelah aplikasi diperbarui.'}</div>`;
    return;
  }
  const kits = [...BK.kits].sort((a, b) => a.name.localeCompare(b.name, 'id', { sensitivity: 'base' }));
  $('pane-kit').innerHTML = head + `<div class="kbar"><label class="srch">${ic('search')}<input class="input" id="kq" type="search" placeholder="Cari brand…" value="${esc(kq)}" autocomplete="off" aria-label="Cari Brand kit"></label>
      <span class="cnt" id="kcnt"></span>${form}</div>
    <div class="kgrid" id="kgrid">${kits.map(kitCard).join('')}<div class="card empty-box nores" hidden>Tidak ada Brand kit bernama "<b id="kq-t"></b>".</div></div>`;
  filterKits();
  paintThumbs();
}
function filterKits() {
  const q = kq.trim().toLowerCase(); let n = 0;
  document.querySelectorAll('#kgrid .kc').forEach(c => { const on = !q || c.dataset.name.includes(q); c.hidden = !on; n += on; });
  $('kcnt').textContent = q ? `${n} dari ${BK.kits.length} brand` : `${BK.kits.length} brand`;
  const nr = document.querySelector('#kgrid .nores'); nr.hidden = n > 0; $('kq-t').textContent = kq.trim();
}
$('pane-kit').addEventListener('input', e => { if (e.target.id === 'kq') { kq = e.target.value; filterKits(); } });
$('pane-kit').addEventListener('toggle', e => { if (e.target.matches?.('.kset')) openSet = e.target.open ? kOf(e.target)?.id : (openSet === kOf(e.target)?.id ? null : openSet); }, true);
$('pane-kit').addEventListener('click', e => {
  const b = e.target.closest('[data-tsel]'); if (!b) return;
  const k = kOf(b); kitSel[k.id] = b.dataset.tsel;
  const c = b.closest('.kc'), [key, t] = kitTpls(k.id).find(([x]) => x === b.dataset.tsel);
  c.querySelector('.kpv img.hl').outerHTML = tplImg(key, t);
  c.querySelectorAll('[data-tsel]').forEach(x => x.classList.toggle('on', x === b));
});
// Thumbnail template headline brand digambar sekali (canvas → PNG)
async function paintThumbs() {
  for (const k of BK.kits) for (const [key, t] of kitTpls(k.id)) {
    if (!thumbs[key]) {
      try { thumbs[key] = (await gfxCanvas({ type: key, ...t }, 0.5)).toDataURL('image/png'); } catch { continue; }
    }
    document.querySelectorAll(`img.hl[data-tk="${key}"]`).forEach(el => { el.src = thumbs[key]; el.hidden = false; });
  }
}
const kOf = el => BK.kits.find(k => k.id === el.closest('[data-k]')?.dataset.k);
async function uploadLogos(k, files) {
  for (const f of files) {
    const fd = new FormData();
    fd.append('kit', k.id); fd.append('file', f);
    try {
      const res = await fetch('api.php?action=bk_logo_add', { method: 'POST', body: fd });
      const d = await res.json();
      if (!res.ok || d.error) throw new Error(d.error || 'Logo gagal diunggah.');
      BK = d;
    } catch (e) { toast(`${f.name}: ${e.message}`); }
  }
  renderKits();
  toast('Logo ditambahkan · aktifkan di editor: menu Preset → Setting preset');
}
$('pane-kit').addEventListener('submit', async e => {
  if (e.target.id !== 'new-kit') return;
  e.preventDefault();
  const name = $('new-name').value.trim();
  if (!name) return $('new-name').focus();
  try { BK = await bk('kit_create', { name }); renderKits(); toast(`Brand kit "${name}" dibuat`); } catch (err) { toast(err.message); }
});
$('pane-kit').addEventListener('click', async e => {
  const k = kOf(e.target);
  if (!k || !OWNER) return;
  if (e.target.closest('[data-kdel]')) {
    const n = presets.filter(p => p.kit === k.id).length;
    if (!await bcConfirm({ title: `Hapus Brand kit "${k.name}"?`, text: `Template headline & logonya hilang dari editor${n ? `, dan ${n} preset yang memakainya jadi tanpa Brand kit` : ''}. Clip yang sudah memakainya tidak berubah.`, ok: 'Hapus Brand kit' })) return;
    try { BK = await bk('kit_delete', { id: k.id }); await loadPresets(); renderKits(); toast('Brand kit dihapus'); } catch (err) { toast(err.message); }
  }
  const ld = e.target.closest('[data-ldel]');
  if (ld) {
    const l = kitLogos(k.id).find(x => x.id === ld.closest('[data-l]').dataset.l);
    if (!await bcConfirm({ title: `Hapus logo "${l.name}"?`, text: 'Logo hilang dari Setting preset di editor. Clip yang sudah memasangnya tidak berubah.', ok: 'Hapus logo' })) return;
    try { BK = await api('bk_logo_delete', { id: l.id }); renderKits(); } catch (err) { toast(err.message); }
  }
});
$('pane-kit').addEventListener('change', async e => {
  const k = kOf(e.target);
  if (!k || !OWNER) return;
  try {
    if (e.target.matches('.nm')) {
      const name = e.target.value.trim();
      if (!name || name === k.name) { e.target.value = k.name; return; }
      BK = await bk('kit_rename', { id: k.id, name }); toast('Nama Brand kit disimpan');
    } else if (e.target.matches('[data-up]')) { await uploadLogos(k, [...e.target.files]); return; }
    else if (e.target.matches('[data-pos], [data-w]')) {
      const row = e.target.closest('[data-l]');
      BK = await api('bk_logo_update', { id: row.dataset.l, pos: row.querySelector('[data-pos]').value, w: +row.querySelector('[data-w]').value / 100 });
    } else return;
    renderKits();
  } catch (err) { toast(err.message); }
});
$('pane-kit').addEventListener('input', e => { if (e.target.matches('[data-w]')) e.target.nextElementSibling.textContent = e.target.value + '%'; });
$('pane-kit').addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.matches('.nm')) e.target.blur(); });
['dragenter', 'dragover'].forEach(ev => $('pane-kit').addEventListener(ev, e => { const z = e.target.closest?.('.add-lg'); if (z) { e.preventDefault(); z.classList.add('over'); } }));
['dragleave', 'drop'].forEach(ev => $('pane-kit').addEventListener(ev, e => { const z = e.target.closest?.('.add-lg'); if (z) { e.preventDefault(); z.classList.remove('over'); } }));
$('pane-kit').addEventListener('drop', e => { const z = e.target.closest?.('.add-lg'); const k = z && kOf(z); if (k) uploadLogos(k, [...e.dataTransfer.files].filter(f => /^image\//.test(f.type))); });

/* ---------- Tab Preset ---------- */
function preview(p) {
  const S = p.edit || {}, st = S.style || {};
  return `<div class="pv">${(S.media || []).filter(m => m.file).map(m => img(m.file, m)).join('')}
    ${S.subtitles !== false && S.style ? `<span class="sb" style="top:${(st.pos ?? 0.71) * 100}%;color:${esc(st.color || '#fff')}">AB<span style="color:${esc(st.highlight || '#FFD400')}">CD</span></span>` : ''}
    ${(p.logos || []).map(l => img(l.file, { ...logoPlace(l), opacity: l.opacity }, 'lg')).join('')}</div>`;
}
function chips(S) {
  const out = [];
  if (S.subtitles !== false && S.style) out.push(`<span><i style="background:${esc(S.style.color)}"></i><i style="background:${esc(S.style.highlight)}"></i>Subtitle${S.caption === 'kinetic' ? ' kinetik' : ''}</span>`);
  (S.media || []).filter(m => m.gfx).forEach(m => out.push(`<span>${esc(GFX[m.gfx.type]?.name || 'Grafik')}</span>`));
  if (S.effects?.length) out.push('<span>Filter warna</span>');
  if (S.frame?.ratio && S.frame.ratio !== 'full') out.push(`<span>Bingkai ${esc(S.frame.ratio)}</span>`);
  if (S.music?.length) out.push(`<span>♪ ${esc(S.music[0].name || 'Musik')}</span>`);
  return out.join('');
}
function renderPresets() {
  $('n-preset').textContent = presets.length || '';
  if (!presets.length) {
    $('pane-preset').innerHTML = `<div class="card empty-box"><b>Belum ada preset</b><br>Buka editor clip, atur style (subtitle, grafik, filter, musik), lalu klik <b>+</b> di menu Preset.</div>`;
    return;
  }
  $('pane-preset').innerHTML = `<div class="bar"><p>Preset dibuat di editor (menu Preset → +). Di sini pilih Brand kit-nya, ganti nama, atau hapus.</p></div>
    <div class="list">${presets.map(p => `<div class="card pc" data-p="${p.id}">${preview(p)}
    <div class="bd">
      <div class="nm-row"><input class="nm" value="${esc(p.name)}" maxlength="60" spellcheck="false" aria-label="Nama preset" title="Klik untuk ganti nama">
        <button class="ib" data-del title="Hapus preset" aria-label="Hapus preset">${ic('trash')}</button></div>
      <div class="meta">Diperbarui ${new Date((p.updated_at || p.created_at) * 1000).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' })}</div>
      <div class="chips">${chips(p.edit || {})}</div>
      <div class="sec-t">Brand kit</div>
      <label class="kit-sel"><select class="input" data-kit aria-label="Brand kit preset ini"><option value="">Tanpa Brand kit</option>
        ${BK.kits.map(k => `<option value="${esc(k.id)}" ${p.kit === k.id ? 'selected' : ''}>${esc(k.name)}</option>`).join('')}</select></label>
      ${(p.logos || []).length ? `<div class="mini-lg">${p.logos.map(l => `<span><img src="previews/overlays/${esc(l.file)}" alt="">${esc(l.name)}</span>`).join('')}</div>`
        : `<div class="meta">${p.kit ? 'Brand kit ini belum punya logo.' : BK.kits.length ? 'Pilih Brand kit supaya logo brand bisa dipasang dari preset ini.' : 'Belum ada Brand kit.'}</div>`}
    </div></div>`).join('')}</div>`;
}
const pOf = el => presets.find(p => p.id === el.closest('[data-p]')?.dataset.p);
async function loadPresets() { try { presets = (await api('presets')).presets; } catch (e) { toast(e.message); } renderPresets(); }
$('pane-preset').addEventListener('click', async e => {
  const p = pOf(e.target);
  if (!p || !e.target.closest('[data-del]')) return;
  if (!await bcConfirm({ title: `Hapus preset "${p.name}"?`, text: 'Preset hilang dari editor. Clip yang sudah memakai preset ini tidak berubah. Brand kit-nya tetap ada.', ok: 'Hapus preset' })) return;
  try { presets = (await api('preset_delete', { id: p.id })).presets; renderPresets(); renderKits(); toast('Preset dihapus'); } catch (err) { toast(err.message); }
});
$('pane-preset').addEventListener('change', async e => {
  const p = pOf(e.target);
  if (!p) return;
  try {
    if (e.target.matches('.nm')) {
      const name = e.target.value.trim();
      if (!name || name === p.name) { e.target.value = p.name; return; }
      presets = (await api('preset_rename', { id: p.id, name })).presets; toast('Nama preset disimpan');
    } else if (e.target.matches('[data-kit]')) {
      presets = (await api('preset_kit', { id: p.id, kit: e.target.value })).presets; toast(e.target.value ? 'Brand kit preset disimpan' : 'Brand kit dilepas dari preset');
    } else return;
    renderPresets(); renderKits();
  } catch (err) { toast(err.message); }
});
$('pane-preset').addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.matches('.nm')) e.target.blur(); });

/* ---------- Tab ---------- */
function setTab(t) {
  tab = t === 'preset' ? 'preset' : 'kit';
  document.querySelectorAll('#tabs .tab').forEach(b => { b.classList.toggle('on', b.dataset.tab === tab); b.setAttribute('aria-selected', b.dataset.tab === tab); });
  $('pane-kit').hidden = tab !== 'kit';
  $('pane-preset').hidden = tab !== 'preset';
  try { localStorage.setItem('bk-tab', tab); } catch {}
}
$('tabs').addEventListener('click', e => { const b = e.target.closest('[data-tab]'); if (b) setTab(b.dataset.tab); });
setTab(new URLSearchParams(location.search).get('tab') || (() => { try { return localStorage.getItem('bk-tab'); } catch { return null; } })() || 'kit');
renderKits();
loadPresets().then(renderKits);
</script>
</body>
</html>
