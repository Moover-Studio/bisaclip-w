<?php
// Cari bahan: profil akun clip (gaya + channel referensi) → AI mencari channel / podcast sejenis lewat Google, BisaClip mengambil
// video terbarunya dari YouTube, AI memilih yang cocok. User memilih beberapa video lalu "Lanjut clip" → modal atur clip di beranda.
// API: bahan_* di api.php, mesin: bahan_lib.php.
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
<title>Cari bahan · BisaClip</title>
<link rel="stylesheet" href="assets/app.css?v=<?= filemtime(__DIR__ . '/assets/app.css') ?>">
<style>
  .wrap.bh { max-width: 1120px; padding-bottom: 110px; }
  .nhead { display: flex; align-items: flex-end; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin: 6px 2px 20px; }
  .eyebrow { font-size: 11.5px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: #7cc4ff; }
  .nhead h1 { margin: 6px 0 6px; font-size: 26px; letter-spacing: -.015em; }
  .nhead p { margin: 0; max-width: 580px; font-size: 13px; line-height: 1.5; color: var(--muted); }

  /* Profil */
  /* Pemilih profil */
  .profs { display: flex; align-items: center; gap: 10px; margin-bottom: 14px; flex-wrap: wrap; }
  .ptabs { display: flex; gap: 4px; padding: 4px; border-radius: 14px; background: var(--surface); border: 1px solid var(--border); overflow-x: auto; max-width: 100%; scrollbar-width: none; }
  .pt { display: flex; align-items: center; gap: 10px; padding: 7px 14px 7px 8px; border: 1px solid transparent; border-radius: 10px; background: none; color: var(--text-2);
    font: inherit; text-align: left; cursor: pointer; white-space: nowrap; transition: background .15s, border-color .15s, color .15s; }
  .pt:hover { background: var(--surface-2); color: var(--text); }
  .pt.on { background: var(--surface-3); border-color: var(--border-strong); color: var(--text); box-shadow: 0 1px 0 rgba(255, 255, 255, .04) inset, 0 4px 14px rgba(0, 0, 0, .25); }
  .pt b { display: block; font-size: 13px; font-weight: 650; line-height: 1.2; }
  .pt small { display: block; margin-top: 1px; font-size: 11px; color: var(--muted); }
  .av { flex: none; display: grid; place-items: center; width: 30px; height: 30px; border-radius: 9px; font-size: 13px; font-weight: 750; color: #fff;
    background: linear-gradient(135deg, hsl(var(--h) 70% 58%), hsl(calc(var(--h) + 40) 70% 44%)); box-shadow: 0 0 0 1px rgba(255, 255, 255, .1) inset; }
  .av.lg { width: 44px; height: 44px; border-radius: 12px; font-size: 18px; }
  .pt:not(.on) .av { opacity: .75; }
  .pt-add { display: inline-flex; align-items: center; gap: 7px; height: 40px; padding: 0 14px; border-radius: 12px; border: 1px dashed var(--border-strong); background: none;
    color: var(--text-2); font: inherit; font-size: 13px; font-weight: 600; cursor: pointer; }
  .pt-add:hover { border-color: #5B9BFF; color: #fff; background: var(--accent-soft); }
  .pt-add .i { width: 14px; height: 14px; }

  /* Kartu profil aktif */
  .pcard { padding: 0; margin-bottom: 16px; overflow: hidden; }
  .ph { display: flex; align-items: flex-start; gap: 14px; padding: 16px 18px; }
  .ph .grow { flex: 1; min-width: 0; }
  .ph h2 { margin: 2px 0 3px; font-size: 16px; }
  .ph .desc { margin: 0; font-size: 13px; line-height: 1.5; color: var(--text-2); display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
  .pact { display: flex; gap: 6px; flex: none; }
  .pspec { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)) minmax(0, 1.6fr); border-top: 1px solid var(--border); background: rgba(255, 255, 255, .015); }
  .pspec > div { display: flex; align-items: center; gap: 10px; padding: 12px 16px; min-width: 0; }
  .pspec > div + div { border-left: 1px solid var(--border); }
  .pspec .ico { flex: none; display: grid; place-items: center; width: 28px; height: 28px; border-radius: 8px; background: var(--surface-2); color: #8fb8ff; }
  .pspec .ico .i, .pspec .ico .pfi { width: 14px; height: 14px; }
  .pspec small { display: block; font-size: 10.5px; font-weight: 600; letter-spacing: .04em; text-transform: uppercase; color: var(--muted); }
  .pspec b { display: block; margin-top: 1px; font-size: 13px; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .pspec .refs { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 3px; }
  .tag { display: inline-flex; align-items: center; gap: 5px; padding: 3px 9px; border-radius: 999px; background: var(--surface-2); border: 1px solid var(--border); font-size: 11.5px; color: var(--text-2); }
  .tag.ref { color: #9cc3ff; border-color: rgba(91, 155, 255, .35); }
  .tag.kw { color: #f0c36b; border-color: rgba(240, 195, 107, .35); }
  @media (max-width: 900px) { .pspec { grid-template-columns: repeat(2, minmax(0, 1fr)); } .pspec > div:nth-child(odd) { border-left: 0; } .pspec > div { border-top: 1px solid var(--border); } .pspec > div:last-child { grid-column: 1 / -1; } }

  /* Form profil */
  .pform { display: grid; gap: 14px; }
  .pform h2 { margin: 0; font-size: 17px; }
  .fl { display: grid; gap: 6px; }
  .fl > span { font-size: 12.5px; font-weight: 600; color: var(--text-2); }
  .fl > span em { font-style: normal; font-weight: 400; color: var(--muted); }
  .fl textarea { min-height: 74px; resize: vertical; line-height: 1.45; font: inherit; font-size: 13.5px; }
  .frow { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
  .frow .wide { grid-column: 1 / -1; }
  .seg.full button { white-space: nowrap; }
  .tags-in { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; padding: 7px 8px; border-radius: var(--radius-sm); border: 1px solid var(--border); background: var(--surface-2); }
  .tags-in:focus-within { border-color: var(--accent); box-shadow: var(--ring); }
  .tags-in input { flex: 1; min-width: 160px; border: 0; background: none; color: var(--text); font: inherit; font-size: 13.5px; outline: none; padding: 4px; }
  .tags-in .tag button { border: 0; background: none; color: var(--muted); cursor: pointer; padding: 0; display: grid; }
  .tags-in .tag button:hover { color: var(--text); }
  .tags-in .tag .i { width: 11px; height: 11px; }
  .seg.full { display: flex; }
  .seg.full button { flex: 1; }
  .seg button.on { background: var(--surface-3); color: var(--text); }
.fact { display: flex; justify-content: flex-end; gap: 8px; padding-top: 4px; }

  /* Modal profil */
  .pm { position: fixed; inset: 0; z-index: 80; display: grid; place-items: center; padding: 16px; background: rgba(4, 6, 10, .62); backdrop-filter: blur(5px); animation: pmf .15s ease; }
  .pm[hidden] { display: none; }
  .pm-box { width: min(520px, 100%); max-height: calc(100vh - 40px); display: flex; flex-direction: column; background: var(--surface); border: 1px solid var(--border-strong, var(--border));
    border-radius: 16px; box-shadow: 0 30px 80px rgba(0, 0, 0, .55); animation: pmu .18s ease; overflow: hidden; }
  .pm-h { display: flex; align-items: center; gap: 12px; padding: 16px 18px; border-bottom: 1px solid var(--border); }
  .pm-h .av { width: 34px; height: 34px; border-radius: 10px; }
  .pm-h h2 { margin: 0; font-size: 15px; flex: 1; }
  .pm-h small { display: block; margin-top: 2px; font-size: 12px; font-weight: 400; color: var(--muted); }
  .pm-x { width: 30px; height: 30px; display: grid; place-items: center; border-radius: 8px; border: 0; background: none; color: var(--muted); cursor: pointer; }
  .pm-x:hover { color: var(--text); background: var(--surface-2); }
  .pm-x .i { width: 15px; height: 15px; }
  .pm .pform { display: flex; flex-direction: column; gap: 0; min-height: 0; }
  .pm-body { display: grid; gap: 14px; padding: 16px 18px 18px; overflow: auto; }
  .pm .fl > span { font-size: 12px; }
  .pm .fl > span em { display: block; margin-top: 1px; font-size: 11.5px; }
  .pm .input { padding: 9px 12px; font-size: 13px; border-radius: 9px; }
  .pm select.input { padding: 8px 34px 8px 11px; }
  .pm .fl textarea { min-height: 64px; font-size: 13px; }
  .pm .fl textarea.ex-in { min-height: 58px; font-size: 12px; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; white-space: pre; overflow-x: auto; }
  .refs .tag .i { width: 11px; height: 11px; vertical-align: -1px; }
  .pm .tags-in { padding: 5px 6px; border-radius: 9px; }
  .pm .tags-in input { font-size: 13px; padding: 3px 4px; }
  .pm .fsec { display: flex; align-items: center; gap: 10px; font-size: 11px; font-weight: 700; letter-spacing: .07em; text-transform: uppercase; color: var(--muted); margin-top: 2px; }
  .pm .fsec::after { content: ""; flex: 1; height: 1px; background: var(--border); }
  .pm .fgrid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
  .pm .fhint { margin: -4px 0 0; font-size: 11.5px; color: var(--muted); line-height: 1.45; }
  .pm .fact { display: flex; justify-content: flex-end; gap: 8px; padding: 12px 18px; border-top: 1px solid var(--border); background: rgba(255, 255, 255, .015); }
  @keyframes pmf { from { opacity: 0; } }
  @keyframes pmu { from { opacity: 0; transform: translateY(8px) scale(.985); } }
  .seg.wrap2 { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 2px; border-radius: 12px; }
  .seg.wrap2 button { border-radius: 9px; }
  .pempty { padding: 26px; text-align: center; }
  .pempty b { display: block; font-size: 15px; margin-bottom: 4px; }
  .pempty p { margin: 0 0 14px; color: var(--muted); font-size: 13px; }

  /* Toolbar hasil */
  .bar { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin: 4px 0 12px; }
  .bar .grow { flex: 1; }
  .bar .cnt { font-size: 13px; color: var(--muted); }
  .bar .cnt b { color: var(--text); }

  /* Channel dipantau */
  .chs { margin-bottom: 16px; }
  .chs summary { cursor: pointer; list-style: none; display: inline-flex; align-items: center; gap: 6px; font-size: 12.5px; font-weight: 600; color: var(--text-2); }
  .chs summary::-webkit-details-marker { display: none; }
  .chs summary .i { width: 13px; height: 13px; transition: transform .2s; }
  .chs[open] summary .i { transform: rotate(180deg); }
  .chlist { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 10px; }
  .chlist .tag { padding-right: 4px; }
  .chlist .tag a { color: inherit; text-decoration: none; }
  .chlist .tag a:hover { color: var(--text); }
  .chlist .tag button { border: 0; background: none; color: var(--muted); cursor: pointer; padding: 2px 4px; display: grid; border-radius: 6px; }
  .chlist .tag button:hover { color: var(--err); background: rgba(255, 107, 107, .1); }
  .chlist .tag .i { width: 11px; height: 11px; }
  .chlist .tag.blk { opacity: .6; text-decoration: line-through; }
  .chlist .sub { width: 100%; font-size: 11.5px; color: var(--muted); margin-top: 4px; }

  /* Kartu video */
  .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 14px; }
  .vc { position: relative; display: flex; flex-direction: column; border: 1px solid var(--border); border-radius: 14px; background: var(--surface); overflow: hidden;
    cursor: pointer; transition: border-color .15s, transform .15s; }
  .vc:hover { border-color: var(--border-strong); }
  .vc.on { border-color: #5B9BFF; box-shadow: 0 0 0 1px #5B9BFF inset; }
  .vc .th { position: relative; aspect-ratio: 16 / 9; background: var(--surface-2); }
  .vc .th img { width: 100%; height: 100%; object-fit: cover; display: block; }
  .vc .dur { position: absolute; right: 8px; bottom: 8px; padding: 2px 6px; border-radius: 6px; background: rgba(0, 0, 0, .78); font-size: 11.5px; font-weight: 600; }
  .vc .ck { position: absolute; left: 8px; top: 8px; width: 24px; height: 24px; border-radius: 7px; display: grid; place-items: center;
    background: rgba(0, 0, 0, .55); border: 1.5px solid rgba(255, 255, 255, .7); color: transparent; }
  .vc .ck .i { width: 14px; height: 14px; stroke-width: 3; }
  .vc.on .ck { background: #3d8bff; border-color: #3d8bff; color: #fff; }
  .vc .badges { position: absolute; right: 8px; top: 8px; display: flex; gap: 4px; }
  .bd { padding: 2px 7px; border-radius: 6px; font-size: 10.5px; font-weight: 700; letter-spacing: .02em; background: rgba(0, 0, 0, .72); color: #fff; }
  .bd.new { background: #3d8bff; }
  .bd.sh { background: #ff3d5a; color: #fff; }
  .pm .fgrid .wide2 { grid-column: 1 / -1; }
  .pm select.input:disabled { opacity: .45; cursor: not-allowed; }
  .bd.used { background: rgba(60, 207, 127, .9); color: #062; }
  .vc .bd-score { position: absolute; left: 8px; bottom: 8px; }
  .vc .bd-score.hi { background: rgba(60, 207, 127, .92); color: #04220f; }
  .vc .bd-score.mid { background: rgba(242, 177, 74, .92); color: #2a1800; }
  .vc .bd-score.lo { background: rgba(255, 255, 255, .85); color: #222; }
  .vc .body { display: grid; gap: 6px; padding: 11px 12px 10px; flex: 1; }
  .vc .t { font-size: 13.5px; font-weight: 600; line-height: 1.35; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
  .vc .m { font-size: 12px; color: var(--muted); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .vc .m b { color: var(--text-2); font-weight: 600; }
  .vc .m.up { display: flex; align-items: center; gap: 5px; margin-top: -2px; }
  .vc .m.up .i { width: 12px; height: 12px; flex: none; }
  .vc .why { font-size: 12.5px; line-height: 1.45; color: var(--text-2); }
  .vc .acts { display: flex; gap: 2px; padding: 0 6px 6px; margin-top: auto; }
  .vc .acts .btn { color: var(--muted); }
  .vc .acts .btn:hover { color: var(--text); }
  .vc .acts .sp { flex: 1; }

  /* Status pencarian */
  .load { display: flex; align-items: center; gap: 14px; padding: 18px; margin-bottom: 14px; }
  .load .spin { width: 18px; height: 18px; color: #5B9BFF; }
  .load b { display: block; font-size: 14px; }
  .load small { color: var(--muted); font-size: 12.5px; }
  .empty .btn { margin-top: 14px; }

  /* Bar pilihan */
  .selbar { position: fixed; left: 50%; bottom: 20px; transform: translateX(-50%); z-index: 50; display: flex; align-items: center; gap: 12px;
    padding: 10px 10px 10px 18px; border-radius: 999px; background: #1a1d21; border: 1px solid var(--border-strong);
    box-shadow: 0 18px 40px -12px rgba(0, 0, 0, .8); }
  .selbar b { font-size: 14px; }
  .selbar .thumbs { display: flex; }
  .selbar .thumbs img { width: 40px; height: 24px; object-fit: cover; border-radius: 5px; border: 2px solid #1a1d21; margin-left: -8px; }
  .selbar .thumbs img:first-child { margin-left: 0; }
  @media (max-width: 720px) { .frow { grid-template-columns: 1fr; } }
  .reup-h { margin: 12px 0 8px; font-size: 12px; color: var(--muted); }
  .reup-h svg { width: 12px; height: 12px; vertical-align: -2px; }
</style>
</head>
<body>
<div class="wrap bh">
  <header class="topbar">
    <a class="back" href="index.php" title="Kembali" aria-label="Kembali"><?= icon('arrow-left') ?></a>
    <a class="brand" href="index.php"><img src="assets/logo-96.png" alt=""><span><b>Bisa</b>Clip</span></a>
  </header>

  <div class="nhead">
    <div>
      <div class="eyebrow">Cari bahan</div>
      <h1>Bahan video untuk akun clip</h1>
      <p>Tulis gaya akunmu. AI mencari channel sejenis, lalu memilih video YouTube yang cocok dipotong jadi clip.</p>
    </div>
  </div>

  <div class="profs" id="profs"></div>
  <div id="pbox"></div>
  <div id="main"></div>
  <div class="pm" id="pmodal" hidden><div class="pm-box" role="dialog" aria-modal="true" aria-labelledby="pm-title" id="pm-body"></div></div>
</div>

<div class="selbar" id="selbar" hidden>
  <div class="thumbs" id="sel-thumbs"></div>
  <b id="sel-n"></b>
  <button class="btn sm ghost" id="sel-clear">Batal</button>
  <button class="btn primary" id="sel-go"><?= icon('scissors') ?> Lanjut clip</button>
</div>

<script src="assets/common.js?v=<?= filemtime(__DIR__ . '/assets/common.js') ?>"></script>
<script>
const LANGS = [['en', 'Inggris'], ['id', 'Indonesia'], ['any', 'Semua']];
const DURS = [[10, '10 mnt+'], [20, '20 mnt+'], [30, '30 mnt+'], [40, '40 mnt+'], [60, '1 jam+']];
const AGES = [[1, '1 hari'], [2, '2 hari'], [3, '3 hari'], [7, '1 minggu'], [14, '2 minggu'], [30, '1 bulan'], [90, '3 bulan'], [180, '6 bulan'], [365, '1 tahun'], [0, 'Semua']];
const BH_SRCS = [['asli', 'Channel asli saja'], ['clipper', 'Boleh channel clipper']];
const srcNote = s => s === 'clipper'
  ? 'Channel clipper / fan ikut dicari, sekecil apa pun channelnya, asal videonya memenuhi batas views. Video AI voice-over & slideshow tetap dibuang.'
  : 'Hanya channel resmi acara / tokohnya. Channel reupload dan channel kecil di bawah batas subscriber dilewati. Channel referensimu selalu dipakai.';
const BH_FMTS = [['long', 'Video panjang'], ['shorts', 'Shorts saja'], ['any', 'Panjang + Shorts']];
const durTxt = p => (p.format || 'long') === 'shorts' ? ((p.kind && p.kind !== 'any') ? 'Shorts · ' + { core: 'core edit', moment: 'momen', top: 'Top 5' }[p.kind] : 'Shorts') : (p.min_dur >= 60 ? '1 jam+' : p.min_dur + ' mnt+') + ((p.format || 'long') === 'any' ? ' + Shorts' : '');
const KINDS = [['any', 'Semua jenis'], ['core', 'Edit "[tokoh] core"'], ['moment', 'Momen tunggal'], ['top', 'Top 5 / kompilasi']];
const VIEWS = [[0, 'Semua'], [1000, '1 rb+'], [10000, '10 rb+'], [50000, '50 rb+'], [100000, '100 rb+'], [500000, '500 rb+'], [1000000, '1 jt+']];
const SUBS = [[0, 'Semua'], [1000, '1 rb+'], [10000, '10 rb+'], [100000, '100 rb+'], [300000, '300 rb+'], [500000, '500 rb+'], [750000, '750 rb+'], [1000000, '1 jt+']];
const fmtSubs = n => n == null || n < 0 ? '' : (n >= 1e6 ? (n / 1e6).toFixed(n >= 1e7 ? 0 : 1).replace('.', ',') + ' jt' : n >= 1e3 ? Math.round(n / 1e3) + ' rb' : n) + ' subscriber';
const S = { profiles: [], id: '', view: null, edit: null, busy: false, sel: new Map(), filter: 'all', lastSeen: 0 };

const fmtViews = n => !n ? '' : n >= 1e6 ? (n / 1e6).toFixed(n >= 1e7 ? 0 : 1).replace('.', ',') + ' jt views' : n >= 1e3 ? Math.round(n / 1e3) + ' rb views' : n + ' views';
// Umur relatif: "hari ini", "1 hari yang lalu", "2 minggu yang lalu", … (tanggal dari YouTube bersifat perkiraan)
const fmtAge = ts => {
  if (!ts) return '';
  const d = Math.floor((Date.now() / 1000 - ts) / 86400);
  const n = d < 1 ? 0 : d < 7 ? [d, 'hari'] : d < 30 ? [Math.floor(d / 7), 'minggu'] : d < 365 ? [Math.floor(d / 30), 'bulan'] : [Math.floor(d / 365), 'tahun'];
  return n ? `${n[0]} ${n[1]} yang lalu` : 'hari ini';
};
const fmtDay = ts => ts ? new Date(ts * 1000).toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' }) : '';
const prof = () => S.profiles.find(p => p.id === S.id);
// Warna avatar per urutan profil (sudut emas → tiap profil jelas beda warnanya)
const hue = id => { const i = S.profiles.findIndex(p => p.id === id); return ((i < 0 ? S.profiles.length : i) * 137 + 215) % 360; };
const avatar = (p, cls = '') => `<span class="av ${cls}" style="--h:${hue(p.id)}">${esc((String(p.name || '?').trim()[0] || '?').toUpperCase())}</span>`;
const profSub = p => `${Object.fromEntries(LANGS)[p.lang] || ''} · ${durTxt(p)} · ${p.max_age ? '≤ ' + Object.fromEntries(AGES)[p.max_age] : 'semua umur'}`;

async function load(id = S.id) {
  try {
    const d = await api('bahan_list', { id });
    S.profiles = d.profiles || [];
    S.id = d.id || '';
    S.view = S.id ? d : null;
    S.lastSeen = +store.get('bahan-seen-' + S.id) || 0;
    render();
    if (!S.profiles.length && !S.edit) openForm({});
  } catch (e) { toast(e.message); }
}

function render() {
  renderProfs();
  renderPBox();
  renderMain();
  renderSel();
}

function renderProfs() {
  $('profs').innerHTML = (S.profiles.length ? `<div class="ptabs" role="tablist">${S.profiles.map(p => `<button class="pt ${p.id === S.id ? 'on' : ''}" role="tab" aria-selected="${p.id === S.id}" data-p="${p.id}">
      ${avatar(p)}<span><b>${esc(p.name)}</b><small>${esc(profSub(p))}</small></span></button>`).join('')}</div>` : '')
    + `<button class="pt-add" data-new>${ic('plus')} Profil baru</button>`;
}

function renderPBox() {
  const p = prof();
  if (!p) { $('pbox').innerHTML = `<div class="card pempty"><b>Belum ada profil</b><p>Buat profil untuk tiap akun clip: gaya kontennya, channel referensi, dan syarat videonya.</p>
    <button class="btn primary" data-new>${ic('plus')} Buat profil</button></div>`; return; }
  const L = Object.fromEntries(LANGS), A = Object.fromEntries(AGES), SB = Object.fromEntries(SUBS), subs = p.min_subs ?? 10000;
  const spec = (icon, k, v) => `<div><span class="ico">${ic(icon)}</span><div style="min-width:0"><small>${k}</small><b title="${esc(v)}">${esc(v)}</b></div></div>`;
  $('pbox').innerHTML = `<div class="card pcard">
    <div class="ph">${avatar(p, 'lg')}<div class="grow"><h2>${esc(p.name)}</h2>${p.desc ? `<p class="desc" title="${esc(p.desc)}">${esc(p.desc)}</p>` : ''}</div>
      <div class="pact"><button class="btn sm ghost" data-edit>${ic('pencil')} Ubah</button><button class="btn sm ghost danger" data-delp title="Hapus profil" aria-label="Hapus profil">${ic('trash')}</button></div></div>
    <div class="pspec">
      ${spec('caption', 'Bahasa', L[p.lang])}
      ${spec('film', 'Format', durTxt(p))}
      ${spec('calendar', 'Diunggah', p.max_age ? 'Maks. ' + A[p.max_age] + ' lalu' : 'Kapan saja')}
      ${p.source === 'clipper' ? spec('eye', 'Views', p.min_views ? Object.fromEntries(VIEWS)[p.min_views] : 'Semua') : spec('user', 'Subscriber', subs ? SB[subs] : 'Semua')}
      ${spec('scissors', 'Sumber', p.source === 'clipper' ? 'Asli + clipper' : 'Channel asli')}
      <div><span class="ico">${pfIcon('youtube')}</span><div style="min-width:0"><small>Referensi</small>
        ${p.refs.length || (p.examples || []).length || (p.keywords || []).length ? `<div class="refs">${(p.keywords || []).map(r => `<span class="tag kw">${esc(r)}</span>`).join('')}${p.refs.map(r => `<span class="tag ref">${esc(r)}</span>`).join('')}${(p.examples || []).length ? `<span class="tag ref">${ic('play')} ${p.examples.length} contoh video</span>` : ''}</div>` : '<b style="color:var(--muted)">Belum ada</b>'}</div></div>
    </div></div>`;
}

function segHtml(name, opts, cur, wrap = false) {
  return `<div class="seg full${wrap ? ' wrap2' : ''}" data-seg="${name}">${opts.map(([v, l]) => `<button type="button" data-v="${v}" class="${String(v) === String(cur) ? 'on' : ''}">${l}</button>`).join('')}</div>`;
}

function openForm(p) {
  S.srcTouched = false;
  S.edit = JSON.parse(JSON.stringify(p || {}));
  renderForm();
  $('pmodal').hidden = false;
  document.body.style.overflow = 'hidden';
  setTimeout(() => $('pform')?.name.focus(), 30);
}
function closeForm() {
  S.edit = null;
  $('pmodal').hidden = true;
  document.body.style.overflow = '';
}

function renderForm() {
  const e = S.edit;
  e.refs = e.refs || [];
  e.lang = e.lang || 'en'; e.min_dur = e.min_dur || 20; e.max_age = e.max_age ?? 365; e.min_subs = e.min_subs ?? 10000; e.format = e.format || 'long'; e.source = e.source || 'asli'; e.min_views = e.min_views ?? 10000; e.examples = e.examples || []; e.keywords = e.keywords || []; e.kind = e.kind || 'any';
  const opt = (name, opts, cur) => `<select class="input" name="${name}">${opts.map(([v, l]) => `<option value="${v}"${String(v) === String(cur) ? ' selected' : ''}>${l}</option>`).join('')}</select>`;
  $('pm-body').innerHTML = `<div class="pm-h">${avatar({ id: e.id || '', name: e.name || '+' })}<h2 id="pm-title">${e.id ? 'Ubah profil' : 'Profil baru'}<small>${e.id ? 'Ubah gaya, referensi, atau bahasa → AI mencari ulang channel' : 'Satu profil untuk satu akun clip'}</small></h2>
    <button type="button" class="pm-x" data-cancel aria-label="Tutup">${ic('x')}</button></div>
    <form class="pform" id="pform"><div class="pm-body">
    <label class="fl"><span>Nama profil</span><input class="input" name="name" maxlength="60" placeholder="mis. Motivasi quote" value="${esc(e.name || '')}" autocomplete="off"></label>
    <label class="fl"><span>Gaya konten akun</span><textarea class="input" name="desc" maxlength="600" placeholder="mis. Clip motivasi gaya quote: kalimat kuat dari podcast tentang mindset, disiplin, dan makna hidup.">${esc(e.desc || '')}</textarea></label>
    <div class="fl"><span>Channel referensi <em>opsional</em></span>
      <div class="tags-in" id="refs" data-tags="refs">${e.refs.map((r, i) => `<span class="tag ref">${esc(r)}<button type="button" data-rmtag="refs:${i}" aria-label="Hapus">${ic('x')}</button></span>`).join('')}
        <input id="ref-in" data-tagin="refs" maxlength="80" placeholder="${e.refs.length ? 'Tambah…' : 'Boleh dikosongkan. mis. The Diary Of A CEO, tekan Enter'}" autocomplete="off"></div></div>
    <div class="fl"><span>Kata kunci <em>opsional · bantu AI paham maksudmu, mis. kompilasi core moment dr tirta, aloy, raditya dika</em></span>
      <div class="tags-in" id="kws" data-tags="keywords">${e.keywords.map((r, i) => `<span class="tag kw">${esc(r)}<button type="button" data-rmtag="keywords:${i}" aria-label="Hapus">${ic('x')}</button></span>`).join('')}
        <input id="kw-in" data-tagin="keywords" maxlength="80" placeholder="${e.keywords.length ? 'Tambah…' : 'Ketik kata kunci, tekan Enter'}" autocomplete="off"></div></div>
    <label class="fl"><span>Contoh video <em>opsional · paling akurat: tempel link video yang persis seperti bahan yang kamu cari, satu per baris</em></span>
      <textarea class="input ex-in" name="examples" spellcheck="false" placeholder="https://www.youtube.com/shorts/…&#10;https://www.youtube.com/watch?v=…">${esc((e.examples || []).map(id => (typeof id === 'string' && id.length === 11 ? 'https://www.youtube.com/shorts/' + id : id)).join('\n'))}</textarea></label>
    <div class="fsec">Syarat video</div>
    <div class="fgrid">
      <label class="fl"><span>Format video</span>${opt('format', BH_FMTS, e.format)}</label>
      <label class="fl"><span>Durasi minimal <em data-durnote>${e.format === 'shorts' ? 'tidak dipakai untuk Shorts' : e.format === 'any' ? 'untuk video panjang' : ''}</em></span>${opt('min_dur', DURS, e.min_dur).replace('<select', e.format === 'shorts' ? '<select disabled' : '<select')}</label>
      ${e.format !== 'long' ? `<label class="fl wide2"><span>Jenis konten <em>untuk Shorts · judul yang jelas beda jenisnya langsung dilewati</em></span>${opt('kind', KINDS, e.kind)}</label>` : ''}
      <label class="fl"><span>Bahasa</span>${opt('lang', LANGS, e.lang)}</label>
      <label class="fl"><span>Sumber channel</span>${opt('source', BH_SRCS, e.source)}</label>
      <label class="fl"><span>Diunggah paling lama</span>${opt('max_age', AGES.map(([v, l]) => [v, v ? l + ' lalu' : 'Kapan saja']), e.max_age)}</label>
      ${e.source === 'clipper'
        ? `<label class="fl"><span>Views minimal <em>per video · channel clipper boleh kecil</em></span>${opt('min_views', VIEWS.map(([v, l]) => [v, v ? l + ' views' : 'Semua video']), e.min_views)}</label>`
        : `<label class="fl"><span>Subscriber minimal</span>${opt('min_subs', SUBS.map(([v, l]) => [v, v ? l + ' subscriber' : 'Semua channel']), e.min_subs)}</label>`}
    </div>
    <p class="fhint" data-srcnote>${srcNote(e.source)}</p>
    </div>
    <div class="fact"><button type="button" class="btn ghost" data-cancel>Batal</button>
      <button type="submit" class="btn primary">${ic(e.id ? 'save' : 'search')} ${e.id ? 'Simpan' : 'Simpan & cari bahan'}</button></div>
  </form>`;
}

function renderMain() {
  const v = S.view;
  if (!v) { $('main').innerHTML = ''; return; }
  const all = v.results || [];
  const list = S.filter === 'new' ? all.filter(r => !r.clipped) : S.filter === 'used' ? all.filter(r => r.clipped) : all;
  const nUsed = all.filter(r => r.clipped).length;
  let h = '';
  if (S.busy) h += `<div class="card load"><span class="spin"></span><div><b id="ld-t">Mencari bahan…</b><small id="ld-s"></small></div></div>`;
  if (all.length) {
    h += `<div class="bar"><span class="cnt"><b>${all.length}</b> bahan${v.last ? ' · terakhir dicari ' + fmtAge(v.last) : ''}</span>
      ${nUsed ? `<div class="seg" data-filter>${[['all', 'Semua'], ['new', 'Belum dipakai'], ['used', 'Sudah di-clip']].map(([k, l]) => `<button class="${S.filter === k ? 'on' : ''}" data-f="${k}">${l}</button>`).join('')}</div>` : ''}
      <span class="grow"></span>
      <button class="btn sm ghost" data-clear title="Kosongkan daftar">${ic('trash')}</button>
      <button class="btn sm ghost" data-more ${S.busy ? 'disabled' : ''} title="Minta AI mencari channel lain di luar daftar">${ic('plus')} Channel lain</button>
      <button class="btn primary" data-search ${S.busy ? 'disabled' : ''}>${ic('refresh')} Cari lagi</button></div>`;
  }
  if (v.channels?.length) {
    const blk = Object.entries(v.blocked || {});
    const reup = Object.entries(v.reup || {});
    h += `<details class="chs"><summary>Channel dipantau (${v.channels.length})${blk.length ? ` · ${blk.length} diblokir` : ''}${reup.length ? ` · ${reup.length} reupload dilewati` : ''} ${ic('chevron-down')}</summary><div class="chlist">
      ${v.channels.map(c => `<span class="tag ${c.ref ? 'ref' : ''}" title="${esc(c.why)}"><a href="https://www.youtube.com/channel/${esc(c.cid)}" target="_blank" rel="noopener">${esc(c.name)}</a>
        <button data-block="${esc(c.cid)}" data-name="${esc(c.name)}" title="Blokir channel ini">${ic('ban')}</button></span>`).join('')}
      ${blk.map(([cid, n]) => `<span class="tag blk">${esc(n)}<button data-unblock="${esc(cid)}" title="Buka blokir">${ic('x')}</button></span>`).join('')}
    </div>${reup.length ? `<p class="reup-h">Dilewati karena dinilai bukan channel asli (reupload / kompilasi). Klik ${ic('x')} kalau ternyata channel asli.</p><div class="chlist">
      ${reup.map(([cid, n]) => `<span class="tag blk"><a href="https://www.youtube.com/channel/${esc(cid)}" target="_blank" rel="noopener">${esc(n)}</a><button data-unblock="${esc(cid)}" title="Bukan reupload, tampilkan lagi">${ic('x')}</button></span>`).join('')}</div>` : ''}</details>`;
  }
  if (list.length) {
    h += `<div class="grid">${list.map(card).join('')}</div>`;
  } else if (!S.busy) {
    h += all.length ? `<div class="empty"><b>Tidak ada video di filter ini</b></div>`
      : `<div class="card empty"><b>Belum ada bahan</b>Klik cari, AI akan mencari channel sejenis dan memilih video yang cocok.<br>
        <button class="btn primary" data-search>${ic('search')} Cari bahan</button></div>`;
  }
  $('main').innerHTML = h;
}

function card(r) {
  const on = S.sel.has(r.id), sc = r.score >= 9 ? 'hi' : r.score >= 7 ? 'mid' : 'lo';
  const fresh = r.at > S.lastSeen && !r.clipped;
  return `<div class="vc ${on ? 'on' : ''}" data-v="${r.id}" role="checkbox" aria-checked="${on}" tabindex="0">
    <div class="th"><img src="${esc(r.thumb)}" alt="" loading="lazy"><span class="ck">${ic('check')}</span>
      <div class="badges">${r.clipped ? '<span class="bd used">Sudah di-clip</span>' : fresh ? '<span class="bd new">Baru</span>' : ''}${r.short ? '<span class="bd sh">Shorts</span>' : ''}</div>
      <span class="bd bd-score ${sc}" title="Kecocokan menurut AI">${r.score}/10</span>
      ${r.duration ? `<span class="dur">${fmtDur(r.duration)}</span>` : ''}</div>
    <div class="body"><div class="t" title="${esc(r.title)}">${esc(r.title)}</div>
      <div class="m"><b title="${esc(fmtSubs(r.subs))}">${esc(r.channel)}</b>${fmtViews(r.views) ? ' · ' + fmtViews(r.views) : ''}</div>
      <div class="m up" title="${r.ts ? 'Diunggah sekitar ' + esc(fmtDay(r.ts)) : ''}">${ic('calendar')} ${r.ts ? 'Diunggah ' + esc(fmtAge(r.ts)) : 'Tanggal upload tidak diketahui'}</div>
      ${r.why ? `<div class="why">${esc(r.why)}</div>` : ''}</div>
    <div class="acts">
      <a class="btn sm ghost" href="${esc(r.short ? 'https://www.youtube.com/shorts/' + r.id : r.url)}" target="_blank" rel="noopener" title="Tonton di YouTube" data-stop>${ic('external')}</a>
      <button class="btn sm ghost" data-copy="${esc(r.short ? 'https://www.youtube.com/shorts/' + r.id : r.url)}" title="Salin link">${ic('copy')}</button>
      <span class="sp"></span>
      ${r.channel_id ? `<button class="btn sm ghost" data-block="${esc(r.channel_id)}" data-name="${esc(r.channel)}" title="Jangan tampilkan channel ini lagi">${ic('ban')}</button>` : ''}
      <button class="btn sm ghost" data-hide="${r.id}" title="Sembunyikan video ini">${ic('eye-off')}</button>
    </div></div>`;
}

function renderSel() {
  const n = S.sel.size;
  $('selbar').hidden = !n;
  if (!n) return;
  $('sel-n').textContent = `${n} video dipilih`;
  $('sel-thumbs').innerHTML = [...S.sel.values()].slice(0, 4).map(r => `<img src="${esc(r.thumb)}" alt="">`).join('');
}

const STEPS = [['Mencari channel sejenis…', 'AI mencari di Google'], ['Mengambil video terbaru…', 'Dari channel & kata kunci pencarian'], ['Memilih yang cocok…', 'AI menilai tiap video']];
async function search(more = false) {
  if (S.busy) return;
  S.busy = true;
  store.set('bahan-seen-' + S.id, String(Math.floor(Date.now() / 1000) - 1));
  renderMain();
  window.scrollTo({ top: 0, behavior: 'smooth' });
  let k = S.view?.channels?.length && !more ? 1 : 0;
  const tick = () => { const [t, s] = STEPS[Math.min(k, 2)]; if ($('ld-t')) { $('ld-t').textContent = t; $('ld-s').textContent = s; } };
  tick();
  const tm = setInterval(() => { k++; tick(); }, k ? 4000 : 20000);
  try {
    const d = await api('bahan_search', { id: S.id, more });
    S.view = { ...S.view, ...d };
    const re = (d.reupload ? ` · ${d.reupload} video reupload dilewati` : '') + (d.small ? ` · ${d.small} dari channel kecil dilewati` : '') + (d.lowviews ? ` · ${d.lowviews} video sepi views dilewati` : '') + (d.wrongkind ? ` · ${d.wrongkind} beda jenis konten dilewati` : '');
    toast((d.added ? `${d.added} bahan baru ditemukan` : 'Belum ada bahan baru yang cocok. Coba "Channel lain".') + re);
  } catch (e) { toast(e.message); }
  clearInterval(tm);
  S.busy = false;
  S.lastSeen = +store.get('bahan-seen-' + S.id) || 0;
  renderMain();
}

/* ---------- Event ---------- */
$('profs').onclick = e => {
  const b = e.target.closest('button');
  if (!b || S.busy) return;
  if (b.dataset.new !== undefined) return openForm({});
  S.sel.clear(); S.filter = 'all';
  store.set('bahan-profile', b.dataset.p);
  load(b.dataset.p);
};

$('pbox').addEventListener('click', async e => {
  const t = e.target;
  if (t.closest('[data-new]')) return openForm({});
  if (t.closest('[data-edit]')) return openForm(prof());
  if (t.closest('[data-delp]')) {
    if (!await bcConfirm({ title: `Hapus profil "${prof().name}"?`, text: 'Daftar bahan & channel yang diblokir di profil ini ikut terhapus.' })) return;
    try { await api('bahan_profile_delete', { id: S.id }); S.id = ''; load(''); } catch (err) { toast(err.message); }
    return;
  }
});
$('pmodal').addEventListener('mousedown', e => { if (e.target === $('pmodal')) closeForm(); });
document.addEventListener('keydown', e => { if (e.key === 'Escape' && !$('pmodal').hidden) closeForm(); });
$('pmodal').addEventListener('change', e => {
  const f = $('pform');
  if (e.target.name === 'source') { S.srcTouched = true; syncForm(); renderForm(); return; }
  if (e.target.name !== 'format') return;
  const v = e.target.value;
  // Profil baru: Shorts biasanya dari clipper, jadi sumber clipper disarankan
  if (!S.edit.id && v === 'shorts' && !S.srcTouched && f.source.value !== 'clipper') { f.source.value = 'clipper'; syncForm(); renderForm(); return; }
  syncForm(); renderForm();
});
$('pmodal').addEventListener('click', e => {
  const t = e.target;
  if (t.closest('[data-cancel]')) return closeForm();
  const rm = t.closest('[data-rmtag]');
  if (rm) { const [k, i] = rm.dataset.rmtag.split(':'); syncForm(); S.edit[k].splice(+i, 1); renderForm(); return tagIn(k)?.focus(); }
  const sb = t.closest('[data-seg] button');
  if (sb) {
    const name = sb.parentNode.dataset.seg;
    syncForm();
    S.edit[name] = name === 'lang' ? sb.dataset.v : +sb.dataset.v;
    sb.parentNode.querySelectorAll('button').forEach(x => x.classList.toggle('on', x === sb));
  }
  const box = t.closest('[data-tags]');
  if (box && !t.matches('input')) tagIn(box.dataset.tags)?.focus();
});
function syncForm() {
  const f = $('pform');
  if (!f) return;
  S.edit.name = f.name.value;
  S.edit.desc = f.desc.value;
  S.edit.lang = f.lang.value;
  S.edit.format = f.format.value;
  S.edit.source = f.source.value;
  if (f.kind) S.edit.kind = f.kind.value;
  S.edit.examples = f.examples.value.split(/\s+/).filter(Boolean);
  if (f.min_views) S.edit.min_views = +f.min_views.value;
  for (const k of ['min_dur', 'max_age', 'min_subs']) if (f[k]) S.edit[k] = +f[k].value;
  for (const k of ['refs', 'keywords']) {
    const inp = tagIn(k);
    for (const v of inp.value.split(',').map(x => x.trim()).filter(Boolean)) {
      if (!S.edit[k].some(r => r.toLowerCase() === v.toLowerCase())) S.edit[k].push(v);
    }
    inp.value = '';
  }
}
function tagIn(k) { return document.querySelector(`[data-tagin="${k}"]`); }
$('pmodal').addEventListener('keydown', e => {
  const k = e.target.dataset?.tagin;
  if (!k) return;
  if (e.key === 'Enter' || e.key === ',') {
    e.preventDefault();
    if (!e.target.value.trim()) return;
    syncForm(); renderForm(); tagIn(k).focus();
  } else if (e.key === 'Backspace' && !e.target.value && S.edit[k].length) {
    syncForm(); S.edit[k].pop(); renderForm(); tagIn(k).focus();
  }
});
$('pmodal').addEventListener('submit', async e => {
  e.preventDefault();
  syncForm();
  const isNew = !S.edit.id;
  const btn = e.target.querySelector('[type=submit]');
  btn.disabled = true;
  try {
    const d = await api('bahan_profile_save', { profile: S.edit });
    closeForm();
    store.set('bahan-profile', d.profile.id);
    await load(d.profile.id);
    if (isNew || !S.view?.results?.length) search();
    else toast('Profil disimpan');
  } catch (err) { toast(err.message); btn.disabled = false; }
});

$('main').addEventListener('click', async e => {
  const t = e.target;
  if (t.closest('[data-search]')) return search(false);
  if (t.closest('[data-more]')) return search(true);
  const f = t.closest('[data-f]');
  if (f) { S.filter = f.dataset.f; return renderMain(); }
  if (t.closest('[data-clear]')) {
    if (!await bcConfirm({ title: 'Kosongkan daftar bahan?', text: 'Video yang sudah pernah tampil tetap tidak akan muncul lagi.', ok: 'Kosongkan' })) return;
    try { S.view = { ...S.view, ...await api('bahan_clear', { id: S.id }) }; S.sel.clear(); render(); } catch (err) { toast(err.message); }
    return;
  }
  const cp = t.closest('[data-copy]');
  if (cp) { try { await navigator.clipboard.writeText(cp.dataset.copy); toast('Link disalin'); } catch { toast('Gagal menyalin link'); } return; }
  if (t.closest('[data-stop]')) return;
  const hd = t.closest('[data-hide]');
  if (hd) {
    const vid = hd.dataset.hide;
    S.view.results = S.view.results.filter(r => r.id !== vid);
    S.sel.delete(vid);
    render();
    try { await api('bahan_hide', { id: S.id, vid, on: true }); } catch (err) { toast(err.message); }
    return;
  }
  const bl = t.closest('[data-block]'), ub = t.closest('[data-unblock]');
  if (bl || ub) {
    try {
      S.view = { ...S.view, ...await api('bahan_block', { id: S.id, cid: (bl || ub).dataset[bl ? 'block' : 'unblock'], name: bl?.dataset.name || '', on: !!bl }) };
      for (const k of S.sel.keys()) if (!S.view.results.some(r => r.id === k)) S.sel.delete(k);
      render();
      if (bl) toast(`${bl.dataset.name} diblokir`); else toast('Channel ditampilkan lagi');
    } catch (err) { toast(err.message); }
    return;
  }
  const vc = t.closest('.vc');
  if (vc) toggleSel(vc.dataset.v);
});
$('main').addEventListener('keydown', e => {
  if ((e.key === ' ' || e.key === 'Enter') && e.target.classList.contains('vc')) { e.preventDefault(); toggleSel(e.target.dataset.v); }
});
function toggleSel(id) {
  const r = S.view.results.find(x => x.id === id);
  if (!r) return;
  S.sel.has(id) ? S.sel.delete(id) : S.sel.set(id, r);
  const el = document.querySelector(`.vc[data-v="${id}"]`);
  el?.classList.toggle('on', S.sel.has(id));
  el?.setAttribute('aria-checked', S.sel.has(id));
  renderSel();
}
$('sel-clear').onclick = () => { S.sel.clear(); renderMain(); renderSel(); };
$('sel-go').onclick = () => {
  const items = [...S.sel.values()].map(r => ({ id: r.id, url: r.url, title: r.title, thumbnail: r.thumb.replace('mqdefault', 'hqdefault'), channel: r.channel, duration: r.duration }));
  sessionStorage.setItem('bahan-queue', JSON.stringify(items));
  location.href = 'index.php?bahan=1';
};

load(store.get('bahan-profile') || '');
</script>
</body>
</html>
