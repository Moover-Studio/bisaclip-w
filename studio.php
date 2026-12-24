<?php
require __DIR__ . '/config.php';
require_local();
ensure_dirs();
$id = (string) ($_GET['id'] ?? '');
if (!valid_job_id($id)) {
    header('Location: index.php');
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
<title>Clip Studio · BisaClip</title>
<link rel="stylesheet" href="assets/app.css?v=<?= filemtime(__DIR__ . '/assets/app.css') ?>">
<link rel="stylesheet" href="assets/rpz.css?v=<?= filemtime(__DIR__ . '/assets/rpz.css') ?>">
<style>
  /* Header room: thumbnail | label + akun, judul, ringkasan; di bawahnya toolbar aksi selebar kartu */
  .head { display: grid; grid-template-columns: var(--thw, 176px) minmax(0, 1fr); grid-template-areas: "thumb main" "actions actions";
    gap: 16px 20px; align-items: center; padding: 18px 20px 14px; background: linear-gradient(120deg, rgba(0, 88, 211, .14), transparent 55%), var(--surface); }
  .h-thumb { grid-area: thumb; position: relative; aspect-ratio: 16/9; border-radius: 10px; overflow: hidden; background: var(--surface-2);
    box-shadow: inset 0 0 0 1px var(--border); }
  .h-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
  .h-main { grid-area: main; min-width: 0; display: flex; flex-direction: column; gap: 8px; }
  .h-meta { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; min-height: 24px; }
  .eyebrow { font-size: 11.5px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; }
  .head h1 { font-size: 18px; line-height: 1.38; margin: 0; overflow-wrap: anywhere;
    display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
  .head-actions { grid-area: actions; display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin: 0 -20px; padding: 12px 20px 0; border-top: 1px solid var(--border); }
  .head-actions .btn { height: 34px; padding: 0 14px; font-size: 13px; white-space: nowrap; }
  .head-actions .btn .i { width: 14px; height: 14px; }
  .head-actions .sp { flex: 1; }
  .head-actions .btn.ghost { background: none; box-shadow: none; color: var(--text-2); }
  .head-actions .btn.ghost:hover { background: var(--surface-2); color: var(--text); }
  /* Menu kecil (Drive) */
  .hmenu { position: relative; }
  .hmenu > summary { list-style: none; }
  .hmenu > summary::-webkit-details-marker { display: none; }
  .hmenu > summary .chev { width: 12px; height: 12px; margin-left: 2px; opacity: .7; transition: transform .15s; }
  .hmenu[open] > summary .chev { transform: rotate(180deg); }
  .hmenu-list { position: absolute; z-index: 30; top: calc(100% + 6px); left: 0; min-width: 280px; padding: 5px; border-radius: 12px;
    background: var(--surface-2); border: 1px solid var(--border-strong); box-shadow: 0 12px 32px rgba(0, 0, 0, .45); }
  .hmenu-list > * { display: flex; align-items: center; gap: 9px; width: 100%; padding: 8px 10px; border: 0; border-radius: 8px; background: none;
    color: var(--text); font: inherit; font-size: 13px; text-align: left; text-decoration: none; cursor: pointer; }
  .hmenu-list > *:hover { background: var(--surface-3); }
  .hmenu-list .i { width: 15px; height: 15px; color: var(--text-2); flex: none; }
  .hmenu-list small { display: block; font-size: 11.5px; color: var(--muted); }
  /* Selesaikan room: hijau bergaris supaya terlihat tapi tidak menyaingi tombol utama */
  .btn.finish { background: rgba(31, 157, 92, .1); color: #4fd28a; box-shadow: inset 0 0 0 1px rgba(79, 210, 138, .38); font-weight: 600; }
  .btn.finish:hover { background: rgba(31, 157, 92, .2); color: #6be3a0; }
  .btn.reopen { background: var(--surface-2); color: var(--text-2); box-shadow: inset 0 0 0 1px var(--border-strong); }
  .btn.reopen:hover { background: var(--surface-3); color: var(--text); }
  .stats { display: flex; gap: 6px; flex-wrap: wrap; }
  /* Bahasa judul & caption yang tampil + disalin: Indonesia / English */
  .lang-bar { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-top: 10px; font-size: 12.5px; color: var(--muted); }
  .lang-seg { display: inline-flex; gap: 2px; padding: 3px; border: 1px solid var(--border); border-radius: 10px; background: var(--surface-2); }
  .lang-seg button { height: 26px; padding: 0 11px; border: 0; border-radius: 7px; background: none; color: var(--muted); font: inherit; font-size: 12px; font-weight: 700; cursor: pointer; }
  .lang-seg button:hover { color: var(--text); }
  .lang-seg button.on { background: var(--accent); color: #fff; }
  .lang-bar .lnk { border: 0; background: none; padding: 0; color: var(--accent-fg); font: inherit; font-weight: 600; cursor: pointer; }
  .lang-bar .lnk:disabled { color: var(--muted); cursor: default; }
  .c-title .en { display: inline-block; margin-right: 5px; padding: 0 5px; border-radius: 4px; background: rgba(30, 112, 240, .2); color: var(--accent-fg);
    font-size: 10px; font-weight: 800; vertical-align: 2px; }
  .cpt { align-self: flex-start; display: inline-block; padding: 2px 8px; margin-bottom: -2px; border-radius: 999px; font-size: 10.5px; font-weight: 700;
    background: rgba(91, 79, 214, .2); color: #c9c3ff; }
  .tags-row { display: flex; flex-wrap: wrap; gap: 5px; }
  .cpt.brand { background: rgba(31, 157, 92, .2); color: #8fe0b4; cursor: help; }
  .brand-note { margin-bottom: 14px; padding: 10px 14px; border-radius: 12px; border: 1px solid rgba(242, 153, 74, .35); background: rgba(242, 153, 74, .08);
    font-size: 13px; line-height: 1.5; }
  .brand-note.ok { border-color: rgba(31, 157, 92, .35); background: rgba(31, 157, 92, .08); }
  .cp-row { display: grid; grid-template-columns: 1fr 1fr; gap: 6px; }
  @media (max-width: 1024px) {
  }
  /* Akun pemilik room (dipilih saat membuat clip, hanya ditampilkan di sini) */
  .acc-line { display: inline-flex; align-items: center; gap: 6px; max-width: 100%; padding: 2px 10px 2px 3px; border-radius: 999px;
    border: 1px solid var(--border); background: var(--surface-2); font-size: 12.5px; font-weight: 600; color: var(--text-2); text-decoration: none; }
  .acc-line:hover { color: var(--text); border-color: var(--border-strong); }
  .acc-line .av { flex: none; width: 20px; height: 20px; border-radius: 50%; display: grid; place-items: center; color: #fff; font-weight: 700; font-size: 10px; }
  .acc-line .nm { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .acc-line[hidden] { display: none; }

  /* Grid clip vertikal */
  .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 18px; margin-top: 22px; }
  .clip { overflow: hidden; display: flex; flex-direction: column; }
  .screen { position: relative; aspect-ratio: 9/16; background: #000; overflow: hidden; }
  .screen video { width: 100%; height: 100%; object-fit: cover; display: block; background: #000; }
  /* Layar penuh: tampilkan clip utuh (tidak di-crop / ngezoom) */
  .screen video:fullscreen, .rz-pv video:fullscreen { object-fit: contain; }
  .screen video:-webkit-full-screen, .rz-pv video:-webkit-full-screen { object-fit: contain; }
  .screen .bg { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; filter: blur(14px) brightness(.45); transform: scale(1.15); }
  .screen .state { position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center;
    gap: 10px; padding: 20px; text-align: center; color: #fff; font-size: 13px; }
  .screen .state .progress { width: 70%; background: rgba(255, 255, 255, .2); }
  .screen .state .big { font-size: 22px; font-weight: 700; }
  .screen .state .btn { margin-top: 4px; }
  .screen .ed { position: absolute; right: 10px; top: 10px; font-size: 10px; font-weight: 700; padding: 2px 6px; border-radius: 5px; line-height: 1.4;
    pointer-events: none; background: rgba(0, 0, 0, .6); color: rgba(255, 255, 255, .85); }
  .screen .ed.yes { background: var(--ok); color: #fff; }
  .screen .badge { position: absolute; left: 10px; top: 10px; font-size: 11.5px; font-weight: 700; color: #fff;
    background: rgba(0, 0, 0, .6); padding: 3px 8px; border-radius: 6px; pointer-events: none; }
  /* Label hasil render yang sudah di-AI upscale ke 2K */
  .screen .up { position: absolute; right: 10px; top: 33px; display: inline-flex; align-items: center; gap: 3px; font-size: 10px; font-weight: 700;
    line-height: 1.4; color: #fff; padding: 2px 6px; border-radius: 5px; background: var(--grad); box-shadow: 0 2px 8px rgba(0, 0, 0, .35); pointer-events: none; }
  .screen .up .i { width: 10px; height: 10px; stroke-width: 3; }
  .c-body { padding: 12px 14px 14px; display: flex; flex-direction: column; gap: 8px; flex: 1; min-width: 0; }
  .c-title { font-weight: 600; font-size: 14px; line-height: 1.4; display: -webkit-box; -webkit-line-clamp: 2;
    -webkit-box-orient: vertical; overflow: hidden; }
  .c-meta { font-size: 12px; color: var(--muted); }
  .c-actions { display: grid; grid-template-columns: minmax(0, 1fr); gap: 6px; margin-top: auto; padding-top: 4px; }
  /* Status upload: tombol Done upload, badge & baris tanggal di bagian "Sudah diupload" */
  .btn.done-up { background: var(--ok-soft); color: var(--ok); font-weight: 600; }
  .btn.done-up:hover { background: rgba(31, 157, 92, .28); }
  .btn.drv.ok { color: var(--ok); }
  .btn.drv.err { color: #f87171; }
  /* Jadwal posting Repliz di kartu clip */
  .rz-box { display: grid; grid-template-columns: minmax(0, 1fr); gap: 4px; min-width: 0; }
  .rz-box[hidden] { display: none; }
  .rz-row { display: flex; align-items: center; gap: 6px; min-width: 0; height: 30px; padding: 0 4px 0 9px; border-radius: 8px; background: var(--surface-2); font-size: 12px; }
  .rz-row .pfi { width: 13px; height: 13px; flex: none; color: var(--text-2); }
  .rz-acc { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-weight: 600; }
  .rz-st { flex: none; color: var(--muted); font-size: 11.5px; font-variant-numeric: tabular-nums; }
  .rz-row.scheduled .rz-st { color: #8fb8ff; }
  .rz-row.process .rz-st, .rz-row.queued .rz-st { color: #8fb8ff; }
  .rz-row.error { background: rgba(229, 72, 77, .1); box-shadow: inset 0 0 0 1px rgba(229, 72, 77, .25); }
  .rz-row.error .rz-st { color: #f87171; font-weight: 600; }
  .rz-ib { flex: none; width: 22px; height: 22px; display: grid; place-items: center; border: 0; border-radius: 6px; background: none; color: var(--muted); cursor: pointer; padding: 0; }
  .rz-ib .i { width: 13px; height: 13px; }
  .rz-ib:hover { background: var(--surface-3); color: var(--text); }
  .rz-row.error .rz-ib[data-a="rpz-retry"] { color: #f87171; }
  .rz-posted { display: flex; align-items: center; gap: 5px; min-height: 28px; padding: 0 2px; font-size: 11.5px; font-weight: 600; color: var(--ok); }
  .rz-posted > span:first-child { display: inline-flex; align-items: center; gap: 4px; margin-right: 2px; }
  .rz-posted > span:first-child .i { width: 12px; height: 12px; stroke-width: 2.5; }
  .rz-chip { width: 26px; height: 26px; display: grid; place-items: center; border-radius: 50%; background: var(--ok-soft); color: var(--ok); }
  .rz-chip .pfi { width: 13px; height: 13px; }
  a.rz-chip:hover { background: rgba(31, 157, 92, .3); }
  /* Baris alat kartu: download & Drive (ikon), salin judul & caption */
  /* Baris alat kartu: download, Drive, salin judul, salin caption — semua ikon selebar sama (keterangan di tooltip) */
  .c-tools, .ct-a, .ct-b { display: flex; gap: 6px; }
  .ct-a, .ct-b { display: contents; }
  .c-tools .btn { flex: 1 1 0; min-width: 0; width: auto; height: 32px; padding: 0; justify-content: center; }
  .c-tools .btn .i { width: 16px; height: 16px; }
  .c-tools .lb { display: none; }
  .c-tools .btn.ghost { background: var(--surface-2); }
  .c-tools .btn.ghost:hover { background: var(--surface-3); }
  .btn.ico { width: 34px; padding: 0; justify-content: center; }
  .btn.ico .i { width: 16px; height: 16px; }
  .btn.ico .pct { font-size: 10.5px; font-weight: 700; font-variant-numeric: tabular-nums; }
  /* Sedang diunggah: isi tombol terisi sesuai persen */
  .btn.drv.up { opacity: 1; color: var(--text); background: linear-gradient(90deg, rgba(91, 155, 255, .28) var(--p), transparent var(--p)), var(--surface-2); }
  .screen .upl { position: absolute; left: 10px; top: 36px; display: inline-flex; align-items: center; gap: 3px; font-size: 10.5px; font-weight: 700;
    line-height: 1.4; color: #fff; padding: 2px 7px; border-radius: 5px; background: var(--ok); pointer-events: none; }
  .screen .upl .i { width: 10px; height: 10px; stroke-width: 3; }
  .up-row { display: flex; gap: 6px; align-items: center; }
  .up-row .btn.ghost { background: var(--surface-2); flex: none; }
  .up-row .btn.ghost:hover { background: var(--surface-3); }
  .up-row input[type=date] { flex: 1; min-width: 0; font: inherit; font-size: 12px; padding: 4px 8px; border-radius: 8px;
    border: 1px solid var(--border); background: var(--surface-2); color: var(--text); color-scheme: dark; }
  .up-row input[type=date]:focus { outline: none; border-color: var(--accent); box-shadow: var(--ring); }
  .up-date { font-size: 12px; color: var(--ok); font-weight: 600; }
  .up-date .i { width: 12px; height: 12px; stroke-width: 2.5; vertical-align: -2px; }
  /* Dua bagian clip: belum & sudah diupload */
  .sec-h { display: flex; align-items: baseline; gap: 10px; margin: 0 0 12px; }
  .sec-h h2 { font-size: 15px; margin: 0; }
  .sec-h .n { font-size: 12.5px; color: var(--muted); font-variant-numeric: tabular-nums; }
  .sec-h a { margin-left: auto; font-size: 12.5px; color: var(--accent-fg); display: inline-flex; align-items: center; gap: 5px; }
  .sec-h a .i { width: 13px; height: 13px; }
  .sec-done { margin-top: 30px; padding-top: 22px; border-top: 1px solid var(--border); }
  .sec-done .clip { border-color: rgba(31, 157, 92, .35); }
  .none { grid-column: 1 / -1; padding: 22px 16px; text-align: center; font-size: 13px; color: var(--muted);
    border: 1px dashed var(--border-strong); border-radius: var(--radius); }

  /* Timeline proses vertikal: analisa -> unduh sumber -> buat clip -> siap */
  /* Proses di kiri (menempel saat scroll), daftar clip di kanan */
  .body { display: grid; grid-template-columns: 320px minmax(0, 1fr); gap: 18px; align-items: start; margin-top: 18px; }
  .side { position: sticky; top: 16px; display: flex; flex-direction: column; gap: 14px; }
  .flow { padding: 8px 20px 10px; }
  .side .cleanc { flex-direction: column; align-items: stretch; gap: 10px; margin: 0; padding: 16px; }
  .side .cleanc .cl-ic { width: 34px; height: 34px; }
  .side .cleanc .cl-btns { display: flex; flex-direction: column; gap: 6px; }
  .side .cleanc .cl-btns .btn { width: 100%; }
  .side #clean-box:empty { display: none; }
  .body .grid { margin-top: 0; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); }
  .grid-empty { grid-column: 1 / -1; display: flex; flex-direction: column; align-items: center; gap: 10px; }
  @media (max-width: 860px) {
    .body { grid-template-columns: minmax(0, 1fr); }
    .side { position: static; }
  }
  .flow-head { display: flex; align-items: center; gap: 10px; padding: 10px 0 4px; }
  .flow-head b { font-size: 14px; }
  .flow-head .grow { flex: 1; }
  .fs { position: relative; display: grid; grid-template-columns: 30px minmax(0, 1fr) auto; gap: 12px; align-items: start; padding: 14px 0; }
  .fs:not(:last-child)::before { content: ""; position: absolute; left: 14px; top: 46px; bottom: -14px; width: 2px; border-radius: 1px; background: var(--surface-3); }
  .fs.done:not(:last-child)::before { background: linear-gradient(var(--accent), rgba(30, 112, 240, .44)); }
  .fs .dot { width: 30px; height: 30px; border-radius: 50%; display: grid; place-items: center; border: 2px solid var(--surface-3);
    background: var(--surface); color: var(--muted); font-size: 12px; font-weight: 700; position: relative; }
  .fs .dot .i { width: 14px; height: 14px; }
  .fs.done .dot { background: var(--grad); border-color: transparent; color: #fff; }
  .fs.active .dot { border-color: rgba(30, 112, 240, .31); color: var(--accent-fg); }
  .fs.active .dot::after { content: ""; position: absolute; inset: -2px; border-radius: 50%; border: 2px solid transparent;
    border-top-color: var(--accent); border-right-color: var(--accent); animation: spin .9s linear infinite; }
  .fs.error .dot { border-color: rgba(255, 107, 107, .5); background: rgba(255, 107, 107, .12); color: #ff8a80; }
  .fs .txt { min-width: 0; padding-top: 4px; }
  .fs .txt b { display: block; font-size: 14px; font-weight: 600; }
  .fs.pending .txt b { color: var(--muted); font-weight: 500; }
  .fs .txt span { display: block; margin-top: 3px; font-size: 12.5px; color: var(--muted); line-height: 1.45; }
  .fs.error .txt span { color: #ff8a80; }
  .fs .progress { margin-top: 10px; height: 5px; max-width: 420px; }
  .fs .act { display: flex; gap: 6px; padding-top: 2px; }
  .fs .pct { font-size: 12.5px; font-weight: 600; color: var(--accent-fg); font-variant-numeric: tabular-nums; padding-top: 6px; }

  /* Modal tambah clip */
  .modal { position: fixed; inset: 0; z-index: 50; display: grid; place-items: center; padding: 16px;
    background: rgba(5, 6, 8, .72); backdrop-filter: blur(6px); animation: mfade .15s; }
  .modal[hidden] { display: none; }
  @keyframes mfade { from { opacity: 0; } }
  .m-card { width: 100%; max-width: 440px; max-height: calc(100vh - 32px); overflow-y: auto; padding: 22px 22px 18px; }
  .m-head { display: flex; align-items: flex-start; gap: 12px; margin-bottom: 18px; }
  .m-head h3 { margin: 0 0 3px; font-size: 17px; }
  .m-head p { margin: 0; font-size: 12.5px; color: var(--muted); line-height: 1.45; }
  .m-head .grow { flex: 1; min-width: 0; }
  .m-label { font-size: 12px; font-weight: 500; color: var(--muted); margin: 0 0 8px; }
  .m-sec { margin-top: 18px; }
  .counter { display: flex; align-items: center; gap: 12px; }
  .counter .btn { width: 32px; height: 32px; padding: 0; font-size: 16px; }
  .counter output { min-width: 34px; text-align: center; font-size: 18px; font-weight: 700; font-variant-numeric: tabular-nums; }
  .durs { display: grid; grid-template-columns: repeat(2, 1fr); gap: 6px; }
  .dur { font: inherit; text-align: left; padding: 9px 11px; border-radius: 10px; border: 1px solid var(--border); background: var(--surface-2);
    color: var(--text); cursor: pointer; transition: border-color .15s, background .15s; }
  .dur b { display: block; font-size: 13.5px; font-variant-numeric: tabular-nums; }
  .dur small { display: block; margin-top: 2px; font-size: 11px; color: var(--muted); }
  .dur:hover { border-color: var(--border-strong); }
  .dur.on { border-color: rgba(30, 112, 240, .75); background: rgba(30, 112, 240, .15); }
  .dur.on b { color: #86B6FF; }
  .m-note { margin-top: 18px; padding: 12px 14px; border-radius: 12px; font-size: 12px; line-height: 1.5; color: var(--muted);
    background: rgba(30, 112, 240, .1); border: 1px solid rgba(30, 112, 240, .28); }
  .m-foot { display: flex; justify-content: flex-end; gap: 8px; margin-top: 18px; }
  /* Tambah clip: pilihan AI / timestamp sendiri */
  #more-modal .m-card { transition: max-width .15s; }
  #more-modal .m-card.ts-mode { max-width: 600px; }
  .more-mode { display: grid; grid-template-columns: 1fr 1fr; width: 100%; margin-bottom: 18px; border-radius: 12px; }
  .more-mode button { display: inline-flex; align-items: center; justify-content: center; gap: 6px; padding: 7px 10px; border-radius: 9px; }
  .more-mode button .i { width: 14px; height: 14px; }
  /* Konsep momen di Tambah clip (sama dengan pilihan Konsep clip di beranda) */
  .concepts { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 8px; }
  .concepts button { font: inherit; display: inline-flex; flex-direction: column; align-items: flex-start; gap: 1px; padding: 7px 11px; border-radius: 12px;
    border: 1px solid var(--border); background: var(--surface-2); color: var(--text); cursor: pointer; text-align: left; transition: border-color .15s, background .15s; }
  .concepts button b { font-size: 12.5px; font-weight: 600; display: flex; align-items: center; gap: 5px; }
  .concepts button:hover { border-color: var(--border-strong); }
  .concepts button.on { border-color: rgba(30, 112, 240, .75); background: rgba(30, 112, 240, .15); }
  .concepts button.on b { color: #86B6FF; }
  .concepts button .ck { width: 14px; height: 14px; border-radius: 4px; border: 1.5px solid var(--border-strong); display: inline-grid; place-items: center; font-size: 9px; color: transparent; }
  .concepts button.on .ck { background: var(--accent); border-color: var(--accent); color: #fff; }
  .concept-note { width: 100%; }
  .ts-rows { display: grid; gap: 8px; max-height: 46vh; overflow-y: auto; }
  .ts-row { display: grid; grid-template-columns: 52px 82px 10px 82px minmax(0, 1fr) 30px; align-items: center; gap: 6px; padding: 8px 8px 8px 12px;
    border: 1px solid var(--border); border-radius: 12px; background: var(--surface-2); }
  .ts-row.bad { border-color: rgba(255, 107, 107, .45); }
  .ts-row .no { font-size: 12px; font-weight: 700; color: var(--text-2); }
  .ts-row .sep { text-align: center; color: var(--muted); }
  .ts-row .input { height: 34px; padding: 0 9px; font-size: 13px; border-radius: 8px; font-variant-numeric: tabular-nums; text-align: center; min-width: 0; }
  .ts-row .ts-note { text-align: left; }
  .ts-row .x { width: 30px; height: 30px; padding: 0; display: grid; place-items: center; }
  .ts-row .x .i { width: 14px; height: 14px; }
  .ts-row .msg { grid-column: 2 / -1; font-size: 11.5px; color: var(--muted); font-variant-numeric: tabular-nums; margin-top: -2px; }
  .ts-row .msg:empty { display: none; }
  .ts-row .msg .warn { color: #f5a623; }
  .ts-row.bad .msg { color: var(--err); }
  .ts-acts { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-top: 10px; }
  .ts-paste { margin-top: 10px; }
  .ts-paste[hidden] { display: none; }
  .ts-paste textarea { width: 100%; min-height: 96px; padding: 9px 12px; font: inherit; font-size: 13px; line-height: 1.5; resize: vertical; border-radius: 9px; }
  .ts-pacts { display: flex; justify-content: flex-end; gap: 8px; margin-top: 8px; }
  .ts-sum { margin-top: 12px; font-size: 12.5px; color: var(--text-2); font-variant-numeric: tabular-nums; }
  .lnk-btn { display: inline-flex; align-items: center; gap: 4px; font: inherit; font-size: 11.5px; font-weight: 600;
    border: 0; background: none; color: var(--accent-fg); cursor: pointer; padding: 2px 4px; border-radius: 6px; }
  .lnk-btn .i { width: 13px; height: 13px; }
  .lnk-btn:hover { background: var(--accent-soft); }
  @media (max-width: 560px) {
    .ts-row { grid-template-columns: 40px minmax(0, 1fr) 10px minmax(0, 1fr) 30px; }
    .ts-row .ts-note { grid-column: 2 / 5; grid-row: 2; }
    .ts-row .msg { grid-row: 3; grid-column: 2 / -1; }
  }
  /* Bersihkan room */
  .cleanc { display: flex; align-items: center; gap: 14px; padding: 14px 16px; margin-bottom: 16px; border-radius: 18px;
    border: 1px solid rgba(31, 157, 92, .35); background: linear-gradient(120deg, rgba(31, 157, 92, .12), transparent 60%), var(--surface); }
  .cleanc.done { border-color: var(--border); background: var(--surface); }
  .cleanc .cl-ic { flex: none; width: 40px; height: 40px; display: grid; place-items: center; border-radius: 12px; background: rgba(31, 157, 92, .18); font-size: 19px; color: #4fd28a; }
  .cleanc .cl-ic .i { width: 19px; height: 19px; }
  .cleanc .cl-tx { flex: 1; min-width: 0; }
  .cleanc .cl-tx b { display: block; font-size: 14px; }
  .cleanc .cl-tx span { display: block; margin-top: 3px; font-size: 12.5px; color: var(--muted); line-height: 1.5; }
  .cleanc .cl-tx .sz { display: inline; color: #4fd28a; font-size: inherit; }
  .clean-card { max-width: 500px; }
  .cl-list { display: flex; flex-direction: column; gap: 6px; }
  .cl-row { display: grid; grid-template-columns: 22px minmax(0, 1fr) auto; gap: 12px; align-items: center; padding: 10px 12px; border-radius: 12px; background: var(--surface-2); }
  .cl-row b { display: block; font-size: 13px; }
  .cl-row small { display: block; font-size: 11.5px; color: var(--muted); margin-top: 1px; }
  .cl-row .v { font-size: 13px; font-weight: 700; font-variant-numeric: tabular-nums; }
  .cl-row .ck { width: 20px; height: 20px; display: grid; place-items: center; border-radius: 6px; background: #1f9d5c; color: #fff; }
  .cl-row .ck .i { width: 12px; height: 12px; }
  .cl-row.zero { opacity: .5; }
  .cl-row.del .ck { background: var(--err); }
  .cl-row.keep .ck { background: var(--surface-3); color: var(--text); }
  .cleanc .cl-btns { display: flex; gap: 8px; flex-wrap: wrap; justify-content: flex-end; }
  .cleanc.slim .cl-ic { background: rgba(80, 140, 255, .16); color: #7fb0ff; }
  @media (max-width: 640px) { .cleanc { flex-wrap: wrap; } .cleanc .cl-btns { width: 100%; } .cleanc .cl-btns .btn { flex: 1; } }
  .cl-row.opt { cursor: pointer; border: 1px dashed var(--border-strong); background: none; }
  .cl-row.opt input { position: absolute; opacity: 0; pointer-events: none; }
  .cl-row.opt .ck { background: var(--surface-3); color: transparent; }
  .cl-row.opt:has(input:checked) { border-style: solid; border-color: rgba(229, 72, 77, .5); background: rgba(229, 72, 77, .07); }
  .cl-row.opt:has(input:checked) .ck { background: var(--err); color: #fff; }
  .cl-total { display: flex; justify-content: space-between; align-items: center; margin-top: 14px; padding: 12px 14px; border-radius: 12px;
    background: rgba(31, 157, 92, .1); font-size: 13px; }
  .cl-total b { font-size: 18px; color: #4fd28a; font-variant-numeric: tabular-nums; }
  .state.gone span { font-size: 12px; line-height: 1.45; }
  /* Riwayat render semua clip (tombol di pojok kanan topbar) */
  .hist-open { margin-left: auto; }
  .hist-open .cnt { min-width: 20px; height: 20px; padding: 0 6px; border-radius: 10px; background: var(--surface-3); font-size: 11px; font-weight: 700;
    display: inline-grid; place-items: center; font-variant-numeric: tabular-nums; }
  .h-card { max-width: 680px; }
  /* Filter: semua clip / hanya yang dirender lebih dari sekali */
  .h-tabs { display: flex; gap: 4px; padding: 4px; margin: -6px 0 14px; border: 1px solid var(--border); border-radius: 14px; background: var(--surface-2); }
  .h-tabs button { flex: 1; height: 34px; border: 0; border-radius: 10px; background: none; color: var(--muted); font: inherit; font-size: 13px; font-weight: 600; cursor: pointer;
    display: inline-flex; align-items: center; justify-content: center; gap: 6px; }
  .h-tabs button:hover { color: var(--text); }
  .h-tabs button.on { background: var(--surface-3); color: #fff; box-shadow: inset 0 0 0 1px var(--border-strong); }
  .h-tabs .i { width: 14px; height: 14px; }
  .h-act .h-sp { width: 35px; flex: none; }
  .h-tabs .n { min-width: 20px; height: 18px; padding: 0 6px; border-radius: 9px; background: rgba(255, 255, 255, .08); font-size: 11px; display: inline-grid; place-items: center; }
  .h-player { margin: -4px 0 14px; border-radius: 16px; overflow: hidden; background: #000; }
  .h-player video { display: block; width: 100%; max-height: 50vh; background: #000; }
  .h-list { display: flex; flex-direction: column; gap: 10px; }
  /* Satu kartu per clip */
  .h-clip { border: 1px solid var(--border); border-radius: 18px; background: var(--surface-2); overflow: hidden; }
  .h-clip.multi { border-color: rgba(91, 155, 255, .28); background: linear-gradient(180deg, rgba(30, 112, 240, .07), transparent 60px), var(--surface-2); }
  .h-head { display: flex; align-items: center; gap: 12px; padding: 12px 14px; }
  .h-head img { flex: none; width: 34px; aspect-ratio: 9 / 16; object-fit: cover; border-radius: 7px; background: var(--surface-3); }
  .h-head .tx { flex: 1; min-width: 0; }
  .h-head .tt { font-size: 13.5px; font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .h-head .tt .no { color: var(--muted); margin-right: 6px; }
  .h-head .sub { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; margin-top: 4px; font-size: 11.5px; color: var(--muted); font-variant-numeric: tabular-nums; }
  .h-ver { display: inline-flex; align-items: center; gap: 4px; padding: 2px 9px; border-radius: 999px; font-size: 11px; font-weight: 700;
    background: rgba(30, 112, 240, .18); color: var(--accent-fg); }
  .h-ver .i { width: 11px; height: 11px; }
  .tag { display: inline-flex; align-items: center; gap: 4px; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 600;
    background: var(--surface-3); color: var(--text-2); }
  .tag .i { width: 11px; height: 11px; }
  .tag.mu { background: rgba(91, 79, 214, .22); color: #c9c3ff; }
  .tag.new { background: var(--accent); color: #fff; }
  .tag.diff { background: rgba(245, 166, 35, .14); color: #f5c06b; }
  .h-act { flex: none; display: flex; gap: 4px; align-items: center; }
  /* Versi render: garis waktu vertikal, terbaru di atas */
  .h-vers { padding: 2px 14px 12px 14px; }
  .h-v { position: relative; display: flex; align-items: center; gap: 12px; padding: 9px 10px 9px 30px; border-radius: 12px; }
  .h-v::before { content: ""; position: absolute; left: 13px; top: 0; bottom: 0; width: 2px; background: var(--border-strong); }
  .h-v:first-child::before { top: 50%; }
  .h-v:last-child::before { bottom: 50%; }
  .h-v::after { content: ""; position: absolute; left: 8px; top: 50%; width: 12px; height: 12px; margin-top: -6px; border-radius: 50%;
    background: var(--surface-2); border: 2px solid var(--border-strong); }
  .h-v.cur::after { background: var(--accent); border-color: var(--accent); box-shadow: 0 0 0 4px rgba(30, 112, 240, .2); }
  .h-v:hover { background: rgba(255, 255, 255, .03); }
  .h-v.on { background: var(--accent-soft); }
  .h-v .tx { flex: 1; min-width: 0; }
  .h-v .t1 { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; font-size: 12.5px; font-weight: 700; }
  .h-v .t2 { margin-top: 2px; font-size: 11.5px; color: var(--muted); font-variant-numeric: tabular-nums; }
  .h-v.old .t1 { color: var(--text-2); }
  .h-empty { padding: 22px; text-align: center; font-size: 13px; color: var(--muted); }

  @media (max-width: 560px) {
    .body .grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
    .head-actions { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
    .head-actions .btn.primary { grid-column: 1 / -1; order: -1; height: 40px; }
    .head-actions .btn { width: 100%; justify-content: center; padding: 0 10px; }
    .head-actions .btn.finish, .head-actions .btn.reopen { grid-column: 1 / -1; }
    .c-body { padding: 10px; }
    .c-title { font-size: 13px; }
    .c-meta { font-size: 11px; }
    .head { grid-template-columns: minmax(0, 1fr); grid-template-areas: "thumb" "main" "actions"; padding: 14px; gap: 14px; }
    .head-actions { margin: 0 -14px; padding: 12px 14px 0; }
    .head-actions .sp { display: none; }
    .grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
  }
  /* Dialog Kirim ke Unggahin */
  .ugh-body { display: flex; flex-direction: column; gap: 14px; margin-top: 16px; }
  .ugh-accs { display: flex; flex-direction: column; gap: 6px; font-size: 13px; color: var(--muted); }
  .ugh-accs b, .ugh-sent b, .ugh-l { font-size: 12px; font-weight: 700; color: var(--text-2); }
  .ugh-acc { display: flex; align-items: center; gap: 10px; padding: 8px 10px; border-radius: 12px; background: var(--surface-2); color: var(--text); cursor: pointer; }
  .ugh-acc.off { opacity: .55; cursor: not-allowed; }
  .ugh-acc img { width: 28px; height: 28px; border-radius: 50%; object-fit: cover; }
  .ugh-l { display: flex; flex-direction: column; gap: 6px; }
  .ugh-l textarea { resize: vertical; font-size: 13px; line-height: 1.5; }
  .ugh-sent { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; padding: 10px 12px; border-radius: 12px; background: rgba(34, 197, 94, .1); }
  .ugh-sent b { width: 100%; }
</style>
</head>
<body>
<div class="wrap" style="max-width:1280px">
  <header class="topbar">
    <a class="back" href="index.php" title="Kembali ke Beranda" aria-label="Kembali ke Beranda"><?= icon('arrow-left') ?></a>
    <a class="brand" href="index.php"><img src="assets/logo-96.png" alt=""><span><b>Bisa</b>Clip</span></a>
    <button class="btn sm ghost hist-open" id="hist-open" hidden title="Semua hasil render di proyek ini"><?= icon('film') ?> Riwayat render <span class="cnt" id="hist-cnt"></span></button>
  </header>
  <div id="app"><div class="empty"><span class="spin"></span></div></div>
</div>

<div class="modal" id="more-modal" hidden>
  <div class="card m-card" role="dialog" aria-modal="true" aria-labelledby="more-title">
    <div class="m-head">
      <div class="grow"><h3 id="more-title">Tambah clip</h3><p id="more-sub"></p></div>
      <button class="btn sm ghost" id="more-close" title="Tutup (Esc)"><?= icon('x') ?></button>
    </div>
    <div class="seg more-mode" id="more-mode" role="tablist">
      <button type="button" data-mm="ai" role="tab"><?= icon('sparkles') ?> AI cari momen</button>
      <button type="button" data-mm="ts" role="tab"><?= icon('scissors') ?> Timestamp sendiri</button>
    </div>
    <div id="more-ai">
    <div class="m-label">Jumlah clip tambahan</div>
    <div class="counter">
      <button class="btn" id="more-dec" aria-label="Kurangi">−</button>
      <output id="more-cnt">3</output>
      <button class="btn" id="more-inc" aria-label="Tambah">+</button>
      <span class="muted small">maks. 10 per proses</span>
    </div>
    <div class="m-sec">
      <div class="m-label">Durasi tiap clip</div>
      <div class="durs" id="more-durs"></div>
    </div>
    <div class="m-sec">
      <div class="m-label">Konsep momen <span class="muted small" id="more-concept-hint"></span></div>
      <div class="concepts" id="more-concepts"></div>
      <input class="input concept-note" id="more-note" maxlength="200" autocomplete="off" placeholder="Konteks tambahan (opsional), mis. fokus ke cerita masa kecil">
    </div>
    <div class="m-note">AI menganalisa ulang video yang sama dan hanya mengambil momen di luar clip yang sudah ada.
      Clip lama tidak berubah. Kalau momen yang layak tinggal sedikit, hasilnya bisa lebih sedikit dari jumlah yang diminta.</div>
    </div>
    <div id="more-ts" hidden>
      <div class="ts-rows" id="ts-rows"></div>
      <div class="ts-acts">
        <button type="button" class="btn sm" id="ts-add"><?= icon('plus') ?> Tambah baris</button>
        <button type="button" class="lnk-btn" id="ts-paste-open"><?= icon('paste') ?> Tempel daftar timestamp</button>
      </div>
      <div class="ts-paste" id="ts-paste-box" hidden>
        <textarea class="input" id="ts-paste" rows="4" placeholder="Satu clip per baris, mis.&#10;02:15 - 03:40 Cerita awal karier&#10;1:02:30 - 1:04:10 Tips manajemen waktu"></textarea>
        <div class="ts-pacts"><button type="button" class="btn sm ghost" id="ts-paste-x">Batal</button>
          <button type="button" class="btn sm primary" id="ts-paste-go">Masukkan ke daftar</button></div>
      </div>
      <div class="ts-sum" id="ts-sum"></div>
      <div class="m-note">Clip dipotong persis di menit yang kamu isi. AI hanya menulis judul, hook, & caption. Clip lama tidak berubah.</div>
    </div>
    <div class="m-foot">
      <button class="btn ghost" id="more-cancel">Batal</button>
      <button class="btn primary" id="more-start"><?= icon('sparkles') ?> Cari clip tambahan</button>
    </div>
  </div>
</div>

<div class="modal" id="clean-modal" hidden>
  <div class="card m-card clean-card" role="dialog" aria-modal="true" aria-labelledby="clean-title">
    <div class="m-head"><div class="grow"><h3 id="clean-title">Bersihkan room</h3>
      <p>File berat dihapus dari disk. Riwayat room tetap: daftar clip, caption, hashtag, tanggal upload, & thumbnail.</p></div></div>
    <div class="cl-list" id="clean-list"></div>
    <div class="cl-total"><span>Ruang disk yang kembali</span><b id="clean-total"></b></div>
    <div class="m-note">Clip masih bisa diedit & dirender ulang nanti. Video sumbernya akan diunduh ulang otomatis saat dibutuhkan.</div>
    <div class="m-foot"><button class="btn ghost" id="clean-cancel">Batal</button><button class="btn primary" id="clean-go">Bersihkan sekarang</button></div>
  </div>
</div>

<div class="modal" id="slim-modal" hidden>
  <div class="card m-card clean-card" role="dialog" aria-modal="true" aria-labelledby="slim-title">
    <div class="m-head"><div class="grow"><h3 id="slim-title">Hapus video sumber</h3>
      <p>Hanya video lengkap hasil unduhan yang dihapus. Bagian di sekitar tiap clip disimpan dulu dengan kualitas yang sama.</p></div></div>
    <div class="cl-list" id="slim-list"></div>
    <div class="cl-total"><span>Ruang disk yang kembali (perkiraan)</span><b id="slim-total"></b></div>
    <div class="m-note">Semua clip room ini tetap bisa diedit & dirender ulang seperti biasa, tanpa unduh ulang. Clip baru dari momen lain (Cari clip lagi) akan dipotong langsung dari YouTube.</div>
    <div class="m-foot"><button class="btn ghost" id="slim-cancel">Batal</button><button class="btn primary" id="slim-go">Hapus video sumber</button></div>
  </div>
</div>

<div class="modal" id="hist-modal" hidden>
  <div class="card m-card h-card" role="dialog" aria-modal="true" aria-labelledby="hist-title">
    <div class="m-head">
      <div class="grow"><h3 id="hist-title">Riwayat render</h3><p id="hist-sub"></p></div>
      <button class="btn sm ghost" id="hist-close" title="Tutup (Esc)"><?= icon('x') ?></button>
    </div>
    <div class="h-tabs" id="hist-tabs"></div>
    <div class="h-player" id="hist-player" hidden></div>
    <div class="h-list" id="hist-list"></div>
    <div class="m-note">Setiap render tersimpan sebagai file sendiri di folder downloads, jadi versi dengan & tanpa musik bisa diunduh terpisah.
      Riwayat menyimpan hingga 10 render lama per clip; yang lebih lama otomatis dihapus.</div>
  </div>
</div>

<script src="assets/common.js?v=<?= filemtime(__DIR__ . '/assets/common.js') ?>"></script>
<script src="assets/rpz.js?v=<?= filemtime(__DIR__ . '/assets/rpz.js') ?>"></script>
<script>
let ID = <?= json_encode($id) ?>;
const FRAMINGS = [
  ['speaker', 'Ikuti pembicara', 'Zoom otomatis ke orang yang bicara'],
  ['crop_center', 'Crop tengah', 'Potong bagian tengah video'],
  ['blur', 'Background blur', 'Video utuh, latar diblur'],
  ['gaming', 'Streaming game', 'Game 70% di atas, webcam 30% di bawah'],
];
const framingName = l => (FRAMINGS.find(f => f[0] === l) || [, l])[1];

let capLang = 'id', capBusy = false, autoEnTried = false;
let drive = {};   // status Kirim ke Drive per job render
let ugh = {};     // draft Unggahin per job render: [{post, account, name, edit, at}]
let rpz = {};     // jadwal posting Repliz per job render: [{ id, account, status, at, error, pct }]
let fitThumb = null;
let D = null, project = null, jobs = {}, edited = {}, scores = {}, renders = {}, missing = {}, cleanInfo = null, histIid = null, polling = null, moreSeen = null;

async function load() {
  clearTimeout(polling);
  try { D = await api('studio', null, '&id=' + ID); }
  catch (err) {
    $('app').innerHTML = `<div class="card empty"><b>Proyek tidak ditemukan</b>${esc(err.message)}
      <br><a href="index.php" style="color:var(--accent-fg)">Kembali ke beranda</a></div>`;
    return;
  }
  project = D.project;
  jobs = D.jobs || {};
  edited = D.edited || {};
  scores = D.scores || {};
  renders = D.renders || {};
  // Bahasa salin diingat per proyek; belum pernah dipilih = ikuti bahasa video (podcast English -> English)
  if (project) {
    const saved = store.get('cap-lang-' + project.id);
    capLang = saved === 'en' || saved === 'id' ? saved : (D.video_lang === 'en' ? 'en' : 'id');
    // English dipilih tapi versi English belum ada (mis. room dianalisa sebelum fitur bahasa): buat otomatis sekali
    if (capLang === 'en' && !roomEnglish() && project.items.some(it => !it.en) && !capBusy && !autoEnTried) {
      autoEnTried = true;
      setTimeout(makeEnglish, 0);
    }
  }
  missing = D.missing || {};
  drive = D.drive || {};
  ugh = D.unggahin || {};
  rpz = D.repliz || {};
  clearTimeout(window.__rpzT);
  window.__rpzT = setTimeout(pollRpz, 15000);
  // Selama ada clip yang sedang diunggah ke Drive: progres tombol diperbarui berkala
  clearTimeout(window.__driveT);
  window.__driveT = setTimeout(pollDrive, 4000);
  paintHistBtn();
  if (!$('hist-modal').hidden) renderHistory();
  // Proyek sudah dibuat dari analisa: pakai id proyek di URL supaya tautan editor & beranda konsisten
  if (project && ID !== project.id) { ID = project.id; history.replaceState(null, '', 'studio?id=' + ID); }
  // Dari room akun: ?jadwal=<iid>&acc=<akun> → langsung buka Jadwalkan clip itu dengan akun itu terpilih (sekali)
  const QP = new URLSearchParams(location.search);
  if (project && QP.get('jadwal') && !window.__jadwalDone) {
    window.__jadwalDone = true;
    const it = project.items.find(x => x.iid === QP.get('jadwal'));
    history.replaceState(null, '', 'studio?id=' + project.id);
    if (it && jobs[it.job_id]?.status === 'done') { rpzPrefer = QP.get('acc'); setTimeout(() => openRpzStudio(it), 300); }
  }
  // Job tambah clip baru selesai sejak dilihat terakhir: beri tahu hasilnya
  const M = D.more;
  if (M && moreSeen && moreSeen.id === M.id && ACTIVE.includes(moreSeen.status) && M.status === 'done') {
    toast(M.clip_count ? `${M.clip_count} clip baru ditambahkan` : 'AI tidak menemukan momen baru yang layak');
  }
  moreSeen = M ? { id: M.id, status: M.status } : null;
  render();
  const st = steps();
  if (st.some(s => s.state === 'active') || (D.analysis?.status === 'done' && !project && D.analysis.clip_count)) polling = setTimeout(load, 2000);
}

function itemState(it) {
  return jobs[it.job_id] || { status: 'error', error: 'Data render hilang.' };
}

/* ---------- Langkah proses ---------- */

function steps() {
  const A = D.analysis, S = D.source;
  const out = [];
  // 1. Analisa AI
  if (A?.campaign_id) {
    // Room campaign: footage diunggah sendiri lalu disusun AI di halaman campaign
    out.push({ key: 'analyze', title: 'Footage disusun AI', state: 'done', sub: 'Adegan dipilih & diurutkan sesuai angle campaign' });
  } else if (!A || A.status === 'done') {
    const none = A && !A.clip_count;
    out.push({ key: 'analyze', title: 'Menganalisa video dengan AI', state: none ? 'error' : 'done',
      sub: none ? 'AI tidak menemukan momen yang cocok untuk dijadikan clip.' : `${project?.items.length || A?.clip_count || 0} momen terbaik ditemukan` });
  } else if (ACTIVE.includes(A.status)) {
    const cfg = A.clip_min ? ` · mencari hingga ${A.max_clips || '?'} clip ${A.clip_min}–${A.clip_max} dtk` : '';
    out.push({ key: 'analyze', title: 'Menganalisa video dengan AI', state: 'active', sub: (A.stage || 'Menunggu…') + cfg, progress: A.progress || 0,
      act: `<button class="btn sm ghost" data-a="cancel">${ic('ban')} Batalkan</button>` });
  } else {
    out.push({ key: 'analyze', title: 'Menganalisa video dengan AI', state: 'error',
      sub: A.status === 'cancelled' ? 'Analisa dibatalkan.' : (A.error || 'Analisa gagal.'),
      act: `<button class="btn sm" data-a="retry-analyze">${ic('refresh')} Coba lagi</button>` });
  }
  // 1b. Tambah clip (job analyze_more terakhir)
  const M = D.more;
  if (M && ACTIVE.includes(M.status)) {
    out.push({ key: 'more', title: M.manual_clips?.length ? 'Membuat clip dari timestamp' : 'Mencari clip tambahan', state: 'active', progress: M.progress || 0,
      sub: M.manual_clips?.length ? `${M.stage || 'Menunggu…'} · ${M.manual_clips.length} clip` : `${M.stage || 'Menunggu…'} · hingga ${M.max_clips} clip ${M.clip_min}–${M.clip_max} dtk`,
      act: `<button class="btn sm ghost" data-a="more-cancel">${ic('ban')} Batalkan</button>` });
  } else if (M && M.status === 'done') {
    out.push({ key: 'more', title: M.manual_clips?.length ? 'Membuat clip dari timestamp' : 'Mencari clip tambahan', state: 'done',
      sub: M.clip_count ? `${M.clip_count} clip baru ditambahkan${M.manual_clips?.length ? ' dari timestamp' : ''}` : 'AI tidak menemukan momen baru yang layak. Coba durasi lain.' });
  } else if (M) {
    out.push({ key: 'more', title: 'Mencari clip tambahan', state: 'error',
      sub: M.status === 'cancelled' ? 'Dibatalkan.' : (M.error || 'Gagal mencari clip tambahan.'),
      act: `<button class="btn sm" data-a="more-open">${ic('refresh')} Coba lagi</button>` });
  }
  // 2. Unduh video sumber (berjalan bersamaan dengan analisa)
  const renderDone = project && project.items.every(it => itemState(it).status === 'done');
  if (S?.status === 'done' || (!S && renderDone)) {
    out.push({ key: 'source', title: A?.campaign_id ? 'Merakit footage' : 'Mengunduh video sumber', state: 'done', sub: A?.campaign_id && !project?.cleaned && !project?.slim
      ? 'Potongan footage dirakit jadi satu video' + (S?.size ? ' · ' + fmtSize(S.size) : '') : project?.cleaned
      ? 'Sudah dihapus saat room dibersihkan · diunduh ulang otomatis kalau clip diedit lagi'
      : project?.slim ? `Video lengkap sudah dihapus · potongan di sekitar clip (${fmtSize(project.slim.kept)}) tetap dipakai untuk edit & render`
      : 'Video kualitas terbaik siap dipotong' + (S?.size ? ' · ' + fmtSize(S.size) : '') });
  } else if (S && ACTIVE.includes(S.status)) {
    out.push({ key: 'source', title: 'Mengunduh video sumber', state: 'active', sub: [S.stage, S.speed, S.eta ? 'sisa ' + S.eta : ''].filter(Boolean).join(' · '), progress: S.progress || 0 });
  } else if (S) {
    out.push({ key: 'source', title: 'Mengunduh video sumber', state: 'error', sub: S.error || 'Unduhan gagal.',
      act: `<button class="btn sm" data-a="retry-source">${ic('refresh')} Coba lagi</button>` });
  } else {
    out.push({ key: 'source', title: 'Mengunduh video sumber', state: 'pending', sub: 'Menunggu…' });
  }
  // 3. Membuat clip
  if (!project) {
    out.push({ key: 'clip', title: 'Memotong & merender clip', state: 'pending', sub: 'Dimulai otomatis setelah analisa selesai.' });
  } else {
    const st = project.items.map(itemState), n = st.length;
    const done = st.filter(s => s.status === 'done').length;
    const failed = st.filter(s => s.status === 'error' || s.status === 'cancelled').length;
    const run = st.find(s => ACTIVE.includes(s.status) && s.stage !== 'Menunggu giliran render…' && s.status !== 'queued');
    const pct = st.reduce((a, s) => a + (s.status === 'done' ? 100 : ACTIVE.includes(s.status) ? (s.progress || 0) : 0), 0) / n;
    if (done + failed < n) {
      out.push({ key: 'clip', title: 'Memotong & merender clip', state: 'active', progress: pct,
        sub: `${done} dari ${n} clip selesai${failed ? ` · ${failed} gagal` : ''}${run ? ' · ' + run.stage : ''}` });
    } else if (!done) {
      out.push({ key: 'clip', title: 'Memotong & merender clip', state: 'error', sub: 'Semua clip gagal dirender. Coba render ulang dari kartu clip di bawah.' });
    } else {
      out.push({ key: 'clip', title: 'Memotong & merender clip', state: 'done', sub: `${done} clip selesai dirender${failed ? ` · ${failed} gagal` : ''}` });
    }
  }
  // 4. Siap
  const ready = out.find(s => s.key === 'clip').state === 'done';
  out.push({ key: 'ready', title: 'Siap diedit & diunduh', state: ready ? 'done' : 'pending',
    sub: ready ? 'Edit subtitle, hook, dan framing di editor, atau langsung download clip-nya.' : 'Clip bisa dibuka di editor begitu selesai dibuat.' });
  return out;
}

function flowHtml() {
  const st = steps();
  const doneN = st.filter(s => s.state === 'done').length;
  return `<div class="flow-head"><b>Proses</b><span class="grow"></span><span class="muted small">${doneN} dari ${st.length} langkah</span></div>
    ${st.map((s, i) => `<div class="fs ${s.state}">
      <span class="dot">${s.state === 'done' ? ic('check') : s.state === 'error' ? '!' : i + 1}</span>
      <div class="txt"><b>${esc(s.title)}</b><span>${esc(s.sub || '')}</span>
        ${s.state === 'active' && s.progress != null ? `<div class="progress"><i style="width:${s.progress}%"></i></div>` : ''}</div>
      ${s.act ? `<div class="act">${s.act}</div>` : s.state === 'active' && s.progress != null ? `<span class="pct">${Math.floor(s.progress)}%</span>` : '<span></span>'}
    </div>`).join('')}`;
}

/* ---------- Render halaman ---------- */

// Mode campaign brand: berapa clip terkait brand yang ditemukan AI dibanding yang diminta
function brandNoteHtml() {
  const r = D.analysis?.brand_result;
  if (!r || !project) return '';
  const n = project.items.filter(it => it.brand_fit).length;
  if (!r.found) return `<div class="brand-note"><b>Tidak ada momen terkait ${esc(r.name)}.</b> Video ini tidak membahas brand atau topik terkaitnya, jadi AI tidak memaksakan clip brand. Coba video lain atau tambahkan topik terkait.</div>`;
  if (n < r.want) return `<div class="brand-note"><b>Hanya ${n} clip terkait ${esc(r.name)}</b> (diminta ${r.want}). AI tidak menemukan momen lain yang cukup nyambung.</div>`;
  return `<div class="brand-note ok"><b>${n} clip terkait ${esc(r.name)}</b> ditandai badge hijau "Brand". Arahkan kursor ke badge untuk melihat alasannya.</div>`;
}

function render() {
  const v = project?.video || D.analysis || {};
  const title = v.title || D.analysis?.url || 'Video';
  document.title = title + ' · Clip Studio · BisaClip';

  // Kerangka dibuat sekali; selanjutnya hanya bagian yang berubah yang diperbarui,
  // supaya video yang sedang diputar tidak berhenti saat polling.
  if (!$('flow')) {
    $('app').innerHTML = `
      <div class="card head">
        <div class="h-thumb">${v.thumbnail ? `<img src="${esc(v.thumbnail)}" alt="" onerror="this.remove()">` : ''}</div>
        <div class="h-main">
          <div class="h-meta"><span class="eyebrow grad-text">Clip Studio</span><a class="acc-line" id="acc-line" hidden></a></div>
          <h1 title="${esc(title)}">${esc(title)}</h1>
          <div class="stats" id="stats"></div>
          <div class="lang-bar" id="lang-bar"></div>
        </div>
        <div class="head-actions" id="head-actions"></div>
      </div>
      <div class="body">
        <div class="side"><aside class="card flow" id="flow"></aside><div id="clean-box"></div></div>
        <div class="main">
          <div id="brand-box"></div>
          <div class="sec-h" id="h-pend" hidden><h2>Belum diupload</h2><span class="n" id="n-pend"></span></div>
          <div class="grid" id="grid"><div class="empty grid-empty"><span class="spin"></span>Clip akan muncul di sini setelah analisa selesai.</div></div>
          <section class="sec-done" id="sec-done" hidden>
            <div class="sec-h"><h2>Sudah diupload</h2><span class="n" id="n-done"></span>
              <a href="calendar.php">${ic('calendar')} Lihat kalender upload</a></div>
            <div class="grid" id="grid-done"></div>
          </section>
          <p class="muted small" id="foot" style="margin-top:18px" hidden>Clip dirender satu per satu supaya laptop tidak berat. File tersimpan di folder <b>downloads</b>.</p>
        </div>
      </div>`;
  }
  // Thumbnail mengisi tinggi blok info (atas–bawah) dengan rasio 16:9 tetap
  if (!fitThumb) {
    fitThumb = new ResizeObserver(([en]) => { const h = en.target.offsetHeight; document.querySelector('.head')?.style.setProperty('--thw', Math.round(Math.min(320, Math.max(140, h * 16 / 9))) + 'px'); });
    fitThumb.observe(document.querySelector('.h-main'));
  }
  setHTML($('flow'), flowHtml());
  setHTML($('brand-box'), brandNoteHtml());
  renderAccountLine();
  if (!project) { $('stats').innerHTML = ''; return; }

  const states = project.items.map(itemState);
  const done = states.filter(s => s.status === 'done').length;
  const running = states.filter(s => ACTIVE.includes(s.status)).length;
  const failed = states.filter(s => s.status === 'error' || s.status === 'cancelled').length;
  const moreBusy = D.more && ACTIVE.includes(D.more.status);
    // Room campaign (footage lokal) tidak punya link YouTube: tambah clip dibuat dari halaman campaign
  const camp = D.analysis?.campaign_id;
  // Toolbar: jadwal → Drive → tambah clip di kiri; status room & Buka editor (aksi utama) di kanan
  // Folder Drive & koneksi akun ada di Pengaturan → Google Drive; di sini cukup kirim semua clip
  const driveMenu = done ? `<button class="btn" data-a="drive-all" title="Salin semua clip yang sudah dirender ke Google Drive (bisaclip/hari-N/)">${ic('upload')} Kirim ke Drive</button>` : '';
  setHTML($('head-actions'), `${done ? `<button class="btn" data-a="rpz-all" title="Jadwalkan clip yang sudah dirender ke TikTok / Reels / Shorts lewat Repliz atau Unggahin">${ic('calendar')} Jadwalkan post</button>` : ''}
    ${driveMenu}
    ${camp ? `<a class="btn ghost" href="campaign.php?id=${camp}" title="Kembali ke campaign untuk menyusun clip lain">${ic('film')} Campaign</a>` : `<button class="btn ghost" data-a="more-open" ${moreBusy || D.analysis?.status !== 'done' ? 'disabled' : ''}
      title="AI mencari momen baru di luar clip yang sudah ada">${ic('plus')} Tambah clip</button>`}
    <span class="sp"></span>
    ${project.finished
      ? `<button class="btn reopen" data-a="finish" data-done="0" title="Kembalikan room ke daftar aktif di beranda">${ic('refresh')} Aktifkan lagi</button>`
      : `<button class="btn finish" data-a="finish" data-done="1" title="Room dianggap selesai & dipindah ke bagian Room selesai di beranda">${ic('check')} Selesaikan room</button>`}
    <a class="btn primary" href="editor.php?project=${project.id}&item=${project.items[0]?.iid || ''}">${ic('pencil')} Buka editor</a>`);
  $('foot').hidden = false;
  paintLangBar();
  setHTML($('stats'), `${project.finished ? `<span class="pill ok">${ic('check')} Room selesai · ${new Date(project.finished * 1000).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' })}</span>` : ''}
    <span class="pill">${project.items.length} clip</span>
    ${D.drive_sync && !D.drive_sync.ready && Object.keys(drive).length ? `<a class="pill warn" href="settings.php?tab=drive" title="Hubungkan Google Drive di Pengaturan">⚠ Google Drive belum terhubung · hubungkan</a>`
      : D.drive_sync?.errors && Object.values(drive).some(s => s.error) ? `<span class="pill warn" title="${esc(D.drive_sync.error || '')}">⚠ Ada clip gagal diunggah ke Drive</span>` : ''}
    ${done ? `<span class="pill ok">${done} selesai</span>` : ''}
    ${running ? `<span class="pill warn"><span class="spin" style="width:11px;height:11px"></span> ${running} diproses</span>` : ''}
    ${failed ? `<span class="pill" style="color:var(--err)">${failed} gagal</span>` : ''}
    <span class="pill">${project.items.filter(it => edited[it.iid]).length} sudah diedit</span>
    ${project.items.some(it => it.uploaded) ? `<span class="pill ok">${project.items.filter(it => it.uploaded).length} sudah diupload</span>` : ''}`);

  // Clip dibagi dua: belum & sudah diupload. Kartu yang tidak berubah dibiarkan (video yang diputar tidak berhenti);
  // kartu yang pindah bagian dibuat ulang di grid tujuannya.
  const grid = $('grid'), gridDone = $('grid-done');
  grid.querySelector('.grid-empty')?.remove();
  project.items.forEach((it, i) => {
    const key = cardKey(it), target = it.uploaded ? gridDone : grid;
    const old = $('app').querySelector(`.clip[data-iid="${it.iid}"]`);
    if (old && old.dataset.key === key && old.parentElement === target) return;
    // Kartu yang sedang diklik tidak diganti dulu (diperbarui di putaran polling berikutnya), supaya kliknya tidak hilang
    if (old && old.parentElement === target && pressedEl && old.contains(pressedEl)) return;
    const tpl = document.createElement('template');
    tpl.innerHTML = cardHtml(it, i).trim();
    if (old && old.parentElement === target) old.replaceWith(tpl.content.firstChild);
    else { old?.remove(); target.appendChild(tpl.content.firstChild); }
  });
  // Urutkan sesuai nomor clip; hanya kartu yang salah posisi yang dipindah
  for (const [g, list] of [[grid, project.items.filter(it => !it.uploaded)], [gridDone, project.items.filter(it => it.uploaded)]]) {
    list.forEach((it, k) => {
      const node = g.querySelector(`.clip[data-iid="${it.iid}"]`);
      const at = g.querySelectorAll('.clip')[k];
      if (node && at !== node) g.insertBefore(node, at);
    });
  }
  const nDone = project.items.filter(it => it.uploaded).length, nPend = project.items.length - nDone;
  $('h-pend').hidden = !nDone;
  $('n-pend').textContent = `${nPend} clip`;
  $('n-done').textContent = `${nDone} clip`;
  $('sec-done').hidden = !nDone;
  grid.querySelector('.none')?.remove();
  if (!nPend && nDone) grid.insertAdjacentHTML('beforeend', '<div class="none">Semua clip sudah diupload 🎉</div>');
  paintCleanBox(!nPend && nDone > 0);
}

/* ---------- Bahasa judul & caption (Indonesia / English) ---------- */
// Teks yang tampil & disalin untuk satu clip sesuai bahasa terpilih (English kalau versinya sudah dibuat)
const tx = it => capLang === 'en' && it.en ? it.en : it;
const roomEnglish = () => D?.analysis?.out_lang_used === 'en';
function paintLangBar() {
  const bar = $('lang-bar');
  if (!bar || !project) return;
  // Room yang dianalisa dalam English: judul & caption aslinya sudah English
  if (roomEnglish()) { setHTML(bar, '<span class="pill">🇬🇧 Judul & caption dalam English</span>'); return; }
  const missingEn = project.items.filter(it => !it.en).length;
  setHTML(bar, `<span>Judul & caption:</span>
    <span class="lang-seg"><button type="button" class="${capLang === 'id' ? 'on' : ''}" data-a="cap-lang" data-v="id">Indonesia</button>
      <button type="button" class="${capLang === 'en' ? 'on' : ''}" data-a="cap-lang" data-v="en">English</button></span>
    ${capBusy ? '<span><span class="spin" style="width:11px;height:11px"></span> AI sedang menulis versi English…</span>'
      : capLang === 'en' ? (missingEn ? `<button class="lnk" data-a="cap-gen">Buat versi English untuk ${missingEn} clip</button>`
        : '<button class="lnk" data-a="cap-gen" title="Tulis ulang semua judul & caption English">Buat ulang</button>') : ''}`);
}
function setCapLang(l) {
  capLang = l === 'en' ? 'en' : 'id';
  store.set('cap-lang-' + project.id, capLang);
  render();
  // Pertama kali pilih English: langsung buat versi English-nya
  if (capLang === 'en' && project.items.some(it => !it.en) && !capBusy) makeEnglish();
}
async function makeEnglish() {
  if (capBusy) return;
  capBusy = true;
  paintLangBar();
  try {
    const d = await api('captions_en', { id: project.id });
    const by = Object.fromEntries(d.items.map(x => [x.iid, x.en]));
    project.items.forEach(it => { if (by[it.iid]) it.en = by[it.iid]; });
    toast(`Versi English dibuat untuk ${d.count} clip`);
  } catch (err) { toast(err.message); }
  capBusy = false;
  render();
}

/* ---------- Bersihkan room (semua clip sudah diupload) ---------- */
const CLEAN_PARTS = [
  ['source', 'Video sumber', 'Video lengkap yang diunduh untuk dipotong'],
  ['proxy', 'Video preview editor', 'Salinan ringan untuk editor'],
  ['preview', 'Cuplikan preview analisa', 'Potongan preview saat memilih momen'],
  ['old', 'Versi render lama', 'Render sebelumnya di riwayat render'],
];
async function paintCleanBox(allUp) {
  const box = $('clean-box');
  const c = project.cleaned;
  if (c) {
    setHTML(box, `<div class="cleanc done"><span class="cl-ic">${ic('check')}</span>
      <div class="cl-tx"><b>Room sudah dibersihkan · hemat ${fmtSize(c.freed) || '0 MB'}</b>
        <span>${new Date(c.at * 1000).toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' })} · judul, caption, tanggal upload, & thumbnail tetap tersimpan.
          ${c.clips ? 'File clip final juga sudah dihapus.' : 'File clip final masih ada di folder downloads.'} Edit lagi tetap bisa: video sumber diunduh ulang otomatis.</span></div></div>`);
    return;
  }
  if (!cleanInfo) {
    if (allUp) setHTML(box, '<div class="cleanc"><span class="spin"></span><div class="cl-tx"><span>Menghitung ukuran file room…</span></div></div>');
    try { cleanInfo = await api('room_cleanup_info', null, '&id=' + project.id); } catch { setHTML(box, ''); return; }
  }
  const z = cleanInfo.sizes, heavy = CLEAN_PARTS.reduce((a, [k]) => a + z[k].bytes, 0);
  const so = cleanInfo.source_only || {}, slim = cleanInfo.slim, save = Math.max(0, (so.bytes || 0) - (so.keep || 0));
  const slimBtn = so.bytes ? '<button class="btn" data-a="slim-open">Hapus video sumber saja</button>' : '';
  if (allUp) {
    setHTML(box, `<div class="cleanc"><span class="cl-ic">🧹</span>
      <div class="cl-tx"><b>Semua clip sudah diupload. Bersihkan room ini?</b>
        <span>Hapus video sumber & file berat lainnya untuk menghemat <b class="sz">${fmtSize(heavy) || '0 MB'}</b>. Daftar clip, caption, tanggal upload, & thumbnail tetap tersimpan sebagai riwayat.
        ${so.bytes ? `Atau hapus video sumbernya saja (±${fmtSize(save)}) supaya clip tetap bisa diedit.` : ''}</span></div>
      <div class="cl-btns">${slimBtn}<button class="btn primary" data-a="clean-open" ${heavy || z.clips.bytes ? '' : 'disabled'}>Bersihkan room</button></div></div>`);
  } else if (so.bytes && save > 50 * 1048576) {
    setHTML(box, `<div class="cleanc slim"><span class="cl-ic">${ic('download')}</span>
      <div class="cl-tx"><b>Hemat <span class="sz">±${fmtSize(save)}</span>: hapus video sumber</b>
        <span>Clip tetap bisa diedit & dirender.</span></div>
      <div class="cl-btns">${slimBtn}</div></div>`);
  } else if (slim && !so.bytes) {
    setHTML(box, `<div class="cleanc done slim"><span class="cl-ic">${ic('check')}</span>
      <div class="cl-tx"><b>Video sumber sudah dihapus · hemat ${fmtSize(slim.freed - slim.kept)}</b>
        <span>Potongan sumber di sekitar ${slim.parts} bagian clip (${fmtSize(slim.kept)}) tetap disimpan, jadi edit & render tetap berjalan.</span></div></div>`);
  } else setHTML(box, '');
}
function openSlim() {
  const so = cleanInfo.source_only;
  $('slim-list').innerHTML = `<div class="cl-row del"><span class="ck">${ic('trash')}</span><div><b>Video sumber lengkap</b><small>Dihapus</small></div><span class="v">${fmtSize(so.bytes)}</span></div>
    <div class="cl-row"><span class="ck">${ic('check')}</span><div><b>Potongan di sekitar tiap clip</b><small>Disimpan · kualitas sama (1080p), tanpa encode ulang</small></div><span class="v">±${fmtSize(so.keep) || '—'}</span></div>
    <div class="cl-row keep"><span class="ck">${ic('check')}</span><div><b>Preview editor, hasil render, & file clip</b><small>Tidak disentuh</small></div><span class="v">—</span></div>`;
  $('slim-total').textContent = '±' + (fmtSize(Math.max(0, so.bytes - so.keep)) || '0 MB');
  $('slim-modal').hidden = false;
}
$('slim-modal').addEventListener('click', async e => {
  if (e.target === $('slim-modal') || e.target.closest('#slim-cancel')) return ($('slim-modal').hidden = true);
  if (!e.target.closest('#slim-go')) return;
  const b = $('slim-go');
  b.disabled = true;
  b.innerHTML = '<span class="spin"></span> Menyimpan potongan…';
  try {
    const d = await api('room_slim', { id: project.id });
    $('slim-modal').hidden = true;
    toast(`Video sumber dihapus · ${fmtSize(d.slim.freed - d.slim.kept) || '0 MB'} ruang disk kembali`);
    cleanInfo = null;
    load();
  } catch (err) { toast(err.message); }
  b.disabled = false;
  b.textContent = 'Hapus video sumber';
});
document.addEventListener('keydown', e => { if (e.key === 'Escape' && !$('slim-modal').hidden) $('slim-modal').hidden = true; });
function openClean() {
  const z = cleanInfo.sizes;
  $('clean-list').innerHTML = CLEAN_PARTS.map(([k, n, d]) => `<div class="cl-row${z[k].bytes ? '' : ' zero'}"><span class="ck">${ic('check')}</span>
      <div><b>${n}</b><small>${d}</small></div><span class="v">${z[k].bytes ? fmtSize(z[k].bytes) : '—'}</span></div>`).join('')
    + `<label class="cl-row opt"><input type="checkbox" id="clean-clips"><span class="ck">${ic('check')}</span>
      <div><b>File clip final (${z.clips.count})</b><small>Hapus juga kalau clip sudah aman tersimpan di tempat lain</small></div><span class="v">${fmtSize(z.clips.bytes) || '—'}</span></label>`;
  paintCleanTotal();
  $('clean-modal').hidden = false;
}
function paintCleanTotal() {
  const z = cleanInfo.sizes;
  const total = CLEAN_PARTS.reduce((a, [k]) => a + z[k].bytes, 0) + ($('clean-clips').checked ? z.clips.bytes : 0);
  $('clean-total').textContent = fmtSize(total) || '0 MB';
}
$('clean-modal').addEventListener('change', e => { if (e.target.id === 'clean-clips') paintCleanTotal(); });
$('clean-modal').addEventListener('click', async e => {
  if (e.target === $('clean-modal') || e.target.closest('#clean-cancel')) return ($('clean-modal').hidden = true);
  if (!e.target.closest('#clean-go')) return;
  const b = $('clean-go');
  b.disabled = true;
  b.innerHTML = '<span class="spin"></span> Membersihkan…';
  try {
    const d = await api('room_cleanup', { id: project.id, clips: $('clean-clips').checked });
    $('clean-modal').hidden = true;
    toast(`Room dibersihkan · ${fmtSize(d.freed) || '0 MB'} ruang disk kembali`);
    cleanInfo = null;
    load();
  } catch (err) { toast(err.message); }
  b.disabled = false;
  b.innerHTML = 'Bersihkan sekarang';
});
document.addEventListener('keydown', e => { if (e.key === 'Escape' && !$('clean-modal').hidden) $('clean-modal').hidden = true; });
const cardKey = it => {
  const j = itemState(it);
  return [it.job_id, capLang, it.en ? it.en.title : '', missing[it.iid] ? 1 : 0, edited[it.iid] ? 1 : 0, it.uploaded || '', j.status, ACTIVE.includes(j.status) ? Math.floor((j.progress || 0) / 5) + j.stage : ''].join('|');
};

// Tanggal lokal user (YYYY-MM-DD) & labelnya, mis. "Sen, 2 Nov 2026"
const todayStr = () => { const d = new Date(); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };
const dateLabel = s => { const [y, m, d] = s.split('-').map(Number);
  return new Date(y, m - 1, d).toLocaleDateString('id-ID', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' }); };

// Render selesai lewat jalur AI upscale 2K (dicatat di keterangan hasil render)
const upscaled = j => j.status === 'done' && /AI upscale 2K/.test(j.note || '');

// Tombol Kirim ke Drive per clip: status antrian unggah (drive_lib.php drive_status_by_job)
// Ikon awan Drive; tanda di dalamnya mengikuti status (unggah / sudah / gagal)
const cloudIc = mark => `<svg class="i" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 19a4.5 4.5 0 0 1-.6-8.96A6 6 0 0 1 17.9 9.6 4.5 4.5 0 0 1 17 19z"/>${
  { up: '<path d="M12 16v-5m-2.2 2.2L12 11l2.2 2.2"/>', ok: '<path d="m9.4 14.2 1.9 1.9 3.4-3.6"/>', err: '<path d="M12 11.2v2.6m0 2.2v.01"/>' }[mark] || ''}</svg>`;
// Tombol Drive per clip (ikon saja; keterangan di tooltip): status antrian unggah (drive_lib.php drive_status_by_job)
function driveBtn(it, j) {
  const s = drive[j.id], ready = D.drive_sync?.ready, at = `data-drv="${j.id}"`;
  if (s?.pending) return !ready
    ? `<a class="btn sm ghost ico drv err" ${at} href="settings.php?tab=drive" title="Menunggu: hubungkan Google Drive dulu di Pengaturan → Google Drive">${cloudIc('err')}</a>`
    : s.pct != null
      ? `<button class="btn sm ghost ico drv up" ${at} disabled title="Mengunggah ke Google Drive · ${s.pct}%" style="--p:${s.pct}%"><span class="pct">${s.pct}%</span></button>`
      : `<button class="btn sm ghost ico drv" ${at} disabled title="Antri diunggah ke Google Drive"><span class="spin" style="width:12px;height:12px"></span></button>`;
  if (s?.error) return `<button class="btn sm ghost ico drv err" ${at} data-a="drive" data-iid="${it.iid}" data-again="1" title="Gagal ke Drive: ${esc(s.error)} · klik untuk coba lagi">${cloudIc('err')}</button>`;
  if (s?.uploaded) return `<button class="btn sm ghost ico drv ok" ${at} data-a="drive" data-iid="${it.iid}" data-again="1" title="Sudah di Google Drive: ${esc(s.dest)} · klik untuk unggah ulang">${cloudIc('ok')}</button>`;
  return `<button class="btn sm ghost ico drv" ${at} data-a="drive" data-iid="${it.iid}" title="Kirim clip ini ke Google Drive (bisaclip/hari-N/)">${cloudIc('up')}</button>`;
}
// Selama ada clip di antrian Drive: perbarui tombol Drive tiap 4 detik tanpa memuat ulang kartu (video tidak terganggu)
/* ---------- Kirim ke Unggahin (draft TikTok) ---------- */
// Tombol per clip (hanya kalau API key Unggahin terpasang). Lewat API posting selalu jadi draft: pengaturan TikTok & jadwal
// dipilih di Unggahin lewat tautan edit draft.
const ughIc = `<svg class="i" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 3 10.5 13.5"/><path d="M21 3 14.5 21l-4-7.5L3 9.5z"/></svg>`;
function ughBtn(it, j) {
  if (!D.unggahin_key) return '';
  const s = ugh[j.id] || [];
  return `<button class="btn sm ghost ico${s.length ? ' ok' : ''}" data-a="ugh" data-iid="${it.iid}" data-ugh="${j.id}" title="${s.length
    ? `Sudah jadi draft di Unggahin (${esc(s.map(x => x.name).join(', '))}) · klik untuk buka draft atau kirim ulang` : 'Kirim clip ini ke Unggahin sebagai draft TikTok'}">${ughIc}</button>`;
}
let ughInfo = null;
async function openUgh(it) {
  const j = jobs[it.job_id];
  const m = document.createElement('div');
  m.className = 'np-modal';
  const close = () => { m.classList.remove('show'); setTimeout(() => m.remove(), 200); };
  const sent = () => (ugh[j.id] || []).filter(x => x.edit);
  const draftList = () => sent().length ? `<div class="ugh-sent"><b>Draft di Unggahin</b>${sent().map(x => `<a class="btn sm" href="${esc(x.edit)}" target="_blank" rel="noopener">${ic('external')} ${esc(x.name || 'Buka draft')}</a>`).join('')}</div>` : '';
  const capDef = [it.caption, (it.hashtags || []).map(h => '#' + String(h).replace(/^#/, '')).join(' ')].filter(Boolean).join('\n\n') || it.title || '';
  m.innerHTML = `<form class="np-card ugh-card" role="dialog" aria-modal="true" aria-labelledby="ugh-t" autocomplete="off">
    <div class="np-head"><div><h3 id="ugh-t">Kirim ke Unggahin</h3><p>Video diunggah dan dibuat <b>draft</b> TikTok. Pilih pengaturan TikTok &amp; jadwalnya di Unggahin lewat tombol draft.</p></div>
      <button type="button" class="btn ghost ico" data-x aria-label="Tutup">${ic('x')}</button></div>
    <div class="ugh-body"><div class="ugh-accs"><span class="spin"></span> Memuat akun Unggahin…</div>
      <label class="ugh-l">Caption<textarea class="input" rows="5" maxlength="2200" spellcheck="false">${esc(capDef)}</textarea></label>
      <div class="ugh-done">${draftList()}</div></div>
    <div class="np-foot"><button type="button" class="btn ghost" data-x>Tutup</button><button type="submit" class="btn primary" disabled>${ughIc} ${sent().length ? 'Kirim ulang' : 'Buat draft'}</button></div>
  </form>`;
  document.body.appendChild(m);
  requestAnimationFrame(() => m.classList.add('show'));
  m.addEventListener('click', e => { if (e.target === m || e.target.closest('[data-x]')) close(); });
  const f = m.querySelector('form'), go = f.querySelector('[type=submit]'), box = f.querySelector('.ugh-accs');
  try {
    ughInfo ||= (await api('ugh_info')).info;
    const accs = ughInfo.accounts;
    box.innerHTML = accs.length ? `<b>Akun TikTok</b>${accs.map(a => `<label class="ugh-acc${a.reconnect || a.paused ? ' off' : ''}"><input type="checkbox" value="${esc(a.id)}" ${accs.length === 1 && !a.reconnect && !a.paused ? 'checked' : ''} ${a.reconnect || a.paused ? 'disabled' : ''}>
        ${a.avatar ? `<img src="${esc(a.avatar)}" alt="" referrerpolicy="no-referrer">` : ''}<span>${esc(a.name)}${a.reconnect ? ' · perlu disambung ulang di Unggahin' : a.paused ? ' · dijeda' : ''}</span></label>`).join('')}`
      : `Belum ada akun TikTok di workspace <b>${esc(ughInfo.workspace)}</b>. Hubungkan akun dulu di <a href="${esc(ughInfo.app)}" target="_blank" rel="noopener">Unggahin</a>.`;
    const upd = () => { go.disabled = !f.querySelector('.ugh-accs input:checked'); };
    box.addEventListener('change', upd); upd();
  } catch (err) { box.textContent = err.message; }
  f.addEventListener('submit', async e => {
    e.preventDefault();
    const ids = [...f.querySelectorAll('.ugh-accs input:checked')].map(x => x.value);
    if (!ids.length) return;
    go.disabled = true; go.innerHTML = '<span class="spin"></span> Mengunggah video…';
    try {
      const r = await api('ugh_send', { project: project.id, iid: it.iid, accounts: ids, caption: f.querySelector('textarea').value });
      Object.assign(ugh, r.unggahin || {});
      f.querySelector('.ugh-done').innerHTML = draftList();
      document.querySelectorAll(`[data-ugh="${j.id}"]`).forEach(el => { el.outerHTML = ughBtn(it, j); });
      toast('Draft dibuat di Unggahin · buka draft untuk memilih pengaturan TikTok & jadwal');
      go.innerHTML = `${ughIc} Kirim ulang`;
    } catch (err) { toast(err.message); go.innerHTML = `${ughIc} ${sent().length ? 'Kirim ulang' : 'Buat draft'}`; }
    go.disabled = false;
  });
}
/* ---------- Jadwal posting lewat Repliz ---------- */
// Kotak jadwal di kartu clip: satu baris per akun tujuan (status, waktu tayang, batal / kirim ulang)
function rpzBox(it, j) {
  const list = (rpz[j.id] || []).slice().sort((a, b) => a.at - b.at);
  const short = at => new Date(at * 1000).toLocaleString('id-ID', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
  const who = t => `${RPZ_NAME[t.account.type] || t.account.type} · ${t.account.name || ''}`;
  // Sudah tayang: cukup ikon platform (detail di tooltip; klik = buka postingan kalau ada link)
  const posted = list.filter(t => t.status === 'posted').map(t => {
    const tip = `Tayang di ${who(t)}${t.posted_at ? ' · ' + short(t.posted_at) : ''}`;
    return t.url ? `<a class="rz-chip" href="${esc(t.url)}" target="_blank" rel="noopener" title="${esc(tip)}">${pfIcon(t.account.type)}</a>`
      : `<span class="rz-chip" title="${esc(tip)}">${pfIcon(t.account.type)}</span>`;
  }).join('');
  const row = t => {
    const st = { queued: t.pct != null ? `Unggah ${t.pct}%` : 'Menyiapkan…', scheduled: short(t.at), process: 'Sedang tayang…', error: 'Gagal' }[t.status] || t.status;
    const retry = t.status === 'error' ? `<button class="rz-ib" data-a="rpz-retry" data-t="${t.id}" title="Coba jadwalkan lagi">${ic('refresh')}</button>` : '';
    const x = ['queued', 'scheduled', 'error'].includes(t.status) ? `<button class="rz-ib" data-a="rpz-cancel" data-t="${t.id}" title="Hapus jadwal ini">${ic('x')}</button>` : '';
    return `<div class="rz-row ${t.status}" title="${esc(who(t) + (t.error ? ' · ' + t.error : ''))}">${pfIcon(t.account.type)}<span class="rz-acc">${esc(t.account.name || RPZ_NAME[t.account.type] || '')}</span>
      <span class="rz-st">${st}</span>${retry}${x}</div>`;
  };
  const rest = list.filter(t => t.status !== 'posted');
  // Kosong (belum dijadwalkan) = disembunyikan; menjadwalkan lewat tombol "Jadwalkan post" di header room
  return `<div class="rz-box" data-rpz="${j.id}"${list.length ? '' : ' hidden'}>${posted ? `<div class="rz-posted"><span>${ic('check')} Tayang</span>${posted}</div>` : ''}${rest.map(row).join('')}</div>`;
}
function paintRpz() {
  document.querySelectorAll('[data-rpz]').forEach(el => {
    const it = project.items.find(x => x.job_id === el.dataset.rpz);
    if (it && jobs[it.job_id]) el.outerHTML = rpzBox(it, jobs[it.job_id]);
  });
}
// Status jadwal diperbarui berkala selama ada yang belum selesai (antri / terjadwal / sedang tayang)
async function pollRpz() {
  clearTimeout(window.__rpzT);
  const live = Object.values(rpz).flat().filter(t => ['queued', 'scheduled', 'process'].includes(t.status));
  if (!project || !live.length) return;
  if (!document.hidden) {
    try {
      const r = await api('repliz_status');
      for (const k of Object.keys(rpz)) rpz[k] = r.repliz[k] || [];
      paintRpz();
      if (r.posted) { toast(`${r.posted} posting sudah tayang · ditandai "Sudah upload"`); return load(); }
    } catch {}
  }
  const uploading = Object.values(rpz).flat().some(t => t.status === 'queued');
  window.__rpzT = setTimeout(pollRpz, uploading ? 3000 : 30000);
}
// Dialog Jadwalkan: satu clip (it), atau semua clip yang belum dijadwalkan (it = null) dengan ringkasan + pratinjau untuk dicek dulu.
// Akun: maksimal 1 per platform per jadwal; clip yang sudah terjadwal boleh dijadwalkan lagi ke akun lain. Pilihan akun terakhir diingat sebagai bawaan dialog berikutnya.
// Jadwal: hari (14 hari) → slot jam upload hari itu (slot terisi di akun terpilih ditandai) atau jam lain.
let rpzPrefer = null;   // akun tujuan yang dipilih otomatis saat dibuka dari room akun
// Dialog Jadwalkan ada di assets/rpz.js (dipakai juga Room akun); ini sumber data dari room clip ini
function openRpzStudio(it) {
  const prefer = rpzPrefer;
  rpzPrefer = null;
  return openRpz(it, {
    // Semua clip yang sudah dirender; yang sudah dijadwalkan tidak dicentang (bisa dicentang untuk dijadwalkan lagi ke akun lain)
    clips: project.items.filter(x => jobs[x.job_id]?.status === 'done' && !missing[x.iid]),
    preOff: x => (rpz[x.job_id] || []).some(t => t.status !== 'error'),
    sched: x => rpz[x.job_id], prefer,
    text: x => capLang === 'en' && x.en ? x.en : x,
    src: x => { const j = jobs[x.job_id]; return `downloads/${encodeURIComponent(j.file_music || j.file)}#t=1.5`; },
    poster: x => `api.php?action=clip_thumb&id=${project.id}&iid=${x.iid}`,
    score: x => scores[x.iid], projectOf: () => project.id,
    onDone: r => { Object.assign(rpz, r.repliz || {}); paintRpz(); pollRpz(); },
    onUgh: map => { Object.assign(ugh, map); document.querySelectorAll('[data-ugh]').forEach(el => { const x = project.items.find(i => i.job_id === el.dataset.ugh); if (x && jobs[x.job_id]) el.outerHTML = ughBtn(x, jobs[x.job_id]); }); },
  });
}
async function pollDrive() {
  clearTimeout(window.__driveT);
  if (!project || !D.drive_sync?.ready || !Object.values(drive).some(s => s.pending)) return;
  if (!document.hidden) {
    try {
      const r = await api('drive_status');
      D.drive_sync = r.sync;
      for (const [jid, st] of Object.entries(r.jobs || {})) if (jid in drive || jobs[jid]) drive[jid] = st;
      document.querySelectorAll('[data-drv]').forEach(el => {
        const it = project.items.find(x => x.job_id === el.dataset.drv);
        if (it && jobs[it.job_id]) el.outerHTML = driveBtn(it, jobs[it.job_id]);
      });
    } catch {}
  }
  window.__driveT = setTimeout(pollDrive, 4000);
}

function cardHtml(it, i) {
  const j = itemState(it);
  const thumb = `api.php?action=frame&id=${project.analysis_id}&t=${Math.round((it.start + it.end) / 2 * 10) / 10}`;
  let screen;
  if (j.status === 'done' && missing[it.iid]) {
    // File clip sudah dihapus (room dibersihkan): tampilkan thumbnail yang disimpan
    screen = `<img class="bg" src="api.php?action=clip_thumb&id=${project.id}&iid=${it.iid}" alt="" onerror="this.src='${thumb}'">
      <div class="state gone"><span>File clip sudah dihapus<br>saat room dibersihkan</span></div>`;
  } else if (j.status === 'done') {
    // preload="none" + poster: video baru dimuat saat diputar. Dengan preload="metadata", 9+ video menahan koneksi browser ke server
    // (maks. ±6 per server, dipakai bersama semua tab), sehingga panggilan API lain (mis. dialog Jadwalkan) bisa antre puluhan detik.
    screen = `<video src="downloads/${encodeURIComponent(j.file_music || j.file)}?v=${j.id}" poster="api.php?action=clip_thumb&id=${project.id}&iid=${it.iid}" controls preload="none" playsinline></video>`;
  } else if (ACTIVE.includes(j.status)) {
    const waiting = j.status === 'queued' || j.stage === 'Menunggu giliran render…';
    screen = `<img class="bg" src="${thumb}" alt="">
      <div class="state">${waiting
        ? '<span class="big">⏳</span><span>Menunggu giliran render…</span>'
        : `<span class="big">${Math.floor(j.progress || 0)}%</span><div class="progress"><i style="width:${j.progress || 0}%"></i></div><span>${esc(j.stage)}</span>`}
      </div>`;
  } else {
    screen = `<img class="bg" src="${thumb}" alt="">
      <div class="state"><span class="big">⚠</span><span>${esc(j.status === 'cancelled' ? 'Render dibatalkan' : (j.error || 'Render gagal'))}</span>
        <button class="btn sm primary" data-a="retry" data-iid="${it.iid}">${ic('refresh')} Render ulang</button></div>`;
  }
  const dur = it.end - it.start;
  return `<div class="card clip" data-iid="${it.iid}" data-key="${esc(cardKey(it))}">
    <div class="screen">${screen}<span class="badge">#${i + 1}</span>
      <span class="ed ${edited[it.iid] ? 'yes' : ''}">${edited[it.iid] ? '✓ Sudah diedit' : 'Belum diedit'}</span></div>
    <div class="c-body">
      ${(it.concept && it.concept !== 'Lainnya') || it.brand_fit ? `<div class="tags-row">${it.brand_fit
        ? `<span class="cpt brand" title="${esc(it.brand_angle || '')}">Brand · ${it.brand_fit === 'hard' ? 'Hard sell' : 'Soft sell'}</span>` : ''}${it.concept && it.concept !== 'Lainnya'
        ? `<span class="cpt">${esc(it.concept)}</span>` : ''}</div>` : ''}
      <div class="c-title">${capLang === 'en' && it.en ? '<span class="en">EN</span>' : ''}${esc(tx(it).title)}</div>
      <div class="c-meta">${fmtDur(dur)} · ${esc(framingName(it.layout === 'split' ? 'speaker' : it.layout))}${it.split || it.layout === 'split' ? ' + Split' : ''}${it.subtitles ? ' · Subtitle' : ''}${upscaled(j) ? ' · <span title="AI upscale 2K (1440×2560)">2K</span>' : ''}${j.status === 'done' && j.size ? ' · ' + fmtSize(j.size) : ''}</div>
      <div class="c-actions">
        ${it.uploaded ? `<div class="up-date">${ic('check')} Diupload ${esc(dateLabel(it.uploaded))}</div>
          <div class="up-row"><input type="date" data-up-date="${it.iid}" value="${esc(it.uploaded)}" max="${todayStr()}" aria-label="Tanggal upload">
            <button class="btn sm ghost" data-a="unupload" data-iid="${it.iid}" title="Pindahkan kembali ke Belum diupload">Batalkan</button></div>` : ''}
        ${j.status === 'done' && !missing[it.iid] ? rpzBox(it, j) : ''}
        <div class="c-tools">${j.status === 'done' && !missing[it.iid] ? '<span class="ct-a">' + (j.file_music
          // Render "keduanya": dua file, dengan & tanpa musik
          ? `<a class="btn sm ico ${it.uploaded ? 'ghost' : 'primary'}" href="downloads/${encodeURIComponent(j.file_music)}" download title="Download dengan musik · ${fmtSize(j.size_music)}">${ic('music')}</a>
              <a class="btn sm ico ${it.uploaded ? 'ghost' : 'primary'}" href="downloads/${encodeURIComponent(j.file)}" download title="Download tanpa musik · ${fmtSize(j.size)}">${ic('volume')}</a>`
          : `<a class="btn sm ico ${it.uploaded ? 'ghost' : 'primary'}" href="downloads/${encodeURIComponent(j.file)}" download title="Download clip · ${fmtSize(j.size)}">${ic('download')}</a>`) + driveBtn(it, j) + ughBtn(it, j) + '</span>' : ''}
          <span class="ct-b"><button class="btn sm ghost" data-a="copy-title" data-iid="${it.iid}" aria-label="Salin judul" title="Salin judul${capLang === 'en' ? ' (English)' : ''}">${ic('copy')}<span class="lb">Judul</span></button>
          <button class="btn sm ghost" data-a="caption" data-iid="${it.iid}" aria-label="Salin caption" title="Salin caption + hashtag${capLang === 'en' ? ' (English)' : ''}">${ic('caption')}<span class="lb">Caption</span></button>
          <button class="btn sm ghost danger" data-a="del-clip" data-iid="${it.iid}" aria-label="Hapus clip" title="Hapus clip ini">${ic('trash')}<span class="lb">Hapus</span></button></span></div>
        ${j.status === 'done' && !it.uploaded ? `<button class="btn sm done-up" data-a="upload" data-iid="${it.iid}" title="Tandai clip ini sudah diupload hari ini">${ic('check')} Sudah upload</button>` : ''}
      </div>
    </div>
  </div>`;
}

/* ---------- Aksi kartu ---------- */

// Menu header (Drive): tutup saat klik di luar atau setelah memilih
document.addEventListener('click', e => {
  document.querySelectorAll('details.hmenu[open]').forEach(d => { if (!d.contains(e.target) || e.target.closest('.hmenu-list > *')) d.open = false; });
});
$('app').addEventListener('click', async e => {
  const b = e.target.closest('[data-a]');
  if (!b) return;
  const aid = D.analysis?.id;
  try {
    if (b.dataset.a === 'cancel') { b.disabled = true; await api('cancel', { id: aid }); return load(); }
    if (b.dataset.a === 'retry-analyze') { b.disabled = true; await api('retry', { id: aid }); return load(); }
    if (b.dataset.a === 'retry-source') { b.disabled = true; await api('source_retry', { id: aid }); return load(); }
    if (b.dataset.a === 'more-open') return openMore();
    if (b.dataset.a === 'clean-open') return openClean();
    if (b.dataset.a === 'finish') {
      const done = b.dataset.done === '1';
      const left = project.items.filter(it => !it.uploaded).length;
      if (done && left && !await bcConfirm({ title: 'Selesaikan room ini?', text: `Masih ada ${left} clip yang belum diupload.`, ok: 'Tetap selesaikan', danger: false })) return;
      b.disabled = true;
      await api('room_finish', { id: project.id, done });
      toast(done ? 'Room diselesaikan · dipindah ke bagian Room selesai di beranda' : 'Room aktif lagi');
      return load();
    }
    if (b.dataset.a === 'slim-open') return openSlim();
    if (b.dataset.a === 'ugh') return openUgh(project.items.find(x => x.iid === b.dataset.iid));
    if (b.dataset.a === 'rpz' || b.dataset.a === 'rpz-all') return openRpzStudio(b.dataset.a === 'rpz' ? project.items.find(x => x.iid === b.dataset.iid) : null);
    if (b.dataset.a === 'rpz-cancel') {
      if (!await bcConfirm({ title: 'Batalkan jadwal ini?', text: 'Posting tidak akan tayang di akun itu. Clip tetap ada di BisaClip.', ok: 'Batalkan jadwal' })) return;
      b.disabled = true;
      const r = await api('repliz_cancel', { ticket: b.dataset.t });
      rpz = r.repliz || {}; paintRpz(); return toast('Jadwal dibatalkan');
    }
    if (b.dataset.a === 'rpz-retry') { b.disabled = true; const r = await api('repliz_retry', { ticket: b.dataset.t }); rpz = r.repliz || {}; paintRpz(); return toast('Dikirim ulang ke Repliz'); }
    if (b.dataset.a === 'drive' || b.dataset.a === 'drive-all') {
      b.disabled = true;
      const one = b.dataset.a === 'drive' ? project.items.find(x => x.iid === b.dataset.iid) : null;
      const r = await api('drive_send', one ? { jobs: [one.job_id], again: b.dataset.again === '1' } : { project: project.id });
      Object.assign(drive, r.drive_status || {});
      toast(!r.ready ? 'Masuk antrian. Hubungkan Google Drive dulu di halaman Modal & produksi, lalu clip terunggah otomatis.'
        : r.queued ? `${r.queued} file sedang diunggah ke Google Drive (bisaclip/hari-N)` : 'Semua clip sudah ada di Drive.');
      render();
      pollDrive();   // progres unggah diperbarui berkala
      return;
    }
    if (b.dataset.a === 'more-cancel') { b.disabled = true; await api('cancel', { id: D.more.id }); return load(); }
    const it = project.items.find(x => x.iid === b.dataset.iid);
    if (b.dataset.a === 'caption') { const c = tx(it); return copyText((c.caption + '\n\n' + (c.hashtags || []).join(' ')).trim(), capLang === 'en' && it.en ? 'English caption copied' : 'Caption disalin'); }
    if (b.dataset.a === 'copy-title') return copyText(tx(it).title, capLang === 'en' && it.en ? 'English title copied' : 'Judul disalin');
    if (b.dataset.a === 'cap-lang') return setCapLang(b.dataset.v);
    if (b.dataset.a === 'cap-gen') return makeEnglish();
    if (b.dataset.a === 'upload' || b.dataset.a === 'unupload') {
      b.disabled = true;
      const on = b.dataset.a === 'upload';
      await setUploaded(it, on, todayStr());
      return toast(on ? `Clip #${project.items.indexOf(it) + 1} ditandai sudah diupload hari ini` : 'Dipindah ke Belum diupload');
    }
    if (b.dataset.a === 'del-clip') {
      const n = project.items.indexOf(it) + 1;
      if (!await bcConfirm({ title: `Hapus clip #${n}?`, danger: true, ok: 'Hapus clip',
        text: `"${tx(it).title}" dihapus dari room ini, termasuk file video, riwayat render, dan editannya. Tidak bisa dibatalkan.` })) return;
      b.disabled = true;
      try { await api('item_delete', { id: ID, iid: it.iid }); }
      catch (err) { b.disabled = false; throw err; }
      toast(`Clip #${n} dihapus`);
      return load();
    }
    if (b.dataset.a === 'retry') {
      b.disabled = true;
      await api('project_item', { id: ID, iid: it.iid, start: it.start, end: it.end, layout: it.layout,
        subtitles: it.subtitles, hook_text: it.hook_text });
      return load();
    }
  } catch (err) { toast(err.message); }
});

// Fitur akun dihapus: label akun pemilik room selalu disembunyikan
function renderAccountLine() {
  $('acc-line').hidden = true;
}

// Simpan status upload satu clip, lalu tampilkan ulang (kartu pindah bagian)
async function setUploaded(it, on, date) {
  const r = await api('project_upload', { id: ID, iid: it.iid, uploaded: on, date });
  Object.keys(it).forEach(k => { if (k === 'uploaded' || k === 'uploaded_at') delete it[k]; });
  Object.assign(it, r.item);
  render();
}
// Ganti tanggal upload (mis. sebenarnya diupload kemarin)
$('app').addEventListener('change', async e => {
  const inp = e.target.closest('[data-up-date]');
  if (!inp || !inp.value) return;
  const it = project.items.find(x => x.iid === inp.dataset.upDate);
  try { await setUploaded(it, true, inp.value); toast(`Tanggal upload diubah ke ${dateLabel(inp.value)}`); }
  catch (err) { toast(err.message); render(); }
});

/* ---------- Tambah clip: AI mencari momen baru di luar clip yang sudah ada ---------- */

const more = { count: 3, dur: 0, concepts: [], note: '' };
const CONCEPTS = <?= json_encode(array_map(fn($g) => array_map(fn($c) => ['n' => $c[0], 'd' => $c[1]], $g), CLIP_CONCEPTS), JSON_UNESCAPED_UNICODE) ?>;
const moreStyle = () => D.analysis?.style === 'gaming' ? 'gaming' : 'podcast';
const moreDurs = () => {
  const A = D.analysis || {}, min = A.clip_min || <?= CLIP_MIN_SEC ?>, max = A.clip_max || <?= CLIP_MAX_SEC ?>;
  return [{ min, max, label: 'Sama seperti sebelumnya' }, { min: 15, max: 30, label: 'Singkat & padat' },
    { min: 30, max: 60, label: 'Umum Reels/TikTok' }, { min: 60, max: 90, label: 'Lebih lengkap' }]
    .filter((d, i, all) => i === 0 || d.min !== all[0].min || d.max !== all[0].max);
};
/* Tambah clip dari timestamp (sama dengan "Clip dari timestamp" di beranda) */
const TS_MAX = 75;
more.mode = store.get('more-mode') === 'ts' ? 'ts' : 'ai';
more.rows = [];
function tsParse(v) {
  v = String(v || '').trim().replace(/[.,](?=\d{2}(?:\D|$))/g, ':').replace(',', '.');
  if (!v || !/^\d+(?::\d{1,2}){0,2}(?:\.\d+)?$/.test(v)) return NaN;
  const p = v.split(':').map(Number);
  if (p.slice(1).some(x => x >= 60)) return NaN;
  return p.reduce((a, b) => a * 60 + b, 0);
}
const tsFmt = s => { s = Math.round(s); const h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60), x = String(s % 60).padStart(2, '0');
  return h ? `${h}:${String(m).padStart(2, '0')}:${x}` : `${m}:${x}`; };
function tsCheck(r) {
  const a = tsParse(r.s), b = tsParse(r.e), dur = project?.video?.duration || 0;
  if (r.s.trim() === '' && r.e.trim() === '') return { ok: false, msg: '', empty: true };
  if (r.s.trim() === '' || r.e.trim() === '') return { ok: false, msg: r.s.trim() === '' ? 'Isi waktu awal' : 'Isi waktu akhir', pending: true };
  if (isNaN(a)) return { ok: false, msg: 'Format waktu awal salah (contoh 02:15)' };
  if (isNaN(b)) return { ok: false, msg: 'Format waktu akhir salah (contoh 03:40)' };
  if (b <= a) return { ok: false, msg: 'Waktu akhir harus setelah waktu awal' };
  if (dur && a >= dur) return { ok: false, msg: `Melebihi durasi video (${tsFmt(dur)})` };
  if (dur && b > dur + 1) return { ok: false, msg: `Waktu akhir melebihi durasi video (${tsFmt(dur)})` };
  if (b - a < 3) return { ok: false, msg: 'Minimal 3 detik' };
  if (b - a > 180) return { ok: false, msg: `Durasi ${tsFmt(b - a)}, maksimal 3 menit per clip` };
  // Bertumpuk dengan clip yang sudah ada di room: boleh, cukup diberi tahu
  const hit = project.items.findIndex(it => Math.min(b, it.end) - Math.max(a, it.start) > 0.5 * (b - a));
  return { ok: true, a, b: dur ? Math.min(b, dur) : b, msg: `Durasi ${tsFmt(b - a)}`, warn: hit >= 0 ? `mirip clip #${hit + 1} yang sudah ada` : '' };
}
const tsDone = new WeakSet();
let tsForce = false;
function renderTs() {
  if (!more.rows.length) more.rows.push({ s: '', e: '', note: '' });
  setHTML($('ts-rows'), more.rows.map((r, i) => `<div class="ts-row" data-ts="${i}">
      <span class="no">Clip ${i + 1}</span>
      <input class="input" data-k="s" value="${esc(r.s)}" placeholder="00:00" inputmode="numeric" aria-label="Clip ${i + 1} mulai">
      <span class="sep">–</span>
      <input class="input" data-k="e" value="${esc(r.e)}" placeholder="00:00" inputmode="numeric" aria-label="Clip ${i + 1} selesai">
      <input class="input ts-note" data-k="note" value="${esc(r.note)}" maxlength="200" placeholder="Topik / catatan (opsional)" aria-label="Clip ${i + 1} catatan">
      <button type="button" class="btn sm ghost danger x" data-ts-del="${i}" title="Hapus baris" aria-label="Hapus clip ${i + 1}" ${more.rows.length < 2 ? 'disabled' : ''}>${ic('x')}</button>
      <span class="msg"></span></div>`).join(''));
  $('ts-add').disabled = more.rows.length >= TS_MAX;
  tsValidate();
}
function tsValidate() {
  let ok = 0, total = 0, bad = 0;
  more.rows.forEach((r, i) => {
    const c = tsCheck(r), row = $('ts-rows').querySelector(`[data-ts="${i}"]`);
    if (c.ok) { ok++; total += c.b - c.a; } else if (!c.empty || more.rows.length === 1) bad++;
    if (!row) return;
    const show = c.ok || (!c.empty && (tsForce || (!c.pending && tsDone.has(r))));
    row.classList.toggle('bad', !c.ok && show);
    row.querySelector('.msg').innerHTML = show ? esc(c.msg) + (c.warn ? ` · <span class="warn">${esc(c.warn)}</span>` : '') : '';
  });
  $('ts-sum').textContent = ok ? `${ok} clip baru dari timestamp · total ${tsFmt(total)}` : '';
  if (more.mode === 'ts') $('more-start').disabled = !ok || bad > 0;
}
$('ts-rows').addEventListener('input', e => {
  const row = e.target.closest('[data-ts]'), k = e.target.dataset.k, el = e.target;
  if (!row || !k) return;
  // Titik dua dipasang otomatis (215 → 2:15, 13045 → 1:30:45)
  if ((k === 's' || k === 'e') && /^[\d:]*$/.test(el.value)) {
    const pos = el.selectionStart ?? el.value.length, atEnd = pos === el.value.length;
    const before = el.value.slice(0, pos).replace(/\D/g, '').length;
    const d = el.value.replace(/\D/g, '').slice(0, 6);
    const v = d.length <= 2 ? d : d.length <= 4 ? `${d.slice(0, -2)}:${d.slice(-2)}` : `${d.slice(0, -4)}:${d.slice(-4, -2)}:${d.slice(-2)}`;
    if (v !== el.value) {
      el.value = v;
      let p = v.length;
      if (!atEnd) { let n = 0; p = 0; while (p < v.length && n < before) { if (/\d/.test(v[p])) n++; p++; } }
      el.setSelectionRange(p, p);
    }
  }
  more.rows[+row.dataset.ts][k] = el.value;
  if (k === 's' || k === 'e') tsDone.delete(more.rows[+row.dataset.ts]);
  tsValidate();
});
$('ts-rows').addEventListener('focusout', e => {
  const row = e.target.closest('[data-ts]'), k = e.target.dataset.k;
  if (!row || (k !== 's' && k !== 'e')) return;
  const r = more.rows[+row.dataset.ts];
  if (r && r.s.trim() && r.e.trim()) { tsDone.add(r); tsValidate(); }
});
$('ts-rows').addEventListener('click', e => {
  const b = e.target.closest('[data-ts-del]');
  if (!b) return;
  more.rows.splice(+b.dataset.tsDel, 1);
  renderTs();
});
$('ts-rows').addEventListener('keydown', e => {
  if (e.key !== 'Enter' || !e.target.dataset.k) return;
  e.preventDefault();
  const i = +e.target.closest('[data-ts]').dataset.ts, order = ['s', 'e', 'note'], k = order.indexOf(e.target.dataset.k);
  if (k < 2) return $('ts-rows').querySelector(`[data-ts="${i}"] [data-k="${order[k + 1]}"]`).focus();
  if (i === more.rows.length - 1) $('ts-add').click();
  else $('ts-rows').querySelector(`[data-ts="${i + 1}"] [data-k="s"]`).focus();
});
$('ts-add').onclick = () => {
  if (more.rows.length >= TS_MAX) return;
  const prev = more.rows[more.rows.length - 1], c = prev && tsCheck(prev);
  more.rows.push({ s: c?.ok ? prev.e.trim() : '', e: '', note: '' });
  renderTs();
  $('ts-rows').querySelector(`.ts-row:last-child [data-k="${c?.ok ? 'e' : 's'}"]`).focus();
};
$('ts-paste-open').onclick = () => { $('ts-paste-box').hidden = !$('ts-paste-box').hidden; if (!$('ts-paste-box').hidden) $('ts-paste').focus(); };
$('ts-paste-x').onclick = () => { $('ts-paste-box').hidden = true; };
$('ts-paste-go').onclick = () => {
  const TS = /\d{1,2}(?:[:.]\d{2}){1,2}/g, rows = [];
  for (const line of $('ts-paste').value.split('\n')) {
    const t = line.match(TS);
    if (!t || t.length < 2) continue;
    const note = line.replace(TS, ' ').replace(/^\s*(?:clip\s*)?\d+\s*[.)\]:-]?\s*/i, '').replace(/^(?:[\s\-–—:|>~]|(?:to|sampai|s\/d)(?=\s|$))+|[\s\-–—:|]+$/gi, '').replace(/\s{2,}/g, ' ').trim();
    rows.push({ s: t[0].replace('.', ':'), e: t[1].replace('.', ':'), note });
  }
  if (!rows.length) return toast('Tidak ada timestamp terbaca. Contoh: 02:15 - 03:40');
  more.rows = [...more.rows.filter(r => r.s.trim() || r.e.trim()), ...rows].slice(0, TS_MAX);
  $('ts-paste').value = '';
  $('ts-paste-box').hidden = true;
  renderTs();
  toast(`${rows.length} clip dimasukkan`);
};
$('more-mode').onclick = e => {
  const b = e.target.closest('[data-mm]');
  if (!b || b.dataset.mm === more.mode) return;
  more.mode = b.dataset.mm;
  store.set('more-mode', more.mode);
  renderMore();
  if (more.mode === 'ts') setTimeout(() => $('ts-rows').querySelector('.ts-row:last-child [data-k="s"]')?.focus(), 30);
};

function renderMore() {
  const ts = more.mode === 'ts';
  $('more-mode').querySelectorAll('[data-mm]').forEach(b => { b.classList.toggle('on', b.dataset.mm === more.mode); b.setAttribute('aria-selected', b.dataset.mm === more.mode); });
  $('more-ai').hidden = ts;
  $('more-ts').hidden = !ts;
  document.querySelector('#more-modal .m-card').classList.toggle('ts-mode', ts);
  $('more-start').innerHTML = ts ? `${ic('plus')} Buat clip` : `${ic('sparkles')} Cari clip tambahan`;
  $('more-sub').textContent = ts ? `Tentukan sendiri menit clip baru. Room ini sudah punya ${project.items.length} clip.`
    : `AI mencari momen baru di luar ${project.items.length} clip yang sudah ada.`;
  if (ts) { renderTs(); return; }
  $('more-start').disabled = false;
  $('more-cnt').textContent = more.count;
  $('more-dec').disabled = more.count <= 1;
  $('more-inc').disabled = more.count >= 10;
  $('more-durs').innerHTML = moreDurs().map((d, i) => `<button class="dur ${i === more.dur ? 'on' : ''}" data-d="${i}">
    <b>${d.min}–${d.max} dtk</b><small>${d.label}</small></button>`).join('');
  // Konsep momen: bawaan = konsep analisa awal room, bisa diganti khusus untuk clip tambahan ini
  const C = CONCEPTS[moreStyle()], orig = (D.analysis?.concepts || []).filter(k => C[k]);
  $('more-concepts').innerHTML = `<button type="button" class="all ${more.concepts.length ? '' : 'on'}" data-concept="" title="AI pilih momen terbaik"><b><span class="ck">✓</span>Semua momen</b></button>`
    + Object.entries(C).map(([k, c]) => `<button type="button" class="${more.concepts.includes(k) ? 'on' : ''}" data-concept="${k}" title="${esc(c.d)}">
      <b><span class="ck">✓</span>${esc(c.n)}</b></button>`).join('');
  const same = orig.length === more.concepts.length && orig.every(k => more.concepts.includes(k));
  $('more-concept-hint').textContent = same ? '· sama seperti analisa awal' : '· khusus clip tambahan ini';
  if (document.activeElement !== $('more-note')) $('more-note').value = more.note;
}
$('more-concepts').onclick = e => {
  const b = e.target.closest('[data-concept]');
  if (!b) return;
  const k = b.dataset.concept;
  more.concepts = !k ? [] : more.concepts.includes(k) ? more.concepts.filter(x => x !== k) : [...more.concepts, k];
  renderMore();
};
$('more-note').oninput = e => { more.note = e.target.value; };
/* ---------- Riwayat render: satu tombol di topbar, berisi semua clip proyek ---------- */
const fmtWhen = t => new Date(t * 1000).toLocaleString('id-ID', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
let histFilter = '';
function paintHistBtn() {
  const n = Object.values(renders).reduce((a, l) => a + l.filter(r => r.status === 'done').length, 0);
  $('hist-open').hidden = !project;
  $('hist-cnt').textContent = n;
}
function openHistory() {
  histIid = true;
  $('hist-player').hidden = true;
  $('hist-player').innerHTML = '';
  delete $('hist-player').dataset.job;
  renderHistory();
  $('hist-modal').hidden = false;
}
function closeHistory() {
  $('hist-modal').hidden = true;
  $('hist-player').innerHTML = '';
  delete $('hist-player').dataset.job;
  histIid = null;
}
function renderHistory() {
  if (!project) return closeHistory();
  const playing = $('hist-player').dataset.job;
  const groups = project.items.map((it, i) => ({ it, i, list: renders[it.iid] || [] })).filter(g => g.list.length);
  const multi = groups.filter(g => g.list.length > 1);
  if (histFilter === 'multi' && !multi.length) histFilter = '';
  const total = groups.reduce((a, g) => a + g.list.filter(r => r.status === 'done').length, 0);
  $('hist-sub').textContent = `${total} hasil render dari ${groups.length} clip · terbaru di atas`;
  $('hist-tabs').innerHTML = `<button type="button" class="${histFilter ? '' : 'on'}" data-hf="">Semua clip <span class="n">${groups.length}</span></button>
    <button type="button" class="${histFilter === 'multi' ? 'on' : ''}" data-hf="multi" ${multi.length ? '' : 'disabled'}>${ic('refresh')} Dirender ulang <span class="n">${multi.length}</span></button>`;
  const musicTag = r => r.both_music ? `<span class="tag mu">${ic('music')} Dengan & tanpa musik</span>` : r.with_music ? `<span class="tag mu">${ic('music')} Dengan musik</span>` : r.no_music ? `<span class="tag">${ic('volume')} Tanpa musik</span>` : '';
  const info = r => ACTIVE.includes(r.status) ? 'Sedang dirender…' : r.status !== 'done' ? 'Render gagal' : !r.exists ? 'File sudah tidak ada di folder downloads'
    : [fmtWhen(r.done_at), r.duration ? fmtDur(r.duration) : '', r.resolution, r.both_music ? `${fmtSize(r.size_music)} + ${fmtSize(r.size)}` : fmtSize(r.size)].filter(Boolean).join(' · ');
  let multiRow = false;
  const acts = (r, iid) => `${r.status === 'done' && r.exists ? `<button class="btn sm ghost" data-h="play" data-iid="${iid}" data-job="${r.id}" title="Putar">${ic('play')}</button>
      ${r.both_music && r.file_music
        ? `<a class="btn sm" href="downloads/${encodeURIComponent(r.file_music)}?v=${r.id}" download="${esc(r.file_music)}" title="Dengan musik">${ic('music')} Musik</a>
           <a class="btn sm" href="downloads/${encodeURIComponent(r.file)}?v=${r.id}" download="${esc(r.file)}" title="Tanpa musik">${ic('volume')} Tanpa musik</a>`
        : `<a class="btn sm" href="downloads/${encodeURIComponent(r.file)}?v=${r.id}" download="${esc(r.file)}">${ic('download')} Download</a>`}` : ''}
    ${r.current ? (multiRow ? '<span class="h-sp"></span>' : '') : `<button class="btn sm ghost danger" data-h="del" data-iid="${iid}" data-job="${r.id}" title="Hapus versi ini">${ic('trash')}</button>`}`;
  const musicKind = r => r.both_music ? 'both' : r.with_music ? 'mu' : r.no_music ? 'nomu' : '';
  const shown = histFilter === 'multi' ? multi : groups;
  $('hist-list').innerHTML = shown.length ? shown.map(({ it, i, list }) => {
    const thumb = `api.php?action=frame&id=${project.analysis_id}&t=${Math.round((it.start + it.end) / 2 * 10) / 10}`;
    const head = `<img src="${thumb}" alt="" loading="lazy"><div class="tx"><div class="tt" title="${esc(it.title)}"><span class="no">#${i + 1}</span>${esc(it.title)}</div>`;
    // Clip yang baru dirender sekali: satu baris ringkas
    multiRow = list.length > 1;
    if (list.length === 1) {
      const r = list[0];
      return `<div class="h-clip${playing === r.id ? ' on' : ''}"><div class="h-head">${head}
        <div class="sub">${musicTag(r)}<span>${esc(info(r))}</span></div></div><div class="h-act">${acts(r, it.iid)}</div></div></div>`;
    }
    // Clip yang dirender lebih dari sekali: daftar versi dengan garis waktu, perbedaan musik antar versi ditandai
    return `<div class="h-clip multi"><div class="h-head">${head}
        <div class="sub"><span class="h-ver">${ic('refresh')} ${list.length} versi</span><span>dirender ulang ${list.length - 1}×</span></div></div></div>
      <div class="h-vers">${list.map((r, k) => {
        const n = list.length - k, prev = list[k + 1];
        const diff = prev && musicKind(prev) && musicKind(r) && musicKind(prev) !== musicKind(r) ? `<span class="tag diff">beda musik dari versi ${n - 1}</span>` : '';
        return `<div class="h-v${r.current ? ' cur' : ' old'}${playing === r.id ? ' on' : ''}">
          <div class="tx"><div class="t1">Versi ${n}${r.current ? '<span class="tag new">Terbaru</span>' : ''}${musicTag(r)}${diff}</div><div class="t2">${esc(info(r))}</div></div>
          <div class="h-act">${acts(r, it.iid)}</div></div>`;
      }).join('')}</div></div>`;
  }).join('') : '<div class="h-empty">Belum ada hasil render di proyek ini.</div>';
}
$('hist-open').onclick = openHistory;
$('hist-tabs').onclick = e => { const b = e.target.closest('[data-hf]'); if (b && !b.disabled) { histFilter = b.dataset.hf; renderHistory(); } };
$('hist-close').onclick = closeHistory;
$('hist-modal').addEventListener('click', async e => {
  if (e.target === $('hist-modal')) return closeHistory();
  const b = e.target.closest('[data-h]');
  if (!b) return;
  const iid = b.dataset.iid, r = (renders[iid] || []).find(x => x.id === b.dataset.job);
  if (!r) return;
  if (b.dataset.h === 'play') {
    const P = $('hist-player');
    P.dataset.job = r.id;
    P.innerHTML = `<video src="downloads/${encodeURIComponent(r.file_music || r.file)}?v=${r.id}" controls autoplay playsinline></video>`;
    P.hidden = false;
    return renderHistory();
  }
  if (b.dataset.h === 'del') {
    if (!await bcConfirm({ title: 'Hapus render ini?', text: 'File-nya ikut dihapus dari folder downloads.' })) return;
    b.disabled = true;
    try {
      renders[iid] = (await api('render_delete', { id: project.id, iid, job: r.id })).renders;
      if ($('hist-player').dataset.job === r.id) { $('hist-player').hidden = true; $('hist-player').innerHTML = ''; delete $('hist-player').dataset.job; }
      renderHistory();
      paintHistBtn();
      toast('Render dihapus');
    } catch (err) { toast(err.message); b.disabled = false; }
  }
});
document.addEventListener('keydown', e => { if (e.key === 'Escape' && !$('hist-modal').hidden) closeHistory(); });

function openMore() {
  if (!project) return;
  more.dur = 0;
  more.concepts = (D.analysis?.concepts || []).filter(k => CONCEPTS[moreStyle()][k]);
  more.note = D.analysis?.concept_note || '';
  tsForce = false;
  $('more-modal').hidden = false;
  renderMore();
  if (more.mode === 'ts') setTimeout(() => $('ts-rows').querySelector('.ts-row:last-child [data-k="s"]')?.focus(), 30);
  else $('more-start').focus();
}
const closeMore = () => { $('more-modal').hidden = true; };
$('more-close').onclick = $('more-cancel').onclick = closeMore;
$('more-modal').addEventListener('click', e => { if (e.target === $('more-modal')) closeMore(); });
document.addEventListener('keydown', e => { if (e.key === 'Escape' && !$('more-modal').hidden) closeMore(); });
$('more-dec').onclick = () => { more.count--; renderMore(); };
$('more-inc').onclick = () => { more.count++; renderMore(); };
$('more-durs').onclick = e => { const b = e.target.closest('[data-d]'); if (b) { more.dur = +b.dataset.d; renderMore(); } };
$('more-start').onclick = async () => {
  const d = moreDurs()[more.dur];
  let manual = [];
  if (more.mode === 'ts') {
    const checks = more.rows.map(tsCheck).filter(c => !c.empty);
    if (!checks.length || checks.some(c => !c.ok)) { tsForce = true; toast('Periksa lagi timestamp yang ditandai merah.'); return tsValidate(); }
    manual = more.rows.map(r => [r, tsCheck(r)]).filter(([, c]) => c.ok).map(([r, c]) => ({ start: c.a, end: c.b, note: r.note }));
  }
  $('more-start').disabled = true;
  try {
    await api('analyze_more', { id: project.id, count: more.count, clip_min: d.min, clip_max: d.max, manual_clips: manual,
      concepts: more.concepts, concept_note: more.note.trim() });
    closeMore();
    if (manual.length) more.rows = [];
    toast(manual.length ? `${manual.length} clip dari timestamp sedang dibuat` : 'AI mulai mencari clip tambahan');
    load();
  } catch (err) {
    toast(err.message);
    $('more-start').disabled = false;
  }
};

load();
</script>
</body>
</html>
