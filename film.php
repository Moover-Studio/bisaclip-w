<?php
// Clip film: unggah footage utama (suara), footage hook (pembuka) & footage clip (visual), atur mode / rasio / suara / headline,
// lalu AI menyusun visual per kalimat dan hasilnya dibuka di editor clip. API: film_* di api.php, proses: film_lib.php.
require __DIR__ . '/config.php';
require_once __DIR__ . '/film_lib.php';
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
<title>Clip film · BisaClip</title>
<link rel="stylesheet" href="assets/app.css?v=<?= filemtime(__DIR__ . '/assets/app.css') ?>">
<style>
  .wrap.film { max-width: 1120px; }
  .eyebrow { font-size: 11.5px; font-weight: 600; letter-spacing: .08em; text-transform: uppercase; color: #b69cff; }
  /* Kepala halaman */
  .fhead { display: flex; align-items: flex-end; justify-content: space-between; gap: 16px; margin: 4px 2px 18px; flex-wrap: wrap; }
  .fhead .tt { min-width: 0; flex: 1; }
  .title-in { display: block; width: 100%; max-width: 640px; margin-top: 4px; padding: 2px 0; border: 0; border-bottom: 1px dashed transparent; background: transparent;
    color: var(--text); font: inherit; font-size: 24px; font-weight: 700; letter-spacing: -.01em; }
  .title-in:hover, .title-in:focus { outline: none; border-bottom-color: var(--border-strong); }
  .fhead .sub { margin-top: 4px; font-size: 13px; color: var(--muted); }
  .ready { display: inline-flex; align-items: center; gap: 8px; padding: 6px 12px; border: 1px solid var(--border); border-radius: 999px; font-size: 12.5px; color: var(--text-2); }
  .ready i { width: 8px; height: 8px; border-radius: 50%; background: var(--muted); }
  .ready.ok i { background: #4fd28a; }
  .ready.busy i { background: #f5b97a; }
  /* Tata letak 2 kolom */
  .grid { display: grid; grid-template-columns: minmax(0, 1fr) 360px; gap: 18px; align-items: start; }
  .main { display: grid; gap: 18px; min-width: 0; }
  .blk { padding: 18px; }
  .blk-h { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; margin-bottom: 14px; }
  .blk-h h2 { font-size: 15px; margin: 0; }
  .blk-h span { font-size: 12px; color: var(--muted); }
  /* Langkah footage */
  .srcs { display: grid; gap: 10px; }
  .src { border: 1px solid var(--border); border-radius: 14px; background: var(--surface-2); transition: border-color .15s, background .15s; }
  .src.over { border-color: var(--accent); background: var(--accent-soft); }
  .src-h { display: flex; align-items: center; gap: 12px; padding: 12px 12px 12px 14px; }
  .num { flex: none; width: 26px; height: 26px; display: grid; place-items: center; border-radius: 50%; font-size: 12.5px; font-weight: 700;
    background: var(--surface-3); color: var(--text-2); }
  .src.done .num { background: rgba(79, 210, 138, .16); color: #4fd28a; }
  .src-h .t { flex: 1; min-width: 0; }
  .src-h b { font-size: 14px; }
  .src-h small { display: block; margin-top: 1px; font-size: 12.5px; color: var(--muted); }
  .opt { font-size: 11px; font-weight: 600; color: var(--muted); margin-left: 6px; }
  .src-h .btn { flex: none; }
  .files { display: grid; gap: 6px; padding: 0 12px 12px; }
  .files:empty { display: none; }
  .empty-src { margin: 0 12px 12px; padding: 14px; border: 1.5px dashed var(--border); border-radius: 10px; text-align: center; font-size: 12.5px; color: var(--muted); }
  .file { display: grid; grid-template-columns: 72px minmax(0, 1fr) auto; gap: 12px; align-items: center; padding: 6px 6px 6px 6px; border-radius: 10px; background: var(--surface); }
  .file .th { width: 72px; height: 42px; border-radius: 7px; object-fit: cover; background: var(--surface-3); display: block; }
  .file .n { font-size: 13px; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .file .m { margin-top: 2px; font-size: 12px; color: var(--muted); display: flex; align-items: center; gap: 6px; min-width: 0; }
  .file .m span { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .file .m .i { width: 12px; height: 12px; flex: none; }
  .file .m.ok { color: #4fd28a; }
  .file .m.warn { color: #f5b97a; }
  .file .m.err { color: #ff8a80; }
  .file .acts { display: flex; gap: 2px; }
  .code { font-size: 10.5px; font-weight: 700; padding: 1px 5px; border-radius: 5px; background: rgba(139, 92, 246, .16); color: #b69cff; margin-right: 4px; }
  .mini-bar { flex: none; width: 70px; height: 4px; border-radius: 999px; background: var(--surface-3); overflow: hidden; }
  .mini-bar i { display: block; height: 100%; background: var(--accent); }
  /* Panel pengaturan */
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
  .seg.wrap6 { grid-auto-flow: row; grid-template-columns: repeat(3, 1fr); }
  .hint { margin-top: 6px; font-size: 12px; color: var(--muted); line-height: 1.45; }
  .inl { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-top: 8px; }
  .inl select, .fld select { width: 100%; padding: 7px 40px 7px 10px; font-size: 13px; }
  .arow { display: grid; grid-template-columns: 92px 34px minmax(0, 1fr) 38px; align-items: center; gap: 10px; }
  .arow + .arow { margin-top: 10px; }
  .arow > span:first-child { font-size: 12.5px; font-weight: 600; color: var(--text-2); }
  .arow input[type=range] { width: 100%; accent-color: var(--accent); }
  .arow .v { font-size: 12px; color: var(--muted); text-align: right; font-variant-numeric: tabular-nums; }
  .arow.off input { opacity: .3; pointer-events: none; }
  .tg { position: relative; width: 34px; height: 20px; border-radius: 999px; background: var(--surface-3); border: 0; cursor: pointer; transition: background .2s; padding: 0; }
  .tg::after { content: ""; position: absolute; top: 3px; left: 3px; width: 14px; height: 14px; border-radius: 50%; background: #fff; transition: transform .2s; }
  .tg.on { background: var(--accent); }
  .tg.on::after { transform: translateX(14px); }
  .trow { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
  .trow .l { display: block; margin: 0; font-size: 12.5px; font-weight: 600; color: var(--text-2); }
  .sfx { display: flex; gap: 6px; }
  .sfx select { flex: 1; }
  .go { padding: 16px 18px; background: linear-gradient(180deg, transparent, rgba(30, 112, 240, .05)); }
  .go .btn { width: 100%; }
  .go .hint { text-align: center; }
  /* Hasil */
  .res { display: grid; gap: 8px; }
  .clip { display: flex; align-items: center; gap: 12px; padding: 10px 10px 10px 14px; border: 1px solid var(--border); border-radius: 12px; background: var(--surface-2); }
  .clip .ci { flex: none; width: 34px; height: 34px; display: grid; place-items: center; border-radius: 9px; background: rgba(139, 92, 246, .14); color: #b69cff; }
  .clip .ci .i { width: 16px; height: 16px; }
  .clip .tx { flex: 1; min-width: 0; }
  .clip b { display: block; font-size: 13.5px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .clip small { display: block; margin-top: 2px; font-size: 12px; color: var(--muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .run { padding: 12px 14px; border: 1px solid var(--border); border-radius: 12px; background: var(--surface-2); }
  .run .rh { display: flex; justify-content: space-between; gap: 10px; font-size: 13px; }
  .run .rh span { color: var(--muted); font-variant-numeric: tabular-nums; }
  .run .bar { height: 5px; margin-top: 9px; border-radius: 999px; background: var(--surface-3); overflow: hidden; }
  .run .bar i { display: block; height: 100%; background: var(--accent); transition: width .4s; }
  .run.err { border-color: rgba(229, 72, 77, .35); color: #ff8a80; font-size: 13px; }
  .none { padding: 26px 12px; text-align: center; font-size: 13px; color: var(--muted); }
  /* Daftar clip film */
  .lhead { display: flex; align-items: flex-end; justify-content: space-between; gap: 16px; margin: 4px 2px 18px; flex-wrap: wrap; }
  .lhead h1 { font-size: 24px; margin: 4px 0; }
  .lhead p { margin: 0; font-size: 13px; color: var(--muted); max-width: 560px; line-height: 1.5; }
  .films { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 14px; }
  .film-card { display: block; border: 1px solid var(--border); border-radius: 14px; background: var(--surface); overflow: hidden; color: var(--text); text-decoration: none;
    transition: border-color .15s, transform .15s; }
  .film-card:hover { border-color: var(--border-strong); transform: translateY(-1px); }
  .film-card img, .film-card .ph { display: block; width: 100%; aspect-ratio: 16 / 9; object-fit: cover; background: var(--surface-3); }
  .film-card .b { padding: 10px 12px 12px; }
  .film-card b { display: block; font-size: 13.5px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .film-card small { font-size: 12px; color: var(--muted); }
  @media (max-width: 900px) {
    /* Satu kolom: footage → pengaturan → hasil (urutan alur kerja) */
    .grid { display: flex; flex-direction: column; }
    .main { display: contents; }
    .s-foot { order: 1; }
    .panel { order: 2; position: static; width: 100%; }
    .s-res { order: 3; width: 100%; }
    .s-foot { width: 100%; }
  }
  @media (max-width: 520px) {
    .file { grid-template-columns: 56px minmax(0, 1fr) auto; }
    .file .th { width: 56px; height: 34px; }
    .arow { grid-template-columns: 84px 34px minmax(0, 1fr) 36px; gap: 8px; }
  }
</style>
</head>
<body>
<div class="wrap film">
  <header class="topbar">
    <a class="back" href="<?= $id ? 'film.php' : 'index.php' ?>" title="Kembali" aria-label="Kembali"><?= icon('arrow-left') ?></a>
    <a class="brand" href="index.php"><img src="assets/logo-96.png" alt=""><span><b>Bisa</b>Clip</span></a>
  </header>

<?php if (!$id): ?>
  <div class="lhead">
    <div><div class="eyebrow">Clip film</div><h1>Clip dari footage film sendiri</h1>
      <p>Suara dari footage utama, visual dari footage clip yang disusun AI, dibuka dengan footage hook. Hasilnya bisa diedit di editor clip.</p></div>
    <button class="btn primary" id="new"><?= icon('plus') ?> Clip film baru</button>
  </div>
  <div id="films"><div class="empty"><span class="spin"></span></div></div>
<?php else: ?>
  <div class="fhead">
    <div class="tt"><div class="eyebrow">Clip film</div>
      <input class="title-in" id="title" maxlength="100" aria-label="Nama clip film">
      <div class="sub">Footage utama jadi suara, footage clip jadi visual, footage hook jadi pembuka.</div></div>
    <div style="display:flex;align-items:center;gap:8px"><span class="ready" id="ready"><i></i><span>Memuat…</span></span>
      <button class="btn sm ghost danger" id="del" title="Hapus clip film" aria-label="Hapus clip film"><?= icon('trash') ?></button></div>
  </div>

  <div class="grid">
    <div class="main">
      <section class="card blk s-foot">
        <div class="blk-h"><h2>Footage</h2><span>MP4 · MOV · MKV · WEBM · AVI</span></div>
        <div class="srcs">
          <?php foreach ([
              ['main', '1', 'Footage utama', 'Suaranya (dialog / narasi) dipakai sebagai voice clip', false],
              ['hook', '2', 'Footage hook', '3,5 detik pertama jadi pembuka, lalu transisi ke clip', true],
              ['clip', '3', 'Footage clip', 'Bahan visual yang dipilih & disusun AI · bisa banyak file', false],
          ] as [$role, $n, $name, $desc, $opt]): ?>
          <div class="src" data-role="<?= $role ?>">
            <div class="src-h"><span class="num"><?= $n ?></span>
              <div class="t"><b><?= $name ?></b><?= $opt ? '<span class="opt">Opsional</span>' : '' ?><small><?= $desc ?></small></div>
              <label class="btn sm" data-drop="<?= $role ?>"><?= icon($role === 'clip' ? 'plus' : 'upload') ?> <span>Unggah</span>
                <input type="file" accept="video/*,.mkv,.avi,.m4v" <?= $role === 'clip' ? 'multiple' : '' ?> hidden></label>
            </div>
            <div class="files" data-list="<?= $role ?>"></div>
          </div>
          <?php endforeach ?>
        </div>
      </section>

      <section class="card blk s-res">
        <div class="blk-h"><h2>Hasil</h2><span id="res-count"></span></div>
        <div class="res" id="builds"></div>
      </section>
    </div>

    <aside class="card panel">
      <div class="grp">
        <div class="grp-t">Clip</div>
        <div class="fld"><span class="l">Mode</span>
          <div class="seg" data-set="mode"><button type="button" data-v="whole">Footage utuh</button><button type="button" data-v="find">Cari momen</button></div>
          <div class="hint" id="mode-hint"></div>
          <div class="inl" id="find-opts">
            <select class="input" data-set-sel="count" aria-label="Jumlah clip"><?php foreach (range(1, 8) as $n): ?><option value="<?= $n ?>"><?= $n ?> clip</option><?php endforeach ?></select>
            <select class="input" data-set-sel="target" aria-label="Durasi per clip"><?php foreach (FILM_TARGETS as $n): ?><option value="<?= $n ?>">± <?= $n ?> detik</option><?php endforeach ?></select>
          </div>
        </div>
        <div class="fld"><span class="l">Visual</span>
          <div class="seg" data-set="clip_mode"><button type="button" data-v="mix">Mix adegan</button><button type="button" data-v="single">Satu adegan utuh</button></div>
          <div class="hint" id="visual-hint"></div>
        </div>
      </div>
      <div class="grp">
        <div class="grp-t">Tampilan</div>
        <div class="fld"><span class="l">Rasio</span>
          <div class="seg wrap6" data-set="ratio"><?php foreach (['full' => '9:16', '4:5' => '4:5', '1:1' => '1:1', '3:4' => '3:4', '4:3' => '4:3', '16:9' => '16:9'] as $k => $n): ?><button type="button" data-v="<?= $k ?>"><?= $n ?></button><?php endforeach ?></div>
        </div>
        <div class="fld" id="bg-opts"><span class="l">Background</span>
          <div class="seg" data-set="bg"><button type="button" data-v="blur">Blur</button><button type="button" data-v="solid">Hitam</button></div>
        </div>
      </div>
      <div class="grp">
        <div class="grp-t">Audio</div>
        <div class="arow" data-vol="clip"><span>Footage clip</span><button type="button" class="tg" data-tg="clip_on" aria-label="Suara footage clip"></button>
          <input type="range" min="0" max="100" step="1" data-range="clip_vol" aria-label="Volume footage clip"><span class="v"></span></div>
        <div class="arow" data-vol="hook"><span>Footage hook</span><button type="button" class="tg" data-tg="hook_on" aria-label="Suara footage hook"></button>
          <input type="range" min="0" max="100" step="1" data-range="hook_vol" aria-label="Volume footage hook"><span class="v"></span></div>
        <div class="fld" style="margin-top:14px"><span class="l">SFX transisi hook</span>
          <div class="sfx"><select class="input" data-set-sel="tr_sfx" aria-label="SFX transisi hook"><?php foreach (FILM_TR_SFX as $k => $n): ?><option value="<?= $k ?>"><?= $n ?></option><?php endforeach ?></select>
            <button type="button" class="btn sm" id="sfx-play" title="Dengar"><?= icon('play') ?></button></div>
        </div>
        <div class="hint">Semua volume tetap bisa diubah di editor.</div>
      </div>
      <div class="grp">
        <div class="grp-t">Teks</div>
        <div class="fld"><label class="l" for="headline">Headline</label>
          <input class="input" id="headline" maxlength="120" placeholder="Kosongkan = dibuat AI" style="padding:9px 12px;font-size:13.5px"></div>
        <div class="fld"><span class="l">Bahasa</span>
          <div class="seg" data-set="lang"><button type="button" data-v="id">Indonesia</button><button type="button" data-v="en">English</button></div></div>
        <div class="fld trow"><div><span class="l">Penutup ala trailer</span><div class="hint" style="margin-top:2px">Judul / logo film di akhir clip</div></div>
          <button type="button" class="tg" data-tg="end_card" aria-label="Penutup ala trailer"></button></div>
      </div>
      <div class="go">
        <button class="btn primary lg" id="build"><?= icon('scissors') ?> Buat clip film</button>
        <div class="hint" id="build-hint"></div>
      </div>
    </aside>
  </div>
<?php endif ?>
</div>

<script src="assets/common.js?v=<?= filemtime(__DIR__ . '/assets/common.js') ?>"></script>
<script>
const FID = <?= json_encode($id) ?>;
const fmtD = s => { s = Math.round(s || 0); return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0'); };
const fmtW = t => new Date(t * 1000).toLocaleString('id-ID', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });

if (!FID) {
  $('new').onclick = async () => {
    try { const d = await api('film_create', {}); location.href = 'film.php?id=' + d.id; } catch (e) { toast(e.message); }
  };
  let films = [];
  const paintFilms = () => {
    $('films').innerHTML = films.length ? `<div class="films">${films.map(f => `<a class="film-card has-del" href="film.php?id=${f.id}">
      ${cardDelBtn(f.id, 'Hapus clip film')}${f.thumb ? `<img src="${esc(f.thumb)}" alt="" loading="lazy">` : '<span class="ph"></span>'}
      <div class="b"><b>${esc(f.title)}</b><small>${f.clips} footage clip · ${f.builds ? 'dibuat ' + f.builds + 'x' : 'belum dibuat'} · ${fmtW(f.updated_at)}</small></div></a>`).join('')}</div>`
      : '<div class="card none" style="padding:48px 16px"><b style="display:block;color:var(--text);margin-bottom:4px">Belum ada clip film</b>Klik "Clip film baru" untuk mulai.</div>';
  };
  api('film_list').then(d => { films = d.films; paintFilms(); }).catch(e => toast(e.message));
  onCardDelete($('films'), async (id, card) => {
    const f = films.find(x => x.id === id);
    if (!f || !await bcConfirm({ title: `Hapus "${f.title}"?`, text: 'Semua footage yang diunggah ke clip film ini ikut dihapus permanen. Video yang sudah dibuat tetap ada di Clip Studio.' })) return;
    card.style.opacity = '.5';
    try { await api('film_delete', { id }); films = films.filter(x => x.id !== id); paintFilms(); toast('Clip film dihapus'); }
    catch (e) { card.style.opacity = ''; toast(e.message); }
  });
} else {
  const CHUNK = 8 * 1024 * 1024;
  const BUSY = ['uploading', 'queued', 'analyzing'];
  let S = null, D = null, uploads = {}, timer = 0, saveT = 0;

  function fileRow(f, role) {
    const busy = BUSY.includes(f.status);
    const meta = f.status === 'error' ? `<div class="m err"><span>${esc(f.error || 'Gagal diproses')}</span></div>`
      : busy ? `<div class="m"><span class="spin" style="width:10px;height:10px;flex:none"></span><span>${esc(f.stage || 'Memproses…')}${f.progress ? ` · ${Math.round(f.progress)}%` : ''}</span></div>`
      : role === 'main' && !f.lines ? `<div class="m warn">${ic('volume-x')}<span>${fmtD(f.duration)} · Tanpa ucapan, subtitle tidak bisa dibuat</span></div>`
      : `<div class="m ok">${ic('check')}<span>${fmtD(f.duration)} · ${role === 'main' ? f.lines + ' kalimat' : role === 'clip' ? f.scenes + ' adegan' : 'siap'}</span></div>`;
    return `<div class="file">${f.thumb ? `<img class="th" src="${esc(f.thumb)}" alt="">` : '<span class="th"></span>'}
      <div style="min-width:0"><div class="n">${role === 'clip' ? `<span class="code">${f.code}</span>` : ''}${esc(f.name)}</div>${meta}</div>
      <div class="acts">${f.status === 'error' ? `<button class="btn sm ghost" data-retry="${f.fid}" title="Proses ulang" aria-label="Proses ulang">${ic('refresh')}</button>` : ''}
        <button class="btn sm ghost danger" data-del="${f.fid}" title="Hapus" aria-label="Hapus">${ic('trash')}</button></div></div>`;
  }
  const upRow = u => `<div class="file"><span class="th"></span><div style="min-width:0"><div class="n">${esc(u.name)}</div>
    <div class="m"><span class="mini-bar"><i style="width:${u.pct}%"></i></span><span>Mengunggah ${Math.round(u.pct)}%</span></div></div><div></div></div>`;

  function paint() {
    if (!D) return;
    if (document.activeElement !== $('title')) $('title').value = D.film.title;
    for (const role of ['main', 'hook', 'clip']) {
      const list = role === 'clip' ? D.clips : D[role] ? [D[role]] : [];
      const ups = Object.values(uploads).filter(u => u.role === role && !list.some(f => f.fid === u.fid));
      const box = document.querySelector(`.src[data-role="${role}"]`);
      box.querySelector('.files').innerHTML = list.map(f => fileRow(f, role)).join('') + ups.map(upRow).join('');
      box.querySelector('.empty-src')?.remove();
      if (!list.length && !ups.length) box.insertAdjacentHTML('beforeend', `<div class="empty-src">Tarik video ke sini atau klik ${role === 'clip' ? 'Tambah' : 'Unggah'}</div>`);
      box.classList.toggle('done', list.length > 0 && list.every(f => f.status === 'done'));
      box.querySelector('[data-drop] span').textContent = role === 'clip' ? 'Tambah' : list.length ? 'Ganti' : 'Unggah';
    }
    paintSettings();
    const busyFile = [D.main, D.hook, ...D.clips].some(f => f && BUSY.includes(f.status)) || Object.keys(uploads).length;
    const running = D.builds.some(b => ['queued', 'converting'].includes(b.status));
    const hint = !D.main ? 'Unggah footage utama dulu' : !D.clips.length ? 'Unggah minimal satu footage clip'
      : busyFile ? 'Menunggu footage selesai diproses…' : running ? 'Clip sedang dibuat…' : '';
    $('build').disabled = !!hint;
    $('build-hint').textContent = hint || 'AI menyusun visual, lalu clip siap dibuka di editor';
    const rd = $('ready');
    rd.className = 'ready ' + (hint ? (busyFile || running ? 'busy' : '') : 'ok');
    rd.lastElementChild.textContent = running ? 'Sedang dibuat' : busyFile ? 'Memproses footage' : hint ? 'Belum lengkap' : 'Siap dibuat';
    paintBuilds();
  }

  function paintBuilds() {
    // Proses yang berjalan, error terbaru (kalau setelahnya belum ada yang berhasil), lalu semua clip jadi (terbaru di atas)
    const active = D.builds.filter(b => ['queued', 'converting'].includes(b.status));
    const lastOk = D.builds.findIndex(b => b.status === 'done' && b.items.length);
    const lastErr = D.builds.findIndex(b => b.status === 'error');
    const clips = D.builds.filter(b => b.status === 'done').flatMap(b => b.items.map(it => ({ ...it, b })));
    $('res-count').textContent = clips.length ? clips.length + ' clip' : '';
    $('builds').innerHTML = active.map(b => `<div class="run"><div class="rh"><b>${esc(b.stage || 'Menunggu…')}</b><span>${Math.round(b.progress)}%</span></div>
        <div class="bar"><i style="width:${b.progress}%"></i></div></div>`).join('')
      + (lastErr >= 0 && (lastOk < 0 || lastErr < lastOk) && !active.length ? `<div class="run err">Gagal membuat clip: ${esc(D.builds[lastErr].error || 'tidak diketahui')}</div>` : '')
      + clips.map(it => `<div class="clip"><span class="ci">${ic('film')}</span><div class="tx"><b>${esc(it.title)}</b>
          <small>${fmtD(it.dur)} · ${it.b.mode === 'find' ? 'Cari momen' : 'Footage utuh'} · ${fmtW(it.b.at)}${it.hook ? ' · ' + esc(it.hook) : ''}</small></div>
          <a class="btn sm primary" href="editor.php?project=${it.b.project_id}&item=${it.iid}">${ic('pencil')} Buka editor</a></div>`).join('')
      || (!active.length ? '<div class="none">Hasil clip film muncul di sini.</div>' : '');
  }

  function paintSettings() {
    const s = S;
    document.querySelectorAll('[data-set]').forEach(g => g.querySelectorAll('button').forEach(b => b.classList.toggle('on', String(s[g.dataset.set]) === b.dataset.v)));
    document.querySelectorAll('[data-set-sel]').forEach(el => { el.value = s[el.dataset.setSel]; });
    $('find-opts').hidden = s.mode !== 'find';
    $('mode-hint').textContent = s.mode === 'find' ? 'Footage utama panjang: AI memilih momen terbaik.' : 'Seluruh footage utama jadi 1 clip.';
    $('visual-hint').textContent = s.clip_mode === 'single' ? 'AI mencari titik mulai yang pas setelah hook, lalu diputar terus.' : 'Potongan adegan berganti mengikuti tiap kalimat.';
    $('bg-opts').hidden = s.ratio === 'full';
    for (const k of ['clip', 'hook']) {
      const on = s[k + '_on'], row = document.querySelector(`[data-vol="${k}"]`);
      row.classList.toggle('off', !on);
      row.querySelector('.tg').classList.toggle('on', on);
      row.querySelector('input').value = s[k + '_vol'];
      row.querySelector('.v').textContent = on ? s[k + '_vol'] + '%' : 'Mati';
    }
    document.querySelector('[data-tg="end_card"]').classList.toggle('on', !!s.end_card);
    if (document.activeElement !== $('headline')) $('headline').value = s.headline;
  }

  const save = (delay = 0) => {
    clearTimeout(saveT);
    saveT = setTimeout(() => api('film_update', { id: FID, settings: S }).catch(e => toast(e.message)), delay);
  };
  document.querySelectorAll('[data-set]').forEach(g => g.addEventListener('click', e => {
    const b = e.target.closest('button[data-v]');
    if (!b) return;
    S[g.dataset.set] = b.dataset.v; paintSettings(); save();
  }));
  document.querySelectorAll('[data-set-sel]').forEach(el => el.onchange = () => { S[el.dataset.setSel] = el.dataset.setSel === 'tr_sfx' ? el.value : +el.value; save(); });
  document.querySelectorAll('[data-tg]').forEach(b => b.onclick = () => { S[b.dataset.tg] = !S[b.dataset.tg]; paintSettings(); save(); });
  document.querySelectorAll('[data-range]').forEach(r => r.oninput = () => { S[r.dataset.range] = +r.value; paintSettings(); save(400); });
  $('headline').oninput = () => { S.headline = $('headline').value; save(600); };
  $('title').onchange = () => api('film_update', { id: FID, title: $('title').value }).then(load).catch(e => toast(e.message));
  let sfxAudio = null;
  $('sfx-play').onclick = () => {
    if (S.tr_sfx === 'none') return toast('Tanpa SFX');
    sfxAudio?.pause();
    sfxAudio = new Audio('previews/sfx/' + S.tr_sfx + '.wav');
    sfxAudio.play().catch(() => toast('Tidak bisa memutar suara.'));
  };

  async function load() {
    clearTimeout(timer);
    try {
      D = await api('film_get', null, '&id=' + FID);
      if (!S) S = { ...D.film.settings };
      paint();
    } catch (e) { toast(e.message); }
    const busy = !D || [D.main, D.hook, ...D.clips].some(f => f && BUSY.includes(f.status)) || D.builds.some(b => ['queued', 'converting'].includes(b.status));
    if (busy && !Object.keys(uploads).length) timer = setTimeout(load, 2500);
  }

  /* Unggah per potongan 8 MB ke campaign_upload dengan peran file */
  async function upload(files, role) {
    for (const file of files) {
      const key = Math.random().toString(36).slice(2);
      uploads[key] = { name: file.name, pct: 0, fid: '', role };
      paint();
      const total = Math.max(1, Math.ceil(file.size / CHUNK));
      try {
        for (let i = 0; i < total; i++) {
          const fd = new FormData();
          fd.append('id', FID); fd.append('idx', i); fd.append('total', total); fd.append('name', file.name); fd.append('size', file.size); fd.append('role', role);
          if (uploads[key].fid) fd.append('fid', uploads[key].fid);
          fd.append('chunk', file.slice(i * CHUNK, (i + 1) * CHUNK), 'chunk');
          const res = await fetch('api.php?action=campaign_upload', { method: 'POST', body: fd });
          const d = await res.json().catch(() => ({ error: 'Respons server tidak valid.' }));
          if (!res.ok || d.error) throw new Error(d.error || 'Unggah gagal.');
          uploads[key].fid = d.fid;
          uploads[key].pct = (i + 1) / total * 100;
          paint();
        }
      } catch (err) { toast(`${file.name}: ${err.message}`); }
      delete uploads[key];
      await load();
    }
  }
  const isVideo = x => /^video\//.test(x.type) || /\.(mkv|avi|m4v)$/i.test(x.name);
  document.querySelectorAll('.src').forEach(box => {
    const role = box.dataset.role, inp = box.querySelector('input[type=file]');
    inp.onchange = () => { const f = [...inp.files]; inp.value = ''; if (f.length) upload(role === 'clip' ? f : f.slice(0, 1), role); };
    ['dragenter', 'dragover'].forEach(ev => box.addEventListener(ev, e => { e.preventDefault(); box.classList.add('over'); }));
    box.addEventListener('dragleave', e => { if (!box.contains(e.relatedTarget)) box.classList.remove('over'); });
    box.addEventListener('drop', e => {
      e.preventDefault(); box.classList.remove('over');
      const f = [...e.dataTransfer.files].filter(isVideo);
      if (!f.length) return toast('Pilih file video.');
      upload(role === 'clip' ? f : f.slice(0, 1), role);
    });
  });

  document.addEventListener('click', async e => {
    const del = e.target.closest('[data-del]'), retry = e.target.closest('[data-retry]');
    try {
      if (del) {
        if (!await bcConfirm({ title: 'Hapus footage ini?', text: 'File footage dihapus dari clip film ini.' })) return;
        await api('campaign_file_delete', { id: FID, fid: del.dataset.del });
        load();
      } else if (retry) {
        await api('campaign_file_retry', { id: FID, fid: retry.dataset.retry });
        load();
      }
    } catch (err) { toast(err.message); }
  });

  $('del').onclick = async () => {
    if (!await bcConfirm({ title: 'Hapus clip film ini?', text: 'Semua footage yang diunggah ikut dihapus permanen. Video yang sudah dibuat tetap ada di Clip Studio.' })) return;
    $('del').disabled = true;
    try { await api('film_delete', { id: FID }); location.href = 'film.php'; } catch (e) { $('del').disabled = false; toast(e.message); }
  };

  $('build').onclick = async () => {
    $('build').disabled = true;
    try {
      clearTimeout(saveT);
      await api('film_update', { id: FID, settings: S });
      await api('film_build', { id: FID });
      toast('Clip film mulai dibuat');
      load();
    } catch (e) { toast(e.message); $('build').disabled = false; }
  };

  load();
}
</script>
</body>
</html>
