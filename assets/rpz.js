// Dialog "Jadwalkan post" ke Repliz atau Unggahin (akun per platform, kalender slot jam upload, urutan, sampul per clip).
// Unggahin (ctx.provider / pilihan terakhir 'ugh'): hanya TikTok; tiap clip diunggah jadi draft lalu dijadwalkan ke jam bulat
// (POST reschedule). Kalau Unggahin menolak (mis. pengaturan TikTok belum dipilih), draft tetap ada & dijadwalkan dari Unggahin.
// Dipakai Studio (satu room clip) dan Room akun (clip dari banyak room clip). Butuh assets/common.js + assets/rpz.css.
// ctx: clips (mode banyak clip), sched(x) = jadwal yang ada, prefer = id akun "a,b", text(x) = judul / caption, src(x) = URL video,
//      poster(x), score(x), projectOf(job) = id room clip, onDone(hasil api).
const RPZ_NAME = { tiktok: 'TikTok', instagram: 'IG Reels', youtube: 'YT Shorts', facebook: 'FB Reels' };
// Tanggal hari ini (zona waktu laptop) dalam format YYYY-MM-DD, sama dengan format tanggal kalender jadwal
const rpzToday = () => { const d = new Date(); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };
const rpzWhen = at => new Date(at * 1000).toLocaleString('id-ID', { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }).replace(/\./g, ':');

async function openRpz(it, ctx) {
  // Dialog langsung muncul dengan tanda memuat (data akun & jadwal diambil dari Repliz, kadang lambat)
  document.getElementById('rz-modal')?.remove();
  const prov = ctx.provider || (() => { try { return localStorage.getItem('rpz-prov'); } catch { return null; } })() || 'repliz';
  const UGH = prov === 'ugh', PN = UGH ? 'Unggahin' : 'Repliz';
  const reopen = p => { try { localStorage.setItem('rpz-prov', p); } catch {} return openRpz(it, { ...ctx, provider: p }); };
  const m = document.createElement('div');
  m.id = 'rz-modal';
  m.className = 'np-modal';
  m.innerHTML = `<div class="np-card rz-card rz-loading${it ? '' : ' rz-wide'}"><div class="spin"></div><b>Memuat akun & jadwal dari ${PN}…</b><button type="button" class="btn ghost sm" data-close>Batal</button></div>`;
  document.body.appendChild(m);
  m.hidden = false;
  requestAnimationFrame(() => m.classList.add('show'));
  let cancelled = false;
  m.addEventListener('click', e => { if (m.querySelector('.rz-loading') && (e.target === m || e.target.closest('[data-close]'))) { cancelled = true; m.remove(); } });
  const fail = msg => { m.remove(); if (msg) toast(msg); };
  let info;
  try { info = await api(UGH ? 'ugh_sched_info' : 'repliz_info', null, '&n=8'); } catch (e) { return cancelled ? null : fail(e.message); }
  if (cancelled) return;
  const other = UGH ? info.repliz_key : info.ugh_key;   // layanan lain juga terhubung → tampilkan pilihan Repliz / Unggahin
  if (!info.key) {
    if (other && !ctx.provider) { m.remove(); return reopen(UGH ? 'repliz' : 'ugh'); }
    fail();
    if (await bcDialog({ title: `Hubungkan ${PN} dulu`, text: UGH ? 'Isi API key Unggahin di Pengaturan → API key (Unggahin → API & MCP).'
      : 'Isi Access Key & Secret Key Repliz di Pengaturan → API key (Repliz → Settings → Public API).', ok: 'Buka Pengaturan' })) location.href = 'settings.php?tab=keys';
    return;
  }
  if (info.error) return fail(info.error);
  if (!info.accounts.length) return fail(UGH ? 'Belum ada akun TikTok aktif di Unggahin.' : 'Belum ada akun TikTok / Instagram / YouTube / Facebook yang terhubung di Repliz.');
  const all = !it;
  const clips = all ? ctx.clips : [it];
  if (all && !clips.length) return fail('Belum ada clip yang selesai dirender.');
  // Clip yang sudah dijadwalkan ke akun lain tetap bisa dijadwalkan lagi ke akun lain di platform mana pun (tidak dikunci)
  const usedBy = {};
  // Clip yang sudah punya jadwal / sudah tayang: ditandai di daftar (bisa dicentang untuk dijadwalkan lagi ke akun lain)
  const schedTag = x => { const n = (ctx.sched(x) || []).filter(t => t.status !== 'error').length;
    return n ? `<span class="rz-was" title="${esc((ctx.sched(x) || []).filter(t => t.status !== 'error').map(t => t.account.name).join(', '))}">Sudah dijadwalkan · ${n} akun</span>` : ''; };
  // Akun terpilih awal: pilihan terakhir (maks. 1 per platform), selain platform terkunci
  const accById = id => info.accounts.find(a => a.id === id);
  const targets = [];
  // Akun tujuan bawaan: dari room akun (ctx.prefer) → akun yang ditautkan ke clip ini → akun terakhir dipakai → semua
  // Clip tertaut ke room akun: akun-akun room itu (nama sama, dinormalkan seperti repliz_room_key())
  const roomKey = a => (a.name || a.username || '').toLowerCase().replace(/[^a-z0-9]+/g, '');
  const linked = (it?.link_rooms?.length ? it.link_rooms : it?.link_room ? [it.link_room] : []).map(r => r.key);
  const inRoom = linked.length ? info.accounts.filter(a => linked.includes(roomKey(a))).map(a => a.id) : [];
  const prefer = ctx.prefer ? ctx.prefer.split(',').filter(Boolean) : inRoom.length ? inRoom : null;
  for (const id of prefer || (info.settings.targets.length ? info.settings.targets : info.accounts.map(a => a.id))) {
    const a = accById(id);
    if (a && !usedBy[a.type] && !targets.some(t => accById(t).type === a.type)) targets.push(id);
  }
  const types = [...new Set(info.accounts.map(a => a.type))];
  const T = ctx.text;
  const cap = it ? T(it) : null;
  const now = () => Date.now() / 1000;
  const DAYN = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
  const fmtLong = at => new Date(at * 1000).toLocaleString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit' }).replace(/\./g, ':');
  const allSlots = info.calendar.flatMap(d => d.slots.map(s => ({ ...s, date: d.date }))).filter(s => s.at > now() + 900);
  const src = ctx.src;
  // Pratinjau: gambar thumbnail dulu, video baru dimuat saat diputar (tidak menahan koneksi browser ke server)
  const pv = x => `<div class="rz-pv" data-pv title="Klik untuk putar / jeda"><video src="${src(x)}" poster="${ctx.poster(x)}" preload="none" muted playsinline loop></video></div>`;
  // Editor sampul (markup): kanvas 9:16 + Frame / Gambar / Otomatis + slider frame & zoom
  const coverHtml = x => `<div class="rz-cv" data-cv title="Geser naik / turun · scroll untuk zoom"><canvas width="720" height="1280"></canvas><i class="rz-cv-g"><span>Tampil di grid profil</span></i><span class="rz-cv-auto" hidden>Sampul dipilih otomatis oleh TikTok / Instagram / YouTube</span></div>
    <div class="seg" data-cvm><button type="button" data-m="frame" class="on">Frame</button><button type="button" data-m="image">Gambar</button><button type="button" data-m="auto">Otomatis</button></div>
    <label class="rz-cv-row" data-cv-trow><span>Frame <b data-cv-tl>0:01.5</b></span><input type="range" data-cv-t min="0" max="1" step="0.04" value="1.5"></label>
    <div class="rz-cv-up" data-cv-urow hidden><label class="btn ghost sm">${ic('upload')} Pilih gambar<input type="file" accept="image/*" data-cv-file hidden></label></div>
    <label class="rz-cv-row" data-cv-zrow><span>Zoom <button type="button" class="btn ghost sm" data-cv-reset style="padding:0 6px;font-size:10.5px">Reset posisi</button></span><input type="range" data-cv-z min="1" max="3" step="0.01" value="1"></label>
    <label class="rz-cv-row" data-cv-yrow><span>Posisi <em style="font-style:normal">▲ naik · turun ▼</em></span><input type="range" data-cv-y min="-1" max="1" step="0.005" value="0"></label>
    <div class="rz-cv-hint">Geser gambar naik / turun (drag) atau pakai slider Posisi. Area di antara garis putus-putus = yang terlihat di grid profil.</div>
    <video data-cv-v src="${src(x).replace(/#.*/, '')}" preload="auto" muted playsinline hidden></video>`;
  const st = { date: null, at: null, custom: false, overrides: {}, off: new Set(all && ctx.preOff ? clips.filter(ctx.preOff).map(x => x.job_id) : []), mode: 'slot', gap: 3, order: clips.map(x => x.job_id), covers: {}, manual: new Set() };
  // Waktu clip yang diatur manual (Jam lain…) tetap dipertahankan saat waktu mulai / akun / urutan berubah
  const resetOv = () => { st.overrides = Object.fromEntries(Object.entries(st.overrides).filter(([j]) => st.manual.has(j))); };
  const dtLocal = at => { const d = new Date(at * 1000); d.setMinutes(d.getMinutes() - d.getTimezoneOffset()); return d.toISOString().slice(0, 16); };
  st.acc = Object.fromEntries(types.map(ty => [ty, usedBy[ty] ? null : targets.find(id => accById(id).type === ty) || null]));
  const ordered = () => st.order.map(id => clips.find(x => x.job_id === id));

  m.innerHTML = `<form class="np-card rz-card${all ? ' rz-wide' : ''}" role="dialog" aria-modal="true" autocomplete="off">
    <div class="rz-head"><div><h3>${all ? 'Jadwalkan post' : esc(cap.title || 'Jadwalkan posting')}</h3>
      ${other ? `<div class="seg rz-prov" role="group" aria-label="Jadwalkan lewat"><button type="button" data-prov="repliz" class="${UGH ? '' : 'on'}">Repliz</button><button type="button" data-prov="ugh" class="${UGH ? 'on' : ''}">Unggahin</button></div>` : ''}
      ${(info.rkeys || []).length > 1 ? `<label class="rz-kswitch" title="Akun Repliz yang dimuat (default). Bisa juga diatur di Pengaturan → API key.">Repliz
        <select data-rkey>${[...info.rkeys.map(k => [k.id, k.label]), ['', 'Semua akun Repliz']].map(([v, l]) => `<option value="${esc(v)}"${v === info.rdefault ? ' selected' : ''}>${esc(l)}</option>`).join('')}</select></label>` : ''}
</div>
      <button type="button" class="np-x" data-close aria-label="Tutup">${ic('x')}</button></div>
    <div class="rz-cols">
      <aside class="rz-side">
        <div class="rz-blk"><div class="rz-lbl">Akun tujuan <em>1 akun per platform</em></div><div class="rz-accts" data-accts></div></div>
        <div class="rz-blk"><div class="rz-lbl">${all ? 'Mulai tayang' : 'Waktu tayang'}<em><a href="calendar.php" target="_blank" title="Buka Kalender upload: semua jadwal Repliz per tanggal">Kalender ↗</a></em></div>
          <div class="rz-cal" data-days></div>
          <div class="rz-slots" data-slots></div>
        </div>
        ${UGH ? `<div class="rz-blk rz-ughnote">Lewat <b>Unggahin</b> (workspace ${esc(info.workspace || '')}): video diunggah jadi draft TikTok lalu dijadwalkan ke <b>jam bulat</b> (mis. 19.30 → 19.00).
          ${info.can_schedule ? 'Kalau Unggahin minta pengaturan TikTok dipilih dulu, draft tetap tersimpan dan bisa dijadwalkan dari Unggahin.' : 'Key Unggahin ini bukan admin, jadi clip hanya masuk sebagai draft: jadwalkan dari Unggahin.'}</div>` : ''}
        ${all ? `<div class="rz-blk"><div class="rz-lbl">Jarak antar clip</div><select class="input sm" data-mode><option value="slot">1 clip per slot jam upload</option>
          ${[2, 3, 4, 6, 12, 24].map(h => `<option value="${h}">Setiap ${h} jam</option>`).join('')}</select></div>` : ''}
      </aside>
      <div class="rz-main">
        ${all ? `<div class="rz-main-h"><div><b>Ringkasan</b><small data-count></small></div><label class="rz-sel"><input type="checkbox" data-all checked> Pilih semua</label></div>
          <div class="rz-list" data-sum></div>`
        : `<div class="rz-one${UGH ? ' rz-nocv' : ''}">${UGH ? '' : `<div class="rz-cover" data-cover>${coverHtml(it)}
          </div>`}<div class="rz-fields"><label for="rz-desc">Caption <em>${UGH ? 'TikTok' : 'TikTok · Reels'}</em></label>
            <textarea class="input" id="rz-desc" rows="9" maxlength="2200">${esc((it.own ? [cap.caption || cap.title] : [cap.title, cap.caption, (cap.hashtags || []).join(' ')]).filter(Boolean).join('\n\n'))}</textarea>
            <div class="rz-yt"${UGH ? ' hidden' : ''}><label for="rz-yt">Judul YouTube Shorts</label><input class="input" id="rz-yt" maxlength="100" value="${esc(cap.title || '')}"></div></div></div>`}
      </div>
    </div>
    <div class="rz-foot"><span class="rz-foot-note" data-note></span><button type="button" class="btn ghost" data-close>Batal</button>
      <button type="submit" class="btn primary" id="rz-go">${ic('calendar')} Jadwalkan</button></div>
  </form>`;
  const $m = s => m.querySelector(s);
  const sel = () => Object.values(st.acc).filter(Boolean);
  const taken = at => (info.taken[at] || []).some(a => sel().includes(a));
  const pick = s => { st.at = s.at; st.date = s.date; st.custom = false; };
  pick(allSlots.find(s => !taken(s.at)) || allSlots[0] || { at: Math.ceil(now() / 3600) * 3600 + 3600, date: info.calendar[0].date });

  /* Pemilih akun per platform: baris per platform (akun terpilih + foto profil), klik → daftar yang bisa dicari.
     Cocok untuk puluhan akun: cari nama / @username, ↑ ↓ Enter, Esc; "Jangan posting ke …" = lewati platform itu. */
  const initials = a => esc((a.name || a.username || '?').replace(/[^\p{L}\p{N} ]/gu, '').trim().split(/\s+/).map(w => w[0]).join('').slice(0, 2).toUpperCase() || '?');
  // Beberapa akun Repliz (kantor, pribadi, …): tiap akun media sosial diberi label akun Repliz pemiliknya
  const multiKey = new Set(info.accounts.map(a => a.kid)).size > 1;
  const kTag = a => multiKey && a.klabel ? `<span class="rz-ktag">${esc(a.klabel)}</span>` : '';
  const avatar = (a, cls = 'rz-av') => `<span class="${cls}">${a.picture ? `<img src="${esc(a.picture)}" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()">` : ''}<i>${initials(a)}</i></span>`;
  function paintAccounts() {
    $m('[data-accts]').innerHTML = types.map(ty => {
      const list = info.accounts.filter(a => a.type === ty), a = st.acc[ty] && accById(st.acc[ty]);
      const head = `<small>${pfIcon(ty)}${RPZ_NAME[ty] || ty} · ${list.length} akun</small>`;
      if (usedBy[ty]) return `<div class="rz-acct lock">
        <div class="rz-acct-btn" title="Satu clip hanya untuk satu akun per platform">${head}<span class="rz-acct-v"><em>Sudah dijadwalkan ke ${esc(usedBy[ty].name)}</em></span></div></div>`;
      return `<div class="rz-acct${a ? '' : ' none'}">
        <button type="button" class="rz-acct-btn" data-pick="${ty}" aria-haspopup="listbox">${head}
          <span class="rz-acct-v">${a ? `${avatar(a)}<b>${esc(a.name || a.username)}</b>${a.username ? `<em>@${esc(a.username.replace(/^@/, ''))}</em>` : ''}${kTag(a)}` : '<em>Tidak diposting</em>'}</span>
          <span class="rz-caret">▾</span></button></div>`;
    }).join('');
  }
  let pop = null;
  const closePop = () => { pop?.remove(); pop = null; };
  function openPop(ty, anchor) {
    closePop();
    const list = info.accounts.filter(a => a.type === ty).sort((x, y) => (x.id === st.acc[ty] ? -1 : y.id === st.acc[ty] ? 1 : 0) || (x.name || x.username).localeCompare(y.name || y.username));
    pop = document.createElement('div');
    pop.className = 'rz-pop';
    pop.innerHTML = `<input class="rz-pop-q" placeholder="Cari akun ${RPZ_NAME[ty] || ty}…" aria-label="Cari akun"><div class="rz-pop-list" role="listbox"></div>`;
    const side = $m('.rz-side');
    side.appendChild(pop);
    // Posisi: tepat di bawah baris platform (di dalam kolom kiri yang bisa digulir)
    const r = anchor.getBoundingClientRect(), sr = side.getBoundingClientRect();
    pop.style.top = `${r.bottom - sr.top + side.scrollTop + 4}px`;
    pop.style.left = `${r.left - sr.left}px`;
    pop.style.width = `${r.width}px`;
    let hi = 0;
    const paint = () => {
      const q = pop.querySelector('.rz-pop-q').value.trim().toLowerCase();
      const items = [{ id: '', none: true }, ...list.filter(a => !q || `${a.name} ${a.username} ${a.klabel || ''}`.toLowerCase().includes(q))];
      hi = Math.min(hi, items.length - 1);
      pop.querySelector('.rz-pop-list').innerHTML = items.map((a, i) => a.none
        ? `<button type="button" class="rz-opt rz-opt-none${i === hi ? ' hi' : ''}" data-opt="" role="option"><span class="rz-av"><i>–</i></span><b>Jangan posting ke ${RPZ_NAME[ty] || ty}</b>${!st.acc[ty] ? '<span class="rz-ok">✓</span>' : ''}</button>`
        : `<button type="button" class="rz-opt${i === hi ? ' hi' : ''}" data-opt="${a.id}" role="option">${avatar(a)}<span class="rz-opt-t"><b>${esc(a.name || a.username)}</b>${a.username ? `<em>@${esc(a.username.replace(/^@/, ''))}</em>` : ''}</span>${kTag(a)}${st.acc[ty] === a.id ? '<span class="rz-ok">✓</span>' : ''}</button>`).join('')
        + (items.length === 1 && q ? `<div class="rz-pop-empty">Tidak ada akun "${esc(q)}"</div>` : '');
      pop.querySelector('.rz-opt.hi')?.scrollIntoView({ block: 'nearest' });
      return items;
    };
    let items = paint();
    const choose = id => { st.acc[ty] = id || null; resetOv(); closePop(); repaint(); };
    pop.addEventListener('input', () => { hi = 0; items = paint(); });
    pop.addEventListener('click', e => { const o = e.target.closest('[data-opt]'); if (o) choose(o.dataset.opt); });
    pop.addEventListener('keydown', e => {
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); hi = (hi + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length; items = paint(); }
      else if (e.key === 'Enter') { e.preventDefault(); choose(items[hi]?.id || ''); }
      else if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); closePop(); anchor.focus(); }
    });
    setTimeout(() => pop?.querySelector('.rz-pop-q').focus(), 0);
  }
  m.addEventListener('click', e => {
    const b = e.target.closest('[data-pick]');
    if (b) { e.stopPropagation(); return pop && pop.dataset.ty === b.dataset.pick ? closePop() : (openPop(b.dataset.pick, b), pop.dataset.ty = b.dataset.pick); }
    if (pop && !e.target.closest('.rz-pop')) closePop();
  }, true);
  $m('.rz-side').addEventListener('scroll', () => { if (pop && !pop.contains(document.activeElement)) closePop(); });

  // Kalender mini 2 minggu (Sen–Min): titik = slot jam upload yang masih kosong hari itu
  function paintPicker() {
    const first = new Date(info.calendar[0].date + 'T00:00'), lead = (first.getDay() + 6) % 7;   // mulai dari Senin minggu ini
    const cells = [...Array(lead).fill(null), ...info.calendar];
    while (cells.length % 7) cells.push(null);
    $m('[data-days]').innerHTML = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'].map(n => `<span class="rz-cal-h">${n}</span>`).join('')
      + cells.map((d, i) => {
        if (!d) return '<span class="rz-cal-x"></span>';
        const free = d.slots.filter(s => s.at > now() + 900 && !taken(s.at)).length;
        const today = d.date === rpzToday();
        return `<button type="button" class="rz-cal-d${d.date === st.date ? ' on' : ''}${d.libur ? ' libur' : ''}${free ? '' : ' full'}${today ? ' today' : ''}" data-date="${d.date}"
          title="${today ? 'Hari ini · ' : ''}${new Date(d.date + 'T00:00').toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long' })} · ${free ? free + ' slot kosong' : 'penuh'}">
          ${today ? '<em class="rz-today">Hari ini</em>' : ''}<b>${+d.date.slice(8)}</b><i>${'<s></s>'.repeat(Math.min(free, 3))}</i></button>`;
      }).join('');
    const day = info.calendar.find(d => d.date === st.date);
    $m('[data-slots]').innerHTML = `<label class="rz-slot rz-custom${st.custom ? ' on' : ''}"><b>Jam lain</b><input type="time" data-time value="${st.custom ? new Date(st.at * 1000).toTimeString().slice(0, 5) : ''}" step="300"></label>` + (day?.slots || []).map(s => {
      const past = s.at <= now() + 900, full = !past && taken(s.at);
      return `<button type="button" class="rz-slot${!st.custom && st.at === s.at ? ' on' : ''}${full ? ' full' : ''}" data-at="${s.at}" ${past ? 'disabled' : ''}
        title="${full ? 'Sudah ada jadwal di slot ini untuk akun terpilih' : esc(s.label)}"><b>${s.time.replace(':', '.')}</b><small>${past ? 'lewat' : full ? 'terisi' : esc(s.label)}</small></button>`;
    }).join('');

  }

  // Waktu tiap clip: dari waktu mulai, 1 clip per slot kosong (atau jarak tetap); bisa diubah per clip
  function plan() {
    const used = new Set(Object.values(st.overrides)), out = {};
    let slots = allSlots.filter(s => s.at >= st.at && !taken(s.at) && !used.has(s.at)), k = 0;
    for (const x of ordered()) {
      if (st.off.has(x.job_id)) continue;
      if (st.overrides[x.job_id]) { out[x.job_id] = st.overrides[x.job_id]; continue; }
      if (st.mode === 'slot') {
        if (k === 0) { out[x.job_id] = st.at; slots = slots.filter(s => s.at !== st.at); }
        else { const s = slots.shift(); out[x.job_id] = s ? s.at : (Object.values(out).at(-1) || st.at) + 86400; }
      } else out[x.job_id] = st.at + k * st.gap * 3600;
      k++;
    }
    return out;
  }
  const vsPill = v => v == null ? '' : `<span class="rz-vs ${v >= 80 ? 'hi' : v >= 60 ? 'mid' : ''}" title="Skor potensi viral dari AI (0–100)">${ic('sparkles')}${v}</span>`;
  function paintSum() {
    const accs = sel().length;
    if (!all) {
      $m('[data-note]').innerHTML = accs ? `<b>${fmtLong(st.at)} WIB</b><br><span>${accs} posting · ke ${accs} akun${taken(st.at) ? ' · <em class="rz-warn">jam ini sudah terisi</em>' : ''}</span>` : 'Pilih akun tujuan';
      return;
    }
    const p = plan();
    // Daftar dibuat sekali (pratinjau video tidak dimuat ulang); berikutnya hanya kolom waktu & status yang diperbarui
    if (!$m('[data-sum]').children.length) {
      $m('[data-sum]').innerHTML = clips.map(x => {
        const c = T(x);
        return `<div class="rz-item" data-row="${x.job_id}"><span class="rz-drag" title="Seret untuk mengubah urutan upload" aria-label="Seret untuk mengubah urutan">⋮⋮</span>
          <label class="rz-ck"><input type="checkbox" data-job="${x.job_id}" checked></label><span class="rz-no" data-no></span><div class="rz-pvw">${pv(x)}${UGH ? '' : `<button type="button" class="rz-cvb" data-cvb="${x.job_id}" title="Atur sampul (default: frame detik 1,5)">${ic('image')}Sampul</button>`}</div>
          <div class="rz-it"><b>${esc(c.title || 'Clip')}</b><p>${esc(c.caption || '')}</p><small>${vsPill(ctx.score(x))}${fmtDur(x.end - x.start)}${schedTag(x)}</small></div>
          <div class="rz-it-when" data-w></div></div>`;
      }).join('');
    }
    // Baris mengikuti urutan upload (dipindah, bukan dibuat ulang: pratinjau video tetap); nomor = urutan tayang clip terpilih
    let no = 0;
    for (const x of ordered()) {
      const row = $m(`[data-row="${x.job_id}"]`), off = st.off.has(x.job_id), at = p[x.job_id];
      $m('[data-sum]').appendChild(row);
      row.querySelector('[data-no]').textContent = off ? '–' : ++no;
      row.classList.toggle('off', off);
      row.querySelector('[data-job]').checked = !off;
      const slot = allSlots.find(s => s.at === at), man = st.manual.has(x.job_id);
      row.querySelector('[data-w]').innerHTML = off ? '<span class="rz-skip">Dilewati</span>'
        : `<span class="rz-man"><button type="button" class="rz-tbtn${man ? ' man' : ''}${tp?.dataset.job === x.job_id ? ' open' : ''}" data-tp="${x.job_id}" aria-haspopup="dialog" title="Ubah waktu tayang clip ini">
            ${ic('calendar')}<span><b>${rpzWhen(at)}</b><small>${man ? 'Jam pilihan sendiri' : slot ? esc(slot.label) : 'Jam pilihan'}</small></span><i class="rz-caret">▾</i></button>
          ${man ? `<button type="button" class="rz-mx" data-unman="${x.job_id}" title="Kembali ke jam rekomendasi" aria-label="Kembali ke jam rekomendasi">${ic('x')}</button>` : ''}</span>`;
    }
    const times = Object.values(p);
    $m('[data-all]').checked = !st.off.size;
    $m('[data-count]').textContent = `${times.length} dari ${clips.length} clip dipilih`;
    $m('[data-note]').innerHTML = times.length
      ? `<b>${times.length * accs} posting</b> · ${times.length} clip × ${accs} akun<br><span>${rpzWhen(Math.min(...times))} – ${rpzWhen(Math.max(...times))}</span>` : 'Belum ada clip dipilih';
    $m('#rz-go').innerHTML = `${ic('calendar')} Jadwalkan ${times.length} clip`;
    $m('#rz-go').disabled = !times.length || !accs;
  }
  /* Pemilih waktu per clip: tab hari (tanpa daftar panjang) → kotak jam rekomendasi hari itu; "Jam lain" di paling atas */
  let tp = null;
  const closeTp = () => { if (!tp) return; const j = tp.dataset.job; tp.remove(); tp = null; $m(`[data-tp="${j}"]`)?.classList.remove('open'); };
  function openTp(job, anchor) {
    closeTp();
    const cur = plan()[job], other = Object.entries(plan()).filter(([j]) => j !== job).map(([, a]) => a);
    const days = info.calendar.filter(d => d.slots.some(s => s.at > now() + 900));
    let day = (allSlots.find(s => s.at === cur) || {}).date || days.find(d => new Date(d.date + 'T00:00') <= new Date(cur * 1000) && new Date(d.date + 'T23:59') >= new Date(cur * 1000))?.date || days[0]?.date;
    tp = document.createElement('div');
    tp.className = 'rz-tp'; tp.dataset.job = job; tp.setAttribute('role', 'dialog'); tp.setAttribute('aria-label', 'Pilih waktu tayang');
    // Urutan: tanggal → jam rekomendasi hari itu → jam custom (cukup isi jam; tanggalnya = tab yang dipilih).
    // Selama jam custom terisi, jam rekomendasi tidak di-highlight (yang aktif kotak custom).
    let custom = st.manual.has(job), tv = custom ? dtLocal(cur).slice(11, 16) : '';
    day ||= dtLocal(cur).slice(0, 10);
    const dayName = dd => (dd === rpzToday() ? 'Hari ini · ' : '') + new Date(dd + 'T00:00').toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long' });
    const shortDay = dd => new Date(dd + 'T00:00').toLocaleDateString('id-ID', { weekday: 'short', day: 'numeric', month: 'short' });
    const markCustom = () => {
      tp.querySelector('.rz-tp-own').classList.toggle('on', custom);
      tp.querySelectorAll('.rz-tp-s').forEach(b => b.classList.toggle('on', !custom && +b.dataset.tpat === cur));
    };
    const paint = () => {
      const d = days.find(x => x.date === day);
      tp.innerHTML = `<div class="rz-tp-h">${ic('calendar')} Tanggal</div>
        <div class="rz-tp-days">${days.map(x => { const dt = new Date(x.date + 'T00:00'), free = x.slots.filter(s => s.at > now() + 900 && !taken(s.at)).length;
          const td = x.date === rpzToday();
          return `<button type="button" class="rz-tp-day${x.date === day ? ' on' : ''}${free ? '' : ' full'}${td ? ' today' : ''}" data-tpday="${x.date}" title="${td ? 'Hari ini' : ''}"><small>${td ? 'Hari ini' : dt.toLocaleDateString('id-ID', { weekday: 'short' })}</small><b>${dt.getDate()}</b></button>`; }).join('')}</div>
        <div class="rz-tp-h rz-tp-sec">${ic('sparkles')} Jam rekomendasi <em>${esc(dayName(day))}</em></div>
        <div class="rz-tp-slots">${(d?.slots || []).map(s => { const past = s.at <= now() + 900, full = taken(s.at), used = other.includes(s.at), on = s.at === cur;
          return `<button type="button" class="rz-tp-s${on && !custom ? ' on' : ''}${used && !on ? ' used' : ''}" data-tpat="${s.at}" ${past || full ? 'disabled' : ''}
            title="${past ? 'Sudah lewat' : full ? 'Sudah ada jadwal di jam ini untuk akun terpilih' : used ? 'Sudah dipakai clip lain di daftar ini' : esc(s.label)}"><b>${s.time.replace(':', '.')}</b><small>${past ? 'lewat' : full ? 'terisi' : used && !on ? 'clip lain' : esc(s.label)}</small></button>`; }).join('') || '<div class="rz-pop-empty">Tidak ada jam rekomendasi.</div>'}</div>
        <div class="rz-tp-own${custom ? ' on' : ''}"><div class="rz-tp-h">${ic('pencil')} Jam custom <em>${esc(shortDay(day))}</em></div>
          <div class="rz-tp-in"><input type="time" data-tpt value="${tv}" step="300" aria-label="Jam tayang custom (${esc(dayName(day))})">
          <button type="button" class="btn primary sm" data-tpok>Pakai</button></div></div>`;
      tp.querySelector('.rz-tp-day.on')?.scrollIntoView({ block: 'nearest', inline: 'center' });
    };
    paint();
    document.body.appendChild(tp);   // di luar kartu dialog (yang punya animasi transform) supaya posisi fixed akurat
    // Posisi tetap di layar: di bawah tombol (atau di atasnya kalau tidak muat), rata kanan dengan tombol
    const r = anchor.getBoundingClientRect(), W = Math.min(340, innerWidth - 16);
    tp.style.width = W + 'px';
    tp.style.left = Math.max(8, Math.min(innerWidth - W - 8, r.right - W)) + 'px';
    const h = tp.offsetHeight;
    tp.style.top = (r.bottom + 6 + h > innerHeight - 8 ? Math.max(8, r.top - 6 - h) : r.bottom + 6) + 'px';
    anchor.classList.add('open');
    const set = (at, manual) => { st.overrides[job] = at; manual ? st.manual.add(job) : st.manual.delete(job); closeTp(); paintSum(); };
    tp.addEventListener('click', e => {
      e.stopPropagation();
      const dd = e.target.closest('[data-tpday]');
      if (dd) { tv = tp.querySelector('[data-tpt]').value || tv; day = dd.dataset.tpday; return paint(); }
      const sb = e.target.closest('[data-tpat]');
      if (sb && !sb.disabled) return set(+sb.dataset.tpat, false);
      if (e.target.closest('[data-tpok]')) {
        const t = tp.querySelector('[data-tpt]').value;
        const at = day && t ? Math.floor(new Date(`${day}T${t}:00`).getTime() / 1000) : 0;
        if (!t) return tp.querySelector('[data-tpt]').focus();
        if (!at || at <= now() + 60) return toast('Jam itu sudah lewat. Pilih waktu yang akan datang.');
        return set(at, true);
      }
    });
    tp.addEventListener('input', e => {
      if (!e.target.matches('[data-tpt]')) return;
      tv = e.target.value; custom = tv !== '';
      markCustom();
    });
    tp.addEventListener('keydown', e => {
      if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); closeTp(); anchor.focus(); }
      if (e.key === 'Enter' && e.target.matches('[data-tpt]')) { e.preventDefault(); tp.querySelector('[data-tpok]').click(); }
    });
  }
  m.addEventListener('click', e => {
    const b = e.target.closest('[data-tp]');
    if (b) { e.stopPropagation(); return tp?.dataset.job === b.dataset.tp ? closeTp() : openTp(b.dataset.tp, b); }
    if (tp && !e.target.closest('.rz-tp')) closeTp();
  }, true);
  $m('[data-sum]')?.addEventListener('scroll', closeTp);
  addEventListener('resize', closeTp);
  const repaint = () => { paintAccounts(); paintPicker(); paintSum(); const y = $m('.rz-yt'); if (y) y.hidden = UGH || !info.accounts.some(a => a.type === 'youtube' && sel().includes(a.id)); };
  m.addEventListener('click', e => { const b = e.target.closest('[data-prov]'); if (b && b.dataset.prov !== prov) { e.stopPropagation(); closeTp?.(); reopen(b.dataset.prov); } }, true);
  repaint();

  const close = () => { closeTp(); m.querySelectorAll('video').forEach(v => v.pause()); m.classList.remove('show'); setTimeout(() => m.remove(), 200); };
  m.addEventListener('click', e => {
    if (e.target === m || e.target.closest('[data-close]')) return close();
    const v = e.target.closest('[data-pv]');
    if (v) {
      // Pratinjau: putar dengan suara, video lain dijeda
      const vid = v.querySelector('video');
      m.querySelectorAll('[data-pv]').forEach(o => { if (o !== v) { o.querySelector('video').pause(); o.classList.remove('playing'); } });
      if (vid.paused) { vid.muted = false; vid.play().catch(() => { vid.muted = true; return vid.play(); }).catch(() => {}); v.classList.add('playing'); } else { vid.pause(); v.classList.remove('playing'); }
      return;
    }
    const d = e.target.closest('.rz-cal-d');
    if (d) {
      const day = info.calendar.find(x => x.date === d.dataset.date), ok = day.slots.filter(s => s.at > now() + 900);
      const s = ok.find(s => !taken(s.at)) || ok[0];
      if (s) pick({ ...s, date: day.date }); else { st.date = day.date; st.custom = true; st.at = Math.max(st.at, Math.ceil(now() / 900) * 900 + 900); }
      resetOv(); return repaint();
    }
    const um = e.target.closest('[data-unman]');
    if (um) { st.manual.delete(um.dataset.unman); delete st.overrides[um.dataset.unman]; return paintSum(); }
    const s = e.target.closest('.rz-slot[data-at]');
    if (s && !s.disabled) { st.at = +s.dataset.at; st.custom = false; resetOv(); return repaint(); }
  });
  m.addEventListener('change', async e => {
    if (e.target.matches('[data-rkey]')) {
      // Ganti akun Repliz default → muat ulang dialog dengan akun & jadwal dari Repliz itu
      e.target.disabled = true;
      try { await api('repliz_key_default', { id: e.target.value }); } catch (err) { toast(err.message); e.target.disabled = false; return; }
      return openRpz(it, ctx);
    }
    const t = e.target;
    if (t.matches('[data-time]') && t.value) {
      const at = Math.floor(new Date(`${st.date}T${t.value}:00`).getTime() / 1000);
      if (at <= now() + 60) { toast('Jam itu sudah lewat.'); return repaint(); }
      st.at = at; st.custom = true; resetOv(); return repaint();
    }
    if (t.matches('[data-mode]')) { st.mode = t.value === 'slot' ? 'slot' : 'gap'; st.gap = +t.value || 3; resetOv(); return paintSum(); }
    if (t.matches('[data-job]')) { t.checked ? st.off.delete(t.dataset.job) : st.off.add(t.dataset.job); return paintSum(); }
    if (t.matches('[data-all]')) { st.off = t.checked ? new Set() : new Set(clips.map(x => x.job_id)); return paintSum(); }
  });
  // Urutan upload: seret baris lewat pegangan ⋮⋮ (baris hanya bisa diseret dari pegangan, supaya klik video / centang / waktu tetap normal)
  if (all) {
    const list = $m('[data-sum]');
    let dragRow = null;
    list.addEventListener('pointerdown', e => { const h = e.target.closest('.rz-drag'); if (h) h.closest('.rz-item').draggable = true; });
    list.addEventListener('dragstart', e => {
      dragRow = e.target.closest('.rz-item');
      if (!dragRow?.draggable) return e.preventDefault();
      e.dataTransfer.effectAllowed = 'move';
      e.dataTransfer.setData('text/plain', dragRow.dataset.row);
      requestAnimationFrame(() => dragRow?.classList.add('dragging'));
    });
    list.addEventListener('dragover', e => {
      if (!dragRow) return;
      e.preventDefault();
      // Sisipkan di atas / bawah baris yang ditunjuk (tengah baris sebagai batas)
      const over = e.target.closest('.rz-item');
      if (!over || over === dragRow) return;
      const r = over.getBoundingClientRect();
      list.insertBefore(dragRow, e.clientY < r.top + r.height / 2 ? over : over.nextSibling);
    });
    const endDrag = () => {
      if (!dragRow) return;
      dragRow.classList.remove('dragging');
      dragRow.draggable = false;
      dragRow = null;
      const next = [...list.querySelectorAll('.rz-item')].map(r => r.dataset.row);
      if (next.join() !== st.order.join()) {
        st.order = next;
        resetOv();   // waktu dihitung ulang mengikuti urutan baru
        paintSum();
      }
    };
    list.addEventListener('drop', e => { e.preventDefault(); endDrag(); });
    list.addEventListener('dragend', endDrag);
  }
  /* Editor sampul: sumber (frame video / gambar upload) digambar ke kanvas 720×1280 dengan zoom & geser (x, y = pusat, piksel kanvas) */
  // cv = status editor (disimpan per clip, jadi dibuka lagi = posisi terakhir); root = elemen berisi coverHtml()
  const newCover = () => ({ mode: 'frame', t: 1.5, z: 1, x: 360, y: 640, src: null, img: null, ready: false });
  function mountCover(root, cv) {
    const $c = q => root.querySelector(q), cvEl = $c('[data-cv]');
    cv.ready = false;
    const can = cvEl.querySelector('canvas'), g = can.getContext('2d'), vid = $c('[data-cv-v]');
    const W = 720, H = 1280, yIn = $c('[data-cv-y]');
    const dims = () => cv.src === vid ? [vid.videoWidth, vid.videoHeight] : [cv.src.naturalWidth, cv.src.naturalHeight];
    const scale = () => { const [sw, sh] = dims(); return Math.max(W / sw, H / sh) * cv.z; };
    // Batas geser: gambar boleh bergeser sampai 40% kanvas terbuka (bagian kosong diisi blur gambar yang sama), juga saat zoom 1×
    const maxD = () => { const [sw, sh] = dims(), k = scale(); return [sw * k / 2 - W / 2 + W * 0.4, sh * k / 2 - H / 2 + H * 0.4]; };
    const clamp = () => {
      const my = maxD()[1];
      cv.x = W / 2;   // posisi horizontal selalu di tengah
      cv.y = Math.min(H / 2 + my, Math.max(H / 2 - my, cv.y));
    };
    const draw = () => {
      if (!cv.src || !dims()[0]) return;
      clamp();
      const [sw, sh] = dims(), k = scale(), kb = Math.max(W / sw, H / sh);
      g.fillStyle = '#000'; g.fillRect(0, 0, W, H);
      g.save(); g.filter = 'blur(28px) brightness(.55)';   // latar: gambar yang sama, diblur & digelapkan
      g.drawImage(cv.src, W / 2 - sw * kb * .55, H / 2 - sh * kb * .55, sw * kb * 1.1, sh * kb * 1.1);
      g.restore();
      g.drawImage(cv.src, cv.x - sw * k / 2, cv.y - sh * k / 2, sw * k, sh * k);
      if (yIn && document.activeElement !== yIn) yIn.value = ((cv.y - H / 2) / maxD()[1]).toFixed(3);
      cv.ready = true;
    };
    const fmtT = t => `${Math.floor(t / 60)}:${(t % 60).toFixed(1).padStart(4, '0')}`;
    const tIn = $c('[data-cv-t]'), zIn = $c('[data-cv-z]');
    vid.addEventListener('loadedmetadata', () => { tIn.max = Math.max(0, vid.duration - 0.05).toFixed(2); cv.t = Math.min(cv.t, +tIn.max); tIn.value = cv.t; vid.currentTime = cv.t; });
    vid.addEventListener('seeked', () => { if (cv.mode === 'frame') { cv.src = vid; draw(); } });
    vid.load();
    let seekT = 0;
    tIn.addEventListener('input', () => {
      cv.t = +tIn.value; $c('[data-cv-tl]').textContent = fmtT(cv.t);
      clearTimeout(seekT); seekT = setTimeout(() => { vid.currentTime = cv.t; }, 30);
    });
    const setZoom = z => { cv.z = Math.min(3, Math.max(1, z)); zIn.value = cv.z; draw(); };
    zIn.addEventListener('input', () => setZoom(+zIn.value));
    yIn.addEventListener('input', () => { cv.y = H / 2 + +yIn.value * maxD()[1]; draw(); });
    cvEl.addEventListener('wheel', e => { if (cv.mode === 'auto') return; e.preventDefault(); setZoom(cv.z * (e.deltaY < 0 ? 1.06 : 1 / 1.06)); }, { passive: false });
    $c('[data-cv-reset]').addEventListener('click', () => { cv.x = W / 2; cv.y = H / 2; setZoom(1); });
    let drag = null;
    cvEl.addEventListener('pointerdown', e => {
      if (cv.mode === 'auto' || !cv.src) return;
      drag = { px: e.clientX, py: e.clientY, x: cv.x, y: cv.y, f: W / cvEl.clientWidth };
      cvEl.setPointerCapture(e.pointerId); cvEl.classList.add('drag');
    });
    cvEl.addEventListener('pointermove', e => {
      if (!drag) return;
      cv.y = drag.y + (e.clientY - drag.py) * drag.f; draw();   // hanya naik / turun
    });
    const endDrag = () => { drag = null; cvEl.classList.remove('drag'); };
    cvEl.addEventListener('pointerup', endDrag); cvEl.addEventListener('pointercancel', endDrag);
    const setMode = mode => {
      cv.mode = mode;
      $c('[data-cvm]').querySelectorAll('button').forEach(b => b.classList.toggle('on', b.dataset.m === mode));
      $c('[data-cv-trow]').hidden = mode !== 'frame';
      $c('[data-cv-urow]').hidden = mode !== 'image';
      $c('[data-cv-zrow]').hidden = mode === 'auto';
      $c('[data-cv-yrow]').hidden = mode === 'auto';
      $c('.rz-cv-auto').hidden = mode !== 'auto';
      cvEl.classList.toggle('auto', mode === 'auto');
      if (mode === 'frame' && vid.readyState >= 2) { cv.src = vid; draw(); }
      if (mode === 'image' && cv.img) { cv.src = cv.img; draw(); }
      if (mode === 'image' && !cv.img) $c('[data-cv-file]').click();
    };
    $c('[data-cvm]').addEventListener('click', e => { const b = e.target.closest('[data-m]'); if (b) setMode(b.dataset.m); });
    $c('[data-cv-file]').addEventListener('change', e => {
      const f = e.target.files[0];
      if (!f) return;
      const img = new Image();
      img.onload = () => { cv.img = img; cv.src = img; cv.x = W / 2; cv.y = H / 2; setZoom(1); URL.revokeObjectURL(img.src); };
      img.onerror = () => toast('Gambar tidak bisa dibaca.');
      img.src = URL.createObjectURL(f);
    });
    if (cv.t !== 1.5) { tIn.value = cv.t; $c('[data-cv-tl]').textContent = fmtT(cv.t); }
    zIn.value = cv.z;
    setMode(cv.mode === 'image' && !cv.img ? 'frame' : cv.mode);
    return () => cv.mode === 'auto' ? 'auto' : cv.ready && (cv.mode !== 'image' || cv.img) ? can.toDataURL('image/jpeg', 0.9) : null;
  }
  const oneCover = it && !UGH ? newCover() : null;
  const oneOut = oneCover ? mountCover($m('[data-cover]'), oneCover) : null;

  /* Jadwalkan banyak clip: tombol "Sampul" per baris → panel editor di atas dialog; hasil disimpan di st.covers[job] */
  const openCover = x => {
    const ov = document.createElement('div');
    ov.className = 'rz-cvov';
    ov.innerHTML = `<div class="rz-cvov-card"><div class="rz-cvov-h"><b>Sampul</b><small>${esc(T(x).title || 'Clip')}</small></div>
      <div class="rz-cover" data-cover>${coverHtml(x)}</div>
      <div class="rz-cvov-f"><button type="button" class="btn ghost sm" data-cv-x>Batal</button><button type="button" class="btn primary sm" data-cv-ok>Pakai sampul</button></div></div>`;
    $m('form').appendChild(ov);
    const prev = st.covers[x.job_id];
    const cv = prev ? { ...prev.cv } : newCover();
    const out = mountCover(ov, cv);
    const shut = () => { ov.querySelector('video').src = ''; ov.remove(); };
    ov.querySelector('[data-cv-x]').onclick = shut;
    ov.querySelector('[data-cv-ok]').onclick = () => {
      const o = out();
      if (!o) return toast(cv.mode === 'image' ? 'Pilih gambar dulu.' : 'Frame belum termuat, tunggu sebentar.');
      st.covers[x.job_id] = { cv: { ...cv, src: null }, out: o };
      paintCoverBtn(x.job_id);
      shut();
    };
  };
  const paintCoverBtn = job => {
    const b = $m(`[data-cvb="${job}"]`), c = st.covers[job];
    if (!b) return;
    b.classList.toggle('set', !!c);
    // Pratinjau baris memakai sampul pilihan (poster video); Otomatis / belum diatur = gambar thumbnail clip
    const v = $m(`[data-row="${job}"] .rz-pv video`);
    if (v) { v.dataset.poster0 ??= v.getAttribute('poster'); v.poster = c && c.out !== 'auto' ? c.out : v.dataset.poster0; }
    b.innerHTML = c ? (c.out === 'auto' ? 'Otomatis' : `${ic('check')}Sampul`) : `${ic('image')}Sampul`;
    b.title = c ? 'Sampul diatur · klik untuk ubah' : 'Atur sampul (default: frame detik 1,5)';
  };
  $m('form').addEventListener('click', e => { const b = e.target.closest('[data-cvb]'); if (b) openCover(clips.find(x => x.job_id === b.dataset.cvb)); });

  $m('form').addEventListener('submit', async e => {
    e.preventDefault();
    const accounts = sel();
    if (!accounts.length) return toast('Pilih minimal satu akun tujuan.');
    if (st.at < now() + 60) return toast('Pilih waktu tayang yang belum lewat.');
    const times = all ? plan() : { [it.job_id]: st.at };
    const jobsSel = Object.keys(times);
    if (!jobsSel.length) return toast('Centang minimal satu clip.');
    const dup = Object.values(times).filter((t, i, a) => a.indexOf(t) !== i).length;
    if (dup && !await bcConfirm({ title: 'Ada clip di jam yang sama', text: `${dup} clip dijadwalkan di jam yang sama dengan clip lain. Tetap lanjut?`, ok: 'Tetap jadwalkan', danger: false })) return;
    const go = $m('#rz-go');
    go.disabled = true; go.innerHTML = '<span class="spin"></span> Menjadwalkan…';
    if (UGH) return ughSubmit(go, accounts, times);
    try {
      // Akun yang dipakai diingat sebagai pilihan awal dialog berikutnya (pengaturan otomatis lain tidak berubah)
      if (accounts.slice().sort().join() !== info.settings.targets.slice().sort().join())
        await api('repliz_settings', { settings: { ...info.settings, targets: accounts } }).catch(() => {});
      const texts = it ? { [it.job_id]: { description: $m('#rz-desc').value.trim(), title: $m('#rz-yt').value.trim(),
        yt_description: [cap.caption, (cap.hashtags || []).join(' ')].filter(Boolean).join('\n\n') } } : {};
      const one = it ? oneOut() : null;
      const covers = it ? (one ? { [it.job_id]: one } : {})
        : Object.fromEntries(jobsSel.filter(j => st.covers[j]).map(j => [j, st.covers[j].out]));
      const r = await api('repliz_schedule', { jobs: jobsSel, projects: [...new Set(jobsSel.map(j => ctx.projectOf(j)))], accounts, at: st.at, times, texts, covers });
      close(); ctx.onDone?.(r);
      const ts = r.plan.map(x => x.at);
      toast(it ? `Dijadwalkan ke ${accounts.length} akun · ${rpzWhen(ts[0])}` : `${r.plan.length} clip dijadwalkan ke ${accounts.length} akun · ${rpzWhen(Math.min(...ts))} – ${rpzWhen(Math.max(...ts))}`);
    } catch (err) { toast(err.message); go.disabled = false; go.innerHTML = `${ic('calendar')} Jadwalkan`; }
  });

  /* Unggahin: satu clip per permintaan (unggah video bisa lama), progres di tombol; lalu ringkasan hasil per clip & akun */
  async function ughSubmit(go, accounts, times) {
    try { localStorage.setItem('rpz-prov', 'ugh'); } catch {}
    const order = (all ? ordered().map(x => x.job_id) : [it.job_id]).filter(j => times[j]);
    const res = [];
    $m('form').classList.add('rz-busy');
    for (const [i, j] of order.entries()) {
      go.innerHTML = `<span class="spin"></span> Mengunggah ${order.length > 1 ? `${i + 1}/${order.length}` : 'video'}…`;
      const x = clips.find(c => c.job_id === j);
      let at = Math.floor(times[j] / 3600) * 3600;   // Unggahin menjadwalkan per jam bulat
      if (at <= now() + 60) at += 3600;
      try {
        const r = await api('ugh_schedule_one', { project: ctx.projectOf(j), job: j, accounts, at, ...(it ? { caption: $m('#rz-desc').value.trim() } : {}) });
        res.push({ x, posts: r.posts });
        ctx.onUgh?.(r.unggahin || {});
      } catch (err) { res.push({ x, error: err.message }); }
    }
    const ok = res.flatMap(r => r.posts || []), sch = ok.filter(p => p.scheduled).length;
    $m('.rz-cols').innerHTML = `<div class="rz-res"><div class="rz-res-h"><b>Hasil kirim ke Unggahin</b><span>${ok.length} draft dibuat · ${sch} terjadwal${res.some(r => r.error) ? ` · ${res.filter(r => r.error).length} clip gagal` : ''}</span></div>
      ${res.map(r => `<div class="rz-res-row"><div class="rz-res-t"><b>${esc(T(r.x).title || 'Clip')}</b>
        ${r.error ? `<span class="rz-warn">${esc(r.error)}</span>` : r.posts.map(p => `<span class="${p.scheduled ? 'ok' : ''}">${esc(p.name)} · ${p.scheduled ? `Terjadwal ${rpzWhen(p.want)}` : 'Draft: pilih pengaturan TikTok & jadwal di Unggahin'}${!p.scheduled && p.note ? ` <small>(${esc(p.note)})</small>` : ''}</span>`).join('')}</div>
        <div class="rz-res-a">${(r.posts || []).filter(p => p.edit).map(p => `<a class="btn sm" href="${esc(p.edit)}" target="_blank" rel="noopener">${ic('external')} Buka${r.posts.length > 1 ? ' ' + esc(p.name) : ''}</a>`).join('')}</div></div>`).join('')}</div>`;
    $m('.rz-foot').innerHTML = `<span class="rz-foot-note"></span><button type="button" class="btn primary" data-close>Selesai</button>`;
    $m('form').classList.remove('rz-busy');
    toast(sch === ok.length && ok.length ? `${sch} clip dijadwalkan lewat Unggahin` : `${ok.length} draft dibuat di Unggahin${sch ? ` · ${sch} terjadwal` : ''}`);
  }
}
