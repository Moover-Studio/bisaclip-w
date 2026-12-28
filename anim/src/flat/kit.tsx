// Perangkat dasar Clip animasi 2D: palet, fungsi waktu, teks yang selalu muat, karakter bersendi, properti gambar.
// Semua waktu dalam detik; gerakan dihitung murni dari waktu (render tiap frame berdiri sendiri).
import React, { useEffect, useState } from "react";
import { dk, lt, sh } from "./light";
import { Easing, continueRender, delayRender, interpolate, staticFile } from "remotion";

export const C = { ink: "#131A3A", night: "#1B2559", night2: "#2C3A85", cream: "#FFF1D6", paper: "#FFFAF0", red: "#F04E37", yellow: "#FFB930",
  teal: "#13A89E", tealD: "#0B6E70", sky: "#8FD3F4", wood: "#8A4B2A", woodD: "#5E2F1B", white: "#fff", skin: "#F2B48C", skin2: "#C98558", grey: "#A9B0CF" };
export const F = "Mont";
/** Gaya gambar aktif: flat (2D bawaan), sketsa, kertas, sinematik. Diisi Flat.tsx tiap frame, dibaca teks & looks.tsx */
export type LookName = "flat" | "sketsa" | "kertas" | "sinematik";
/** Gaya yang sedang dirender + suara narator (bentuk mulut & waktu kata), diisi Flat.tsx */
export const LK: { n: LookName; lip: [number, string][]; words: [number, number, string][] } = { n: "flat", lip: [], words: [] };
const FILES: [string, string, string][] = [[F, "montserrat-w600", "600"], [F, "montserrat-w800", "800"], [F, "montserrat-w900", "900"], ["Marker", "permanent-marker", "400"], ["Abril", "abril-fatface", "400"], ["Bebas", "bebas-neue", "400"], ["Anton", "anton", "400"], ["Lucky", "luckiest-guy", "400"]];
/** [font, tebal] untuk teks tebal `w` di gaya aktif */
const fam = (w: number): [string, number] => LK.n === "sketsa" ? ["Marker", 400] : LK.n === "kertas" ? ["Lucky", 400] : LK.n === "sinematik" ? [w >= 900 ? "Abril" : "Bebas", 400] : [F, w];
export const cl = (v: number, a = 0, b = 1) => Math.max(a, Math.min(b, v));
export const mix = (a: number, b: number, k: number) => a + (b - a) * k;
export const ez = (t: number, a: number, b: number) => interpolate(t, [a, b], [0, 1], { extrapolateLeft: "clamp", extrapolateRight: "clamp", easing: Easing.bezier(0.6, 0, 0.1, 1) });
export const out = (t: number, a: number, d = 0.4) => interpolate(t, [a, a + d], [0, 1], { extrapolateLeft: "clamp", extrapolateRight: "clamp", easing: Easing.out(Easing.cubic) });
export const back = (t: number, a: number, d = 0.45) => interpolate(t, [a, a + d], [0, 1], { extrapolateLeft: "clamp", extrapolateRight: "clamp", easing: Easing.out(Easing.back(2)) });
export const slam = (t: number, a: number, d = 0.16) => interpolate(t, [a - d, a], [0, 1], { extrapolateLeft: "clamp", extrapolateRight: "clamp", easing: Easing.in(Easing.cubic) });
/** Getaran yang mereda setelah benturan di detik a */
export const shake = (t: number, a: number, amp = 18, d = 0.4) => (t < a || t > a + d ? 0 : Math.sin((t - a) * 70) * amp * (1 - (t - a) / d) ** 2);

let ctx: CanvasRenderingContext2D | null = null;
export const Fonts: React.FC<{ children: React.ReactNode }> = ({ children }) => {
  const [h] = useState(() => delayRender("font"));
  const [ok, setOk] = useState(false);
  useEffect(() => {
    Promise.all((LK.n === "flat" ? FILES.slice(0, 3) : FILES).map(async ([n, u, weight]) => { const f = new FontFace(n, `url(${staticFile(`fonts/${u}.ttf`)})`, { weight }); await f.load(); (document.fonts as any).add(f); }))
      .then(() => { setOk(true); continueRender(h); });
  }, []);
  return ok ? <>{children}</> : null;
};
export const textW = (s: string, size: number, w = 900) => { ctx ??= document.createElement("canvas").getContext("2d")!; const [f, q] = fam(w); ctx.font = `${q} ${size}px ${f}`; return ctx.measureText(s).width; };
export const wid = (s: string, size: number, f: string) => { ctx ??= document.createElement("canvas").getContext("2d")!; ctx.font = `${size}px ${f}`; return ctx.measureText(s).width; };
/** Teks SVG yang ukurannya selalu muat di lebar `max` */
export const T: React.FC<{ x: number; y: number; s: string; size: number; max?: number; fill?: string; w?: number; anchor?: "middle" | "start" | "end"; o?: number; fit?: string; shadow?: boolean }> =
  ({ x, y, s, size, max = 940, fill = C.white, w = 900, anchor = "middle", o = 1, fit, shadow }) => {
    if (shadow && LK.n !== "flat") return null;   // bayangan huruf: gaya lain punya efeknya sendiri
    const [ff, fw] = fam(w);
    const z = Math.min(size, (size * max) / Math.max(1, textW(fit ?? s, size, w)));
    return <text x={x} y={LK.n === "kertas" ? y + z * 0.05 : y} fontFamily={ff} fontWeight={fw} fontSize={z} fill={fill} textAnchor={anchor} dominantBaseline="central" opacity={o}>{s}</text>;
  };
/** z = jarak ke kamera (dibaca depth() di scenes.tsx), kosong = sejajar tokoh */
export const G: React.FC<{ x?: number; y?: number; s?: number; r?: number; o?: number; z?: number; children: React.ReactNode }> = ({ x = 0, y = 0, s = 1, r = 0, o = 1, children }) =>
  <g transform={`translate(${x} ${y}) rotate(${r}) scale(${Math.max(0, s)})`} opacity={o}>{children}</g>;
/** Label dengan latar, lebar mengikuti teks */
export const Tag: React.FC<{ x: number; y: number; s: string; size?: number; bg?: string; fill?: string; k?: number; r?: number }> = ({ x, y, s, size = 46, bg = C.ink, fill = C.white, k = 1, r = 0 }) => {
  const z = Math.min(size, size * (900 / Math.max(1, textW(s, size, 800) + size * 1.3))); size = z;
  const w = textW(s, size, 800) + size * 1.3, h = size * 1.75;
  return <G x={x} y={y} s={k} r={r}><rect x={-w / 2} y={-h / 2 + 9} width={w} height={h} rx={h * 0.3} fill="#0B0F2B" opacity={0.28} /><rect x={-w / 2} y={-h / 2} width={w} height={h} rx={h * 0.3} fill={sh(bg)} /><rect x={-w / 2 + 3} y={-h / 2 + 3} width={w - 6} height={h - 6} rx={h * 0.27} fill="none" stroke="#fff" strokeOpacity={0.22} strokeWidth={3} /><T x={0} y={2} s={s} size={size} w={800} fill={fill} max={2000} /></G>;
};

export { Actor, Person } from "./person";
export type { Cast, Mood } from "./person";

export const Rings: React.FC<{ x: number; y: number; t: number; n?: number; r?: number; color?: string; from?: number; speed?: number; dir?: [number, number] }> = ({ x, y, t, n = 4, r = 330, color = C.yellow, from = 60, speed = 1.3, dir }) =>
  <g fill="none" stroke={color} strokeLinecap="round">{Array.from({ length: n }).map((_, i) => { const k = ((t * speed + i / n) % 1), R = mix(from, r, k);
    const p = dir ? `M${x + Math.cos(dir[0]) * R} ${y + Math.sin(dir[0]) * R}A${R} ${R} 0 0 1 ${x + Math.cos(dir[1]) * R} ${y + Math.sin(dir[1]) * R}` : `M${x - R} ${y}a${R} ${R} 0 1 1 ${R * 2} 0a${R} ${R} 0 1 1 ${-R * 2} 0`;
    return <path key={i} d={p} strokeWidth={mix(16, 3, k)} opacity={(1 - k) * 0.85} />; })}</g>;
export const Burst: React.FC<{ x: number; y: number; k: number; r?: number; n?: number; color?: string }> = ({ x, y, k, r = 260, n = 12, color = C.yellow }) => k <= 0 || k >= 1 ? null :
  <g stroke={color} strokeWidth={14 * (1 - k)} strokeLinecap="round">{Array.from({ length: n }).map((_, i) => { const a = (i / n) * 6.283 + 0.2, a0 = r * (0.35 + 0.5 * k), a1 = r * (0.5 + 0.75 * k); return <path key={i} d={`M${x + Math.cos(a) * a0} ${y + Math.sin(a) * a0}L${x + Math.cos(a) * a1} ${y + Math.sin(a) * a1}`} />; })}</g>;
export const Gavel: React.FC<{ x: number; y: number; s?: number; r: number }> = ({ x, y, s = 1, r }) => <G x={x} y={y} s={s} r={r}>
  <path d="M40 -15Q200 -11 300 -17Q400 -26 436 -18Q452 0 436 18Q400 26 300 17Q200 11 40 15z" fill={sh(C.wood)} /><path d="M60 -7Q240 -4 420 -11" stroke={lt(C.wood, 0.35)} strokeWidth={5} fill="none" opacity={0.6} strokeLinecap="round" />{[300, 322].map(q => <rect key={q} x={q} y={-20} width={9} height={40} rx={4} fill={C.yellow} />)}
  <path d="M-64 -128H64Q78 -128 78 -112V-84Q66 0 78 84V112Q78 128 64 128H-64Q-78 128 -78 112V84Q-66 0 -78 -84V-112Q-78 -128 -64 -128z" fill={sh(C.wood, "h")} /><path d="M20 -128H64Q78 -128 78 -112V-84Q66 0 78 84V112Q78 128 64 128H20Q44 0 20 -128z" fill={C.woodD} opacity={0.55} />
  <path d="M-52 -108Q-40 0 -52 108M-24 -60Q-18 0 -24 60" stroke={dk(C.wood, 0.3)} strokeWidth={4} fill="none" opacity={0.5} strokeLinecap="round" />{[-100, 72].map(q => <g key={q}><rect x={-86} y={q} width={172} height={28} rx={8} fill={sh(C.yellow, "h")} /><rect x={-70} y={q + 5} width={60} height={6} rx={3} fill="#fff" opacity={0.6} /></g>)}</G>;
export const Note: React.FC<{ x: number; y: number; r: number; s?: number; flip?: number }> = ({ x, y, r, s = 1, flip = 1 }) => <g transform={`translate(${x} ${y}) rotate(${r}) scale(${s} ${s * flip})`}>
  <rect x={-120} y={-58} width={240} height={116} rx={8} fill={sh("#E5484D", "h")} /><rect x={-110} y={-48} width={220} height={96} rx={5} fill="none" stroke="#FFC9C2" strokeWidth={3} /><path d="M-104 30Q-60 -10 -30 20T40 16T106 24M-104 40Q-60 6 -30 32T40 28T106 36" stroke="#FFC9C2" strokeWidth={2.500} fill="none" opacity={0.6} /><ellipse cx={-42} cy={-2} rx={27} ry={33} fill="#FFD9D3" /><circle cx={-42} cy={-12} r={10} fill="#C5575A" /><path d="M-62 24q2 -22 20 -22t20 22z" fill="#C5575A" /><T x={46} y={-14} s="100.000" size={27} max={100} fill="#FFF1EE" /><rect x={12} y={6} width={70} height={7} rx={3} fill="#FFC9C2" opacity={0.7} /></g>;

/** Pecah teks jadi maks. n baris yang seimbang */
export const lines = (s: string, n = 2): string[] => {
  const w = (s ?? "").split(/\s+/).filter(Boolean); if (n <= 1 || w.length < 2) return [w.join(" ")];
  let best = [w.join(" ")], bv = best[0].length;
  const go = (from: number, left: number, acc: string[]) => { if (left === 1) { const L = [...acc, w.slice(from).join(" ")], v = Math.max(...L.map(x => x.length)); if (v < bv) { bv = v; best = L; } return; }
    for (let i = from + 1; i <= w.length - left + 1; i++) go(i, left - 1, [...acc, w.slice(from, i).join(" ")]); };
  for (let q = 2; q <= Math.min(n, w.length); q++) go(0, q, []);
  return best;
};
/** Judul beberapa baris, ukuran seragam, selalu muat */
export const Title: React.FC<{ x?: number; y: number; s: string; size?: number; n?: number; max?: number; fill?: string; k?: number; lh?: number }> = ({ x = 540, y, s, size = 92, n = 2, max = 900, fill = C.white, k = 1, lh = 1.12 }) => {
  const L = lines(s, n), z = Math.min(size, ...L.map(l => (size * max) / Math.max(1, textW(l, size))));
  return <G x={x} y={y} s={k}>{L.map((l, i) => <T key={i} x={0} y={(i - (L.length - 1) / 2) * z * lh} s={l} size={z} max={5000} fill={fill} />)}</G>;
};
