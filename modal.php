<?php
// Modal & produksi (experiment): ringkasan kuantiti & modal, rekap setiap clip (hari, podcast, modal, Drive, dipakai),
// tabel per hari / per podcast / biaya AI per fitur, plus pengaturan experiment & Kirim ke Drive.
// Data: api.php?action=experiment (experiment_report() di usage_lib.php).
require __DIR__ . '/config.php';
require_local();
ensure_dirs();
$lockErr = '';
if (!modal_unlocked()) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        usleep(600000);   // memperlambat tebak-tebakan sandi
        if (modal_unlock((string) ($_POST['pass'] ?? ''))) {
            header('Location: modal.php', true, 303);
            exit;
        }
        $lockErr = 'Sandi salah.';
    }
    ?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="dark">
<link rel="icon" type="image/png" href="assets/favicon-32.png">
<title>Terkunci · Modal & produksi</title>
<link rel="stylesheet" href="assets/app.css?v=<?= filemtime(__DIR__ . '/assets/app.css') ?>">
<style>
  .lockw { min-height: 100vh; display: grid; place-items: center; padding: 16px; }
  .lockc { width: 100%; max-width: 360px; padding: 28px 26px; text-align: center; }
  .lockc .ic { width: 44px; height: 44px; margin: 0 auto 14px; display: grid; place-items: center; border-radius: 12px; background: var(--surface-2); color: var(--text-2); }
  .lockc .ic .i { width: 20px; height: 20px; }
  .lockc h1 { margin: 0 0 6px; font-size: 18px; }
  .lockc p { margin: 0 0 18px; font-size: 13px; color: var(--muted); }
  .lockc input { width: 100%; margin-bottom: 10px; text-align: center; }
  .lockc .btn { width: 100%; }
  .lockc .err { margin: -2px 0 10px; font-size: 12.5px; color: #f87171; }
  .lockc a { display: inline-block; margin-top: 14px; font-size: 12.5px; color: var(--muted); }
</style>
</head>
<body>
<div class="lockw"><form class="card lockc" method="post" autocomplete="off">
  <div class="ic"><?= icon('lock') ?></div>
  <h1>Modal & produksi terkunci</h1>
  <p>Halaman ini khusus pemilik. Masukkan sandi untuk membukanya di laptop ini.</p>
  <input class="input" type="password" name="pass" placeholder="Sandi" autofocus required>
  <?php if ($lockErr): ?><div class="err"><?= htmlspecialchars($lockErr) ?></div><?php endif ?>
  <button class="btn primary" type="submit">Buka</button>
  <a href="index.php">← Kembali ke Beranda</a>
</form></div>
</body>
</html>
<?php
    exit;
}
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="dark">
<meta name="theme-color" content="#0a0b0d">
<link rel="icon" type="image/png" href="assets/favicon-32.png">
<title>Modal & produksi · BisaClip</title>
<link rel="stylesheet" href="assets/app.css?v=<?= filemtime(__DIR__ . '/assets/app.css') ?>">
<style>
  .wrap.mid { max-width: 1040px; }
  .eyebrow { font-size: 12px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; margin-bottom: 4px; }
  /* Kepala */
  .head { display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; padding: 18px 20px;
    background: linear-gradient(120deg, rgba(0, 88, 211, .14), transparent 55%), var(--surface); }
  .head h1 { font-size: 20px; margin: 0 0 4px; }
  .head p { margin: 0; font-size: 13px; color: var(--muted); }
  .views { display: inline-flex; gap: 3px; margin-top: 16px; padding: 3px; border: 1px solid var(--border); border-radius: 12px; background: var(--surface); }
  .views a { display: inline-flex; align-items: center; gap: 7px; padding: 8px 14px; border-radius: 9px; color: var(--muted); font-size: 13px; font-weight: 600; text-decoration: none; }
  .views a .i { width: 15px; height: 15px; }
  .views a:hover { color: var(--text); }
  .views a.on { background: var(--accent-soft); color: var(--accent-fg); }
  .views i { font-style: normal; min-width: 18px; padding: 0 5px; border-radius: 9px; background: var(--surface-3); font-size: 10.5px; line-height: 18px; text-align: center; color: var(--text-2); }
  .views i:empty { display: none; }
  .head-r { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
  .pill { display: inline-flex; align-items: center; gap: 7px; height: 34px; padding: 0 12px; border: 1px solid var(--border); border-radius: 999px;
    background: var(--surface-2); font-size: 12.5px; color: var(--text-2); white-space: nowrap; }
  .pill .tgl { margin-left: 2px; }
  .dot { width: 8px; height: 8px; border-radius: 50%; background: #f87171; flex: none; }
  .dot.ok { background: #34d399; }
  .tgl { flex: none; width: 34px; height: 20px; border-radius: 999px; border: 0; padding: 2px; background: var(--surface-3); cursor: pointer; transition: background .15s; }
  .tgl i { display: block; width: 16px; height: 16px; border-radius: 50%; background: #fff; transition: transform .15s; }
  .tgl[aria-pressed="true"] { background: var(--accent); }
  .tgl[aria-pressed="true"] i { transform: translateX(14px); }
  /* Ringkasan */
  .kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; margin-top: 14px; }
  .kpi { padding: 16px 18px; border: 1px solid var(--border); border-radius: 16px; background: var(--surface); min-width: 0; }
  .kpi.hi { border-color: #5B9BFF55; background: linear-gradient(150deg, rgba(91, 155, 255, .13), transparent 70%), var(--surface); }
  .kpi small { display: block; font-size: 12px; color: var(--muted); }
  .kpi b { display: block; margin: 6px 0 2px; font-size: 26px; font-weight: 800; letter-spacing: -.02em; font-variant-numeric: tabular-nums; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .kpi span { display: block; font-size: 12px; color: var(--muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .bar { height: 6px; margin-top: 10px; border-radius: 99px; background: var(--surface-3); overflow: hidden; }
  .bar i { display: block; height: 100%; border-radius: 99px; background: linear-gradient(90deg, #34d399, #5B9BFF); }
  .strip { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); margin-top: 12px; border: 1px solid var(--border); border-radius: 14px; background: var(--surface); }
  .strip > div { padding: 12px 16px; min-width: 0; }
  .strip > div + div { border-left: 1px solid var(--border); }
  .strip small { display: block; font-size: 11.5px; color: var(--muted); }
  .strip b { display: block; margin-top: 3px; font-size: 15px; font-variant-numeric: tabular-nums; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .strip b em { font-style: normal; font-weight: 500; font-size: 12.5px; color: var(--muted); }
  /* Tab */
  .panel { margin-top: 16px; padding: 0; overflow: hidden; }
  .tabs { display: flex; gap: 4px; padding: 10px 12px 0; border-bottom: 1px solid var(--border); overflow-x: auto; scrollbar-width: none; }
  .tabs::-webkit-scrollbar { display: none; }
  @media (max-width: 560px) {
    .bar-row { flex-direction: column; align-items: stretch; }
    #clip-filter { overflow-x: auto; flex-wrap: nowrap; scrollbar-width: none; }
    #clip-filter button { flex: none; }
    .csv-r { justify-content: space-between; }
    .csv-r select { flex: 1; }
    .head-r { width: 100%; }
    /* Rekap clip di HP: judul, modal & status dipakai saja */
    #t-clips th:nth-child(2), #t-clips td:nth-child(2), #t-clips th:nth-child(3), #t-clips td:nth-child(3), #t-clips th:nth-child(5), #t-clips td:nth-child(5) { display: none; }
    #t-clips .ttl { min-width: 0; max-width: 170px; }
    #t-clips th, #t-clips td { padding-left: 6px; padding-right: 6px; }
    #t-clips .tag { font-size: 10.5px; padding: 2px 6px; }
  }
  .tabs button { flex: none; padding: 10px 14px; border: 0; border-bottom: 2px solid transparent; background: none; color: var(--muted); font: inherit; font-size: 14px; font-weight: 600; cursor: pointer; }
  .tabs button:hover { color: var(--text); }
  .tabs button.on { color: var(--text); border-bottom-color: var(--accent); }
  .tabs button i { font-style: normal; margin-left: 6px; padding: 1px 7px; border-radius: 99px; background: var(--surface-3); font-size: 11.5px; color: var(--muted); }
  .pane { padding: 16px 20px 20px; }
  .pane > p.sub { margin: 0 0 12px; font-size: 12.5px; color: var(--muted); line-height: 1.5; }
  .csv-r { display: flex; align-items: center; gap: 8px; }
  .csv-r select { width: auto; height: 32px; padding: 0 36px 0 12px; background-position: right 12px center; font-size: 12.5px; }
  .bar-row { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; margin-bottom: 12px; }
  .seg { display: inline-flex; gap: 3px; padding: 3px; border: 1px solid var(--border); border-radius: 10px; background: var(--surface-2); flex-wrap: wrap; }
  .seg button { padding: 6px 11px; border: 0; border-radius: 7px; background: none; color: var(--muted); font: inherit; font-size: 12.5px; font-weight: 600; cursor: pointer; }
  .seg button.on { background: var(--accent-soft); color: var(--accent-fg); }
  /* Tabel */
  .scroll { overflow-x: auto; }
  .tbl { width: 100%; border-collapse: collapse; font-size: 13px; font-variant-numeric: tabular-nums; }
  .tbl th { text-align: left; font-size: 11.5px; font-weight: 600; color: var(--muted); padding: 7px 10px; border-bottom: 1px solid var(--border); white-space: nowrap; }
  .tbl td { padding: 10px; border-bottom: 1px solid var(--border); vertical-align: middle; }
  .tbl tr:last-child td { border-bottom: 0; }
  .tbl tbody tr:hover td { background: rgba(255, 255, 255, .02); }
  .tbl .n { text-align: right; white-space: nowrap; }
  .tbl .dim { color: var(--muted); white-space: nowrap; }
  .tbl tfoot td { border-top: 1px solid var(--border-strong); border-bottom: 0; font-weight: 700; }
  .ttl { max-width: 380px; min-width: 200px; }
  .ttl a { display: block; color: var(--text); text-decoration: none; font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .ttl a:hover { text-decoration: underline; }
  .ttl small { display: block; margin-top: 2px; font-size: 11.5px; color: var(--muted); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .tag { display: inline-flex; align-items: center; gap: 5px; padding: 3px 8px; border-radius: 7px; font-size: 11.5px; font-weight: 600; white-space: nowrap;
    background: var(--surface-3); color: var(--muted); }
  .tag.ok { background: rgba(52, 211, 153, .12); color: #34d399; }
  .tag.run { background: rgba(91, 155, 255, .14); color: #8fb8ff; }
  .tag.bad { background: rgba(248, 113, 113, .12); color: #f87171; }
  .tag.est { margin-left: 5px; padding: 1px 6px; font-size: 10.5px; }
  .empty { padding: 26px 10px; text-align: center; font-size: 13px; color: var(--muted); }
  .warn-box { margin-top: 12px; padding: 12px 16px; border-radius: 14px; font-size: 13px; line-height: 1.5; background: rgba(248, 113, 113, .08); border: 1px solid rgba(248, 113, 113, .3); }
  .warn-box b { color: #fca5a5; }
  .warn-box.info { background: rgba(91, 155, 255, .08); border-color: rgba(91, 155, 255, .3); }
  .warn-box.info b { color: #a9c8ff; }
  .up-head { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; }
  .up-pct { font-size: 18px; font-weight: 800; color: #a9c8ff; font-variant-numeric: tabular-nums; }
  .up-bar { height: 8px; margin: 8px 0 10px; border-radius: 99px; background: rgba(255, 255, 255, .08); overflow: hidden; }
  .up-bar.sm { height: 4px; margin: 6px 0 8px; }
  .up-bar i { display: block; height: 100%; border-radius: 99px; background: linear-gradient(90deg, #5B9BFF, #34d399); transition: width .6s ease; }
  .up-file { display: flex; justify-content: space-between; gap: 12px; font-size: 12.5px; color: var(--text-2); }
  .up-file span:first-child { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .up-file span:last-child { flex: none; color: var(--muted); font-variant-numeric: tabular-nums; }
  .wb-row { display: flex; align-items: center; justify-content: space-between; gap: 14px; flex-wrap: wrap; }
  .wb-row .btn { flex: none; }
  .warn-box small { display: block; margin-top: 2px; color: var(--muted); font-size: 12px; }
  .note { margin-top: 12px; padding: 10px 12px; border-radius: 10px; font-size: 12.5px; line-height: 1.5; background: rgba(250, 204, 21, .07); border: 1px solid rgba(250, 204, 21, .22); }
  /* Pengaturan (dialog) */
  .dlg { position: fixed; inset: 0; z-index: 60; display: grid; place-items: center; padding: 16px; background: rgba(0, 0, 0, .6); }
  .dlg[hidden] { display: none; }
  .dlg-box { width: min(620px, 100%); max-height: calc(100vh - 32px); overflow-y: auto; padding: 20px 22px; border: 1px solid var(--border-strong); border-radius: 18px; background: var(--surface); }
  .dlg-box h2 { margin: 0 0 4px; font-size: 17px; }
  .dlg-box > p { margin: 0 0 16px; font-size: 12.5px; color: var(--muted); }
  .grp { margin-top: 18px; font-size: 11.5px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--muted); }
  .form { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px 14px; margin-top: 10px; }
  .form label { display: block; font-size: 12px; font-weight: 600; color: var(--muted); margin-bottom: 6px; }
  .form .hint { margin-top: 4px; font-size: 11.5px; color: var(--muted); line-height: 1.45; }
  .row { display: flex; align-items: center; justify-content: space-between; gap: 14px; margin-top: 10px; padding: 12px 14px; border: 1px solid var(--border); border-radius: 12px; background: var(--surface-2); }
  .row b { display: block; font-size: 13.5px; }
  .row small { display: block; margin-top: 2px; font-size: 12px; color: var(--muted); line-height: 1.45; }
  code.cmd { display: block; margin-top: 8px; padding: 9px 11px; border-radius: 9px; background: var(--bg, #0a0b0d); border: 1px solid var(--border); font-size: 11.5px; user-select: all; overflow-x: auto; white-space: nowrap; }
  .dlg-f { display: flex; justify-content: flex-end; gap: 8px; margin-top: 20px; }
  /* Data tim */
  .btn .cnt { min-width: 18px; height: 18px; padding: 0 5px; margin-left: 2px; border-radius: 9px; background: var(--accent); color: #fff; font-size: 10.5px; line-height: 18px; text-align: center; }
  .btn .cnt:empty { display: none; }
  .drop { display: flex; flex-direction: column; align-items: center; gap: 4px; padding: 22px 16px; border: 1.5px dashed var(--border-strong); border-radius: 14px;
    text-align: center; cursor: pointer; transition: border-color .15s, background .15s; }
  .drop:hover, .drop.over { border-color: var(--accent); background: rgba(30, 112, 240, .07); }
  .drop .i { width: 22px; height: 22px; color: var(--accent-fg); }
  .drop b { font-size: 13.5px; }
  .drop span { font-size: 12px; color: var(--muted); }
  .team-res:not(:empty) { display: flex; flex-direction: column; gap: 4px; margin-top: 12px; }
  .team-res div { font-size: 12px; padding: 7px 10px; border-radius: 9px; background: var(--surface-2); }
  .team-res .ok { color: var(--ok); }
  .team-res .err { color: #f87171; }
  .team-list { display: flex; flex-direction: column; gap: 6px; margin-top: 14px; }
  .team-row { display: grid; grid-template-columns: 34px minmax(0, 1fr) auto; align-items: center; gap: 10px; padding: 10px 12px; border-radius: 12px; background: var(--surface-2); }
  .team-row .av { width: 34px; height: 34px; border-radius: 50%; display: grid; place-items: center; background: var(--surface-3); font-size: 12.5px; font-weight: 700; }
  .team-row b { display: block; font-size: 13px; }
  .team-row small { display: block; font-size: 11.5px; color: var(--muted); }
  .team-row button { width: 30px; height: 30px; display: grid; place-items: center; border: 0; border-radius: 8px; background: none; color: var(--muted); cursor: pointer; }
  .team-row button:hover { background: var(--surface-3); color: #f87171; }
  .team-row button .i { width: 15px; height: 15px; }
  /* Filter laptop di atas ringkasan */
  .devs { display: flex; gap: 6px; flex-wrap: wrap; margin-top: 16px; }
  .devs button { display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border: 1px solid var(--border); border-radius: 999px; background: var(--surface);
    color: var(--text-2); font: inherit; font-size: 12.5px; font-weight: 600; cursor: pointer; }
  .devs button em { font-style: normal; font-weight: 500; color: var(--muted); }
  .devs button.on { border-color: rgba(30, 112, 240, .7); background: rgba(30, 112, 240, .14); color: var(--text); }
  .ttl .by { color: var(--accent-fg); }
  .tbl .dev-h td { padding-top: 18px; background: none; border-bottom: 1px solid var(--border-strong); }
  .tbl .dev-h b { font-size: 14px; margin-right: 10px; }
  .tbl .dev-h span { font-size: 12px; color: var(--muted); }
  .tbl tbody:first-of-type .dev-h td { padding-top: 6px; }
  @media (max-width: 860px) { .kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); } .strip { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .strip > div:nth-child(3) { border-left: 0; } .strip > div:nth-child(n+3) { border-top: 1px solid var(--border); } }
  @media (max-width: 560px) { .form { grid-template-columns: 1fr; } .kpi b { font-size: 22px; } }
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
      <div class="eyebrow"><span class="grad-text">Experiment</span></div>
      <h1 id="head-t">Modal & produksi</h1>
      <p id="head-sub">Memuat…</p>
    </div>
    <div class="head-r">
      <button class="btn" type="button" id="open-team" title="Import file export data modal dari laptop tim"><?= icon('user') ?> Data tim<span class="cnt" id="team-n"></span></button>
      <button class="btn" type="button" id="open-set"><?= icon('settings') ?> Pengaturan</button>
    </div>
  </div>
  <div class="warn-box" id="sync-warn" hidden></div>
  <nav class="views" aria-label="Tampilan"><a href="modal.php" id="v-me"><?= icon('user') ?> Modal saya</a><a href="modal.php?v=tim" id="v-team"><?= icon('layers') ?> Semua tim<i id="v-team-n"></i></a></nav>

  <div class="devs" id="devs" hidden></div>
  <div class="kpis" id="kpis"></div>
  <div class="strip" id="strip"></div>

  <div class="card panel">
    <div class="tabs" role="tablist" id="tabs">
      <button type="button" data-tab="clips" class="on">Rekap clip<i id="n-clips">0</i></button>
      <button type="button" data-tab="days">Per hari</button>
      <button type="button" data-tab="pods">Per podcast<i id="n-pods">0</i></button>
      <button type="button" data-tab="ai">Biaya AI</button>
      <button type="button" data-tab="team" id="tab-team" hidden>Per anggota</button>
    </div>
    <div class="pane" data-pane="clips">
      <div class="bar-row">
        <div class="seg" id="clip-filter">
          <button type="button" data-f="all" class="on">Semua</button>
          <button type="button" data-f="unused">Belum dipakai</button>
          <button type="button" data-f="used">Sudah dipakai</button>
          <button type="button" data-f="nodrive">Belum di Drive</button>
        </div>
        <div class="csv-r"><select class="input" id="f-mon" aria-label="Bulan"></select>
          <button class="btn sm ghost" type="button" id="csv"><?= icon('download') ?> Unduh CSV</button></div>
      </div>
      <div class="scroll"><table class="tbl" id="t-clips"></table></div>
      <p class="sub" style="margin:12px 0 0">Dipakai = ditandai <b>Sudah upload</b> di Studio. Modal per clip = biaya AI podcast asalnya dibagi rata ke semua clip dari podcast itu.</p>
    </div>
    <div class="pane" data-pane="days" hidden>
      <p class="sub">Clip = clip unik yang selesai dirender (render ulang clip yang sama tidak dihitung lagi). Biaya = pemakaian Gemini API hari itu.</p>
      <div class="scroll"><table class="tbl" id="t-days"></table></div>
    </div>
    <div class="pane" data-pane="pods" hidden>
      <p class="sub">Biaya analisa AI + fitur AI lain di proyek itu (caption English, voice over hook, dll), dibagi jumlah clip yang dihasilkan.</p>
      <div class="scroll"><table class="tbl" id="t-pods"></table></div>
    </div>
    <div class="pane" data-pane="team" hidden>
      <div class="scroll"><table class="tbl" id="t-team"></table></div>
    </div>
    <div class="pane" data-pane="ai" hidden>
      <p class="sub">Transkrip (whisper), download & render berjalan di laptop sendiri, jadi tidak ada biaya API di sana. Bandingkan totalnya dengan halaman Spend di Google AI Studio.</p>
      <div class="scroll"><table class="tbl" id="t-flows"></table></div>
      <div id="notes"></div>
    </div>
  </div>
</div>

<!-- Pengaturan experiment & Drive -->
<div class="dlg" id="team" hidden>
  <div class="dlg-box" role="dialog" aria-modal="true" aria-labelledby="team-t">
    <h2 id="team-t">Data tim</h2>
    <p>File dari Pengaturan → Export data modal di laptop tim.</p>
    <label class="drop" id="team-drop"><input type="file" id="team-file" accept=".json,application/json" multiple hidden>
      <?= icon('upload') ?><b>Import file export</b><span>Klik atau seret file .json ke sini (boleh banyak sekaligus)</span></label>
    <div class="team-res" id="team-res"></div>
    <div class="team-list" id="team-list"></div>
    <div class="dlg-f"><button class="btn" type="button" id="team-x">Tutup</button></div>
  </div>
</div>
<div class="dlg" id="dlg" hidden>
  <div class="dlg-box" role="dialog" aria-modal="true" aria-labelledby="dlg-t">
    <h2 id="dlg-t">Pengaturan experiment</h2>
    <p>Dipakai untuk menghitung hari ke-N, rupiah, sisa saldo & proyeksi.</p>
    <div class="grp">Perhitungan</div>
    <form class="form" id="f" onsubmit="return false">
      <div><label for="f-start">Tanggal mulai (hari ke-1)</label><input class="input" type="date" id="f-start" required></div>
      <div><label for="f-rate">Kurs (Rp per 1 USD)</label><input class="input" type="number" id="f-rate" min="1" step="1" required>
        <div class="hint">Samakan dengan kurs di tagihan Google.</div></div>
      <div><label for="f-topup">Saldo / kredit yang diisi (Rp)</label><input class="input" type="number" id="f-topup" min="0" step="1000"></div>
      <div><label for="f-fixed">Biaya tetap per bulan (Rp, opsional)</label><input class="input" type="number" id="f-fixed" min="0" step="1000">
        <div class="hint">Listrik, internet, dll. Ikut dibagi ke modal per clip.</div></div>
    </form>
    <div class="dlg-f"><button class="btn" type="button" id="dlg-x">Batal</button><button class="btn primary" type="button" id="save"><?= icon('check') ?> Simpan</button></div>
  </div>
</div>

<script src="assets/common.js?v=<?= filemtime(__DIR__ . '/assets/common.js') ?>"></script>
<script>
const nf = new Intl.NumberFormat('id-ID');
// Rupiah: bilangan bulat, nilai kecil (< Rp 100) 1 desimal supaya tidak jadi "Rp 0"
const rp = v => v == null ? '–' : 'Rp ' + (Math.abs(v) < 100 && v !== 0 ? v.toLocaleString('id-ID', { maximumFractionDigits: 1 }) : nf.format(Math.round(v)));
const usd = v => '$' + (v > 0 && v < 0.01 ? v.toFixed(4) : v.toFixed(2));
const num = (v, d = 0) => v == null ? '–' : v.toLocaleString('id-ID', { maximumFractionDigits: d });
const dur = s => s == null ? '–' : `${Math.floor(s / 60)}:${String(Math.round(s % 60)).padStart(2, '0')}`;
const dLabel = (iso, o = { day: 'numeric', month: 'short' }) => new Date(iso + 'T00:00:00').toLocaleDateString('id-ID', o);
const FLOW = { analyze: 'Analisa podcast (cari clip)', analyze_more: 'Cari clip tambahan', 'analyze (perkiraan)': 'Analisa podcast (sebelum pencatatan)',
  captions_en: 'Caption English', hook_voice: 'Voice over hook', tts_script: 'Naskah voice over', hook_tts: 'Voice over hook', clip: 'Render (voice over hook)',
  brand_suggest: 'Ide topik brand', brandkit: 'Brand kit: ubah jadi kode', campaign_file: 'Campaign: baca footage', campaign_plan: 'Campaign: rencana',
  film_build: 'Clip film', article_build: 'Clip artikel', article_fetch: 'Clip artikel: baca artikel' };
// done = sudah di cloud Google Drive; copied = sudah disalin ke folder Drive di Mac, menunggu diunggah Google Drive
const DRIVE = { done: ['ok', 'Di Drive'], copied: ['run', 'Mengunggah…'], pending: ['run', 'Mengunggah…'], error: ['bad', 'Gagal'], none: ['', 'Belum'] };
let D = null, S = null, tab = 'clips', filter = 'all';

function render(d) {
  D = d; S = d.settings;
  const R = d.report, T = R.total, Y = d.sync;
  $('head-sub').textContent = `Hari ke-${R.today} · mulai ${dLabel(S.start, { day: 'numeric', month: 'long', year: 'numeric' })} · ${num(T.links)} link podcast, ${num(T.clips)} clip`;
  paintSync(Y);
  // Filter per laptop: hanya tampil kalau sudah ada data tim yang diimport
  const devs = R.devices || [];
  $('team-n').textContent = (d.imports || []).length || '';
  $('devs').hidden = !TEAM || devs.length < 2;
  $('v-team-n').textContent = devs.length > 1 ? devs.length : '';
  $('t-team').innerHTML = `<thead><tr><th>Anggota</th><th class="n">Link</th><th class="n">Clip</th><th class="n">Dipakai</th><th class="n">Biaya</th><th class="n">Per clip</th><th>Data</th></tr></thead><tbody>`
    + devs.map(x => `<tr><td><b>${esc(x.name)}</b></td><td class="n">${num(x.links)}</td><td class="n"><b>${num(x.clips)}</b></td><td class="n">${num(x.used)}</td>
      <td class="n">${rp(x.idr)}</td><td class="n">${rp(x.idr_per_clip)}</td><td class="dim">${x.exported_at ? 'export ' + new Date(x.exported_at * 1000).toLocaleDateString('id-ID', { day: 'numeric', month: 'short' }) : 'langsung'}</td></tr>`).join('')
    + `</tbody><tfoot><tr><td>Total</td><td class="n">${num(T.links)}</td><td class="n">${num(T.clips)}</td><td class="n">${num(T.used)}</td><td class="n">${rp(T.idr)}</td><td class="n">${rp(T.idr_per_clip)}</td><td></td></tr></tfoot>`;
  $('devs').innerHTML = `<button type="button" data-dev="" class="${devF ? '' : 'on'}">Semua tim</button>` + devs.map(x =>
    `<button type="button" data-dev="${esc(x.id)}" class="${devF === x.id ? 'on' : ''}">${esc(x.name)}${devF ? '' : ` <em>${num(x.clips)} clip · ${rp(x.idr)}</em>`}</button>`).join('');
  if (!$('team').hidden) paintTeam();
  const usedPct = S.topup ? Math.min(100, T.idr / S.topup * 100) : 0;
  $('kpis').innerHTML = [
    ['hi', 'Clip dihasilkan', num(T.clips), `${num(T.clips_per_day, 1)} clip / hari`],
    ['hi', 'Modal per clip', rp(T.idr_per_clip), T.fixed_idr ? `${rp(T.idr_per_clip_all)} dengan biaya tetap` : 'biaya Gemini API'],
    ['', 'Modal per link podcast', rp(T.idr_per_link), `${num(T.links_per_day, 1)} link / hari`],
    // Saldo API dipakai bersama tim: sisa saldo hanya di ruang Semua tim; di Modal saya = total biaya sendiri
    !TEAM ? ['', 'Total biaya saya', rp(T.idr), `${num(T.clips)} clip · ${num(T.links)} link podcast`] :
    ['', 'Sisa saldo', rp(T.balance_idr), `terpakai ${rp(T.idr)} dari ${rp(S.topup)}`, `<div class="bar"><i style="width:${Math.max(usedPct, T.idr > 0 ? 1 : 0)}%"></i></div>`],
  ].map(([c, l, v, s, x = '']) => `<div class="kpi ${c}"><small>${l}</small><b>${v}</b><span>${s}</span>${x}</div>`).join('');
  $('strip').innerHTML = [
    ['Clip dipakai (diupload)', `${num(T.used)} <em>/ ${num(T.clips)}</em>`],
    ['Modal per clip dipakai', rp(T.idr_per_used)],
    ['Sudah di Drive', `${num(T.clips_drive)} <em>/ ${num(T.clips)} clip</em>`],
    ['Proyeksi 30 hari', `${num(T.month_clips)} clip <em>· ±${rp(T.month_idr)}</em>`],
  ].map(([l, v]) => `<div><small>${l}</small><b>${v}</b></div>`).join('');

  $('n-clips').textContent = R.clips.length;
  $('n-pods').textContent = R.podcasts.length;
  paintFilters();
  paintClips();

  $('t-days').innerHTML = `<thead><tr><th>Hari</th><th>Tanggal</th><th class="n">Link</th><th class="n">Clip</th><th class="n">Render</th><th class="n">Dipakai</th><th class="n">Ke Drive</th><th class="n">Biaya</th><th class="n">Per clip</th></tr></thead><tbody>`
    + [...R.days].reverse().map(x => `<tr><td><b>hari-${x.day}</b></td><td class="dim">${dLabel(x.date, { weekday: 'short', day: 'numeric', month: 'short' })}</td>
      <td class="n">${x.links}</td><td class="n"><b>${x.clips}</b></td><td class="n dim">${x.renders}</td><td class="n">${x.used}</td><td class="n">${x.drive}</td>
      <td class="n">${rp(x.idr)}</td><td class="n">${x.clips ? rp(x.idr / x.clips) : '–'}</td></tr>`).join('')
    + `</tbody><tfoot><tr><td colspan="2">Total</td><td class="n">${T.links}</td><td class="n">${T.clips}</td><td class="n">${T.renders}</td><td class="n">${T.used}</td><td class="n">${T.drive}</td><td class="n">${rp(T.idr)}</td><td class="n">${rp(T.idr_per_clip)}</td></tr></tfoot>`;

  $('t-pods').innerHTML = R.podcasts.length ? `<thead><tr><th>Podcast</th><th>Hari</th><th class="n">Clip</th><th class="n">Analisa</th><th class="n">AI lain</th><th class="n">Total</th><th class="n">Per clip</th></tr></thead><tbody>`
    + R.podcasts.map(p => `<tr><td class="ttl">${p.dev === 'local' ? `<a href="studio.php?id=${esc(p.id)}" title="${esc(p.title)}">${esc(p.title || p.url || p.id)}</a>` : `<span title="${esc(p.title)}">${esc(p.title || p.url || 'Podcast')}</span>`}</td>
      <td class="dim">${p.day ? 'hari-' + p.day : '–'}</td><td class="n"><b>${p.clips}</b></td>
      <td class="n">${rp(p.usd_analyze * S.rate)}${p.est ? '<span class="tag est">perkiraan</span>' : ''}</td><td class="n">${rp(p.usd_other * S.rate)}</td>
      <td class="n">${rp(p.idr)}</td><td class="n"><b>${rp(p.idr_per_clip)}</b></td></tr>`).join('') + '</tbody>'
    : '<tr><td class="empty">Belum ada link podcast yang dianalisa sejak tanggal mulai.</td></tr>';

  $('t-flows').innerHTML = R.flows.length ? `<thead><tr><th>Fitur</th><th class="n">Panggilan</th><th class="n">Token input</th><th class="n">Token output</th><th class="n">Biaya</th></tr></thead><tbody>`
    + R.flows.map(f => `<tr><td>${esc(FLOW[f.flow] || f.flow)}</td><td class="n">${f.calls}</td><td class="n dim">${nf.format(f.in)}</td><td class="n dim">${nf.format(f.out)}</td><td class="n">${rp(f.idr)}</td></tr>`).join('')
    + `</tbody><tfoot><tr><td>Total</td><td class="n">${R.flows.reduce((a, f) => a + f.calls, 0)}</td><td></td><td></td><td class="n">${rp(T.idr)} <span class="dim">(${usd(T.usd)})</span></td></tr></tfoot>`
    : '<tr><td class="empty">Belum ada pemakaian Gemini sejak tanggal mulai.</td></tr>';
  const notes = [];
  if (R.price_change) notes.push('<b>Perhatian:</b> harga Gemini 3.8 Flash & 3.6 Flash (model utama analisa) masih harga perkenalan sampai <b>31 Desember 2026</b>; mulai <b>1 Januari 2027 naik 2×</b> ($0,75 → $1,50 per 1 juta token input, $3,75 → $7,50 output). Biaya sesudah tanggal itu otomatis memakai harga baru.');
  if (R.estimated) notes.push('Label <b>perkiraan</b>: analisa sebelum pencatatan biaya aktif dihitung dari total token di hasil analisanya (dikalibrasi dengan tagihan AI Studio), atau model yang harganya tidak tercantum di halaman harga Google.');
  $('notes').innerHTML = notes.map(n => `<div class="note">${n}</div>`).join('');

  // Dialog pengaturan (tidak ditimpa saat sedang diisi)
  if ($('dlg').hidden) fillSettings();
}

// Filter bulan (tanggal render, WIB) di samping Unduh CSV: tabel & CSV mengikuti bulan yang dipilih
let fMon = '';
const ymd = ts => new Date(ts * 1000).toLocaleDateString('en-CA', { timeZone: 'Asia/Jakarta' });
function clipRows() {
  return D.report.clips.filter(c => (filter === 'all' || (filter === 'used' ? c.uploaded : filter === 'unused' ? !c.uploaded : c.drive !== 'done'))
    && (!fMon || ymd(c.ts).startsWith(fMon)));
}
function paintFilters() {
  const months = [...new Set(D.report.clips.map(c => ymd(c.ts).slice(0, 7)))].sort().reverse();
  if (fMon && !months.includes(fMon)) fMon = '';
  $('f-mon').innerHTML = `<option value="">Semua bulan</option>` + months.map(m =>
    `<option value="${m}">${new Date(m + '-01T12:00:00').toLocaleDateString('id-ID', { month: 'long', year: 'numeric' })}</option>`).join('');
  $('f-mon').value = fMon;
}function paintClips() {
  const rows = clipRows();
  document.querySelectorAll('#clip-filter button').forEach(b => b.classList.toggle('on', b.dataset.f === filter));
  if (!D.report.clips.length) { $('t-clips').innerHTML = '<tr><td class="empty">Belum ada clip yang dirender sejak tanggal mulai experiment.</td></tr>'; return; }
  if (!rows.length) { $('t-clips').innerHTML = '<tr><td class="empty">Tidak ada clip untuk filter ini.</td></tr>'; return; }
  // Semua tim: rekap dipisah per perangkat (kepala bagian + subtotal masing-masing)
  const byDev = TEAM && !devF && (D.report.devices || []).length > 1;
  const groups = byDev ? D.report.devices.map(d => ({ d, rows: rows.filter(c => c.dev === d.id) })).filter(g => g.rows.length) : [{ d: null, rows }];
  const row = c => {
      const [dc, dt] = (c.drive === 'pending' || c.drive === 'copied') && !D.sync.ready ? ['', 'Menunggu'] : DRIVE[c.drive] || DRIVE.none;
      const multi = (D.report.devices || []).length > 1 && !devF && !byDev;
      return `<tr><td class="ttl">${c.dev === 'local' ? `<a href="studio.php?id=${esc(c.project)}" title="${esc(c.title)}">${esc(c.title)}</a>` : `<span title="${esc(c.title)}">${esc(c.title)}</span>`}
          <small title="${esc(c.podcast)}">${multi ? `<span class="by">${esc(c.by)}</span> · ` : ''}${esc(c.podcast || '–')}${c.renders > 1 ? ` · ${c.renders}× render` : ''}</small></td>
        <td class="dim">hari-${c.day}</td><td class="n dim">${dur(c.dur)}</td><td class="n">${rp(c.idr)}</td>
        <td><span class="tag ${dc}">${dt}</span></td>
        <td>${c.uploaded ? `<span class="tag ok">✓ ${dLabel(c.uploaded)}</span>` : '<span class="tag">Belum</span>'}</td></tr>`;
  };
  const sub = list => `<td class="n">${dur(list.reduce((a, c) => a + (c.dur || 0), 0))}</td><td class="n">${rp(list.reduce((a, c) => a + (c.idr || 0), 0))}</td>`;
  $('t-clips').innerHTML = `<thead><tr><th>Clip</th><th>Hari</th><th class="n">Durasi</th><th class="n">Modal</th><th>Drive</th><th>Dipakai</th></tr></thead>`
    + groups.map(g => `<tbody>${g.d ? `<tr class="dev-h"><td colspan="2"><b>${esc(g.d.name)}</b><span>${g.rows.length} clip · ${g.rows.filter(c => c.uploaded).length} dipakai</span></td>${sub(g.rows)}<td colspan="2"></td></tr>` : ''}${g.rows.map(row).join('')}</tbody>`).join('')
    + `<tfoot><tr><td>${rows.length} clip</td><td></td><td class="n">${dur(rows.reduce((a, c) => a + (c.dur || 0), 0))}</td>
      <td class="n">${rp(rows.reduce((a, c) => a + (c.idr || 0), 0))}</td><td>${rows.filter(c => c.drive === 'done').length} di Drive</td><td>${rows.filter(c => c.uploaded).length} dipakai</td></tr></tfoot>`;
}

// CSV rekap clip (sesuai filter yang aktif) — untuk laporan experiment
$('csv').onclick = () => {
  const q = v => `"${String(v ?? '').replace(/"/g, '""')}"`;
  const lines = [['Hari', 'Tanggal render', 'Judul clip', 'Podcast', 'Durasi (detik)', 'Modal (Rp)', 'Drive', 'Diupload', 'Render', 'Oleh'].join(',')]
    .concat(clipRows().map(c => [`hari-${c.day}`, new Date(c.ts * 1000).toLocaleString('id-ID'), c.title, c.podcast, c.dur ?? '', c.idr != null ? Math.round(c.idr) : '',
      (DRIVE[c.drive] || DRIVE.none)[1], c.uploaded || '', c.renders, c.by || ''].map(q).join(',')));
  const a = Object.assign(document.createElement('a'), { href: URL.createObjectURL(new Blob(['﻿' + lines.join('\n')], { type: 'text/csv' })),
    download: `rekap-clip-${[TEAM ? 'tim' : 'saya', fMon || 'semua', filter !== 'all' && filter].filter(Boolean).join('-')}.csv` });
  a.click();
  setTimeout(() => URL.revokeObjectURL(a.href), 2000);
};
$('clip-filter').onclick = e => { const b = e.target.closest('[data-f]'); if (b) { filter = b.dataset.f; paintClips(); } };
$('f-mon').addEventListener('change', () => { fMon = $('f-mon').value; paintClips(); });
$('tabs').onclick = e => {
  const b = e.target.closest('[data-tab]');
  if (!b) return;
  tab = b.dataset.tab;
  document.querySelectorAll('#tabs button').forEach(x => x.classList.toggle('on', x === b));
  document.querySelectorAll('[data-pane]').forEach(p => { p.hidden = p.dataset.pane !== tab; });
};

// Banner status Google Drive: belum terhubung / ada yang gagal / sedang mengunggah
function paintSync(Y) {
  const box = $('sync-warn');
  let html = '', cls = 'warn-box';
  if (!Y.rclone) html = `<b>⚠ Kirim ke Drive belum siap di Mac ini.</b><small>Jalankan sekali di Terminal:</small><code class="cmd">bash /Applications/XAMPP/xamppfiles/htdocs/bisaclip/install/rclone-mac.sh</code>`;
  else if (!Y.ready) html = `<div class="wb-row"><span><b>${Y.pending ? `⚠ ${Y.pending} file menunggu diunggah — ` : ''}Google Drive belum terhubung.</b>
      <small>Hubungkan di Pengaturan → Google Drive.</small></span>
      <a class="btn primary" href="settings.php?tab=drive">Buka Pengaturan Drive</a></div>`;
  else if (Y.errors) html = `<div class="wb-row"><span><b>⚠ ${Y.errors} file gagal diunggah ke Google Drive.</b><small>${esc(Y.error || '')}</small></span>
      <button class="btn" type="button" data-retry>Coba lagi</button></div>`;
  else if (Y.pending || Y.run?.running) {
    cls = 'warn-box info';
    const R = Y.run || {}, c = R.current, total = Math.max(R.total || 0, (R.done || 0) + Y.pending);
    // Progres keseluruhan = file selesai + bagian file yang sedang diunggah
    const pct = total ? Math.min(100, ((R.done || 0) + (c ? c.pct / 100 : 0)) / total * 100) : 0;
    html = `<div class="up-head"><b>⬆ Mengunggah ke Google Drive · ${c ? `file ${Math.min(total, (R.done || 0) + (R.failed || 0) + 1)} dari ${total}` : `${Y.pending} file antri`}</b>
        <span class="up-pct">${Math.floor(pct)}%</span></div>
      <div class="up-bar"><i style="width:${pct}%"></i></div>
      ${c ? `<div class="up-file"><span title="${esc(c.name)}">${esc(c.name)}</span><span>${c.pct}% · ${mb(c.size * c.pct / 100)} / ${mb(c.size)}${c.speed ? ` · ${mb(c.speed)}/dtk` : ''}${c.eta != null ? ` · sisa ${secs(c.eta)}` : ''}</span></div>
        <div class="up-bar sm"><i style="width:${c.pct}%"></i></div>` : '<small>Menyiapkan unggahan…</small>'}
      <small>${R.done ? `${R.done} selesai${R.failed ? ` · ${R.failed} gagal` : ''} · ` : ''}Berjalan di latar, halaman ini boleh ditutup.</small>`;
  }
  box.className = cls;
  box.hidden = !html;
  box.innerHTML = html;
  // Selama mengunggah: progres diperbarui tiap 3 detik (ringan, hanya status Drive)
  clearTimeout(window.__upT);
  if (Y.ready && (Y.pending || Y.run?.running)) window.__upT = setTimeout(pollUpload, 3000);
}
const mb = b => (b >= 1073741824 ? (b / 1073741824).toLocaleString('id-ID', { maximumFractionDigits: 2 }) + ' GB' : (b / 1048576).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' MB');
const secs = s => s >= 60 ? `${Math.floor(s / 60)} mnt ${s % 60} dtk` : `${s} dtk`;
let upWas = 0;
async function pollUpload() {
  if (document.hidden) { window.__upT = setTimeout(pollUpload, 3000); return; }
  try {
    const { sync } = await api('drive_status');
    D.sync = sync;
    const done = sync.run?.done || 0;
    // Ada file yang baru selesai (atau unggahan selesai semua): muat ulang rekap supaya status clip ikut berubah
    if (done !== upWas || (!sync.pending && !sync.run?.running)) { upWas = done; return load(); }
    paintSync(sync);
  } catch { window.__upT = setTimeout(pollUpload, 5000); }
}
// Hubungkan Google Drive: buka halaman login Google (tab baru), lalu tunggu sampai rclone menerima izin
let connectTimer = null;
async function connectDrive(btn) {
  const win = window.open('about:blank', '_blank');   // dibuka langsung saat klik supaya tidak diblokir browser
  if (btn) btn.disabled = true;
  try {
    const { url } = await api('drive_connect', {});
    if (win) win.location = url; else location.href = url;
    toast('Login dengan akun Google di tab baru, lalu klik Izinkan.');
    clearInterval(connectTimer);
    const t0 = Date.now();
    connectTimer = setInterval(async () => {
      const { sync } = await api('drive_status').catch(() => ({}));
      if (sync?.ready) { clearInterval(connectTimer); toast(`Google Drive terhubung${sync.email ? ' · ' + sync.email : ''}. Clip yang menunggu mulai diunggah.`); load(); }
      else if (Date.now() - t0 > 5 * 60000 || (sync && !sync.connecting)) { clearInterval(connectTimer); if (!sync?.ready) toast('Login Google Drive belum selesai. Coba hubungkan lagi.'); load(); }
    }, 2500);
  } catch (e) { win?.close(); toast(e.message); if (btn) btn.disabled = false; }
}
document.addEventListener('click', async e => {
  if (e.target.closest('[data-connect]')) return connectDrive(e.target.closest('[data-connect]'));
  if (e.target.closest('[data-retry]')) { const { sync } = await api('drive_retry', {}); paintSync(sync); toast('Mengunggah ulang file yang gagal…'); }
  if (e.target.closest('[data-disconnect]')) {
    if (!await bcConfirm({ title: 'Putuskan Google Drive?', text: 'Clip berikutnya tidak akan diunggah sampai Google Drive dihubungkan lagi. File yang sudah ada di Drive tidak terhapus.', ok: 'Putuskan' })) return;
    await api('drive_disconnect', {}); toast('Google Drive diputuskan.'); load();
  }
});

function fillSettings() {
  const Y = D.sync;
  $('f-start').value = S.start; $('f-rate').value = S.rate; $('f-topup').value = S.topup; $('f-fixed').value = S.fixed_month;
}
const openSet = () => { fillSettings(); $('dlg').hidden = false; setTimeout(() => $('f-start').focus(), 30); };
const closeSet = () => { $('dlg').hidden = true; };
/* ---------- Data tim: import file export laptop tim ---------- */
function paintTeam() {
  const L = D.imports || [];
  const when = ts => ts ? new Date(ts * 1000).toLocaleString('id-ID', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : '–';
  $('team-list').innerHTML = L.length ? L.map(x => `<div class="team-row"><span class="av">${esc(x.name.slice(0, 2).toUpperCase())}</span>
      <div><b>${esc(x.name)}</b><small>Export ${when(x.exported_at)} · ${num(x.production)} catatan produksi · ${num(x.gemini)} catatan AI</small></div>
      <button type="button" data-del="${esc(x.id)}" title="Hapus data laptop ini">${ic('trash')}</button></div>`).join('')
    : '<p class="sub" style="margin:0">Belum ada data tim.</p>';
}
async function importTeam(files) {
  if (!files.length) return;
  const fd = new FormData();
  [...files].forEach(f => fd.append('files[]', f));
  $('team-res').innerHTML = '<div><span class="spin"></span> Mengimport…</div>';
  try {
    const res = await fetch('api.php?action=modal_import', { method: 'POST', body: fd });
    const d = await res.json();
    if (!res.ok || d.error) throw new Error(d.error || 'Gagal mengimport.');
    $('team-res').innerHTML = d.results.map(r => r.error ? `<div class="err">${esc(r.file)}: ${esc(r.error)}</div>`
      : r.own ? `<div>${esc(r.file)}: data laptop ini sendiri, dilewati</div>`
      : `<div class="ok">✓ ${esc(r.name)}: ${r.added ? num(r.added) + ' catatan baru' : 'tidak ada catatan baru'}</div>`).join('');
    D.imports = d.imports;
    paintTeam();
    load();
  } catch (e) { $('team-res').innerHTML = `<div class="err">${esc(e.message)}</div>`; }
}
$('open-team').onclick = () => { $('team-res').innerHTML = ''; paintTeam(); $('team').hidden = false; };
$('team-x').onclick = () => { $('team').hidden = true; };
$('team').addEventListener('click', async e => {
  if (e.target === $('team')) return ($('team').hidden = true);
  const del = e.target.closest('[data-del]');
  if (!del) return;
  const x = (D.imports || []).find(i => i.id === del.dataset.del);
  if (!await bcConfirm({ title: `Hapus data ${x?.name || 'laptop ini'}?`, text: 'Datanya tidak dihitung lagi di rekap. Bisa diimport ulang dari file export-nya.', ok: 'Hapus' })) return;
  try { D.imports = (await api('modal_import_delete', { id: del.dataset.del })).imports; if (devF === del.dataset.del) devF = ''; paintTeam(); load(); } catch (err) { toast(err.message); }
});
$('team-file').onchange = e => { importTeam(e.target.files); e.target.value = ''; };
['dragenter', 'dragover'].forEach(ev => $('team-drop').addEventListener(ev, e => { e.preventDefault(); $('team-drop').classList.add('over'); }));
['dragleave', 'drop'].forEach(ev => $('team-drop').addEventListener(ev, e => { e.preventDefault(); $('team-drop').classList.remove('over'); }));
$('team-drop').addEventListener('drop', e => importTeam(e.dataTransfer.files));
$('devs').addEventListener('click', e => { const b = e.target.closest('[data-dev]'); if (b) { devF = b.dataset.dev; load(); } });
document.addEventListener('keydown', e => { if (e.key === 'Escape' && !$('team').hidden) $('team').hidden = true; });
$('open-set').onclick = openSet;
$('dlg-x').onclick = closeSet;
$('dlg').addEventListener('click', e => { if (e.target === $('dlg')) closeSet(); });
document.addEventListener('keydown', e => { if (e.key === 'Escape' && !$('dlg').hidden) closeSet(); });

// Dua ruang: Modal saya (laptop ini saja) & Semua tim (laptop ini + data export tim)
const TEAM = new URLSearchParams(location.search).get('v') === 'tim';
let devF = TEAM ? '' : 'local';   // filter laptop: '' = semua, 'local' = laptop ini, id = laptop tim
$(TEAM ? 'v-team' : 'v-me').classList.add('on');
$('head-t').textContent = TEAM ? 'Modal semua tim' : 'Modal saya';
document.title = (TEAM ? 'Modal semua tim' : 'Modal saya') + ' · BisaClip';
$('open-team').hidden = !TEAM;
$('tab-team').hidden = !TEAM;
const q = () => devF ? '&dev=' + devF : '';
async function load() { try { render(await api('experiment', null, q())); } catch (e) { toast(e.message); } }
async function save(patch, msg = 'Tersimpan.') {
  try { render(await api('experiment_save', { settings: { ...S, ...patch } })); toast(msg); } catch (e) { toast(e.message); }
}
$('save').onclick = async () => {
  await save({ start: $('f-start').value, rate: +$('f-rate').value, topup: +$('f-topup').value, fixed_month: +$('f-fixed').value });
  closeSet();
};

load();
setInterval(() => { if (!document.hidden && $('dlg').hidden && $('team').hidden) api('experiment', null, q()).then(render).catch(() => {}); }, 30000);
</script>
</body>
</html>
