<?php
// Arsip & Performa: semua video yang sudah diunggah lewat akun Repliz (BisaClip di laptop ini, anggota tim, dasbor Repliz)
// + statistik per video (views, like, komentar, share, simpan, durasi tonton, retensi) & grafik performa.
// API: archive (daftar), archive_stats (statistik, cache 15 mnt), archive_media (thumbnail & link asli, cache 1 jam).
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
<title>Arsip &amp; Performa · BisaClip</title>
<link rel="stylesheet" href="assets/app.css?v=<?= filemtime(__DIR__ . '/assets/app.css') ?>">
<style>
  /* Warna grafik (mode gelap, divalidasi: CVD ΔE ≥ 11, kontras ≥ 3:1 terhadap permukaan) — warna mengikuti platform, bukan urutan */
  :root { --pf-tiktok: #338ced; --pf-instagram: #e76624; --pf-youtube: #00a888; --pf-facebook: #d28e05; --viz: #338ced; --viz-soft: rgba(51, 140, 237, .16);
    --grid: rgba(255, 255, 255, .06); --axis: #8b93a1; }
  .wrap.dash { max-width: 1320px; }
  /* Header */
  .ph { display: flex; align-items: flex-end; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin: 4px 2px 18px; }
  .ph h1 { margin: 0; font-size: 24px; letter-spacing: -.015em; }
  .ph p { margin: 5px 0 0; font-size: 13px; color: var(--muted); }
  .ph .upd { display: flex; align-items: center; gap: 10px; font-size: 12px; color: var(--muted); }
  .ph .btn { height: 34px; }
  /* Toolbar filter */
  .tb { position: sticky; top: 0; z-index: 20; display: flex; gap: 8px; align-items: center; flex-wrap: wrap; padding: 10px 12px; margin-bottom: 16px;
    border: 1px solid var(--border); border-radius: 14px; background: rgba(18, 20, 23, .92); backdrop-filter: blur(10px); }
  .tb select, .tb .input { height: 34px; font-size: 13px; width: auto; }
  .tb .q { flex: 1 1 150px; min-width: 130px; padding-left: 32px;
    background: var(--surface-2) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='14' fill='none' stroke='%238a93a6' stroke-width='2' stroke-linecap='round'%3E%3Ccircle cx='6' cy='6' r='4.5'/%3E%3Cpath d='M9.5 9.5l3 3'/%3E%3C/svg%3E") no-repeat 11px center; }
  .tb .acc { flex: 0 1 230px; min-width: 170px; }
  .segc { display: inline-flex; gap: 2px; padding: 3px; border: 1px solid var(--border); border-radius: 10px; background: var(--surface-2); }
  .segc button { display: inline-flex; align-items: center; gap: 5px; height: 26px; padding: 0 10px; border: 0; border-radius: 7px; background: none; color: var(--muted); font: inherit; font-size: 12px; font-weight: 600; cursor: pointer; white-space: nowrap; }
  .segc button .pfi { width: 12px; height: 12px; }
  .segc button:hover { color: var(--text); }
  .segc button.on { background: var(--surface-3); color: var(--text); box-shadow: inset 0 0 0 1px var(--border-strong); }
  .tb .sp { flex: 1; }
  /* Progres pemuatan statistik */
  .ld { display: flex; align-items: center; gap: 10px; margin: -6px 2px 14px; font-size: 12px; color: var(--muted); }
  .ld[hidden] { display: none; }
  .ld .bar { flex: 0 0 160px; height: 4px; border-radius: 4px; background: var(--surface-3); overflow: hidden; }
  .ld .bar i { display: block; height: 100%; background: var(--viz); transition: width .3s; }
  /* KPI */
  .kpis { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 12px; margin-bottom: 16px; }
  .kpi { position: relative; overflow: hidden; padding: 14px 16px 12px; border: 1px solid var(--border); border-radius: 14px; background: var(--surface); }
  .at-retry { margin-left: 6px; padding: 2px 10px; border-radius: 999px; border: 1px solid var(--line, #333); background: transparent; color: inherit; font: inherit; font-size: 12px; cursor: pointer; }
  .at-retry:hover { background: rgba(255,255,255,.06); }
  .kpi small { display: block; font-size: 12px; font-weight: 600; color: var(--muted); }
  .kpi b { display: block; margin-top: 6px; font-size: 26px; font-weight: 800; letter-spacing: -.02em; font-variant-numeric: tabular-nums; line-height: 1.1; }
  .kpi span { display: block; margin-top: 4px; font-size: 11.5px; color: var(--muted); }
  .kpi svg { display: block; width: 100%; height: 30px; margin-top: 8px; }
  /* Kartu panel */
  .grid-a { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); gap: 12px; margin-bottom: 12px; }
  .grid-b { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 12px; margin-bottom: 12px; }
  .pn { padding: 16px 18px; border: 1px solid var(--border); border-radius: 14px; background: var(--surface); min-width: 0; }
  .pn-h { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 12px; flex-wrap: wrap; }
  .pn-h h2 { margin: 0; font-size: 14px; }
  .pn-h small { display: block; margin-top: 2px; font-size: 11.5px; color: var(--muted); font-weight: 500; }
  .chart { position: relative; }
  .chart svg { display: block; width: 100%; overflow: visible; }
  .tip { position: absolute; z-index: 5; pointer-events: none; min-width: 140px; padding: 8px 10px; border: 1px solid var(--border-strong); border-radius: 10px; background: #1b1e23;
    box-shadow: 0 10px 30px -10px rgba(0, 0, 0, .7); font-size: 12px; color: var(--text-2); line-height: 1.5; white-space: nowrap; }
  .tip b { color: var(--text); font-variant-numeric: tabular-nums; }
  .tip[hidden] { display: none; }
  .empty-c { display: grid; place-items: center; height: 200px; font-size: 12.5px; color: var(--muted); }
  /* Breakdown bar horizontal */
  .hb { display: grid; gap: 12px; }
  .hb-r { display: grid; gap: 6px; cursor: default; }
  .hb-l { display: flex; align-items: center; gap: 7px; font-size: 12.5px; color: var(--text-2); min-width: 0; }
  .hb-l .pfi { width: 13px; height: 13px; flex: none; }
  .hb-l .nm { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .hb-l .v { font-variant-numeric: tabular-nums; color: var(--text); font-weight: 700; }
  .hb-l .pc { width: 44px; text-align: right; font-variant-numeric: tabular-nums; color: var(--muted); }
  .hb-t { height: 8px; border-radius: 4px; background: var(--surface-2); overflow: hidden; }
  .hb-t i { display: block; height: 100%; border-radius: 4px; }
  .hb-r.lnk { cursor: pointer; }
  .hb-r.lnk:hover .nm { color: var(--text); }
  .av { flex: none; width: 20px; height: 20px; border-radius: 50%; background: var(--surface-3) center / cover; }
  /* Top video */
  .tv { display: grid; gap: 4px; }
  .tv-r { display: grid; grid-template-columns: 22px 40px minmax(0, 1fr) auto; gap: 10px; align-items: center; padding: 6px 6px; border-radius: 10px; cursor: pointer; }
  .tv-r:hover { background: var(--surface-2); }
  .tv-r .rk { font-size: 12px; font-weight: 800; color: var(--muted); text-align: center; }
  .tv-r .th { width: 40px; aspect-ratio: 3 / 4; border-radius: 6px; background: var(--surface-2) center / cover; }
  .tv-r .tx { min-width: 0; }
  .tv-r .tx b { display: block; font-size: 12.5px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .tv-r .tx small { display: flex; align-items: center; gap: 5px; font-size: 11px; color: var(--muted); overflow: hidden; white-space: nowrap; }
  .tv-r .tx small .pfi { width: 11px; height: 11px; flex: none; }
  .tv-r .v { text-align: right; font-size: 13px; font-weight: 800; font-variant-numeric: tabular-nums; }
  .tv-r .v small { display: block; font-size: 10.5px; font-weight: 500; color: var(--muted); }
  /* Semua video: tabel / grid */
  .tbl-wrap { overflow-x: auto; margin: 0 -18px; }
  table.vt { width: 100%; min-width: 880px; border-collapse: collapse; font-size: 12.5px; }
  .vt th { position: sticky; top: 0; padding: 9px 12px; text-align: right; font-size: 11px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: var(--muted);
    border-bottom: 1px solid var(--border); background: var(--surface); white-space: nowrap; cursor: pointer; user-select: none; }
  .vt th:first-child { text-align: left; padding-left: 18px; }
  .vt th.nos { cursor: default; }
  .vt th.on { color: var(--text); }
  .vt th .ar { display: inline-block; width: 10px; color: var(--accent-fg); }
  .vt td { padding: 9px 12px; text-align: right; border-bottom: 1px solid var(--border); font-variant-numeric: tabular-nums; color: var(--text-2); white-space: nowrap; }
  .vt td:first-child { text-align: left; padding-left: 18px; white-space: normal; }
  .vt th:last-child, .vt td:last-child { padding-right: 18px; }
  .vt tr { cursor: pointer; }
  .vt tbody tr:hover td { background: rgba(255, 255, 255, .025); }
  .vt .vid { display: grid; grid-template-columns: 34px minmax(0, 1fr); gap: 10px; align-items: center; min-width: 260px; }
  .vt .vid .th { width: 34px; aspect-ratio: 3 / 4; border-radius: 5px; background: var(--surface-2) center / cover; }
  .vt .vid b { display: block; max-width: 360px; color: var(--text); font-size: 12.5px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .vt .vid small { display: flex; align-items: center; gap: 5px; margin-top: 2px; color: var(--muted); font-size: 11px; }
  .vt .vid small .pfi { width: 11px; height: 11px; }
  .vt .strong { color: var(--text); font-weight: 700; }
  .vt .bad { display: inline-block; padding: 1px 7px; border-radius: 999px; background: rgba(229, 72, 77, .14); color: #ff8a80; font-size: 10.5px; font-weight: 700; }
  .vt .sk { display: inline-block; width: 36px; height: 10px; border-radius: 5px; background: var(--surface-3); }
  .vgrid { display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 12px; }
  .vc { display: grid; grid-template-rows: auto 1fr; overflow: hidden; padding: 0; border: 1px solid var(--border); border-radius: 12px; background: var(--surface-2); color: inherit; font: inherit; text-align: left; cursor: pointer; transition: border-color .15s; }
  .vc:hover { border-color: rgba(61, 139, 255, .5); }
  .vc .th { position: relative; aspect-ratio: 4 / 5; background: var(--surface-3) center / cover; }
  .vc .pf { position: absolute; left: 7px; top: 7px; display: inline-flex; align-items: center; gap: 4px; max-width: calc(100% - 14px); padding: 2px 8px 2px 5px; border-radius: 999px;
    background: rgba(0, 0, 0, .62); color: #fff; font-size: 10.5px; font-weight: 600; }
  .vc .pf .pfi { width: 11px; height: 11px; flex: none; }
  .vc .pf span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .vc .vw { position: absolute; left: 7px; bottom: 7px; padding: 2px 8px; border-radius: 999px; background: rgba(0, 0, 0, .62); color: #fff; font-size: 11.5px; font-weight: 800; font-variant-numeric: tabular-nums; }
  .vc .bd { padding: 9px 11px 11px; }
  .vc .bd b { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; font-size: 12.5px; line-height: 1.35; }
  .vc .bd small { display: block; margin-top: 5px; font-size: 11px; color: var(--muted); }
  .more { display: flex; justify-content: center; margin-top: 14px; }
  .nil { padding: 36px 12px; text-align: center; font-size: 13px; color: var(--muted); }
  /* Detail video */
  .vd .np-card { max-width: 860px; display: grid; grid-template-columns: 250px minmax(0, 1fr); gap: 20px; padding: 20px; }
  .vd .vth { width: 100%; aspect-ratio: 9 / 16; border-radius: 14px; background: var(--surface-2) center / cover; }
  .vd h3 { margin: 0 0 6px; font-size: 17px; line-height: 1.35; }
  .vd .who { display: flex; align-items: center; gap: 7px; font-size: 12.5px; color: var(--text-2); flex-wrap: wrap; }
  .vd .who .pfi { width: 14px; height: 14px; }
  .vd .cap { margin: 10px 0 0; font-size: 12.5px; color: var(--muted); line-height: 1.5; white-space: pre-wrap; max-height: 86px; overflow-y: auto; }
  .vd .g3 { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; margin-top: 14px; }
  .vd .m { padding: 10px 12px; border-radius: 12px; background: var(--surface-2); }
  .vd .m small { display: block; font-size: 11px; font-weight: 600; color: var(--muted); }
  .vd .m b { display: block; margin-top: 3px; font-size: 17px; font-variant-numeric: tabular-nums; }
  .vd .cc { margin-top: 14px; padding: 12px; border-radius: 12px; background: var(--surface-2); }
  .vd .cc h4 { margin: 0 0 6px; font-size: 12px; color: var(--text-2); }
  .vd .acts { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 14px; }
  .vd .upd { margin-top: 10px; font-size: 11px; color: var(--muted); }
  /* Tab halaman */
  .vtabs { display: flex; gap: 4px; margin: 0 2px 16px; border-bottom: 1px solid var(--border); }
  .vtabs button { position: relative; display: inline-flex; align-items: center; gap: 8px; height: 40px; padding: 0 14px; border: 0; background: none;
    color: var(--muted); font: inherit; font-size: 13.5px; font-weight: 600; cursor: pointer; }
  .vtabs button:hover { color: var(--text); }
  .vtabs button.on { color: var(--text); }
  .vtabs button.on::after { content: ''; position: absolute; left: 10px; right: 10px; bottom: -1px; height: 2px; border-radius: 2px; background: var(--viz); }
  .vtabs .cnt { padding: 1px 7px; border-radius: 999px; background: var(--surface-3); color: var(--text-2); font-size: 11px; font-weight: 700; font-variant-numeric: tabular-nums; }
  [data-view][hidden] { display: none !important; }
  /* Tab all-time */
  .at-bar { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 14px; }
  .at-bar p { margin: 0; font-size: 12.5px; color: var(--muted); }
  .at-k.kpis { grid-template-columns: 1.4fr repeat(4, minmax(0, 1fr)); }
  .at-k .kpi.hero b { font-size: 34px; }
  .at-k .kpi.hero { background: linear-gradient(160deg, rgba(51, 140, 237, .16), rgba(51, 140, 237, .02) 70%), var(--surface); border-color: rgba(51, 140, 237, .35); }
  .at-k .kpi .sk { display: block; width: 70%; height: 22px; margin-top: 8px; border-radius: 6px; background: var(--surface-3); }
  .lb { width: 100%; border-collapse: collapse; font-size: 12.5px; }
  .lb th { padding: 0 10px 9px; text-align: right; font-size: 11px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: var(--muted); border-bottom: 1px solid var(--border); white-space: nowrap; }
  .lb th:first-child, .lb td:first-child { text-align: left; padding-left: 0; }
  .lb th:nth-child(2), .lb td:nth-child(2) { text-align: left; }
  #v-all .grid-a { align-items: start; }
  .lb th:last-child, .lb td:last-child { padding-right: 0; }
  .lb td { padding: 10px; text-align: right; border-bottom: 1px solid var(--border); font-variant-numeric: tabular-nums; color: var(--text-2); white-space: nowrap; }
  .lb tbody tr:last-child td { border-bottom: 0; }
  .lb tr.lnk { cursor: pointer; }
  .lb tr.lnk:hover td { background: rgba(255, 255, 255, .025); }
  .lb .who { display: grid; grid-template-columns: 22px auto minmax(0, 1fr); gap: 9px; align-items: center; min-width: 200px; max-width: 320px; }
  .lb .who .av { width: 22px; height: 22px; }
  .lb .who .pfi { width: 13px; height: 13px; color: var(--muted); }
  .lb .who b { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--text); font-size: 12.5px; }
  .lb .who small { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--muted); font-size: 11px; }
  .lb .vw { min-width: 170px; }
  .lb .vw .row { display: flex; align-items: center; justify-content: flex-end; gap: 10px; }
  .lb .vw b { min-width: 52px; color: var(--text); }
  .lb .vw .tr { flex: 0 0 90px; height: 6px; border-radius: 3px; background: var(--surface-2); overflow: hidden; }
  .lb .vw .tr i { display: block; height: 100%; border-radius: 3px; }
  .lb .rk { width: 22px; padding-right: 0; color: var(--muted); font-weight: 800; text-align: left !important; }
  .idle { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-top: 14px; padding-top: 12px; border-top: 1px dashed var(--border); font-size: 12px; color: var(--muted); }
  .idle .chip { display: inline-flex; align-items: center; gap: 5px; padding: 3px 9px; border-radius: 999px; background: var(--surface-2); color: var(--text-2); }
  .idle .chip .pfi { width: 11px; height: 11px; }
  .pfs { display: grid; gap: 14px; }
  .pfs-r { display: grid; gap: 7px; }
  .pfs-h { display: flex; align-items: center; gap: 7px; font-size: 12.5px; color: var(--text-2); }
  .pfs-h .pfi { width: 14px; height: 14px; }
  .pfs-h b { margin-left: auto; color: var(--text); font-variant-numeric: tabular-nums; }
  .pfs-h .pc { width: 40px; text-align: right; color: var(--muted); font-variant-numeric: tabular-nums; }
  .pfs-m { display: flex; gap: 12px; font-size: 11.5px; color: var(--muted); font-variant-numeric: tabular-nums; }
  @media (max-width: 1100px) { .at-k.kpis { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
  @media (max-width: 1100px) { .kpis { grid-template-columns: repeat(3, minmax(0, 1fr)); } .grid-a, .grid-b { grid-template-columns: minmax(0, 1fr); } }
  @media (max-width: 640px) { .kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); } .kpi b { font-size: 21px; } .tb { position: static; }
    .vd .np-card { grid-template-columns: 1fr; } .vd .vth { max-width: 200px; margin: 0 auto; } .vd .g3 { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>
</head>
<body>
<div class="wrap dash">
  <header class="topbar">
    <a class="back" href="index.php" title="Kembali ke Beranda" aria-label="Kembali ke Beranda"><?= icon('arrow-left') ?></a>
    <a class="brand" href="index.php"><img src="assets/logo-96.png" alt=""><span><b>Bisa</b>Clip</span></a>
  </header>

  <div class="ph">
    <div><h1>Arsip &amp; Performa</h1><p>Performa semua akun media sosial yang terhubung ke Repliz.</p></div>
    <div class="upd"><span id="upd"></span><button class="btn sm" id="refresh" type="button"><?= icon('refresh') ?> Perbarui</button></div>
  </div>

  <nav class="vtabs" id="vtabs">
    <button type="button" data-t="all">Semua akun · all-time <span class="cnt" id="cnt-all"></span></button>
    <button type="button" data-t="rp">Unggahan lewat Repliz <span class="cnt" id="cnt-rp"></span></button>
  </nav>

  <div data-view="all" id="v-all">
    <div class="at-bar"><p id="at-sub">Memuat…</p><div class="segc" id="at-pf"></div></div>
    <div class="kpis at-k" id="at-k"></div>
    <div class="grid-a">
      <section class="pn">
        <div class="pn-h"><div><h2>Peringkat akun</h2><small>Berdasarkan total views semua video di akun</small></div></div>
        <div class="tbl-wrap" style="margin:0"><table class="lb" id="at-t"></table></div>
        <div class="idle" id="at-idle" hidden></div>
      </section>
      <section class="pn">
        <div class="pn-h"><div><h2>Per platform</h2><small>Bagian dari total views</small></div></div>
        <div class="pfs" id="at-pfs"></div>
      </section>
    </div>
  </div>

  <div data-view="rp" id="v-rp">

  <div class="tb" id="tb">
    <select class="input acc" id="f-acc" aria-label="Akun"></select>
    <div class="segc" id="f-pf" role="group" aria-label="Platform"></div>
    <div class="segc" id="f-range" role="group" aria-label="Rentang waktu"></div>
    <span class="sp"></span>
    <input class="input q" id="f-q" type="search" placeholder="Cari video…" autocomplete="off" aria-label="Cari video">
    <select class="input" id="f-st" aria-label="Status"><option value="posted">Tayang</option><option value="error">Gagal</option><option value="all">Semua status</option></select>
  </div>
  <div class="ld" id="ld" hidden><span class="spin"></span><span id="ld-t"></span><span class="bar"><i id="ld-b"></i></span></div>

  <div class="kpis" id="kpis"></div>

  <div class="grid-a">
    <section class="pn">
      <div class="pn-h"><div><h2 id="ts-title">Performa per tanggal posting</h2><small id="ts-sub"></small></div>
        <div class="segc" id="ts-m"><button type="button" data-m="views" class="on">Views</button><button type="button" data-m="likes">Like</button><button type="button" data-m="videos">Video</button></div></div>
      <div class="chart" id="ts"></div>
    </section>
    <section class="pn">
      <div class="pn-h"><div><h2>Views per platform</h2><small>Bagian dari total views video terfilter</small></div></div>
      <div class="hb" id="pfb"></div>
    </section>
  </div>
  <div class="grid-b">
    <section class="pn">
      <div class="pn-h"><div><h2>Akun teratas</h2><small>Total views; klik untuk memfilter akun itu</small></div></div>
      <div class="hb" id="accb"></div>
    </section>
    <section class="pn">
      <div class="pn-h"><div><h2>Video teratas</h2><small>Berdasarkan views</small></div></div>
      <div class="tv" id="topv"></div>
    </section>
  </div>

  <section class="pn">
    <div class="pn-h"><div><h2>Semua video</h2><small id="all-sub"></small></div>
      <div class="segc" id="vmode"><button type="button" data-v="table" class="on">Tabel</button><button type="button" data-v="grid">Grid</button></div></div>
    <div id="vlist"></div>
    <div class="more" id="more"></div>
  </section>
  </div>
</div>

<script src="assets/common.js?v=<?= filemtime(__DIR__ . '/assets/common.js') ?>"></script>
<script>
/* ---------- Data & filter ---------- */
const AR = { items: null, accounts: [], stats: {}, media: {}, mediaAcc: {}, shown: 25, busy: false, loading: false, loadedAt: 0,
  f: { acc: 'all', pf: 'all', range: '30', st: 'posted', q: '' }, sort: { k: 'ts', dir: -1 }, mode: 'table', metric: 'views' };
try { const s = JSON.parse(localStorage.getItem('ar2') || '{}'); Object.assign(AR.f, s.f || {}); if (s.mode) AR.mode = s.mode; if (s.sort) AR.sort = s.sort; } catch {}
const QS = new URLSearchParams(location.search);
if (QS.get('acc')) AR.f.acc = QS.get('acc');
AR.f.q = '';
const save = () => { try { localStorage.setItem('ar2', JSON.stringify({ f: { ...AR.f, q: '' }, mode: AR.mode, sort: AR.sort })); } catch {}
  history.replaceState(null, '', `arsip${AR.f.acc !== 'all' ? '?acc=' + encodeURIComponent(AR.f.acc) : ''}`); };
const PFN = { tiktok: 'TikTok', instagram: 'Instagram', youtube: 'YouTube', facebook: 'Facebook' };
const PFC = t => `var(--pf-${t})`;
const nf = new Intl.NumberFormat('id-ID'), cf = new Intl.NumberFormat('id-ID', { notation: 'compact', maximumFractionDigits: 1 });
const num = v => v == null ? '–' : v >= 10000 ? cf.format(v) : nf.format(Math.round(v));
const secs = v => v == null ? '–' : v >= 60 ? `${Math.floor(v / 60)}m ${Math.round(v % 60)}d` : `${(Math.round(v * 10) / 10).toString().replace('.', ',')} dtk`;
const pct = v => v == null || !isFinite(v) ? '–' : `${(Math.round(v * 1000) / 10).toString().replace('.', ',')}%`;
const accById = id => AR.accounts.find(a => a.id === id);
const day = ts => { const d = new Date(ts * 1000); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };
const dlabel = (k, opt = { day: 'numeric', month: 'short' }) => new Date(k + 'T00:00').toLocaleDateString('id-ID', opt);
// Statistik tiap platform diseragamkan
function norm(s) {
  if (!s) return null;
  const y = s.insight || {}, fv = y.video || {};   // Facebook: views / jangkauan / durasi tonton ada di insight & insight.video
  const views = s.views ?? y.views ?? fv.plays ?? null, likes = s.like ?? null, comments = s.comment ?? null, shares = s.share ?? y.shares ?? null, saves = s.favourite ?? s.saved ?? null;
  const eng = (likes || 0) + (comments || 0) + (shares || 0) + (saves || 0);
  return { views, likes, comments, shares, saves, reach: s.reach || y.reach || null, eng, er: views ? eng / views : null,
    watch: s.averageWatched ?? s.averageWatchTime ?? y.averageViewDuration ?? fv.averageWatchTime ?? null,
    full: s.fullWatchedRate ?? (y.averageViewPercentage != null ? y.averageViewPercentage / 100 : null), fullLabel: s.fullWatchedRate != null ? 'Ditonton sampai habis' : 'Rata-rata % ditonton',
    follows: s.newFollower ?? y.subscribersGained ?? fv.follows ?? null, retention: s.retention || fv.retention || null, daily: y.metrics || null, at: s._at, stale: !!s._stale };
}
const st = it => norm(AR.stats[it.post]);
const postUrl = it => {
  if (it.url) return it.url;
  if (AR.media[it.post]?.u) return AR.media[it.post].u;
  const u = (accById(it.acc)?.username || '').replace(/^@/, '');
  if (!it.post) return '';
  if (it.type === 'tiktok' && u) return `https://www.tiktok.com/@${u}/video/${it.post}`;
  if (it.type === 'youtube') return `https://youtube.com/shorts/${it.post}`;
  if (it.type === 'facebook') return `https://www.facebook.com/${it.post}`;
  if (it.type === 'instagram' && u) return `https://www.instagram.com/${u}/`;
  return '';
};
const thumbs = it => [AR.media[it.post]?.t, it.clip ? `api.php?action=clip_thumb&id=${it.clip.pid}&iid=${it.clip.iid}` : '', it.thumb].filter(Boolean);
const bg = it => { const t = thumbs(it); return t.length ? `style="background-image:${t.map(u => `url('${esc(u)}')`).join(',')}"` : ''; };
function inRange(it) {
  const r = AR.f.range;
  if (r === 'all') return true;
  if (r === 'month') { const m = new Date(); m.setDate(1); m.setHours(0, 0, 0, 0); return it.ts >= m / 1000; }
  return it.ts >= Date.now() / 1000 - +r * 86400;
}
function filtered() {
  const f = AR.f, q = f.q.trim().toLowerCase();
  return (AR.items || []).filter(it => (f.acc === 'all' || (f.acc === 'mine' ? it.mine : it.acc === f.acc)) && (f.pf === 'all' || it.type === f.pf)
    && (f.st === 'all' || it.status === f.st) && inRange(it) && (!q || `${it.title} ${it.text} ${it.acc_name}`.toLowerCase().includes(q)));
}

/* ---------- Toolbar ---------- */
function paintToolbar() {
  const items = AR.items || [], cnt = {};
  $('cnt-rp').textContent = items.filter(x => x.status === 'posted').length || '';
  // Angka di pilihan akun = jumlah video sesuai filter status (Tayang / Gagal / Semua status), sama dengan angka di tab
  const all = items.filter(x => AR.f.st === 'all' || x.status === AR.f.st);
  items.forEach(it => { cnt[it.acc] = cnt[it.acc] || 0; });
  all.forEach(it => { cnt[it.acc]++; });
  const stN = { posted: 'tayang', error: 'gagal', all: 'video' }[AR.f.st] || 'video';
  const accs = AR.accounts.filter(a => a.id in cnt).sort((a, b) => (a.type + a.name).localeCompare(b.type + b.name));
  $('f-acc').innerHTML = `<option value="all">Semua akun · ${nf.format(all.length)} ${stN}</option><option value="mine">Diunggah lewat BisaClip · ${nf.format(all.filter(x => x.mine).length)} ${stN}</option>`
    + Object.keys(PFN).map(t => { const g = accs.filter(a => a.type === t); return g.length ? `<optgroup label="${PFN[t]}">${g.map(a => `<option value="${a.id}">${esc(a.name)}${a.username && !/\s/.test(a.username) ? ' · @' + esc(a.username.replace(/^@/, '')) : ''} · ${nf.format(cnt[a.id])}</option>`).join('')}</optgroup>` : ''; }).join('');
  if (![...$('f-acc').options].some(o => o.value === AR.f.acc)) AR.f.acc = 'all';
  $('f-acc').value = AR.f.acc;
  $('f-pf').innerHTML = ['all', ...Object.keys(PFN).filter(t => all.some(x => x.type === t))]
    .map(t => `<button type="button" data-pf="${t}" class="${AR.f.pf === t ? 'on' : ''}">${t === 'all' ? 'Semua' : pfIcon(t) + PFN[t]}</button>`).join('');
  $('f-range').innerHTML = [['7', '7H'], ['30', '30H'], ['90', '90H'], ['month', 'Bulan ini'], ['all', 'Semua']]
    .map(([k, n]) => `<button type="button" data-r="${k}" class="${AR.f.range === k ? 'on' : ''}" title="${k === 'all' ? 'Semua waktu' : k === 'month' ? 'Bulan ini' : k + ' hari terakhir'}">${n}</button>`).join('');
  $('f-st').value = AR.f.st;
}
const changed = () => { save(); AR.shown = 25; paintToolbar(); paint(); };
$('f-acc').onchange = e => { AR.f.acc = e.target.value; changed(); };
$('f-st').onchange = e => { AR.f.st = e.target.value; changed(); };
$('f-pf').onclick = e => { const b = e.target.closest('[data-pf]'); if (b) { AR.f.pf = b.dataset.pf; changed(); } };
$('f-range').onclick = e => { const b = e.target.closest('[data-r]'); if (b) { AR.f.range = b.dataset.r; changed(); } };
let qT = 0;
$('f-q').oninput = e => { clearTimeout(qT); qT = setTimeout(() => { AR.f.q = e.target.value; AR.shown = 25; paint(); }, 200); };

/* ---------- Grafik ---------- */
// Deret per hari / minggu dari tanggal posting (views & like = jumlah statistik video yang diposting di hari itu)
function series(list) {
  const posted = list.filter(it => it.status === 'posted');
  if (!posted.length) return { keys: [], rows: [], week: false };
  const end = new Date(); end.setHours(0, 0, 0, 0);
  let start = new Date(Math.min(...posted.map(it => it.ts)) * 1000); start.setHours(0, 0, 0, 0);
  const r = AR.f.range;
  if (r !== 'all') { const s2 = new Date(end); r === 'month' ? s2.setDate(1) : s2.setDate(end.getDate() - (+r - 1)); start = s2; }
  const days = Math.round((end - start) / 864e5) + 1, week = days > 120;
  const keys = [];
  for (let d = new Date(start); d <= end; d.setDate(d.getDate() + (week ? 7 : 1))) keys.push(day(d / 1000));
  const idx = ts => { if (!week) return keys.indexOf(day(ts)); const k = Math.floor((new Date(day(ts) + 'T00:00') - start) / 864e5 / 7); return k < keys.length ? k : -1; };
  const rows = keys.map(k => ({ k, views: 0, likes: 0, videos: 0 }));
  posted.forEach(it => { const i = idx(it.ts); if (i < 0) return; const s = st(it); rows[i].videos++; rows[i].views += s?.views || 0; rows[i].likes += s?.likes || 0; });
  return { keys, rows, week };
}
const niceMax = v => { if (v <= 0) return 1; const p = 10 ** Math.floor(Math.log10(v)), n = v / p; return (n <= 1 ? 1 : n <= 2 ? 2 : n <= 5 ? 5 : 10) * p; };
function barChart(el, S, metric) {
  const rows = S.rows;
  if (!rows.length || !rows.some(r => r[metric])) { el.innerHTML = '<div class="empty-c">Belum ada data di rentang ini.</div>'; return; }
  const W = Math.max(320, el.clientWidth || 600), H = 230, L = 44, R = 8, T = 10, B = 26, n = rows.length;
  const max = niceMax(Math.max(...rows.map(r => r[metric]))), bw = (W - L - R) / n, gap = Math.min(4, bw * 0.25), w = Math.max(1, bw - gap);
  const Y = v => T + (H - T - B) * (1 - v / max);
  const ticks = [0, .25, .5, .75, 1].map(f => f * max);
  const every = Math.ceil(n / Math.max(2, Math.floor((W - L) / 64)));
  const bars = rows.map((r, i) => { const v = r[metric], x = L + i * bw + gap / 2, y = Y(v), h = H - B - y;
    return v > 0 ? `<path d="M${x},${H - B} V${y + Math.min(4, h)} Q${x},${y} ${x + Math.min(4, w / 2)},${y} H${x + w - Math.min(4, w / 2)} Q${x + w},${y} ${x + w},${y + Math.min(4, h)} V${H - B} Z" fill="var(--viz)"/>` : ''; }).join('');
  el.innerHTML = `<svg viewBox="0 0 ${W} ${H}" height="${H}" role="img" aria-label="Grafik ${metric} per tanggal">
    ${ticks.map(t => `<line x1="${L}" x2="${W - R}" y1="${Y(t)}" y2="${Y(t)}" stroke="var(--grid)"/><text x="${L - 8}" y="${Y(t) + 4}" text-anchor="end" font-size="10.5" fill="var(--axis)">${num(t)}</text>`).join('')}
    ${bars}
    ${rows.map((r, i) => i % every === 0 ? `<text x="${L + i * bw + bw / 2}" y="${H - 8}" text-anchor="middle" font-size="10.5" fill="var(--axis)">${dlabel(r.k)}</text>` : '').join('')}
    <line id="ts-hl" x1="0" x2="0" y1="${T}" y2="${H - B}" stroke="rgba(255,255,255,.25)" visibility="hidden"/>
    ${rows.map((r, i) => `<rect data-i="${i}" x="${L + i * bw}" y="${T}" width="${bw}" height="${H - T - B}" fill="transparent"/>`).join('')}
  </svg><div class="tip" id="ts-tip" hidden></div>`;
  const tip = el.querySelector('#ts-tip'), hl = el.querySelector('#ts-hl'), svg = el.querySelector('svg');
  svg.onmousemove = e => {
    const rc = e.target.closest('[data-i]');
    if (!rc) { tip.hidden = true; hl.setAttribute('visibility', 'hidden'); return; }
    const r = rows[+rc.dataset.i], sx = svg.getBoundingClientRect().width / W, cx = (L + +rc.dataset.i * bw + bw / 2);
    hl.setAttribute('x1', cx); hl.setAttribute('x2', cx); hl.setAttribute('visibility', 'visible');
    tip.innerHTML = `<div>${S.week ? 'Minggu ' : ''}${dlabel(r.k, { weekday: S.week ? undefined : 'short', day: 'numeric', month: 'short', year: 'numeric' })}</div>
      <div>Views <b>${nf.format(r.views)}</b></div><div>Like <b>${nf.format(r.likes)}</b></div><div>Video diposting <b>${r.videos}</b></div>`;
    tip.hidden = false;
    const x = cx * sx;
    tip.style.left = Math.min(el.clientWidth - tip.offsetWidth - 4, Math.max(0, x + 12)) + 'px';
    tip.style.top = '8px';
  };
  svg.onmouseleave = () => { tip.hidden = true; hl.setAttribute('visibility', 'hidden'); };
}
function spark(vals) {
  if (vals.length < 2 || !vals.some(v => v)) return '<svg viewBox="0 0 100 30"></svg>';
  const max = Math.max(...vals) || 1, X = i => i / (vals.length - 1) * 100, Y = v => 27 - v / max * 24;
  const d = vals.map((v, i) => `${i ? 'L' : 'M'}${X(i).toFixed(2)},${Y(v).toFixed(2)}`).join('');
  return `<svg viewBox="0 0 100 30" preserveAspectRatio="none"><path d="${d} L100,30 L0,30 Z" fill="var(--viz-soft)"/><path d="${d}" fill="none" stroke="var(--viz)" stroke-width="1.6" vector-effect="non-scaling-stroke"/></svg>`;
}
function hbars(el, rows, fmt, empty) {
  if (!rows.length || !rows.some(r => r.v)) { el.innerHTML = `<div class="empty-c" style="height:120px">${empty}</div>`; return; }
  const max = Math.max(...rows.map(r => r.v)) || 1, tot = rows.reduce((a, r) => a + r.v, 0) || 1;
  el.innerHTML = rows.map(r => `<div class="hb-r${r.acc ? ' lnk' : ''}" ${r.acc ? `data-acc="${esc(r.acc)}"` : ''} title="${esc(r.name)}: ${nf.format(r.v)} views (${pct(r.v / tot)})">
    <div class="hb-l">${r.icon}<span class="nm">${esc(r.name)}</span><span class="v">${fmt(r.v)}</span><span class="pc">${pct(r.v / tot)}</span></div>
    <div class="hb-t"><i style="width:${Math.max(1.5, r.v / max * 100)}%;background:${r.color}"></i></div></div>`).join('');
}

/* ---------- Render ---------- */
function paint() {
  if (!AR.items) return;
  const list = filtered(), posted = list.filter(x => x.status === 'posted'), S = posted.map(st).filter(Boolean);
  const sum = k => S.reduce((a, s) => a + (s[k] || 0), 0), withW = S.filter(s => s.watch != null);
  const views = sum('views'), eng = sum('eng'), ser = series(list);
  const kv = k => ser.rows.map(r => r[k]);
  // KPI
  $('kpis').innerHTML = [
    ['Video', nf.format(posted.length), list.length > posted.length ? `${list.length - posted.length} gagal` : `${new Set(posted.map(x => x.acc)).size} akun`, kv('videos')],
    ['Total views', num(views), posted.length ? `rata-rata ${num(views / Math.max(1, S.length))} / video` : '–', kv('views')],
    ['Engagement rate', pct(views ? eng / views : null), `${num(eng)} like, komentar, share & simpan`, null],
    ['Rata-rata ditonton', withW.length ? secs(withW.reduce((a, s) => a + s.watch, 0) / withW.length) : '–', `${withW.length} video dengan data durasi`, null],
    ['Like', num(sum('likes')), `${num(sum('comments'))} komentar · ${num(sum('shares'))} share`, kv('likes')],
  ].map(([k, v, s, sp]) => `<div class="kpi"><small>${k}</small><b>${v}</b><span>${s}</span>${sp ? spark(sp) : ''}</div>`).join('');
  // Grafik waktu
  const mN = { views: 'Views', likes: 'Like', videos: 'Video' }[AR.metric];
  $('ts-title').textContent = `${mN} per tanggal posting`;
  $('ts-sub').textContent = `${ser.week ? 'Per minggu' : 'Per hari'} · ${AR.metric === 'videos' ? 'jumlah video yang diposting' : 'statistik video yang diposting pada tanggal itu'}`;
  barChart($('ts'), ser, AR.metric);
  // Breakdown platform (warna mengikuti platform)
  const byPf = {};
  posted.forEach(it => { byPf[it.type] = (byPf[it.type] || 0) + (st(it)?.views || 0); });
  hbars($('pfb'), Object.keys(PFN).filter(t => posted.some(x => x.type === t)).map(t => ({ name: PFN[t], v: byPf[t] || 0, icon: pfIcon(t), color: PFC(t) })).sort((a, b) => b.v - a.v),
    num, 'Belum ada statistik.');
  // Akun teratas (satu warna: urutan besaran)
  const byAcc = {};
  posted.forEach(it => { byAcc[it.acc] = (byAcc[it.acc] || 0) + (st(it)?.views || 0); });
  hbars($('accb'), Object.entries(byAcc).sort((a, b) => b[1] - a[1]).slice(0, 6).map(([id, v]) => { const a = accById(id), it = posted.find(x => x.acc === id);
    return { name: a?.name || it?.acc_name || 'Akun', v, acc: id, color: 'var(--viz)', icon: `<span class="av" ${a?.picture ? `style="background-image:url('${esc(a.picture)}')"` : ''}></span>${pfIcon(it?.type)}` }; }),
    num, 'Belum ada statistik.');
  // Video teratas
  const top = posted.filter(it => st(it)?.views).sort((a, b) => st(b).views - st(a).views).slice(0, 5);
  $('topv').innerHTML = top.length ? top.map((it, i) => { const s = st(it), a = accById(it.acc);
    return `<div class="tv-r" data-sid="${esc(it.sid)}"><span class="rk">${i + 1}</span><span class="th" ${bg(it)}></span>
      <span class="tx"><b title="${esc(it.title)}">${esc(it.title)}</b><small>${pfIcon(it.type)}${esc(a?.name || it.acc_name)} · ${dlabel(day(it.ts))}</small></span>
      <span class="v">${num(s.views)}<small>ER ${pct(s.er)}</small></span></div>`; }).join('') : '<div class="empty-c" style="height:120px">Belum ada statistik.</div>';
  paintList(list);
  const need = posted.filter(x => x.post), have = need.filter(x => x.post in AR.stats).length;
  $('ld').hidden = have >= need.length;
  $('ld-t').textContent = `Memuat statistik ${have}/${need.length} video…`;
  $('ld-b').style.width = (need.length ? have / need.length * 100 : 100) + '%';
  $('upd').textContent = AR.loadedAt ? `Diperbarui ${new Date(AR.loadedAt).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })} · statistik tiap 15 menit` : '';
  fetchStats(posted);
}
const COLS = [['video', 'Video', null], ['ts', 'Tanggal', it => it.ts], ['views', 'Views', it => st(it)?.views], ['likes', 'Like', it => st(it)?.likes],
  ['comments', 'Komentar', it => st(it)?.comments], ['shares', 'Share', it => st(it)?.shares], ['saves', 'Simpan', it => st(it)?.saves],
  ['er', 'Eng. rate', it => st(it)?.er], ['watch', 'Rata-rata tonton', it => st(it)?.watch], ['full', '% ditonton', it => st(it)?.full]];
function paintList(list) {
  const col = COLS.find(c => c[0] === AR.sort.k) || COLS[1], get = col[2] || (it => it.ts);
  const rows = [...list].sort((a, b) => ((get(a) ?? -1) - (get(b) ?? -1)) * AR.sort.dir || b.ts - a.ts);
  const shown = rows.slice(0, AR.shown);
  $('all-sub').textContent = `${nf.format(list.length)} video · klik untuk detail`;
  $('vmode').querySelectorAll('[data-v]').forEach(b => b.classList.toggle('on', b.dataset.v === AR.mode));
  if (!shown.length) { $('vlist').innerHTML = '<div class="nil">Tidak ada video untuk filter ini.</div>'; $('more').innerHTML = ''; return; }
  const cell = (it, v, f) => it.status !== 'posted' ? '' : !(it.post in AR.stats) ? '<span class="sk"></span>' : f(v);
  $('vlist').innerHTML = AR.mode === 'table' ? `<div class="tbl-wrap"><table class="vt"><thead><tr>${COLS.map(([k, n, g]) =>
      `<th data-k="${k}" class="${g ? '' : 'nos'}${AR.sort.k === k ? ' on' : ''}">${n} <span class="ar">${AR.sort.k === k ? (AR.sort.dir < 0 ? '↓' : '↑') : ''}</span></th>`).join('')}</tr></thead>
    <tbody>${shown.map(it => { const s = st(it) || {}, a = accById(it.acc), d = new Date(it.ts * 1000);
      return `<tr data-sid="${esc(it.sid)}"><td><div class="vid"><span class="th" ${bg(it)}></span><div><b title="${esc(it.title)}">${esc(it.title)}</b>
          <small>${pfIcon(it.type)}${esc(a?.name || it.acc_name)}${it.mine ? ' · BisaClip' : ''}${it.status === 'error' ? ' · <span class="bad">Gagal</span>' : ''}</small></div></div></td>
        <td>${d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: '2-digit' })} <span style="color:var(--muted)">${d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })}</span></td>
        <td class="strong">${cell(it, s.views, num)}</td><td>${cell(it, s.likes, num)}</td><td>${cell(it, s.comments, num)}</td><td>${cell(it, s.shares, num)}</td>
        <td>${cell(it, s.saves, num)}</td><td>${cell(it, s.er, pct)}</td><td>${cell(it, s.watch, secs)}</td><td>${cell(it, s.full, pct)}</td></tr>`; }).join('')}</tbody></table></div>`
    : `<div class="vgrid">${shown.map(it => { const s = st(it), a = accById(it.acc);
      return `<button type="button" class="vc" data-sid="${esc(it.sid)}"><div class="th" ${bg(it)}><span class="pf">${pfIcon(it.type)}<span>${esc(a?.name || it.acc_name)}</span></span>
        ${s?.views != null ? `<span class="vw">${num(s.views)} views</span>` : ''}</div><div class="bd"><b title="${esc(it.title)}">${esc(it.title)}</b>
        <small>${dlabel(day(it.ts), { day: 'numeric', month: 'short', year: 'numeric' })}${s ? ` · ♥ ${num(s.likes)} · ER ${pct(s.er)}` : ''}</small></div></button>`; }).join('')}</div>`;
  $('more').innerHTML = rows.length > AR.shown ? `<button class="btn" id="more-btn" type="button">Tampilkan lebih banyak (${rows.length - AR.shown} lagi)</button>` : '';
  fetchMedia(shown);
}
$('vlist').onclick = e => {
  const th = e.target.closest('th[data-k]');
  if (th) { if (th.classList.contains('nos')) return; AR.sort = AR.sort.k === th.dataset.k ? { k: th.dataset.k, dir: -AR.sort.dir } : { k: th.dataset.k, dir: -1 }; save(); return paintList(filtered()); }
  const r = e.target.closest('[data-sid]');
  if (r) openVideo(AR.items.find(x => x.sid === r.dataset.sid));
};
$('topv').onclick = e => { const r = e.target.closest('[data-sid]'); if (r) openVideo(AR.items.find(x => x.sid === r.dataset.sid)); };
$('accb').onclick = e => { const r = e.target.closest('[data-acc]'); if (r) { AR.f.acc = r.dataset.acc; changed(); window.scrollTo({ top: 0, behavior: 'smooth' }); } };
$('more').onclick = e => { if (e.target.closest('#more-btn')) { AR.shown += 25; paintList(filtered()); } };
$('vmode').onclick = e => { const b = e.target.closest('[data-v]'); if (b) { AR.mode = b.dataset.v; save(); paintList(filtered()); } };
$('ts-m').onclick = e => { const b = e.target.closest('[data-m]'); if (!b) return; AR.metric = b.dataset.m; $('ts-m').querySelectorAll('[data-m]').forEach(x => x.classList.toggle('on', x === b)); paint(); };
let rzT = 0;
addEventListener('resize', () => { clearTimeout(rzT); rzT = setTimeout(() => AR.items && barChart($('ts'), series(filtered()), AR.metric), 150); });

/* ---------- Pemuatan ---------- */
// Statistik semua video terfilter diambil bertahap (12 per permintaan; cache server 15 menit), grafik & tabel diperbarui tiap tahap
async function fetchStats(posted) {
  if (AR.busy) return;
  const want = posted.filter(it => it.post && !(it.post in AR.stats));
  if (!want.length) return;
  AR.busy = true;
  try {
    for (let i = 0; i < want.length; i += 12) {
      const batch = want.slice(i, i + 12);
      let r = null;
      for (let t = 0; t < 2 && !r; t++) {
        try { r = await api('archive_stats', { items: batch.map(it => ({ post: it.post, acc: it.acc })), fresh: !!AR.freshStats }, '', { quiet: true }); }
        catch { await new Promise(ok => setTimeout(ok, 1500)); }
      }
      batch.forEach(it => { AR.stats[it.post] = r?.stats?.[it.post] ?? null; });
      paint();
    }
  } finally { AR.busy = false; AR.freshStats = false; }
  paint(); // filter mungkin berubah selama memuat: ambil sisanya
}
async function fetchMedia(shown) {
  const accs = [...new Set(shown.filter(it => it.post && !AR.media[it.post]).map(it => it.acc))].filter(a => !AR.mediaAcc[a]);
  if (!accs.length) return;
  accs.forEach(a => { AR.mediaAcc[a] = true; });
  try {
    const r = await api('archive_media', { accs }, '', { quiet: true });
    let got = false;
    for (const m of Object.values(r.media || {})) for (const [k, v] of Object.entries(m || {})) { AR.media[k] = v; got = true; }
    if (got) { paintList(filtered()); const top = $('topv'); if (top) paint(); }
  } catch {}
}
async function load(refresh) {
  if (AR.loading) return;
  AR.loading = true;
  if (!AR.items) $('vlist').innerHTML = '<div class="nil"><span class="spin"></span> Memuat arsip dari Repliz…</div>';
  try {
    let r;
    try { r = await api('archive', null, refresh ? '&fresh=1' : '', { quiet: true }); }
    catch { await new Promise(ok => setTimeout(ok, 2000)); r = await api('archive', null, refresh ? '&fresh=1' : ''); }
    AR.items = r.items; AR.accounts = r.accounts; AR.loadedAt = Date.now();
    if (refresh) { AR.stats = {}; AR.freshStats = true; }   // Perbarui: statistik semua video diambil ulang dari Repliz
    paintToolbar(); paint(); loadAlltime(false);
  } catch (e) { $('vlist').innerHTML = `<div class="nil">${esc(e.message)}</div>`; }
  AR.loading = false;
}
$('refresh').onclick = async () => {
  const b = $('refresh');
  if (b.disabled) return;
  b.disabled = true; b.classList.add('busy');
  const html = b.innerHTML;
  b.innerHTML = '<span class="spin"></span> Memperbarui…';
  try {
    // Total per akun masih dimuat (mis. sejak halaman dibuka): tunggu selesai, lalu muat ulang dari Repliz
    while (AT.busy || AR.loading || AR.busy) await new Promise(r => setTimeout(r, 400));
    AT.busy = true;   // cegah load() memulai pemuatan cache sendiri; dilepas sebelum loadAlltime(true)
    await load(true);
    AT.busy = false;
    await loadAlltime(true);
    toast(AT.err ? `Diperbarui, ${AT.err} akun gagal` : 'Data arsip diperbarui');
  } finally { AT.busy = false; b.disabled = false; b.classList.remove('busy'); b.innerHTML = html; }
};

/* ---------- Total semua akun (all-time) ----------
   Semua video di tiap akun yang terhubung ke Repliz (bukan hanya yang diunggah lewat Repliz / BisaClip), dijumlahkan per akun di server
   (archive_alltime, cache 6 jam). Dimuat per akun, 3 sekaligus. */
const AT = { data: {}, busy: false, pf: 'all', err: 0, failed: [] };
async function loadAlltime(fresh, only) {
  if (AT.busy || !AR.accounts.length) return;
  AT.busy = true; AT.err = 0;
  const retryIds = only || [];
  AT.failed = [];
  // Saat diperbarui, angka lama tetap tampil sampai angka baru masuk (tidak kosong kalau ada akun yang gagal)
  const queue = AR.accounts.map(a => a.id).filter(id => only ? retryIds.includes(id) : (fresh || !AT.data[id]));
  AT.n = queue.length; AT.doneN = 0;
  const worker = async () => {
    while (queue.length) {
      const id = queue.shift();
      let ok = false;
      for (let t = 0; t < 3 && !ok; t++) {   // gagal sesaat (Repliz sibuk / jaringan): coba lagi sampai 3x
        try { AT.data[id] = await api('archive_alltime', { acc: id, fresh: !!fresh && t === 0 }, '', { quiet: true }); ok = true; }
        catch { await new Promise(r => setTimeout(r, 2000 * (t + 1))); }
      }
      if (!ok) { AT.err++; AT.failed.push(id); }
      AT.doneN++;
      paintAT();
    }
  };
  try { await Promise.all([worker(), worker(), worker()]); } finally { AT.busy = false; paintAT(); }
}
function paintAT() {
  const accs = AR.accounts.filter(a => AT.pf === 'all' || a.type === AT.pf);
  const rows = accs.map(a => ({ a, d: AT.data[a.id] })).filter(r => r.d);
  const sum = (k, list = rows) => list.reduce((t, r) => t + (r.d[k] || 0), 0);
  const total = AR.accounts.length, loading = AT.busy && AT.doneN < AT.n, done = AT.doneN, prog = AT.n;
  $('cnt-all').textContent = total || '';
  $('at-pf').innerHTML = ['all', ...Object.keys(PFN).filter(t => AR.accounts.some(a => a.type === t))]
    .map(t => `<button type="button" data-pf="${t}" class="${AT.pf === t ? 'on' : ''}">${t === 'all' ? 'Semua' : pfIcon(t) + PFN[t]}</button>`).join('');
  const last = Math.max(0, ...Object.values(AT.data).map(d => d.at || 0));
  $('at-sub').innerHTML = loading ? `<span class="spin"></span> Membaca semua video di ${prog} akun… ${done}/${prog}`
    : `Semua video di ${total} akun, termasuk yang tidak diunggah lewat Repliz${last ? ` · data ${new Date(last * 1000).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })}, diperbarui tiap 6 jam` : ''}${AT.err && !AT.busy ? ` · ${AT.err} akun gagal diperbarui${AT.failed.some(id => AT.data[id]) ? ' (angka terakhir ditampilkan)' : ''} <button type="button" class="at-retry" id="at-retry">Coba lagi</button>` : ''}`;
  // KPI
  const views = sum('views'), eng = sum('likes') + sum('comments') + sum('shares') + sum('saves'), active = rows.filter(r => r.d.videos > 0);
  const k = (lbl, v, sub, cls = '') => `<div class="kpi ${cls}"><small>${lbl}</small>${rows.length ? `<b>${v}</b>` : '<i class="sk"></i>'}<span>${rows.length ? sub : '&nbsp;'}</span></div>`;
  $('at-k').innerHTML = k('Total views', num(views), `${active.length} akun aktif · rata-rata ${num(views / Math.max(1, sum('videos')))} / video`, 'hero')
    + k('Like', num(sum('likes')), `engagement rate ${pct(views ? eng / views : null)}`)
    + k('Komentar & share', num(sum('comments') + sum('shares')), `${num(sum('comments'))} komentar · ${num(sum('shares'))} share`)
    + k('Followers', num(sum('followers')), 'subscriber & followers saat ini')
    + k('Video', nf.format(sum('videos')), `di ${active.length} akun`);
  // Peringkat akun (aktif saja); akun tanpa video dirangkum di bawah
  const ranked = active.sort((x, y) => (y.d.views || 0) - (x.d.views || 0)), maxV = ranked[0]?.d.views || 1;
  $('at-t').innerHTML = ranked.length ? `<thead><tr><th class="rk">#</th><th>Akun</th><th>Views</th><th>Like</th><th>Followers</th><th>Video</th></tr></thead><tbody>`
    + ranked.map(({ a, d }, i) => { const uname = a.username && !/\s/.test(a.username) ? '@' + a.username.replace(/^@/, '') : PFN[a.type];
      const lnk = [...$('f-acc').options].some(o => o.value === a.id);
      return `<tr class="${lnk ? 'lnk' : ''}" data-acc="${esc(a.id)}" ${lnk ? 'title="Lihat unggahan Repliz akun ini"' : ''}><td class="rk">${i + 1}</td>
        <td><span class="who"><span class="av" ${a.picture ? `style="background-image:url('${esc(a.picture)}')"` : ''}></span>${pfIcon(a.type)}<span><b>${esc(a.name || a.username)}</b><small>${esc(uname)}</small></span></span></td>
        <td class="vw"><span class="row"><span class="tr"><i style="width:${Math.max(2, d.views / maxV * 100)}%;background:${PFC(a.type)}"></i></span><b>${num(d.views)}</b></span></td>
        <td>${num(d.likes)}</td><td>${num(d.followers)}</td><td>${nf.format(d.videos)}</td></tr>`; }).join('') + '</tbody>'
    : `<tbody><tr><td class="nil">${loading ? '<span class="spin"></span> Memuat…' : 'Belum ada akun dengan video.'}</td></tr></tbody>`;
  const idle = rows.filter(r => !r.d.videos);
  $('at-idle').hidden = !idle.length;
  $('at-idle').innerHTML = `Belum ada video (${idle.length}):` + idle.map(({ a }) => `<span class="chip">${pfIcon(a.type)}${esc(a.username && !/\s/.test(a.username) ? '@' + a.username.replace(/^@/, '') : a.name)}</span>`).join('');
  // Per platform (warna mengikuti platform)
  const pfs = Object.keys(PFN).map(t => { const r = rows.filter(x => x.a.type === t); return { t, r, v: sum('views', r) }; }).filter(x => x.r.length).sort((a, b) => b.v - a.v);
  $('at-pfs').innerHTML = pfs.length ? pfs.map(({ t, r, v }) => `<div class="pfs-r"><div class="pfs-h">${pfIcon(t)}${PFN[t]}<b>${num(v)}</b><span class="pc">${pct(views ? v / views : 0)}</span></div>
      <div class="hb-t"><i style="width:${views ? Math.max(1, v / views * 100) : 0}%;background:${PFC(t)}"></i></div>
      <div class="pfs-m"><span>${r.length} akun</span><span>${nf.format(sum('videos', r))} video</span><span>${num(sum('followers', r))} followers</span><span>${num(sum('likes', r))} like</span></div></div>`).join('')
    : '<div class="empty-c" style="height:120px">Memuat…</div>';
}
$('at-sub').onclick = e => { if (e.target.closest('#at-retry')) loadAlltime(true, AT.failed.slice()); };
$('at-pf').onclick = e => { const b = e.target.closest('[data-pf]'); if (b) { AT.pf = b.dataset.pf; paintAT(); } };
$('at-t').onclick = e => { const r = e.target.closest('tr.lnk'); if (!r) return; AR.f.acc = r.dataset.acc; changed(); setTab('rp'); };
/* Tab: all-time / unggahan Repliz (diingat di browser) */
function setTab(t) {
  AR.tab = t;
  document.querySelectorAll('[data-view]').forEach(v => { v.hidden = v.dataset.view !== t; });
  $('vtabs').querySelectorAll('[data-t]').forEach(b => b.classList.toggle('on', b.dataset.t === t));
  try { localStorage.setItem('ar-tab', t); } catch {}
  $('upd').hidden = t !== 'rp';
  if (t === 'rp' && AR.items) { paint(); barChart($('ts'), series(filtered()), AR.metric); }
  window.scrollTo({ top: 0 });
}
$('vtabs').onclick = e => { const b = e.target.closest('[data-t]'); if (b) setTab(b.dataset.t); };
setTab(QS.get('acc') ? 'rp' : (localStorage.getItem('ar-tab') || 'all'));

/* ---------- Detail video ---------- */
function lineChart(pts, fmtY) {
  if (!pts.length) return '';
  const W = 600, H = 120, P = 6, xs = pts.map(p => p[0]), ys = pts.map(p => p[1]);
  const x0 = Math.min(...xs), x1 = Math.max(...xs) || 1, y1 = Math.max(...ys, 0.0001);
  const X = x => P + (x - x0) / Math.max(1e-9, x1 - x0) * (W - 2 * P), Y = y => H - P - y / y1 * (H - 2 * P);
  const d = pts.map((p, i) => `${i ? 'L' : 'M'}${X(p[0]).toFixed(1)},${Y(p[1]).toFixed(1)}`).join('');
  return `<svg viewBox="0 0 ${W} ${H}" preserveAspectRatio="none" style="display:block;width:100%;height:120px"><path d="${d} L${X(pts.at(-1)[0])},${H - P} L${X(pts[0][0])},${H - P} Z" fill="var(--viz-soft)"/>
    <path d="${d}" fill="none" stroke="var(--viz)" stroke-width="2" vector-effect="non-scaling-stroke"/></svg>
    <div style="display:flex;justify-content:space-between;font-size:10.5px;color:var(--muted);margin-top:4px"><span>${fmtY(pts[0])}</span><span>${fmtY(pts.at(-1))}</span></div>`;
}
function openVideo(it) {
  if (!it) return;
  const s = st(it), a = accById(it.acc), url = postUrl(it), d = new Date(it.ts * 1000);
  const m = document.createElement('div');
  m.className = 'np-modal vd';
  const box = (k, v) => `<div class="m"><small>${k}</small><b>${v}</b></div>`;
  const ret = s?.retention?.length ? [...s.retention].sort((p, q) => p.second - q.second).map(r => [r.second, r.percentage]) : [];
  const daily = s?.daily?.length ? s.daily.map((r, i) => [i, r.views || 0]) : [];
  m.innerHTML = `<div class="np-card" role="dialog" aria-modal="true">
    <div class="vth" ${bg(it)}></div>
    <div style="min-width:0"><div style="display:flex;justify-content:space-between;gap:10px"><h3>${esc(it.title)}</h3><button type="button" class="np-x" data-x aria-label="Tutup">${ic('x')}</button></div>
      <div class="who">${pfIcon(it.type)}<b>${esc(a?.name || it.acc_name)}</b>${a?.username ? `<span>@${esc(a.username.replace(/^@/, ''))}</span>` : ''}<span>· ${d.toLocaleString('id-ID', { weekday: 'short', day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit' })}</span>
        ${it.status === 'error' ? '<span class="pill" style="color:#ff8a80">Gagal diposting</span>' : ''}${it.mine ? '<span class="pill">BisaClip</span>' : ''}</div>
      ${it.text && it.text !== it.title ? `<p class="cap">${esc(it.text)}</p>` : ''}
      ${it.status !== 'posted' ? '' : !s ? '<p class="cap">Statistik belum tersedia untuk video ini.</p>' : `<div class="g3">
        ${box('Views', num(s.views))}${box('Like', num(s.likes))}${box('Komentar', num(s.comments))}${box('Share', num(s.shares))}${box('Simpan', num(s.saves))}${box('Engagement rate', pct(s.er))}
        ${s.reach ? box('Reach', num(s.reach)) : ''}${box('Rata-rata ditonton', secs(s.watch))}${s.full != null ? box(s.fullLabel, pct(s.full)) : ''}${s.follows != null ? box(it.type === 'youtube' ? 'Subscriber baru' : 'Follower baru', num(s.follows)) : ''}</div>
        ${ret.length ? `<div class="cc"><h4>Retensi penonton</h4>${lineChart(ret, p => `${pct(p[1])} di detik ${p[0]}`)}</div>` : ''}
        ${!ret.length && daily.some(p => p[1]) ? `<div class="cc"><h4>Views harian</h4>${lineChart(daily, p => num(p[1]))}</div>` : ''}
        <div class="upd">Diperbarui ${s.at ? new Date(s.at * 1000).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }) : '–'}${s.stale ? ' (angka terakhir, Repliz sedang tidak bisa dihubungi)' : ''} · Repliz memperbarui statistik tiap 15 menit</div>`}
      <div class="acts">${url ? `<a class="btn primary sm" href="${esc(url)}" target="_blank" rel="noopener">${ic('external')} Buka postingan</a>` : ''}
        ${it.clip ? `<a class="btn sm" href="studio?id=${encodeURIComponent(it.clip.pid)}">${ic('scissors')} Room clip</a><a class="btn sm" href="editor?project=${encodeURIComponent(it.clip.pid)}&item=${encodeURIComponent(it.clip.iid)}">${ic('pencil')} Editor</a>` : ''}
        <button type="button" class="btn sm ghost" data-acc="${esc(it.acc)}">Semua video akun ini</button></div></div></div>`;
  document.body.appendChild(m);
  requestAnimationFrame(() => m.classList.add('show'));
  const close = () => { m.classList.remove('show'); setTimeout(() => m.remove(), 200); };
  m.onclick = e => {
    if (e.target === m || e.target.closest('[data-x]')) return close();
    const b = e.target.closest('[data-acc]');
    if (b) { AR.f.acc = b.dataset.acc; close(); changed(); window.scrollTo({ top: 0, behavior: 'smooth' }); }
  };
}
document.addEventListener('visibilitychange', () => { if (!document.hidden && Date.now() - AR.loadedAt > 300000) load(true); });
load();
</script>
</body>
</html>
