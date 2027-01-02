/* Panel editor bisa diubah ukurannya dengan menggeser batasnya (seperti After Effects / Premiere).
   Garis pegangan diletakkan di celah antarpanel (di dalam grid root, posisinya mengikuti panel). Ukuran disimpan per editor
   di localStorage; klik dua kali garis = kembali ke ukuran bawaan.

   bcPanes({
     root: Element,                  // grid yang kolom / barisnya memakai var(--pane-l / --pane-r / --pane-t)
     key: 'clip',                    // nama simpanan
     minWidth: 1000,                 // layar lebih sempit (tata letak berubah): pegangan disembunyikan
     panes: [{ v: 'l', host: '.a, .b', edge: 'right', min: 200, max: 520, size?: el => px }, …]
   })
   edge = sisi panel tempat pegangan: right (panel kiri), left (panel kanan), top (timeline di bawah).
   host boleh beberapa selektor (panel yang bergantian di tempat sama): yang sedang tampil dipakai. */
function bcPanes(o) {
  const root = o.root;
  if (!root) return;
  const KEY = 'bc-panes:' + o.key;
  let saved = {};
  try { saved = JSON.parse(localStorage.getItem(KEY) || '{}') || {}; } catch {}
  if (getComputedStyle(root).position === 'static') root.style.position = 'relative';
  const visible = sel => [...root.querySelectorAll(sel)].find(el => el.offsetParent !== null && el.getClientRects().length);
  const lim = p => [p.min, typeof p.max === 'function' ? p.max() : p.max];
  const set = (p, px) => {
    const [mn, mx] = lim(p);
    px = Math.round(Math.max(mn, Math.min(Math.max(mn, mx), px)));
    root.style.setProperty('--pane-' + p.v, px + 'px');
    return px;
  };
  for (const p of o.panes) if (saved[p.v]) set(p, saved[p.v]);

  const handles = o.panes.map(p => {
    const h = document.createElement('div');
    h.className = 'pane-rs ' + (p.edge === 'top' ? 'rs-row' : 'rs-col');
    h.title = 'Geser untuk mengubah ukuran panel · klik dua kali = ukuran awal';
    h.setAttribute('aria-hidden', 'true');
    root.appendChild(h);
    h.addEventListener('pointerdown', e => {
      const host = visible(p.host);
      if (!host || e.button !== 0) return;
      e.preventDefault();
      h.setPointerCapture(e.pointerId);
      const row = p.edge === 'top';
      const start = row ? e.clientY : e.clientX;
      const base = p.size ? p.size(host) : (row ? host.getBoundingClientRect().height : host.getBoundingClientRect().width);
      const dir = p.edge === 'right' ? 1 : -1;   // panel kiri melebar ke kanan; panel kanan & timeline membesar ke kiri / atas
      let raf = 0, last = base;
      document.body.classList.add('pane-drag', row ? 'pane-drag-row' : 'pane-drag-col');
      h.classList.add('on');
      const move = ev => {
        last = set(p, base + dir * ((row ? ev.clientY : ev.clientX) - start));
        if (!raf) raf = requestAnimationFrame(() => { raf = 0; place(); window.dispatchEvent(new Event('resize')); });
      };
      const up = () => {
        h.removeEventListener('pointermove', move);
        h.removeEventListener('pointerup', up);
        h.removeEventListener('pointercancel', up);
        document.body.classList.remove('pane-drag', 'pane-drag-row', 'pane-drag-col');
        h.classList.remove('on');
        saved[p.v] = last;
        try { localStorage.setItem(KEY, JSON.stringify(saved)); } catch {}
        place();
        window.dispatchEvent(new Event('resize'));
      };
      h.addEventListener('pointermove', move);
      h.addEventListener('pointerup', up);
      h.addEventListener('pointercancel', up);
    });
    h.addEventListener('dblclick', () => {
      root.style.removeProperty('--pane-' + p.v);
      delete saved[p.v];
      try { localStorage.setItem(KEY, JSON.stringify(saved)); } catch {}
      requestAnimationFrame(() => { place(); window.dispatchEvent(new Event('resize')); });
    });
    return h;
  });

  // Posisi pegangan mengikuti panel (panel muncul / berganti / layar diubah ukurannya)
  function place() {
    const off = innerWidth < (o.minWidth || 0);
    const R = root.getBoundingClientRect();
    o.panes.forEach((p, i) => {
      const h = handles[i], host = off ? null : visible(p.host);
      if (h.hidden !== !host) h.hidden = !host;   // hanya kalau berubah (atribut yang sama pun memicu MutationObserver)
      if (!host) return;
      const b = host.getBoundingClientRect();
      if (p.edge === 'top') Object.assign(h.style, { left: b.left - R.left + 'px', width: b.width + 'px', top: b.top - R.top - 10 + 'px', height: '10px' });
      else Object.assign(h.style, { top: b.top - R.top + 'px', height: b.height + 'px', width: '10px',
        left: (p.edge === 'right' ? b.right - R.left : b.left - R.left - 10) + 'px' });
    });
  }
  let q = 0;
  const later = () => { if (!q) q = requestAnimationFrame(() => { q = 0; place(); }); };
  new ResizeObserver(later).observe(root);
  const mo = new MutationObserver(recs => { if (recs.some(r => !handles.includes(r.target))) later(); });
  mo.observe(root, { childList: true, subtree: true, attributes: true, attributeFilter: ['hidden', 'class'] });
  mo.observe(document.body, { attributes: true, attributeFilter: ['class'] });   // panel yang bergantian lewat class body (mis. side-menu)
  addEventListener('resize', later);
  place();
  return { place };
}
