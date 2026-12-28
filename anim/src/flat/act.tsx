// Mesin akting Clip animasi: tokoh digerakkan oleh urutan pose (kunci), bukan gelombang sinus.
// Tiap pindah pose punya ancang-ancang, lewat sedikit lalu kembali; kepala mendahului, tangan & pergelangan menyusul.
import React from "react";
import type { Hand, P2 } from "./person";
export type Pose = { lh: P2; rh: P2; le: P2; re: P2; hl: Hand; hr: Hand; wl: number; wr: number; lean: number; tilt: number; nod: number; turn: number; lx: number; ly: number; brow: number; frown: number; lid: number; wide: number; smile: number; hx: number; sit: number; pr: number; blink?: number; mouth?: Mouth };
export type Mouth = { w: number; h: number; teeth: number; tongue: number };
/** [detik, lama, pose tujuan, "b" = dengan ancang-ancang, "o" = halus tanpa pantulan] */
export type Key = [number, number, Partial<Pose>, ("b" | "o")?];
/** [detik mulai, bentuk mulut A–H / X] */
export type Cue = [number, string];
export type Word = [number, number, string];
export const REST: Pose = { lh: [-68, -236], rh: [68, -236], le: [-80, -308], re: [80, -308], hl: "relax", hr: "relax", wl: 0, wr: 0, lean: 0, tilt: 0, nod: 0, turn: 0, lx: 0, ly: 0, brow: 0, frown: 0, lid: 0.12, wide: 0, smile: 0, hx: 0, sit: 0, pr: 0 };
const spring = (u: number) => (u <= 0 ? 0 : u >= 1.7 ? 1 : 1 - Math.exp(-5.4 * u) * (Math.cos(5 * u) + 0.95 * Math.sin(5 * u)));
const ease = (u: number, e?: string) => { if (e === "o") { const v = Math.min(1, Math.max(0, u)); return v * v * v * (v * (v * 6 - 15) + 10); } if (e === "b") return u <= 0 ? 0 : u < 0.22 ? -0.1 * Math.sin((Math.PI * u) / 0.22) : spring((u - 0.22) / 0.78); return spring(u); };
/** Selisih waktu antar bagian tubuh (detik): mata → kepala → badan → lengan → pergelangan */
const LAG: Partial<Record<keyof Pose, number>> = { lx: -0.12, ly: -0.12, turn: -0.06, tilt: -0.03, nod: -0.03, brow: -0.08, frown: -0.06, wide: -0.08, lh: 0.05, rh: 0.05, le: 0.02, re: 0.02, wl: 0.12, wr: 0.12, pr: 0.05, hl: 0.12, hr: 0.12 };
const noise = (n: number) => { const x = Math.sin(n * 127.1) * 43758.5453; return x - Math.floor(x); };
export const poseAt = (t: number, keys: Key[], base: Partial<Pose> = {}, seed = 0): Pose => {
  const p: any = { ...REST, ...base };
  for (const n of Object.keys(p) as (keyof Pose)[]) for (const [at, d, to, e] of keys) { const v: any = (to as any)[n]; if (v === undefined) continue; const u = (t - at - (LAG[n] ?? 0)) / d; if (u <= 0) continue;
    if (typeof v === "string") { if (u > 0.3) p[n] = v; continue; } const k = ease(u, e);
    if (Array.isArray(v)) { const a = p[n], dx = v[0] - a[0], dy = v[1] - a[1], arc = Math.sin(Math.PI * Math.min(1, Math.max(0, u))) * 0.14 * (n === "lh" || n === "le" ? 1 : -1); p[n] = [a[0] + dx * k + dy * arc, a[1] + dy * k - dx * arc]; } else p[n] = p[n] + (v - p[n]) * k; }
  // Hidup saat diam: napas, geser berat badan, lirikan kecil, kedipan
  p.lean += Math.sin(t * 0.9 + seed * 2) * 0.6; p.hx += Math.sin(t * 0.7 + seed) * 2; p.lh = [p.lh[0], p.lh[1] + Math.sin(t * 2.3 + seed) * 1.4]; p.rh = [p.rh[0], p.rh[1] + Math.sin(t * 2.3 + seed + 0.6) * 1.4];
  const g = Math.floor(t / 1.3 + seed * 0.37); p.lx += (noise(g + seed) - 0.5) * 0.3; p.ly += (noise(g * 3 + seed) - 0.5) * 0.16;
  const b = Math.floor(t / 2.3 + seed * 0.43), bt = (t / 2.3 + seed * 0.43 - b) * 2.3 - noise(b + 9) * 1.2; p.blink = p.wide > 0.5 ? 0 : bt > 0 && bt < 0.16 ? Math.sin((Math.PI * bt) / 0.16) : 0;
  return p; };
/** Tekanan kata: anggukan kepala, alis, dan ayunan tangan mengikuti kata-kata panjang yang diucapkan */
export const speak = (p: Pose, t: number, words: Word[], a: number, b: number, amp = 1, hands = 1): Pose => { let n = 0, h = 0;
  for (const [s, , w] of words) { if (s < a || s > b || w.length < 4) continue; const u = t - s + 0.05; if (u < 0 || u > 0.7) continue; const k = Math.sin(Math.min(1, u / 0.16) * Math.PI * 0.5) * Math.exp(-u * 5.5); n += k * (w.length > 6 ? 1 : 0.6); h += k; }
  return { ...p, nod: p.nod + n * 5 * amp, tilt: p.tilt + n * 1.4 * amp, brow: p.brow + n * 0.35 * amp, rh: p.hr === "fist" ? p.rh : [p.rh[0] + h * 5 * hands, p.rh[1] + h * 15 * hands], lh: p.hl === "fist" ? p.lh : [p.lh[0] - h * 4 * hands, p.lh[1] + h * 12 * hands] }; };
/** Bentuk mulut Rhubarb (A–H, X) → ukuran, dihaluskan antar bunyi */
const SH: Record<string, Mouth> = { X: { w: 10, h: 0, teeth: 0, tongue: 0 }, A: { w: 10, h: 0, teeth: 0, tongue: 0 }, B: { w: 11.5, h: 3.4, teeth: 1, tongue: 0 }, C: { w: 11, h: 7.4, teeth: 0.7, tongue: 0.5 }, D: { w: 12, h: 11.5, teeth: 0.8, tongue: 1 }, E: { w: 8.6, h: 8, teeth: 0.3, tongue: 0.6 }, F: { w: 5.6, h: 5.4, teeth: 0, tongue: 0.2 }, G: { w: 10.5, h: 3.4, teeth: 1, tongue: 0 }, H: { w: 10, h: 7.6, teeth: 0.6, tongue: 1 } };
export const mouthAt = (t0: number, cues: Cue[]): Mouth => { const t = t0 + 0.035; let i = -1, hi = cues.length; while (hi - i > 1) { const m = (i + hi) >> 1; if (cues[m][0] <= t) i = m; else hi = m; } if (i < 0) return SH.X;
  const n = SH[cues[i][1]] ?? SH.X, q = SH[cues[Math.max(0, i - 1)][1]] ?? SH.X, k = Math.min(1, (t - cues[i][0]) / 0.075), e = k * k * (3 - 2 * k), m = (x: number, y: number) => x + (y - x) * e; return { w: m(q.w, n.w), h: m(q.h, n.h), teeth: m(q.teeth, n.teeth), tongue: m(q.tongue, n.tongue) }; };
/** Tanpa Rhubarb: bentuk mulut dikira-kira dari ejaan tiap kata (Bahasa Indonesia dibaca seperti ditulis) */
const LET: Record<string, string> = { a: "D", i: "B", e: "C", o: "E", u: "F", m: "A", b: "A", p: "A", f: "G", v: "G", l: "H" };
export const guessLip = (words: Word[]): Cue[] => { const out: Cue[] = []; let end = -1; for (const [a, b, w] of words) { if (end >= 0 && a - end > 0.12) out.push([end, "X"]); const v = [...w.toLowerCase()].map(c => LET[c]).filter(Boolean); const u = v.length ? v : ["B"], d = Math.max(0.05, (b - a) / u.length); u.forEach((c, i) => { if (a + i * d < b) out.push([a + i * d, c]); }); end = b; } if (end >= 0) out.push([end, "X"]); return out; };

/* ---------- Koleksi aksi ---------- */
type PP = Partial<Pose>;
/** Raut dasar per suasana (frown negatif = alis sedih) */
const FACE: Record<string, PP> = { biasa: { smile: 0.25 }, senang: { smile: 1.05, brow: 0.5 }, marah: { frown: 1, smile: -0.7, brow: -0.1, lean: 2 }, kaget: { wide: 1, brow: 1.3, smile: -0.3, lean: -4 }, sedih: { frown: -0.8, smile: -1, brow: 0.3, nod: 5, ly: 0.5, lid: 0.32, lean: 3 }, lelah: { lid: 0.5, nod: 5, smile: -0.45, lean: 3, frown: -0.3 } };
const EAR: PP = { rh: [71, -408], re: [104, -322], hr: "genggam", pr: 8, wr: -6, turn: 0.4, tilt: 4 }, HOLD: PP = { rh: [32, -312], re: [88, -272], hr: "genggam", pr: 32, wr: 0, turn: 0.08, tilt: 4, nod: 5, ly: 0.9 };
const L0: PP = { lh: [-68, -236], le: [-80, -308], hl: "relax", wl: 0 }, R0: PP = { rh: [68, -236], re: [80, -308], hr: "relax", wr: 0 }, HIP: PP = { lh: [-62, -262], le: [-106, -318], hl: "fist" }, HIPR: PP = { rh: [62, -262], re: [106, -318], hr: "fist" };
const TELL: PP = { lh: [-114, -326], le: [-104, -266], hl: "open", wl: -14 }, TELR: PP = { rh: [114, -326], re: [104, -266], hr: "open", wr: 14 };
/** aksi → [pose masuk, pose saat kata pemicu, pose selingan, pose awal sebelum bergerak?] */
const A: Record<string, [PP, PP, PP, PP?]> = {
  jelaskan: [TELR, { rh: [122, -350], ...TELL, brow: 0.8, tilt: 3 }, { rh: [44, -298], re: [100, -288], hr: "open", wr: -22, ...L0, tilt: -3 }],
  tunjuk: [{ rh: [128, -396], re: [110, -316], hr: "point", turn: 0.35 }, { rh: [140, -410], lean: 4, brow: 0.6 }, { rh: [114, -376], lean: 0, turn: 0.1 }],
  lipat: [{ lh: [37, -322], le: [-92, -314], rh: [-37, -306], re: [92, -314], hl: "relax", hr: "relax" }, { tilt: 5, lean: -3, brow: 0.6 }, { tilt: -4, lean: 0, turn: -0.25 }],
  pikir: [{ lh: [30, -304], le: [-90, -302], hl: "relax", rh: [20, -398], re: [84, -316], hr: "fist", ly: -0.7, lx: 0.5, tilt: 6 }, { brow: 1, tilt: 9, lx: 0.8 }, { lx: -0.7, tilt: 2, brow: 0.2 }],
  lambai: [{ rh: [108, -484], re: [114, -400], hr: "open", smile: 0.9 }, { brow: 0.7, tilt: 6 }, { tilt: 0 }],
  pinggang: [{ ...HIP, ...HIPR }, { lean: 3, tilt: 5, brow: 0.5 }, { ...TELR, lean: 0, tilt: -3 }],
  takut: [{ lh: [-58, -424], le: [-94, -334], rh: [58, -424], re: [94, -334], hl: "open", hr: "open", wide: 1, brow: 1.4, smile: -0.8, lean: -6 }, { lean: -10, tilt: -5 }, { lean: -4, turn: 0.3 }],
  borgol: [{ lh: [-19, -296], rh: [19, -296], le: [-88, -302], re: [88, -302], hl: "fist", hr: "fist", nod: 6, ly: 0.7 }, { nod: 10, tilt: 5, lid: 0.45 }, { nod: 2, turn: -0.3 }],
  tolak: [{ rh: [104, -392], re: [112, -314], hr: "open", wr: 4, lean: -3, smile: -0.5 }, { rh: [96, -408], lh: [-96, -400], le: [-112, -316], hl: "open", lean: -5, frown: 0.9 }, { ...L0, rh: [110, -376], lean: -2 }],
  geleng: [{ ...HIP, smile: -0.5 }, { frown: 0.6 }, { tilt: 3 }],
  angguk: [{ ...HIP, smile: 0.7 }, { ...TELR, brow: 0.5 }, { ...R0, tilt: 4 }],
  hitung: [{ rh: [98, -416], re: [116, -338], hr: "point", ...HIP, tilt: 3 }, { rh: [104, -432], hr: "tiga", brow: 0.9, lean: 2 }, { rh: [94, -404], tilt: -2 }],
  cek_hp: [{ lh: [2, -298], le: [-86, -286], hl: "point", wl: -12 }, { brow: 1, nod: 3, lh: [-6, -290] }, { lh: [4, -304], nod: 6, tilt: 1 }, HOLD],
  telepon: [TELL, { lh: [-122, -350], brow: 0.8, tilt: 6 }, { lh: [-34, -292], le: [-98, -290], hl: "open", wl: 20, tilt: 1 }, EAR],
  angkat_telepon: [{ brow: 0.7, tilt: 7 }, { ...EAR, ly: 0, nod: 0, brow: 0.4 }, { ...TELL, tilt: 6 }, HOLD],
  tutup_telepon: [{ frown: 0.7, smile: -0.7, turn: 0.1 }, { ...HOLD, lh: [0, -302], le: [-88, -288], hl: "point", wl: -14 }, { ...L0, nod: 0, ly: 0, lx: 0.4 }, EAR],
  ketik: [{ nod: 9, tilt: -4 }, { nod: -3, ly: -0.6, brow: 1, tilt: 3 }, { nod: 8, ly: 1, tilt: 4, brow: 0 }, { lh: [-34, -228], rh: [34, -228], le: [-100, -286], re: [100, -286], nod: 7, ly: 1 }],
  duduk: [{ ...TELR, tilt: 3 }, { rh: [118, -346], brow: 0.7, tilt: 6 }, { rh: [48, -238], re: [96, -300], hr: "relax", tilt: -2 }, { sit: 1, lh: [-46, -232], le: [-92, -300], rh: [48, -238], re: [96, -300] }],
  pegang: [{ rh: [62, -338], re: [104, -284], hr: "genggam", turn: 0.15 }, { rh: [98, -350], re: [112, -284], ...TELL, brow: 0.7, tilt: 4 }, { rh: [58, -330], ...L0, tilt: -2 }],
  baca: [{ lh: [-6, -300], le: [-88, -286], hl: "point", wl: -8 }, { brow: 0.9, nod: 4, lh: [2, -286] }, { lh: [-10, -308], tilt: -2, nod: 7 }, { rh: [44, -314], re: [94, -272], hr: "genggam", nod: 6, ly: 0.9, tilt: 3 }],
  mohon: [{ lh: [-9, -318], le: [-94, -288], rh: [9, -318], re: [94, -288], hl: "relax", hr: "relax", wl: -66, wr: 66, frown: -0.8, brow: 0.5 }, { nod: 9, lean: 5, lh: [-9, -332], rh: [9, -332] }, { nod: 2, lean: 1, tilt: 5 }],
  sorak: [{ lh: [-104, -496], le: [-114, -408], rh: [104, -496], re: [114, -408], hl: "fist", hr: "fist", smile: 1.2, nod: -4 }, { lh: [-96, -514], rh: [96, -514], lean: 3 }, { lh: [-112, -470], rh: [112, -470], lean: -3 }],
  bahu: [{ ...TELL, ...TELR, brow: 1.1, tilt: 7, smile: -0.4 }, { lh: [-124, -346], rh: [124, -346], tilt: -6, brow: 1.4 }, { ...L0, ...R0, tilt: 3, brow: 0.4 }],
  tutup_muka: [{ rh: [22, -446], re: [90, -356], hr: "open", wr: -10, nod: 9, lid: 0.95, smile: -0.8, ...HIP }, { nod: 13, lean: 5 }, { rh: [70, -330], re: [104, -290], hr: "relax", nod: 4, lid: 0.35 }],
  hormat: [{ rh: [52, -484], re: [118, -414], hr: "relax", nod: -2, lean: -1 }, { nod: 0, brow: 0.4 }, { ...R0 }],
};
/** Benda yang otomatis ada di tangan kanan */
export const HELD: Record<string, string> = { telepon: "ponsel", angkat_telepon: "ponsel", tutup_telepon: "ponsel", cek_hp: "ponsel", baca: "dokumen" };
/** Aksi yang cocok kalau storyboard tidak menyebutkannya */
const AUTO: Record<string, string[]> = { biasa: ["jelaskan", "pinggang", "jelaskan", "lipat", "pikir"], senang: ["jelaskan", "sorak", "angguk", "lambai"], marah: ["tunjuk", "tolak", "pinggang"], kaget: ["takut", "bahu"], sedih: ["tutup_muka", "mohon", "lesu"], lelah: ["tutup_muka", "lesu", "pinggang"] };
export const autoAksi = (mood: string, v: number) => { const l = AUTO[mood] ?? AUTO.biasa; return l[v % l.length]; };
/** Pose tokoh pada detik t untuk satu adegan (s–e). cue = saat kata pemicu; lip / words = suara narator (hanya kalau tokoh sedang bicara). */
export const perform = (aksi: string, mood: string, t: number, s: number, e: number, cue: number, seed: number, fix: PP = {}, voice?: { lip: Cue[]; words: Word[] }): Pose => {
  const f = FACE[mood] ?? FACE.biasa, [a, b, c, z] = A[aksi] ?? [{ tilt: 4 }, { tilt: -3, nod: (f.nod ?? 0) + 3 }, { turn: 0.25, tilt: 2 }], keys: Key[] = [], at = Math.max(s + 0.6, Math.min(cue, e - 0.5));
  keys.push([s + 0.05, 0.46, a, "b"], [at - 0.06, 0.42, b, "b"]);
  // Adegan panjang tidak boleh diam: selingan dan pose utama bergantian
  for (let x = at + 1.35, i = 0; x < e - 0.45; x += 1.45, i++) keys.push([x, 0.5, i % 2 ? { ...a, ...b } : c, i % 2 ? "b" : undefined]);
  if (aksi === "geleng" || aksi === "tolak") [-0.55, 0.5, -0.4, 0].forEach((v, i) => keys.push([at + 0.16 + i * 0.27, 0.27, { turn: v, tilt: v * 5 }, "o"]));
  if (aksi === "angguk") [9, -1, 8, 0].forEach((v, i) => keys.push([at + 0.1 + i * 0.22, 0.24, { nod: v }, "o"]));
  let p = poseAt(t, keys.sort((x, y) => x[0] - y[0]), { ...f, ...z }, seed);
  const w = t - s;
  if (aksi === "lambai" && w > 0.4) { p.rh = [p.rh[0] + Math.sin(t * 9) * 13, p.rh[1]]; p.wr += Math.sin(t * 9 - 0.7) * 16; }
  if (aksi === "sorak" && w > 0.3) { const u = Math.abs(Math.sin(t * 6)) * 14; p.rh = [p.rh[0], p.rh[1] - u]; p.lh = [p.lh[0], p.lh[1] - u * 0.8]; }
  if (aksi === "ketik") { p.rh = [p.rh[0], p.rh[1] - Math.max(0, Math.sin(t * 21)) * 5]; p.lh = [p.lh[0], p.lh[1] - Math.max(0, Math.sin(t * 21 + 2)) * 5]; }
  if (aksi === "takut" || mood === "kaget") p.hx += Math.sin(t * 34) * 1.6 * Math.exp(-Math.max(0, w - 0.3) * 1.2);
  p = { ...p, ...fix }; if (voice) p = { ...speak(p, t, voice.words, s, e, 1, ["ketik", "lipat", "pinggang", "mohon", "borgol", "tutup_muka", "hormat"].includes(aksi) ? 0 : 0.8), mouth: mouthAt(t, voice.lip) };
  else if (mood === "kaget") p.mouth = { w: 8.5, h: 10 * Math.min(1, Math.max(0, w / 0.25)), teeth: 0, tongue: 0.5 };
  return p; };
