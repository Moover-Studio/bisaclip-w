<?php
// Room akun Repliz: akun.php = daftar room (akun bernama sama di beberapa platform digabung); akun.php?g=<kunci> = room akun
// berisi clip yang ditautkan ke akun itu di editor lalu dirender, lengkap dengan progres render & status jadwal Repliz.
// API: api.php?action=account_rooms / account_room. Tautan dibuat di editor (galeri clip → ikon tautan).
require __DIR__ . '/config.php';
require_local();
ensure_dirs();
$acc = preg_match('/^[A-Za-z0-9_-]{1,64}$/', (string) ($_GET['g'] ?? '')) ? $_GET['g'] : '';
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="dark">
<meta name="theme-color" content="#0a0b0d">
<link rel="icon" type="image/png" href="assets/favicon-32.png">
<title>Akun · BisaClip</title>
<link rel="stylesheet" href="assets/app.css?v=<?= filemtime(__DIR__ . '/assets/app.css') ?>">
<link rel="stylesheet" href="assets/rpz.css?v=<?= filemtime(__DIR__ . '/assets/rpz.css') ?>">
<style>
  .wrap.mid { max-width: 1100px; }
  .head { display: flex; align-items: center; gap: 16px; flex-wrap: wrap; padding: 18px 20px;
    background: linear-gradient(120deg, rgba(0, 88, 211, .14), transparent 55%), var(--surface); }
  .head .grow { flex: 1; min-width: 200px; }
  .head h1 { font-size: 20px; margin: 0 0 4px; }
  .head p { margin: 0; font-size: 13px; color: var(--muted); display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
  .eyebrow { font-size: 11.5px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; margin-bottom: 4px; }
  .av { flex: none; width: 56px; height: 56px; border-radius: 50%; overflow: hidden; display: grid; place-items: center; background: var(--surface-3);
    font-weight: 800; font-size: 18px; color: var(--text-2); position: relative; }
  .av img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
  .pfi { width: 14px; height: 14px; }
  /* Daftar akun */
  .accs { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 12px; margin-top: 18px; }
  .acc { display: flex; align-items: center; gap: 12px; padding: 14px; color: inherit; text-decoration: none; transition: border-color .15s, transform .15s; }
  .acc:hover { border-color: var(--border-strong); transform: translateY(-1px); }
  .acc .av { width: 44px; height: 44px; font-size: 15px; }
  .acc .tx { min-width: 0; flex: 1; }
  .acc b { display: block; font-size: 14px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .acc small { display: flex; align-items: center; gap: 5px; font-size: 12px; color: var(--muted); white-space: nowrap; overflow: hidden; }
  .acc .n { flex: none; text-align: right; font-size: 12px; color: var(--muted); }
  .acc .n b { font-size: 16px; color: var(--text); }
  .acc .tx em { display: block; margin-top: 2px; font-style: normal; font-size: 11.5px; color: #f5c06b; font-weight: 600; }
  /* Room akun: tampilan profil TikTok (avatar tengah, statistik, tombol, tab, grid video 3:4 rapat) */
  .pf { display: grid; justify-items: center; gap: 6px; padding: 26px 16px 0; text-align: center; }
  .pf .av { width: 104px; height: 104px; font-size: 34px; box-shadow: 0 0 0 3px var(--bg, #0a0b0d), 0 0 0 4px var(--border-strong); }
  .pf h1 { margin: 8px 0 0; font-size: 22px; font-weight: 800; line-height: 1.2; }
  .pf .un { display: flex; flex-wrap: wrap; justify-content: center; gap: 4px 12px; font-size: 13px; color: var(--text-2); }
  .pf .un span { display: inline-flex; align-items: center; gap: 4px; }
  .pf .un .pfi { width: 13px; height: 13px; }
  .stats { display: flex; justify-content: center; gap: 4px; margin-top: 10px; }
  .stats button { display: grid; gap: 1px; min-width: 84px; padding: 4px 10px; border: 0; border-radius: 10px; background: none; color: inherit; font: inherit; cursor: pointer; }
  .stats button:hover { background: var(--surface-2); }
  .stats b { font-size: 18px; font-weight: 800; font-variant-numeric: tabular-nums; }
  .stats small { font-size: 12px; color: var(--muted); }
  .stats b.warn { color: #f5c06b; }
  .pf-acts { display: flex; justify-content: center; gap: 8px; margin-top: 12px; flex-wrap: wrap; }
  .pf-acts .btn { height: 38px; padding: 0 18px; font-weight: 700; }
  .pf-acts .btn.primary { min-width: 180px; justify-content: center; }
  .tabs { position: sticky; top: 0; z-index: 3; display: flex; justify-content: center; gap: 2px; margin-top: 22px; border-bottom: 1px solid var(--border);
    background: var(--bg, #0a0b0d); overflow-x: auto; scrollbar-width: none; }
  .tabs::-webkit-scrollbar { display: none; }
  .tabs button { flex: none; display: inline-flex; align-items: center; gap: 6px; padding: 12px 16px 11px; border: 0; border-bottom: 2px solid transparent; background: none;
    color: var(--muted); font: inherit; font-size: 13.5px; font-weight: 700; cursor: pointer; white-space: nowrap; }
  .tabs button:hover { color: var(--text-2); }
  .tabs button.on { color: var(--text); border-bottom-color: var(--text); }
  .tabs i { font-style: normal; font-weight: 600; font-size: 12px; opacity: .6; }
  .feed { display: grid; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); gap: 3px; margin-top: 3px; }
  .tile { position: relative; aspect-ratio: 3 / 4; overflow: hidden; background: #111; border: 0; padding: 0; cursor: pointer; border-radius: 4px; }
  .tile img { width: 100%; height: 100%; object-fit: cover; display: block; transition: transform .25s; }
  .tile:hover img { transform: scale(1.03); }
  .tile::after { content: ''; position: absolute; inset: 55% 0 0; background: linear-gradient(transparent, rgba(0, 0, 0, .75)); pointer-events: none; }
  .tile .st { position: absolute; left: 8px; bottom: 7px; right: 8px; z-index: 1; display: flex; align-items: center; gap: 5px; font-size: 12.5px; font-weight: 700; color: #fff;
    text-shadow: 0 1px 2px rgba(0, 0, 0, .6); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; text-align: left; }
  .tile .st .i { width: 14px; height: 14px; flex: none; }
  .tile .tt { position: absolute; inset: 0; z-index: 2; display: flex; align-items: flex-end; padding: 10px 10px 30px; background: linear-gradient(transparent 30%, rgba(0, 0, 0, .8));
    color: #fff; font-size: 12.5px; font-weight: 600; line-height: 1.35; text-align: left; opacity: 0; transition: opacity .15s; }
  .tile:hover .tt { opacity: 1; }
  .badge { position: absolute; left: 6px; top: 6px; z-index: 1; display: inline-flex; align-items: center; gap: 4px; padding: 2px 7px; border-radius: 4px; font-size: 10.5px; font-weight: 700;
    background: rgba(0, 0, 0, .6); color: #fff; }
  .badge.none { background: #f5a623; color: #1a1205; }
  .badge.sch { background: rgba(30, 112, 240, .95); }
  .badge.ok { background: rgba(31, 157, 92, .95); }
  .badge.err { background: rgba(229, 72, 77, .95); }
  .pfdots { position: absolute; right: 6px; top: 6px; z-index: 1; display: flex; gap: 3px; }
  .pfdots span { width: 20px; height: 20px; display: grid; place-items: center; border-radius: 50%; background: rgba(0, 0, 0, .55); color: #fff; }
  .pfdots span.ok { background: rgba(31, 157, 92, .95); } .pfdots span.sch { background: rgba(30, 112, 240, .95); }
  .pfdots .pfi { width: 11px; height: 11px; }
  .rbar { position: absolute; left: 0; right: 0; bottom: 0; z-index: 1; height: 3px; background: rgba(255, 255, 255, .15); }
  .rbar i { display: block; height: 100%; background: var(--accent); transition: width .4s; }
  /* Unggah video sendiri ke akun ini */
  .up .np-card { max-width: 600px; width: 100%; padding: 0; display: flex; flex-direction: column; max-height: min(90vh, 820px); overflow: hidden; }
  .up-h { display: flex; align-items: center; gap: 12px; padding: 18px 20px; border-bottom: 1px solid var(--border); }
  .up-ico { width: 38px; height: 38px; flex: none; display: grid; place-items: center; border-radius: 11px; background: var(--accent-soft); color: var(--accent-fg); }
  .up-ico .i { width: 18px; height: 18px; }
  .up-h b { display: block; font-size: 15.5px; letter-spacing: -.01em; }
  .up-h small { display: flex; align-items: center; flex-wrap: wrap; gap: 6px; color: var(--muted); font-size: 12.5px; margin-top: 3px; }
  .up-h small em { font-style: normal; color: var(--text-2); font-weight: 600; }
  .up-chip { display: inline-flex; align-items: center; gap: 4px; padding: 2px 7px; border-radius: 999px; background: var(--surface-3); color: var(--text-2); font-size: 11px; }
  .up-chip .pfi { width: 11px; height: 11px; }
  .up-b { padding: 16px 20px; overflow-y: auto; display: flex; flex-direction: column; gap: 12px; }
  .up-drop { display: flex; flex-direction: column; align-items: center; gap: 4px; border: 1.5px dashed var(--border-strong); border-radius: 14px; padding: 34px 16px; text-align: center; color: var(--muted); font-size: 12.5px; cursor: pointer; transition: .15s; }
  .up-drop .up-ico { width: 46px; height: 46px; border-radius: 50%; margin-bottom: 8px; }
  .up-drop b { color: var(--text); font-size: 14px; font-weight: 600; }
  .up-drop u { color: var(--accent-fg); text-decoration: none; font-weight: 600; }
  .up-drop:hover, .up-drop.on { border-color: var(--accent); background: rgba(30, 112, 240, .06); }
  .up-more { display: flex; align-items: center; justify-content: center; gap: 7px; padding: 11px; border: 1px dashed var(--border-strong); border-radius: 12px; color: var(--text-2); font-size: 12.5px; font-weight: 600; cursor: pointer; transition: .15s; }
  .up-more:hover, .up-more.on { border-color: var(--accent); color: var(--text); background: rgba(30, 112, 240, .06); }
  .up-more .i { width: 15px; height: 15px; }
  .up-f { display: grid; grid-template-columns: 96px minmax(0, 1fr); gap: 16px; padding: 14px; border: 1px solid var(--border); border-radius: 14px; background: var(--surface-2); }
  .up-th { position: relative; width: 96px; aspect-ratio: 9 / 16; border-radius: 10px; overflow: hidden; background: #000; align-self: start; }
  .up-th img { width: 100%; height: 100%; object-fit: cover; display: block; }
  .up-th span { position: absolute; right: 5px; bottom: 5px; padding: 1px 5px; border-radius: 5px; background: rgba(0, 0, 0, .72); color: #fff; font-size: 10.5px; font-weight: 600; font-variant-numeric: tabular-nums; }
  .up-th.done::after { content: ''; position: absolute; inset: 0; background: rgba(10, 11, 13, .35); }
  .up-c { min-width: 0; display: flex; flex-direction: column; gap: 10px; }
  .up-top { display: flex; align-items: flex-start; gap: 10px; }
  .up-top div { flex: 1; min-width: 0; }
  .up-top b { display: block; font-size: 13px; font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .up-top small { color: var(--muted); font-size: 11.5px; }
  .up-top button { flex: none; width: 26px; height: 26px; display: grid; place-items: center; border: 0; border-radius: 7px; background: none; color: var(--muted); cursor: pointer; }
  .up-top button:hover { background: var(--surface-3); color: var(--text); }
  .up-top button .i { width: 14px; height: 14px; }
  .up-fl { display: flex; flex-direction: column; gap: 5px; }
  .up-fl > span { display: flex; justify-content: space-between; font-size: 11.5px; font-weight: 600; color: var(--text-2); }
  .up-fl > span i { font-style: normal; font-weight: 500; color: var(--muted); font-variant-numeric: tabular-nums; }
  .up-fl .input { width: 100%; font-size: 13px; }
  .up-fl textarea.input { min-height: 84px; resize: vertical; font: inherit; font-size: 13px; line-height: 1.45; }
  .up-ai { display: flex; align-items: center; gap: 8px; padding: 5px 5px 5px 11px; border-radius: 11px; border: 1px solid rgba(167, 139, 250, .28); background: linear-gradient(135deg, rgba(167, 139, 250, .09), rgba(91, 155, 255, .05)); }
  .up-ai > .i { width: 15px; height: 15px; color: #b9a4ff; flex: none; }
  .up-ai input { flex: 1; min-width: 0; border: 0; background: none; outline: none; color: var(--text); font: inherit; font-size: 12.5px; padding: 6px 0; }
  .up-ai input::placeholder { color: var(--muted); }
  .up-ai button { flex: none; display: inline-flex; align-items: center; gap: 6px; height: 30px; padding: 0 12px; border: 0; border-radius: 8px; background: #7c5cf0; color: #fff; font-size: 12px; font-weight: 600; cursor: pointer; white-space: nowrap; transition: .15s; }
  .up-ai button:hover:not(:disabled) { background: #8b6cf5; }
  .up-ai button:disabled { opacity: .6; cursor: default; }
  .up-st { padding: 10px 12px; border-radius: 10px; background: var(--surface-3); }
  .up-st > div { display: flex; justify-content: space-between; gap: 10px; font-size: 12px; color: var(--text-2); }
  .up-st > div i { font-style: normal; color: var(--muted); font-variant-numeric: tabular-nums; }
  .up-st .pg { height: 4px; border-radius: 4px; background: rgba(255, 255, 255, .08); margin-top: 8px; overflow: hidden; }
  .up-st .pg i { display: block; height: 100%; background: var(--accent); transition: width .3s; }
  .up-st.err { background: rgba(255, 107, 107, .1); } .up-st.err > div { color: var(--err); }
  .up-st.ok { background: var(--ok-soft); } .up-st.ok > div { color: var(--ok); }
  .up-st.ok .pg { display: none; }
  .up-ft { display: flex; align-items: center; gap: 10px; padding: 14px 20px; border-top: 1px solid var(--border); background: rgba(255, 255, 255, .015); }
  .up-sw { display: flex; align-items: center; gap: 9px; margin-right: auto; font-size: 12.5px; color: var(--text-2); cursor: pointer; user-select: none; }
  .up-sw input { position: absolute; opacity: 0; pointer-events: none; }
  .up-sw s { position: relative; width: 32px; height: 18px; border-radius: 999px; background: var(--surface-3); border: 1px solid var(--border-strong); transition: .15s; flex: none; }
  .up-sw s::after { content: ''; position: absolute; top: 2px; left: 2px; width: 12px; height: 12px; border-radius: 50%; background: var(--text-2); transition: .15s; }
  .up-sw input:checked + s { background: var(--accent); border-color: var(--accent); }
  .up-sw input:checked + s::after { left: 16px; background: #fff; }
  .up-sw input:focus-visible + s { box-shadow: var(--ring); }
  .up-sw input:disabled + s { opacity: .5; }
  @media (max-width: 520px) { .up-f { grid-template-columns: 1fr; } .up-th { width: 84px; } }
  /* Detail clip (klik video): pemutar 9:16 + info + aksi */
  .dt .np-card { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: 20px; max-width: 760px; padding: 18px; }
  .dt video { width: 300px; aspect-ratio: 9 / 16; border-radius: 12px; background: #000; display: block; }
  .dt .side { display: flex; flex-direction: column; gap: 10px; min-width: 0; }
  .dt .side h3 { margin: 0; font-size: 17px; line-height: 1.35; }
  .dt .side .r { font-size: 12.5px; color: var(--muted); }
  .dt .side .badge { position: static; font-size: 11.5px; padding: 3px 9px; }
  .dt .side .acts { display: flex; flex-wrap: wrap; gap: 8px; margin-top: auto; }
  .pfs { display: inline-flex; align-items: center; gap: 4px; }
  .pfs .pfi { width: 13px; height: 13px; color: var(--text-2); }
  .plats { display: flex; gap: 5px; flex-wrap: wrap; }
  .plat { display: inline-flex; align-items: center; gap: 4px; height: 24px; padding: 0 9px 0 7px; border-radius: 999px; font-size: 11px; font-weight: 700;
    background: var(--surface-2); color: var(--text-2); box-shadow: inset 0 0 0 1px var(--border); white-space: nowrap; }
  .plat .pfi { width: 12px; height: 12px; }
  .plat.sch { background: rgba(30, 112, 240, .16); color: var(--accent-fg); box-shadow: none; }
  .plat.ok { background: var(--ok-soft); color: var(--ok); box-shadow: none; }
  /* Kalender simpel (modal): grid bulan + daftar posting tanggal terpilih */
  .kc .np-card { max-width: 720px; display: grid; grid-template-columns: minmax(0, 1.1fr) minmax(0, 1fr); gap: 18px; padding: 18px; }
  .kc-h { grid-column: 1 / -1; display: flex; align-items: center; gap: 8px; }
  .kc-h b { flex: 1; font-size: 16px; }
  .kc-h .seg button { font-size: 12px; padding: 4px 10px; }
  .kc-nav { display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px; font-weight: 700; font-size: 14px; }
  .kc-nav button { width: 30px; height: 30px; border: 0; border-radius: 8px; background: var(--surface-2); color: var(--text); cursor: pointer; font-size: 15px; }
  .kc-nav button:hover { background: var(--surface-3); }
  .kc-g { display: grid; grid-template-columns: repeat(7, 1fr); gap: 3px; }
  .kc-g > span { padding-bottom: 3px; font-size: 10.5px; font-weight: 600; color: var(--muted); text-align: center; }
  .kc-d { aspect-ratio: 1; display: grid; place-items: center; align-content: center; gap: 3px; border: 0; border-radius: 9px; background: none; color: var(--text); font: inherit; cursor: pointer; }
  .kc-d:hover { background: var(--surface-2); }
  .kc-d.out { opacity: .3; }
  .kc-d b { font-size: 13px; font-weight: 600; line-height: 1; }
  .kc-d.today b { text-decoration: underline; text-underline-offset: 3px; }
  .kc-d i { display: flex; gap: 2px; height: 5px; }
  .kc-d i s { width: 5px; height: 5px; border-radius: 50%; background: #5B9BFF; }
  .kc-d i s.ok { background: #34d399; } .kc-d i s.err { background: #f87171; }
  .kc-d.on { background: var(--accent); } .kc-d.on b { color: #fff; } .kc-d.on i s { background: rgba(255, 255, 255, .9); }
  .kc-l { display: flex; flex-direction: column; min-height: 0; max-height: 380px; }
  .kc-l > b { font-size: 13.5px; margin-bottom: 8px; }
  .kc-items { overflow-y: auto; display: grid; gap: 6px; align-content: start; }
  .kc-it { display: grid; grid-template-columns: 44px minmax(0, 1fr); gap: 10px; align-items: center; padding: 8px 10px; border-radius: 10px; background: var(--surface-2); color: inherit; text-decoration: none; }
  .kc-it time { font-size: 13px; font-weight: 700; font-variant-numeric: tabular-nums; }
  .kc-it div { min-width: 0; }
  .kc-it p { margin: 0; font-size: 12.5px; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .kc-it small { display: flex; align-items: center; gap: 5px; font-size: 11px; color: var(--muted); white-space: nowrap; overflow: hidden; }
  .kc-it small .pfi { width: 11px; height: 11px; flex: none; }
  .kc-it .s-ok { color: var(--ok); } .kc-it .s-err { color: #f87171; } .kc-it .s-sch { color: var(--accent-fg); }
  .kc-empty { padding: 24px 8px; text-align: center; font-size: 12.5px; color: var(--muted); }
  @media (max-width: 640px) { .kc .np-card { grid-template-columns: 1fr; } .kc-l { max-height: none; } }
  @media (max-width: 640px) {
    .feed { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 2px; }
    .tile { border-radius: 0; } .tile .st { font-size: 11px; left: 5px; bottom: 5px; } .badge { font-size: 9.5px; padding: 1px 5px; }
    .pfdots span { width: 16px; height: 16px; } .pfdots .pfi { width: 9px; height: 9px; }
    .stats button { min-width: 0; padding: 4px 6px; } .stats b { font-size: 16px; } .stats small { font-size: 11px; }
    .pf .av { width: 88px; height: 88px; }
    .tabs { justify-content: flex-start; } .tabs button { padding: 11px 12px 10px; font-size: 13px; }
    .dt .np-card { grid-template-columns: 1fr; } .dt video { width: min(260px, 100%); margin: 0 auto; }
  }
  .empty-box { padding: 40px 20px; text-align: center; color: var(--muted); font-size: 13.5px; line-height: 1.6; }
  .empty-box b { color: var(--text); }
</style>
</head>
<body>
<div class="wrap mid">
  <header class="topbar">
    <a class="back" href="<?= $acc ? 'akun.php' : 'index.php' ?>" title="Kembali" aria-label="Kembali"><?= icon('arrow-left') ?></a>
    <a class="brand" href="index.php"><img src="assets/logo-96.png" alt=""><span><b>Bisa</b>Clip</span></a>
  </header>
  <div id="app"><div class="card empty-box"><span class="spin"></span></div></div>
</div>
<script src="assets/common.js?v=<?= filemtime(__DIR__ . '/assets/common.js') ?>"></script>
<script src="assets/rpz.js?v=<?= filemtime(__DIR__ . '/assets/rpz.js') ?>"></script>
<script>
const ACC = <?= json_encode($acc) ?>;
const PF = { tiktok: 'TikTok', youtube: 'YT Shorts', instagram: 'IG Reels', facebook: 'FB Reels' };
const nf = new Intl.NumberFormat('id-ID');
const avatar = a => `<span class="av">${esc((a.name || a.username || '?').replace(/[^\p{L}\p{N} ]/gu, '').trim().slice(0, 1).toUpperCase() || '?')}${a.picture ? `<img src="${esc(a.picture)}" alt="" referrerpolicy="no-referrer" onerror="this.remove()">` : ''}</span>`;
const when = at => new Date(at * 1000).toLocaleString('id-ID', { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });

/* ---------- Daftar akun ---------- */
async function list() {
  let d;
  try { d = await api('account_rooms', null, '&fresh=1'); }
  catch (e) { if (!$('app').querySelector('.accs')) $('app').innerHTML = `<div class="card empty-box">${esc(e.message)}</div>`; return; }
  const A = d.rooms.slice().sort((a, b) => b.clips - a.clips || a.name.localeCompare(b.name));
  $('app').innerHTML = `<div class="card head"><div class="grow"><div class="eyebrow"><span class="grad-text">Repliz</span></div><h1>Akun</h1>
      <p>${d.key ? `${A.length} akun` : 'Repliz belum terhubung · isi API key di Pengaturan → API key'}</p></div></div>
    ${A.length ? `<div class="accs">${A.map(a => `<a class="card acc" href="akun.php?g=${encodeURIComponent(a.key)}">${avatar(a)}
      <span class="tx"><b>${esc(a.name)}</b><small><span class="pfs">${a.accounts.map(x => pfIcon(x.type)).join('')}</span>${a.accounts.length === 1 ? (PF[a.accounts[0].type] || a.accounts[0].type) + (a.accounts[0].username ? ` · @${esc(a.accounts[0].username.replace(/^@/, ''))}` : '') : a.accounts.length + ' platform'}</small>${a.unscheduled ? `<em>${a.unscheduled} belum dijadwalkan</em>` : ''}</span>
      <span class="n"><b>${nf.format(a.clips)}</b><br>clip</span></a>`).join('')}</div>` : ''}`;
}

/* ---------- Room satu akun (tampilan profil TikTok) ---------- */
let R = null, flt = 'all', timer = null;
// Status gabungan clip: ada platform belum dijadwalkan → none; semua tayang → posted; selain itu terjadwal
const pSt = p => !p.schedule || p.schedule === 'error' ? 'none' : p.schedule === 'posted' ? 'posted' : 'sch';
// Platform = jadwal Repliz yang ada untuk clip ini di akun-akun room (gagal tidak dihitung). Belum ada sama sekali = belum dijadwalkan.
const live = c => c.platforms.filter(p => p.schedule !== 'error');
// Postingan dari Repliz yang semuanya gagal: 'fail' (bukan 'belum dijadwalkan', tidak bisa dijadwalkan dari sini)
// File clip sudah terhapus tapi sudah dijadwalkan / tayang di Repliz: status mengikuti jadwalnya
const schedOf = c => c.status !== 'done' && !(c.status === 'gone' && live(c).length) ? 'render' : !live(c).length ? (c.remote ? 'fail' : 'none') : live(c).every(p => pSt(p) === 'posted') ? 'posted' : 'sch';
const nextAt = c => Math.min(...c.platforms.filter(p => pSt(p) === 'sch' && p.schedule_at).map(p => p.schedule_at));
const rendering = c => !['done', 'error', 'gone', 'cancelled'].includes(c.status);
// Gambar kotak: thumbnail clip hasil render (sudah 9:16 + hook); belum dirender = frame dari video sumber
// Postingan dari Repliz (bukan dari BisaClip): thumbnail dari Repliz, kosong = kotak polos
const NOPIC = 'data:image/svg+xml,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="9" height="16"><rect width="9" height="16" fill="#1b2130"/></svg>');
// Urutan gambar kotak (dicoba satu per satu kalau gagal dimuat): clip di laptop ini → thumbnail postingan asli di platform →
// thumbnail Repliz (hanya bertahan sebentar setelah tayang) → frame video sumber → kotak polos. Room / clip yang sudah dihapus
// di laptop ini tetap tampil dari data postingannya.
const pics = c => {
  const local = !c.remote && c.status === 'done' && c.file;
  return [local ? `api.php?action=clip_thumb&id=${encodeURIComponent(c.project)}&iid=${encodeURIComponent(c.iid)}&v=${encodeURIComponent(c.job)}` : '',
    c.pthumb, c.thumb, !c.remote && c.aid && c.status !== 'gone' ? `api.php?action=frame&id=${c.aid}&t=${Math.round((c.start + c.end) / 2 * 10) / 10}` : '', NOPIC].filter(Boolean);
};
const frame = c => pics(c)[0];
function nextPic(img) {
  const l = JSON.parse(img.dataset.fb || '[]');
  img.src = l.shift() || NOPIC;
  img.dataset.fb = JSON.stringify(l);
  if (!l.length) img.onerror = null;
}
const keyOf = c => c.project + '|' + c.iid;
// Clip yang file-nya sudah terhapus (room clip / render dihapus) & tidak sedang menunggu tayang → boleh dibersihkan dari daftar
const isGone = c => !c.remote && (c.status === 'gone' || (c.status === 'done' && !c.file));
const cleanable = c => isGone(c) && !live(c).length;
function badge(c) {
  if (c.status === 'queued') return '<span class="badge">Antri render</span>';
  if (rendering(c)) return `<span class="badge">Merender ${Math.round(c.progress)}%</span>`;
  if (c.status === 'error' || c.status === 'cancelled') return '<span class="badge err">Render gagal</span>';
  if (c.status === 'gone' && !live(c).length) return '<span class="badge">File dihapus</span>';
  const s = schedOf(c);
  if (s === 'fail') return '<span class="badge err">Gagal tayang</span>';
  return s === 'none' ? '<span class="badge none">Belum dijadwalkan</span>' : s === 'posted' ? '<span class="badge ok">Tayang</span>' : '<span class="badge sch">Terjadwal</span>';
}
// Baris bawah kotak (seperti jumlah tonton di TikTok): waktu tayang / status
function stLine(c) {
  const s = schedOf(c), at = nextAt(c);
  if (s === 'render') return `${ic('play')}${rendering(c) ? Math.round(c.progress) + '%' : '–'}`;
  if (s === 'sch') return `${ic('calendar')}${isFinite(at) ? esc(when(at)) : 'Terjadwal'}`;
  if (s === 'posted') return `${ic('check')}Tayang`;
  if (s === 'fail') return `${ic('x')}Gagal`;
  return `${ic('play')}${fmtDur(c.end - c.start)}`;
}
function paintRoom() {
  const a = R.room, C = R.clips, cnt = k => C.filter(c => k === 'all' || schedOf(c) === k).length;
  const rows = C.filter(c => flt === 'all' || schedOf(c) === flt);
  const uns = cnt('none');
  const users = a.accounts.map(x => `<span>${pfIcon(x.type)}${x.username ? '@' + esc(x.username.replace(/^@/, '')) : esc(PF[x.type] || x.type)}</span>`).join('');
  $('app').innerHTML = `<div class="pf">${avatar(a)}<h1>${esc(a.name)}</h1><div class="un">${users}</div>
      <div class="stats">${[['all', C.length, 'Clip'], ['sch', cnt('sch'), 'Terjadwal'], ['posted', cnt('posted'), 'Tayang'], ['none', uns, 'Belum dijadwalkan']]
        .map(([k, n, l]) => `<button type="button" data-f="${k}"><b class="${k === 'none' && n ? 'warn' : ''}">${nf.format(n)}</b><small>${l}</small></button>`).join('')}</div>
      <div class="pf-acts"><button type="button" class="btn primary" id="sch-all" ${uns ? '' : 'disabled title="Semua clip sudah dijadwalkan"'}>${ic('calendar')} Jadwalkan post${uns ? ` (${uns})` : ''}</button>
        <button type="button" class="btn ghost" id="own-up" title="Unggah video milikmu sendiri (bukan hasil clip) lalu jadwalkan ke akun ini">${ic('upload')} Unggah video</button>
        <button type="button" class="btn ghost" id="cal-open" title="Jadwal posting per tanggal">${ic('calendar')} Kalender</button>
        ${C.some(cleanable) ? `<button type="button" class="btn ghost" id="room-clean" title="Hapus dari daftar clip yang file-nya sudah terhapus">${ic('trash')} Bersihkan (${C.filter(cleanable).length})</button>` : ''}</div></div>
    <div class="tabs" id="flt">${[['all', 'Semua'], ['none', 'Belum dijadwalkan'], ['sch', 'Terjadwal'], ['posted', 'Tayang'], ['render', 'Proses render']]
      .map(([k, n]) => `<button type="button" data-f="${k}" class="${flt === k ? 'on' : ''}">${n}<i>${cnt(k)}</i></button>`).join('')}</div>
    ${!C.length ? `<div class="empty-box"><b>Belum ada clip</b><br>Clip yang dijadwalkan / diposting ke akun ini lewat Repliz otomatis muncul di sini. Bisa juga dari editor: klik ikon akun di kartu clip (galeri kiri), pilih akun ini, lalu render.<br>Atau klik <b>Unggah video</b> untuk memposting video milikmu sendiri.</div>`
      : !rows.length ? '<div class="empty-box">Tidak ada clip untuk filter ini.</div>'
      : `<div class="feed">${rows.map(c => `<button type="button" class="tile" data-k="${esc(keyOf(c))}" title="${esc(c.title)}"><img src="${esc(frame(c))}" alt="" loading="lazy" data-fb="${esc(JSON.stringify(pics(c).slice(1)))}" onerror="nextPic(this)">${badge(c)}
          ${live(c).length ? `<span class="pfdots">${live(c).map(p => `<span class="${{ sch: 'sch', posted: 'ok' }[pSt(p)] || ''}">${pfIcon(p.type)}</span>`).join('')}</span>` : ''}
          <span class="tt">${esc(c.title)}</span><span class="st">${stLine(c)}</span>
          ${schedOf(c) === 'render' && rendering(c) ? `<span class="rbar"><i style="width:${Math.max(3, c.progress)}%"></i></span>` : ''}</button>`).join('')}</div>`}`;
}
async function room() {
  try { R = await api('account_room', null, '&g=' + encodeURIComponent(ACC) + '&fresh=1'); }
  catch (e) { $('app').innerHTML = `<div class="card empty-box">${esc(e.message)}</div>`; return; }
  document.title = (R.room.name || 'Akun') + ' · BisaClip';
  // Tidak menggambar ulang saat detail clip / dialog jadwal terbuka
  if (!document.querySelector('.dt, .kc, #rz-modal')) paintRoom();
  clearTimeout(timer);
  // Selama ada clip yang dirender: segarkan progres tiap 4 detik
  timer = setTimeout(room, R.clips.some(c => schedOf(c) === 'render' && rendering(c)) ? 4000 : 30000);
}

/* Detail clip: pemutar + status per platform + aksi (Jadwalkan clip ini, Room clip, Download) */
function openDetail(c) {
  const m = document.createElement('div');
  m.className = 'np-modal dt';
  const st = schedOf(c);
  m.innerHTML = `<div class="np-card" role="dialog" aria-modal="true">
    ${(c.remote || !c.file) && c.media ? `<video src="${esc(c.media)}" poster="${esc(frame(c))}" controls autoplay playsinline onerror="this.replaceWith(Object.assign(document.createElement('img'), { src: this.poster, style: 'width:300px;aspect-ratio:9/16;object-fit:cover;border-radius:12px' }))"></video>` : c.file ? `<video src="downloads/${encodeURIComponent(c.file)}?v=${esc(c.job)}" poster="${frame(c)}" controls autoplay playsinline></video>` : `<img src="${esc(frame(c))}" alt="" data-fb="${esc(JSON.stringify(pics(c).slice(1)))}" onerror="nextPic(this)" style="width:300px;aspect-ratio:9/16;object-fit:cover;border-radius:12px">`}
    <div class="side"><div style="display:flex;justify-content:space-between;gap:10px;align-items:flex-start"><h3>${esc(c.title)}</h3><button type="button" class="np-x" data-x aria-label="Tutup">${ic('x')}</button></div>
      <div class="r">${esc(c.own ? 'Unggahan sendiri' : (c.room || '–'))}${c.remote ? '' : ' · ' + fmtDur(c.end - c.start)}</div>
      ${c.remote && c.caption && c.caption !== c.title ? `<div class="r" style="white-space:pre-line;max-height:120px;overflow:auto">${esc(c.caption)}</div>` : ''}
      <div>${badge(c)}</div>
      <div class="plats">${R.room.accounts.map(x => { const p = c.platforms.find(q => q.acc === x.id && q.schedule !== 'error'); const k = p ? { sch: 'sch', posted: 'ok' }[pSt(p)] || '' : '';
        return `<span class="plat ${k}">${pfIcon(x.type)}${PF[x.type] || x.type} · ${!p ? 'belum' : pSt(p) === 'posted' ? 'tayang' : p.schedule_at ? when(p.schedule_at) : 'terjadwal'}</span>`; }).join('')}</div>
      <div class="acts">${c.file && st === 'none' ? `<button type="button" class="btn primary sm" data-one>${ic('calendar')} Jadwalkan clip ini</button>` : ''}
        ${c.platforms.filter(p => p.url && p.schedule === 'posted').map(p => `<a class="btn ghost sm" href="${esc(p.url)}" target="_blank" rel="noopener">${pfIcon(p.type)} Buka postingan</a>`).join('')}
        ${c.remote || c.own || c.status === 'gone' ? '' : `<a class="btn ghost sm" href="studio.php?id=${encodeURIComponent(c.project)}">Buka room clip</a>`}
        ${c.file ? `<a class="btn ghost sm" href="downloads/${encodeURIComponent(c.file)}?v=${esc(c.job)}" download>${ic('download')} Download</a>` : ''}
        <button type="button" class="btn ghost sm danger" data-rm title="Hapus clip ini dari daftar akun (file & jadwal tidak tersentuh)">${ic('trash')} Hapus dari daftar</button></div></div></div>`;
  document.body.appendChild(m);
  requestAnimationFrame(() => m.classList.add('show'));
  const close = () => { m.querySelector('video')?.pause(); m.classList.remove('show'); setTimeout(() => { m.remove(); paintRoom(); }, 200); };
  m.addEventListener('click', e => {
    if (e.target === m || e.target.closest('[data-x]')) return close();
    if (e.target.closest('[data-one]')) { m.querySelector('video')?.pause(); m.remove(); schedule([c]); }
    if (e.target.closest('[data-rm]')) {
      m.querySelector('video')?.pause();
      cleanRoom([c], `Hapus "${c.title}" dari daftar akun ini?`).then(ok => { if (ok) { m.remove(); paintRoom(); } });
    }
  });
}

/* Bersihkan daftar: hanya catatan tautan clip ke akun ini yang dihapus. File clip, room clip & jadwal di Repliz tidak tersentuh. */
async function cleanRoom(list, title) {
  const sch = list.filter(c => schedOf(c) === 'sch').length;
  if (!await bcConfirm({ title, ok: 'Hapus dari daftar',
    text: (list.length > 1 ? `${list.length} clip yang file-nya sudah terhapus akan hilang dari daftar akun ini.` : 'Clip ini hilang dari daftar akun ini.')
      + ' File clip, room clip & jadwal di Repliz tidak ikut terhapus.' + (sch ? ' Clip ini masih terjadwal di Repliz dan tetap akan tayang.' : '') })) return false;
  try {
    const d = await api('account_room_clean', { g: ACC, keys: list.map(keyOf) });
    const gone = new Set(list.map(keyOf));
    R.clips = R.clips.filter(c => !gone.has(keyOf(c)));
    toast(`${d.removed ? list.length : 0} clip dihapus dari daftar`);
    paintRoom();
    return true;
  } catch (e) { toast(e.message); return false; }
}

/* Jadwalkan post dari room akun: clip belum dijadwalkan (bisa dari banyak room clip) → dialog Jadwalkan yang sama dengan Studio,
   akun room ini terpilih otomatis. Data caption / sampul diambil dari room clip masing-masing. */
async function schedule(list) {
  const btn = $('sch-all');
  if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spin"></span> Memuat clip…'; }
  try {
    const pids = [...new Set(list.map(c => c.project))];
    const P = {};
    await Promise.all(pids.map(async pid => { P[pid] = await api('studio', null, '&id=' + encodeURIComponent(pid)); }));
    const lang = pid => { const s = store.get('cap-lang-' + pid); return s === 'en' || s === 'id' ? s : (P[pid].video_lang === 'en' ? 'en' : 'id'); };
    const items = [], proj = {};
    for (const c of list) {
      const D = P[c.project], it = D?.project?.items.find(x => x.iid === c.iid);
      if (!it || D.jobs?.[it.job_id]?.status !== 'done' || D.missing?.[it.iid]) continue;
      items.push({ ...it, _pid: c.project });
      proj[it.job_id] = c.project;
    }
    if (!items.length) return toast('Clip belum selesai dirender atau file-nya sudah dihapus.');
    const job = x => P[x._pid].jobs[x.job_id];
    await openRpz(list.length === 1 ? items[0] : null, {
      clips: items, prefer: R.room.accounts.map(a => a.id).join(','),
      sched: x => P[x._pid].repliz?.[x.job_id],
      text: x => lang(x._pid) === 'en' && x.en ? x.en : x,
      src: x => `downloads/${encodeURIComponent(job(x).file_music || job(x).file)}#t=1.5`,
      poster: x => `api.php?action=clip_thumb&id=${x._pid}&iid=${x.iid}`,
      score: x => P[x._pid].scores?.[x.iid], projectOf: j => proj[j],
      onDone: () => room(),
    });
  } catch (e) { toast(e.message); }
  finally { if (btn && document.body.contains(btn)) paintRoom(); }
}


/* Unggah video sendiri: file milik user (bukan hasil clip) → jadi clip di akun ini → langsung bisa dijadwalkan ke Repliz.
   Diunggah per potongan 8 MB; video selain H.264/AAC diencode ulang di server supaya diterima semua platform. */
const OWN_MAX = 1024 * 1024 * 1024, OWN_CHUNK = 8 * 1024 * 1024;
function openUpload() {
  const m = document.createElement('div');
  m.className = 'np-modal up';
  const F = [];   // { file, url, title, caption, pct, msg, state, res }
  let busy = false;
  const mmss = s => s ? `${Math.floor(s / 60)}:${String(Math.round(s % 60)).padStart(2, '0')}` : '';
  const ACC_EXT = 'video/mp4,video/quicktime,video/webm,video/x-m4v,.mp4,.mov,.webm,.m4v';
  const paint = () => {
    const todo = F.filter(f => f.state !== 'done').length;
    m.querySelector('.np-card').innerHTML = `<div class="up-h"><span class="up-ico">${ic('upload')}</span>
        <div style="flex:1;min-width:0"><b>Unggah video</b>
          <small>ke <em>${esc(R.room.name)}</em>${R.room.accounts.map(a => `<span class="up-chip">${pfIcon(a.type)}${esc(PF[a.type] || a.type)}</span>`).join('')}</small></div>
        <button type="button" class="np-x" data-x aria-label="Tutup">${ic('x')}</button></div>
      <div class="up-b">
        ${F.map((f, i) => { const lock = busy || f.state === 'done' || f.state === 'up';
          const st = f.state ? `<div class="up-st ${f.state === 'error' ? 'err' : f.state === 'done' ? 'ok' : ''}"><div><span>${f.state === 'done' ? ic('check') + ' ' : ''}${esc(f.msg)}</span>${f.state === 'up' ? `<i>${f.pct}%</i>` : ''}</div><div class="pg"><i style="width:${f.pct}%"></i></div></div>` : '';
          return `<div class="up-f"><div class="up-th${f.state === 'done' ? ' done' : ''}">${f.thumb ? `<img src="${f.thumb}" alt="">` : ''}${f.dur ? `<span>${mmss(f.dur)}</span>` : ''}</div>
          <div class="up-c"><div class="up-top"><div><b title="${esc(f.file.name)}">${esc(f.file.name)}</b><small>${(f.file.size / 1048576).toFixed(1).replace('.', ',')} MB${f.w ? ` · ${f.w}×${f.h}` : ''}</small></div>
            ${lock ? '' : `<button type="button" data-rmf="${i}" aria-label="Hapus dari daftar" title="Hapus dari daftar">${ic('x')}</button>`}</div>
            <label class="up-fl"><span>Judul <i data-cnt="title-${i}">${f.title.length}/100</i></span>
              <input class="input" data-k="title" data-i="${i}" maxlength="100" placeholder="Judul video (dipakai untuk YouTube)" value="${esc(f.title)}" ${lock ? 'disabled' : ''}></label>
            <label class="up-fl"><span>Caption & hashtag <i data-cnt="caption-${i}">${f.caption.length}/2200</i></span>
              <textarea class="input" data-k="caption" data-i="${i}" maxlength="2200" placeholder="Boleh dikosongkan dan diisi nanti di dialog jadwal" ${lock ? 'disabled' : ''}>${esc(f.caption)}</textarea></label>
            ${lock || f.state === 'error' ? '' : `<div class="up-ai">${ic('sparkles')}<input data-k="hint" data-i="${i}" maxlength="300" placeholder="Konteks untuk AI (opsional): siapa / acara apa" value="${esc(f.hint)}" ${f.ai ? 'disabled' : ''}>
              <button type="button" data-ai="${i}" ${f.ai ? 'disabled' : ''} title="AI melihat beberapa frame video lalu menulis judul, caption, dan hashtag">${f.ai ? '<span class="spin"></span> Membuat…' : (f.title !== f.base || f.caption ? 'Buat ulang' : 'Isi dengan AI')}</button></div>`}
            ${st}</div></div>`; }).join('')}
        ${busy ? '' : F.length ? `<label class="up-more" id="up-drop">${ic('plus')} Tambah video lain<input type="file" id="up-in" accept="${ACC_EXT}" multiple hidden></label>`
          : `<label class="up-drop" id="up-drop"><span class="up-ico">${ic('upload')}</span><b>Seret video ke sini</b><span>atau <u>pilih dari komputer</u></span>
            <small style="margin-top:6px">MP4, MOV, atau WEBM · maks. 1 GB & 20 menit per video</small><input type="file" id="up-in" accept="${ACC_EXT}" multiple hidden></label>`}
      </div>
      <div class="up-ft"><label class="up-sw"><input type="checkbox" id="up-sch" ${store.get('own-up-sch') === '0' ? '' : 'checked'} ${busy ? 'disabled' : ''}><s></s>Jadwalkan setelah diunggah</label>
        <button type="button" class="btn ghost" data-x ${busy ? 'disabled' : ''}>Batal</button>
        <button type="button" class="btn primary" id="up-go" ${busy || !todo ? 'disabled' : ''}>${busy ? '<span class="spin"></span> Mengunggah…' : `${ic('upload')} Unggah${todo > 1 ? ` ${todo} video` : ''}`}</button></div>`;
  };
  // Thumbnail + durasi sekali saat file dipilih (tanpa elemen <video> yang dirender ulang tiap paint)
  const probe = f => {
    const v = document.createElement('video');
    v.muted = true; v.preload = 'metadata'; v.src = f.url;
    v.onloadedmetadata = () => { f.dur = isFinite(v.duration) ? v.duration : 0; f.w = v.videoWidth; f.h = v.videoHeight; v.currentTime = Math.min(1, (f.dur || 2) * .1); };
    v.onseeked = () => {
      const sc = Math.min(1, 240 / Math.max(v.videoWidth, v.videoHeight)), c = document.createElement('canvas');
      c.width = Math.round(v.videoWidth * sc); c.height = Math.round(v.videoHeight * sc);
      if (c.width) { c.getContext('2d').drawImage(v, 0, 0, c.width, c.height); f.thumb = c.toDataURL('image/jpeg', .8); }
      v.removeAttribute('src'); v.load(); paint();
    };
    v.onerror = () => paint();
  };
  const add = files => {
    for (const f of files) {
      if (!/^video\//.test(f.type) && !/\.(mp4|mov|webm|m4v)$/i.test(f.name)) { toast(`${f.name} bukan video.`); continue; }
      if (f.size > OWN_MAX) { toast(`${f.name} terlalu besar (maks. 1 GB).`); continue; }
      const t = f.name.replace(/\.[^.]+$/, '').slice(0, 100);
      const x = { file: f, url: URL.createObjectURL(f), title: t, base: t, caption: '', hint: '', ai: false, pct: 0, msg: '', state: '' };
      F.push(x); probe(x);
    }
    paint();
  };
  const upOne = async f => {
    const total = Math.max(1, Math.ceil(f.file.size / OWN_CHUNK));
    let uid = '', d = null;
    f.state = 'up'; f.msg = 'Mengunggah…';
    for (let i = 0; i < total; i++) {
      const fd = new FormData();
      fd.append('idx', i); fd.append('total', total); fd.append('size', f.file.size); fd.append('name', f.file.name); fd.append('g', ACC);
      if (uid) fd.append('uid', uid);
      if (i === total - 1) { fd.append('title', f.title); fd.append('caption', f.caption); }
      fd.append('chunk', f.file.slice(i * OWN_CHUNK, (i + 1) * OWN_CHUNK), 'chunk');
      if (i === total - 1) { f.msg = 'Memproses video… (format selain H.264 diubah dulu, bisa beberapa menit)'; paint(); }
      const res = await fetch('api.php?action=own_post_chunk', { method: 'POST', body: fd });
      d = await res.json().catch(() => ({ error: 'Respons server tidak valid.' }));
      if (!res.ok || d.error) throw new Error(d.error || 'Video gagal diunggah.');
      uid = d.uid || uid;
      f.pct = Math.round((i + 1) / total * (i === total - 1 ? 100 : 95)); paint();
    }
    return d;
  };
  // Ambil beberapa frame video langsung di browser (tanpa unggah) untuk dibaca AI
  const grabFrames = f => new Promise((ok, fail) => {
    const v = document.createElement('video'), out = [];
    v.muted = true; v.preload = 'auto'; v.src = f.url;
    const pos = [.08, .3, .5, .7, .9];
    let k = 0, dur = 0;
    const err = () => fail(new Error('Video ini tidak bisa dibaca browser untuk AI (format tidak didukung). Isi judul & caption manual.'));
    const t = setTimeout(err, 30000);
    v.onerror = () => { clearTimeout(t); err(); };
    v.onloadedmetadata = () => { dur = v.duration || 0; if (!dur || !isFinite(dur)) { clearTimeout(t); return err(); } v.currentTime = dur * pos[0]; };
    v.onseeked = () => {
      const sc = Math.min(1, 512 / Math.max(v.videoWidth, v.videoHeight)), c = document.createElement('canvas');
      c.width = Math.round(v.videoWidth * sc); c.height = Math.round(v.videoHeight * sc);
      if (c.width && c.height) { c.getContext('2d').drawImage(v, 0, 0, c.width, c.height); out.push(c.toDataURL('image/jpeg', .78)); }
      if (++k < pos.length) { v.currentTime = dur * pos[k]; return; }
      clearTimeout(t); v.removeAttribute('src'); v.load();
      out.length ? ok({ frames: out, duration: Math.round(dur) }) : err();
    };
  });
  const genAI = async i => {
    const f = F[i];
    if (!f || f.ai) return;
    f.ai = true; paint();
    try {
      const { frames, duration } = await grabFrames(f);
      const d = await api('own_post_ai', {
        frames, duration, name: f.file.name, hint: f.hint, room: R.room.name,
        platforms: R.room.accounts.map(a => PF[a.type] || a.type).join(', '),
        recent: R.clips.map(c => c.title).filter(Boolean).slice(0, 6),
      });
      f.title = d.title || f.title;
      f.caption = [d.caption, (d.hashtags || []).map(h => '#' + h).join(' ')].filter(Boolean).join('\n\n');
    } catch (e) { toast(e.message); }
    f.ai = false; paint();
  };
  const go = async () => {
    if (F.some(f => f.ai)) return toast('Tunggu AI selesai membuat judul & caption.');
    busy = true; paint();
    const made = [];
    for (const f of F.filter(x => x.state !== 'done')) {
      try { f.res = await upOne(f); f.state = 'done'; f.pct = 100; f.msg = 'Terunggah'; made.push(f.res); }
      catch (e) { f.state = 'error'; f.msg = e.message; }
      paint();
    }
    busy = false;
    const sch = m.querySelector('#up-sch')?.checked;
    store.set('own-up-sch', sch ? '1' : '0');
    await room();
    if (F.every(f => f.state === 'done')) {
      close();
      toast(`${made.length} video diunggah ke ${R.room.name}.`);
      if (sch && made.length) schedule(R.clips.filter(c => made.some(x => x.project === c.project && x.iid === c.iid)));
    } else paint();
  };
  const esck = e => { if (e.key === 'Escape') close(); };
  const close = () => { if (busy) return; document.removeEventListener('keydown', esck); F.forEach(f => URL.revokeObjectURL(f.url)); m.classList.remove('show'); setTimeout(() => { m.remove(); paintRoom(); }, 200); };
  document.addEventListener('keydown', esck);
  m.innerHTML = '<div class="np-card" role="dialog" aria-modal="true"></div>';
  document.body.appendChild(m);
  paint();
  requestAnimationFrame(() => m.classList.add('show'));
  m.addEventListener('click', e => {
    if (e.target === m || e.target.closest('[data-x]')) return close();
    const rm = e.target.closest('[data-rmf]');
    if (rm) { const [f] = F.splice(+rm.dataset.rmf, 1); URL.revokeObjectURL(f.url); return paint(); }
    const ai = e.target.closest('[data-ai]');
    if (ai) return genAI(+ai.dataset.ai);
    if (e.target.closest('#up-go')) return go();
  });
  m.addEventListener('input', e => {
    const k = e.target.dataset.k, i = e.target.dataset.i;
    if (!k) return;
    F[+i][k] = e.target.value;
    const c = m.querySelector(`[data-cnt="${k}-${i}"]`);
    if (c) c.textContent = `${e.target.value.length}/${k === 'title' ? 100 : 2200}`;
  });
  m.addEventListener('change', e => { if (e.target.id === 'up-in') { add([...e.target.files]); } });
  m.addEventListener('dragover', e => { e.preventDefault(); m.querySelector('#up-drop')?.classList.add('on'); });
  m.addEventListener('dragleave', e => { if (e.target.id === 'up-drop') e.target.classList.remove('on'); });
  m.addEventListener('drop', e => { e.preventDefault(); if (!busy) add([...e.dataTransfer.files]); });
}

/* Kalender simpel (modal, tanpa pindah halaman): jadwal posting Repliz per tanggal. Bawaan: hanya akun room ini; bisa semua akun. */
const ymd = d => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const norm = x => String(x || '').toLowerCase().replace(/[^a-z0-9]+/g, '');
function openCal() {
  const m = document.createElement('div');
  m.className = 'np-modal kc';
  const today = ymd(new Date());
  const K = { month: today.slice(0, 7), sel: today, mine: true, data: {} };
  const names = new Set(R.room.accounts.flatMap(a => [norm(a.name), norm(a.username)]).filter(Boolean));
  const posts = () => (K.data[K.month]?.posts || []).filter(p => !K.mine || names.has(norm(p.account)));
  const stC = p => p.status === 'posted' ? 'ok' : p.status === 'error' ? 'err' : '';
  const paint = () => {
    const [y, mo] = K.month.split('-').map(Number), first = new Date(y, mo - 1, 1), lead = (first.getDay() + 6) % 7;
    const P = posts(), byDay = {};
    for (const p of P) (byDay[p.date] ||= []).push(p);
    const days = [];
    for (let i = 0; i < 42; i++) { const d = new Date(y, mo - 1, 1 - lead + i); days.push(d); if (i >= 34 && d.getMonth() !== mo - 1) break; }
    const list = (byDay[K.sel] || []).slice().sort((a, b) => a.at - b.at);
    const loading = !K.data[K.month];
    m.querySelector('.np-card').innerHTML = `<div class="kc-h"><b>Kalender posting</b>
        <div class="seg"><button type="button" data-mine="1" class="${K.mine ? 'on' : ''}">Akun ini</button><button type="button" data-mine="0" class="${K.mine ? '' : 'on'}">Semua akun</button></div>
        <button type="button" class="np-x" data-x aria-label="Tutup">${ic('x')}</button></div>
      <div><div class="kc-nav"><button type="button" data-mv="-1" aria-label="Bulan sebelumnya">‹</button>
        <span>${first.toLocaleDateString('id-ID', { month: 'long', year: 'numeric' })}${loading ? ' <span class="spin"></span>' : ''}</span><button type="button" data-mv="1" aria-label="Bulan berikutnya">›</button></div>
        <div class="kc-g">${['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'].map(d => `<span>${d}</span>`).join('')}
          ${days.map(d => { const k = ymd(d), n = byDay[k] || [];
            return `<button type="button" class="kc-d${d.getMonth() !== mo - 1 ? ' out' : ''}${k === today ? ' today' : ''}${k === K.sel ? ' on' : ''}" data-d="${k}" title="${n.length} posting">
              <b>${d.getDate()}</b><i>${n.slice(0, 4).map(p => `<s class="${stC(p)}"></s>`).join('')}</i></button>`; }).join('')}</div></div>
      <div class="kc-l"><b>${new Date(K.sel + 'T00:00').toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long' })} · ${list.length} posting</b>
        <div class="kc-items">${list.length ? list.map(p => { const st = p.status === 'posted' ? '<span class="s-ok">Tayang</span>' : p.status === 'error' ? '<span class="s-err">Gagal</span>' : p.status === 'process' ? '<span class="s-sch">Sedang tayang</span>' : '<span class="s-sch">Terjadwal</span>';
            const inner = `<time>${esc(p.time)}</time><div><p title="${esc(p.title)}">${esc(p.title)}</p><small>${pfIcon(p.platform)}${esc(p.account)} · ${st}</small></div>`;
            return p.url ? `<a class="kc-it" href="${esc(p.url)}" target="_blank" rel="noopener">${inner}</a>` : `<div class="kc-it">${inner}</div>`; }).join('')
          : `<div class="kc-empty">${loading ? 'Memuat…' : 'Tidak ada posting di tanggal ini.'}</div>`}</div></div>`;
  };
  const load = async () => {
    if (K.data[K.month]) return paint();
    paint();
    try { K.data[K.month] = await api('upload_calendar', null, '&month=' + K.month); } catch (e) { toast(e.message); K.data[K.month] = { posts: [] }; }
    paint();
  };
  m.innerHTML = '<div class="np-card" role="dialog" aria-modal="true"></div>';
  document.body.appendChild(m);
  requestAnimationFrame(() => m.classList.add('show'));
  const close = () => { m.classList.remove('show'); setTimeout(() => m.remove(), 200); document.removeEventListener('keydown', esck); };
  const esck = e => { if (e.key === 'Escape') close(); };
  document.addEventListener('keydown', esck);
  m.addEventListener('click', e => {
    if (e.target === m || e.target.closest('[data-x]')) return close();
    const d = e.target.closest('[data-d]');
    if (d) { K.sel = d.dataset.d; if (K.sel.slice(0, 7) !== K.month) { K.month = K.sel.slice(0, 7); return load(); } return paint(); }
    const mv = e.target.closest('[data-mv]');
    if (mv) { const [y, mo] = K.month.split('-').map(Number), n = new Date(y, mo - 1 + +mv.dataset.mv, 1); K.month = ymd(n).slice(0, 7); K.sel = K.month === today.slice(0, 7) ? today : K.month + '-01'; return load(); }
    const mi = e.target.closest('[data-mine]');
    if (mi) { K.mine = mi.dataset.mine === '1'; paint(); }
  });
  load();
}

document.addEventListener('click', e => {
  const f = e.target.closest('[data-f]');
  if (e.target.closest('#cal-open')) return openCal();
  if (e.target.closest('#own-up')) return openUpload();
  if (e.target.closest('#room-clean')) { const l = R.clips.filter(cleanable); return l.length && cleanRoom(l, `Bersihkan ${l.length} clip yang file-nya sudah terhapus?`); }
  if (f) { flt = f.dataset.f; paintRoom(); document.getElementById('flt')?.scrollIntoView({ block: 'nearest' }); return; }
  if (e.target.closest('#sch-all')) return schedule(R.clips.filter(c => c.file && schedOf(c) === 'none'));
  const t = e.target.closest('.tile');
  if (t) { const c = R.clips.find(x => keyOf(x) === t.dataset.k); if (c) openDetail(c); }
});
// Realtime: akun yang baru ditambah / diganti di Repliz otomatis muncul (cek ulang tiap 20 detik & saat tab dibuka lagi)
document.addEventListener('visibilitychange', () => { if (!document.hidden) ACC ? room() : list(); });
if (!ACC) setInterval(() => { if (!document.hidden) list(); }, 20000);
ACC ? room() : list();
</script>
</body>
</html>
