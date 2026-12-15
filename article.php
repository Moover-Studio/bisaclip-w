<?php
// Clip artikel: tempel link artikel (HP, motor, dll.) → AI membaca artikel (fact sheet + gambar) → video dibuat satu per satu.
// Tiap klik "Buat video" = satu variasi baru (format / angle / hook berbeda). API: article_* di api.php, proses: article_lib.php.
require __DIR__ . '/config.php';
require_once __DIR__ . '/editor_lib.php';
require_once __DIR__ . '/article_lib.php';
require_local();
ensure_dirs();
$id = preg_match('/^[a-f0-9]{16}$/', (string) ($_GET['id'] ?? '')) ? $_GET['id'] : '';
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="dark">
<meta name="theme-color" content="#0a0b0d">
<link rel="icon" type="image/png" href="assets/favicon-32.png">
<title>Clip artikel · BisaClip</title>
<link rel="stylesheet" href="assets/app.css?v=<?= filemtime(__DIR__ . '/assets/app.css') ?>">
<style>
  .wrap.art { max-width: 1120px; }
  .eyebrow { font-size: 11.5px; font-weight: 600; letter-spacing: .08em; text-transform: uppercase; color: #7cc4ff; }
  .fhead { display: flex; align-items: flex-end; justify-content: space-between; gap: 16px; margin: 4px 2px 18px; flex-wrap: wrap; }
  .fhead .tt { min-width: 0; flex: 1; }
  .title-in { display: block; width: 100%; max-width: 640px; margin-top: 4px; padding: 2px 0; border: 0; border-bottom: 1px dashed transparent; background: transparent;
    color: var(--text); font: inherit; font-size: 24px; font-weight: 700; letter-spacing: -.01em; }
  .title-in:hover, .title-in:focus { outline: none; border-bottom-color: var(--border-strong); }
  .fhead .sub { margin-top: 4px; font-size: 13px; color: var(--muted); display: flex; align-items: center; gap: 6px; min-width: 0; }
  .fhead .sub a { color: var(--text-2); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 520px; }
  @media (max-width: 520px) { .title-in { font-size: 20px; } }
  .fhead .sub .i { width: 13px; height: 13px; flex: none; }
  .im.add .i { width: 18px; height: 18px; }
  .ready { display: inline-flex; align-items: center; gap: 8px; padding: 6px 12px; border: 1px solid var(--border); border-radius: 999px; font-size: 12.5px; color: var(--text-2); }
  .ready i { width: 8px; height: 8px; border-radius: 50%; background: var(--muted); }
  .ready.ok i { background: #4fd28a; }
  .ready.busy i { background: #f5b97a; }
  .ready.err i { background: #ff8a80; }
  .grid { display: grid; grid-template-columns: minmax(0, 1fr) 360px; gap: 18px; align-items: start; }
  .main { display: grid; gap: 18px; min-width: 0; }
  .blk { padding: 18px; }
  .blk-h { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 14px; }
  .blk-h h2 { font-size: 15px; margin: 0; }
  .blk-h span.c { font-size: 12px; color: var(--muted); }
  /* Fact sheet */
  .fs-top { display: flex; gap: 14px; flex-wrap: wrap; }
  .fs-kv { flex: 1; min-width: 160px; padding: 10px 12px; border-radius: 10px; background: var(--surface-2); border: 1px solid var(--border); }
  .fs-kv small { display: block; font-size: 11px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: var(--muted); }
  .fs-kv b { display: block; margin-top: 3px; font-size: 13.5px; line-height: 1.4; }
  .fs-sum { margin: 12px 0 0; font-size: 13px; line-height: 1.55; color: var(--text-2); }
  details.facts { margin-top: 10px; }
  details.facts summary { cursor: pointer; font-size: 12.5px; font-weight: 600; color: var(--text-2); }
  details.facts ul { margin: 8px 0 0; padding-left: 18px; font-size: 12.5px; line-height: 1.6; color: var(--text-2); }
  .run { padding: 12px 14px; border: 1px solid var(--border); border-radius: 12px; background: var(--surface-2); }
  .run .rh { display: flex; justify-content: space-between; gap: 10px; font-size: 13px; }
  .run .rh span { color: var(--muted); font-variant-numeric: tabular-nums; }
  .run .bar { height: 5px; margin-top: 9px; border-radius: 999px; background: var(--surface-3); overflow: hidden; }
  .run .bar i { display: block; height: 100%; background: var(--accent); transition: width .4s; }
  .run.err { border-color: rgba(229, 72, 77, .35); color: #ff8a80; font-size: 13px; line-height: 1.5; }
  /* Gambar */
  .imgs { display: grid; grid-template-columns: repeat(auto-fill, minmax(118px, 1fr)); gap: 10px; }
  .im { position: relative; border-radius: 10px; overflow: hidden; border: 2px solid transparent; background: var(--surface-3); cursor: pointer; aspect-ratio: 4 / 3; }
  .im img { width: 100%; height: 100%; object-fit: cover; display: block; transition: opacity .15s, filter .15s; }
  .im.on { border-color: var(--accent); }
  .im.off img { opacity: .35; filter: grayscale(1); }
  .im .tag { position: absolute; left: 6px; bottom: 6px; right: 6px; display: flex; gap: 4px; flex-wrap: wrap; }
  .im .tag span { padding: 2px 6px; border-radius: 6px; font-size: 10.5px; font-weight: 600; background: rgba(0, 0, 0, .72); color: #fff; }
  .im .tag span.ok { background: var(--accent); }
  .im .x { position: absolute; top: 5px; right: 5px; width: 24px; height: 24px; display: grid; place-items: center; border-radius: 50%; border: 0;
    background: rgba(0, 0, 0, .7); color: #fff; cursor: pointer; padding: 0; }
  .im .x .i { width: 13px; height: 13px; }
  .im.add { display: grid; place-items: center; border: 1.5px dashed var(--border); background: var(--surface-2); color: var(--muted); font-size: 12px; text-align: center; gap: 4px; }
  .im.add:hover, .im.add.over { border-color: var(--accent); color: var(--text); }
  .im.add div { display: grid; justify-items: center; gap: 4px; }
  .warn { margin-top: 12px; padding: 10px 12px; border-radius: 10px; font-size: 12.5px; line-height: 1.5; background: rgba(245, 185, 122, .1); color: #f5b97a; border: 1px solid rgba(245, 185, 122, .25); }
  .hint { margin-top: 6px; font-size: 12px; color: var(--muted); line-height: 1.45; }
  /* Panel */
  .panel { position: sticky; top: 16px; padding: 0; overflow: hidden; }
  .grp { padding: 16px 18px; border-bottom: 1px solid var(--border); }
  .grp-t { font-size: 11px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: var(--muted); margin-bottom: 12px; }
  .fld + .fld { margin-top: 14px; }
  .fld > .l { display: block; font-size: 12.5px; font-weight: 600; color: var(--text-2); margin-bottom: 7px; }
  .seg { display: grid; grid-auto-flow: column; grid-auto-columns: 1fr; gap: 3px; padding: 3px; border-radius: 10px; background: var(--surface-2); border: 1px solid var(--border); }
  .seg button { min-width: 0; padding: 7px 8px; border: 0; border-radius: 8px; background: transparent; color: var(--muted); font: inherit; font-size: 12.5px;
    font-weight: 600; cursor: pointer; white-space: nowrap; transition: background .15s, color .15s; }
  .seg button:hover { color: var(--text); }
  .seg button.on { background: var(--surface-3); color: var(--text); box-shadow: 0 1px 2px rgba(0, 0, 0, .35); }
  .fld select, .fld textarea { width: 100%; padding: 8px 10px; font-size: 13px; }
  .fld select { padding-right: 40px; }
  .fld textarea { resize: vertical; min-height: 58px; font: inherit; font-size: 13px; line-height: 1.45; }
  .arow { display: grid; grid-template-columns: minmax(0, 1fr) 38px; align-items: center; gap: 10px; margin-top: 10px; }
  .arow input[type=range] { width: 100%; accent-color: var(--accent); }
  .arow .v { font-size: 12px; color: var(--muted); text-align: right; font-variant-numeric: tabular-nums; }
  .tg { flex: none; position: relative; width: 34px; height: 20px; border-radius: 999px; background: var(--surface-3); border: 0; cursor: pointer; transition: background .2s; padding: 0; }
  .tg::after { content: ""; position: absolute; top: 3px; left: 3px; width: 14px; height: 14px; border-radius: 50%; background: #fff; transition: transform .2s; }
  .tg.on { background: var(--accent); }
  .tg.on::after { transform: translateX(14px); }
  .trow { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
  .trow .l { display: block; margin: 0; font-size: 12.5px; font-weight: 600; color: var(--text-2); }
  .go { padding: 16px 18px; background: linear-gradient(180deg, transparent, rgba(30, 112, 240, .05)); }
  .go .btn { width: 100%; }
  .go .hint { text-align: center; }
  /* Hasil */
  .res { display: grid; gap: 10px; }
  .vid { display: grid; grid-template-columns: 64px minmax(0, 1fr) auto; gap: 12px; align-items: center; padding: 10px; border: 1px solid var(--border); border-radius: 12px; background: var(--surface-2); }
  .vid .th { width: 64px; height: 84px; border-radius: 8px; object-fit: cover; background: var(--surface-3); display: block; }
  .vid b { display: block; font-size: 13.5px; line-height: 1.35; overflow: hidden; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }
  .vid .hl { margin-top: 3px; font-size: 12px; color: var(--muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .chips { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 6px; }
  .chips span { padding: 2px 7px; border-radius: 6px; font-size: 11px; font-weight: 600; background: var(--surface-3); color: var(--text-2); white-space: nowrap; max-width: 220px; overflow: hidden; text-overflow: ellipsis; }
  .chips span.f { background: rgba(124, 196, 255, .14); color: #7cc4ff; }
  .none { padding: 26px 12px; text-align: center; font-size: 13px; color: var(--muted); }
  /* Daftar */
  .lhead { display: flex; align-items: flex-end; justify-content: space-between; gap: 16px; margin: 4px 2px 18px; flex-wrap: wrap; }
  .lhead h1 { font-size: 24px; margin: 4px 0; }
  .lhead p { margin: 0; font-size: 13px; color: var(--muted); max-width: 600px; line-height: 1.5; }
  .newbox { display: flex; gap: 10px; padding: 14px; margin-bottom: 18px; }
  .newbox input { flex: 1; min-width: 0; padding: 11px 14px; font-size: 14px; }
  .arts { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 14px; }
  .art-card { display: block; border: 1px solid var(--border); border-radius: 14px; background: var(--surface); overflow: hidden; color: var(--text); text-decoration: none;
    transition: border-color .15s, transform .15s; }
  .art-card:hover { border-color: var(--border-strong); transform: translateY(-1px); }
  .art-card img, .art-card .ph { display: block; width: 100%; aspect-ratio: 16 / 9; object-fit: cover; background: var(--surface-3); }
  .art-card .b { padding: 10px 12px 12px; }
  .art-card b { display: block; font-size: 13.5px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .art-card small { font-size: 12px; color: var(--muted); }
  @media (max-width: 900px) {
    .grid { display: flex; flex-direction: column; }
    .main { display: contents; }
    .s-art { order: 1; width: 100%; }
    .s-img { order: 2; width: 100%; }
    .panel { order: 3; position: static; width: 100%; }
    .s-res { order: 4; width: 100%; }
  }
  @media (max-width: 520px) {
    .newbox { flex-direction: column; }
    .imgs { grid-template-columns: repeat(3, 1fr); gap: 8px; }
    .vid { grid-template-columns: 52px minmax(0, 1fr); }
    .vid .th { width: 52px; height: 68px; }
    .vid .btn { grid-column: 1 / -1; }
  }
</style>
</head>
<body>
<div class="wrap art">
  <header class="topbar">
    <a class="back" href="<?= $id ? 'article.php' : 'index.php' ?>" title="Kembali" aria-label="Kembali"><?= icon('arrow-left') ?></a>
    <a class="brand" href="index.php"><img src="assets/logo-96.png" alt=""><span><b>Bisa</b>Clip</span></a>
  </header>

<?php if (!$id): ?>
  <div class="lhead">
    <div><div class="eyebrow">Clip artikel</div><h1>Video dari artikel</h1>
      <p>Tempel link artikel produk (HP, motor, gadget, dll.). AI membaca isi & gambarnya, lalu membuat video satu per satu, tiap video dengan angle & hook berbeda.</p></div>
  </div>
  <form class="card newbox" id="newf">
    <input class="input" id="url" type="url" placeholder="https://… link artikel" required autocomplete="off">
    <button class="btn primary" id="new"><?= icon('plus') ?> Baca artikel</button>
  </form>
  <div id="arts"><div class="empty"><span class="spin"></span></div></div>
<?php else: ?>
  <div class="fhead">
    <div class="tt"><div class="eyebrow">Clip artikel</div>
      <input class="title-in" id="title" maxlength="100" aria-label="Nama artikel">
      <div class="sub"><?= icon('external') ?><a id="src" target="_blank" rel="noopener"></a></div></div>
    <div style="display:flex;align-items:center;gap:8px"><span class="ready" id="ready"><i></i><span>Memuat…</span></span>
      <button class="btn sm ghost danger" id="del" title="Hapus artikel" aria-label="Hapus artikel"><?= icon('trash') ?></button></div>
  </div>

  <div class="grid">
    <div class="main">
      <section class="card blk s-art">
        <div class="blk-h"><h2>Fact sheet</h2><button class="btn sm ghost" id="refetch" title="Baca ulang artikel"><?= icon('refresh') ?> Baca ulang</button></div>
        <div id="facts"></div>
      </section>

      <section class="card blk s-img">
        <div class="blk-h"><h2>Gambar</h2><span class="c" id="img-count"></span></div>
        <div class="imgs" id="imgs"></div>
        <div class="hint">Klik gambar untuk memakai / tidak memakai. Gambar unggahanmu diutamakan.</div>
        <div id="img-warn"></div>
        <input type="file" id="img-in" accept="image/*" multiple hidden>
      </section>

      <section class="card blk s-res">
        <div class="blk-h"><h2>Video</h2><span class="c" id="res-count"></span></div>
        <div class="res" id="builds"></div>
      </section>
    </div>

    <aside class="card panel">
      <div class="grp">
        <div class="grp-t">Video</div>
        <div class="fld"><span class="l">Format</span>
          <select class="input" data-sel="format" aria-label="Format video"><?php foreach (ART_FORMATS as $k => [$n]): ?><option value="<?= $k ?>"><?= $n ?></option><?php endforeach ?></select>
          <div class="hint" id="fmt-hint"></div></div>
        <div class="fld"><span class="l">Durasi</span>
          <div class="seg" data-set="dur"><?php foreach (ART_DURS as $n): ?><button type="button" data-v="<?= $n ?>">± <?= $n ?> dtk</button><?php endforeach ?></div></div>
        <div class="fld"><span class="l">Rasio</span>
          <div class="seg" data-set="ratio"><?php foreach (['full' => '9:16', '4:5' => '4:5', '1:1' => '1:1', '4:3' => '4:3', '16:9' => '16:9'] as $k => $n): ?><button type="button" data-v="<?= $k ?>"><?= $n ?></button><?php endforeach ?></div></div>
      </div>
      <div class="grp">
        <div class="grp-t">Suara</div>
        <div class="fld"><span class="l">Voice over</span>
          <select class="input" data-sel="voice" aria-label="Suara voice over"><option value="auto">Otomatis (ganti-ganti tiap video)</option>
            <?php foreach (HOOK_VOICES as $k => [$g, $d]): ?><option value="<?= $k ?>"><?= $k ?> · <?= $g ?> <?= $d ?></option><?php endforeach ?></select></div>
        <div class="fld"><span class="l">Bahasa</span>
          <div class="seg" data-set="lang"><button type="button" data-v="id">Indonesia</button><button type="button" data-v="en">English</button></div></div>
        <div class="fld"><span class="l">Musik latar</span>
          <select class="input" data-sel="music" id="music" aria-label="Musik latar"><option value="">Tanpa musik</option></select>
          <div class="arow" id="mvol"><input type="range" min="0" max="60" step="1" data-range="music_vol" aria-label="Volume musik"><span class="v"></span></div></div>
        <div class="fld trow"><div><span class="l">SFX pergantian scene</span><div class="hint" style="margin-top:2px">Swoosh halus tiap ganti poin</div></div>
          <button type="button" class="tg" data-tg="sfx" aria-label="SFX pergantian scene"></button></div>
      </div>
      <div class="grp">
        <div class="grp-t">Teks</div>
        <div class="fld trow"><div><span class="l">Callout angka</span><div class="hint" style="margin-top:2px">Harga / spesifikasi muncul di layar</div></div>
          <button type="button" class="tg" data-tg="callouts" aria-label="Callout angka"></button></div>
        <div class="fld"><label class="l" for="note">Arahan tambahan <span style="font-weight:500;color:var(--muted)">· opsional</span></label>
          <textarea class="input" id="note" maxlength="300" placeholder="Mis. fokus ke kamera, target anak muda, sebut promo cicilan…"></textarea></div>
      </div>
      <div class="go">
        <button class="btn primary lg" id="build"><?= icon('sparkles') ?> <span>Buat video</span></button>
        <div class="hint" id="build-hint"></div>
      </div>
    </aside>
  </div>
<?php endif ?>
</div>

<script src="assets/common.js?v=<?= filemtime(__DIR__ . '/assets/common.js') ?>"></script>
<script>
const AID = <?= json_encode($id) ?>;
const FORMAT_HINT = <?= json_encode(array_map(fn($f) => $f[1], ART_FORMATS), JSON_UNESCAPED_UNICODE) ?>;
const fmtD = s => { s = Math.round(s || 0); return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0'); };
const fmtW = t => new Date(t * 1000).toLocaleString('id-ID', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
const RUN = ['queued', 'converting'];

if (!AID) {
  $('newf').onsubmit = async e => {
    e.preventDefault();
    $('new').disabled = true;
    try { const d = await api('article_create', { url: $('url').value.trim() }); location.href = 'article.php?id=' + d.id; }
    catch (err) { toast(err.message); $('new').disabled = false; }
  };
  let arts = [];
  const paintArts = () => {
    $('arts').innerHTML = arts.length ? `<div class="arts">${arts.map(a => `<a class="art-card has-del" href="article.php?id=${a.id}">
      ${cardDelBtn(a.id, 'Hapus artikel')}${a.thumb ? `<img src="${esc(a.thumb)}" alt="" loading="lazy">` : '<span class="ph"></span>'}
      <div class="b"><b>${esc(a.title)}</b><small>${esc(a.site)} · ${a.videos ? a.videos + ' video' : RUN.includes(a.status) ? 'sedang dibaca' : 'belum ada video'} · ${fmtW(a.updated_at)}</small></div></a>`).join('')}</div>`
      : '<div class="card none" style="padding:48px 16px"><b style="display:block;color:var(--text);margin-bottom:4px">Belum ada artikel</b>Tempel link artikel di atas untuk mulai.</div>';
  };
  api('article_list').then(d => { arts = d.articles; paintArts(); }).catch(e => toast(e.message));
  onCardDelete($('arts'), async (id, card) => {
    const a = arts.find(x => x.id === id);
    if (!a || !await bcConfirm({ title: `Hapus "${a.title}"?`, text: 'Fact sheet & gambarnya dihapus permanen. Video yang sudah dibuat tetap ada di Clip Studio.' })) return;
    card.style.opacity = '.5';
    try { await api('article_delete', { id }); arts = arts.filter(x => x.id !== id); paintArts(); toast('Artikel dihapus'); }
    catch (e) { card.style.opacity = ''; toast(e.message); }
  });
} else {
  let S = null, D = null, timer = 0, saveT = 0, uploading = 0;

  function paintFacts() {
    const f = D.fetch, F = D.article.facts;
    const bar = f && RUN.includes(f.status)
      ? `<div class="run" style="margin-bottom:${F ? 12 : 0}px"><div class="rh"><b>${esc(f.stage || 'Menunggu…')}</b><span>${Math.round(f.progress)}%</span></div><div class="bar"><i style="width:${f.progress}%"></i></div></div>` : '';
    if (bar && !F) {
      $('facts').innerHTML = bar;
    } else if (f && f.status === 'error' && !F) {
      $('facts').innerHTML = `<div class="run err">Artikel gagal dibaca: ${esc(f.error || 'tidak diketahui')}</div>`;
    } else if (F) {
      $('facts').innerHTML = bar + `<div class="fs-top"><div class="fs-kv"><small>Produk</small><b>${esc(F.product)}</b></div>
          <div class="fs-kv"><small>Harga</small><b>${esc(F.price || '—')}</b></div></div>
        <p class="fs-sum">${esc(F.summary)}</p>
        <details class="facts"><summary>${F.facts.length} fakta · ${F.specs.length} spesifikasi · ${F.angles.length} ide angle</summary>
          <ul>${F.facts.map(x => `<li>${esc(x)}</li>`).join('')}</ul>
          ${F.angles.length ? `<div class="hint" style="margin-top:10px"><b>Ide angle:</b> ${F.angles.map(esc).join(' · ')}</div>` : ''}</details>`;
    } else {
      $('facts').innerHTML = '<div class="none">Belum dibaca.</div>';
    }
  }

  function paintImages() {
    const reading = D.fetch && RUN.includes(D.fetch.status);
    const used = D.images.filter(im => im.relevant && !im.off);
    $('img-count').textContent = D.images.length ? `${used.length} dari ${D.images.length} dipakai` : '';
    $('imgs').innerHTML = D.images.map(im => {
      const on = im.relevant !== false && !im.off, pending = im.relevant === null;
      const tag = pending ? '<span>Belum dicek</span>' : !im.relevant && !im.off ? '<span>Tidak relevan</span>' : im.off ? '<span>Tidak dipakai</span>'
        : `<span class="ok">Dipakai</span>${im.parts ? `<span>${im.parts} close-up</span>` : ''}`;
      return `<div class="im ${on ? 'on' : 'off'}" data-img="${im.id}" data-on="${on ? 1 : 0}" title="${esc(im.label || '')}">
        <img src="${esc(im.thumb)}" alt="" loading="lazy"><div class="tag">${im.src === 'upload' ? '<span>Unggahan</span>' : ''}${tag}</div>
        ${im.src === 'upload' ? `<button class="x" data-imdel="${im.id}" title="Hapus" aria-label="Hapus">${ic('x')}</button>` : ''}</div>`;
    }).join('') + `<label class="im add" id="img-add"><div>${uploading ? '<span class="spin"></span>Mengunggah…' : ic('upload') + 'Tambah gambar'}</div></label>`;
    $('img-add').onclick = () => $('img-in').click();
    dropZone($('img-add'));
    $('img-warn').innerHTML = !reading && D.article.facts && used.length < 2
      ? `<div class="warn">${used.length ? 'Hanya 1 gambar yang bisa dipakai, video akan terasa berulang.' : 'Belum ada gambar produk yang bisa dipakai.'} Tambah gambar produk supaya visualnya lebih variatif.</div>` : '';
  }

  function paintBuilds() {
    const active = D.builds.filter(b => RUN.includes(b.status));
    const lastOk = D.builds.findIndex(b => b.status === 'done');
    const lastErr = D.builds.findIndex(b => b.status === 'error');
    const done = D.builds.filter(b => b.status === 'done' && b.item);
    $('res-count').textContent = done.length ? done.length + ' video' : '';
    $('builds').innerHTML = active.map(b => `<div class="run"><div class="rh"><b>${esc(b.stage || 'Menunggu…')}</b><span>${Math.round(b.progress)}%</span></div>
        <div class="bar"><i style="width:${b.progress}%"></i></div></div>`).join('')
      + (lastErr >= 0 && (lastOk < 0 || lastErr < lastOk) && !active.length ? `<div class="run err">Gagal membuat video: ${esc(D.builds[lastErr].error || 'tidak diketahui')}</div>` : '')
      + done.map(b => {
        const v = b.variant || {}, it = b.item;
        return `<div class="vid">${it.thumb ? `<img class="th" src="${esc(it.thumb)}" alt="">` : '<span class="th"></span>'}
          <div style="min-width:0"><b>${esc(it.title)}</b>${it.hook ? `<div class="hl">“${esc(it.hook)}”</div>` : ''}
            <div class="chips">${v.format ? `<span class="f">${esc(D.formats[v.format] || v.format)}</span>` : ''}${v.angle ? `<span>${esc(v.angle)}</span>` : ''}
              ${v.hook_type ? `<span>Hook ${esc(v.hook_type)}</span>` : ''}${v.dur ? `<span>${fmtD(v.dur)}</span>` : ''}${v.voice ? `<span>${esc(v.voice)}</span>` : ''}</div></div>
          <a class="btn sm primary" href="editor.php?project=${b.project_id}&item=${it.iid}">${ic('pencil')} Buka editor</a></div>`;
      }).join('')
      || (!active.length ? '<div class="none">Video muncul di sini. Tiap klik "Buat video" menghasilkan 1 video dengan angle & hook berbeda.</div>' : '');
  }

  function paintSettings() {
    const s = S;
    document.querySelectorAll('[data-set]').forEach(g => g.querySelectorAll('button').forEach(b => b.classList.toggle('on', String(s[g.dataset.set]) === b.dataset.v)));
    document.querySelectorAll('[data-sel]').forEach(el => { if (document.activeElement !== el) el.value = s[el.dataset.sel]; });
    document.querySelectorAll('[data-tg]').forEach(b => b.classList.toggle('on', !!s[b.dataset.tg]));
    $('fmt-hint').textContent = s.format === 'auto' ? 'AI memilih format yang belum dipakai, jadi tiap video terasa beda.' : FORMAT_HINT[s.format];
    $('mvol').hidden = !s.music;
    $('mvol').querySelector('input').value = s.music_vol;
    $('mvol').querySelector('.v').textContent = s.music_vol + '%';
    if (document.activeElement !== $('note')) $('note').value = s.note;
  }

  function paint() {
    if (document.activeElement !== $('title')) $('title').value = D.article.title;
    $('src').href = D.article.url;
    $('src').textContent = (D.article.info?.site ? D.article.info.site + ' · ' : '') + D.article.url.replace(/^https?:\/\//, '');
    const mus = $('music');
    if (mus.options.length !== D.music.length + 1) mus.innerHTML = '<option value="">Tanpa musik</option>' + D.music.map(m => `<option value="${esc(m.file)}">${esc(m.name)}</option>`).join('');
    paintFacts(); paintImages(); paintSettings(); paintBuilds();
    const reading = D.fetch && RUN.includes(D.fetch.status), running = D.builds.some(b => RUN.includes(b.status));
    const usable = D.images.filter(im => im.relevant !== false && !im.off).length;
    const hint = reading ? 'Menunggu artikel selesai dibaca…' : !D.article.facts ? 'Artikel belum terbaca' : !usable ? 'Tambah minimal satu gambar produk'
      : running ? 'Video sedang dibuat…' : '';
    const nDone = D.builds.filter(b => b.status === 'done').length;
    $('build').disabled = !!hint;
    $('build').querySelector('span').textContent = nDone ? 'Buat variasi baru' : 'Buat video';
    $('build-hint').textContent = hint || (nDone ? `Video ke-${nDone + 1}: angle & hook berbeda dari sebelumnya` : 'Naskah, voice over & visual dibuat AI, lalu bisa diedit');
    $('refetch').disabled = reading;
    const rd = $('ready');
    const err = !reading && !D.article.facts;
    rd.className = 'ready ' + (reading || running ? 'busy' : err ? 'err' : hint ? '' : 'ok');
    rd.lastElementChild.textContent = reading ? 'Membaca artikel' : running ? 'Sedang dibuat' : err ? 'Gagal dibaca' : hint ? 'Belum lengkap' : 'Siap dibuat';
  }

  const save = (delay = 0) => {
    clearTimeout(saveT);
    saveT = setTimeout(() => api('article_update', { id: AID, settings: S }).catch(e => toast(e.message)), delay);
  };
  document.querySelectorAll('[data-set]').forEach(g => g.addEventListener('click', e => {
    const b = e.target.closest('button[data-v]');
    if (!b) return;
    S[g.dataset.set] = g.dataset.set === 'dur' ? +b.dataset.v : b.dataset.v; paintSettings(); save();
  }));
  document.querySelectorAll('[data-sel]').forEach(el => el.onchange = () => { S[el.dataset.sel] = el.value; paintSettings(); save(); });
  document.querySelectorAll('[data-tg]').forEach(b => b.onclick = () => { S[b.dataset.tg] = !S[b.dataset.tg]; paintSettings(); save(); });
  document.querySelectorAll('[data-range]').forEach(r => r.oninput = () => { S[r.dataset.range] = +r.value; paintSettings(); save(400); });
  $('note').oninput = () => { S.note = $('note').value; save(600); };
  $('title').onchange = () => api('article_update', { id: AID, title: $('title').value }).then(load).catch(e => toast(e.message));
  $('del').onclick = async () => {
    if (!await bcConfirm({ title: 'Hapus artikel ini?', text: 'Fact sheet & gambarnya dihapus permanen. Video yang sudah dibuat tetap ada di Clip Studio.' })) return;
    $('del').disabled = true;
    try { await api('article_delete', { id: AID }); location.href = 'article.php'; } catch (e) { $('del').disabled = false; toast(e.message); }
  };
  $('refetch').onclick = async () => {
    if (!await bcConfirm({ title: 'Baca ulang artikel?', text: 'Fact sheet & gambar artikel diambil lagi. Gambar unggahanmu tetap ada.', ok: 'Baca ulang', danger: false })) return;
    try { await api('article_refetch', { id: AID }); load(); } catch (e) { toast(e.message); }
  };

  async function uploadImages(files) {
    files = files.filter(f => /^image\//.test(f.type));
    if (!files.length) return toast('Pilih file gambar.');
    uploading++; paintImages();
    for (const file of files) {
      const fd = new FormData();
      fd.append('id', AID); fd.append('file', file);
      try {
        const res = await fetch('api.php?action=article_image_upload', { method: 'POST', body: fd });
        const d = await res.json().catch(() => ({ error: 'Respons server tidak valid.' }));
        if (!res.ok || d.error) throw new Error(d.error || 'Unggah gagal.');
      } catch (err) { toast(`${file.name}: ${err.message}`); }
    }
    uploading--;
    load();
  }
  $('img-in').onchange = () => { const f = [...$('img-in').files]; $('img-in').value = ''; uploadImages(f); };
  function dropZone(el) {
    ['dragenter', 'dragover'].forEach(ev => el.addEventListener(ev, e => { e.preventDefault(); el.classList.add('over'); }));
    el.addEventListener('dragleave', () => el.classList.remove('over'));
    el.addEventListener('drop', e => { e.preventDefault(); el.classList.remove('over'); uploadImages([...e.dataTransfer.files]); });
  }

  $('imgs').addEventListener('click', async e => {
    const del = e.target.closest('[data-imdel]'), im = e.target.closest('[data-img]');
    try {
      if (del) {
        e.stopPropagation();
        if (!await bcConfirm({ title: 'Hapus gambar ini?', text: 'Gambar unggahan ini tidak dipakai lagi di video berikutnya.' })) return;
        await api('article_image_delete', { id: AID, image: del.dataset.imdel });
        return load();
      }
      if (im) {
        await api('article_update', { id: AID, image: im.dataset.img, off: im.dataset.on === '1' });
        load();
      }
    } catch (err) { toast(err.message); }
  });

  $('build').onclick = async () => {
    $('build').disabled = true;
    try {
      clearTimeout(saveT);
      await api('article_update', { id: AID, settings: S });
      await api('article_build', { id: AID });
      toast('Video mulai dibuat');
      load();
    } catch (e) { toast(e.message); $('build').disabled = false; }
  };

  async function load() {
    clearTimeout(timer);
    try {
      D = await api('article_get', null, '&id=' + AID);
      if (!S) S = { ...D.article.settings };
      paint();
    } catch (e) { toast(e.message); }
    const busy = !D || (D.fetch && RUN.includes(D.fetch.status)) || D.builds.some(b => RUN.includes(b.status));
    if (busy) timer = setTimeout(load, 2500);
  }
  load();
}
</script>
</body>
</html>
