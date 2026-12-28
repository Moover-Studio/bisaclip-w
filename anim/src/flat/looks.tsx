// Gaya gambar Clip animasi 2D: sketsa, kertas, sinematik. Adegannya tetap dari scenes.tsx; restyle() membongkar pohon gambarnya
// (semua komponen adegan murni, tanpa hook) lalu mengganti warna, garis, latar, dan judul sesuai gaya. Efeknya pakai filter SVG → render dengan --gl=angle.
import React from "react";
import { Actor, C, Gavel, LK, LookName, Note, T, Tag, back, cl, ez, lines, mix, out, textW, wid } from "./kit";
import { City, Cloud, CourtWall, Drive, Front, Lamp, Place, Plain, Plant, Rays, Shop, Stall, Street, Tree, pal } from "./bg";
import { Tube } from "./person";
import { blend, dk, lt } from "./light";
import { Bubble, FShot, Medal, SP, TopTag } from "./scenes";

type Ctx = { tube: boolean; card: boolean };
type Sty = { shape: (type: string, p: any, c: Ctx) => any | null; sub?: Map<any, (p: any) => React.ReactNode>; tube?: string; wrap?: (type: string, p: any) => string | null };
const W = 1080, H = 1920, el = React.createElement as any;
/** Adegan yang sedang digambar (dipakai efek "digambar spidol") */
const CUR = { d: null as FShot | null, k: 0, n: 0 };

/* ---------- Mesin ---------- */
const hex = (v: any): string => typeof v !== "string" ? "" : /^url\(#[vh]([0-9a-f]{3}|[0-9a-f]{6})\)$/i.test(v) ? "#" + v.slice(6, -1) : v;
const isC = (c: string) => c[0] === "#";
const rgb = (c: string) => { const h = c.length === 4 ? c.slice(1).replace(/./g, "$&$&") : c.slice(1); return [0, 2, 4].map(i => parseInt(h.slice(i, i + 2), 16)); };
const lum = (c: string) => { if (!isC(c)) return 0; const [r, g, b] = rgb(c); return (r * 0.3 + g * 0.59 + b * 0.11) / 255; };
const full = (type: string, p: any) => type === "rect" && p.width >= W && p.height >= 1700;
/** Bentuk yang jadi alas teks sesudahnya */
const isCard = (type: string, p: any) => { const f = hex(p.fill); return isC(f) && !((p.opacity ?? 1) < 0.7) && !full(type, p) && (type === "rect" ? p.width >= 60 && p.height >= 60 : type === "circle" ? p.r >= 25 : type === "path" && /1080|^M-460/.test(p.d ?? "")); };
const restyle = (n: React.ReactNode, f: Sty, c: Ctx = { tube: false, card: false }, key?: any): React.ReactNode => {
  if (Array.isArray(n)) return n.map((x, i) => restyle(x, f, c, i));   // satu lingkup: alas dari saudara sebelumnya ikut berlaku
  if (!React.isValidElement(n)) return n;
  const e = n as React.ReactElement<any>, k = e.key ?? key;
  if (typeof e.type === "function") { const s = f.sub?.get(e.type); if (s) return <g key={k}>{s(e.props)}</g>;
    const r = restyle((e.type as any)(e.props), f, { tube: c.tube || e.type === (Tube as any), card: c.card }); return <g key={k} filter={e.type === (Tube as any) ? f.tube : undefined}>{r}</g>; }
  const { children, ...p } = e.props, own = { ...c }, kids = () => children === undefined ? [] : [restyle(Array.isArray(children) ? children : [children], f, own)].flat();
  if ((e.type as any) === React.Fragment) return el("g", { key: k }, ...[restyle(Array.isArray(children) ? children : [children], f, c)].flat());
  if (typeof e.type !== "string") return n;
  const q = e.type === "svg" ? p : f.shape(e.type, p, c); if (isCard(e.type, p)) c.card = true; if (!q) return null;
  const fl = f.wrap?.(e.type, p); return el(e.type, fl ? { ...q, key: k, filter: fl } : { ...q, key: k }, ...kids()); };
const call = (C0: any, p: any, f: Sty) => restyle(C0(p), f);
const Tx: React.FC<{ x: number; y: number; s: string; z: number; f: string; c: string; max?: number; ls?: number }> = ({ x, y, s, z, f, c, max = 960, ls = 0 }) => <text x={x} y={y} fontFamily={f} fontSize={z * Math.min(1, max / Math.max(1, wid(s, z, f) + ls * s.length))} fill={c} textAnchor="middle" dominantBaseline="central" letterSpacing={ls}>{s}</text>;
const K = (n: number) => Array.from({ length: n }, (_, i) => i);

/* ---------- 1. Sketsa: spidol di kertas ---------- */
const INK = "#23252F", RED = "#E2392F", BLUE = "#1F63C9", PAPER = "#FBF8F0", hatch = new Set<string>();
const tone = (c: string, skin: boolean, flat = false) => { const [r, g, b] = rgb(c), s = Math.max(r, g, b) - Math.min(r, g, b), l = lum(c);
  if (skin && r > 170 && r > g && g > b && s > 45 && s < 135 && g > 100) return l < 0.65 ? "#F0CDAE" : "#FFE9D8";
  if (l > 0.84 && s < 60) return "#FFFEFA"; if (l < 0.2) return "#33353F"; if (flat || l > 0.8) return c; hatch.add(c); return `url(#m${c.slice(1)})`; };
const sketch = (skin: boolean): Sty => { const line = (c: string) => { if (!isC(c)) return c || INK; const q = tone(c, skin); return q === "#FFE9D8" || q === "#F0CDAE" || q === "#FFFEFA" ? q : INK; };
  return { shape: (type, p, c) => { const f = hex(p.fill), s = hex(p.stroke), o = p.opacity ?? 1;
    if (type === "g") return { ...p, ...(isC(f) ? { fill: !skin && lum(f) < 0.4 ? blend(f, PAPER, 0.72) : tone(f, skin) } : {}), ...(isC(s) ? { stroke: skin ? line(s) : lum(s) > 0.6 ? INK : s } : {}) };
    if (type === "text") return { ...p, fill: !c.card && lum(f) > 0.55 ? (lum(f) > 0.9 ? INK : RED) : f };
    if (full(type, p) || (type === "rect" && p.width >= W && p.height > 300) || (f.startsWith("url") && !isC(f))) return null;
    if (p["data-o"]) return { ...p, stroke: INK, strokeWidth: p.strokeWidth + 2.6 }; if (p["data-n"]) return { ...p, fill: tone(f, skin) };
    if (type === "circle" && p.r < 6 && isC(f)) return { ...p, fill: lum(f) > 0.8 ? "#fff" : INK };
    const none = !f || f === "none"; if (!none && o < 0.7) return null; if (c.tube && p.stroke && none) return null;
    if (none) { if (!s) return p; const q = line(s), sw = p.strokeWidth ?? 2; return { ...p, opacity: 1, strokeOpacity: 1, stroke: !skin && isC(s) && sw > 9 && lum(s) < 0.8 ? s : q, strokeWidth: q === INK && sw < 10 ? Math.max(2, sw * (sw > 6 ? 1.1 : 0.85)) : sw }; }
    const big = !skin && ((type === "rect" && p.width >= 180) || (type === "path" && /1080/.test(p.d ?? ""))), q: any = { ...p, fill: tone(f, skin, big), strokeOpacity: 1, strokeLinejoin: "round" };
    if (c.tube) { if (p.stroke) { q.stroke = INK; q.strokeWidth = 6.5; } } else { q.stroke = p.stroke && !skin && isC(s) && (p.strokeWidth ?? 0) > 9 ? s : INK; q.strokeWidth = p.stroke && (p.strokeWidth ?? 0) > 9 ? p.strokeWidth : big ? 6 : skin ? 3 : 3.6; } return q; } }; };
const skP = sketch(true), skO = sketch(false);
/** Latar tempat: garis pensil tipis & warna pucat, supaya tokoh tetap menonjol */
const skBg: Sty = { shape: (type, p) => { const f = hex(p.fill), s = hex(p.stroke), pale = (c: string) => blend(c, PAPER, 0.76); if (type === "text") return { ...p, fill: "#9AA0AE" }; if (full(type, p) || (f.startsWith("url") && !isC(f))) return null; if (type === "g") return { ...p, ...(isC(f) ? { fill: pale(f) } : {}), ...(isC(s) ? { stroke: "#A4A9B8" } : {}) };
  if (isC(f) && (p.opacity ?? 1) < 0.3) return null; const small = (p.width ?? 99) < 34 || (p.r ?? 99) < 12, huge = type === "rect" && p.width >= W; return { ...p, ...(isC(f) ? { fill: pale(f), ...(small || huge ? {} : { stroke: "#9AA0B0", strokeWidth: 2.6 }) } : {}), ...(isC(s) ? { stroke: isC(f) ? "#9AA0B0" : pale(s) } : {}) }; } };
const Pen: React.FC<{ x: number; y: number }> = ({ x, y }) => <g transform={`translate(${x} ${y}) rotate(-38) scale(1.5)`}><path d="M0 0l-9 24h18z" fill={INK} /><rect x={-15} y={24} width={30} height={40} rx={5} fill="#EDEFF5" stroke={INK} strokeWidth={3} /><rect x={-20} y={62} width={40} height={190} rx={9} fill={RED} stroke={INK} strokeWidth={3} /><rect x={-11} y={76} width={8} height={150} rx={4} fill="#fff" opacity={0.5} /></g>;
/** Muncul seperti digambar: topeng coretan bolak-balik dengan spidol di ujungnya */
const Draw: React.FC<{ id: string; t: number; a: number; d: number; b: [number, number, number, number]; children: React.ReactNode }> = ({ id, t, a, d, b: [x, y, w, h], children }) => { const k = cl((t - a) / d); if (k <= 0) return null; if (k >= 1) return <g>{children}</g>;
  const row = 120, n = Math.max(1, Math.ceil(h / row)), P = K(n + 1).map(i => [i % 2 ? x + w : x, y + (i * h) / n]), L = P.slice(1).map((q, i) => Math.hypot(q[0] - P[i][0], q[1] - P[i][1])), S = L.reduce((m, v) => m + v, 0); let r = S * k, j = 0; while (j < L.length - 1 && r > L[j]) r -= L[j++]; const u = cl(r / L[j]);
  return <g><mask id={id} maskUnits="userSpaceOnUse" x={x - 300} y={y - 300} width={w + 600} height={h + 600}><path d={"M" + P.map(q => q.join(" ")).join("L")} stroke="#fff" strokeWidth={row * 2.1} fill="none" strokeLinecap="round" strokeLinejoin="round" strokeDasharray={`${S * k} ${S * 2}`} /></mask><g mask={`url(#${id})`}>{children}</g><Pen x={mix(P[j][0], P[j + 1][0], u)} y={mix(P[j][1], P[j + 1][1], u)} /></g>; };
const doodle = (k: number, t: number) => <g fill="none" stroke={[BLUE, RED, "#2E9E6B", "#E09A1F"][k % 4]} strokeWidth={9} strokeLinecap="round" strokeLinejoin="round" opacity={0.75}><path d={`M70 ${420 + Math.sin(t * 2) * 6}l16 34l38 4l-28 26l8 38l-34 -20l-34 20l8 -38l-28 -26l38 -4z`} /><path d={`M960 ${1180 + Math.sin(t * 2.4) * 8}q30 -40 60 0t-20 50t-40 -24`} /><path d="M46 1200q26 -26 52 0t52 0M950 420l60 60m0 -60l-60 60" /></g>;
skO.sub = new Map<any, any>([[Place, (p: any) => p.n ? <g>{call(Place, p, skBg)}<path d="M40 1532q250 -12 500 2t500 -4M120 1560h120M420 1564h210M790 1558h140" stroke={INK} strokeWidth={5} fill="none" strokeLinecap="round" /></g> : doodle(p.k, p.t)], [Plain, (p: any) => doodle(p.k, p.t)], [CourtWall, (p: any) => call(CourtWall, p, skBg)], [Street, (p: any) => call(Street, p, skBg)], [Drive, (p: any) => call(Drive, p, skBg)], [Front, (p: any) => call(Front, p, skBg)],
  [Rays, (p: any) => <g stroke="#F2B632" strokeWidth={9} strokeLinecap="round" opacity={0.6}>{K(16).map(i => { const a = i * 0.3927 + Math.floor(p.t * 3) * 0.05; return <path key={i} d={`M${540 + Math.cos(a) * 455} ${760 + Math.sin(a) * 455}L${540 + Math.cos(a) * 520} ${760 + Math.sin(a) * 520}`} />; })}</g>],
  [Actor, (p: any) => { const b = call(Actor, p, skP), n = CUR.n++, d = CUR.d; if (p.walk !== undefined || !d || n > 2) return b; const s = p.s ?? 1; return <Draw id={`dr${CUR.k}_${n}`} t={p.t} a={d.s + 0.05 + n * 0.45} d={0.65} b={[p.x - 150 * s, p.y - 530 * s, 300 * s, 540 * s]}>{b}</Draw>; }],
  [TopTag, ({ d, t, a, bg, y: y0 = 270 }: any) => { if (!d.title) return null; const y = Math.max(218, y0); const s = d.title.toUpperCase(), z = Math.min(112, (112 * 940) / textW(s, 112)), w = textW(s, z), a0 = a ?? d.s + 0.05, k = ez(t, a0 + 0.45, a0 + 0.8); return <Draw id={`dt${CUR.k}`} t={t} a={a0} d={0.45} b={[540 - w / 2, y - 6, w, 20]}><T x={540} y={y} s={s} size={z} max={2000} fill={INK} />{k > 0 && <path d={`M${540 - w / 2 + 10} ${y + z * 0.62}q${w / 2} -20 ${w - 20} -4`} pathLength={1} strokeDasharray={`${k} 2`} stroke={bg === C.red ? BLUE : RED} strokeWidth={11} fill="none" strokeLinecap="round" />}</Draw>; }],
  [Bubble, ({ x, y, s, k, tail, fg, max = 430 }: any) => { if (k <= 0 || !s) return null; const L = lines(s, s.length > 40 ? 4 : s.length > 20 ? 3 : 2), z = Math.min(62, ...L.map(l => (62 * max) / textW(l, 62, 900))), w = Math.max(...L.map(l => textW(l, z, 900))) + 110, h = L.length * z * 1.15 + 90, q = tail * 70; void fg;
    return <g transform={`translate(${x} ${y}) scale(${k})`}><path d={`M${-w / 2} ${-h * 0.1}C${-w / 2} ${-h * 0.62} ${w / 2} ${-h * 0.64} ${w / 2} ${-h * 0.05}C${w / 2} ${h * 0.45} ${w * 0.25} ${h * 0.5} ${q + 26} ${h * 0.46}L${q * 1.5} ${h * 0.46 + 70}L${q - 26} ${h * 0.47}C${-w * 0.35} ${h * 0.48} ${-w / 2} ${h * 0.3} ${-w / 2} ${-h * 0.1}z`} fill="#fff" stroke={INK} strokeWidth={7} strokeLinejoin="round" />{L.map((l, i) => <T key={i} x={0} y={(i - (L.length - 1) / 2) * z * 1.15 - 6} s={l} size={z} max={2000} fill={INK} />)}</g>; }]]);

/* ---------- 2. Kertas: kolase guntingan ---------- */
const P2 = { cream: "#F6E9CF", red: "#D8493A", mus: "#EDB23E", teal: "#2F7F7A", navy: "#2B3557", kraft: "#C99C66", white: "#FBF7EC" };
const WALL = new Set(["#3A4270", "#444D80", "#262D57"]);   // tembok penjara diterangkan supaya celana gelap tetap terlihat
const mute = (c: string) => blend(WALL.has(c) ? lt(c, 0.2) : c, "#E8C99A", 0.14);
const paper = (wrap: boolean): Sty => ({ tube: "url(#ps)", wrap: wrap ? (type, p) => { const f = hex(p.fill); return isC(f) && !full(type, p) && !((p.opacity ?? 1) < 0.45) && ((type === "rect" && p.width * p.height > 16000 && p.width <= 1300) || (type === "circle" && p.r > 40) || (type === "text" && p.fontSize > 130)) ? "url(#cut)" : null; } : undefined,
  shape: (type, p, c) => { const f = hex(p.fill), s = hex(p.stroke), o = p.opacity ?? 1; if (f.startsWith("url") && !isC(f)) return null; const q: any = { ...p }; if (type === "g" || type === "text") { if (isC(f)) q.fill = mute(f); if (isC(s)) q.stroke = mute(s); return q; }
    if (isC(f) && o < 0.45) return null; if (c.tube && s && (!f || f === "none")) return null; if (isC(f)) { q.fill = mute(f); if (c.tube || p.strokeOpacity) q.stroke = undefined; } if (q.stroke && isC(s)) q.stroke = mute(s); return q; } });
const ppO = paper(true), ppI = paper(false), ppBg = paper(false);
const cutF = (C0: any, id = "cut", f = ppI) => (p: any) => <g filter={`url(#${id})`}>{call(C0, p, f)}</g>;
/** Judul dari huruf guntingan majalah */
const Ransom: React.FC<{ x?: number; y: number; s: string; z: number; t: number; a: number; max?: number }> = ({ x = 540, y, s, z, t, a, max = 960 }) => { const F0 = ["Lucky", "Abril", "Anton", "Marker", "Bebas"], BG = [P2.white, P2.red, P2.mus, P2.navy, P2.teal, P2.cream], FG = [P2.navy, P2.white, P2.navy, P2.white, P2.white, P2.red];
  const L = [...s].map((c, i) => { const f = F0[(i * 3 + s.length) % 5]; return { c, f, b: (i * 5 + s.length) % 6, w: c === " " ? z * 0.32 : wid(c, z, f) + z * 0.3 }; }), S = L.reduce((m, l) => m + l.w + 6, 0); let u = -S / 2;
  return <g transform={`translate(${x} ${y}) scale(${Math.min(1, max / S)})`}>{L.map((l, i) => { const cx = u + l.w / 2; u += l.w + 6; const q = back(t, a + i * Math.min(0.045, 0.7 / L.length), 0.3); return l.c === " " || q <= 0 ? null : <g key={i} filter="url(#cut)" transform={`translate(${cx} ${((i * 37) % 17) - 8}) rotate(${((i * 53) % 13) - 6}) scale(${q})`}><path d={`M${-l.w / 2} ${-z * 0.6}L${l.w / 2 - 4} ${-z * 0.64}L${l.w / 2} ${z * 0.6}L${-l.w / 2 + 5} ${z * 0.63}z`} fill={BG[l.b]} /><Tx x={0} y={z * 0.03} s={l.c} z={z} f={l.f} c={FG[l.b]} max={999} /></g>; })}</g>; };
const Hill: React.FC<{ y: number; c: string; seed: number; amp?: number }> = ({ y, c, seed, amp = 34 }) => <path filter="url(#cut)" d={`M-60 ${y}` + K(25).map(i => `L${-60 + i * 50} ${(y + Math.sin(i * 0.7 + seed) * amp + ((i * 31 + seed * 7) % 13) - 6).toFixed(1)}`).join("") + "V2100H-60z"} fill={c} />;
const Sun: React.FC<{ x: number; y: number; t: number; r: number; a: string; b: string }> = ({ x, y, t, r, a, b }) => <><g filter="url(#cut)" transform={`translate(${x} ${y}) rotate(${t * 9})`}><path d={K(36).map(i => { const n = (i / 36) * 6.283, q = i % 2 ? r * 1.08 : r * 1.5; return `${i ? "L" : "M"}${Math.cos(n) * q} ${Math.sin(n) * q}`; }).join("") + "z"} fill={a} /></g><circle filter="url(#cut)" cx={x} cy={y} r={r} fill={b} /></>;
for (const c of [City, Cloud, Tree, Lamp, Shop, Plant, Stall] as any[]) (ppBg.sub ??= new Map()).set(c, cutF(c));
const ppPlain = ({ k, t, rays, floor }: any) => { const c = mute(pal(k).bg), l = mute(pal(k).l), d = mute(pal(k).d); return <g><rect width={W} height={H} fill={c} />{rays ? <Sun x={540} y={760} t={t} r={470} a={l} b={blend(l, c, 0.45)} /> : <><circle filter="url(#cut)" cx={960} cy={330} r={250} fill={l} /><circle filter="url(#cut)" cx={90} cy={1010} r={190} fill={l} /></>}<Hill y={floor ? 1300 : 1610} c={l} seed={k + 1} amp={22} /><Hill y={floor ? 1500 : 1730} c={d} seed={k + 5} amp={18} /></g>; };
ppO.sub = new Map<any, any>([[Place, (p: any) => p.n ? call(Place, p, ppBg) : ppPlain({ ...p, floor: true })], [Plain, ppPlain], [CourtWall, (p: any) => call(CourtWall, p, ppBg)], [Street, (p: any) => call(Street, p, ppBg)], [Drive, (p: any) => call(Drive, p, ppBg)], [Front, cutF(Front)], [Rays, (p: any) => <Sun x={540} y={820} t={p.t} r={560} a={P2.cream} b={blend(P2.mus, P2.cream, 0.4)} />],
  [Actor, cutF(Actor, "cutw")], [Medal, cutF(Medal)], [Tag, cutF(Tag)], [Gavel, cutF(Gavel, "cutw")], [Note, cutF(Note, "cutw")], [Bubble, cutF(Bubble)],
  [TopTag, ({ d, t, a, y = 270 }: any) => d.title ? <Ransom y={Math.max(218, y)} s={d.title.toUpperCase()} z={d.title.length > 16 ? 104 : 128} t={t} a={a ?? d.s + 0.1} /> : null]]);
/** Judul pembuka: tiap baris guntingan huruf */
const ppJudul = ({ d, t, k }: SP) => { const w = lines(d.title.toUpperCase(), d.title.length > 22 ? 4 : 3), z = Math.min(170, (d.icon ? 620 : 820) / (w.length * 1.35)), y0 = d.icon ? 860 : 740; return <g>{ppPlain({ k, t, rays: true })}{d.icon && restyle(<Medal x={540} y={360} r={150} n={d.icon} t={t} k={back(t, d.s + 0.05)} />, ppO)}{w.map((l, i) => <Ransom key={i} y={y0 + (i - (w.length - 1) / 2) * z * 1.4} s={l} z={z} t={t} a={d.c[i] ?? d.s + 0.17 + i * 0.16} />)}{d.caption && restyle(<Tag x={540} y={1270} s={d.caption} size={50} bg={C.paper} fill={C.ink} k={back(t, d.c[w.length] ?? d.s + 0.9)} r={-2} />, ppO)}</g>; };

/* ---------- 3. Sinematik: malam, cahaya tepi, angka menyala ---------- */
const RAMP: [number, string][] = [[0, "#04050C"], [0.22, "#0B1030"], [0.45, "#1D2658"], [0.62, "#55305F"], [0.76, "#B5473F"], [0.88, "#EE9A5C"], [1, "#FFE9C4"]], memo = new Map<string, string>();
/** Merah & kuning tetap dikenali sebagai aksen, warna lain mengikuti terang-gelapnya */
const accent = (c: string) => { const [r, g, b] = rgb(c); return r > 185 && g < 110 && b < 100 ? "#D93A3F" : r > 225 && g > 155 && g < 215 && b < 95 ? "#F0A04B" : r > 105 && g / r > 0.5 && g / r < 0.84 && b < g && r - b > 38 && r - b < 145 ? blend("#7A3B34", "#F3A874", cl((lum(c) - 0.33) / 0.45)) : ""; };
const ramp = (c: string, m = 1) => { const id = c + m; let v = memo.get(id); if (!v && m === 1) { v = accent(c); if (v) memo.set(id, v); } if (!v) { const l = Math.pow(lum(c), 1.15) * m; let i = 0; while (i < RAMP.length - 2 && l > RAMP[i + 1][0]) i++; v = blend(RAMP[i][1], RAMP[i + 1][1], cl((l - RAMP[i][0]) / (RAMP[i + 1][0] - RAMP[i][0]))); memo.set(id, v); } return v; };
const noir = (m: number): Sty => ({ shape: (type, p, c) => { const f = hex(p.fill), s = hex(p.stroke), q: any = { ...p }, k = full(type, p) || (type === "rect" && p.width >= W && p.height > 300) ? Math.min(m, 0.42) : m;
    if (f === "url(#dim)" || f === "url(#vig)") return null; if (f === "url(#glow)" || f === "url(#warm)") { q.fill = "url(#go)"; q.opacity = Math.min(0.7, (p.opacity ?? 1) * 1.1); return q; } if (f === "url(#beam)") { q.fill = "url(#bm)"; return q; }
    if (type === "text") { const l = lum(f); q.fill = p.fontSize >= 130 && !(c.card && l > 0.6) ? "url(#num)" : !c.card && l < 0.5 ? "#FFE9C4" : ramp(f); if (p.fontSize >= 130 && !c.card) q.filter = "url(#neon)"; return q; }
    if (m < 1 && type === "rect" && p.width < 34 && p.width > 10 && lum(f) > 0.7) { q.fill = "#F6A45C"; return q; } if (m < 1 && type === "circle" && p.r > 60 && lum(f) > 0.7) { q.fill = "#B0623E"; return q; }
    if (isC(f)) q.fill = m === 1 && type === "rect" && p.width >= 500 && p.width < W && lum(f) > 0.68 && !accent(f) ? ramp(lt(f, 0.72)) : ramp(f, k); if (isC(s)) q.stroke = c.tube && isC(f) ? "#070A1C" : ramp(s, m); return q; } });
const noO = noir(1), noI = noir(1), noBg = noir(0.42), noMap = noir(0.66);
const rim = (C0: any, id = "o") => (p: any) => <g filter={`url(#rim${id === "o" && p.flip === true ? "b" : id})`}>{call(C0, p, noI)}</g>;
const Glow: React.FC<{ x: number; y: number; r: number; c: string; o?: number }> = ({ x, y, r, c, o = 1 }) => <circle cx={x} cy={y} r={r} fill={`url(#g${c})`} opacity={o} />;
const Rain = ({ t, n = 80, o = 0.32 }: { t: number; n?: number; o?: number }) => <g stroke="#BFD0FF" strokeLinecap="round" opacity={o}>{K(n).map(i => { const d = 0.5 + (i % 5) * 0.22, y = ((t * 1500 * d + i * 337) % 2200) - 150, x = ((i * 173) % 1300) - y * 0.12; return <path key={i} d={`M${x} ${y}l${-9 * d} ${75 * d}`} strokeWidth={1.4 + d * 1.7} opacity={0.3 + d * 0.35} />; })}</g>;
const Dust = ({ t }: { t: number }) => <g fill="#FFC58A">{K(40).map(i => <circle key={i} cx={((i * 263 + t * 18 * (1 + (i % 3))) % 1120) - 20} cy={(i * 409 - t * 26 * (1 + (i % 4)) + 9000) % 1960} r={1.5 + (i % 4) * 1.6} opacity={0.25 + 0.3 * Math.sin(t * 2 + i)} />)}</g>;
const noPlain = ({ k, t, rays, floor }: any) => { const g = ["o", "r", "b"][k % 3], g2 = ["b", "o", "r"][k % 3]; return <g><rect width={W} height={H} fill="#080A1C" /><Glow x={540} y={760} r={1000} c={g} o={0.6} />{!floor && <Glow x={540} y={1700} r={800} c={g2} o={0.3} />}{rays && <path d="M400 -20L20 1920H1060L680 -20z" fill="url(#bm)" opacity={0.3} />}
  {floor && <><rect y={1290} width={W} height={700} fill="url(#gr)" /><Glow x={540} y={1330} r={620} c={g} o={0.2} /></>}<Dust t={t} /></g>; };
noO.sub = new Map<any, any>([[Place, (p: any) => p.n ? <g>{call(Place, p, noBg)}<Glow x={540} y={1050} r={800} c="o" o={p.n === "malam" ? 0.25 : 0.4} />{["malam", "kota", "jalan"].includes(p.n) ? <Rain t={p.t} /> : <Dust t={p.t} />}</g> : noPlain({ ...p, floor: true })], [Plain, noPlain],
  [CourtWall, (p: any) => <g>{call(CourtWall, p, noBg)}<path d="M340 -20L60 1920H1020L740 -20z" fill="url(#bm)" opacity={0.3} /><Dust t={p.t} /></g>], [Rays, (p: any) => <g><Glow x={540} y={820} r={1000} c="o" o={0.5} /><Dust t={p.t} /></g>],
  [Street, (p: any) => <g>{call(Street, p, noBg)}<Glow x={540} y={1050} r={800} c="o" o={0.35} /><Rain t={p.t} /></g>], [Drive, (p: any) => <g>{call(Drive, p, noBg)}<Glow x={540} y={700} r={760} c="o" o={0.5} /><Rain t={p.t} /></g>], [Front, (p: any) => call(Front, p, noir(0.3))],
  [Actor, rim(Actor)], [Gavel, rim(Gavel)], [Tag, (p: any) => call(Tag, p, noI)], [Medal, (p: any) => <g><Glow x={p.x} y={p.y} r={p.r * 1.9 * Math.max(0, p.k ?? 1)} c="o" o={0.55} />{call(Medal, p, noI)}</g>],
  [TopTag, ({ d, t, a, y = 270 }: any) => { if (!d.title) return null; const k = out(t, a ?? d.s + 0.1, 0.5); return k > 0 ? <g opacity={k} filter="url(#neon)" transform={`translate(0 ${(1 - k) * 34})`}><T x={540} y={Math.max(218, y)} s={d.title} size={120} max={940} fill="#FFE9C4" /></g> : null; }]]);

/** Peta: blok jalan digelapkan, pin & kalender tetap terang */
noMap.sub = noO.sub; { const f = noMap.shape; noMap.shape = (type, p, c) => (type === "path" && /^M0 0C/.test(p.d ?? "")) || (type === "circle" && p.r === 66) || c.card && type === "text" || (type === "rect" && p.width === 300) || (type === "path" && /^M-150 -50/.test(p.d ?? "")) || (type === "ellipse") ? noI.shape(type, p, c) : f(type, p, c); }

/* ---------- Dipakai Flat.tsx ---------- */
const STY: Record<string, Sty> = { sketsa: skO, kertas: ppO, sinematik: noO };
export const lookOf = (n?: string): LookName => (n && STY[n] ? (n as LookName) : "flat");
/** Waktu gambar: kertas bergerak 12 gambar per detik seperti stop-motion */
export const lookTime = (t: number) => (LK.n === "kertas" ? Math.floor(t * 12 + 1e-6) / 12 : t);
export const lookScene = (S: React.FC<SP>, name: string, p: SP): React.ReactNode => { CUR.d = p.d; CUR.k = p.k; CUR.n = 0; return LK.n === "kertas" && name === "judul" ? ppJudul(p) : restyle((S as any)(p), LK.n === "sinematik" && name === "lokasi" ? noMap : STY[LK.n]); };
export const lookOver = (n: React.ReactNode) => restyle(n, STY[LK.n], { tube: false, card: true });
/** Alas di belakang semua adegan */
export const LookBase: React.FC = () => LK.n === "sketsa" ? <rect width={W} height={H} fill={PAPER} /> : <rect width={W} height={H} fill={LK.n === "kertas" ? P2.navy : "#04050C"} />;
export const Grid: React.FC = () => <rect x={-60} y={-60} width={W + 120} height={H + 120} fill="url(#grid)" />;
/** Panah penghubung antar gambar di gaya sketsa, di celah sebelum adegan baru */
export const Arrow: React.FC<{ dx: number; dy: number; k: number }> = ({ dx, dy, k }) => <g transform={dy ? "translate(540 -36) rotate(90)" : dx > 0 ? "translate(-36 1000)" : "translate(1116 1000) scale(-1 1)"}><path d="M-120 20Q-20 -70 100 0M56 -52L104 2L36 28" pathLength={1} strokeDasharray={`${cl(k * 2.5)} 2`} stroke={INK} strokeWidth={13} fill="none" strokeLinecap="round" strokeLinejoin="round" /></g>;
/** Tepi sobekan di sisi masuk adegan baru (kertas) */
export const Torn: React.FC<{ dx: number; dy: number }> = ({ dx, dy }) => { const L = K(33), z = (i: number) => 26 + ((i * 37) % 23); return <path filter="url(#cut)" fill={P2.white} d={dy ? "M0 2" + L.map(i => `L${i * 34} ${-z(i)}`).join("") + "V2z" : dx > 0 ? "M2 0" + L.map(i => `L${-z(i)} ${i * 60}`).join("") + "H2z" : `M${W - 2} 0` + L.map(i => `L${W + z(i)} ${i * 60}`).join("") + `H${W - 2}z`} />; };
export const LookTop: React.FC = () => LK.n === "kertas" ? <><rect width={W} height={H} filter="url(#grain)" opacity={0.42} /><rect width={W} height={H} filter="url(#fiber)" opacity={0.16} /></> : LK.n === "sinematik" ? <><rect width={W} height={H} fill="url(#vg)" /><rect width={W} height={56} fill="#000" /><rect y={H - 56} width={W} height={56} fill="#000" /></> : null;
export const LookDefs: React.FC<{ t: number }> = ({ t }) => LK.n === "sketsa" ? <defs><filter id="boil" x="-5%" y="-5%" width="110%" height="110%"><feTurbulence type="fractalNoise" baseFrequency={0.014} numOctaves={2} seed={(Math.floor(t * 7) % 4) + 2} /><feDisplacementMap in="SourceGraphic" scale={10} xChannelSelector="R" yChannelSelector="G" /></filter><pattern id="grid" width={60} height={60} patternUnits="userSpaceOnUse"><path d="M60 0H0V60" stroke="#A9C4DE" strokeWidth={2} fill="none" opacity={0.42} /></pattern>
    {[...hatch].map(c => <pattern key={c} id={"m" + c.slice(1)} width={11} height={11} patternUnits="userSpaceOnUse" patternTransform="rotate(-38)"><rect width={11} height={11} fill={lt(c, 0.3)} /><rect width={11} height={6} fill={c} /><rect y={2} width={11} height={1.6} fill={dk(c, 0.12)} opacity={0.5} /></pattern>)}</defs>
  : LK.n === "kertas" ? <defs><filter id="grain" x="0" y="0" width="100%" height="100%"><feTurbulence type="fractalNoise" baseFrequency={0.8} numOctaves={3} seed={4} /><feColorMatrix values="0 0 0 0 0.25  0 0 0 0 0.18  0 0 0 0 0.1  0.9 0 0 0 -0.36" /></filter><filter id="fiber" x="0" y="0" width="100%" height="100%"><feTurbulence type="fractalNoise" baseFrequency="0.012 0.09" numOctaves={3} seed={9} /><feColorMatrix values="0 0 0 0 1  0 0 0 0 1  0 0 0 0 1  0.9 0 0 0 -0.36" /></filter>
    <filter id="cut" x="-15%" y="-15%" width="130%" height="135%"><feTurbulence type="fractalNoise" baseFrequency={0.035} numOctaves={2} seed={3} result="n" /><feDisplacementMap in="SourceGraphic" in2="n" scale={8} xChannelSelector="R" yChannelSelector="G" result="g" /><feDropShadow in="g" dx={6} dy={11} stdDeviation={8} floodColor="#1C1426" floodOpacity={0.4} /></filter>
    <filter id="cutw" x="-15%" y="-10%" width="130%" height="122%"><feMorphology in="SourceAlpha" operator="dilate" radius={9} result="d" /><feTurbulence type="fractalNoise" baseFrequency={0.03} numOctaves={2} seed={6} result="n" /><feDisplacementMap in="d" in2="n" scale={13} xChannelSelector="R" yChannelSelector="G" result="e" /><feFlood floodColor="#FBF7EC" /><feComposite in2="e" operator="in" result="w" /><feDropShadow in="w" dx={9} dy={15} stdDeviation={10} floodColor="#1C1426" floodOpacity={0.45} result="b" /><feMerge><feMergeNode in="b" /><feMergeNode in="SourceGraphic" /></feMerge></filter>
    <filter id="ps" x="-40%" y="-30%" width="180%" height="170%"><feDropShadow dx={2.5} dy={4.5} stdDeviation={3} floodColor="#1C1426" floodOpacity={0.4} /></filter></defs>
  : <defs>{[["o", "#FF9A4D"], ["b", "#4C6BFF"], ["r", "#FF2E3E"]].map(([n, c]) => <radialGradient key={n} id={"g" + n}><stop offset={0} stopColor={c} stopOpacity={0.85} /><stop offset={0.45} stopColor={c} stopOpacity={0.28} /><stop offset={1} stopColor={c} stopOpacity={0} /></radialGradient>)}
    {([["o", "#FFB066", -5], ["b", "#7FA0FF", 5]] as [string, string, number][]).map(([n, c, dx]) => <filter key={n} id={"rim" + n} x="-10%" y="-10%" width="120%" height="120%"><feOffset in="SourceAlpha" dx={dx} dy={5} result="o" /><feComposite in="SourceAlpha" in2="o" operator="out" result="e" /><feFlood floodColor={c} /><feComposite in2="e" operator="in" result="r" /><feGaussianBlur in="r" stdDeviation={9} result="h" /><feMerge><feMergeNode in="h" /><feMergeNode in="SourceGraphic" /><feMergeNode in="r" /></feMerge></filter>)}
    <filter id="neon" x="-20%" y="-60%" width="140%" height="220%"><feGaussianBlur stdDeviation={22} result="b" /><feColorMatrix in="b" values="1 0 0 0 .2  0 .6 0 0 0  0 0 .35 0 0  0 0 0 .8 0" result="c" /><feMerge><feMergeNode in="c" /><feMergeNode in="SourceGraphic" /></feMerge></filter>
    <linearGradient id="gr" x1={0} y1={0} x2={0} y2={1}><stop offset={0} stopColor="#141A3E" /><stop offset={1} stopColor="#03040A" /></linearGradient><linearGradient id="bm" x1={0} y1={0} x2={0} y2={1}><stop offset={0} stopColor="#FFE3B0" stopOpacity={0.6} /><stop offset={1} stopColor="#FFB066" stopOpacity={0} /></linearGradient>
    <linearGradient id="num" x1={0} y1={0} x2={0} y2={1}><stop offset={0} stopColor="#FFD9A0" /><stop offset={0.5} stopColor="#FF6A3D" /><stop offset={1} stopColor="#D0243A" /></linearGradient><radialGradient id="vg" cx={0.5} cy={0.45} r={0.75}><stop offset={0.5} stopColor="#000" stopOpacity={0} /><stop offset={1} stopColor="#000" stopOpacity={0.7} /></radialGradient></defs>;
