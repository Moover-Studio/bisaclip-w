<?php
// Brand kit preset: daftar preset yang dibuat di editor (menu Preset → +). Di sini preset bisa diganti nama, dihapus,
// dan diberi logo (diunggah per preset). Logo diaktifkan per clip di editor (menu Preset → Setting preset).
// Template headline khas brand dibuat langsung sebagai template grafik (assets/gfx.js), bukan dari halaman ini.
// API: api.php?action=presets / preset_rename / preset_delete / preset_logo_add / preset_logo_update / preset_logo_delete.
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
<title>Brand kit preset · BisaClip</title>
<link rel="stylesheet" href="assets/app.css?v=<?= filemtime(__DIR__ . '/assets/app.css') ?>">
<style>
  .wrap.mid { max-width: 1100px; }
  .head { display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; padding: 18px 20px;
    background: linear-gradient(120deg, rgba(0, 88, 211, .14), transparent 55%), var(--surface); }
  .head h1 { font-size: 20px; margin: 0 0 4px; }
  .head p { margin: 0; font-size: 13px; color: var(--muted); }
  .eyebrow { font-size: 11.5px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; margin-bottom: 4px; }
  .list { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 500px), 1fr)); gap: 16px; margin-top: 18px; }
  .pc { display: grid; grid-template-columns: 150px minmax(0, 1fr); gap: 18px; padding: 16px; }
  /* Mini layar 9:16: grafik & media preset, contoh subtitle, logo preset (garis putus-putus) */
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
  .nm:hover { border-color: var(--border); }
  .nm:focus { outline: none; border-color: var(--accent); background: var(--surface-2); }
  .ib { flex: none; width: 32px; height: 32px; display: grid; place-items: center; border: 0; border-radius: 9px; background: none; color: var(--muted); cursor: pointer; }
  .ib:hover { background: rgba(229, 72, 77, .14); color: #f87171; }
  .ib .i { width: 16px; height: 16px; }
  .meta { font-size: 12px; color: var(--muted); }
  .chips { display: flex; gap: 5px; flex-wrap: wrap; }
  .chips span { display: inline-flex; align-items: center; gap: 4px; padding: 2px 8px; border-radius: 999px; background: var(--surface-2); font-size: 11.5px; color: var(--text-2); }
  .chips i { width: 9px; height: 9px; border-radius: 50%; }
  .sec-t { display: flex; align-items: center; justify-content: space-between; margin-top: 4px; font-size: 11.5px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--muted); }
  .logos { display: flex; flex-direction: column; gap: 8px; }
  .lg-row { display: grid; grid-template-columns: 44px minmax(0, 1fr) auto; gap: 10px; align-items: center; padding: 8px; border-radius: 12px; background: var(--surface-2); }
  .lg-th { width: 44px; height: 44px; border-radius: 9px; display: grid; place-items: center; padding: 4px;
    background: repeating-conic-gradient(#2a2d33 0 25%, #1f2227 0 50%) 50% / 10px 10px; }
  .lg-th img { max-width: 100%; max-height: 100%; object-fit: contain; }
  .lg-c { min-width: 0; display: flex; flex-direction: column; gap: 6px; }
  .lg-c b { font-size: 12.5px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .lg-ctl { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
  .lg-ctl select { height: 30px; padding: 0 34px 0 10px; background-position: right 11px center; font-size: 12px; width: auto; }
  .lg-ctl input[type=range] { width: 110px; }
  .lg-ctl output { font-size: 11.5px; color: var(--muted); min-width: 34px; }
  .add-lg { display: flex; align-items: center; justify-content: center; gap: 6px; height: 38px; border: 1.5px dashed var(--border-strong); border-radius: 12px;
    color: var(--muted); font-size: 12.5px; font-weight: 600; cursor: pointer; transition: border-color .15s, color .15s; }
  .add-lg:hover, .add-lg.over { border-color: var(--accent); color: var(--accent-fg); }
  .add-lg .i { width: 15px; height: 15px; }
  .empty-box { margin-top: 18px; padding: 40px 20px; text-align: center; color: var(--muted); font-size: 13.5px; line-height: 1.6; }
  .empty-box b { color: var(--text); }
  @media (max-width: 560px) { .pc { grid-template-columns: 96px minmax(0, 1fr); gap: 12px; padding: 12px; } .pv { width: 96px; } .logos, .sec-t { grid-column: 1 / -1; }
    .lg-ctl input[type=range] { width: 90px; } }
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
      <div class="eyebrow"><span class="grad-text">Brand kit</span></div>
      <h1>Brand kit preset</h1>
      <p>Preset dibuat di editor (menu Preset → +). Di sini tambahkan logo, ganti nama, atau hapus.</p>
    </div>
  </div>
  <div id="list" class="list"></div>
</div>

<script src="assets/common.js?v=<?= filemtime(__DIR__ . '/assets/common.js') ?>"></script>
<?= brandkit_script() ?>
<script src="assets/gfx.js?v=<?= filemtime(__DIR__ . '/assets/gfx.js') ?>"></script>
<script>
let presets = [];
// Posisi logo preset di layar 1080x1920 (pusat x, y & lebar dalam pecahan layar) — sama dengan presetLogoPlace() di editor
const LOGO_POS = [['tl', 'Kiri atas'], ['tc', 'Tengah atas'], ['tr', 'Kanan atas'], ['bl', 'Kiri bawah'], ['bc', 'Tengah bawah'], ['br', 'Kanan bawah']];
function logoPlace(l) {
  const w = l.w || 0.22, hf = w * 1080 / (l.ar || 1) / 1920, mx = 0.05, my = 0.035;
  const x = l.pos?.[1] === 'l' ? mx + w / 2 : l.pos?.[1] === 'c' ? 0.5 : 1 - mx - w / 2;
  const y = l.pos?.[0] === 'b' ? 1 - my - hf / 2 : my + hf / 2;
  return { x: Math.round(x * 1e4) / 1e4, y: Math.round(y * 1e4) / 1e4, w };
}
const FONT_NAMES = {};
function preview(p) {
  const S = p.edit || {}, img = (src, m, cls = '') => `<img class="${cls}" src="previews/overlays/${esc(src)}" alt="" style="left:${m.x * 100}%;top:${m.y * 100}%;width:${m.w * 100}%;opacity:${(m.opacity ?? 100) / 100}">`;
  const st = S.style || {};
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
function render() {
  if (!presets.length) {
    $('list').outerHTML = `<div class="card empty-box" id="list"><b>Belum ada preset</b><br>Buka editor clip, atur style (subtitle, grafik, filter, musik), lalu klik <b>+</b> di menu Preset.</div>`;
    return;
  }
  $('list').innerHTML = presets.map(p => `<div class="card pc" data-p="${p.id}">${preview(p)}
    <div class="bd">
      <div class="nm-row"><input class="nm" value="${esc(p.name)}" maxlength="60" spellcheck="false" aria-label="Nama preset" title="Klik untuk ganti nama">
        <button class="ib" data-del title="Hapus preset" aria-label="Hapus preset">${ic('trash')}</button></div>
      <div class="meta">Diperbarui ${new Date((p.updated_at || p.created_at) * 1000).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' })}</div>
      <div class="chips">${chips(p.edit || {})}</div>
      <div class="sec-t">Logo<span>${(p.logos || []).length || ''}</span></div>
      <div class="logos">${(p.logos || []).map(l => `<div class="lg-row" data-l="${l.id}">
          <span class="lg-th"><img src="previews/overlays/${esc(l.file)}" alt=""></span>
          <div class="lg-c"><b title="${esc(l.name)}">${esc(l.name)}</b>
            <div class="lg-ctl"><select class="input" data-pos aria-label="Posisi logo">${LOGO_POS.map(([k, n]) => `<option value="${k}" ${l.pos === k ? 'selected' : ''}>${n}</option>`).join('')}</select>
              <input type="range" data-w min="5" max="60" step="1" value="${Math.round((l.w || 0.22) * 100)}" aria-label="Ukuran logo"><output>${Math.round((l.w || 0.22) * 100)}%</output></div></div>
          <button class="ib" data-ldel title="Hapus logo" aria-label="Hapus logo">${ic('trash')}</button></div>`).join('')}
        <label class="add-lg">${ic('upload')} Unggah logo<input type="file" data-up accept="image/png,image/jpeg,image/webp" multiple hidden></label></div>
    </div></div>`).join('');
}
const load = async () => { try { presets = (await api('presets')).presets; render(); } catch (e) { toast(e.message); } };
const pOf = el => presets.find(p => p.id === el.closest('[data-p]')?.dataset.p);
async function upload(p, files) {
  for (const f of files) {
    const fd = new FormData();
    fd.append('id', p.id); fd.append('file', f);
    try {
      const res = await fetch('api.php?action=preset_logo_add', { method: 'POST', body: fd });
      const d = await res.json();
      if (!res.ok || d.error) throw new Error(d.error || 'Logo gagal diunggah.');
      presets = d.presets;
    } catch (e) { toast(`${f.name}: ${e.message}`); }
  }
  render();
  toast('Logo ditambahkan · aktifkan di editor: menu Preset → Setting preset');
}
$('list').addEventListener('click', async e => {
  const p = pOf(e.target);
  if (!p) return;
  if (e.target.closest('[data-del]')) {
    if (!await bcConfirm({ title: `Hapus preset "${p.name}"?`, text: `Preset${(p.logos || []).length ? ` & ${p.logos.length} logonya` : ''} hilang dari editor. Clip yang sudah memakai preset ini tidak berubah.`, ok: 'Hapus preset' })) return;
    try { presets = (await api('preset_delete', { id: p.id })).presets; render(); toast('Preset dihapus'); } catch (err) { toast(err.message); }
  }
  const ld = e.target.closest('[data-ldel]');
  if (ld) {
    const l = p.logos.find(x => x.id === ld.closest('[data-l]').dataset.l);
    if (!await bcConfirm({ title: `Hapus logo "${l.name}"?`, text: 'Logo hilang dari Setting preset di editor. Clip yang sudah memasangnya tidak berubah.', ok: 'Hapus logo' })) return;
    try { presets = (await api('preset_logo_delete', { id: p.id, logo: l.id })).presets; render(); } catch (err) { toast(err.message); }
  }
});
$('list').addEventListener('change', async e => {
  const p = pOf(e.target);
  if (!p) return;
  try {
    if (e.target.matches('.nm')) {
      const name = e.target.value.trim();
      if (!name || name === p.name) { e.target.value = p.name; return; }
      presets = (await api('preset_rename', { id: p.id, name })).presets; toast('Nama preset disimpan');
    } else if (e.target.matches('[data-up]')) { await upload(p, [...e.target.files]); return; }
    else if (e.target.matches('[data-pos], [data-w]')) {
      const row = e.target.closest('[data-l]');
      presets = (await api('preset_logo_update', { id: p.id, logo: row.dataset.l, pos: row.querySelector('[data-pos]').value, w: +row.querySelector('[data-w]').value / 100 })).presets;
    }
    render();
  } catch (err) { toast(err.message); }
});
// Geser slider ukuran: angka & pratinjau ikut langsung (disimpan saat dilepas)
$('list').addEventListener('input', e => {
  if (!e.target.matches('[data-w]')) return;
  e.target.nextElementSibling.textContent = e.target.value + '%';
});
$('list').addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.matches('.nm')) e.target.blur(); });
// Seret file logo ke kotak Unggah logo
['dragenter', 'dragover'].forEach(ev => $('list').addEventListener(ev, e => { const z = e.target.closest?.('.add-lg'); if (z) { e.preventDefault(); z.classList.add('over'); } }));
['dragleave', 'drop'].forEach(ev => $('list').addEventListener(ev, e => { const z = e.target.closest?.('.add-lg'); if (z) { e.preventDefault(); z.classList.remove('over'); } }));
$('list').addEventListener('drop', e => { const z = e.target.closest?.('.add-lg'); const p = z && pOf(z); if (p) upload(p, [...e.dataTransfer.files].filter(f => /^image\//.test(f.type))); });
load();
</script>
</body>
</html>
