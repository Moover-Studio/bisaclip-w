// Kamera & kedalaman: tiap lapisan bergeser sesuai jaraknya (z: 0 = sangat jauh, 1 = tokoh, 2 = tepat di depan lensa).
// Murni dari waktu & data adegan. Komponen di sini tanpa hook supaya bisa dibongkar looks.tsx.
import React from "react";
import { LK, cl, mix } from "./kit";
export type Cam = { x: number; y: number; s: number; r: number; bg: number; blur: number };
type D = { s: number; e: number; kamera?: string; who?: { mood: string }[]; c?: (number | null)[]; latar?: string; scene: string };
/** Adegan berisi tokoh: gerak kamera penuh. Selain itu (kartu, angka, daftar) gerak kecil supaya teks tetap terbaca */
const STAGE = new Set(["tokoh", "dialog", "massa", "uang", "tanya", "penjara", "wajah", "meja", "kios", "konferensi", "papan", "tangkap", "jalan", "kendara", "telepon"]);
const AUTO = ["masuk", "geser", "naik", "mundur", "miring"];
export const camOf = (d: D, k: number, t: number): Cam => {
  const u = cl((t - d.s) / Math.max(0.5, d.e - d.s)), e = 0.4 * u + 0.6 * u * u * (3 - 2 * u), m = d.who?.[0]?.mood ?? "", st = STAGE.has(d.scene), a = st ? 1 : 0.4, dir = k % 2 ? -1 : 1;
  const n = d.kamera || (st && m === "kaget" ? "kejut" : st && m === "marah" ? "goyang" : st && (m === "sedih" || m === "lelah") ? "mundur" : AUTO[(k * 2 + (d.latar ?? "").length) % 5]);
  const c = { x: 0, y: 0, s: 1.03, r: 0, bg: 1, blur: 0 };
  if (n === "masuk") c.s = mix(1.02, 1.12, e); else if (n === "mundur") { c.s = mix(1.13, 1.02, e); c.y = mix(18, 0, e); }
  else if (n === "geser") { c.x = mix(-46, 46, e) * dir; c.s = 1.05; } else if (n === "naik") { c.y = mix(46, -22, e); c.s = mix(1.04, 1.08, e); }
  else if (n === "miring") { c.r = mix(-1.5, 1.2, e) * dir; c.x = mix(-24, 24, e) * dir; c.s = mix(1.05, 1.1, e); }
  else if (n === "goyang") { c.s = mix(1.05, 1.1, e); c.x = Math.sin(t * 7.3) * 7 + Math.sin(t * 12.1 + 1) * 5; c.y = Math.sin(t * 8.9 + 2) * 6 + Math.sin(t * 14.3) * 3; c.r = Math.sin(t * 6.1) * 0.35; }
  else if (n === "kejut") { const q = cl((t - d.s - 0.15) / 0.7), z = 1 - (1 - q) ** 3; c.s = mix(1, 1.13, z) + 0.015 * u; c.bg = mix(1.26, 1, z); }
  // Entakan kecil saat kata pemicu pertama diucapkan
  const p = d.c?.[0]; if (p != null && t > p && t < p + 0.4) c.s += 0.022 * (1 - (t - p) / 0.4) ** 2;
  c.x = c.x * a + Math.sin(t * 0.8 + k) * 4; c.y = c.y * a + Math.cos(t * 0.63 + k * 2) * 4; c.s = st ? c.s : 1.03 + (c.s - 1.03) * a; c.r *= st ? 1 : 0;
  // Fokus berpindah: latar tajam sebentar, lalu kabur saat tokoh mulai jadi pusat perhatian
  c.blur = cl((t - d.s - 0.25) / 0.6); return c; };
/** Transform satu lapisan. o = perbesaran dasar supaya tepi latar tidak pernah terlihat */
export const layer = (c: Cam, z: number, o = 1) => { const s = 1 + (c.s - 1) * z; return `translate(${(540 - c.x * z).toFixed(2)} ${(960 - c.y * z).toFixed(2)}) rotate(${(c.r * Math.min(1, 0.6 + z * 0.4)).toFixed(3)}) scale(${s.toFixed(4)}) translate(-540 -960)` + (o !== 1 || c.bg !== 1 ? ` translate(540 1290) scale(${(o * (z < 0.9 ? c.bg : 1)).toFixed(4)}) translate(-540 -1290)` : ""); };
/** Kabur lensa: hanya untuk gaya yang memang seperti difoto (2D & sinematik); kertas & sketsa memakai jarak dan bayangan saja */
export const dof = (px: number) => (LK.n === "flat" || LK.n === "sinematik") && px >= 0.4 ? `blur(${(Math.round(px * 4) / 4).toFixed(2)}px)` : undefined;
/** Lapisan latar. c kosong = tanpa kamera */
export const Ly: React.FC<{ c?: Cam; z: number; b?: number; children?: React.ReactNode }> = ({ c, z, b = 0, children }) => c ? <g transform={layer(c, z, 1.12)} filter={b ? dof(b * c.blur) : undefined}>{children}</g> : <g>{children}</g>;
