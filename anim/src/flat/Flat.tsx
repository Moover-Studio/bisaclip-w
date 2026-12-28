// Clip animasi gaya 2D: merangkai adegan (scenes.tsx) dengan transisi geser, penanda langkah & merek.
// FlatStills = satu frame per adegan, dipakai untuk pratinjau storyboard sebelum render.
import React from "react";
import { AbsoluteFill, useCurrentFrame } from "remotion";
import { C, Cast, Fonts, LK, Tag, cl, ez } from "./kit";
import { FShot, SCENES } from "./scenes";
import { Defs } from "./light";
import { Cue, Word, guessLip } from "./act";
import { Arrow, Grid, LookBase, LookDefs, LookTop, Torn, lookOf, lookOver, lookScene, lookTime } from "./looks";

export type FlatProps = { fps: number; width: number; height: number; duration: number; lang: string; accent: string; brand: string; note: string; look?: string; lip?: Cue[]; words?: Word[]; cast: Cast[]; shots: FShot[]; steps: { names: string[]; ranges: [number, number][] } };
const W = 1080, H = 1920, X = 0.36;
/** Suara narator untuk mulut tokoh: hasil Rhubarb, atau perkiraan dari ejaan kata */
let src: unknown = null; const voice = (p: FlatProps) => { LK.n = lookOf(p.look); if (src === (p.words ?? p.shots)) return; src = p.words ?? p.shots; LK.words = p.words ?? []; LK.lip = p.lip?.length ? p.lip : guessLip(LK.words); };
const Frame: React.FC<{ p: FlatProps; children: React.ReactNode }> = ({ p, children }) => { C.yellow = p.accent || "#FFC531";
  return <AbsoluteFill style={{ background: C.ink }}><Fonts><svg viewBox={`0 0 ${W} ${H}`} width={p.width} height={p.height}>{children}<Defs /></svg></Fonts></AbsoluteFill>; };
const Scene: React.FC<{ p: FlatProps; i: number; t: number }> = ({ p, i, t }) => { const d = p.shots[i], S = SCENES[d.scene] ?? SCENES.judul; const q = { d, t, k: i, cast: p.cast, en: p.lang === "en" }; return LK.n === "flat" ? <S {...q} /> : <>{lookScene(S, SCENES[d.scene] ? d.scene : "judul", q)}</>; };
const over = ({ p, t }: { p: FlatProps; t: number }) => { const { names, ranges } = p.steps, i = ranges.findIndex(([a, b]) => t >= a && t < b);
  return <g>{i >= 0 && names.length > 1 && <g>{names.map((_, j) => { const w = Math.min(110, 560 / names.length); return <rect key={j} x={60 + j * (w + 12)} y={96} width={w} height={16} rx={8} fill={j < i ? "#fff" : j === i ? C.yellow : "#fff"} opacity={j <= i ? 1 : 0.35} stroke={C.ink} strokeOpacity={0.25} strokeWidth={3} />; })}</g>}
    {p.brand && <Tag x={900} y={104} s={p.brand} size={34} bg={C.ink} />}</g>; };
const Over: React.FC<{ p: FlatProps; t: number }> = q => <>{LK.n === "flat" ? over(q) : lookOver(over(q))}</>;
/** Gaya lain: sketsa = kamera bergeser di satu kertas besar, kertas = lembar sobekan menimpa, sinematik = gelap sesaat */
const Styled: React.FC<{ p: FlatProps; t: number }> = ({ p, t: t0 }) => { const t = lookTime(t0), sk = LK.n === "sketsa", dir = (i: number) => { const m = i % 3; return [m === 1 ? 1 : m === 2 ? 0 : -1, m === 2 ? 1 : 0]; };
  return <><LookBase /><defs><clipPath id="page"><rect width={W} height={H} /></clipPath></defs>{p.shots.map((d, i) => { const last = i === p.shots.length - 1; if (t < d.s - (i ? X / 2 : 0) || (!last && t >= d.e + X / 2)) return null; const k = i ? ez(t, d.s - X / 2, d.s + X / 2) : 1, k2 = last ? 0 : ez(t, d.e - X / 2, d.e + X / 2), [dx, dy] = dir(i), S = <Scene p={p} i={i} t={t} />;
    if (LK.n === "sinematik") { const o = Math.min(i ? cl((t - d.s) / (X / 2)) : 1, last ? 1 : cl((d.e - t) / (X / 2))); return o > 0 ? <g key={i} opacity={o}>{S}</g> : null; }
    const [ex, ey] = dir(i + 1), tx = (1 - k) * dx * 1150 - (sk ? k2 * ex * 1150 : 0), ty = (1 - k) * dy * 1990 - (sk ? k2 * ey * 1990 : 0);
    return <g key={i} transform={tx || ty ? `translate(${tx} ${ty})` : undefined}>{sk && <Grid />}<g filter={sk ? "url(#boil)" : undefined}>{sk && k < 1 && <Arrow dx={dx} dy={dy} k={k} />}{!sk && k < 1 && <Torn dx={dx} dy={dy} />}{tx || ty ? <g clipPath="url(#page)">{S}</g> : S}</g></g>; })}<Over p={p} t={t} /></>; };
export const Flat: React.FC<FlatProps> = p => { const t = useCurrentFrame() / p.fps; voice(p); if (LK.n !== "flat") return <Frame p={p}><Styled p={p} t={t} /><LookTop /><LookDefs t={t} /></Frame>;
  // Pergantian adegan bergantian: 0 geser + garis, 1 sapuan kamera (kabur gerak), 2 zoom menembus, 3 geser ke atas
  return <Frame p={p}><defs><filter id="whip" x="-10%" y="0" width="120%" height="100%"><feGaussianBlur stdDeviation="46 0" /></filter></defs>{p.shots.map((d, i) => { const last = i === p.shots.length - 1; if (t < d.s - (i ? X / 2 : 0) || (!last && t >= d.e + X / 2)) return null;
    const k = i ? ez(t, d.s - X / 2, d.s + X / 2) : 1, k2 = last ? 0 : ez(t, d.e - X / 2, d.e + X / 2), m = i % 4, m2 = last ? -1 : (i + 1) % 4, S = <Scene p={p} i={i} t={t} />;
    const zoom = (z: number) => `translate(540 960) scale(${z}) translate(-540 -960)`;
    if (k2 > 0 && m2 === 1) return <g key={i} transform={`translate(${-k2 * 1080} 0)`} filter={k2 < 0.97 ? "url(#whip)" : undefined}>{S}</g>;
    if (k2 > 0 && m2 === 2) return <g key={i} transform={zoom(1 + k2 * 0.9)}>{S}</g>;
    if (k < 1 && m === 1) return <g key={i} transform={`translate(${(1 - k) * 1080} 0)`} filter={k > 0.03 ? "url(#whip)" : undefined}>{S}</g>;
    if (k < 1 && m === 2) return <g key={i} transform={zoom(1.35 - 0.35 * k)} opacity={cl(k * 1.6 - 0.3)}>{S}</g>;
    const dx = m === 0 ? -1 : 0, dy = m === 3 ? 1 : 0;
    return <g key={i} transform={k < 1 ? `translate(${(1 - k) * dx * 1150} ${(1 - k) * dy * 1990})` : undefined}>{k < 1 && <rect x={dx < 0 ? W : 0} y={dy ? -70 : 0} width={dx ? 70 : W} height={dy ? 70 : H} fill={C.yellow} />}{k < 1 ? <><defs><clipPath id="pg"><rect width={W} height={H} /></clipPath></defs><g clipPath="url(#pg)">{S}</g></> : S}</g>; })}<Over p={p} t={t} /></Frame>; };
/** Frame i = adegan ke-i saat semua elemennya sudah tampil */
export const FlatStills: React.FC<FlatProps> = p => { const i = Math.min(useCurrentFrame(), p.shots.length - 1), d = p.shots[i], t = Math.max(d.s + 0.1, d.e - 0.1); voice(p);
  if (LK.n !== "flat") return <Frame p={p}><LookBase />{LK.n === "sketsa" && <Grid />}<g filter={LK.n === "sketsa" ? "url(#boil)" : undefined}><Scene p={p} i={i} t={t} /></g><Over p={p} t={t} /><LookTop /><LookDefs t={t} /></Frame>;
  return <Frame p={p}><Scene p={p} i={i} t={t} /><Over p={p} t={t} /></Frame>; };
