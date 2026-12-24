<?php
require __DIR__ . '/config.php';
require_local();
ensure_dirs();
$tab = in_array($_GET['tab'] ?? '', ['compress', 'keys', 'export', 'drive'], true) ? $_GET['tab'] : 'storage';
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="dark">
<meta name="theme-color" content="#0a0b0d">
<link rel="icon" type="image/png" href="assets/favicon-32.png">
<title>Pengaturan · BisaClip</title>
<link rel="stylesheet" href="assets/app.css?v=<?= filemtime(__DIR__ . '/assets/app.css') ?>">
<style>
  .eyebrow { font-size: 12px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; margin-bottom: 4px; }
  .head { padding: 18px 20px; background: linear-gradient(120deg, rgba(0, 88, 211, .14), transparent 55%), var(--surface); }
  .head h1 { font-size: 20px; margin: 0 0 4px; }
  .head p, .sec p { margin: 0; font-size: 13px; color: var(--muted); line-height: 1.5; }
  .sec { margin-top: 18px; padding: 20px; }
  .sec h2 { font-size: 16px; margin: 0 0 4px; }
  .ex-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; margin: 16px 0; }
  .ex-grid > div { padding: 12px 14px; border-radius: 12px; background: var(--surface-2); }
  .ex-grid small { display: block; font-size: 11.5px; color: var(--muted); }
  .ex-grid b { display: block; margin-top: 3px; font-size: 15px; }
  .ex-row { display: flex; align-items: flex-end; gap: 10px; flex-wrap: wrap; }
  /* Google Drive */
  .switch { display: inline-flex; align-items: center; gap: 8px; cursor: pointer; font-size: 13.5px; }
  /* Semua pilihan aktif/nonaktif tampil sebagai toggle; menyala biru (gradasi) saat aktif */
  .switch input { -webkit-appearance: none; appearance: none; position: relative; flex: none; width: 36px; height: 20px; margin: 0;
    border-radius: 999px; border: 1px solid var(--border); background: var(--surface-3); cursor: pointer; transition: background .2s, box-shadow .2s; }
  .switch input::after { content: ""; position: absolute; top: 2px; left: 2px; width: 14px; height: 14px; border-radius: 50%;
    background: #fff; box-shadow: none; transition: transform .2s; }
  .switch input:checked { background: var(--grad); border-color: transparent; box-shadow: none; }
  .switch input:checked::after { transform: translateX(16px); }
  .switch input:disabled { opacity: .5; cursor: default; }
  .switch input:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
  .dv-acct { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; margin: 16px 0; padding: 14px 16px; border-radius: 14px; background: var(--surface-2); }
  .dv-acct .dot { width: 9px; height: 9px; border-radius: 50%; background: var(--muted); flex: none; }
  .dv-acct .dot.ok { background: var(--ok); box-shadow: 0 0 0 3px var(--ok-soft); }
  .dv-acct .tx { flex: 1; min-width: 180px; }
  .dv-acct .tx b { display: block; font-size: 14px; }
  .dv-acct .tx small { display: block; font-size: 12px; color: var(--muted); }
  .dv-acct .acts { display: flex; gap: 6px; flex-wrap: wrap; }
  .dv-acct code { font-size: 11.5px; }
  .dv-up { margin: -6px 0 16px; padding: 12px 14px; border-radius: 12px; background: rgba(30, 112, 240, .1); border: 1px solid rgba(30, 112, 240, .3); font-size: 12.5px; }
  .dv-up.err { background: rgba(229, 72, 77, .08); border-color: rgba(229, 72, 77, .3); }
  .dv-up .bar { height: 6px; margin-top: 8px; border-radius: 3px; background: var(--surface-3); overflow: hidden; }
  .dv-up .bar i { display: block; height: 100%; background: var(--accent); }
  .dv-grid { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 12px; align-items: end; }
  .dv-auto { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 9px 14px; border-radius: 12px; background: var(--surface-2); }
  .dv-auto b { display: block; font-size: 13px; }
  .dv-auto small { display: block; font-size: 11.5px; color: var(--muted); }
  .dv-adv { margin-top: 14px; }
  .dv-adv summary { cursor: pointer; font-size: 12.5px; color: var(--muted); }
  .dv-adv .kf { margin-top: 10px; }
  .dv-note { margin-top: 10px; font-size: 12px; color: var(--muted); line-height: 1.5; }
  @media (max-width: 560px) { .dv-grid { grid-template-columns: 1fr; } }
  .ex-name.ex-month { flex: 0 0 190px; min-width: 160px; }
  .ex-name { flex: 1; min-width: 200px; display: flex; flex-direction: column; gap: 6px; font-size: 12px; color: var(--muted); }
  @media (max-width: 560px) { .ex-grid { grid-template-columns: 1fr; } }
  .opts { display: grid; gap: 10px; margin-top: 16px; }
  .opt { display: flex; gap: 14px; align-items: flex-start; padding: 14px 16px; border: 1px solid var(--border); border-radius: 12px; cursor: pointer; transition: border-color .15s, background .15s; }
  .opt:hover { border-color: var(--surface-3); }
  .opt.on { border-color: var(--accent); background: var(--accent-soft); }
  .opt input { margin: 3px 0 0; accent-color: var(--accent); width: 16px; height: 16px; flex: none; }
  .opt .t { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; font-weight: 600; font-size: 14.5px; }
  .opt .d { font-size: 12.5px; color: var(--muted); line-height: 1.5; margin-top: 4px; }
  .opt .sz { font-size: 12px; color: var(--muted); margin-top: 6px; font-variant-numeric: tabular-nums; }
  .note { margin-top: 14px; font-size: 12px; color: var(--muted); }
  /* Tab: Manajemen storage / Kompresi */
  .tabs { display: flex; gap: 4px; margin-top: 16px; padding: 4px; border: 1px solid var(--border); border-radius: 12px; background: var(--surface-2); width: fit-content; max-width: 100%;
    overflow-x: auto; scrollbar-width: none; }
  .tabs::-webkit-scrollbar { display: none; }
  .tabs a { flex: none; white-space: nowrap; }
  .tabs a { display: inline-flex; align-items: center; gap: 7px; padding: 7px 14px; border-radius: 9px; color: var(--muted); font-size: 13.5px; font-weight: 600; text-decoration: none; }
  .tabs a .i { width: 15px; height: 15px; }
  .tabs a:hover { color: var(--text); }
  .tabs a.on { background: var(--accent-soft); color: var(--accent-fg); }
  /* Pemakaian disk */
  .use-total { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-top: 14px; }
  .use-total b { font-size: 26px; font-variant-numeric: tabular-nums; }
  .use-total span { font-size: 12.5px; color: var(--muted); }
  .use-bar { display: flex; height: 12px; margin-top: 10px; border-radius: 999px; overflow: hidden; background: var(--surface-3); }
  .use-bar i { display: block; height: 100%; min-width: 2px; }
  .use-list { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 6px 18px; margin-top: 14px; }
  .use-row { display: flex; align-items: center; gap: 9px; font-size: 13px; padding: 4px 0; }
  .use-row .dot { width: 10px; height: 10px; border-radius: 3px; flex: none; }
  .use-row .n { flex: 1; min-width: 0; color: var(--text-2); }
  .use-row .v { font-weight: 600; font-variant-numeric: tabular-nums; }
  /* Kartu aksi pembersihan */
  .act { display: grid; grid-template-columns: 44px minmax(0, 1fr) auto; gap: 14px; align-items: center; margin-top: 14px; padding: 16px; border: 1px solid var(--border); border-radius: 14px; background: var(--surface-2); }
  .act .ic { width: 44px; height: 44px; display: grid; place-items: center; border-radius: 12px; background: rgba(229, 72, 77, .14); color: #ff8a80; }
  .act .ic .i { width: 20px; height: 20px; }
  .act h3 { margin: 0; font-size: 14.5px; }
  .act p { margin: 3px 0 0; font-size: 12.5px; color: var(--muted); line-height: 1.5; }
  .act .gain { color: #4fd28a; font-weight: 700; }
  .act .keep { margin-top: 6px; font-size: 12px; color: var(--text-2); display: flex; gap: 6px; align-items: center; }
  .act .keep .i { width: 13px; height: 13px; color: #4fd28a; flex: none; }
  .act .btn.go { background: rgba(229, 72, 77, .14); color: #ff8a80; box-shadow: inset 0 0 0 1px rgba(229, 72, 77, .45); font-weight: 600; white-space: nowrap; }
  .act .btn.go:hover { background: rgba(229, 72, 77, .24); }
  .act .btn.go:disabled { opacity: .45; cursor: default; background: transparent; }
  /* Pilih room yang video sumbernya dihapus */
  .rp { grid-column: 1 / -1; margin-top: 2px; border-top: 1px solid var(--border); padding-top: 12px; }
  .rp-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 8px; font-size: 12.5px; color: var(--muted); }
  .rp-head button { border: 0; background: none; color: var(--accent-fg); font: inherit; font-weight: 600; cursor: pointer; padding: 2px 4px; }
  .rp-list { display: grid; gap: 6px; max-height: 360px; overflow-y: auto; }
  .rp-row { display: grid; grid-template-columns: 20px 64px minmax(0, 1fr) auto; gap: 12px; align-items: center; padding: 8px 10px; border: 1px solid var(--border);
    border-radius: 11px; background: var(--surface); cursor: pointer; transition: border-color .15s, background .15s; }
  .rp-row:hover { border-color: var(--border-strong); }
  .rp-row:has(input:checked) { border-color: rgba(229, 72, 77, .5); background: rgba(229, 72, 77, .06); }
  .rp-row input { width: 16px; height: 16px; margin: 0; accent-color: #e5484d; }
  .rp-row img, .rp-row .ph { width: 64px; height: 36px; border-radius: 6px; object-fit: cover; background: var(--surface-3); }
  .rp-row .tt { min-width: 0; }
  .rp-row .tt b { display: block; font-size: 13px; font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .rp-row .tt small { display: block; font-size: 11.5px; color: var(--muted); margin-top: 1px; }
  .rp-row .v { font-size: 13px; font-weight: 700; color: #4fd28a; font-variant-numeric: tabular-nums; }
  @media (max-width: 640px) { .rp-row { grid-template-columns: 20px minmax(0, 1fr) auto; } .rp-row img, .rp-row .ph { display: none; } }
  /* API key */
  .keys { display: grid; gap: 10px; margin-top: 16px; }
  .key { padding: 14px 16px; border: 1px solid var(--border); border-radius: 12px; background: var(--surface-2); }
  .key .kh { display: flex; align-items: center; gap: 8px; font-size: 14.5px; }
  .key .kd { font-size: 12.5px; color: var(--muted); line-height: 1.5; margin-top: 4px; }
  .key .kd a { color: var(--accent-fg); }
  .key .kf { display: flex; gap: 8px; margin-top: 12px; }
  .key .kf .input { flex: 1; min-width: 0; }
  @media (max-width: 640px) { .key .kf { flex-wrap: wrap; } .key .kf .input { flex-basis: 100%; } }
  .key .pill.ok { background: rgba(79, 210, 138, .14); color: #4fd28a; }
  .key .pill.no { background: rgba(245, 165, 36, .14); color: #f5a524; }
  .rzk-list { display: grid; gap: 6px; margin-top: 12px; }
  .rzk-list:empty { display: none; }
  .rzk-row { display: flex; align-items: center; gap: 10px; padding: 8px 10px; border: 1px solid var(--border); border-radius: 10px; background: var(--surface); }
  .rzk-row .input { flex: 0 1 220px; min-width: 0; height: 32px; }
  .rzk-row .m { font-size: 12.5px; color: var(--muted); flex: 1; min-width: 0; }
  .rzk-row .m b { color: var(--text); font-weight: 600; }
  .rzk-nm { flex: 0 1 200px !important; }
  .rzk-row.def { border-color: rgba(91, 155, 255, .55); background: linear-gradient(0deg, rgba(91, 155, 255, .07), rgba(91, 155, 255, .07)), var(--surface); }
  .rzk-def { display: inline-flex; align-items: center; gap: 6px; height: 30px; padding: 0 11px; border-radius: 999px; border: 1px solid var(--border); background: none;
    color: var(--text-2); font: inherit; font-size: 12px; font-weight: 600; cursor: pointer; white-space: nowrap; }
  .rzk-def:hover { border-color: var(--border-strong); color: var(--text); }
  .rzk-def .dot { width: 12px; height: 12px; border-radius: 50%; border: 1.5px solid var(--muted); }
  .rzk-def.on { border-color: rgba(91, 155, 255, .6); color: #cfe1ff; background: var(--accent-soft); cursor: default; }
  .rzk-def.on .dot { border: 3.5px solid #5B9BFF; background: #fff; }
  .rzk-all { display: flex; align-items: center; gap: 10px; margin-top: 8px; font-size: 12.5px; color: var(--muted); }
  .rzk-all[hidden] { display: none; }
  @media (max-width: 640px) { .act { grid-template-columns: 44px minmax(0, 1fr); } .act .btn.go { grid-column: 1 / -1; } .act details { grid-column: 1 / -1; } }
</style>
</head>
<body>
<div class="wrap">
  <header class="topbar">
    <a class="back" href="index.php" title="Kembali ke Beranda" aria-label="Kembali ke Beranda"><?= icon('arrow-left') ?></a>
    <a class="brand" href="index.php"><img src="assets/logo-96.png" alt=""><span><b>Bisa</b>Clip</span></a>
  </header>

  <div class="card head">
    <div class="eyebrow"><span class="grad-text">Pengaturan</span></div>
    <h1>Pengaturan BisaClip</h1>
    <p>Atur API key layanan AI dan cara BisaClip menyimpan hasil clip di komputer kamu.</p>
    <div id="app-ver" hidden style="align-items:center;gap:10px;flex-wrap:wrap;margin:-4px 0 14px;font-size:13px;color:var(--muted)"></div>
    <nav class="tabs" aria-label="Bagian pengaturan">
      <a href="?tab=storage" class="<?= $tab === 'storage' ? 'on' : '' ?>"><?= icon('layers') ?> Manajemen storage</a>
      <a href="?tab=compress" class="<?= $tab === 'compress' ? 'on' : '' ?>"><?= icon('film') ?> Kompresi hasil clip</a>
      <a href="?tab=keys" class="<?= $tab === 'keys' ? 'on' : '' ?>"><?= icon('lock') ?> API key</a>
      <a href="?tab=drive" class="<?= $tab === 'drive' ? 'on' : '' ?>"><?= icon('upload') ?> Google Drive</a>
      <a href="?tab=export" class="<?= $tab === 'export' ? 'on' : '' ?>"><?= icon('download') ?> Export data modal</a>
    </nav>
  </div>

  <?php if ($tab === 'storage'): ?>
  <section class="card sec">
    <h2>Pemakaian disk BisaClip</h2>
    <p>File yang disimpan BisaClip di komputer ini.</p>
    <div id="use"><div class="empty"><span class="spin"></span></div></div>
  </section>
  <section class="card sec">
    <h2>Bersihkan storage</h2>
    <p>Data room, judul, caption, kalender, dan editan clip tidak ikut terhapus.</p>
    <div id="acts"></div>
  </section>
  <?php elseif ($tab === 'drive'): ?>
  <section class="card sec">
    <h2>Google Drive</h2>
    <p>Clip yang dikirim masuk ke My Drive/<b id="dv-path">bisaclip</b>/hari-N/.</p>
    <div class="dv-acct" id="dv-acct"><div class="empty"><span class="spin"></span></div></div>
    <div class="dv-up" id="dv-up" hidden></div>
    <div class="dv-grid">
      <label class="ex-name"><span>Nama folder di My Drive</span><input class="input" id="dv-root" maxlength="60" spellcheck="false"></label>
      <div class="dv-auto"><span><b>Kirim otomatis</b><small>Setiap clip selesai render</small></span><label class="switch"><input type="checkbox" id="dv-auto"></label></div>
    </div>
    <details class="dv-adv"><summary>Client ID Google sendiri (opsional)</summary>
      <div class="dv-note" id="dv-shared" hidden>Akun ini memakai ID aplikasi bawaan rclone yang sedang dipensiunkan Google. Buat client ID sendiri mengikuti
        <a href="https://rclone.org/drive/#making-your-own-client-id" target="_blank" rel="noopener">panduan rclone</a>, simpan, lalu klik <b>Ganti akun</b>.</div>
      <div class="kf"><input class="input" id="dv-cid" placeholder="….apps.googleusercontent.com" autocomplete="off"><input class="input" id="dv-csec" type="password" placeholder="GOCSPX-…" autocomplete="off"></div>
    </details>
    <div class="kf" style="margin-top:14px"><button class="btn primary" id="dv-save"><?= icon('check') ?> Simpan</button></div>
  </section>
  <?php elseif ($tab === 'export'): ?>
  <section class="card sec">
    <h2>Export data modal</h2>
    <p>Unduh catatan biaya AI & produksi clip di laptop ini, lalu kirim filenya ke admin.</p>
    <div class="ex-grid" id="ex-sum"><div class="empty"><span class="spin"></span></div></div>
    <div class="ex-row">
      <label class="ex-name ex-month"><span>Bulan</span><select class="input" id="ex-month"><option value="">Semua data</option></select></label>
      <label class="ex-name"><span>Nama kamu / laptop</span><input class="input" id="ex-name" maxlength="40" autocomplete="off" spellcheck="false"></label>
      <button class="btn primary" id="ex-go"><?= icon('download') ?> Export data modal</button>
    </div>
  </section>
  <?php elseif ($tab === 'keys'): ?>
  <section class="card sec">
    <h2>API key</h2>
    <p>Disimpan hanya di komputer ini. Key dicek ke server dulu sebelum disimpan.</p>
    <div class="keys">
      <div class="key" data-key="gemini">
        <div class="kh"><b>Gemini</b><span class="pill" data-st>…</span></div>
        <div class="kd">Wajib untuk mencari momen viral, judul &amp; caption. Kalau kosong, BisaClip memakai key bawaan (kuota gratis bersama).
          Key sendiri gratis di <a href="https://aistudio.google.com/apikey" target="_blank" rel="noopener">aistudio.google.com/apikey</a> dan lebih lega kuotanya.</div>
        <div class="kf"><input class="input" type="password" autocomplete="off" spellcheck="false" placeholder="Tempel API key Gemini"><button class="btn primary" data-save>Simpan</button><button class="btn" data-del hidden>Hapus</button></div>
      </div>
      <div class="key" data-key="elevenlabs">
        <div class="kh"><b>ElevenLabs</b><span class="pill" data-st>…</span></div>
        <div class="kd">Opsional, untuk membuat sound effect dengan AI. Ambil di <a href="https://elevenlabs.io/app/settings/api-keys" target="_blank" rel="noopener">elevenlabs.io</a></div>
        <div class="kf"><input class="input" type="password" autocomplete="off" spellcheck="false" placeholder="Tempel API key ElevenLabs"><button class="btn primary" data-save>Simpan</button><button class="btn" data-del hidden>Hapus</button></div>
      </div>
      <div class="key" data-key="magnific">
        <div class="kh"><b>Magnific</b><span class="pill" data-st>…</span></div>
        <div class="kd">Opsional, sumber stock footage tambahan untuk Clip narasi (selain YouTube). Buat key di
          <a href="https://www.magnific.com/user/organization/api-keys" target="_blank" rel="noopener">magnific.com → API Keys</a> (login dengan akun administrator).</div>
        <div class="kf"><input class="input" type="password" autocomplete="off" spellcheck="false" placeholder="Tempel API key Magnific"><button class="btn primary" data-save>Simpan</button><button class="btn" data-del hidden>Hapus</button></div>
      </div>
      <div class="key" data-key="unggahin" id="ugk">
        <div class="kh"><b>Unggahin</b><span class="pill" data-st>…</span></div>
        <div class="kd">Opsional, kirim clip ke TikTok lewat <a href="https://unggahin.com" target="_blank" rel="noopener">unggahin.com</a>.
          Buat key di Unggahin → <b>API &amp; MCP</b> (izin read &amp; write). Clip masuk sebagai <b>draft</b>: pengaturan TikTok &amp; jadwalnya dipilih di Unggahin.</div>
        <div class="ugh-info kd" hidden></div>
        <div class="kf"><input class="input" type="password" autocomplete="off" spellcheck="false" placeholder="Tempel API key Unggahin (ugh_…)"><button class="btn primary" data-save>Simpan</button><button class="btn" data-del hidden>Hapus</button></div>
      </div>
      <div class="key" id="rzk">
        <div class="kh"><b>Repliz</b><span class="pill" data-st>…</span></div>
        <div class="kd">Opsional, untuk menjadwalkan clip ke TikTok, Instagram, YouTube &amp; Facebook lewat <a href="https://repliz.com" target="_blank" rel="noopener">repliz.com</a> (paket Premium / Gold).
          Ambil di Repliz → Settings → Public API → buat Access Key &amp; Secret Key. Bisa lebih dari satu akun Repliz (mis. kantor &amp; pribadi):
          pilih satu sebagai <b>default</b>: akun media sosial &amp; jadwal dari akun itu yang dimuat di Jadwalkan post dan Kalender upload.</div>
        <div class="rzk-list"></div>
        <div class="rzk-all" hidden></div>
        <div class="kf rzk-add"><input class="input rzk-nm" maxlength="40" autocomplete="off" spellcheck="false" placeholder="Nama (mis. Kantor / Pribadi)"><input class="input" type="password" autocomplete="off" spellcheck="false" placeholder="Access Key" data-part="access"><input class="input" type="password" autocomplete="off" spellcheck="false" placeholder="Secret Key" data-part="secret"><button class="btn primary" data-rz-add>Tambah</button></div>
      </div>
    </div>
  </section>
  <section class="card sec" id="ytc">
    <h2>Cookies YouTube</h2>
    <p>Isi ini kalau muncul error <i>"Sign in to confirm you’re not a bot"</i>. YouTube kadang memblokir koneksi internet yang terlalu sering mengambil video,
      dan cookies membuat BisaClip dikenali sebagai akun yang sudah login.</p>
    <ol class="kd" style="margin:10px 0 0;padding-left:18px;line-height:1.7">
      <li>Pakai <b>akun YouTube cadangan</b> (jangan akun utama), login di Chrome, lalu buka youtube.com.</li>
      <li>Pasang ekstensi <a href="https://chromewebstore.google.com/detail/get-cookiestxt-locally/cclelndahbckbenkjhflpdbgdldlbecc" target="_blank" rel="noopener">Get cookies.txt LOCALLY</a>, klik ikonnya di tab youtube.com → <b>Copy</b>.</li>
      <li>Tempel di bawah lalu Simpan. Kalau error muncul lagi beberapa minggu kemudian, ulangi langkah ini.</li>
    </ol>
    <div class="kh" style="margin-top:12px"><b>Status</b><span class="pill" data-st>…</span></div>
    <textarea class="input" rows="5" spellcheck="false" style="width:100%;margin-top:8px;font-family:ui-monospace,monospace;font-size:12px" placeholder="# Netscape HTTP Cookie File&#10;.youtube.com	TRUE	/	TRUE	…"></textarea>
    <div class="kf" style="margin-top:8px"><button class="btn primary" data-save>Simpan cookies</button><button class="btn" data-del hidden>Hapus</button></div>
  </section>
  <?php else: ?>
  <section class="card sec">
    <h2>Kompresi hasil clip</h2>
    <p>Semua pilihan menjaga ketajaman clip. Bedanya ada di ukuran file dan perangkat yang bisa memutarnya.</p>
    <div class="opts" id="opts"><div class="empty"><span class="spin"></span></div></div>
    <div class="note">Berlaku untuk clip yang di-render setelah ini. Clip yang sudah ada tidak berubah.</div>
  </section>
  <?php endif; ?>
</div>

<script src="assets/common.js?v=<?= filemtime(__DIR__ . '/assets/common.js') ?>"></script>
<script>
// Aplikasi desktop: versi kode BisaClip + tombol cek update (lihat bagian Update aplikasi di common.js)
if (window.bisaclipDesktop) (async () => {
  const box = $('app-ver');
  const paint = r => {
    box.hidden = false;
    box.style.display = 'flex';
    box.innerHTML = `<span>Versi aplikasi <b>${esc(r.current || '')}</b>${r.available ? ` · versi baru <b>${esc(r.latest)}</b> tersedia` : r.error ? '' : ' · terbaru'}</span>
      <button class="btn sm" type="button" id="app-upd">${ic(r.available ? 'download' : 'refresh')} ${r.available ? 'Update sekarang' : 'Cek update'}</button>`;
    $('app-upd').onclick = async () => {
      if (r.available) return window.bcUpdateOpen();
      $('app-upd').disabled = true;
      const n = await window.bisaclipDesktop.check(true);
      if (n.error) { toast(n.error); $('app-upd').disabled = false; return; }
      paint(n);
      if (!n.available) toast('BisaClip sudah versi terbaru');
    };
  };
  try { paint(await window.bisaclipDesktop.check(false)); } catch {}
})();
</script>
<script>
const TAB = <?= json_encode($tab) ?>;
// Google Drive: akun (hubungkan / ganti / putuskan), folder, kirim otomatis, client ID sendiri, status unggahan
if (TAB === 'drive') {
  let Y = null, S = null, poll = null;
  const mb = b => (b / 1048576).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' MB';
  const paint = () => {
    $('dv-path').textContent = S.drive_root;
    if (document.activeElement !== $('dv-root')) $('dv-root').value = S.drive_root;
    $('dv-auto').checked = !!S.drive_auto;
    $('dv-shared').hidden = !Y.shared_client;
    $('dv-cid').placeholder = Y.has_client ? 'tersimpan (isi untuk mengganti)' : '….apps.googleusercontent.com';
    $('dv-acct').innerHTML = !Y.rclone
      ? `<span class="dot"></span><div class="tx"><b>rclone belum terpasang</b><small>Jalankan sekali di Terminal: <code>bash install/rclone-mac.sh</code></small></div>`
      : `<span class="dot ${Y.ready ? 'ok' : ''}"></span><div class="tx"><b>${Y.ready ? 'Terhubung' : Y.connecting ? 'Menunggu login Google…' : 'Belum terhubung'}</b>
          <small>${Y.ready ? esc(Y.email || 'Akun Google') : 'Login akun Google sekali, lalu clip diunggah langsung oleh BisaClip.'}</small></div>
        <div class="acts">${Y.ready ? `<a class="btn sm" href="${esc(Y.url)}" target="_blank" rel="noopener">${ic('external')} Folder Drive</a>
          <button class="btn sm ghost" data-dv="connect">Ganti akun</button><button class="btn sm ghost" data-dv="off">Putuskan</button>`
          : `<button class="btn sm primary" data-dv="connect">Hubungkan Google Drive</button>`}</div>`;
    // Status unggahan: gagal / sedang mengunggah
    const R = Y.run || {}, c = R.current, total = Math.max(R.total || 0, (R.done || 0) + (Y.pending || 0));
    const pct = total ? Math.min(100, ((R.done || 0) + (c ? c.pct / 100 : 0)) / total * 100) : 0;
    const up = $('dv-up');
    if (Y.ready && Y.errors) { up.className = 'dv-up err'; up.innerHTML = `<b>${Y.errors} file gagal diunggah.</b> ${esc(Y.error || '')} <button class="btn sm" data-dv="retry" style="margin-left:8px">Coba lagi</button>`; up.hidden = false; }
    else if (Y.ready && (Y.pending || R.running)) { up.className = 'dv-up'; up.innerHTML = `<b>Mengunggah ${Math.floor(pct)}%</b>${c ? ` · ${esc(c.name)} · ${mb(c.size * c.pct / 100)} / ${mb(c.size)}` : ` · ${Y.pending} file antri`}<div class="bar"><i style="width:${pct}%"></i></div>`; up.hidden = false; }
    else if (!Y.ready && Y.pending) { up.className = 'dv-up err'; up.innerHTML = `<b>${Y.pending} file menunggu diunggah</b> · hubungkan Google Drive dulu.`; up.hidden = false; }
    else up.hidden = true;
    clearTimeout(poll);
    if (Y.connecting || (Y.ready && (Y.pending || R.running))) poll = setTimeout(load, 2500);
  };
  const load = () => api('drive_status').then(d => { Y = d.sync; return S ? paint() : api('drive_settings').then(x => { S = x.settings; paint(); }); }).catch(e => toast(e.message));
  load();
  document.addEventListener('click', async e => {
    const b = e.target.closest('[data-dv]');
    if (!b) return;
    try {
      if (b.dataset.dv === 'connect') {
        const win = window.open('about:blank', '_blank');   // dibuka saat klik supaya tidak diblokir browser
        const { url } = await api('drive_connect', {});
        if (win) win.location = url; else location.href = url;
        toast('Login dengan akun Google di tab baru, lalu klik Izinkan.');
        setTimeout(load, 1500);
      } else if (b.dataset.dv === 'off') {
        if (!await bcConfirm({ title: 'Putuskan Google Drive?', text: 'Clip berikutnya tidak diunggah sampai dihubungkan lagi. File yang sudah di Drive tidak terhapus.', ok: 'Putuskan' })) return;
        Y = (await api('drive_disconnect', {})).sync; paint(); toast('Google Drive diputuskan.');
      } else if (b.dataset.dv === 'retry') {
        Y = (await api('drive_retry', {})).sync; paint();
      }
    } catch (err) { toast(err.message); }
  });
  $('dv-auto').onchange = async () => {
    try { const d = await api('drive_settings', { drive_auto: $('dv-auto').checked }); S = d.settings; Y = d.sync; paint();
      toast(S.drive_auto ? 'Clip baru otomatis dikirim ke Drive.' : 'Kirim otomatis dimatikan.'); } catch (e) { toast(e.message); }
  };
  $('dv-save').onclick = async () => {
    try {
      const cid = $('dv-cid').value.trim(), csec = $('dv-csec').value.trim();
      if (cid || csec) await api('drive_client', { id: cid, secret: csec });
      const d = await api('drive_settings', { drive_root: $('dv-root').value.trim() || 'bisaclip' });
      S = d.settings; Y = d.sync; $('dv-cid').value = $('dv-csec').value = ''; paint();
      toast(cid ? 'Tersimpan. Klik Ganti akun untuk menghubungkan ulang dengan client ID baru.' : 'Tersimpan.');
    } catch (e) { toast(e.message); }
  };
}
// Export data modal: ringkasan isi file + unduh (nama dipakai untuk mengenali laptop ini di rekap admin)
if (TAB === 'export') {
  const nf = new Intl.NumberFormat('id-ID');
  const day = ts => new Date(ts * 1000).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
  const monthName = m => new Date(m + '-01T12:00:00').toLocaleDateString('id-ID', { month: 'long', year: 'numeric' });
  const info = () => api('modal_export_info', null, $('ex-month').value ? '&month=' + $('ex-month').value : '').then(d => {
    if (!$('ex-name').value) $('ex-name').value = d.device.name;
    // Pilihan bulan: bulan yang punya data, terbaru dulu (bawaan: bulan berjalan / terbaru)
    if ($('ex-month').options.length === 1 && d.months.length) {
      $('ex-month').insertAdjacentHTML('beforeend', d.months.map(m => `<option value="${m}">${monthName(m)}</option>`).join(''));
      $('ex-month').value = d.months[0];
      return info();
    }
    $('ex-sum').innerHTML = [
      ['Catatan biaya AI', nf.format(d.gemini)],
      ['Catatan produksi', nf.format(d.production)],
      ['Rentang data', d.range ? `${day(d.range[0])} – ${day(d.range[1])}` : 'Belum ada data'],
    ].map(([k, v]) => `<div><small>${k}</small><b>${v}</b></div>`).join('');
  }).catch(e => { $('ex-sum').innerHTML = `<div class="empty">${esc(e.message)}</div>`; });
  info();
  $('ex-month').onchange = info;
  $('ex-go').onclick = () => {
    const name = $('ex-name').value.trim();
    if (!name) { $('ex-name').focus(); return toast('Isi nama kamu dulu'); }
    location.href = 'api.php?action=modal_export&name=' + encodeURIComponent(name) + ($('ex-month').value ? '&month=' + $('ex-month').value : '');
    toast('File export diunduh · kirim ke admin');
  };
}
let S = null;
function paint() {
  const cur = S.settings.clip_codec;
  $('opts').innerHTML = Object.entries(S.codecs).map(([id, c]) => `<label class="opt${id === cur ? ' on' : ''}">
      <input type="radio" name="codec" value="${id}"${id === cur ? ' checked' : ''}>
      <div><div class="t">${esc(c.name)} <span class="pill accent">${esc(c.tag)}</span></div>
        <div class="d">${esc(c.desc)}</div><div class="sz">${esc(c.size)}</div></div>
    </label>`).join('');
}
$('opts')?.addEventListener('change', async e => {
  const prev = S.settings.clip_codec;
  S.settings.clip_codec = e.target.value;
  paint();
  try { S.settings = (await api('settings_save', { clip_codec: e.target.value })).settings; toast('Pengaturan disimpan'); }
  catch (err) { S.settings.clip_codec = prev; paint(); toast(err.message); }
});
if (TAB === 'compress') api('settings').then(d => { S = d; paint(); })
  .catch(err => { $('opts').innerHTML = `<div class="empty">${esc(err.message)}</div>`; });

/* ---------- API key ---------- */
async function loadKeys() {
  const d = await api('keys');
  paintRzKeys(d.repliz_keys || [], d.repliz_default ?? '');
  document.querySelectorAll('.key[data-key]').forEach(el => {
    const v = d[el.dataset.key], st = el.querySelector('[data-st]'), def = !v && el.dataset.key === 'gemini' && d.gemini_default;
    st.className = 'pill ' + (v || def ? 'ok' : 'no');
    st.textContent = v ? 'Terpasang ' + v : def ? 'Memakai key bawaan' : 'Belum diisi';
    el.querySelector('[data-del]').hidden = !v;
  });
  // Unggahin: workspace & akun TikTok yang terhubung
  const ui = $('ugk').querySelector('.ugh-info');
  ui.hidden = !d.unggahin;
  if (d.unggahin) {
    ui.textContent = 'Memuat akun Unggahin…';
    api('ugh_info').then(r => {
      const a = r.info.accounts;
      ui.innerHTML = `Workspace <b>${esc(r.info.workspace)}</b> · ${a.length ? a.map(x => `${esc(x.name)}${x.reconnect ? ' (perlu disambung ulang)' : x.paused ? ' (dijeda)' : ''}`).join(', ') : 'belum ada akun TikTok terhubung'}`;
    }).catch(err => { ui.textContent = err.message; });
  }
  const yc = $('ytc'), ys = yc.querySelector('[data-st]');
  ys.className = 'pill ' + (d.youtube_cookies ? 'ok' : 'no');
  ys.textContent = d.youtube_cookies ? 'Terpasang · ' + d.youtube_cookies : 'Belum dipasang';
  yc.querySelector('[data-del]').hidden = !d.youtube_cookies;
}
if (TAB === 'keys') $('ytc').addEventListener('click', async e => {
  const b = e.target.closest('[data-save],[data-del]');
  if (!b || b.disabled) return;
  const ta = $('ytc').querySelector('textarea'), del = 'del' in b.dataset;
  if (del ? !await bcConfirm({ title: 'Hapus cookies YouTube?', text: 'BisaClip kembali mengambil video tanpa login.' }) : !ta.value.trim()) return ta.focus();
  const label = b.textContent;
  b.disabled = true;
  b.innerHTML = '<span class="spin"></span>';
  try {
    await api('yt_cookies_save', { cookies: del ? '' : ta.value });
    ta.value = '';
    toast(del ? 'Cookies YouTube dihapus' : 'Cookies YouTube disimpan');
    await loadKeys();
  } catch (err) { toast(err.message); }
  b.disabled = false;
  b.textContent = label;
});
// Repliz: beberapa akun (kantor, pribadi, …), masing-masing Access Key & Secret Key sendiri
function paintRzKeys(list, def = '') {
  const el = $('rzk'), st = el.querySelector('[data-st]'), multi = list.length > 1;
  st.className = 'pill ' + (list.length ? 'ok' : 'no');
  st.textContent = list.length ? (list.length > 1 ? `${list.length} akun Repliz terpasang` : 'Terpasang ' + list[0].mask) : 'Belum diisi';
  el.querySelector('.rzk-list').innerHTML = list.map(k => `<div class="rzk-row${multi && def === k.id ? ' def' : ''}" data-kid="${esc(k.id)}">
      <input class="input" value="${esc(k.label)}" maxlength="40" spellcheck="false" title="Nama akun Repliz (klik untuk mengganti)">
      <span class="m">Key <b>${esc(k.mask)}</b>${k.active ? ` · ${k.active} jadwal berjalan` : ''}</span>
      ${multi ? `<button class="rzk-def${def === k.id ? ' on' : ''}" type="button" data-rz-def="${esc(k.id)}" title="Akun media sosial & jadwal dari akun Repliz ini yang ditampilkan"><span class="dot"></span>${def === k.id ? 'Default' : 'Jadikan default'}</button>` : ''}
      <button class="btn" type="button" data-rz-del>Hapus</button></div>`).join('');
  const all = el.querySelector('.rzk-all');
  all.hidden = !multi;
  all.innerHTML = `<button class="rzk-def${def === '' ? ' on' : ''}" type="button" data-rz-def=""><span class="dot"></span>Tampilkan semua akun Repliz</button>
    <span>${def === '' ? 'Akun & jadwal dari semua akun Repliz ditampilkan bersamaan.' : 'Jadwalkan post, Kalender upload, Arsip & room akun hanya memuat akun Repliz default.'}</span>`;
  el.querySelector('.rzk-nm').placeholder = list.length ? 'Nama akun baru (mis. Pribadi)' : 'Nama (mis. Kantor)';
}
if (TAB === 'keys') {
  const rz = $('rzk');
  rz.addEventListener('click', async e => {
    const dfb = e.target.closest('[data-rz-def]');
    if (dfb) {
      if (dfb.classList.contains('on')) return;
      try {
        await api('repliz_key_default', { id: dfb.dataset.rzDef });
        toast(dfb.dataset.rzDef ? `"${dfb.closest('.rzk-row').querySelector('input').value}" jadi Repliz default` : 'Semua akun Repliz ditampilkan');
        await loadKeys();
      } catch (err) { toast(err.message); }
      return;
    }
    const b = e.target.closest('[data-rz-add],[data-rz-del]');
    if (!b || b.disabled) return;
    const label0 = b.textContent;
    if ('rzDel' in b.dataset) {
      const row = b.closest('.rzk-row'), nm = row.querySelector('input').value;
      if (!await bcConfirm({ title: `Hapus akun Repliz "${nm}"?`, text: 'Akun media sosial dari akun Repliz ini tidak muncul lagi di dialog Jadwalkan post. Postingan yang sudah tayang tidak terpengaruh.' })) return;
      b.disabled = true; b.innerHTML = '<span class="spin"></span>';
      try { await api('repliz_key_remove', { id: row.dataset.kid }); toast('Akun Repliz dihapus'); await loadKeys(); }
      catch (err) { toast(err.message); b.disabled = false; b.textContent = label0; }
      return;
    }
    const [nm, ac, se] = [...rz.querySelectorAll('.rzk-add input')], empty = [ac, se].find(i => !i.value.trim());
    if (empty) return empty.focus();
    b.disabled = true; b.innerHTML = '<span class="spin"></span>';
    try {
      await api('repliz_key_add', { label: nm.value.trim(), access: ac.value.trim(), secret: se.value.trim() });
      [nm, ac, se].forEach(i => { i.value = ''; });
      toast('Akun Repliz valid & ditambahkan');
      await loadKeys();
    } catch (err) { toast(err.message); }
    b.disabled = false; b.textContent = label0;
  });
  rz.addEventListener('change', async e => {
    const row = e.target.closest('.rzk-row');
    if (!row) return;
    try { await api('repliz_key_label', { id: row.dataset.kid, label: e.target.value.trim() }); toast('Nama akun Repliz disimpan'); }
    catch (err) { toast(err.message); }
  });
  rz.addEventListener('keydown', e => {
    if (e.key !== 'Enter') return;
    if (e.target.closest('.rzk-add')) rz.querySelector('[data-rz-add]').click();
    else if (e.target.closest('.rzk-row')) e.target.blur();
  });
  loadKeys().catch(err => toast(err.message));
  document.querySelector('.keys').addEventListener('click', async e => {
    const b = e.target.closest('[data-save],[data-del]'), el = b?.closest('.key');
    if (!b || b.disabled) return;
    // Repliz punya dua kolom (Access Key & Secret Key): keduanya wajib, dikirim sebagai "access:secret"
    const inps = [...el.querySelectorAll('input')], del = 'del' in b.dataset, empty = inps.find(i => !i.value.trim());
    if (del ? !await bcConfirm({ title: 'Hapus API key ini?', text: 'Fitur yang memakai key ini berhenti sampai key baru diisi.' }) : empty) return empty?.focus();
    const label = b.textContent;
    b.disabled = true;
    b.innerHTML = '<span class="spin"></span>';
    try {
      await api('keys_save', { name: el.dataset.key, key: del ? '' : inps.map(i => i.value.trim()).join(':') });
      inps.forEach(i => { i.value = ''; });
      toast(del ? 'API key dihapus' : 'API key valid & disimpan');
      await loadKeys();
    } catch (err) { toast(err.message); }
    b.disabled = false;
    b.textContent = label;
  });
  document.querySelector('.keys').addEventListener('keydown', e => {
    if (e.key === 'Enter' && e.target.matches('input') && e.target.closest('.key[data-key]')) e.target.closest('.key').querySelector('[data-save]').click();
  });
}

/* ---------- Manajemen storage ---------- */
const GROUPS = [
  ['source', 'Video sumber (original)', '#e5484d'],
  ['parts', 'Potongan sumber', '#f5a524'],
  ['old', 'Render lama (riwayat)', '#d6409f'],
  ['current', 'Render terbaru', '#1e70f0'],
  ['downloads', 'Unduhan lain', '#6e56cf'],
  ['proxy', 'Preview editor', '#12a594'],
  ['campaign', 'Bahan campaign', '#e54666'],
  ['manual', 'Footage project', '#3e63dd'],
  ['music', 'Library musik', '#8e4ec6'],
  ['models', 'Model AI', '#697177'],
];
let busy = '';
let picked = null; // Set id room yang dipilih (null = belum pernah diatur: semua terpilih)
function paintStorage(I) {
  const g = I.groups, total = GROUPS.reduce((a, [k]) => a + g[k].bytes, 0);
  $('use').innerHTML = `<div class="use-total"><b>${fmtSize(total) || '0 MB'}</b><span>Sisa ruang disk: ${fmtSize(I.disk_free)}</span></div>
    <div class="use-bar">${GROUPS.filter(([k]) => g[k].bytes).map(([k, n, c]) => `<i style="width:${g[k].bytes / total * 100}%;background:${c}" title="${n}: ${fmtSize(g[k].bytes)}"></i>`).join('')}</div>
    <div class="use-list">${GROUPS.map(([k, n, c]) => `<div class="use-row"><i class="dot" style="background:${c}"></i><span class="n">${n}</span><span class="v">${fmtSize(g[k].bytes) || '—'}</span></div>`).join('')}</div>`;
  const rooms = I.rooms || [], ids = rooms.map(r => r.id);
  if (!picked) picked = new Set(ids);
  [...picked].forEach(id => { if (!ids.includes(id)) picked.delete(id); });
  const sel = rooms.filter(r => picked.has(r.id)), save = sel.reduce((a, r) => a + r.save, 0), all = sel.length === rooms.length;
  $('acts').innerHTML = `
    <div class="act">
      <span class="ic">${ic('trash')}</span>
      <div><h3>Hapus video sumber original</h3>
        <p>Video lengkap hasil unduhan YouTube dihapus${rooms.some(r => r.repack) ? ', dan potongan sumber yang masih terlalu besar dikecilkan' : ''}. ${!rooms.length ? 'Tidak ada video sumber yang bisa dihapus.'
          : sel.length ? `<span class="gain">±${fmtSize(save)} kembali</span> dari ${sel.length} room terpilih.` : 'Pilih room di bawah.'}</p>
        <div class="keep">${ic('check')} Bagian di sekitar tiap clip disimpan (kualitas sama), jadi clip tetap bisa diedit &amp; dirender ulang.</div></div>
      <button class="btn go" data-act="slim" ${sel.length && !busy ? '' : 'disabled'}>${busy === 'slim' ? '<span class="spin"></span> Menghapus…' : `Hapus ${sel.length && !all ? sel.length + ' room' : 'video sumber'}`}</button>
      ${rooms.length ? `<div class="rp"><div class="rp-head"><span>${sel.length} dari ${rooms.length} room dipilih</span>
          <button type="button" data-rp-all ${busy ? 'disabled' : ''}>${all ? 'Kosongkan' : 'Pilih semua'}</button></div>
        <div class="rp-list">${rooms.map(r => `<label class="rp-row"><input type="checkbox" data-rp="${r.id}" ${picked.has(r.id) ? 'checked' : ''} ${busy ? 'disabled' : ''}>
          ${r.thumb ? `<img src="${esc(r.thumb)}" alt="" loading="lazy" onerror="this.replaceWith(Object.assign(document.createElement('span'),{className:'ph'}))">` : '<span class="ph"></span>'}
          <span class="tt"><b title="${esc(r.title)}">${esc(r.title)}</b><small>${r.repack ? `Potongan sumber ${fmtSize(r.bytes)} dikecilkan` : `Video sumber ${fmtSize(r.bytes)}`}${r.clips ? '' : ' · belum ada clip'}</small></span>
          <span class="v">±${fmtSize(r.save)}</span></label>`).join('')}</div></div>` : ''}
    </div>
    <div class="act">
      <span class="ic">${ic('film')}</span>
      <div><h3>Hapus render lama</h3>
        <p>${g.old.count ? `${g.old.count} file versi lama dari Riwayat render · <span class="gain">${fmtSize(g.old.bytes)} kembali</span>` : 'Tidak ada render lama.'}</p>
        <div class="keep">${ic('check')} Render terbaru tiap clip tetap disimpan.</div></div>
      <button class="btn go" data-act="old" ${g.old.count && !busy ? '' : 'disabled'}>${busy === 'old' ? '<span class="spin"></span> Menghapus…' : 'Hapus render lama'}</button>
    </div>`;
}
async function loadStorage() {
  try { paintStorage(S = await api('storage_info')); }
  catch (err) { $('use').innerHTML = `<div class="empty">${esc(err.message)}</div>`; }
}
if (TAB === 'storage') {
  loadStorage();
  $('acts').addEventListener('change', e => {
    const id = e.target.dataset.rp;
    if (!id) return;
    e.target.checked ? picked.add(id) : picked.delete(id);
    paintStorage(S);
  });
  $('acts').addEventListener('click', async e => {
    if (e.target.closest('[data-rp-all]')) {
      const ids = (S.rooms || []).map(r => r.id);
      picked = new Set(picked.size === ids.length ? [] : ids);
      return paintStorage(S);
    }
    const b = e.target.closest('[data-act]');
    if (!b || busy) return;
    const slim = b.dataset.act === 'slim';
    const sel = (S.rooms || []).filter(r => picked.has(r.id));
    if (!await bcConfirm(slim
      ? { title: `Hapus video sumber original di ${sel.length} room?`, text: `Menghemat ±${fmtSize(sel.reduce((a, r) => a + r.save, 0))}. Bagian di sekitar tiap clip tetap disimpan, jadi clip masih bisa diedit & dirender. Room yang clipnya sedang diproses dilewati.` }
      : { title: `Hapus ${S.groups.old.count} render lama?`, text: `Menghemat ${fmtSize(S.groups.old.bytes)}. Render terbaru tiap clip tetap aman.` })) return;
    busy = b.dataset.act;
    paintStorage(S);
    try {
      const d = await api(slim ? 'storage_slim_all' : 'storage_purge_renders', slim ? { ids: sel.map(r => r.id) } : {});
      toast(`${fmtSize(d.freed) || '0 MB'} ruang disk kembali` + (d.skipped?.length ? ` · ${d.skipped.length} room dilewati (${d.skipped[0].reason})` : ''));
      busy = '';
      paintStorage(S = d.info);
    } catch (err) { busy = ''; toast(err.message); loadStorage(); }
  });
}
</script>
</body>
</html>
