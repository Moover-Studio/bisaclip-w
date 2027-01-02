<?php
// Clip narasi: tulis topik (atau minta ide ke AI) → olah jadi beberapa judul hook → pilih satu → AI menulis narasi, membuat voice over,
// mencari & memilih potongan footage YouTube yang cocok per kalimat, lalu merakitnya cut to cut. API: narasi_* di api.php, proses: narasi_lib.php.
// Tampilan: wizard 4 langkah (Topik → Judul → Pengaturan → Proses) + riwayat video narasi.
require __DIR__ . '/config.php';
require_once __DIR__ . '/editor_lib.php';
require_once __DIR__ . '/narasi_styles.php';
require_local();
$styles = nar_styles_public();
$anim = !empty($_GET['anim']);   // Clip animasi: alur sama dengan narasi, visual dirender sebagai animasi (anim_lib.php)
if ($anim) {
    require_once __DIR__ . '/anim2d_lib.php';
    $anim2d = ['scenes' => array_map(fn($x) => ['n' => $x[0], 'f' => $x[2]], ANIM2D_SCENES), 'items' => ANIM2D_ITEMS, 'icons' => ANIM2D_ICONS, 'moods' => ANIM2D_MOODS, 'latar' => ANIM2D_LATAR, 'aksi' => ANIM2D_AKSI, 'kamera' => ANIM2D_KAMERA];
}
$h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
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
<title><?= $anim ? 'Clip animasi' : 'Clip narasi' ?> · BisaClip</title>
<link rel="stylesheet" href="assets/app.css?v=<?= filemtime(__DIR__ . '/assets/app.css') ?>">
<style>
  :root { --hl: #5B9BFF; --hlc: 61, 139, 255; }
  .wrap.nar { max-width: 1260px; }
  .nhead { display: flex; align-items: flex-end; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin: 6px 2px 22px; }
  .eyebrow { font-size: 11.5px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: #7cc4ff; }
  .nhead h1 { margin: 6px 0 6px; font-size: 26px; letter-spacing: -.015em; }
  .nhead p { margin: 0; max-width: 560px; font-size: 13px; line-height: 1.5; color: var(--muted); }

  /* Stepper */
  .stepper { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); margin-bottom: 18px; }
  .st { position: relative; display: flex; align-items: center; gap: 10px; padding: 0 12px 0 0; border: 0; background: none; color: var(--muted); font: inherit; text-align: left; cursor: default; }
  .st:not(:last-child)::after { content: ""; flex: 1; height: 2px; min-width: 16px; border-radius: 2px; background: var(--border); }
  .st.done:not(:last-child)::after { background: linear-gradient(90deg, var(--hl), rgba(var(--hlc), .35)); }
  .st .no { flex: none; width: 30px; height: 30px; display: grid; place-items: center; border-radius: 50%; border: 1.5px solid var(--border-strong); font-size: 13px; font-weight: 800; background: var(--surface); }
  .st .no .i { width: 15px; height: 15px; stroke-width: 2.6; }
  .st .lb { display: grid; line-height: 1.2; white-space: nowrap; }
  .st .lb b { font-size: 13px; font-weight: 700; color: inherit; }
  .st.on { color: var(--text); }
  .st.on .no { border-color: var(--hl); background: var(--accent); color: #fff; box-shadow: 0 0 0 4px rgba(var(--hlc), .18); }
  .st.done { color: var(--text-2); cursor: pointer; }
  .st.done .no { border-color: transparent; background: var(--accent-soft); color: var(--accent-fg); }
  .st.done:hover .lb b { color: var(--text); }

  /* Panel langkah */
  .panel { padding: 24px 26px; }
  .panel[hidden] { display: none; }
  .ph { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 16px; }
  .ph h2 { margin: 0; font-size: 18px; letter-spacing: -.01em; }
  .ph p { margin: 0; font-size: 13px; color: var(--muted); line-height: 1.5; }
  .pf { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-top: 22px; padding-top: 18px; border-top: 1px solid var(--border); }
  .pf .sp { flex: 1; }
  .pf .btn { height: 40px; padding: 0 18px; }
  .pf .btn.primary { padding: 0 22px; font-weight: 700; }
  .lbl { display: block; margin: 0 0 7px; font-size: 11.5px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--muted); }

  /* 1. Topik */
  .modes { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; margin-bottom: 16px; }
  .modes button { display: grid; gap: 3px; padding: 12px 14px; border: 1px solid var(--border); border-radius: 12px; background: var(--surface-2); color: var(--text); font: inherit; text-align: left; cursor: pointer; transition: border-color .15s; }
  .modes button b { display: flex; align-items: center; gap: 7px; font-size: 14px; }
  .modes button b .i { width: 16px; height: 16px; }
  .modes button small { font-size: 12px; color: var(--muted); line-height: 1.4; }
  .modes button:hover { border-color: rgba(var(--hlc), .55); }
  .modes button.on { border-color: var(--hl); background: var(--accent-soft); }
  .brandbox { display: grid; grid-template-columns: minmax(0, 1fr); gap: 10px; margin-bottom: 16px; padding: 16px; border: 1px solid var(--border); border-radius: 14px; background: rgba(255, 255, 255, .015); }
  .brandbox .opt > label .req { color: #ff8a8a; }
  .brandbox textarea.input { min-height: 76px; resize: vertical; padding: 9px 11px; font-size: 13px; line-height: 1.5; height: auto; }
  .brandbox .hint { padding-left: 134px; margin-top: -4px; font-size: 11.5px; color: var(--muted); }
  .sells { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
  .sells button { display: grid; gap: 2px; padding: 9px 12px; border: 1px solid var(--border); border-radius: 10px; background: var(--surface-2); color: var(--text); font: inherit; text-align: left; cursor: pointer; }
  .sells button b { font-size: 13px; }
  .sells button small { font-size: 11.5px; color: var(--muted); line-height: 1.35; }
  .sells button.on { border-color: var(--hl); background: var(--accent-soft); }
  .hc .sell { display: inline-block; margin-right: 4px; padding: 0 6px; border-radius: 5px; background: rgba(255, 196, 0, .16); color: #ffd25a; font-size: 10.5px; font-weight: 700; }
  @media (max-width: 640px) { .modes, .sells { grid-template-columns: 1fr; } .brandbox .hint { padding-left: 0; } }
  .topic-in { width: 100%; min-height: 96px; resize: vertical; font-size: 15px; line-height: 1.5; padding: 12px 14px; }
  .count { margin-top: 6px; font-size: 11.5px; color: var(--muted); text-align: right; }
  .ideabox { margin-top: 18px; padding: 16px; border: 1px dashed var(--border-strong); border-radius: 14px; background: rgba(255, 255, 255, .015); }
  .ideabox .row { display: flex; gap: 8px; flex-wrap: wrap; }
  .ideabox .row .input { flex: 1; min-width: 200px; height: 38px; font-size: 13px; }
  .ideas { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; margin-top: 12px; }
  .ideas:empty { display: none; }
  .idea { display: grid; gap: 3px; padding: 11px 13px; border: 1px solid var(--border); border-radius: 12px; background: var(--surface-2); color: var(--text); font: inherit; text-align: left; cursor: pointer; transition: border-color .15s, transform .15s; }
  .idea:hover { border-color: rgba(var(--hlc), .55); transform: translateY(-1px); }
  .idea.on { border-color: var(--hl); background: var(--accent-soft); }
  .idea b { font-size: 13px; font-weight: 600; line-height: 1.4; }
  .idea small { font-size: 11.5px; color: var(--muted); line-height: 1.4; }

  /* 2. Judul + riset fakta */
  .chip { display: inline-flex; align-items: center; gap: 8px; max-width: 100%; padding: 5px 6px 5px 12px; border-radius: 999px; background: var(--surface-2); border: 1px solid var(--border); font-size: 12.5px; color: var(--text-2); }
  .chip span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 420px; }
  .chip button { border: 0; border-radius: 999px; background: var(--surface-3); color: var(--text-2); font: inherit; font-size: 11.5px; font-weight: 600; cursor: pointer; padding: 3px 10px; }
  .chip button:hover { color: var(--text); }
  .tgrid { display: grid; grid-template-columns: minmax(0, 1fr) 330px; gap: 20px; align-items: start; }
  .titles { display: grid; gap: 8px; }
  .tt { display: grid; grid-template-columns: 26px minmax(0, 1fr); gap: 12px; padding: 13px 15px; border: 1px solid var(--border); border-radius: 13px; background: var(--surface-2); cursor: pointer; transition: border-color .15s, background .15s; }
  .tt:hover { border-color: var(--border-strong); }
  .tt.on { border-color: var(--hl); background: var(--accent-soft); }
  .tt input { position: absolute; opacity: 0; pointer-events: none; }
  .tt .n { width: 26px; height: 26px; display: grid; place-items: center; border-radius: 8px; background: var(--surface-3); font-size: 12px; font-weight: 800; color: var(--muted); }
  .tt.on .n { background: var(--hl); color: #fff; }
  .tt b { display: block; font-size: 14.5px; line-height: 1.4; }
  .tt .o { display: flex; align-items: baseline; gap: 8px; margin-top: 5px; font-size: 12px; color: var(--muted); line-height: 1.45; }
  .tt .tag { flex: none; padding: 1px 7px; border-radius: 6px; background: rgba(var(--hlc), .14); color: var(--accent-fg); font-size: 10.5px; font-weight: 700; letter-spacing: .02em; }
  .tt .o span:last-child { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .tt.on .o span:last-child { white-space: normal; }
  .own { margin-top: 12px; }
  .own .input { width: 100%; height: 40px; font-size: 13.5px; }
  .skel { height: 64px; border-radius: 13px; background: linear-gradient(90deg, var(--surface-2), var(--surface-3), var(--surface-2)) 0 0 / 200% 100%; animation: sk 1.2s linear infinite; }
  @keyframes sk { to { background-position: -200% 0; } }
  .rs { position: sticky; top: 14px; border: 1px solid var(--border); border-radius: 14px; background: var(--surface-2); overflow: hidden; }
  .rs:empty { display: none; }
  .rs-h { display: flex; align-items: center; gap: 10px; padding: 13px 14px; border-bottom: 1px solid var(--border); }
  .rs-h .ico { flex: none; width: 30px; height: 30px; display: grid; place-items: center; border-radius: 9px; background: rgba(46, 204, 113, .14); color: #4cd38a; }
  .rs-h .ico .i { width: 15px; height: 15px; stroke-width: 2.6; }
  .rs-h b { display: block; font-size: 13.5px; }
  .rs-h small { display: block; font-size: 11.5px; color: var(--muted); }
  .rs-facts { list-style: none; margin: 0; padding: 6px 0; max-height: 380px; overflow-y: auto; counter-reset: f; }
  .rs-facts li { display: grid; grid-template-columns: 20px minmax(0, 1fr); gap: 8px; padding: 7px 14px; font-size: 12.5px; line-height: 1.5; color: var(--text-2); counter-increment: f; }
  .rs-facts li::before { content: counter(f); font-size: 11px; font-weight: 700; color: var(--muted); text-align: right; padding-top: 1px; font-variant-numeric: tabular-nums; }
  .rs-facts li small { display: block; margin-top: 2px; font-size: 11px; color: var(--muted); }
  .rs-src { display: flex; flex-wrap: wrap; gap: 5px; padding: 11px 14px 13px; border-top: 1px solid var(--border); }
  .rs-src a { padding: 2px 8px; border-radius: 6px; background: var(--surface-3); color: var(--text-2); font-size: 11px; text-decoration: none; }
  .rs-src a:hover { color: var(--accent-fg); }
  .rs-note { padding: 0 14px 12px; font-size: 11px; color: var(--muted); line-height: 1.45; }

  /* 3. Pengaturan */
  .setgrid { display: grid; grid-template-columns: minmax(0, 1fr) 280px; gap: 22px; align-items: start; }
  .grp { padding: 16px 0; border-bottom: 1px solid var(--border); }
  .grp:first-child { padding-top: 0; }
  .grp:last-child { border-bottom: 0; }
  .grp h3 { margin: 0 0 12px; font-size: 13px; color: var(--text-2); display: flex; align-items: center; gap: 7px; }
  .grp h3 .i { width: 15px; height: 15px; color: var(--hl); }
  .opt { display: grid; grid-template-columns: 120px minmax(0, 1fr); gap: 10px 14px; align-items: center; font-size: 13px; }
  .opt + .opt { margin-top: 10px; }
  .opt > label { color: var(--text-2); }
  .opt select, .opt .input { height: 36px; width: 100%; font-size: 13px; }
  .astyles { display: grid; grid-template-columns: repeat(auto-fill, minmax(92px, 1fr)); gap: 8px; margin-bottom: 12px; }
  .astyles button { display: flex; flex-direction: column; justify-content: flex-start; text-align: center; padding: 0 0 7px; border: 2px solid var(--border); border-radius: 12px; background: var(--surface-2); color: var(--text-2); font: inherit; font-size: 11.5px; font-weight: 600; line-height: 1.25; cursor: pointer; overflow: hidden; }
  .astyles img { display: block; width: 100%; height: auto; aspect-ratio: 9 / 13; object-fit: cover; object-position: top; margin-bottom: 6px; }
  .astyles span { display: block; width: 100%; padding: 0 4px; margin: auto 0; }
  .astyles button:hover { border-color: var(--border-strong); color: var(--text); }
  .astyles button.on { border-color: var(--hl); background: var(--accent-soft); color: var(--accent-fg); }
  .pills { display: flex; flex-wrap: wrap; gap: 6px; }
  .pill { padding: 7px 13px; border: 1px solid var(--border); border-radius: 10px; background: var(--surface-2); color: var(--text-2); font: inherit; font-size: 12.5px; font-weight: 600; cursor: pointer; }
  .pill:hover { border-color: var(--border-strong); color: var(--text); }
  .pill.on { border-color: var(--hl); background: var(--accent-soft); color: var(--accent-fg); }
  .shapes { display: flex; gap: 10px; flex-wrap: wrap; }
  .shape { display: grid; justify-items: center; gap: 7px; width: 124px; padding: 12px 8px 10px; border: 1px solid var(--border); border-radius: 12px; background: var(--surface-2); color: var(--text-2); font: inherit; font-size: 12px; font-weight: 600; cursor: pointer; text-align: center; }
  .shape i { display: block; border: 2px solid currentColor; border-radius: 4px; opacity: .8; }
  .shape.on { border-color: var(--hl); background: var(--accent-soft); color: var(--accent-fg); }
  .shape small { font-weight: 500; font-size: 10.5px; color: var(--muted); }
  /* Style video: kartu dengan video contoh (diputar otomatis tanpa suara) */
  .anim-note { margin: 10px 0 0; font-size: 12.5px; color: var(--muted); line-height: 1.5; }
  .styles { display: grid; grid-template-columns: repeat(auto-fill, minmax(178px, 1fr)); gap: 12px; }
  .sty { display: grid; grid-template-rows: auto 1fr; padding: 0; border: 1.5px solid var(--border); border-radius: 14px; background: var(--surface-2); color: var(--text); font: inherit; text-align: left; cursor: pointer; overflow: hidden; }
  .sty:hover { border-color: var(--border-strong); }
  .sty.on { border-color: var(--hl); box-shadow: 0 0 0 3px rgba(91, 155, 255, .18); }
  .sty .pv { position: relative; height: 290px; background: #000; overflow: hidden; }
  .sty .pv video, .sty .pv img { width: 100%; height: 100%; object-fit: cover; display: block; }
  .sty .pv .ck { position: absolute; top: 8px; right: 8px; width: 24px; height: 24px; border-radius: 50%; display: none; place-items: center; background: var(--hl); color: #fff; }
  .sty.on .pv .ck { display: grid; }
  .sty .pv .ck .i { width: 14px; height: 14px; }
  .sty .bd { padding: 10px 12px 12px; display: grid; gap: 5px; align-content: start; }
  .sty .bd b { font-size: 13.5px; }
  .sty .bd p { margin: 0; font-size: 11.5px; line-height: 1.45; color: var(--muted); }
  .sty .tg { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 2px; }
  .sty .tg span { font-size: 10.5px; font-weight: 600; padding: 2px 7px; border-radius: 6px; background: rgba(255,255,255,.06); color: var(--text-2); }
  .switch-row { display: flex; align-items: center; gap: 10px; font-size: 13px; color: var(--text-2); cursor: pointer; }
  .switch-row input { width: 17px; height: 17px; accent-color: var(--hl); flex: none; }
  .safe-g .switch-row { align-items: flex-start; }
  .safe-g .switch-row input { margin-top: 2px; }
  .safe-g .switch-row b { display: block; color: var(--text); font-size: 13.5px; }
  .safe-g .switch-row small { display: block; margin-top: 3px; font-size: 12px; line-height: 1.5; color: var(--muted); }
  .safe-note { display: grid; gap: 6px; margin-top: 10px; }
  .safe-note:empty { display: none; }
  .safe-note p { margin: 0; padding: 8px 11px; border-radius: 9px; font-size: 12px; line-height: 1.45; background: var(--warn-soft); color: #f5c77e; }
  .safe-note p.ok { background: var(--ok-soft); color: #8fe3b4; }
  .cred { margin-top: 14px; padding: 12px 14px; border-radius: 12px; border: 1px solid var(--border); background: var(--surface-2); }
  .cred-h { display: flex; align-items: center; gap: 8px; font-size: 12.5px; font-weight: 700; color: var(--text-2); }
  .cred-h .grow { flex: 1; }
  .cred p { margin: 8px 0 0; font-size: 12.5px; line-height: 1.5; color: var(--text-2); white-space: pre-wrap; }
  .tag.safe { background: var(--ok-soft); color: #8fe3b4; border-color: rgba(60, 207, 127, .3); }
  .tag.risk { display: inline-flex; align-items: center; padding: 2px 7px; border-radius: 6px; border: 1px solid rgba(242, 177, 74, .35); background: var(--warn-soft); color: #f5c77e; font-size: 11px; font-weight: 600; white-space: nowrap; margin-left: 6px; }
  .fl .kk { display: flex; flex-direction: column; align-items: flex-end; gap: 5px; } .fl .kk .tag.risk { margin-left: 0; }
  .risk-bar { display: flex; gap: 10px; align-items: flex-start; margin: 12px 0; padding: 11px 13px; border-radius: 12px; background: var(--warn-soft); border: 1px solid rgba(242, 177, 74, .3); color: #f5c77e; font-size: 13px; }
  .risk-bar b { display: block; color: #f5c77e; font-size: 13px; } .risk-bar small { display: block; margin-top: 3px; color: var(--text-2); font-size: 12px; line-height: 1.45; }
  .sum { position: sticky; top: 14px; padding: 16px; border: 1px solid var(--border); border-radius: 14px; background: var(--surface-2); }
  .sum h4 { margin: 0 0 12px; font-size: 13px; }
  .sum dl { display: grid; grid-template-columns: 70px minmax(0, 1fr); gap: 7px 10px; margin: 0; font-size: 12.5px; }
  .sum dt { color: var(--muted); }
  .sum dd { margin: 0; color: var(--text); line-height: 1.4; word-break: break-word; }
  .sum .est { margin-top: 14px; padding-top: 12px; border-top: 1px solid var(--border); font-size: 12px; color: var(--muted); line-height: 1.5; }
  .sum .est b { color: var(--text-2); }

  /* 4. Proses */
  .prog-top { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; gap: 16px; align-items: center; }
  .prog-th { width: 72px; aspect-ratio: 1; border-radius: 12px; background: var(--surface-2) center / cover; display: grid; place-items: center; color: var(--muted); border: 1px solid var(--border); }
  .prog-th.v916 { aspect-ratio: 9 / 16; width: 54px; }
  .prog-th .i { width: 22px; height: 22px; }
  .prog-h b { display: block; font-size: 17px; line-height: 1.35; letter-spacing: -.01em; }
  .prog-meta { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 12px; margin-top: 5px; font-size: 12px; color: var(--muted); }
  .prog-meta span + span::before { content: ""; display: inline-block; width: 3px; height: 3px; margin: 0 12px 2px -6px; border-radius: 50%; background: currentColor; opacity: .6; vertical-align: middle; }
  .prog-acts { display: flex; gap: 6px; }
  /* Input & hook: data yang dimasukkan user untuk video ini (bisa dicek ulang / dipakai lagi) */
  .inp { margin-top: 16px; border: 1px solid var(--border); border-radius: 12px; background: var(--surface-2); }
  .inp > summary { display: flex; align-items: center; gap: 8px; padding: 11px 14px; cursor: pointer; list-style: none; font-size: 13px; font-weight: 700; color: var(--text); }
  .inp > summary::-webkit-details-marker { display: none; }
  .inp > summary svg { width: 16px; height: 16px; flex: none; color: var(--muted); }
  .inp > summary small { font-weight: 500; color: var(--muted); font-size: 12px; }
  .inp > summary::after { content: "▾"; margin-left: auto; color: var(--muted); transition: transform .15s; }
  .inp[open] > summary::after { transform: rotate(180deg); }
  .inp-b { padding: 2px 14px 14px; border-top: 1px solid var(--border); }
  .inp dl { display: grid; grid-template-columns: 130px minmax(0, 1fr); gap: 9px 14px; margin: 12px 0 0; font-size: 12.5px; line-height: 1.5; }
  .inp dt { color: var(--muted); font-weight: 600; }
  .inp dd { margin: 0; color: var(--text-2); white-space: pre-wrap; overflow-wrap: anywhere; }
  .inp dd b { color: var(--text); }
  .inp dd small { display: block; color: var(--muted); font-size: 11.5px; margin-top: 2px; }
  .inp dd .tag { display: inline-block; margin: 3px 6px 0 0; padding: 1px 7px; border-radius: 6px; background: var(--surface-3); font-size: 11px; font-weight: 600; color: var(--text-2); }
  .inp .sub { margin-top: 12px; border-top: 1px dashed var(--border); padding-top: 8px; }
  .inp .sub > summary { cursor: pointer; font-size: 12.5px; font-weight: 600; color: var(--text-2); padding: 4px 0; }
  .inp .sub ol { margin: 6px 0 0; padding-left: 20px; font-size: 12.5px; line-height: 1.55; color: var(--text-2); }
  .inp .sub li { margin: 4px 0; }
  .inp .sub li small { display: block; color: var(--muted); font-size: 11.5px; }
  .inp .sub li.on b::after { content: "dipilih"; margin-left: 6px; padding: 0 6px; border-radius: 6px; background: rgba(91, 155, 255, .15); color: var(--hl); font-size: 10.5px; font-weight: 700; }
  .inp-acts { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 14px; }
  .inp-old { margin-top: 10px; font-size: 11.5px; color: var(--muted); }
  @media (max-width: 560px) { .inp dl { grid-template-columns: 1fr; gap: 2px; } .inp dd { margin-bottom: 8px; } }
  .icon-btn { width: 36px; height: 36px; padding: 0; display: grid; place-items: center; }
  .icon-btn .i { width: 16px; height: 16px; }
  .icon-btn.rm:hover { background: var(--err); border-color: transparent; color: #fff; }
  .pg { margin-top: 20px; padding: 18px; border: 1px solid var(--border); border-radius: 14px; background: var(--surface-2); }
  .pg-row { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; }
  .pg-now b { display: block; font-size: 15px; }
  .pg-now small { display: block; margin-top: 3px; font-size: 12.5px; color: #8fb8ff; min-height: 18px; }
  .pg-pct { font-size: 28px; font-weight: 800; letter-spacing: -.02em; font-variant-numeric: tabular-nums; line-height: 1; }
  .track { height: 6px; margin-top: 14px; border-radius: 6px; background: var(--surface-3); overflow: hidden; }
  .track i { display: block; height: 100%; border-radius: 6px; background: linear-gradient(90deg, #2f6fe0, var(--hl)); transition: width .6s ease; position: relative; overflow: hidden; }
  .track i::after { content: ""; position: absolute; inset: 0; background: linear-gradient(90deg, transparent, rgba(255, 255, 255, .28), transparent); animation: sh 1.6s linear infinite; }
  @keyframes sh { from { transform: translateX(-100%); } to { transform: translateX(100%); } }
  .pg-tm { display: flex; justify-content: space-between; gap: 10px; margin-top: 8px; font-size: 11.5px; color: var(--muted); font-variant-numeric: tabular-nums; }
  .track { position: relative; }
  .track .tk { position: absolute; top: 0; bottom: 0; width: 2px; margin-left: -1px; background: var(--surface-2, #16181d); z-index: 1; }
  .pg-tm .stg { color: var(--text-2); font-weight: 600; }
  .pg-foot { margin-top: 12px; font-size: 12px; color: var(--muted); }
  /* Selesai */
  .done-bar { display: flex; align-items: center; gap: 14px; flex-wrap: wrap; margin-top: 20px; padding: 14px 16px; border-radius: 14px; background: rgba(31, 157, 92, .08); border: 1px solid rgba(31, 157, 92, .3); }
  .done-bar.err { background: rgba(229, 72, 77, .07); border-color: rgba(229, 72, 77, .32); }
  .done-bar .st-ico { flex: none; width: 34px; height: 34px; display: grid; place-items: center; border-radius: 50%; background: #1f9d5c; color: #fff; }
  .done-bar.err .st-ico { background: #e5484d; }
  .done-bar .st-ico .i { width: 17px; height: 17px; stroke-width: 2.8; }
  .done-bar .tx { flex: 1; min-width: 200px; }
  .done-bar .tx b { display: block; font-size: 14.5px; }
  .done-bar .tx small { display: block; margin-top: 2px; font-size: 12.5px; color: var(--muted); line-height: 1.45; word-break: break-word; }
  .done-bar .btn { height: 38px; }
  .stats { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 8px; margin-top: 10px; }
  .stats div { padding: 11px 13px; border: 1px solid var(--border); border-radius: 12px; background: var(--surface-2); }
  .stats b { display: block; font-size: 17px; font-variant-numeric: tabular-nums; }
  .stats small { font-size: 11.5px; color: var(--muted); }
  .tabs { display: flex; gap: 4px; margin-top: 22px; border-bottom: 1px solid var(--border); }
  .tabs button { position: relative; padding: 9px 12px; border: 0; background: none; color: var(--muted); font: inherit; font-size: 13px; font-weight: 600; cursor: pointer; }
  .tabs button em { font-style: normal; margin-left: 5px; padding: 0 6px; border-radius: 6px; background: var(--surface-3); font-size: 11px; }
  .tabs button.on { color: var(--text); }
  .tabs button.on::after { content: ""; position: absolute; left: 8px; right: 8px; bottom: -1px; height: 2px; border-radius: 2px; background: var(--hl); }
  .tabp { margin-top: 4px; }
  .tabp .rs { position: static; border: 0; background: none; }
  .tabp .rs-h { display: none; }
  .tabp .rs-facts { max-height: none; padding: 8px 0; }
  .tabp .rs-facts li { padding-left: 0; padding-right: 0; }
  .tabp .rs-src { padding-left: 0; padding-right: 0; }
  .fl { list-style: none; margin: 0; padding: 0; }
  .fl li { display: grid; grid-template-columns: 26px minmax(0, 1fr) auto; gap: 10px; align-items: start; padding: 10px 0; border-bottom: 1px solid var(--border); font-size: 12.5px; }
  .fl li:last-child { border-bottom: 0; }
  .fl .n { font-size: 11px; font-weight: 700; color: var(--muted); text-align: right; padding-top: 2px; font-variant-numeric: tabular-nums; }
  .fl p { margin: 0; color: var(--text-2); line-height: 1.45; }
  .fl a { display: inline-block; margin-top: 3px; color: var(--accent-fg); text-decoration: none; font-size: 12px; overflow-wrap: anywhere; }
  .fl a:hover { text-decoration: underline; }
  .fl .k { padding: 1px 7px; border-radius: 6px; background: var(--surface-3); font-size: 10.5px; font-weight: 700; color: var(--text-2); white-space: nowrap; }
  .fl .k.fb { background: rgba(255, 179, 64, .14); color: #ffc266; }
  .rs-err { margin-top: 14px; padding: 13px 15px; border: 1px solid rgba(255, 107, 107, .35); border-radius: 12px; background: rgba(255, 107, 107, .06); font-size: 13px; line-height: 1.5; }
  .rs-err:empty { display: none; }
  .rs-err b { display: block; margin-bottom: 4px; }
  .rs-err .sug { display: grid; gap: 6px; margin-top: 10px; }
  .rs-err .sug button { padding: 8px 11px; border: 1px solid var(--border); border-radius: 10px; background: var(--surface-2); color: var(--text); font: inherit; font-size: 12.5px; text-align: left; cursor: pointer; }
  .rs-err .sug button:hover { border-color: var(--hl); }

  /* Bahan sendiri (poster / foto / video) */
  .ua-drop { display: flex; align-items: center; gap: 12px; padding: 13px 14px; border: 1px dashed var(--border-strong); border-radius: 12px; background: rgba(255, 255, 255, .015); cursor: pointer; transition: border-color .15s, background .15s; }
  .ua-drop:hover, .ua-drop.over { border-color: var(--hl); background: var(--accent-soft); }
  .ua-drop input { display: none; }
  .ua-drop .i { width: 20px; height: 20px; flex: none; color: var(--hl); }
  .ua-drop b { display: block; font-size: 13px; }
  .ua-drop small { display: block; margin-top: 2px; font-size: 12px; color: var(--muted); line-height: 1.45; }
  .ua-list { display: grid; gap: 8px; margin-top: 10px; }
  .ua-list:empty { display: none; }
  .ua { display: grid; grid-template-columns: 64px minmax(0, 1fr) 30px; gap: 12px; align-items: start; padding: 9px; border: 1px solid var(--border); border-radius: 12px; background: var(--surface-2); }
  .ua .th { width: 64px; height: 64px; border-radius: 8px; background: #000 center / contain no-repeat; position: relative; }
  .ua .th em { position: absolute; left: 4px; bottom: 4px; padding: 1px 5px; border-radius: 5px; background: rgba(0, 0, 0, .7); color: #fff; font-size: 9.5px; font-style: normal; font-weight: 700; }
  .ua .nm { font-size: 12.5px; font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .ua textarea { width: 100%; margin-top: 6px; min-height: 52px; resize: vertical; font: inherit; font-size: 12.5px; line-height: 1.45; padding: 7px 9px; border-radius: 8px; }
  .ua .x { width: 30px; height: 30px; padding: 0; display: grid; place-items: center; }
  .ua .x .i { width: 14px; height: 14px; }
  .ua.up { grid-template-columns: 64px minmax(0, 1fr); align-items: center; font-size: 12.5px; color: var(--muted); }

  /* Cek footage sebelum dirender */
  .rv-h { display: flex; gap: 14px; align-items: flex-start; justify-content: space-between; flex-wrap: wrap; margin-top: 22px; padding: 14px 16px; border-radius: 14px; background: rgba(var(--hlc), .08); border: 1px solid rgba(var(--hlc), .3); }
  .rv-h b { display: block; font-size: 15px; }
  .rv-h p { margin: 4px 0 0; font-size: 12.5px; line-height: 1.5; color: var(--text-2); max-width: 600px; }
  .rv-h .cnt { font-size: 12px; color: var(--muted); white-space: nowrap; }
  .rv-hr { display: grid; justify-items: end; gap: 8px; }
  .rv-list { display: grid; gap: 10px; margin-top: 14px; }
  .rv { display: grid; grid-template-columns: 150px minmax(0, 1fr); gap: 14px; padding: 12px; border: 1px solid var(--border); border-radius: 14px; background: var(--surface); }
  .rv.warn { border-color: rgba(255, 179, 64, .45); }
  .rv.chg { border-color: rgba(var(--hlc), .55); }
  .rv.rej { border-color: rgba(229, 72, 77, .45); }
  .rv .th { position: relative; width: 150px; aspect-ratio: 16 / 9; border-radius: 9px; background: #000 center / cover no-repeat; display: grid; place-items: center; color: var(--muted); font-size: 11px; text-align: center; overflow: hidden; }
  .rv .th.contain { background-size: contain; }
  .rv .th em { position: absolute; left: 5px; top: 5px; padding: 1px 6px; border-radius: 6px; background: rgba(0, 0, 0, .72); color: #fff; font-size: 10.5px; font-style: normal; font-weight: 700; }
  .rv .meta { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; font-size: 11.5px; color: var(--muted); }
  .rv .meta .sc { padding: 1px 7px; border-radius: 999px; font-weight: 700; background: rgba(31, 157, 92, .16); color: #4cd38a; }
  .rv .meta .sc.mid { background: rgba(255, 179, 64, .16); color: #ffc266; }
  .rv .meta .sc.none { background: rgba(229, 72, 77, .14); color: #ff8a80; }
  .rv q { display: block; margin: 5px 0 6px; font-size: 13px; line-height: 1.45; color: var(--text); quotes: "“" "”"; }
  .rv .so { font-size: 12px; line-height: 1.45; color: var(--text-2); overflow-wrap: anywhere; }
  .rv .so a { color: var(--accent-fg); text-decoration: none; }
  .rv .so a:hover { text-decoration: underline; }
  .rv .so .tag { margin-left: 6px; padding: 1px 7px; border-radius: 999px; background: var(--surface-3); font-size: 11px; color: var(--text-2); }
  .rv .acts { display: flex; gap: 6px; flex-wrap: wrap; margin-top: 9px; }
  .rv .acts .btn { height: 30px; padding: 0 11px; font-size: 12px; }
  .rv .acts .btn.on { border-color: var(--hl); background: var(--accent-soft); color: var(--accent-fg); }
  .rv .acts .btn.rej.on { border-color: #e5484d; background: rgba(229, 72, 77, .12); color: #ff8a80; }
  .rv-alt { grid-column: 1 / -1; padding-top: 10px; border-top: 1px solid var(--border); }
  .rv-alt h5 { margin: 0 0 8px; font-size: 11.5px; letter-spacing: .05em; text-transform: uppercase; color: var(--muted); }
  .rv-alt h5:not(:first-child) { margin-top: 14px; }
  .alts { display: grid; grid-template-columns: repeat(auto-fill, minmax(165px, 1fr)); gap: 8px; }
  .alt { display: grid; gap: 5px; padding: 6px; border: 1px solid var(--border); border-radius: 10px; background: var(--surface-2); font-size: 11.5px; }
  .alt.on { border-color: var(--hl); background: var(--accent-soft); }
  .alt .th { width: 100%; }
  .alt b { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; font-size: 12px; line-height: 1.35; }
  .alt a { color: var(--accent-fg); text-decoration: none; }
  .alt .btn { height: 28px; font-size: 12px; }
  .own-url { display: flex; gap: 8px; flex-wrap: wrap; }
  .own-url .input { height: 34px; font-size: 12.5px; }
  .own-url .u { flex: 1; min-width: 220px; }
  .own-url .t { width: 104px; text-align: center; }
  .ua-pick { display: flex; gap: 8px; flex-wrap: wrap; }
  .ua-pick button { display: grid; gap: 4px; width: 92px; padding: 5px; border: 1px solid var(--border); border-radius: 10px; background: var(--surface-2); color: var(--text-2); font: inherit; font-size: 11px; cursor: pointer; text-align: left; }
  .ua-pick button.on { border-color: var(--hl); background: var(--accent-soft); }
  .ua-pick button i { display: block; width: 100%; aspect-ratio: 1; border-radius: 7px; background: #000 center / contain no-repeat; }
  .ua-pick button span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .ua-pick .ua-drop { width: 92px; flex-direction: column; justify-content: center; text-align: center; padding: 8px; gap: 4px; font-size: 11px; }
  .rv-err { display: flex; gap: 10px; align-items: flex-start; margin: 0 0 12px; padding: 11px 13px; border-radius: 10px; background: rgba(255,90,90,.08); border: 1px solid rgba(255,90,90,.35); font-size: 13px; line-height: 1.5; }
  .rv-err svg { flex: none; width: 16px; height: 16px; margin-top: 2px; color: #ff7a7a; }
  .rv-err small { display: block; margin-top: 4px; color: var(--muted, #9aa); word-break: break-word; }
  .rv-go { position: sticky; bottom: 12px; display: flex; align-items: center; gap: 12px; flex-wrap: wrap; margin-top: 16px; padding: 12px 14px; border-radius: 14px; background: var(--surface-2); border: 1px solid var(--border-strong); box-shadow: 0 10px 30px rgba(0, 0, 0, .35); }
  .rv-go .tx { flex: 1; min-width: 200px; font-size: 12.5px; color: var(--text-2); }
  .rv-go .btn { height: 40px; }
  .sb-list { display: grid; grid-template-columns: repeat(auto-fill, minmax(330px, 1fr)); gap: 12px; margin-top: 14px; }
  .sb { display: grid; grid-template-columns: 124px minmax(0, 1fr); gap: 14px; padding: 12px; border: 1px solid var(--border); border-radius: 14px; background: var(--surface); align-items: start; }
  .sb.warn { border-color: rgba(255, 179, 64, .45); }
  .sb.open { grid-column: 1 / -1; grid-template-columns: 200px minmax(0, 1fr); border-color: rgba(var(--hlc), .55); }
  .sb-th { position: relative; aspect-ratio: 9 / 16; border-radius: 10px; background: #111 center / cover no-repeat; display: grid; place-items: center; }
  .sb-th em { position: absolute; left: 6px; top: 6px; padding: 1px 7px; border-radius: 6px; background: rgba(0, 0, 0, .72); color: #fff; font-size: 11px; font-style: normal; font-weight: 700; }
  .sb-b { display: grid; gap: 8px; min-width: 0; }
  .sb-b > small { font-size: 11.5px; color: var(--muted); }
  .sb-b q { font-size: 13px; line-height: 1.45; quotes: "“" "”"; }
  .sb-q { margin: 0; font-size: 12px; line-height: 1.4; color: #8fd3a8; } .sb-q svg { width: 13px; height: 13px; vertical-align: -2px; }
  .sb-w { margin: 0; font-size: 12px; line-height: 1.4; color: #ffc266; }
  .sb-a { display: flex; gap: 6px; flex-wrap: wrap; }
  .sb-ai { display: grid; gap: 6px; justify-items: start; margin: 0; }
  .sb .input { width: 100%; height: 34px; font-size: 12.5px; }
  .sb-ed, .sb-l { display: grid; gap: 10px; }
  .sb-l b { font-size: 12px; } .sb-l .btn { justify-self: start; }
  .sb-g { display: grid; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); gap: 10px; }
  .sb-g label { display: grid; gap: 4px; font-size: 11.5px; color: var(--muted); }
  .sb-i { display: flex; gap: 6px; } .sb-i[data-who] { flex-wrap: wrap; } .sb-i[data-who] select { flex: 1 1 130px; } .sb-i[data-who] input { flex: 1 1 100%; } .sb-i .icon-btn { flex: none; width: 34px; height: 34px; }
  @media (max-width: 640px) { .sb-list { grid-template-columns: 1fr; } .sb.open { grid-template-columns: 1fr; } .sb.open .sb-th { width: 150px; } .sb-i { flex-wrap: wrap; } }
  @media (max-width: 640px) { .rv { grid-template-columns: 1fr; } .rv .th { width: 100%; } }

  /* Riwayat */
  .hist { margin-top: 34px; }
  .hist-h { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin: 0 2px 12px; }
  .hist-h h2 { margin: 0; font-size: 16px; }
  .hist-h small { margin-left: 8px; font-size: 12px; font-weight: 500; color: var(--muted); }
  .hf { display: flex; gap: 4px; }
  .hf button { padding: 5px 11px; border: 1px solid var(--border); border-radius: 999px; background: none; color: var(--muted); font: inherit; font-size: 12px; font-weight: 600; cursor: pointer; }
  .hf button.on { border-color: transparent; background: var(--surface-3); color: var(--text); }
  .hgrid { display: grid; grid-template-columns: repeat(auto-fill, minmax(196px, 1fr)); gap: 12px; }
  .hc { position: relative; display: grid; grid-template-rows: auto 1fr; overflow: hidden; border: 1px solid var(--border); border-radius: 14px; background: var(--surface); cursor: pointer; transition: border-color .15s, transform .15s; outline: none; }
  .hc:hover, .hc:focus-visible { border-color: rgba(var(--hlc), .5); transform: translateY(-2px); }
  .hc.sel { border-color: var(--hl); }
  .hc .th { position: relative; aspect-ratio: 16 / 10; background: var(--surface-2) center / cover; display: grid; place-items: center; color: var(--muted); }
  .hc .th .i { width: 24px; height: 24px; }
  .hc .badge { position: absolute; left: 8px; top: 8px; display: inline-flex; align-items: center; gap: 5px; padding: 3px 8px; border-radius: 999px; font-size: 10.5px; font-weight: 700; background: rgba(0, 0, 0, .65); color: #fff; backdrop-filter: blur(4px); }
  .hc .badge::before { content: ""; width: 6px; height: 6px; border-radius: 50%; background: currentColor; }
  .hc .badge.run { color: #8fb8ff; }
  .hc .badge.ok { color: #4cd38a; }
  .hc .badge.err { color: #ff8a80; }
  .hc .badge.rev { color: #ffc266; }
  .hc .mini { position: absolute; left: 0; right: 0; bottom: 0; height: 3px; background: rgba(255, 255, 255, .15); }
  .hc .mini i { display: block; height: 100%; background: var(--hl); }
  .hc .bd { padding: 10px 12px 12px; }
  .hc .bd b { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; font-size: 13px; line-height: 1.35; }
  .hc .bd small { display: block; margin-top: 5px; font-size: 11.5px; color: var(--muted); }
  .empty { padding: 26px; text-align: center; font-size: 13px; color: var(--muted); border: 1px dashed var(--border); border-radius: 14px; }
  .hgrid .empty { grid-column: 1 / -1; }

  @media (max-width: 760px) {
    .stepper { grid-template-columns: repeat(4, auto); justify-content: space-between; }
    .st .lb { display: none; }
    .st.on .lb { display: grid; }
    .panel { padding: 18px 16px; }
    .ideas { grid-template-columns: 1fr; }
    .setgrid { grid-template-columns: 1fr; }
    .sum { position: static; }
    .opt { grid-template-columns: 1fr; gap: 6px; }
    .tgrid { grid-template-columns: 1fr; }
    .rs { position: static; }
    .prog-top { grid-template-columns: auto minmax(0, 1fr); }
    .prog-acts { grid-column: 1 / -1; }
    .stats { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  }

  /* Halaman Clip animasi: panggung gaya + poster tegak, warna sorot kuning */
  body.anim { --hl: #FFC531; --hlc: 255, 197, 49; --accent: #FFC531; --accent-hover: #FFD25E; --accent-soft: rgba(255, 197, 49, .13); --accent-text: #1c1500; --accent-fg: #FFC531; --ring: 0 0 0 3px rgba(255, 197, 49, .22); }
  body.anim .btn.primary, body.anim .btn.primary:disabled:hover { background: #FFC531; color: #1c1500; box-shadow: none; border-color: transparent; }
  body.anim .btn.primary:hover { background: #FFD25E; }
  body.anim .eyebrow { color: #FFC531; }
  body.anim .st.on .no { color: #1c1500; }
  body.anim[data-at="1"] .nhead { display: none; }
  body.anim .stepper { gap: 8px; margin: 8px 0 26px; }
  body.anim .st { padding: 10px 0 0; border-top: 3px solid var(--surface-3); border-radius: 2px; }
  body.anim .st::after { display: none; }
  body.anim .st .no { display: none; }
  body.anim .st .lb { display: grid; }
  body.anim .st .lb b { font-size: 12.5px; }
  body.anim .st.on, body.anim .st.done { border-top-color: #FFC531; }
  body.anim #blk-topic { padding: 0; border: 0; background: none; box-shadow: none; }
  .stage { display: grid; grid-template-columns: minmax(0, 1fr) 400px; grid-template-areas: "head show" "form show"; grid-template-rows: auto 1fr; gap: 20px 44px; }
  .stage-h { grid-area: head; }
  .stage-h h1 { margin: 0 0 10px; max-width: 14em; font-size: 38px; line-height: 1.1; letter-spacing: -.03em; text-wrap: balance; }
  .stage-h p { margin: 0; max-width: 46ch; font-size: 14px; line-height: 1.55; color: var(--text-2); }
  .compose { grid-area: form; min-width: 0; }
  .st-show { grid-area: show; align-self: start; position: sticky; top: 16px; display: grid; grid-template-columns: 230px minmax(0, 1fr); gap: 16px; }
  .screen { position: relative; aspect-ratio: 9 / 16; border-radius: 22px; overflow: hidden; background: var(--surface-2); box-shadow: 0 0 0 1px var(--border-strong), 0 24px 60px rgba(0, 0, 0, .5); }
  .screen video { display: block; width: 100%; height: 100%; object-fit: cover; }
  .reel { display: flex; flex-direction: column; justify-content: center; gap: 4px; }
  .reel button { padding: 10px 0 10px 14px; border: 0; border-left: 3px solid var(--surface-3); background: none; color: var(--muted); font: inherit; font-size: 13.5px; font-weight: 600; line-height: 1.3; text-align: left; cursor: pointer; transition: color .15s, border-color .15s; }
  .reel button:hover { color: var(--text); }
  .reel button:focus-visible { outline: 2px solid var(--hl); outline-offset: 2px; }
  .reel button small { display: none; margin-top: 5px; font-size: 11.5px; font-weight: 400; line-height: 1.45; color: var(--text-2); }
  .reel button.on { border-left-color: #FFC531; color: var(--text); }
  .reel button.on small { display: block; }
  body.anim .modes { display: inline-grid; grid-template-columns: auto auto; gap: 0; padding: 3px; margin-bottom: 12px; border-radius: 11px; background: var(--surface-2); }
  body.anim .modes button { padding: 7px 14px; border: 0; border-radius: 8px; background: none; color: var(--muted); }
  body.anim .modes button b { font-size: 13px; }
  body.anim .modes button.on { background: var(--surface-3); color: var(--text); }
  body.anim .topic-in { min-height: 118px; border-radius: 16px; padding: 16px 18px; font-size: 16px; }
  .chips { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 10px; }
  .chips[hidden] { display: none; }
  .chips button { padding: 7px 12px; border: 1px solid var(--border); border-radius: 999px; background: none; color: var(--text-2); font: inherit; font-size: 12.5px; text-align: left; cursor: pointer; }
  .chips button:hover { border-color: #FFC531; color: var(--text); }
  body.anim .ideabox { margin-top: 20px; padding: 0; border: 0; background: none; }
  body.anim .btn:not(.primary, .del, .ghost) { background: var(--surface-3); border-color: transparent; color: var(--text); }
  body.anim .btn:not(.primary, .del, .ghost):hover { background: #2f343a; }
  body.anim .modes button { text-align: center; justify-items: center; }
  body.anim .pf { margin-top: 18px; padding-top: 0; border-top: 0; }
  body.anim #blk-topic .pf .sp { display: none; }
  body.anim #blk-topic .pf .btn.primary { flex: 1; height: 48px; font-size: 15px; }
  body.anim .hist { margin-top: 48px; }
  body.anim .hgrid { grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); gap: 14px; }
  body.anim .hc { display: block; border-radius: 18px; }
  body.anim .hc .th { aspect-ratio: 9 / 15; background-position: top; }
  body.anim .hc .bd { position: absolute; left: 0; right: 0; bottom: 0; padding: 56px 13px 13px; background: linear-gradient(transparent, rgba(6, 7, 9, .82) 45%, rgba(6, 7, 9, .96)); pointer-events: none; }
  body.anim .hc .bd small { color: #b6bcc4; }
  body.anim .hc .mini { z-index: 1; }
  @media (max-width: 900px) { .stage { grid-template-columns: minmax(0, 1fr) 330px; gap: 20px 28px; } .st-show { grid-template-columns: 180px minmax(0, 1fr); } .stage-h h1 { font-size: 32px; } }
  @media (max-width: 760px) {
    body.anim .stepper { grid-template-columns: repeat(4, minmax(0, 1fr)); }
    .stage { grid-template-columns: minmax(0, 1fr); grid-template-areas: "head" "show" "form"; grid-template-rows: none; gap: 20px; }
    .stage-h h1 { font-size: 29px; }
    .st-show { position: static; grid-template-columns: 150px minmax(0, 1fr); }
    .screen { border-radius: 16px; }
    .reel button { padding-top: 8px; padding-bottom: 8px; }
    body.anim .modes { display: grid; grid-template-columns: 1fr 1fr; }
    body.anim .hgrid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
  }

  @property --p { syntax: '<number>'; inherits: false; initial-value: 0; }
  /* ===== Ruang kerja: topik + hook (kiri) dan pengaturan (kanan, terkunci sampai hook dipilih) ===== */
  .ws { display: grid; grid-template-columns: minmax(0, 1fr) 400px; gap: 20px; align-items: start; }
  .ws[hidden], .prog[hidden] { display: none; }
  .ws-main { display: grid; gap: 16px; min-width: 0; }
  .blk { padding: 22px 24px; }
  .bh { display: flex; align-items: flex-start; gap: 12px; margin-bottom: 16px; }
  .bh > div { flex: 1; min-width: 0; }
  .bh h2 { margin: 2px 0 3px; font-size: 16.5px; letter-spacing: -.01em; }
  .bh p { margin: 0; font-size: 12.5px; line-height: 1.5; color: var(--muted); overflow-wrap: anywhere; }
  .bn { flex: none; width: 28px; height: 28px; display: grid; place-items: center; border-radius: 9px; background: var(--surface-3); color: var(--text-2); font-size: 12.5px; font-weight: 800; transition: background .2s, color .2s; }
  .bn .i { width: 14px; height: 14px; stroke-width: 2.8; }
  .blk.done .bn { background: var(--accent-soft); color: var(--accent-fg); }
  .blk.cur .bn { background: var(--accent); color: #fff; box-shadow: 0 0 0 4px rgba(var(--hlc), .16); }
  body.anim .blk.cur .bn { color: #1c1500; }
  .bh .btn.sm { height: 32px; }

  /* Hook */
  .hk-empty { display: flex; gap: 14px; align-items: center; padding: 18px; border: 1px dashed var(--border-strong); border-radius: 14px; color: var(--muted); }
  .hk-empty[hidden], .hk-load[hidden], .hk-body[hidden], .hk-stale[hidden] { display: none; }
  .hk-ico { flex: none; width: 40px; height: 40px; display: grid; place-items: center; border-radius: 12px; background: var(--surface-2); color: var(--hl); }
  .hk-ico .i { width: 19px; height: 19px; }
  .hk-empty b { display: block; font-size: 13.5px; color: var(--text-2); }
  .hk-empty small { display: block; margin-top: 3px; font-size: 12.5px; line-height: 1.5; }
  .hk-stale { display: flex; gap: 10px; align-items: flex-start; margin-bottom: 12px; padding: 10px 12px; border-radius: 11px; background: var(--warn-soft); color: #f5c77e; font-size: 12.5px; line-height: 1.5; }
  .hk-stale .i { flex: none; width: 15px; height: 15px; margin-top: 2px; }
  .hk-stale b { color: #ffd98f; }
  .hk-load { padding: 18px; border: 1px solid rgba(var(--hlc), .28); border-radius: 14px; background: linear-gradient(180deg, rgba(var(--hlc), .07), transparent 70%); }
  .hl-top { display: flex; align-items: center; gap: 14px; }
  .hl-orb { position: relative; flex: none; width: 38px; height: 38px; border-radius: 50%; background: conic-gradient(from 0deg, transparent 0 25%, var(--hl)); -webkit-mask: radial-gradient(circle, transparent 13px, #000 14px); mask: radial-gradient(circle, transparent 13px, #000 14px); animation: orb 1s linear infinite; }
  @keyframes orb { to { transform: rotate(360deg); } }
  .hl-top b { display: block; font-size: 14.5px; }
  .hl-top small { display: block; margin-top: 3px; font-size: 12px; color: var(--muted); font-variant-numeric: tabular-nums; }
  .hl-steps { display: flex; flex-wrap: wrap; gap: 6px 18px; list-style: none; margin: 14px 0 0; padding: 0; font-size: 12px; color: var(--muted); }
  .hl-steps li { display: flex; align-items: center; gap: 7px; }
  .hl-steps li::before { content: ""; width: 7px; height: 7px; border-radius: 50%; background: var(--surface-3); }
  .hl-steps li.past { color: var(--text-2); }
  .hl-steps li.past::before { background: rgba(var(--hlc), .55); }
  .hl-steps li.on { color: var(--text); font-weight: 600; }
  .hl-steps li.on::before { background: var(--hl); box-shadow: 0 0 0 4px rgba(var(--hlc), .2); }
  .hl-skel { display: grid; gap: 8px; margin-top: 16px; }
  .hl-skel .skel { height: 58px; opacity: .7; }
  .hl-note { margin: 12px 0 0; font-size: 11.5px; color: var(--muted); line-height: 1.5; }
  .titles { gap: 8px; }
  .tt { position: relative; grid-template-columns: 28px minmax(0, 1fr); gap: 13px; padding: 14px 16px; border-radius: 14px; transition: border-color .15s, background .15s, box-shadow .15s, transform .15s; }
  .tt:hover { transform: translateY(-1px); border-color: rgba(var(--hlc), .45); }
  .tt.on { box-shadow: 0 0 0 3px rgba(var(--hlc), .14); }
  .tt:focus-within { outline: 2px solid rgba(var(--hlc), .6); outline-offset: 2px; }
  .tt .n { width: 28px; height: 28px; border-radius: 9px; }
  .tt .n .i { width: 14px; height: 14px; stroke-width: 2.8; }
  body.anim .tt.on .n { color: #1c1500; }
  .tt b { font-size: 15px; letter-spacing: -.005em; }
  .own { margin-top: 14px; }
  .own .lbl small { text-transform: none; letter-spacing: 0; font-weight: 500; }
  .facts { margin-top: 14px; border: 1px solid var(--border); border-radius: 12px; background: var(--surface-2); }
  .facts[hidden] { display: none; }
  .facts > summary { display: flex; align-items: center; gap: 10px; padding: 11px 14px; cursor: pointer; list-style: none; font-size: 13px; font-weight: 600; color: var(--text-2); }
  .facts > summary::-webkit-details-marker { display: none; }
  .facts > summary::after { content: "▾"; margin-left: auto; color: var(--muted); transition: transform .15s; }
  .facts[open] > summary::after { transform: rotate(180deg); }
  .facts > summary .ico { flex: none; width: 24px; height: 24px; display: grid; place-items: center; border-radius: 7px; background: rgba(46, 204, 113, .14); color: #4cd38a; }
  .facts > summary .ico .i { width: 13px; height: 13px; stroke-width: 2.8; }
  .facts > summary small { font-weight: 500; color: var(--muted); }
  .facts .rs { position: static; border: 0; border-top: 1px solid var(--border); border-radius: 0 0 12px 12px; background: none; }
  .facts .rs-h { display: none; }

  /* Pengaturan */
  .ws-side { position: sticky; top: 14px; min-width: 0; }
  .set { display: flex; flex-direction: column; max-height: calc(100vh - 28px); padding: 0; overflow: hidden; }
  .set > .bh { margin: 0; padding: 20px 20px 14px; }
  .set-lock { display: flex; gap: 12px; align-items: flex-start; margin: 0 20px 12px; padding: 12px 14px; border-radius: 12px; border: 1px dashed var(--border-strong); background: var(--surface-2); }
  .set-lock[hidden] { display: none; }
  .set-lock .i { flex: none; width: 17px; height: 17px; margin-top: 1px; color: var(--hl); }
  .set-lock b { display: block; font-size: 13px; }
  .set-lock small { display: block; margin-top: 3px; font-size: 12px; line-height: 1.45; color: var(--muted); }
  .set-body { flex: 1; min-height: 0; overflow-y: auto; padding: 0 20px 6px; transition: opacity .25s, filter .25s; scrollbar-width: thin; }
  .set.locked .set-body { opacity: .38; filter: saturate(.3); pointer-events: none; user-select: none; }
  .set .grp { padding: 14px 0; }
  .set .grp:first-child { padding-top: 2px; }
  .set .opt { grid-template-columns: 1fr; gap: 6px; }
  .set .opt > label { font-size: 12px; font-weight: 600; color: var(--muted); }
  .set .styles { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
  .set .sty { border-radius: 12px; }
  .set .sty .pv { height: 176px; }
  .set .sty .bd { padding: 8px 10px 10px; gap: 3px; }
  .set .sty .bd b { font-size: 12.5px; }
  .set .sty .bd p { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; font-size: 11px; }
  .set .sty .tg { display: none; }
  .set .shapes { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
  .set .shape { width: auto; }
  .set .pills { gap: 5px; }
  .set .pill { padding: 6px 11px; font-size: 12px; }
  .set .astyles { grid-template-columns: repeat(3, minmax(0, 1fr)); }
  .set-foot { padding: 14px 20px 18px; border-top: 1px solid var(--border); background: var(--surface); }
  .set-foot .btn.primary { width: 100%; height: 44px; font-size: 14.5px; font-weight: 700; margin-top: 12px; }
  .set-foot .sum { position: static; padding: 0; border: 0; background: none; }
  .sm-h { font-size: 11px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--muted); }
  .sm-t { margin-top: 4px; font-size: 13.5px; font-weight: 700; line-height: 1.4; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
  .sm-m { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 8px; }
  .sm-m span { padding: 2px 8px; border-radius: 6px; background: var(--surface-3); font-size: 11px; font-weight: 600; color: var(--text-2); }
  .sm-e { margin-top: 8px; font-size: 11.5px; color: var(--muted); }
  .sm-e b { color: var(--text-2); }
  .sm-off { font-size: 12.5px; color: var(--muted); line-height: 1.5; }

  /* Clip animasi di ruang kerja: panggung gaya ditumpuk di kolom kiri */
  .ws .stage { grid-template-columns: minmax(0, 1fr); grid-template-areas: "head" "show" "form"; grid-template-rows: none; gap: 20px; }
  .ws .st-show { position: static; grid-template-columns: 170px minmax(0, 1fr); }
  body.anim #blk-topic .stage-h h1 { font-size: 32px; }

  /* ===== Proses ===== */
  .prog { padding: 24px 26px; }
  .prog-top { grid-template-columns: auto minmax(0, 1fr) auto; gap: 18px; }
  .prog-th { width: 92px; border-radius: 14px; box-shadow: 0 10px 30px rgba(0, 0, 0, .35); }
  .prog-th.v916 { width: 66px; }
  .prog-h .eyebrow { display: block; margin-bottom: 6px; }
  .prog-h b { font-size: 19px; line-height: 1.3; letter-spacing: -.015em; }
  .prog-meta { gap: 6px; margin-top: 9px; }
  .prog-meta span { padding: 2px 9px; border-radius: 7px; background: var(--surface-2); border: 1px solid var(--border); font-size: 11.5px; font-weight: 600; color: var(--text-2); }
  .prog-meta span + span::before { display: none; }
  .pg { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: 22px; align-items: center; margin-top: 22px; padding: 22px; border: 1px solid var(--border); border-radius: 16px; background: linear-gradient(135deg, rgba(var(--hlc), .07), transparent 55%), var(--surface-2); }
  .ring { --p: 0; position: relative; width: 112px; height: 112px; border-radius: 50%; background: conic-gradient(var(--hl) calc(var(--p) * 1%), var(--surface-3) 0); display: grid; place-items: center; transition: --p .6s; }
  .ring::before { content: ""; position: absolute; inset: 9px; border-radius: 50%; background: var(--surface-2); }
  .ring > * { position: relative; }
  .ring b { font-size: 26px; font-weight: 800; letter-spacing: -.02em; font-variant-numeric: tabular-nums; }
  .ring.q { background: var(--surface-3); }
  .ring.q .spin { width: 26px; height: 26px; }
  .pg-now small.lv { display: block; font-size: 11.5px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--muted); }
  .pg-now > b { margin-top: 4px; font-size: 19px; letter-spacing: -.01em; }
  .pg-tm b { display: inline; font-size: inherit; }
  .pg-now .sg { display: block; margin-top: 4px; min-height: 19px; font-size: 13px; color: #a9c8ff; overflow-wrap: anywhere; }
  body.anim .pg-now .sg { color: #ffd98a; }
  .pg-tm { justify-content: flex-start; gap: 16px; margin-top: 10px; font-size: 12px; }
  .pg-tm span b { color: var(--text-2); font-weight: 600; }
  .rail { grid-column: 1 / -1; display: grid; grid-auto-flow: column; grid-auto-columns: minmax(0, 1fr); list-style: none; margin: 0; padding: 0; }
  .rail li { position: relative; display: grid; justify-items: center; gap: 7px; text-align: center; font-size: 11.5px; color: var(--muted); }
  .rail li::before { content: ""; position: absolute; top: 12px; left: calc(-50% + 16px); right: calc(50% + 16px); height: 2px; border-radius: 2px; background: var(--surface-3); }
  .rail li:first-child::before { display: none; }
  .rail li.ok::before, .rail li.on::before, .rail li.bad::before { background: rgba(var(--hlc), .55); }
  .rail .dot { width: 26px; height: 26px; display: grid; place-items: center; border-radius: 50%; border: 1.5px solid var(--border-strong); background: var(--surface); font-size: 11px; font-weight: 800; }
  .rail .dot .i { width: 13px; height: 13px; stroke-width: 3; }
  .rail li.ok { color: var(--text-2); }
  .rail li.ok .dot { border-color: transparent; background: var(--accent-soft); color: var(--accent-fg); }
  .rail li.on { color: var(--text); font-weight: 600; }
  .rail li.on .dot { border-color: var(--hl); background: var(--accent); color: #fff; box-shadow: 0 0 0 4px rgba(var(--hlc), .18); animation: pulse 1.8s ease-in-out infinite; }
  body.anim .rail li.on .dot { color: #1c1500; }
  .rail li.bad { color: #ff8a80; font-weight: 600; }
  .rail li.bad .dot { border-color: transparent; background: #e5484d; color: #fff; }
  @keyframes pulse { 50% { box-shadow: 0 0 0 7px rgba(var(--hlc), .06); } }
  .pg-foot { display: flex; align-items: center; gap: 8px; margin-top: 12px; }
  .pg-foot .i { width: 14px; height: 14px; color: var(--ok, #4cd38a); }
  .prog .done-bar { padding: 16px 18px; border-radius: 16px; }
  .prog .done-bar .st-ico { width: 40px; height: 40px; }
  .prog .done-bar .tx b { font-size: 16px; }
  .prog .rail.mini { margin-top: 14px; padding: 14px 8px 2px; }
  .stats div { padding: 13px 15px; border-radius: 13px; }
  .stats b { font-size: 19px; }

  @media (max-width: 1040px) {
    .ws { grid-template-columns: minmax(0, 1fr); }
    .ws-side { position: static; }
    .set { max-height: none; }
    .set .styles { grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); }
  }
  @media (max-width: 640px) {
    .blk, .prog { padding: 18px 16px; }
    .pg { grid-template-columns: 1fr; justify-items: start; }
    .rail li .tx { display: none; }
    .rail li.on .tx { display: block; position: absolute; top: 32px; white-space: nowrap; }
    .rail { padding-bottom: 18px; }
  }
</style>
</head>
<body<?= $anim ? ' class="anim" data-at="1"' : '' ?>>
<div class="wrap nar">
  <header class="topbar">
    <a class="back" href="index.php" title="Kembali" aria-label="Kembali"><?= icon('arrow-left') ?></a>
    <a class="brand" href="index.php"><img src="assets/logo-96.png" alt=""><span><b>Bisa</b>Clip</span></a>
  </header>

  <div class="nhead">
    <div>
      <?php if ($anim): ?>
      <div class="eyebrow">Clip animasi</div>
      <h1>Video animasi penjelasan</h1>
      <p>Topik diriset di Google, naskah ditulis dari fakta, lalu tiap kalimat digambarkan dengan animasi. Kamu cek storyboard-nya sebelum dirender.</p>
      <?php else: ?>
      <div class="eyebrow">Clip narasi</div>
      <h1>Video narasi berbasis fakta</h1>
      <p>Topik diriset di Google, naskah ditulis dari fakta, lalu footage dicari per kalimat.</p>
      <?php endif ?>
    </div>
    <button class="btn" id="new-btn" type="button" hidden><?= icon('plus') ?> Video baru</button>
  </div>

  <div class="ws" id="ws">
    <div class="ws-main">
      <!-- 1. Topik -->
      <section class="card blk" id="blk-topic">
    <?php if ($anim): ?>
    <div class="stage">
    <div class="stage-h">
      <h1>Ubah topik jadi video animasi</h1>
      <p>Pilih gayanya, tulis topiknya. AI meriset fakta, menulis naskah, mengisi suara, lalu menganimasikan tiap kalimat.</p>
    </div>
    <div class="st-show">
      <div class="screen"><video id="show-v" muted loop playsinline preload="metadata" aria-label="Contoh gaya animasi"></video></div>
      <div class="reel astyle-pick" role="group" aria-label="Gaya animasi"><?php foreach (NAR_ANIM_STYLES as $k => [$n, $d]): ?>
        <button type="button" data-v="<?= $k ?>"><?= $h($n) ?><small><?= $h($d) ?></small></button><?php endforeach ?></div>
    </div>
    <div class="compose">
    <?php else: ?>
    <header class="bh"><span class="bn">1</span><div><h2>Topik</h2><p>Tulis topiknya, atau minta ide dari AI.</p></div></header>
    <?php endif ?>
    <div class="modes" id="mode">
      <button type="button" data-m="free"><?php if ($anim): ?><b>Topik bebas</b><?php else: ?><b><?= icon('film') ?> Topik video bebas</b><small>Narasi dokumenter dari riset fakta di Google</small><?php endif ?></button>
      <button type="button" data-m="brand"><?php if ($anim): ?><b>Jualan produk</b><?php else: ?><b><?= icon('sparkles') ?> Brand oriented</b><small>Video jualan produk: soft selling / hard selling + ajakan beli</small><?php endif ?></button>
    </div>
    <div class="brandbox" id="brand-box" hidden>
      <div class="opt"><label>Gaya jualan</label><div class="sells" id="b-sell">
        <button type="button" data-v="soft"><b>Soft selling</b><small>Cerita / masalah dulu, produk muncul sebagai solusi, ajakan lembut</small></button>
        <button type="button" data-v="hard"><b>Hard selling</b><small>Langsung ke produk & manfaat, sebut brand berulang, ajakan tegas</small></button></div></div>
      <div class="opt"><label for="b-product">Nama produk <span class="req">*</span></label><input class="input" id="b-product" data-b="product" maxlength="100" placeholder="Mis. Serum Vitamin C 20ml"></div>
      <div class="opt"><label for="b-brand">Nama brand</label><input class="input" id="b-brand" data-b="brand" maxlength="60" placeholder="Mis. Glowku"></div>
      <div class="opt"><label for="b-points">Keunggulan produk</label><textarea class="input" id="b-points" data-b="points" maxlength="800" placeholder="Satu poin per baris, mis.&#10;Mengandung 10% vitamin C&#10;Tekstur ringan, cepat meresap&#10;Sudah BPOM"></textarea></div>
      <div class="hint">Naskah hanya memakai info dari sini (dan dari link produk). AI tidak akan mengarang khasiat, testimoni, atau promo.</div>
      <div class="opt"><label for="b-url">Link produk</label><input class="input" id="b-url" data-b="url" maxlength="300" placeholder="https://… (opsional, untuk riset info produk)"></div>
      <div class="opt"><label for="b-price">Harga / promo</label><input class="input" id="b-price" data-b="price" maxlength="120" placeholder="Opsional, mis. Rp89.000, diskon 20% sampai akhir bulan"></div>
      <div class="opt"><label for="b-aud">Target pembeli</label><input class="input" id="b-aud" data-b="audience" maxlength="120" placeholder="Opsional, mis. mahasiswa kos, ibu muda"></div>
      <div class="opt"><label>Ajakan (CTA)</label><div class="pills" id="b-cta"><?php foreach (['cart' => 'Keranjang kuning', 'bio' => 'Link di bio', 'shopee' => 'Shopee', 'custom' => 'Tulis sendiri'] as $k => $n): ?><button type="button" class="pill" data-v="<?= $k ?>"><?= $n ?></button><?php endforeach ?></div></div>
      <div class="opt" id="b-cta-row" hidden><label for="b-cta-text">Teks ajakan</label><input class="input" id="b-cta-text" data-b="cta_text" maxlength="120" placeholder="Mis. DM kami untuk order"></div>
    </div>
    <label class="lbl" id="topic-lbl" for="topic" hidden>Sudut konten (opsional)</label>
    <textarea class="input topic-in" id="topic" maxlength="1000" aria-label="Topik" placeholder="Contoh: China membasmi wabah belalang pakai pasukan bebek"></textarea>
    <div class="count" id="topic-count">0 / 1000</div>
    <?php if ($anim): ?><div class="chips" id="chips"><?php foreach (['Kenapa harga cabai naik tiap akhir tahun?', 'Cara kerja bunga pinjol', 'Modus penipuan undangan APK', 'Kenapa langit berwarna biru?'] as $t): ?>
      <button type="button"><?= $h($t) ?></button><?php endforeach ?></div><?php endif ?>
    <div class="ideabox">
      <label class="lbl" for="hint">Butuh ide?</label>
      <div class="row"><input class="input" id="hint" maxlength="120" placeholder="Tema (opsional): sejarah, teknologi, bisnis…">
        <button class="btn" id="ideas-go" type="button"><?= icon('sparkles') ?> Cari ide topik</button></div>
      <div class="ideas" id="ideas"></div>
    </div>
    <div class="rs-err" id="rs-err"></div>
    <div class="pf"><span class="sp"></span><button class="btn primary" id="to2" type="button">Riset & buat hook <?= icon('arrow-right') ?></button></div>
    <?php if ($anim): ?></div></div><?php endif ?>
      </section>

      <!-- 2. Hook -->
      <section class="card blk" id="blk-hook">
        <header class="bh"><span class="bn">2</span><div><h2>Pilih hook</h2><p id="hook-sub">Hook rekomendasi muncul di sini setelah riset.</p></div>
          <button class="btn ghost sm" id="titles-more" type="button" hidden><?= icon('refresh') ?> Hook lain</button></header>
        <div class="hk-stale" id="hk-stale" hidden><?= icon('pencil') ?><span>Topik sudah diubah. Hook di bawah masih dari topik lama, klik <b>Riset &amp; buat hook</b> untuk memperbaruinya.</span></div>
        <div class="hk-empty" id="hk-empty"><span class="hk-ico"><?= icon('sparkles') ?></span><div><b>Belum ada hook</b><small>Setelah topik diriset, AI menyusun beberapa judul pembuka. Pilih satu, lalu pengaturan video terbuka.</small></div></div>
        <div class="hk-load" id="hk-load" hidden></div>
        <div class="hk-body" id="hk-body" hidden>
          <div class="titles" id="titles" role="radiogroup" aria-label="Pilihan hook"></div>
          <div class="own"><label class="lbl" for="title-edit">Judul final <small>boleh diedit</small></label><input class="input" id="title-edit" maxlength="100" placeholder="Pilih hook di atas, atau tulis versimu sendiri"></div>
          <details class="facts" id="facts-wrap" hidden><summary id="facts-sum"></summary><div class="rs" id="facts-box"></div></details>
        </div>
      </section>
    </div>

    <!-- 3. Pengaturan: terkunci sampai hook dipilih -->
    <aside class="ws-side">
      <section class="card blk set locked" id="blk-set">
        <header class="bh"><span class="bn">3</span><div><h2>Pengaturan</h2><p id="set-sub">Terbuka setelah hook dipilih.</p></div></header>
        <div class="set-lock" id="set-lock"><?= icon('lock') ?><div><b>Pilih hook dulu</b><small>Format, suara, dan gaya video bisa diatur setelah kamu memilih salah satu hook.</small></div></div>
        <div class="set-body" id="set-body">
        <?php if ($anim): ?>
        <div class="grp"><h3><?= icon('sparkles') ?> Tampilan animasi</h3>
          <div class="astyles astyle-pick" id="o-astyle" role="group" aria-label="Gaya animasi"><?php foreach (NAR_ANIM_STYLES as $k => [$n]): ?>
            <button type="button" data-v="<?= $k ?>"><img src="assets/anim-style/<?= $k ?>.jpg" alt="" loading="lazy" width="180" height="320"><span><?= htmlspecialchars($n) ?></span></button><?php endforeach ?></div>
          <div class="opt"><label for="o-brand">Teks merek</label><input class="input" id="o-brand" maxlength="14" placeholder="Mis. nama akun (opsional)" style="height:38px;font-size:13px"></div>
          <label class="switch-row" id="o-sb-row"><input type="checkbox" id="o-sb"> Cek storyboard sebelum dirender</label>
          <p class="anim-note" id="o-astyle-note"></p>
        </div>
        <?php endif ?>
        <div class="grp"<?= $anim ? ' hidden' : '' ?>><h3><?= icon('sparkles') ?> Style video</h3>
          <div class="styles" id="o-style"><?php foreach ($styles as $st): ?>
            <button type="button" class="sty" data-v="<?= $h($st['id']) ?>">
              <div class="pv"><?php if ($st['video']): ?><video src="<?= $h($st['video']) ?>" poster="<?= $h($st['poster']) ?>" muted loop playsinline autoplay preload="metadata"></video><?php endif ?>
                <span class="ck"><?= icon('check') ?></span></div>
              <div class="bd"><b><?= $h($st['name']) ?></b><p><?= $h($st['desc']) ?></p>
                <div class="tg"><?php foreach ($st['tags'] as $t): ?><span><?= $h($t) ?></span><?php endforeach ?></div></div>
            </button><?php endforeach ?></div>
        </div>
        <div class="grp"><h3><?= icon('film') ?> Format</h3>
          <div class="opt"><label>Durasi</label><div class="pills" id="o-dur"><?php foreach ([30 => '30 dtk', 60 => '1 mnt', 90 => '1,5 mnt', 120 => '2 mnt', 150 => '2,5 mnt'] as $d => $n): ?><button type="button" class="pill" data-v="<?= $d ?>"><?= $n ?></button><?php endforeach ?></div></div>
          <div class="opt"<?= $anim ? ' hidden' : '' ?>><label>Bentuk</label><div class="shapes" id="o-ratio">
            <button type="button" class="shape" data-v="1:1"><i style="width:30px;height:30px"></i>1:1 persegi<small>Footage tidak banyak terpotong</small></button>
            <button type="button" class="shape" data-v="full"><i style="width:20px;height:34px"></i>9:16 penuh<small>Gaya short / reel, footage dipotong mengikuti subjek</small></button></div></div>
          <div class="opt" id="o-fit-row"><label>Footage</label><div class="pills" id="o-fit"><button type="button" class="pill" data-v="crop">Penuhi bingkai</button><button type="button" class="pill" data-v="blur">Utuh + latar blur</button></div></div>
        </div>
        <div class="grp safe-g"<?= $anim ? ' hidden' : '' ?>><h3><?= icon('lock') ?> Sumber & hak cipta</h3>
          <div class="safe-note"><p>Footage diambil dari YouTube, Magnific, foto, dan bahan sendiri. Potongan dari YouTube diberi label <b>Rawan klaim</b> di layar Cek footage &amp; hasil, karena bisa kena klaim hak cipta saat diunggah.</p></div>
          <label class="switch-row" style="margin-top:12px"><input type="checkbox" id="o-outro"> <span><b>Outro sumber</b><small>Penutup ala credit film di akhir video: daftar situs riset fakta, channel / foto / stock footage, dan bahan sendiri yang dipakai.</small></span></label>
        </div>
        <div class="grp"><h3><?= icon('volume') ?> Suara & audio</h3>
          <div class="opt"><label>Bahasa</label><div class="pills" id="o-lang"><button type="button" class="pill" data-v="id">Indonesia</button><button type="button" class="pill" data-v="en">English</button></div></div>
          <div class="opt"><label for="o-voice">Suara narator</label><select class="input" id="o-voice"><option value="auto">Otomatis (ganti-ganti)</option></select></div>
          <div class="opt"><label for="o-music">Musik latar</label><select class="input" id="o-music"><option value="">Tanpa musik</option></select></div>
          <div class="opt"><label>SFX</label><label class="switch-row"><input type="checkbox" id="o-sfx"> Bunyi "pop" saat teks label muncul</label></div>
        </div>
        <div class="grp"<?= $anim ? ' hidden' : '' ?>><h3><?= icon('image') ?> Bahan sendiri <span style="font-weight:500;color:var(--muted)">(opsional)</span></h3>
          <label class="ua-drop" id="ua-drop"><input type="file" id="ua-file" multiple accept="image/jpeg,image/png,image/webp,video/*">
            <?= icon('upload') ?><span><b>Tambah poster, foto, atau video</b><small>Ikut dinarasikan dan tampil utuh. Isi keterangannya.</small></span></label>
          <div class="ua-list" id="ua-list"></div>
        </div>
        <div class="grp"<?= $anim ? ' hidden' : '' ?>><h3><?= icon('eye') ?> Cek footage</h3>
          <label class="switch-row"><input type="checkbox" id="o-review"> Cek sumber footage sebelum dirender</label>
        </div>
        <div class="grp"><h3><?= icon('pencil') ?> Arahan untuk AI <span style="font-weight:500;color:var(--muted)">(opsional)</span></h3>
          <input class="input" id="o-note" maxlength="300" style="width:100%;height:38px;font-size:13px" placeholder="Mis. fokus ke dampak ekonominya">
        </div>
        </div>
        <footer class="set-foot"><div class="sum" id="sum"></div>
          <button class="btn primary" id="build-go" type="button" disabled><?= icon('sparkles') ?> Buat video</button></footer>
      </section>
    </aside>
  </div>

  <!-- 4. Proses -->
  <section class="card prog" id="prog" hidden></section>

  <section class="hist">
    <div class="hist-h"><h2>Riwayat<small id="hist-count"></small></h2><div class="hf" id="hf"></div></div>
    <div class="hgrid" id="list"><div class="empty"><span class="spin"></span></div></div>
  </section>
</div>
<script src="assets/common.js?v=<?= filemtime(__DIR__ . '/assets/common.js') ?>"></script>
<script>
const S = { step: 1, maxStep: 1, topic: '', titles: [], pick: -1, sel: null, items: [], meta: null, skew: 0, timer: null,
  set: { dur: 150, ratio: '1:1', lang: 'id', fit: 'crop', voice: 'auto', music: '', sfx: true, note: '', review: true, style: 'berita', safe: false, outro: true },
  draft: '', assets: [], up: [], dec: {}, rvOpen: -1, rvJob: '' };
const hex16 = () => [...crypto.getRandomValues(new Uint8Array(8))].map(b => b.toString(16).padStart(2, '0')).join('');
S.draft = hex16();   // bahan yang diunggah sebelum video dibuat (dipindah ke video saat "Buat video")
const ANIM = <?= $anim ? 'true' : 'false' ?>;   // halaman Clip animasi
const SET_KEY = ANIM ? 'nar-set-anim' : 'nar-set2';
const A2 = <?= json_encode($anim ? $anim2d : null, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;   // koleksi adegan 2D untuk cek storyboard
try { Object.assign(S.set, JSON.parse(localStorage.getItem(SET_KEY) || '{}')); } catch {}
const ASTYLES = <?= json_encode(NAR_ANIM_STYLES, JSON_UNESCAPED_UNICODE) ?>;
if (ANIM) Object.assign(S.set, { visual: 'anim', ratio: 'full', anim_style: ASTYLES[S.set.anim_style] ? S.set.anim_style : '2d', anim_review: S.set.anim_review !== false, outro: false, anim_brand: S.set.anim_brand || '' });
else S.set.visual = 'footage';
const saveSet = () => { try { localStorage.setItem(SET_KEY, JSON.stringify({ ...S.set, note: '' })); } catch {} };
// Mode Brand oriented: isian produk diingat di browser (mode selalu mulai dari "Topik video bebas")
S.mode = 'free'; S.brandUsed = null;
S.brand = { sell: 'soft', product: '', brand: '', points: '', url: '', price: '', audience: '', cta: 'cart', cta_text: '' };
try { Object.assign(S.brand, JSON.parse(localStorage.getItem('nar-brand') || '{}')); } catch {}
const saveBrand = () => { try { localStorage.setItem('nar-brand', JSON.stringify(S.brand)); } catch {} };
const brandOn = () => S.mode === 'brand';
const brandPayload = () => brandOn() ? { on: 1, ...S.brand } : null;
const SELL_NAME = { soft: 'Soft selling', hard: 'Hard selling' };
const busyBtn = (b, on, html) => { b.disabled = on; if (on) { b.dataset.html = b.innerHTML; b.innerHTML = `<span class="spin"></span> ${html}`; } else if (b.dataset.html) b.innerHTML = b.dataset.html; };
const DUR = { 30: '30 detik', 45: '45 detik', 60: '1 menit', 90: '1,5 menit', 120: '2 menit', 150: '2,5 menit' };
const estMin = d => ANIM ? Math.round(3 + d * 0.03) : Math.round(4 + d * 0.085);   // perkiraan lama proses (menit), dari uji coba
const ratioName = r => r === '1:1' ? '1:1' : '9:16';
const fmtMin = s => { s = Math.max(0, Math.round(s)); const m = Math.floor(s / 60); return m ? `${m} mnt ${String(s % 60).padStart(2, '0')} dtk` : `${s} dtk`; };

/* ---------- Navigasi: ruang kerja (topik, hook, pengaturan) ↔ layar proses ---------- */
// go(1..3) = ruang kerja (2 / 3 menggulir ke blok hook / pengaturan), go(4) = layar proses video terpilih
function go(n) {
  const prog = n === 4;
  S.step = prog ? 4 : 1;
  $('ws').hidden = prog; $('prog').hidden = !prog;
  document.body.dataset.at = prog ? 4 : 1;
  if (ANIM) playShow();
  $('new-btn').hidden = !prog;
  if (prog) paintProg(); else paintLock();
  const el = n === 2 ? $('blk-hook') : n === 3 ? $('blk-set') : null;
  if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' }); else window.scrollTo({ top: 0, behavior: 'smooth' });
}
document.addEventListener('click', e => { const b = e.target.closest('[data-go]'); if (b) go(+b.dataset.go); });
$('new-btn').onclick = () => { S.sel = null; go(1); paintList(); $('topic').focus(); };
const hookReady = () => !!(S.titles.length && chosenTitle());
// Pengaturan terkunci sampai hook dipilih; nomor blok jadi centang saat selesai
function paintLock() {
  const on = hookReady(), researched = S.titles.length > 0;
  $('blk-set').classList.toggle('locked', !on);
  $('set-body').inert = !on;
  $('set-lock').hidden = on;
  $('build-go').disabled = !on;
  $('set-sub').textContent = on ? 'Atur format, suara, dan gaya video.' : 'Terbuka setelah hook dipilih.';
  const st = [['blk-topic', researched, !researched], ['blk-hook', on, researched && !on], ['blk-set', false, on]];
  st.forEach(([id, done, cur], i) => { const x = $(id); x.classList.toggle('done', done); x.classList.toggle('cur', cur); const bn = x.querySelector('.bn'); if (bn) bn.innerHTML = done ? ic('check') : i + 1; });
  paintSum();
}

/* ---------- Panggung gaya (Clip animasi) ---------- */
// Contoh bergerak dari mesin animasi; hanya diputar di langkah 1, dan diam kalau perangkat meminta gerakan dikurangi
const ASSET_V = <?= json_encode($anim ? array_map(fn($k) => (int) @filemtime(__DIR__ . "/assets/anim-style/$k.mp4"), array_combine(array_keys(NAR_ANIM_STYLES), array_keys(NAR_ANIM_STYLES))) : new stdClass) ?>;
function playShow() {
  const v = $('show-v'), k = S.set.anim_style;
  if (v.dataset.k !== k) { v.dataset.k = k; v.poster = `assets/anim-style/${k}.jpg`; v.src = `assets/anim-style/${k}.mp4?v=${ASSET_V[k]}`; }
  if (S.step !== 4 && !matchMedia('(prefers-reduced-motion: reduce)').matches) v.play().catch(() => {}); else v.pause();
}

/* ---------- 1. Topik ---------- */
function paintMode() {
  const on = brandOn();
  $('mode').querySelectorAll('[data-m]').forEach(b => b.classList.toggle('on', b.dataset.m === S.mode));
  $('brand-box').hidden = !on;
  $('topic-lbl').hidden = !on;
  $('topic').placeholder = on ? (S.brand.sell === 'hard' ? 'Opsional, mis. promo akhir bulan, manfaat utama untuk kulit berminyak' : 'Opsional, mis. kulit kusam karena sering begadang')
    : ANIM ? 'Tulis topik atau pertanyaan yang ingin dijelaskan' : 'Contoh: China membasmi wabah belalang pakai pasukan bebek';
  if (ANIM) $('chips').hidden = on;
  $('hint').closest('.row').querySelector('.input').hidden = on;
  $('ideas-go').lastChild.textContent = on ? ' Cari ide konten' : ' Cari ide topik';
  $('to2').firstChild.textContent = on ? 'Buat hook ' : 'Riset & buat hook ';
  $('b-sell').querySelectorAll('[data-v]').forEach(b => b.classList.toggle('on', b.dataset.v === S.brand.sell));
  $('b-cta').querySelectorAll('[data-v]').forEach(b => b.classList.toggle('on', b.dataset.v === S.brand.cta));
  $('b-cta-row').hidden = S.brand.cta !== 'custom';
  $('brand-box').querySelectorAll('[data-b]').forEach(el => { if (document.activeElement !== el) el.value = S.brand[el.dataset.b] || ''; });
}
$('mode').onclick = e => {
  const b = e.target.closest('[data-m]');
  if (!b || b.dataset.m === S.mode) return;
  S.mode = b.dataset.m;
  S.set.outro = !brandOn();   // video jualan: tanpa credit sumber di akhir (bisa dinyalakan lagi di Pengaturan)
  if (brandOn() && S.set.dur > 60) S.set.dur = 60;   // video jualan idealnya pendek (bisa diubah di Pengaturan)
  $('ideas').innerHTML = ''; ideaSeen = { hint: '', list: [] };
  paintMode();
  if (brandOn() && !S.brand.product) $('b-product').focus();
};
$('b-sell').onclick = e => { const b = e.target.closest('[data-v]'); if (b) { S.brand.sell = b.dataset.v; saveBrand(); paintMode(); } };
$('b-cta').onclick = e => { const b = e.target.closest('[data-v]'); if (b) { S.brand.cta = b.dataset.v; saveBrand(); paintMode(); if (b.dataset.v === 'custom') $('b-cta-text').focus(); } };
$('brand-box').oninput = e => { const k = e.target.dataset.b; if (k) { S.brand[k] = e.target.value; saveBrand(); } };
const needProduct = () => { if (brandOn() && !S.brand.product.trim()) { toast('Isi nama produk dulu.'); $('b-product').focus(); return true; } return false; };
const syncCount = () => { $('topic-count').textContent = `${$('topic').value.length} / 1000`; };
$('topic').oninput = () => { syncCount(); $('hk-stale').hidden = !S.titles.length || $('topic').value.trim() === (S.topicRaw || '').trim(); };
if (ANIM) $('chips').onclick = e => { const b = e.target.closest('button'); if (b) { $('topic').value = b.textContent.trim(); syncCount(); $('topic').focus(); } };
let ideaSeen = { hint: '', list: [] };   // ide yang sudah tampil, dikirim supaya klik berikutnya tidak mengulang
$('ideas-go').onclick = async () => {
  if (needProduct()) return;
  const b = $('ideas-go');
  busyBtn(b, true, 'Mencari ide…');
  $('ideas').innerHTML = '<div class="skel"></div>'.repeat(4);
  try {
    const hint = brandOn() ? 'brand:' + S.brand.product + '|' + S.brand.sell : $('hint').value.trim();
    if (hint !== ideaSeen.hint) ideaSeen = { hint, list: [] };   // tema baru → riwayat ide dimulai lagi
    const r = await api('narasi_ideas', { hint: brandOn() ? '' : hint, lang: S.set.lang, seen: ideaSeen.list, brand: brandPayload() });
    ideaSeen.list = [...ideaSeen.list, ...r.ideas.map(x => x.topic)].slice(-40);
    $('ideas').innerHTML = r.ideas.map(x => `<button type="button" class="idea" data-topic="${esc(x.topic)}"><b>${esc(x.topic)}</b><small>${esc(x.why)}</small></button>`).join('');
  } catch (e) { $('ideas').innerHTML = ''; toast(e.message); }
  busyBtn(b, false);
};
$('ideas').onclick = e => {
  const b = e.target.closest('[data-topic]');
  if (!b) return;
  $('topic').value = b.dataset.topic; syncCount();
  $('ideas').querySelectorAll('.idea').forEach(x => x.classList.toggle('on', x === b));
};
// Blok hook: kosong → memuat (riset berjalan) → daftar hook
function hookState(st) {
  $('hk-empty').hidden = st !== 'empty'; $('hk-load').hidden = st !== 'load'; $('hk-body').hidden = st !== 'list';
  $('titles-more').hidden = st !== 'list';
}
let hkTimer = null;
function hookLoading(on, brand, again) {
  clearInterval(hkTimer);
  if (!on) return hookState(S.titles.length ? 'list' : 'empty');
  hookState('load'); $('hk-stale').hidden = true;
  const steps = again ? ['Membaca ulang hasil riset', 'Menyusun sudut baru', 'Menulis hook']
    : brand ? ['Membaca info produk', 'Menyusun sudut jualan', 'Menulis hook'] : ['Mencari sumber di Google', 'Memilah fakta yang kredibel', 'Menyusun hook dari fakta'];
  const t0 = Date.now();
  const paint = () => {
    const sec = (Date.now() - t0) / 1000, at = sec < (again ? 6 : 15) ? 0 : sec < (again ? 18 : 45) ? 1 : 2;
    $('hk-load').innerHTML = `<div class="hl-top"><span class="hl-orb" aria-hidden="true"></span><div><b>${steps[at]}…</b><small>Berjalan ${fmtMin(sec)} · biasanya 30 detik sampai 2 menit</small></div></div>
      <ol class="hl-steps">${steps.map((t, i) => `<li class="${i < at ? 'past' : i === at ? 'on' : ''}">${t}</li>`).join('')}</ol>
      <div class="hl-skel">${'<div class="skel"></div>'.repeat(4)}</div>
      <p class="hl-note">Dengan API key gratis bisa lebih lama karena ada batas permintaan per menit.</p>`;
  };
  paint(); hkTimer = setInterval(paint, 1000);
}
async function makeTitles(btn) {
  const topic = $('topic').value.trim(), brand = brandPayload(), again = btn === $('titles-more');
  if (needProduct()) return;
  if (!brand && topic.length < 4) { toast('Tulis topiknya dulu.'); return $('topic').focus(); }
  busyBtn(btn, true, again ? 'Mengolah…' : brand ? 'Mengumpulkan info produk…' : 'Riset fakta di Google…');
  $('to2').disabled = $('titles-more').disabled = true;
  hookLoading(true, brand, again);
  $('rs-err').innerHTML = '';
  if (matchMedia('(max-width: 1040px)').matches || !again) $('blk-hook').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  try {
    const r = await api('narasi_titles', { topic, lang: S.set.lang, brand });
    S.topic = r.topic || topic; S.topicRaw = topic; S.titles = r.titles; S.pick = -1; S.research = r.research; S.brandUsed = brand;
    $('title-edit').value = '';
    paintTitles();
  } catch (e) {
    const rs = e.data?.research;
    if (rs) {
      $('rs-err').innerHTML = `<b>Fakta tidak ditemukan, video tidak dibuat supaya tidak mengarang.</b>${esc(rs.missing || 'Sumber kredibel untuk topik ini terlalu sedikit.')}
        ${rs.suggest?.length ? `<div class="sug">${rs.suggest.map(t => `<button type="button" data-sug="${esc(t)}">${esc(t)}</button>`).join('')}</div>` : ''}`;
      $('blk-topic').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    } else toast(e.message);
  }
  hookLoading(false);
  $('to2').disabled = $('titles-more').disabled = false;
  busyBtn(btn, false);
  paintLock();
}
$('to2').onclick = () => makeTitles($('to2'));
$('rs-err').onclick = e => { const b = e.target.closest('[data-sug]'); if (!b) return; $('topic').value = b.dataset.sug; syncCount(); $('rs-err').innerHTML = ''; $('topic').focus(); };
// Panel hasil riset: fakta bernomor (dipakai naskah) + domain sumbernya
const factsInner = rs => !rs?.facts?.length ? '' : `<div class="rs-h"><span class="ico">${ic('check')}</span>
    <div><b>Riset fakta</b><small>${rs.facts.length} fakta · ${rs.sources?.length || 0} sumber${rs.subject ? ' · ' + esc(rs.subject) : ''}</small></div></div>
  <ol class="rs-facts">${rs.facts.map(f => `<li><div>${esc(f.t)}${f.src ? `<small>${esc(f.src)}</small>` : ''}</div></li>`).join('')}</ol>
  ${rs.sources?.length ? `<div class="rs-src">${rs.sources.map(x => `<a href="${esc(x.url)}" target="_blank" rel="noopener">${esc((x.title || 'sumber').replace(/^www\./, ''))}</a>`).join('')}</div>` : ''}
  <div class="rs-note">Naskah hanya ditulis dari fakta di atas.</div>`;
const factsHtml = rs => `<div class="rs">${factsInner(rs)}</div>`;
$('titles-more').onclick = () => makeTitles($('titles-more'));

/* ---------- 2. Hook ---------- */
function paintTitles() {
  hookState('list');
  $('hook-sub').textContent = `${S.titles.length} hook dari ${S.brandUsed ? 'info produk' : 'riset'} · ${S.topic}`;
  const rs = S.research, nf = rs?.facts?.length || 0;
  $('facts-wrap').hidden = !nf;
  $('facts-sum').innerHTML = nf ? `<span class="ico">${ic('check')}</span>Riset fakta <small>${nf} fakta · ${rs.sources?.length || 0} sumber${rs.subject ? ' · ' + esc(rs.subject) : ''}</small>` : '';
  $('facts-box').innerHTML = factsInner(rs);
  $('titles').innerHTML = S.titles.map((t, i) => `<label class="tt${S.pick === i ? ' on' : ''}"><input type="radio" name="tt" value="${i}" ${S.pick === i ? 'checked' : ''}>
    <span class="n">${S.pick === i ? ic('check') : i + 1}</span><div><b>${esc(t.title)}</b><div class="o">${t.angle ? `<span class="tag">${esc(t.angle)}</span>` : ''}<span>${esc(t.outline)}</span></div></div></label>`).join('');
  paintLock();
}
$('titles').onchange = e => { S.pick = +e.target.value; $('title-edit').value = S.titles[S.pick]?.title || ''; paintTitles(); };
$('title-edit').oninput = () => paintLock();
const chosenTitle = () => $('title-edit').value.trim() || S.titles[S.pick]?.title || '';

/* ---------- 3. Pengaturan ---------- */
const groups = { 'o-dur': 'dur', 'o-ratio': 'ratio', 'o-lang': 'lang', 'o-fit': 'fit', 'o-style': 'style' };
const STYLES = <?= json_encode(array_column($styles, 'name', 'id'), JSON_UNESCAPED_UNICODE) ?>;
if (!STYLES[S.set.style]) S.set.style = 'berita';
function paintSet() {
  for (const [id, k] of Object.entries(groups)) $(id).querySelectorAll('[data-v]').forEach(b => b.classList.toggle('on', String(S.set[k]) === b.dataset.v));
  $('o-fit-row').hidden = S.set.ratio !== '1:1';   // 9:16 selalu penuh layar (potongan mengikuti subjek)
  $('o-voice').value = S.set.voice; $('o-music').value = S.set.music; $('o-sfx').checked = !!S.set.sfx; $('o-review').checked = !!S.set.review;
  $('o-outro').checked = S.set.outro !== false;
  if (ANIM) {
    const d2 = S.set.anim_style !== '3d';
    S.set.review = d2 && S.set.anim_review;
    document.querySelectorAll('.astyle-pick [data-v]').forEach(b => { const on = b.dataset.v === S.set.anim_style; b.classList.toggle('on', on); b.setAttribute('aria-pressed', on); });
    $('o-sb').checked = S.set.anim_review; $('o-sb-row').hidden = !d2;
    $('o-astyle-note').textContent = ASTYLES[S.set.anim_style][1] + ' Video selalu 9:16.';
    playShow();
  }
  if (ANIM) $('o-brand').value = S.set.anim_brand || '';
  paintSum();
}
function paintSum() {
  if (!hookReady()) { $('sum').innerHTML = `<div class="sm-off">${S.titles.length ? 'Pilih salah satu hook, atau tulis judulmu sendiri, untuk membuka pengaturan.' : 'Mulai dari topik: riset, pilih hook, lalu atur videonya di sini.'}</div>`; return; }
  const voice = S.set.voice === 'auto' ? 'Suara otomatis' : S.set.voice, music = S.meta?.music.find(m => m.file === S.set.music)?.name;
  const tags = [S.brandUsed ? SELL_NAME[S.brandUsed.sell] : '', ANIM ? ASTYLES[S.set.anim_style][0] : STYLES[S.set.style] || '', DUR[S.set.dur], ANIM ? '9:16' : ratioName(S.set.ratio),
    voice, S.set.lang === 'en' ? 'English' : 'Indonesia', music ? 'Musik: ' + music : 'Tanpa musik', S.assets.length ? S.assets.length + ' bahan sendiri' : ''].filter(Boolean);
  $('sum').innerHTML = `<div class="sm-h">Hook</div><div class="sm-t" title="${esc(chosenTitle())}">${esc(chosenTitle())}</div>
    <div class="sm-m">${tags.map(t => `<span>${esc(t)}</span>`).join('')}</div>
    <div class="sm-e">Perkiraan <b>± ${estMin(S.set.dur)} menit</b>${S.set.review ? (ANIM ? ' + cek storyboard' : ' + cek footage') : ''} · halaman boleh ditutup</div>`;
}
for (const [id, k] of Object.entries(groups)) $(id).onclick = e => { const b = e.target.closest('[data-v]'); if (!b) return; S.set[k] = k === 'dur' ? +b.dataset.v : b.dataset.v; saveSet(); paintSet(); };
$('o-voice').onchange = e => { S.set.voice = e.target.value; saveSet(); paintSet(); };
$('o-music').onchange = e => { S.set.music = e.target.value; saveSet(); paintSet(); };
$('o-sfx').onchange = e => { S.set.sfx = e.target.checked; saveSet(); };
$('o-review').onchange = e => { S.set.review = e.target.checked; saveSet(); };
$('o-outro').onchange = e => { S.set.outro = e.target.checked; saveSet(); paintSet(); };
if (ANIM) {
  for (const p of document.querySelectorAll('.astyle-pick')) p.onclick = e => { const b = e.target.closest('[data-v]'); if (!b) return; S.set.anim_style = b.dataset.v; paintSet(); saveSet(); };
  $('o-sb').onchange = e => { S.set.anim_review = e.target.checked; paintSet(); saveSet(); };
  $('o-brand').oninput = e => { S.set.anim_brand = e.target.value.slice(0, 14); saveSet(); };
}

/* ---------- Bahan sendiri (poster / foto / video) ---------- */
const uaThumb = (owner, aid) => `api.php?action=narasi_asset_thumb&owner=${owner}&aid=${aid}`;
async function uaUpload(owner, files, done) {
  files = [...files].filter(f => /^(image\/(jpeg|png|webp)|video\/)/.test(f.type) || /\.(jpe?g|png|webp|mp4|mov|m4v|webm|mkv)$/i.test(f.name));
  if (!files.length) return toast('Pilih gambar (JPG, PNG, WEBP) atau video.');
  for (const f of files) {
    const u = { name: f.name, pct: 0 };
    S.up.push(u); done();
    try {
      const r = await uploadChunked('api.php?action=narasi_asset_upload', f, { owner }, p => { u.pct = p; done(); });
      done(r.assets);
    } catch (e) { toast(`${f.name}: ${e.message}`); }
    S.up.splice(S.up.indexOf(u), 1); done();
  }
}
function renderUa() {
  const owner = 'd' + S.draft;
  $('ua-list').innerHTML = S.assets.map(a => `<div class="ua" data-aid="${a.aid}"><div class="th" style="background-image:url('${uaThumb(owner, a.aid)}')"><em>${a.kind === 'video' ? 'VIDEO' : 'GAMBAR'}</em></div>
      <div><div class="nm" title="${esc(a.name)}">${esc(a.name)}</div>
        <textarea class="input" data-note maxlength="500" placeholder="Keterangan untuk narasi, mis. poster acara Festival X, 12 Januari 2027 di Jakarta">${esc(a.note || '')}</textarea></div>
      <button type="button" class="btn sm ghost danger x" data-ua-del title="Hapus" aria-label="Hapus ${esc(a.name)}">${ic('x')}</button></div>`).join('')
    + S.up.map(u => `<div class="ua up"><div class="th"></div><div>${esc(u.name)} · mengunggah ${Math.round(u.pct)}%</div></div>`).join('');
  paintSum();
}
$('ua-file').onchange = e => { uaUpload('d' + S.draft, e.target.files, list => { if (list) S.assets = list; renderUa(); }); e.target.value = ''; };
$('ua-drop').addEventListener('dragover', e => { e.preventDefault(); $('ua-drop').classList.add('over'); });
$('ua-drop').addEventListener('dragleave', () => $('ua-drop').classList.remove('over'));
$('ua-drop').addEventListener('drop', e => { e.preventDefault(); $('ua-drop').classList.remove('over'); uaUpload('d' + S.draft, e.dataTransfer.files, list => { if (list) S.assets = list; renderUa(); }); });
$('ua-list').addEventListener('change', async e => {
  const t = e.target.closest('[data-note]'), aid = e.target.closest('[data-aid]')?.dataset.aid;
  if (!t || !aid) return;
  try { S.assets = (await api('narasi_asset_note', { owner: 'd' + S.draft, aid, note: t.value.trim() })).assets; } catch (err) { toast(err.message); }
});
$('ua-list').addEventListener('click', async e => {
  const aid = e.target.closest('[data-ua-del]') && e.target.closest('[data-aid]').dataset.aid;
  if (!aid) return;
  try { S.assets = (await api('narasi_asset_remove', { owner: 'd' + S.draft, aid })).assets; renderUa(); } catch (err) { toast(err.message); }
});
$('build-go').onclick = async () => {
  const title = chosenTitle();
  if (!S.topic || !title) return toast('Pilih hook dulu.');
  if (S.up.length) return toast('Tunggu bahan selesai diunggah dulu.');
  const b = $('build-go');
  busyBtn(b, true, 'Memulai…');
  try {
    // Keterangan bahan yang belum tersimpan (masih diketik) disimpan dulu
    for (const t of $('ua-list').querySelectorAll('[data-note]')) {
      const aid = t.closest('[data-aid]').dataset.aid, a = S.assets.find(x => x.aid === aid);
      if (a && a.note !== t.value.trim()) await api('narasi_asset_note', { owner: 'd' + S.draft, aid, note: t.value.trim() });
    }
    const r = await api('narasi_create', { topic: S.topic, title, draft: S.draft, brand: S.brandUsed, settings: { ...S.set, note: $('o-note').value.trim() },
      input: { raw: S.topicRaw || '', hook: S.titles[S.pick] || null, options: S.titles } });
    S.sel = r.id;
    S.draft = hex16(); S.assets = []; renderUa();
    await load();
    go(4);
  } catch (e) { toast(e.message); }
  busyBtn(b, false);
};

/* ---------- 4. Proses ---------- */
// Tahap pembuatan (rentang persen sesuai narasi_lib.php)
// Tahap proses (persen dari worker): Clip animasi tidak mencari footage, visualnya dirender dari storyboard
const PHASES = ANIM ? [[0, 10, 'Naskah'], [10, 20, 'Voice over'], [20, 25, 'Storyboard'], [25, 94, 'Render animasi'], [94, 101, 'Gabung suara']]
  : [[0, 10, 'Naskah'], [10, 20, 'Voice over'], [20, 26, 'Cari footage'], [26, 60, 'Analisis footage'], [60, 90, 'Unduh & cek'], [90, 101, 'Render']];
const RUN = ['queued', 'converting', 'downloading', 'analyzing'];
// Rel tahap: selesai (centang) · sedang berjalan · gagal (silang) · belum
const rail = (at, st, cls = '') => `<ol class="rail ${cls}" aria-label="Tahap pembuatan">${PHASES.map(([, , t], i) => {
  const c = st === 'done' || i < at ? 'ok' : i === at ? (st === 'err' ? 'bad' : st === 'queued' ? '' : 'on') : '';
  return `<li class="${c}"${c === 'on' ? ' aria-current="step"' : ''}><span class="dot">${c === 'ok' ? ic('check') : c === 'bad' ? ic('x') : i + 1}</span><span class="tx">${t}</span></li>`; }).join('')}</ol>`;
const progTop = (c, b) => `<div class="prog-top">
      <div class="prog-th${c.settings.ratio !== '1:1' ? ' v916' : ''}" style="${b.thumb ? `background-image:url('${esc(b.thumb)}')` : ''}">${b.thumb ? '' : ic('film')}</div>
      <div class="prog-h"><span class="eyebrow">${ANIM ? 'Clip animasi' : 'Clip narasi'}${c.brand ? ' · ' + (SELL_NAME[c.brand.sell] || '') : ''}</span><b>${esc(b.title || c.title)}</b>
        <div class="prog-meta"><span>${ANIM ? 'Animasi' : esc(STYLES[c.settings.style] || 'Berita')}</span><span>${DUR[c.settings.dur] || c.settings.dur + ' dtk'}</span><span>${ratioName(c.settings.ratio)}</span>
          ${c.builds.length > 1 ? `<span>Versi ${c.builds.length}</span>` : ''}<span>${fmtDate(b.started)}</span></div></div>
      <div class="prog-acts">${RUN.includes(b.status) ? '' : `<button class="btn ghost icon-btn rm" type="button" data-del="${c.id}" title="Hapus video narasi" aria-label="Hapus video narasi">${ic('trash')}</button>`}</div></div>`;

/* ---------- Input & hook yang dimasukkan user ---------- */
const CTA_NAME = { cart: 'Keranjang kuning', bio: 'Link di bio', shopee: 'Shopee', custom: 'Tulis sendiri' };
function inpData(c, b) {
  const st = c.settings, inp = c.input || {}, hk = inp.hook, br = c.brand;
  const voice = st.voice === 'auto' ? 'Suara otomatis' : 'Suara ' + st.voice;
  const rows = [];
  if (br) rows.push(['Mode', `${SELL_NAME[br.sell] || 'Soft selling'}`]);
  rows.push([br ? 'Sudut konten' : 'Topik / prompt', inp.raw || (br ? '(kosong, AI memakai info produk)' : c.topic),
    inp.raw && c.topic && inp.raw !== c.topic ? 'Diolah AI jadi: ' + c.topic : '']);
  rows.push(['Hook dipilih', c.title, hk && hk.title && hk.title !== c.title ? 'Kamu edit dari hook AI: ' + hk.title : '', hk]);
  if (b?.script?.[0]) rows.push(['Kalimat pembuka', b.script[0], 'Yang dibacakan narator di awal video versi ini']);
  rows.push(['Catatan untuk AI', st.note || '—']);
  if (br) {
    rows.push(['Produk', [br.product, br.brand && br.brand !== br.product ? 'Brand: ' + br.brand : ''].filter(Boolean).join('\n')]);
    if (br.points) rows.push(['Keunggulan', br.points]);
    if (br.price) rows.push(['Harga / promo', br.price]);
    if (br.audience) rows.push(['Target pembeli', br.audience]);
    if (br.url) rows.push(['Link produk', br.url]);
    rows.push(['Ajakan (CTA)', br.cta === 'custom' ? br.cta_text : CTA_NAME[br.cta] || br.cta]);
  }
  rows.push(['Pengaturan', [ANIM ? 'Animasi' : STYLES[st.style] || '', DUR[st.dur] || st.dur + ' dtk', ratioName(st.ratio), voice, st.lang === 'en' ? 'English' : 'Indonesia'].filter(Boolean).join(' · ')]);
  return rows;
}
function inpHtml(c, b) {
  const inp = c.input, opts = inp?.options || [], scr = b?.script || [];
  const pickIdx = opts.findIndex(o => inp?.hook && o.title === inp.hook.title);
  return `<details class="inp"${S.inOpen ? ' open' : ''}><summary>${ic('copy')} Input &amp; hook <small>topik, hook, dan catatan yang dimasukkan untuk video ini</small></summary><div class="inp-b">
    <dl>${inpData(c, b).map(([k, v, sub, hk]) => `<dt>${esc(k)}</dt><dd>${k === 'Hook dipilih' ? `<b>${esc(v)}</b>` : esc(v)}${sub ? `<small>${esc(sub)}</small>` : ''}${hk ? `${hk.angle ? `<span class="tag">${esc(hk.angle)}</span>` : ''}${hk.outline ? `<small>Alur: ${esc(hk.outline)}</small>` : ''}` : ''}</dd>`).join('')}</dl>
    ${opts.length ? `<details class="sub"><summary>Semua pilihan hook dari AI (${opts.length})</summary><ol>${opts.map((o, i) => `<li class="${i === pickIdx ? 'on' : ''}"><b>${esc(o.title)}</b>${o.angle || o.outline ? `<small>${esc([o.angle, o.outline].filter(Boolean).join(' · '))}</small>` : ''}</li>`).join('')}</ol></details>` : ''}
    ${scr.length ? `<details class="sub"><summary>Naskah versi ini (${scr.length} kalimat)</summary><ol>${scr.map(t => `<li>${esc(t)}</li>`).join('')}</ol></details>` : ''}
    ${inp ? '' : '<div class="inp-old">Video ini dibuat sebelum fitur ini ada, jadi teks asli yang diketik dan pilihan hook lainnya tidak tersimpan.</div>'}
    <div class="inp-acts"><button class="btn sm" type="button" data-inp-copy>${ic('copy')} Salin semua</button>
      <button class="btn sm" type="button" data-inp-reuse="${c.id}">${ic('refresh')} Pakai lagi input ini</button></div></div></details>`;
}
function inpText(c, b) {
  const lines = inpData(c, b).map(([k, v, sub, hk]) => `${k}: ${v}${sub ? `\n  (${sub})` : ''}${hk?.angle ? `\n  Sudut: ${hk.angle}` : ''}${hk?.outline ? `\n  Alur: ${hk.outline}` : ''}`);
  const opts = c.input?.options || [];
  if (opts.length) lines.push('\nPilihan hook dari AI:\n' + opts.map((o, i) => `${i + 1}. ${o.title}`).join('\n'));
  if (b?.script?.length) lines.push('\nNaskah:\n' + b.script.join('\n'));
  return lines.join('\n');
}
// Isi ulang wizard dengan topik, mode brand, pengaturan, dan catatan video ini
function reuseInput(c) {
  S.mode = c.brand ? 'brand' : 'free';
  if (c.brand) { Object.assign(S.brand, c.brand); saveBrand(); }
  $('topic').value = c.input?.raw ?? (c.brand ? '' : c.topic); syncCount();
  const { visual, ...rest } = c.settings;
  Object.assign(S.set, rest); saveSet(); paintSet();
  $('o-note').value = c.settings.note || '';
  $('ideas').innerHTML = ''; $('rs-err').innerHTML = '';
  S.titles = []; S.pick = -1; S.research = null; $('title-edit').value = ''; $('hk-stale').hidden = true; hookState('empty');
  S.sel = null; paintMode(); go(1); paintList();
  toast('Input dimuat. Cek lalu klik ' + (brandOn() ? 'Buat hook' : 'Riset & buat hook'));
}

/* ---------- Cek footage sebelum dirender ---------- */
// Tiap potongan: sumber (link YouTube di detik itu / Magnific / bahan sendiri) + skor kecocokan AI. User bisa memakai, mengganti
// (momen lain yang ditemukan AI, link YouTube sendiri, atau bahan sendiri), atau menolak (dicarikan otomatis).
const tParse = v => { const p = String(v || '').trim().split(':').map(Number); return p.some(isNaN) ? NaN : p.reduce((a, x) => a * 60 + x, 0); };
function rvHtml(c, b) {
  const rows = b.review, dec = S.dec;
  const warn = rows.filter(r => !dec[r.k] && (!r.pick || (r.score ?? 6) < 6)).length, chg = Object.keys(dec).length;
  const failed = rows.filter(r => r.dl_fail && !dec[r.k] && r.alts[0]?.failed).length;
  return `<div class="rv-h"><div><b>Cek footage sebelum render</b>
      <p>Buka sumbernya, lalu ganti atau tolak potongan yang tidak cocok.</p></div>
      <div class="rv-hr"><span class="cnt">${rows.length} potongan${warn ? ` · <b style="color:#ffc266">${warn} perlu dicek</b>` : ''}</span>
        ${failed ? `<button type="button" class="btn sm" id="rv-retry">${ic('refresh')} Unduh ulang ${failed} yang gagal</button>` : ''}</div></div>
    ${b.render_error ? `<div class="rv-err">${ic('x')}<div><b>Render sebelumnya gagal, footage-nya masih tersimpan.</b>
      Potongan rusak otomatis diganti saat dicoba lagi.
      <small>${esc(b.render_error)}</small></div></div>` : ''}
    <div class="rv-list">${rows.map(r => rvRow(c, r)).join('')}</div>
    <div class="rv-go"><div class="tx">${chg ? `<b>${chg}</b> potongan diubah` : 'Semua potongan sesuai pilihan AI'}</div>
      <button class="btn primary" type="button" id="rv-go">${ic('film')} Lanjut render video</button></div>`;
}
// Potongan dari video YouTube (bukan berlisensi Creative Commons): berpotensi kena klaim hak cipta saat diunggah
const isRisk = s => {
  if (!s || s.user || !s.vid || /^mg_/.test(s.vid)) return false;
  if (s.photo || /^ph_/.test(s.vid)) return !/Wikimedia/i.test(`${s.channel || ''} ${s.title || ''}`);   // foto artikel berita: berhak cipta
  return !s.cc;
};
const RISK_TAG = '<span class="tag risk" title="Footage dari video YouTube milik orang lain: bisa kena klaim hak cipta (Content ID) saat diunggah">⚠ Rawan klaim</span>';
function rvRow(c, r) {
  const d = S.dec[r.k], p = r.pick, open = S.rvOpen === r.k;
  const scTag = !p ? `<span class="sc none">${r.dl_fail ? 'Gagal diunduh' : 'Belum ada footage cocok'}</span>` : p.user ? '' : r.score == null ? '' : `<span class="sc${r.score < 6 ? ' mid' : ''}">AI: cocok ${Math.round(r.score)}/10</span>`;
  const link = (url, label) => url ? `<a href="${esc(url)}" target="_blank" rel="noopener">${esc(label)} ↗</a>` : esc(label);
  let th = '', thCls = '', so = '';
  if (!d || d.act === 'keep') {
    if (p?.user) { th = uaThumb(c.id, p.aid); thCls = ' contain'; so = `Bahan sendiri: <b>${esc(p.title)}</b>`; }
    else if (p) { th = r.thumb; so = `${link(p.url, `${p.title}${p.channel ? ' — ' + p.channel : ''}`)}<span class="tag">${/^mg_/.test(p.vid) ? 'Magnific' : /^ph_/.test(p.vid) ? 'Foto' : 'detik ' + fmtDur(p.start)}</span>${isRisk(p) ? RISK_TAG : ''}`; }
    else so = r.dl_fail ? 'Footage pilihan AI gagal diunduh. Pilih lagi lewat Ganti, atau biarkan dicarikan otomatis saat render.'
      : 'AI belum menemukan footage yang cocok. Akan dicarikan otomatis, atau ganti sendiri.';
  } else if (d.act === 'auto') so = 'Ditolak. Potongan ini dicarikan footage lain secara otomatis (footage ini tidak dipakai).';
  else if (d.act === 'asset') { th = uaThumb(c.id, d.aid); thCls = ' contain'; so = `Diganti bahan sendiri: <b>${esc(d.name)}</b>`; }
  else { th = d.thumb || ''; so = `Diganti: ${link(d.url, d.title || d.url)}<span class="tag">detik ${fmtDur(d.start ?? d.t ?? 0)}</span>${RISK_TAG}`; }
  const cls = d?.act === 'auto' ? ' rej' : d && d.act !== 'keep' ? ' chg' : !p || (r.score ?? 6) < 6 ? ' warn' : '';
  return `<div class="rv${cls}" data-k="${r.k}">
    <div class="th${thCls}" style="${th ? `background-image:url('${esc(th)}')` : ''}"><em>${r.k + 1}</em>${th ? '' : d?.act === 'auto' ? 'Dicarikan otomatis' : 'Tanpa gambar'}</div>
    <div><div class="meta"><span>${fmtDur(r.a)}–${fmtDur(r.b)} · ${r.len.toFixed(1).replace('.', ',')} dtk</span>${d && d.act !== 'keep' ? '' : scTag}</div>
      <q>${esc(r.text)}</q><div class="so">${so}</div>
      <div class="acts">${p ? `<button type="button" class="btn${!d || d.act === 'keep' ? ' on' : ''}" data-rv="keep">${ic('check')} Pakai ${p.user ? 'bahan ini' : 'footage ini'}</button>` : ''}
        <button type="button" class="btn${open ? ' on' : ''}" data-rv="open">${ic('refresh')} Ganti</button>
        ${p && !p.user ? `<button type="button" class="btn rej${d?.act === 'auto' ? ' on' : ''}" data-rv="auto">${ic('ban')} Tolak</button>` : ''}
        ${d && d.act !== 'keep' ? `<button type="button" class="btn ghost" data-rv="undo">${ic('undo')} Batalkan</button>` : ''}</div></div>
    ${open ? rvPanel(c, r) : ''}</div>`;
}
function rvPanel(c, r) {
  const d = S.dec[r.k];
  return `<div class="rv-alt">
    ${r.alts.length ? `<h5>Momen lain yang ditemukan AI</h5><div class="alts">${r.alts.map((a, i) => `<div class="alt${d?.act === 'alt' && d.vid === a.vid && d.start === a.start ? ' on' : ''}">
        <div class="th" style="${a.thumb ? `background-image:url('${esc(a.thumb)}')` : ''}"><em>${a.failed ? 'Pilihan AI · coba lagi' : /^mg_/.test(a.vid) ? 'Magnific' : /^ph_/.test(a.vid) ? 'Foto' : fmtDur(a.start)}</em></div>
        <b title="${esc(a.title)}">${esc(a.title)}</b>
        <span>${esc(a.channel || '')}${a.score ? ` · cocok ${Math.round(a.score)}/10` : ''}</span>
        <a href="${esc(a.url)}" target="_blank" rel="noopener">Cek di sumbernya ↗</a>
        <button type="button" class="btn sm" data-rv="alt" data-i="${i}">Pakai ini</button></div>`).join('')}</div>` : ''}
    <h5>Link YouTube sendiri</h5>
    <div class="own-url"><input class="input u" data-own-url placeholder="https://www.youtube.com/watch?v=…" value="${d?.act === 'url' ? esc(d.url) : ''}">
      <input class="input t" data-own-t placeholder="mulai 1:23" value="${d?.act === 'url' ? fmtDur(d.t) : ''}">
      <button type="button" class="btn sm" data-rv="url">Pakai link</button></div>
    <h5>Bahan sendiri</h5>
    <div class="ua-pick">${(c.assets || []).map(a => `<button type="button" class="${d?.act === 'asset' && d.aid === a.aid ? 'on' : ''}" data-rv="asset" data-aid="${a.aid}" title="${esc(a.name)}">
        <i style="background-image:url('${uaThumb(c.id, a.aid)}')"></i><span>${esc(a.name)}</span></button>`).join('')}
      <label class="ua-drop"><input type="file" data-rv-up multiple accept="image/jpeg,image/png,image/webp,video/*">${ic('upload')}<span>${S.up.length ? `Mengunggah ${Math.round(S.up[0].pct)}%` : 'Unggah poster / foto / video'}</span></label></div>
  </div>`;
}
$('prog').addEventListener('click', e => {
  if (e.target.closest('#rv-retry')) {   // semua potongan yang gagal diunduh → coba lagi pilihan AI-nya saat render
    for (const r of lastBuild(cur()).review) {
      const a = r.alts[0];
      if (r.dl_fail && !S.dec[r.k] && a?.failed) S.dec[r.k] = { act: 'alt', vid: a.vid, start: a.start, title: a.title, url: a.url, thumb: a.thumb };
    }
    return paintProg();
  }
  const btn = e.target.closest('[data-rv]'), row = e.target.closest('.rv[data-k]');
  if (!btn || !row) return;
  const c = cur(), b = lastBuild(c), k = +row.dataset.k, r = b.review.find(x => x.k === k), act = btn.dataset.rv;
  if (act === 'open') S.rvOpen = S.rvOpen === k ? -1 : k;
  else if (act === 'keep' || act === 'undo') delete S.dec[k];
  else if (act === 'auto') S.dec[k] = { act: 'auto' };
  else if (act === 'alt') { const a = r.alts[+btn.dataset.i]; S.dec[k] = { act: 'alt', vid: a.vid, start: a.start, title: a.title, url: a.url, thumb: a.thumb }; S.rvOpen = -1; }
  else if (act === 'asset') { const a = c.assets.find(x => x.aid === btn.dataset.aid); S.dec[k] = { act: 'asset', aid: a.aid, name: a.name }; S.rvOpen = -1; }
  else if (act === 'url') {
    const url = row.querySelector('[data-own-url]').value.trim(), t = tParse(row.querySelector('[data-own-t]').value || '0');
    const m = url.match(/(?:youtu\.be\/|[?&]v=|\/shorts\/|\/live\/|\/embed\/)([\w-]{11})/);
    if (!m) return toast('Tempel link video YouTube yang benar.');
    if (isNaN(t)) return toast('Format waktu mulai salah, contoh 1:23');
    S.dec[k] = { act: 'url', url, t, start: t, title: url, thumb: `https://i.ytimg.com/vi/${m[1]}/mqdefault.jpg` };
    S.rvOpen = -1;
  }
  paintProg();
});
$('prog').addEventListener('change', e => {
  const inp = e.target.closest('[data-rv-up]');
  if (!inp) return;
  const c = cur();
  uaUpload(c.id, inp.files, list => { if (list) c.assets = list; paintProg(); });
});
$('prog').addEventListener('click', async e => {
  const go = e.target.closest('#rv-go');
  if (!go) return;
  if (S.up.length) return toast('Tunggu bahan selesai diunggah dulu.');
  const b = lastBuild(cur());
  busyBtn(go, true, 'Memulai render…');
  try {
    await api('narasi_review_go', { job: b.job, decisions: S.dec });
    S.rvJob = ''; S.dec = {};
    toast('Video sedang dirakit');
    await load();
  } catch (err) { toast(err.message); busyBtn(go, false); }
});
/* ---------- Cek storyboard (Clip animasi 2D) ---------- */
// Tiap adegan: pratinjau gambar + kalimatnya. Bisa diubah sendiri (isian mengikuti jenis adegan) atau direvisi AI lewat kalimat biasa.
const opts = (list, v) => list.map(([k, n]) => `<option value="${esc(k)}"${k === v ? ' selected' : ''}>${esc(n)}</option>`).join('');
const CAM2 = { '': 'otomatis', masuk: 'mendekat', mundur: 'menjauh', geser: 'geser samping', naik: 'naik', miring: 'miring', goyang: 'goyang (tegang)', kejut: 'kejut (dolly zoom)' };
const AKSI2 = { '': 'aksi otomatis', jelaskan: 'menjelaskan', pegang: 'memegang benda', tunjuk: 'menunjuk', telepon: 'menelepon', angkat_telepon: 'mengangkat telepon', tutup_telepon: 'menutup telepon', cek_hp: 'membuka HP', ketik: 'mengetik di laptop', baca: 'membaca dokumen', duduk: 'duduk di sofa', hitung: 'menghitung jari', pikir: 'berpikir', tolak: 'menolak', geleng: 'menggeleng', angguk: 'mengangguk', bahu: 'angkat bahu', mohon: 'memohon', tutup_muka: 'menutup muka', takut: 'ketakutan', sorak: 'bersorak', lambai: 'melambai', hormat: 'hormat', lipat: 'bersedekap', pinggang: 'berkacak pinggang', borgol: 'diborgol' };
// Aksi yang butuh perabot hanya ditawarkan di adegan yang menggambarnya (NEED di scenes.tsx)
const AKSI_AT = { duduk: ['tokoh'], ketik: ['meja'] };
const iconOpts = v => opts([['', 'Tanpa ikon'], ...A2.icons.map(i => [i, i.replace(/_/g, ' ')])], v || '');
function sbForm(r) {
  const d = S.sbDraft, has = f => A2.scenes[d.scene].f.includes(f), inp = (k, l, max, ph = '') => `<label><span>${l}</span><input class="input" data-f="${k}" maxlength="${max}" value="${esc(d[k] ?? '')}" placeholder="${ph}"></label>`;
  const nWho = has('who2') ? 2 : has('who1') ? 1 : 0, [mn, mx] = A2.items[d.scene] || [0, 0];
  const cast = A2.moods.map(m => [m, m]);
  return `<div class="sb-ed">
    <div class="sb-g"><label><span>Jenis adegan</span><select class="input" data-f="scene">${opts(Object.entries(A2.scenes).map(([k, x]) => [k, x.n]), d.scene)}</select></label>
      ${has('icon') ? `<label><span>Ikon</span><select class="input" data-f="icon">${iconOpts(d.icon)}</select></label>` : ''}
      ${has('latar') ? `<label><span>Latar</span><select class="input" data-f="latar">${opts(A2.latar.map(l => [l, l === 'rs' ? 'rumah sakit' : l || 'polos']), d.latar)}</select></label>` : ''}
      <label><span>Kamera</span><select class="input" data-f="kamera">${opts(A2.kamera.map(c => [c, CAM2[c]]), d.kamera || '')}</select></label>
      ${has('title') ? inp('title', 'Judul', 60) : ''}${has('caption') ? inp('caption', 'Keterangan', 48) : ''}
      ${has('value') ? `${has('values') ? '' : `<label><span>Angka penuh</span><input class="input" type="number" step="any" data-f="value" value="${d.value ?? ''}" placeholder="mis. 10000000"></label>`}${inp('prefix', 'Awalan', 5, 'Rp')}${inp('suffix', 'Satuan', 16, 'tahun, %')}` : ''}
      ${has('pick') ? `<label><span>Disorot</span><select class="input" data-f="pick">${opts(d.scene === 'boleh' ? [['0', 'Dilarang'], ['1', 'Boleh']] : [['-1', 'Tidak ada'], ...d.items.map((x, i) => [String(i), `${i + 1}. ${x.label}`])], String(d.pick))}</select></label>` : ''}</div>
    ${mx ? `<div class="sb-l"><b>Isi</b>${d.items.map((x, i) => `<div class="sb-i" data-it="${i}"><input class="input" data-k="label" maxlength="60" value="${esc(x.label)}" placeholder="Teks">
        ${d.scene === 'chat' ? `<select class="input" data-k="sisi" aria-label="Pengirim">${opts([['kiri', 'Lawan bicara (kiri)'], ['kanan', 'Pemilik HP (kanan)']], x.sisi || (i % 2 ? 'kanan' : 'kiri'))}</select>` : ''}
        ${['pasal', 'chat', 'grafik', 'berkas', 'timbang', 'objek'].includes(d.scene) ? '' : `<input class="input" data-k="note" maxlength="44" value="${esc(x.note || '')}" placeholder="Keterangan">`}
        ${has('values') ? `<input class="input" type="number" step="any" data-k="value" value="${x.value ?? ''}" placeholder="Angka">` : ['pasal', 'chat'].includes(d.scene) ? '' : `<select class="input" data-k="icon">${iconOpts(x.icon)}</select>`}
        <button type="button" class="btn ghost icon-btn" data-sb="del-item" data-i="${i}" aria-label="Hapus isi"${d.items.length <= mn ? ' disabled' : ''}>${ic('x')}</button></div>`).join('')}
      ${d.items.length < mx ? `<button type="button" class="btn sm" data-sb="add-item">+ Tambah isi</button>` : ''}</div>` : ''}
    ${nWho ? `<div class="sb-l"><b>Tokoh</b>${Array.from({ length: nWho }, (_, i) => { const w = d.who[i] || { i, mood: 'biasa', ucap: '' }; return `<div class="sb-i" data-who="${i}"><select class="input" data-k="i">${opts([0, 1, 2, 3].map(n => [String(n), `Tokoh ${n + 1}`]), String(w.i))}</select><select class="input" data-k="mood" aria-label="Suasana">${opts(cast, w.mood)}</select><select class="input" data-k="aksi" aria-label="Aksi">${opts(A2.aksi.filter(a => !AKSI_AT[a] || AKSI_AT[a].includes(d.scene) || a === w.aksi).map(a => [a, AKSI2[a] || a]), w.aksi || '')}</select>${(w.aksi || '') === 'pegang' ? `<select class="input" data-k="pegang" aria-label="Benda yang dipegang">${iconOpts(w.pegang)}</select>` : ''}
        ${has('ucap') ? `<input class="input" data-k="ucap" maxlength="60" value="${esc(w.ucap || '')}" placeholder="Ucapan di balon kata">` : ''}</div>`; }).join('')}</div>` : ''}
    <div class="sb-a"><button type="button" class="btn primary sm" data-sb="save">${ic('check')} Simpan &amp; lihat</button><button type="button" class="btn sm ghost" data-sb="close">Batal</button></div></div>`;
}
function sbHtml(c, b) {
  const warn = b.review.filter(r => r.warn).length;
  return `<div class="rv-h"><div><b>Cek storyboard sebelum render</b><p>Gambar di bawah adalah tampilan akhir tiap adegan. Ubah yang kurang pas, lalu render videonya.</p>${{ ok: `<p class="sb-q">${ic('check')} AI sudah memeriksa gambarnya, tidak ada yang janggal.</p>`, fix: `<p class="sb-q">${ic('sparkles')} AI sudah memeriksa gambarnya dan memperbaiki yang janggal.</p>`, skip: `<p class="sb-w">AI sedang sibuk, gambar belum diperiksa. Cek sendiri tiap adegan.</p>` }[b.review[0]?.qc] || ''}</div>
      <span class="cnt">${b.review.length} adegan${warn ? ` · <b style="color:#ffc266">${warn} perlu dicek</b>` : ''}</span></div>
    ${b.render_error ? `<div class="rv-err">${ic('x')}<div><b>Render sebelumnya gagal, storyboard-nya masih tersimpan.</b><small>${esc(b.render_error)}</small></div></div>` : ''}
    <div class="sb-list">${b.review.map(r => { const open = S.rvOpen === r.k, busy = S.sbBusy === r.k; return `<div class="sb${open ? ' open' : ''}${r.warn ? ' warn' : ''}" data-k="${r.k}">
      <div class="sb-th" style="background-image:url('${esc(r.thumb)}')"><em>${r.k + 1}</em>${busy ? '<span class="spin"></span>' : ''}</div>
      <div class="sb-b"><small>${esc(A2.scenes[r.shot.scene]?.n || r.shot.scene)} · ${(r.b - r.a).toFixed(1).replace('.', ',')} dtk</small><q>${esc(r.text)}</q>${r.warn ? `<p class="sb-w">⚠ ${esc(r.warn)}</p>` : ''}${r.shot.qc ? `<p class="sb-q">${ic('sparkles')} Sudah diperbaiki AI: ${esc(r.shot.qc)}</p>` : ''}
      ${open ? sbForm(r) : `<div class="sb-a"><button type="button" class="btn sm" data-sb="edit"${S.sbBusy >= 0 ? ' disabled' : ''}>${ic('pencil')} Ubah</button></div>
        <form class="sb-ai"><input class="input" maxlength="300" placeholder="Minta AI, mis. ganti jadi dua orang berdebat" aria-label="Permintaan revisi untuk AI"${S.sbBusy >= 0 ? ' disabled' : ''}><button class="btn sm"${S.sbBusy >= 0 ? ' disabled' : ''}>${ic('sparkles')} Revisi</button></form>`}</div></div>`; }).join('')}</div>
    <div class="rv-go"><div class="tx">Render berjalan di laptop, tanpa biaya AI tambahan.</div><button class="btn primary" type="button" id="rv-go"${S.sbBusy >= 0 ? ' disabled' : ''}>${ic('film')} Render video</button></div>`;
}
async function sbSend(k, body) {
  const c = cur(), b = lastBuild(c);
  S.sbBusy = k; paintProg();
  try {
    const { row } = await api('anim_shot', { job: b.job, k, ...body });
    // Polling bisa mengganti S.items selama menunggu: tulis ke data terbaru
    for (const x of S.items) for (const y of x.builds) if (y.job === b.job && y.review) y.review[k] = row;
    S.rvOpen = -1; toast('Adegan diperbarui');
  } catch (err) { toast(err.message); }
  S.sbBusy = -1; paintProg();
}
if (ANIM) {
  S.sbBusy = -1;
  const read = el => {   // isian → draft
    const d = S.sbDraft, v = el.value, it = el.closest('[data-it]'), wh = el.closest('[data-who]');
    if (it) d.items[+it.dataset.it][el.dataset.k] = el.dataset.k === 'value' ? (v === '' ? undefined : +v) : v;
    else if (wh) { const i = +wh.dataset.who; d.who[i] ??= { i, mood: 'biasa', ucap: '' }; d.who[i][el.dataset.k] = el.dataset.k === 'i' ? +v : v; }
    else if (el.dataset.f) d[el.dataset.f] = el.dataset.f === 'pick' ? +v : el.dataset.f === 'value' ? (v === '' ? undefined : +v) : v;
  };
  $('prog').addEventListener('input', e => { if (e.target.closest('.sb-ed')) read(e.target); });
  $('prog').addEventListener('change', e => {
    if (e.target.dataset.k === 'aksi') return paintProg();   // isian benda muncul hanya untuk aksi memegang
    if (e.target.dataset.f !== 'scene') return;
    const d = S.sbDraft, [mn, mx] = A2.items[d.scene] || [0, 0];   // jenis baru: jumlah isi disesuaikan
    while (d.items.length < mn) d.items.push({ label: '', note: '', icon: '' });
    if (mx) d.items = d.items.slice(0, mx);
    if (d.scene === 'boleh' && d.pick < 0) d.pick = 0;
    paintProg();
  });
  $('prog').addEventListener('submit', e => { const f = e.target.closest('.sb-ai'); if (!f) return; e.preventDefault(); sbSend(+f.closest('.sb').dataset.k, { note: f.querySelector('input').value }); });
  $('prog').addEventListener('click', e => {
    const x = e.target.closest('[data-sb]'); if (!x) return;
    const k = +x.closest('.sb').dataset.k, a = x.dataset.sb, r = lastBuild(cur()).review.find(r => r.k === k);
    if (a === 'edit') { S.rvOpen = k; S.sbDraft = structuredClone(r.shot); }
    else if (a === 'close') S.rvOpen = -1;
    else if (a === 'add-item') S.sbDraft.items.push({ label: '', note: '', icon: '', ...(S.sbDraft.scene === 'chat' ? { sisi: S.sbDraft.items.length % 2 ? 'kanan' : 'kiri' } : {}) });
    else if (a === 'del-item') S.sbDraft.items.splice(+x.dataset.i, 1);
    else if (a === 'save') return sbSend(k, { shot: S.sbDraft });
    paintProg();
  });
}
const cur = () => S.items.find(c => c.id === S.sel);
// Versi terbaru; kalau versi terbaru gagal / dibatalkan tapi ada versi yang berhasil, tampilkan yang berhasil
const lastBuild = c => { const b = c?.builds[0]; return b && ['error', 'cancelled'].includes(b.status) ? c.builds.find(x => x.status === 'done') || b : b; };
function paintProg() {
  const c = cur(), b = lastBuild(c);
  if (!c || !b) { $('prog').innerHTML = '<div class="empty">Pilih video di Riwayat di bawah.</div>'; return; }
  const done = b.status === 'done', err = ['error', 'cancelled'].includes(b.status);
  const pct = done ? 100 : Math.max(1, Math.round(b.progress || 0));
  const now = Date.now() / 1000 - S.skew, el = Math.max(0, (done || err ? (b.updated || now) : now) - b.started);
  const rem = Math.max(60, estMin(c.settings.dur) * 60 - el);
  const at = done ? PHASES.length : Math.max(0, PHASES.findIndex(([a, z]) => pct >= a && pct < z));
  if (b.status === 'review' && b.review) {
    if (S.rvJob !== b.job) { S.rvJob = b.job; S.dec = {}; S.rvOpen = -1; }
    $('prog').innerHTML = progTop(c, b) + inpHtml(c, b) + (b.review[0]?.shot ? sbHtml(c, b) : rvHtml(c, b));
    return;
  }
  const nScenes = b.scenes?.length || 0, nSrc = new Set((b.scenes || []).map(s => s.vid)).size;
  if (done) {
    const nRisk = (b.scenes || []).filter(isRisk).length;
    const tab = S.tab === 'facts' && b.research?.facts?.length ? 'facts' : 'src';
    if (ANIM) S.tab = 'facts';
    $('prog').innerHTML = progTop(c, b) + `
      <div class="done-bar"><span class="st-ico">${ic('check')}</span><div class="tx"><b>Video siap diedit</b><small>Cek dan edit subtitle di Clip Studio, lalu render.${b.struct ? ` · Struktur naskah: ${esc(b.struct)}` : ""}</small></div>
        <button class="btn" type="button" data-re="${c.id}">${ic('refresh')} Versi lain</button>
        ${b.project_id ? `<a class="btn primary" href="studio?id=${encodeURIComponent(b.project_id)}">${ic('scissors')} Buka di Clip Studio</a>` : '<span class="spin"></span>'}</div>
      <div class="stats"><div><b>${fmtDur(b.dur || 0)}</b><small>Durasi</small></div>${ANIM ? `<div><b>${b.script?.length || 0}</b><small>Kalimat</small></div>` : `<div><b>${nScenes}</b><small>Potongan</small></div>
        <div><b>${nSrc}</b><small>Sumber footage</small></div>`}<div><b>${b.research?.facts?.length || 0}</b><small>Fakta dipakai</small></div></div>
      ${!b.safe && nRisk ? `<div class="risk-bar">⚠<div><b>${nRisk} dari ${(b.scenes || []).length} potongan memakai footage YouTube milik orang lain.</b>
        <small>Video ini berpotensi kena klaim hak cipta (Content ID) saat diunggah: pendapatan bisa diambil pemegang hak atau video diblokir di sebagian negara.</small></div></div>` : ''}
      ${b.safe || b.credits ? `<div class="cred"><div class="cred-h">${b.safe ? `<span class="tag safe">${ic('lock')} Aman hak cipta</span>` : ''}<span>Kredit sumber</span><span class="grow"></span>
        ${b.credits ? `<button class="btn sm ghost" type="button" data-copy-cred>${ic('copy')} Salin</button>` : ''}</div>
        <p>${b.credits ? esc(b.credits) : 'Semua footage dari bahan sendiri, tidak perlu kredit.'}</p>
        ${b.credits ? '<p style="color:var(--muted);font-size:11.5px;margin-top:6px">Sudah otomatis ada di caption clip. Jangan dihapus saat posting: lisensi Creative Commons mewajibkan kredit.</p>' : ''}</div>` : ''}
      ${inpHtml(c, b)}
      <div class="tabs" role="tablist">${ANIM ? '' : `<button type="button" role="tab" class="${tab === 'src' ? 'on' : ''}" data-tab="src">Sumber footage<em>${nScenes}</em></button>`}
        ${b.research?.facts?.length ? `<button type="button" role="tab" class="${tab === 'facts' ? 'on' : ''}" data-tab="facts">Fakta & sumber<em>${b.research.facts.length}</em></button>` : ''}</div>
      <div class="tabp">${tab === 'facts' ? factsHtml(b.research) : `<ol class="fl">${(b.scenes || []).map((s, i) => {
        const kind = s.user ? 'Bahan sendiri' : s.photo || /^ph_/.test(s.vid) ? 'Foto' : /^mg_/.test(s.vid) ? 'Magnific' : 'YouTube';
        const href = s.url || (kind === 'YouTube' ? `https://www.youtube.com/watch?v=${s.vid}&t=${Math.floor(s.start || 0)}s` : '');
        const lbl = `${s.channel || s.title || s.vid}${kind === 'YouTube' ? ' · ' + fmtDur(s.start || 0) : ''}`;
        return `<li><span class="n">${i + 1}</span><div><p>${esc(s.text || '')}</p>${href ? `<a href="${esc(href)}" target="_blank" rel="noopener">${esc(lbl)} ↗</a>` : `<span style="color:var(--muted)">${esc(lbl)}</span>`}</div>
          <span class="kk"><span class="k${s.fallback ? ' fb' : ''}">${s.fallback ? 'Pengganti' : kind}</span>${!b.safe && isRisk(s) ? RISK_TAG : ''}</span></li>`; }).join('')}</ol>`}</div>`;
    return;
  }
  if (err) {
    $('prog').innerHTML = progTop(c, b) + `<div class="done-bar err"><span class="st-ico">${ic('x')}</span>
        <div class="tx"><b>${b.status === 'cancelled' ? 'Dibatalkan' : 'Gagal'} di tahap ${PHASES[at]?.[2] || ''}</b><small>${esc(b.error || '')}</small></div>
        <button class="btn primary" type="button" data-re="${c.id}">${ic('refresh')} Coba lagi</button></div>` + rail(at, 'err', 'mini') + inpHtml(c, b);
    return;
  }
  const queued = b.status === 'queued';
  $('prog').innerHTML = progTop(c, b) + `<div class="pg">
      <div class="ring${queued ? ' q' : ''}" style="--p:${pct}" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="${pct}">${queued ? '<span class="spin"></span>' : `<b>${pct}%</b>`}</div>
      <div class="pg-now"><small class="lv">${queued ? 'Dalam antrean' : `Tahap ${at + 1} dari ${PHASES.length}`}</small><b>${queued ? 'Menunggu giliran' : PHASES[at][2]}</b>
        <span class="sg">${queued ? 'Video lain sedang diproses, yang ini menyusul otomatis.' : esc(b.stage || '')}</span>
        <div class="pg-tm"><span>Berjalan <b>${fmtMin(el)}</b></span><span>Sisa ± <b>${Math.ceil(rem / 60)} menit</b></span></div></div>
      ${rail(at, queued ? 'queued' : 'run')}</div>
    <div class="pg-foot">${ic('check')} Berjalan di latar belakang. Halaman boleh ditutup, videonya tetap ada di Riwayat.</div>` + inpHtml(c, b);
}
$('prog').onclick = async e => {
  const tb = e.target.closest('[data-tab]');
  if (tb) { S.tab = tb.dataset.tab; return paintProg(); }
  const dl = e.target.closest('[data-del]');
  if (dl) return delNarasi(dl.dataset.del);
  if (e.target.closest('[data-inp-copy]')) {
    try { await navigator.clipboard.writeText(inpText(cur(), lastBuild(cur()))); toast('Input & hook disalin'); } catch { toast('Gagal menyalin'); }
    return;
  }
  const ru = e.target.closest('[data-inp-reuse]');
  if (ru) { const c = S.items.find(x => x.id === ru.dataset.inpReuse); if (c) reuseInput(c); return; }
  if (e.target.closest('[data-copy-cred]')) {
    const txt = e.target.closest('.cred').querySelector('p').textContent;
    try { await navigator.clipboard.writeText(txt); toast('Kredit disalin'); } catch { toast('Gagal menyalin'); }
    return;
  }
  const re = e.target.closest('[data-re]');
  if (!re) return;
  re.disabled = true;
  try { await api('narasi_rebuild', { id: re.dataset.re }); toast('Versi baru sedang dibuat'); await load(); } catch (err) { toast(err.message); re.disabled = false; }
};

// Panel Input & hook tetap terbuka / tertutup saat halaman digambar ulang oleh polling
$('prog').addEventListener('toggle', e => { if (e.target.classList?.contains('inp')) S.inOpen = e.target.open; }, true);

/* ---------- Riwayat ---------- */
const JENIS = ANIM ? 'animasi' : 'narasi';
const HF = [['all', 'Semua'], ['run', 'Proses'], ['ok', 'Siap'], ['err', 'Gagal']];
const hState = c => { const st = (lastBuild(c) || {}).status; return RUN.includes(st) || st === 'review' ? 'run' : st === 'done' ? 'ok' : ['error', 'cancelled'].includes(st) ? 'err' : ''; };
function paintList() {
  const f = S.hf || 'all', list = S.items.filter(c => f === 'all' || hState(c) === f);
  $('hist-count').textContent = S.items.length ? S.items.length : '';
  $('hf').innerHTML = S.items.length > 3 ? HF.map(([k, n]) => `<button type="button" class="${f === k ? 'on' : ''}" data-hf="${k}">${n}</button>`).join('') : '';
  $('list').innerHTML = list.length ? list.map(c => {
    const b = lastBuild(c) || {}, run = RUN.includes(b.status), done = b.status === 'done', err = ['error', 'cancelled'].includes(b.status);
    const badge = run ? `<span class="badge run">${b.status === 'queued' ? 'Antri' : Math.round(b.progress || 0) + '%'}</span>` : done ? '<span class="badge ok">Siap</span>'
      : b.status === 'review' ? `<span class="badge rev">Cek ${ANIM ? 'storyboard' : 'footage'}</span>` : err ? '<span class="badge err">Gagal</span>' : '';
    return `<div class="hc has-del${S.sel === c.id && S.step === 4 ? ' sel' : ''}" data-c="${c.id}" role="button" tabindex="0"><div class="th" style="${b.thumb ? `background-image:url('${esc(b.thumb)}')` : ''}">${b.thumb ? '' : ic('film')}${badge}
        ${run ? `<span class="mini"><i style="width:${Math.max(3, b.progress || 0)}%"></i></span>` : ''}</div>
      ${run ? '' : cardDelBtn(c.id, `Hapus video ${JENIS}`)}
      <div class="bd"><b>${esc(b.title || c.title)}</b><small>${c.brand ? `<span class="sell">${c.brand.sell === 'hard' ? 'Hard' : 'Soft'} selling</span>` : ''}${DUR[c.settings.dur] || ''} · ${ratioName(c.settings.ratio)}${c.builds.length > 1 ? ` · ${c.builds.length} versi` : ''}${b.started ? ' · ' + fmtDate(b.started) : ''}</small></div></div>`;
  }).join('') : `<div class="empty">${S.items.length ? 'Tidak ada video di filter ini.' : `Belum ada video ${JENIS}.`}</div>`;
}
const openCard = h => { S.sel = h.dataset.c; S.tab = 'src'; go(4); paintList(); };
$('list').onclick = e => { const h = e.target.closest('[data-c]'); if (h && !e.target.closest('[data-card-del]')) openCard(h); };
$('list').onkeydown = e => { const h = e.target.closest('[data-c]'); if (h && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); openCard(h); } };
$('hf').onclick = e => { const b = e.target.closest('[data-hf]'); if (b) { S.hf = b.dataset.hf; paintList(); } };
onCardDelete($('list'), id => delNarasi(id));
async function delNarasi(id) {
  const c = S.items.find(x => x.id === id);
  if (!c) return;
  const ok = await bcConfirm({ title: `Hapus video ${JENIS}?`, text: `"${(lastBuild(c) || {}).title || c.title}" beserta semua versinya, data riset, dan bahan unggahan dihapus dari riwayat. Proyek yang sudah ada di Clip Studio tidak ikut terhapus.` });
  if (!ok) return;
  try {
    await api('narasi_delete', { id });
    S.items = S.items.filter(x => x.id !== id);
    if (S.sel === id) { S.sel = null; go(1); }
    paintList();
    toast(`Video ${JENIS} dihapus`);
  } catch (e) { toast(e.message); }
}

async function load() {
  clearTimeout(S.timer);
  try {
    const r = await api('narasi_list');
    // Halaman Clip animasi hanya menampilkan video animasi, halaman Clip narasi hanya video footage
    S.items = r.items.filter(x => (x.settings?.visual === 'anim') === ANIM); S.skew = Date.now() / 1000 - r.now;
    if (!S.meta) {
      S.meta = r;
      $('o-voice').insertAdjacentHTML('beforeend', r.voices.map(v => `<option value="${esc(v.k)}">${esc(v.n)}</option>`).join(''));
      $('o-music').insertAdjacentHTML('beforeend', r.music.map(m => `<option value="${esc(m.file)}">${esc(m.name)}</option>`).join(''));
      paintSet();
    }
    paintList();
    // Layar Cek footage tidak digambar ulang tiap polling (isian link / panel yang terbuka tetap)
    const lb = lastBuild(cur());
    if (S.step === 4 && !(lb?.status === 'review' && S.rvJob === lb.job)) paintProg();
  } catch (e) { $('list').innerHTML = `<div class="empty">${esc(e.message)}</div>`; }
  const busy = S.items.some(c => c.builds.some(b => RUN.includes(b.status) || (b.status === 'done' && !b.project_id)));
  S.timer = setTimeout(load, busy ? 2500 : 15000);
}
// Waktu berjalan diperbarui tiap detik tanpa menunggu polling
setInterval(() => { if (S.step === 4 && RUN.includes(lastBuild(cur())?.status)) paintProg(); }, 1000);
paintSet();
paintMode();
go(1);
load();
</script>
</body>
</html>
