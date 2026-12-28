// Pencahayaan: setiap warna rata diubah jadi gradasi halus (terang di atas, gelap di bawah).
// sh("#hex") mencatat gradasi yang dipakai; <Defs/> diletakkan paling akhir di dalam <svg> dan menulis semuanya.
import React from "react";
const rgb = (c: string) => { const h = c.length === 4 ? c.slice(1).replace(/./g, "$&$&") : c.slice(1); return [0, 2, 4].map(i => parseInt(h.slice(i, i + 2), 16)); };
export const blend = (a: string, b: string, k: number) => { const x = rgb(a), y = rgb(b); return "#" + x.map((v, i) => Math.round(v + (y[i] - v) * k).toString(16).padStart(2, "0")).join(""); };
export const lt = (c: string, k = 0.2) => blend(c, "#ffffff", k);
/** Bayangan warna hangat condong ke merah bata, warna dingin ke biru tua, supaya tidak kusam */
export const dk = (c: string, k = 0.2) => { const [r, g, b] = rgb(c); return blend(c, r > b + 45 ? "#8A2410" : "#1A1440", r > b + 45 && g > 120 ? k * 1.15 : k); };
const soft = (c: string) => (Math.min(...rgb(c)) > 200 ? 0.07 : 0.17);
const used = new Map<string, [string, "v" | "h"]>();
export const sh = (c: string, dir: "v" | "h" = "v") => { if (!/^#([0-9a-f]{3}|[0-9a-f]{6})$/i.test(c)) return c; const id = dir + c.slice(1).toLowerCase(); used.set(id, [c, dir]); return `url(#${id})`; };
export const Defs: React.FC = () => <defs>
  {[...used].map(([id, [c, d]]) => <linearGradient key={id} id={id} x1={0} y1={0} x2={d === "h" ? 1 : 0.25} y2={d === "h" ? 0.15 : 1}><stop offset={0} stopColor={lt(c, 0.17)} /><stop offset={0.5} stopColor={c} /><stop offset={1} stopColor={dk(c, soft(c))} /></linearGradient>)}
  <radialGradient id="glow"><stop offset={0} stopColor="#fff" stopOpacity={0.95} /><stop offset={0.35} stopColor="#fff" stopOpacity={0.35} /><stop offset={1} stopColor="#fff" stopOpacity={0} /></radialGradient>
  <radialGradient id="warm"><stop offset={0} stopColor="#FFE7A8" stopOpacity={0.9} /><stop offset={1} stopColor="#FFD27A" stopOpacity={0} /></radialGradient>
  <radialGradient id="dim"><stop offset={0} stopColor="#0B0F2B" stopOpacity={0.42} /><stop offset={0.6} stopColor="#0B0F2B" stopOpacity={0.2} /><stop offset={1} stopColor="#0B0F2B" stopOpacity={0} /></radialGradient>
  <radialGradient id="vig" cx={0.5} cy={0.42} r={0.78}><stop offset={0.55} stopColor="#0B0F2B" stopOpacity={0} /><stop offset={1} stopColor="#0B0F2B" stopOpacity={0.2} /></radialGradient>
  <linearGradient id="beam" x1={0} y1={0} x2={0} y2={1}><stop offset={0} stopColor="#fff" stopOpacity={0.5} /><stop offset={1} stopColor="#fff" stopOpacity={0} /></linearGradient>
  <linearGradient id="fade" x1={0} y1={0} x2={0} y2={1}><stop offset={0} stopColor="#0B0F2B" stopOpacity={0.3} /><stop offset={1} stopColor="#0B0F2B" stopOpacity={0} /></linearGradient>
</defs>;
const SHAPE = new Set(["rect", "path", "circle", "ellipse", "g"]);
/** Terapkan gradasi ke semua bentuk dalam pohon elemen (komponen lain mengurus pencahayaannya sendiri) */
export const lit = (n: React.ReactNode): React.ReactNode => Array.isArray(n) ? n.map(lit) : !React.isValidElement(n) ? n : (() => {
  const e = n as React.ReactElement<any>, p: any = {}; if (typeof e.type === "string" && SHAPE.has(e.type) && typeof e.props.fill === "string" && !(e.props.opacity < 0.7)) p.fill = sh(e.props.fill);
  const c = e.props.children; if (c === undefined) return Object.keys(p).length ? React.cloneElement(e, p) : e;
  return Array.isArray(c) ? React.cloneElement(e, p, ...c.map(lit)) : React.cloneElement(e, p, lit(c)); })();
