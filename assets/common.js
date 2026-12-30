// Helper yang dipakai bersama oleh beranda (index.php), Clip Studio (studio.php) dan editor

const $ = id => document.getElementById(id);

/*
 * Ganti isi elemen tanpa merusak klik. Bagian yang diperbarui otomatis (polling) sering mengganti tombol tepat saat
 * diklik: tombol lama hilang di antara mouse ditekan & dilepas, jadi kliknya tidak jalan. setHTML():
 *  - tidak menyentuh DOM kalau isinya sama persis (tombol tetap elemen yang sama),
 *  - menunda pembaruan selama mouse/jari sedang menekan di dalam elemen itu, lalu menerapkannya setelah klik selesai.
 */
let pressedEl = null;
const deferredHTML = new Map();
document.addEventListener('pointerdown', e => { pressedEl = e.target; }, true);
const flushDeferred = () => {
  pressedEl = null;
  // Setelah event click selesai diproses, baru isi yang tertunda dipasang
  setTimeout(() => { for (const [el, html] of deferredHTML) setHTML(el, html); deferredHTML.clear(); }, 0);
};
document.addEventListener('pointerup', flushDeferred, true);
document.addEventListener('pointercancel', flushDeferred, true);
function setHTML(el, html) {
  if (!el) return;
  if (el._html === html && el.isConnected) return;
  if (pressedEl && el.contains(pressedEl)) { deferredHTML.set(el, html); return; }
  el.innerHTML = html;
  el._html = html;
}
const ACTIVE = ['queued', 'downloading', 'converting', 'analyzing'];

const store = {
  get(k) { try { return localStorage.getItem(k); } catch { return null; } },
  set(k, v) { try { localStorage.setItem(k, v); } catch {} },
};

// Ikon tombol dari sprite assets/icons.svg, mis. `${ic('download')} Simpan`
const ICON_V = '2026-10-30-lucide';  // naikkan saat assets/icons.svg berubah supaya cache browser diperbarui
const ic = n => `<svg class="i" aria-hidden="true"><use href="assets/icons.svg?v=${ICON_V}#${n}"/></svg>`;
// Avatar akun: foto profil kalau ada, selain itu inisial berwarna (class .av diatur tiap halaman)
const accAvatar = (a, style = '') => a.avatar
  ? `<img class="av" src="${esc(a.avatar)}" alt="" style="${style}">`
  : `<span class="av" style="background:${esc(a.color)};${style}">${esc((String(a.name).trim()[0] || '?').toUpperCase())}</span>`;
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const fmtDur = s => { s = Math.round(s); const h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60), x = s % 60;
  return (h ? h + ':' + String(m).padStart(2, '0') : m) + ':' + String(x).padStart(2, '0'); };
const fmtTs = s => { s = Math.max(0, s); const h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60), x = (s % 60).toFixed(1).padStart(4, '0');
  return (h ? h + ':' + String(m).padStart(2, '0') : m) + ':' + x; };
const parseTs = v => { const p = String(v).trim().split(':').map(Number); if (!p.length || p.some(isNaN)) return NaN;
  return p.reduce((a, b) => a * 60 + b, 0); };
const fmtSize = b => !b ? '' : b < 1048576 ? Math.max(1, Math.round(b / 1024)) + ' KB' : b >= 1073741824 ? (b / 1073741824).toFixed(2) + ' GB' : (b / 1048576).toFixed(0) + ' MB';
const fmtDate = t => new Date(t * 1000).toLocaleString('id-ID', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });

// Format download (dipakai di beranda & room)
const FORMATS = [
  { id: 'edit_h264', name: 'H.264 MP4', desc: 'Rekomendasi untuk After Effects & CapCut' },
  { id: 'edit_prores', name: 'ProRes 422', desc: 'Paling ringan di AE, file sangat besar' },
  { id: 'original', name: 'Original', desc: 'File asli VP9/AV1, tanpa konversi' },
  { id: 'audio_wav', name: 'Audio WAV', desc: 'Audio saja, otomatis masuk library musik editor' },
  { id: 'audio_mp3', name: 'Audio MP3', desc: 'Audio saja 320 kbps, otomatis masuk library musik editor' },
];
const qName = h => ({ 4320: '8K', 2160: '4K', 1440: '2K' }[h] || h + 'p');

// Batas waktu per aksi (detik), supaya tampilan tidak berputar tanpa akhir
const API_TIMEOUT = { info: 90, preview: 150, captions_en: 180, room_cleanup: 120, room_slim: 300, storage_slim_all: 1800, storage_purge_renders: 300, storage_info: 60, campaign_plan: 300, campaign_get: 60, brand_suggest: 130, hook_voice: 90, sfx_generate: 150, tts_script: 60, archive: 120, archive_stats: 150, archive_alltime: 150, archive_media: 150, narasi_ideas: 240, bahan_search: 240, narasi_titles: 420, clipmatch_drive: 60, own_post_ai: 150 };

async function api(action, body, query = '', opt = {}) {
  // opt.quiet: halaman menangani gagal sendiri (mis. coba ulang diam-diam), jadi tidak memunculkan dialog koneksi
  const ctrl = new AbortController();
  const limit = API_TIMEOUT[action] || 30;
  const timer = setTimeout(() => ctrl.abort(), limit * 1000);
  let res;
  try {
    res = await fetch('api.php?action=' + action + query, {
      signal: ctrl.signal,
      ...(body ? { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) } : {}),
    });
  } catch (err) {
    if (err.name === 'AbortError') {
      // Batas waktu habis. Dialog koneksi hanya kalau browser memang offline; selain itu biasanya prosesnya yang lama
      // (mis. AI menunggu batas kuota per menit), jadi jangan menyalahkan Wi-Fi
      if (navigator.onLine === false) { if (!opt.quiet) netAlert(); throw new Error(NET_MSG); }
      throw new Error('Proses terlalu lama dan dihentikan (layanan AI sedang lambat atau kuota API key terbatas). Coba lagi sebentar lagi.');
    }
    throw new Error('Tidak bisa terhubung ke aplikasi. Pastikan XAMPP (Apache) menyala, lalu muat ulang halaman.');
  } finally {
    clearTimeout(timer);
  }
  const raw = await res.text();
  let data;
  try { data = JSON.parse(raw); } catch {
    // Bukan JSON (mis. error PHP berbentuk HTML): tampilkan potongan teksnya supaya penyebabnya kelihatan
    const txt = raw.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 220);
    data = { error: `Terjadi kesalahan di aplikasi (HTTP ${res.status})${txt ? ': ' + txt : '.'}` };
  }
  if (data.net && !opt.quiet) netAlert();
  if (!res.ok || data.error) throw Object.assign(new Error(data.error || 'Terjadi kesalahan.'), { data });
  return data;
}

/* ---------- Error karena internet (sinyal lemah / terputus): satu dialog sederhana, bukan pesan teknis ---------- */
const NET_MSG = 'Koneksi internet bermasalah (sinyal lemah atau terputus). Cek koneksi Wi-Fi kamu, lalu coba lagi.';
let netAlertOpen = false;
function netAlert() {
  if (netAlertOpen) return;
  netAlertOpen = true;
  bcDialog({ title: 'Koneksi internet bermasalah', text: 'Sinyal internet lemah atau terputus. Cek koneksi Wi-Fi kamu, lalu coba lagi.',
    ok: 'Oke', cancel: null }).finally(() => { netAlertOpen = false; });
}

let toastTimer;
function toast(msg) {
  let el = document.querySelector('.toast');
  if (!el) { el = document.createElement('div'); el.className = 'toast'; document.body.appendChild(el); }
  el.textContent = msg;
  el.classList.add('show');
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => el.classList.remove('show'), 2600);
}

async function copyText(text, msg = 'Tersalin') {
  try { await navigator.clipboard.writeText(text); toast(msg + ' ✓'); }
  catch { toast('Gagal menyalin'); }
}

/* ---------- Baris unduhan (download & potongan clip) ---------- */

function jobRow(j) {
  const active = ACTIVE.includes(j.status);
  const r = j.result || {};
  let meta;
  if (j.status === 'done') {
    meta = `<span class="ok">Selesai</span>` + [r.count, r.resolution, r.fps ? Math.round(r.fps) + 'fps' : '',
      j.mode === 'clip' && r.duration ? r.duration.toFixed(1) + 's' : '', fmtSize(j.size)]
      .filter(Boolean).map(x => `<span>· ${esc(x)}</span>`).join('')
      + (j.music_lib ? `<span class="ok">· ${ic('music')} Di library musik</span>` : '');
  } else if (j.status === 'error') {
    meta = `<span class="err">Gagal: ${esc(j.error || '')}</span>`;
  } else if (j.status === 'cancelled') {
    meta = '<span>Dibatalkan</span>';
  } else {
    meta = `<span class="spin"></span><span>${esc(j.stage)}${j.progress ? ' · ' + Math.floor(j.progress) + '%' : ''}</span>`
      + (j.speed ? `<span>· ${esc(j.speed)}</span>` : '') + (j.eta ? `<span>· sisa ${esc(j.eta)}</span>` : '');
  }
  const kind = j.mode === 'clip' ? `${esc(j.mode_label)} · ${fmtTs(j.start)}–${fmtTs(j.end)}` : esc(j.mode_label);
  const actions = active
    ? `<button class="btn sm" data-job="cancel" data-id="${j.id}">${ic('ban')} Batal</button>`
    : (j.status === 'done'
      ? `<a class="btn sm" href="downloads/${encodeURIComponent(j.file)}" download>${ic('download')} Simpan</a>
         <button class="btn sm ghost" data-job="copy" data-path="${esc(j.path)}">${ic('copy')} Salin path</button>`
      : ['error', 'cancelled'].includes(j.status) && j.mode !== 'clip'
        ? `<button class="btn sm" data-job="retry" data-id="${j.id}">${ic('refresh')} Coba lagi</button>` : '')
      + `<button class="btn sm ghost danger" data-job="delete" data-id="${j.id}" data-done="${j.status === 'done' ? 1 : ''}" title="Hapus">${ic('trash')} Hapus</button>`;
  return `<div class="card job">
    <img class="thumb" src="${esc(j.thumbnail)}" alt="" onerror="this.style.visibility='hidden'">
    <div style="min-width:0">
      <div class="job-title" title="${esc(j.file || j.title)}">${esc(j.file || j.title || j.url)}</div>
      <div class="job-meta"><span>${kind}</span></div>
      <div class="job-meta">${meta}</div>
      ${active ? `<div class="progress"><i style="width:${j.progress || 0}%"></i></div>` : ''}
    </div>
    <div class="job-actions">${actions}</div>
  </div>`;
}

// Tombol pada baris unduhan; onChange dipanggil setelah aksi berhasil
function bindJobActions(container, onChange) {
  container.addEventListener('click', async e => {
    const btn = e.target.closest('[data-job]');
    if (!btn) return;
    const { job, id, path, done } = btn.dataset;
    try {
      if (job === 'copy') return copyText(path, 'Path disalin');
      if (job === 'cancel') await api('cancel', { id });
      if (job === 'retry') await api('retry', { id });
      if (job === 'delete') {
        if (done && !await bcConfirm({ title: 'Hapus file ini?', text: 'File hasil ini dihapus dari disk.' })) return;
        await api('delete', { id, delete_file: !!done });
      }
      onChange();
    } catch (err) { toast(err.message); }
  });
}

/* ---------- Jam upload rekomendasi (WIB / jam lokal browser) ---------- */
// [jam, nama slot, alasan, kekuatan 1-3]. Dipilih per jenis akun (niche) & jenis hari (kerja / libur).
const UPLOAD_SLOTS = {
  general: {
    kerja: [['07:00', 'Pagi', 'Bangun tidur & perjalanan berangkat', 2], ['12:00', 'Istirahat siang', 'Scroll singkat saat makan siang', 1], ['19:30', 'Prime time', 'Waktu santai utama, penonton paling banyak', 3]],
    libur: [['09:00', 'Pagi santai', 'Hari libur orang bangun lebih siang', 2], ['19:30', 'Prime time', 'Malam santai, penonton paling banyak', 3]],
  },
  game: {
    kerja: [['16:00', 'Pulang sekolah', 'Pelajar & mahasiswa mulai online', 2], ['20:00', 'Prime time', 'Puncak penonton konten game', 3], ['22:00', 'Malam', 'Penonton game masih aktif sampai larut', 2]],
    libur: [['11:00', 'Siang', 'Waktu main di hari libur', 2], ['14:00', 'Sore santai', 'Waktu nonton panjang', 2], ['20:30', 'Prime time', 'Malam libur, paling ramai', 3]],
  },
};
const SLOT_KIND_NAME = { general: 'Umum / self development', game: 'Gaming' };
const nicheKind = a => /game|gaming|esport|mabar|gamer|streamer/i.test(`${a?.niche || ''} ${a?.name || ''}`) ? 'game' : 'general';
const ymdLocal = (d = new Date()) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

// Jenis hari: tanda manual > libur nasional / cuti bersama > akhir pekan > hari kerja
function dayInfo(date, holidays = {}, overrides = {}) {
  const [y, m, d] = date.split('-').map(Number), dow = new Date(y, m - 1, d).getDay();
  const h = holidays[date], o = overrides[date], weekend = dow === 0 || dow === 6;
  if (o === 'libur') return { libur: true, kind: 'custom', label: 'Libur (ditandai)', holiday: h, dow };
  if (o === 'kerja') return { libur: false, kind: 'custom', label: 'Hari kerja (ditandai)', holiday: h, dow };
  if (h) return { libur: true, kind: h.cuti ? 'cuti' : 'holiday', label: h.cuti ? 'Cuti bersama' : 'Libur nasional', holiday: h, dow };
  if (weekend) return { libur: true, kind: 'weekend', label: 'Akhir pekan', dow };
  return { libur: false, kind: 'kerja', label: 'Hari kerja', dow };
}

// Slot jam upload untuk satu akun di satu tanggal: [{ time, min, label, why, strength }]
function uploadSlots(info, acc) {
  const kind = nicheKind(acc);
  let list = UPLOAD_SLOTS[kind][info.libur ? 'libur' : 'kerja'].map(([time, label, why, strength]) => ({ time, label, why, strength }));
  // Jumat siang banyak penonton pria sedang Jumatan: slot siang digeser ke 13.30
  if (!info.libur && info.dow === 5) list = list.map(s => s.time === '12:00' ? { ...s, time: '13:30', label: 'Setelah Jumatan', why: 'Jumat 11.30–13.00 penonton pria banyak sedang Jumatan' } : s);
  // Minggu malam: penonton bersiap untuk Senin, konten motivasi/refleksi paling cocok
  if (info.dow === 0 && kind === 'general') list = list.map(s => s.time === '19:30' ? { ...s, why: 'Minggu malam, cocok untuk konten motivasi & persiapan Senin' } : s);
  return list.map(s => ({ ...s, min: +s.time.slice(0, 2) * 60 + +s.time.slice(3), kind }));
}
const fmtSlot = t => t.replace(':', '.');

/* ---------- Pengingat jam upload: kartu kecil di pojok saat masuk jam rekomendasi ---------- */
const REMIND_BEFORE = 30, REMIND_AFTER = 20; // menit sebelum & sesudah jam slot
let remindData = null, remindAt = 0;
async function checkUploadReminder() {
  if (document.hidden) return;
  const now = new Date(), date = ymdLocal(now), mins = now.getHours() * 60 + now.getMinutes();
  if (!remindData || remindData.date !== date || Date.now() - remindAt > 10 * 60e3) {
    try { remindData = await api('upload_today', null, '&date=' + date); remindAt = Date.now(); } catch { return; }
  }
  const D = remindData, info = dayInfo(date, D.holiday ? { [date]: D.holiday } : {}, D.override ? { [date]: D.override } : {});
  const accs = [null]; // fitur akun dihapus: satu jadwal umum
  const hits = [];
  for (const a of accs) {
    for (const s of uploadSlots(info, a)) {
      const key = `remind-${date}-${a?.id || 'all'}-${s.time}`;
      if (mins >= s.min - REMIND_BEFORE && mins <= s.min + REMIND_AFTER && !store.get(key)) hits.push({ a, s, key, ready: Object.values(D.ready || {}).reduce((n, v) => n + v, 0) });
    }
  }
  let box = document.querySelector('.reminder');
  if (!hits.length) { box?.remove(); return; }
  if (!box) { box = document.createElement('div'); box.className = 'reminder'; document.body.appendChild(box); }
  const h = hits[0], diff = h.s.min - mins;
  box._hits = hits;
  if (!box.onclick) box.onclick = e => {
    if (!e.target.closest('[data-rm-x]')) return;
    (box._hits || []).forEach(x => store.set(x.key, '1'));
    box.remove();
  };
  setHTML(box, `<div class="rm-top"><span class="rm-bell">${ic('calendar')}</span>
      <div class="rm-tx"><b>${diff > 0 ? `${diff} menit lagi jam upload` : 'Sekarang jam upload'} · ${fmtSlot(h.s.time)}</b>
        <span>${esc(h.s.label)} · ${esc(info.label)}${info.holiday ? ' (' + esc(info.holiday.name) + ')' : ''}</span></div>
      <button class="rm-x" data-rm-x title="Tutup pengingat ini">${ic('x')}</button></div>
    <div class="rm-list">${hits.filter((x, k) => hits.findIndex(y => (y.a?.id || '') === (x.a?.id || '')) === k).map(x => `<div class="rm-acc">${x.a ? accAvatar(x.a, 'width:20px;height:20px;font-size:10px') : ''}
      <span>${x.a ? esc(x.a.name) : 'Waktunya upload'}</span><small>${x.ready ? `${x.ready} clip siap upload` : 'belum ada clip siap'}</small></div>`).join('')}</div>
    <a class="btn sm primary" href="calendar.php">${ic('calendar')} Lihat jadwal upload</a>`);
  // Notifikasi sistem (kalau diizinkan di halaman kalender), sekali per slot
  if ('Notification' in window && Notification.permission === 'granted') {
    hits.filter(x => !store.get(x.key + '-n')).forEach(x => {
      store.set(x.key + '-n', '1');
      try { new Notification(`BisaClip · jam upload ${fmtSlot(x.s.time)}`, { body: `${x.a ? x.a.name + ' · ' : ''}${x.s.label} · ${x.ready} clip siap upload`, icon: 'assets/favicon-32.png' }); } catch {}
    });
  }
}
// Aktif di semua halaman kecuali editor (supaya tidak mengganggu saat mengedit)
if (!/editor\.php/.test(location.pathname)) {
  document.addEventListener('DOMContentLoaded', () => { checkUploadReminder(); setInterval(checkUploadReminder, 30e3); });
  document.addEventListener('visibilitychange', () => { if (!document.hidden) checkUploadReminder(); });
}


/* ---------- Modal "Project baru" (beranda & daftar project): nama + rasio layar ---------- */
const NP_RATIOS = [
  ['9:16', 'Portrait', 'TikTok, Reels, Shorts', 9, 16],
  ['16:9', 'Landscape', 'YouTube, presentasi', 16, 9],
  ['1:1', 'Square', 'Feed Instagram', 1, 1],
  ['4:5', 'Portrait 4:5', 'Feed Instagram tinggi', 4, 5],
];
function openNewProject() {
  let m = document.getElementById('np-modal');
  if (!m) {
    m = document.createElement('div');
    m.id = 'np-modal';
    m.className = 'np-modal';
    m.innerHTML = `<form class="np-card" role="dialog" aria-modal="true" aria-labelledby="np-title" autocomplete="off">
      <div class="np-head"><div><h3 id="np-title">Project baru</h3><p>Pilih rasio layar sesuai platform tujuan. Bisa diganti nanti di editor.</p></div>
        <button type="button" class="np-x" data-np-close aria-label="Tutup">${ic('x')}</button></div>
      <label class="np-lbl" for="np-name">Nama project</label>
      <input class="input np-name" id="np-name" maxlength="100" placeholder="mis. Recap liburan Bali">
      <div class="np-lbl">Rasio layar</div>
      <div class="np-ratios">${NP_RATIOS.map(([k, n, d, w, h], i) => `<label class="np-r${i ? '' : ' on'}"><input type="radio" name="np-ratio" value="${k}" ${i ? '' : 'checked'}>
        <span class="np-frame"><i style="aspect-ratio:${w}/${h};${w >= h ? 'width:100%' : 'height:100%'}"></i></span>
        <b>${n}</b><small>${k} · ${d}</small></label>`).join('')}</div>
      <div class="np-foot"><button type="button" class="btn ghost" data-np-close>Batal</button>
        <button type="submit" class="btn primary" id="np-go">${ic('plus')} Buat project</button></div>
    </form>`;
    document.body.appendChild(m);
    const close = () => { m.classList.remove('show'); setTimeout(() => { m.hidden = true; }, 200); };
    m.addEventListener('click', e => { if (e.target === m || e.target.closest('[data-np-close]')) close(); });
    m.addEventListener('change', e => { if (e.target.name === 'np-ratio') m.querySelectorAll('.np-r').forEach(r => r.classList.toggle('on', r.querySelector('input').checked)); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && !m.hidden) close(); });
    m.querySelector('form').addEventListener('submit', async e => {
      e.preventDefault();
      const go = m.querySelector('#np-go');
      go.disabled = true;
      go.innerHTML = '<span class="spin"></span> Membuat…';
      try {
        const r = await api('mproj_create', { name: m.querySelector('#np-name').value.trim(), ratio: m.querySelector('[name=np-ratio]:checked').value });
        location.href = 'project.php?id=' + r.project.id;
      } catch (err) {
        toast(err.message);
        go.disabled = false;
        go.innerHTML = `${ic('plus')} Buat project`;
      }
    });
  }
  m.hidden = false;
  requestAnimationFrame(() => m.classList.add('show'));
  setTimeout(() => m.querySelector('#np-name').focus(), 60);
}

/* ---------- Dialog konfirmasi & input bergaya BisaClip (pengganti confirm() / prompt() bawaan browser) ----------
   await bcConfirm({ title, text, ok, danger })  → true / false
   await bcPrompt({ title, text, value, placeholder, ok }) → string / null (batal) */
function bcDialog({ title = 'Yakin?', text = '', ok = 'Lanjut', cancel = 'Batal', danger = false, input = null }) {
  return new Promise(resolve => {
    const m = document.createElement('div');
    m.className = 'np-modal bc-dlg';
    m.innerHTML = `<form class="np-card" role="${danger ? 'alertdialog' : 'dialog'}" aria-modal="true" aria-labelledby="bc-t" autocomplete="off">
      <div class="bc-top">${danger ? `<span class="bc-ico">${ic('trash')}</span>` : ''}
        <div class="bc-txt"><h3 id="bc-t">${esc(title)}</h3>${text ? `<p>${esc(text)}</p>` : ''}</div></div>
      ${input ? `<input class="input bc-in" maxlength="${input.max || 100}" placeholder="${esc(input.placeholder || '')}" value="${esc(input.value || '')}">` : ''}
      <div class="np-foot bc-foot">${cancel ? `<button type="button" class="btn ghost" data-bc="no">${esc(cancel)}</button>` : ''}
        <button type="submit" class="btn ${danger ? 'del' : 'primary'}">${danger ? ic('trash') + ' ' : ''}${esc(ok)}</button></div>
    </form>`;
    const prev = document.activeElement;
    const inp = m.querySelector('.bc-in');
    let done = false;
    const close = val => {
      if (done) return;
      done = true;
      window.removeEventListener('keydown', onKey, true);
      m.classList.remove('show');
      setTimeout(() => m.remove(), 200);
      prev?.focus?.({ preventScroll: true });
      resolve(val);
    };
    // Selama dialog terbuka, tombol keyboard tidak diteruskan ke halaman (shortcut editor, Esc modal di belakangnya).
    // Aksi bawaan (mengetik, Enter, Tab) tetap jalan karena hanya propagasinya yang dihentikan.
    const onKey = e => {
      e.stopImmediatePropagation();
      if (e.key === 'Escape') { e.preventDefault(); close(input ? null : false); }
    };
    window.addEventListener('keydown', onKey, true);
    m.addEventListener('click', e => { if (e.target === m || e.target.closest('[data-bc="no"]')) close(input ? null : false); });
    m.querySelector('form').addEventListener('submit', e => {
      e.preventDefault();
      if (!input) return close(true);
      const v = inp.value.trim();
      if (!v) return inp.focus();
      close(v);
    });
    document.body.appendChild(m);
    requestAnimationFrame(() => m.classList.add('show'));
    setTimeout(() => { if (inp) { inp.focus(); inp.select(); } else m.querySelector(danger && cancel ? '[data-bc="no"]' : '[type=submit]').focus(); }, 40);
  });
}
const bcConfirm = o => bcDialog({ ok: 'Hapus', danger: true, ...o });
const bcPrompt = o => bcDialog({ ok: 'Simpan', ...o, input: { value: o.value, placeholder: o.placeholder, max: o.max } });

/* Tombol hapus di pojok kartu daftar. Kartunya <a>, jadi klik tombol tidak boleh ikut membuka kartu. */
const cardDelBtn = (id, label = 'Hapus') => `<button type="button" class="card-del" data-card-del="${esc(id)}" title="${esc(label)}" aria-label="${esc(label)}">${ic('trash')}</button>`;
function onCardDelete(container, fn) {
  container.addEventListener('click', e => {
    const b = e.target.closest('[data-card-del]');
    if (!b) return;
    e.preventDefault();
    e.stopPropagation();
    fn(b.dataset.cardDel, b.closest('.has-del'), b);
  });
}

/* Unggah video per potongan 8 MB ke url (field: chunk, idx, total, size, name, uid + fields tambahan).
   Batas upload PHP tidak berlaku; server menggabungkan potongan (lihat mt_receive di media_tool_lib.php). */
async function uploadChunked(url, file, fields = {}, onPct) {
  const CH = 8 * 1024 * 1024, total = Math.max(1, Math.ceil(file.size / CH));
  let uid = '', d = null;
  for (let i = 0; i < total; i++) {
    const fd = new FormData();
    Object.entries({ ...fields, idx: i, total, size: file.size, name: file.name }).forEach(([k, v]) => fd.append(k, v));
    if (uid) fd.append('uid', uid);
    fd.append('chunk', file.slice(i * CH, (i + 1) * CH), 'chunk');
    const res = await fetch(url, { method: 'POST', body: fd });
    d = await res.json().catch(() => ({ error: 'Respons server tidak valid.' }));
    if (!res.ok || d.error) throw new Error(d.error || 'Unggah gagal.');
    uid = d.uid || uid;
    onPct?.((i + 1) / total * 100);
  }
  return d;
}

/* Ikon platform sosial (garis tipis, monokrom) */
const PF_PATH = {
  tiktok: '<path d="M14 3v11.5a3.5 3.5 0 1 1-3.5-3.5"/><path d="M14 3c.4 2.6 2.3 4.4 5 4.6"/>',
  youtube: '<rect x="2.5" y="5" width="19" height="14" rx="4"/><path d="m10 9.5 5 2.5-5 2.5z"/>',
  instagram: '<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r=".6" fill="currentColor"/>',
  facebook: '<path d="M15 3h-2.5A3.5 3.5 0 0 0 9 6.5V10H6.5v3.5H9V21h3.5v-7.5H15l.5-3.5h-3V7a1 1 0 0 1 1-1H15z"/>',
};
const pfIcon = ty => `<svg class="pfi" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${PF_PATH[ty] || '<circle cx="12" cy="12" r="8"/>'}</svg>`;

/* ---------- Update aplikasi desktop (tombol Update, tanpa pasang ulang DMG) ----------
   Hanya ada di aplikasi BisaClip (window.bisaclipDesktop dari desktop/app-preload.js). Dicek sekali per halaman
   (hasilnya di-cache 30 menit oleh aplikasi); kalau ada versi baru, tombol kecil muncul di pojok kiri bawah. */
(function () {
  const D = window.bisaclipDesktop;
  if (!D) return;
  let info = null, busy = false, pill = null;
  const css = document.createElement('style');
  css.textContent = `.bc-upd { position: fixed; left: 16px; bottom: 16px; z-index: 900; display: inline-flex; align-items: center; gap: 8px;
    padding: 9px 14px; border-radius: 999px; border: 1px solid rgba(255,255,255,.14); background: #1E6BFF; color: #fff; font: 600 13px/1.2 inherit;
    box-shadow: 0 8px 24px rgba(0,0,0,.35); cursor: pointer; }
    .bc-upd:hover { filter: brightness(1.08); } .bc-upd[disabled] { cursor: default; filter: none; background: #2a3140; }
    .bc-upd .i { width: 16px; height: 16px; } .bc-upd .x { margin-left: 2px; opacity: .7; padding: 0 2px; } .bc-upd .x:hover { opacity: 1; }`;
  document.head.appendChild(css);
  const label = t => { if (pill) pill.querySelector('span').textContent = t; };
  function showPill() {
    if (pill || !info?.available || sessionStorage.getItem('bc-upd-hide') === info.latest) return;
    pill = document.createElement('button');
    pill.type = 'button';
    pill.className = 'bc-upd';
    pill.innerHTML = `${ic('download')}<span>Update tersedia · v${esc(info.latest)}</span><b class="x" title="Sembunyikan">×</b>`;
    pill.addEventListener('click', e => {
      if (e.target.closest('.x')) { e.stopPropagation(); if (!busy) { sessionStorage.setItem('bc-upd-hide', info.latest); pill.remove(); pill = null; } return; }
      open();
    });
    document.body.appendChild(pill);
  }
  async function open() {
    if (busy) return;
    try { info = await D.check(true); } catch {}
    if (info?.error) return toast(info.error);
    if (!info?.available) return bcDialog({ title: 'BisaClip sudah versi terbaru', text: `Versi ${info?.current || ''}`, ok: 'Oke', cancel: '' });
    if (info.needShell) return bcDialog({ title: `Versi ${info.latest} butuh pasang ulang aplikasi`, ok: 'Oke', cancel: '',
      text: 'Update ini mengubah bagian inti aplikasi, jadi tidak bisa lewat tombol Update. Minta file DMG terbaru, lalu pasang seperti biasa (data kamu tetap aman).' });
    const go = await bcDialog({ title: `Update BisaClip ke v${info.latest}?`, ok: 'Update sekarang',
      text: `${info.notes ? info.notes + ' — ' : ''}Versi sekarang ${info.current}${info.size ? ' · unduhan ' + fmtSize(info.size) : ''}. BisaClip dimuat ulang otomatis setelah update; data & project kamu tidak berubah.` });
    if (!go) return;
    showPill();
    busy = true;
    pill.disabled = true;
    label('Menyiapkan update…');
    try {
      const r = await D.install(v => label(v.phase === 'download' ? `Mengunduh update… ${v.total ? Math.floor(v.got / v.total * 100) + '%' : fmtSize(v.got)}`
        : v.phase === 'verify' ? 'Memeriksa file…' : 'Memasang update…'));
      if (r.error) throw new Error(r.error);
      if (r.busy) {
        busy = false; pill.disabled = false; label(`Update tersedia · v${info.latest}`);
        return bcDialog({ title: 'Tunggu proses selesai dulu', ok: 'Oke', cancel: '',
          text: `${r.busy} proses (render / pembuatan video) masih berjalan. Update setelah semuanya selesai supaya prosesnya tidak terhenti.` });
      }
      label('Memulai ulang BisaClip…');
      await D.restart();
    } catch (err) {
      busy = false; pill.disabled = false; label(`Update tersedia · v${info.latest}`);
      toast('Update gagal: ' + err.message);
    }
  }
  window.bcUpdateOpen = open;
  window.bcUpdateInfo = () => D.check(false);
  // Cek ke server paling lambat tiap 10 menit (hasil di proses utama disimpan 30 menit, jadi rilis baru bisa terlambat terlihat)
  setTimeout(async () => {
    let fresh = false;
    try { fresh = Date.now() - (+localStorage.getItem('bc-upd-at') || 0) > 10 * 60e3; if (fresh) localStorage.setItem('bc-upd-at', Date.now()); } catch {}
    try { info = await D.check(fresh); if (!info.error) showPill(); } catch {}
  }, 1500);
})();
