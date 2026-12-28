// Karakter bersendi dengan proporsi dewasa (±5 kepala): lengan & kaki meruncing, tangan berjari, wajah lengkap, pakaian per kostum.
// Titik (0,0) di antara kaki, tinggi ±530. lh / rh = target tangan (sistem koordinat lama: bahu y −282) supaya pose adegan tetap berlaku.
import React from "react";
import { C, cl } from "./kit";
import { dk, lt, sh } from "./light";

type P2 = [number, number];
export type Mood = "happy" | "angry" | "shock" | "flat" | "tired";
export type Hand = "relax" | "open" | "fist" | "point";
type Hair = "messy" | "short" | "cap" | "bun" | "peci" | "hijab" | "botak";
type Outfit = "santai" | "polisi" | "hakim" | "jas" | "dokter";
export type Cast = { nama?: string; rambut?: any; kulit?: string; baju?: string; kostum?: any };
const BAJU: Record<string, string> = { kuning: "#F7B02C", biru: "#4F83E8", merah: "#E84A35", hijau: "#5FB05A", ungu: "#9B82DE", putih: "#F1EEF8", tosca: "#13A89E", pink: "#F782A5" };

const elbow = (s: P2, h: P2, l1: number, l2: number, side: number): [P2, P2] => {
  let dx = h[0] - s[0], dy = h[1] - s[1], d = Math.hypot(dx, dy) || 1;
  const m = l1 + l2 - 2; if (d > m) { dx *= m / d; dy *= m / d; d = m; }
  const a = Math.acos(cl((l1 * l1 + d * d - l2 * l2) / (2 * l1 * d), -1, 1)), c = Math.atan2(dy, dx);
  // Siku ke arah luar badan (side: 1 = kiri layar, -1 = kanan); tangan setinggi dada = siku turun (pose menunjukkan sesuatu)
  const q = [c + a, c - a].map(b => [s[0] + Math.cos(b) * l1, s[1] + Math.sin(b) * l1] as P2).sort((m, n) => (h[1] > -372 && h[1] < -260 ? n[1] - m[1] : (m[0] - n[0]) * side));
  return [q[0], [s[0] + dx, s[1] + dy]];
};
/** Ruas badan meruncing dari a (setengah lebar wa) ke b (wb) */
const limb = (a: P2, b: P2, wa: number, wb: number) => { const dx = b[0] - a[0], dy = b[1] - a[1], L = Math.hypot(dx, dy) || 1, x = -dy / L, y = dx / L;
  return `M${a[0] + x * wa} ${a[1] + y * wa}L${b[0] + x * wb} ${b[1] + y * wb}A${wb} ${wb} 0 0 0 ${b[0] - x * wb} ${b[1] - y * wb}L${a[0] - x * wa} ${a[1] - y * wa}A${wa} ${wa} 0 0 0 ${a[0] + x * wa} ${a[1] + y * wa}z`; };
const at = (a: P2, b: P2, k: number): P2 => [a[0] + (b[0] - a[0]) * k, a[1] + (b[1] - a[1]) * k];
/** Potongan ruas berujung datar (ujung lengan baju, celana, manset) */
const band = (a: P2, b: P2, wa: number, wb: number) => { const dx = b[0] - a[0], dy = b[1] - a[1], L = Math.hypot(dx, dy) || 1, x = -dy / L, y = dx / L, q = 3;
  return `M${a[0] + x * wa} ${a[1] + y * wa}L${b[0] + x * wb} ${b[1] + y * wb}Q${b[0] + (dx / L) * q} ${b[1] + (dy / L) * q} ${b[0] - x * wb} ${b[1] - y * wb}L${a[0] - x * wa} ${a[1] - y * wa}z`; };
/** Beberapa ruas menyatu: garis tepi tipis di belakang, warna rata, satu jalur bayangan mengikuti lekuknya */
export const Tube: React.FC<{ d: string[]; path: P2[]; w: number; c: string; o?: number }> = ({ d, path, w, c, o = 0.34 }) => { const D = dk(c, 0.3); return <g>
  {d.map((v, i) => <path key={i} d={v} fill={D} stroke={D} strokeWidth={2.4} strokeLinejoin="round" />)}{d.map((v, i) => <path key={i} d={v} fill={c} />)}
  <path d={"M" + path.map(q => `${q[0] + w * 0.42} ${q[1] + w * 0.3}`).join("L")} stroke={D} strokeWidth={w * 0.84} fill="none" strokeLinejoin="round" opacity={o} /></g>; };

/** Tangan: pangkal (0,0) di pergelangan, jari ke arah +y, ibu jari di sisi −x */
const HandG: React.FC<{ kind: Hand; skin: string; p: P2; e: P2; side: number }> = ({ kind, skin, p, e, side }) => {
  const line = dk(skin, 0.3), deg = (Math.atan2(p[1] - e[1], p[0] - e[0]) * 180) / Math.PI - 90;
  const fin = (x: number, y: number, a: number, l: number, w = 7) => { const r = (a * Math.PI) / 180, d = `M${x} ${y}q${Math.sin(r) * l * 0.5 + (a ? 0 : 1)} ${Math.cos(r) * l * 0.5} ${Math.sin(r) * l} ${Math.cos(r) * l}`; return <g key={x + "" + a} fill="none" strokeLinecap="round"><path data-o="1" d={d} stroke={line} strokeWidth={w + 1.8} /><path d={d} stroke={skin} strokeWidth={w} /></g>; };
  const palm = <path d="M-9 -5Q-13 8 -12 19Q-10 27 0 27Q11 27 12.500 18Q13 6 9 -5z" fill={skin} />;
  return <g transform={`translate(${p[0]} ${p[1]}) rotate(${deg}) scale(${side} 1)`}>
    {kind === "open" && <>{fin(-10, 9, -52, 20, 8)}{fin(9.5, 21, 21, 19, 6.4)}{fin(3.600, 23, 8, 24)}{fin(-3, 23, -5, 25)}{fin(-8.600, 21, -18, 22)}{palm}<path d="M-6 17Q1 11 8 14" stroke={line} strokeWidth={1.600} fill="none" opacity={0.55} /></>}
    {kind === "relax" && <>{fin(8.600, 19, -4, 15, 6.4)}{fin(3.600, 21, -4, 19)}{fin(-2, 21, -3, 20)}{fin(-7, 19, 0, 18)}{palm}{fin(-9, 8, 6, 19, 7.600)}</>}
    {(kind === "fist" || kind === "point") && <>{kind === "point" && fin(-7.500, 20, -2, 28, 7.600)}<path d="M-9 -5Q-15 6 -14 18Q-13 30 0 30Q14 30 14 17Q14 5 9 -5z" fill={skin} />
      {[-5.500, 1.500, 8].map(x => <path key={x} d={`M${x} 17q1 6 0 11`} stroke={line} strokeWidth={1.900} fill="none" strokeLinecap="round" />)}{fin(-11, 9, 58, 17, 8)}</>}
  </g>; };

export const Person: React.FC<{ x: number; y: number; s?: number; flip?: boolean; shirt: string; pants?: string; skin?: string; hair?: string; style?: Hair; mood?: Mood; lh?: P2; rh?: P2; hands?: [Hand, Hand]; t?: number; seed?: number; lean?: number; look?: number; walk?: number; talk?: boolean; outfit?: Outfit }> =
  ({ x, y, s = 1, flip, shirt, pants = "#34406F", skin = C.skin, hair = "#2A1B1B", style = "short", mood = "flat", lh = [-84, -140], rh = [84, -140], hands, t = 0, seed = 0, lean = 0, look = 0, walk = 0, talk, outfit = "santai" }) => {
    const fem = style === "bun" || style === "hijab", long = outfit !== "santai" || style === "hijab" || style === "peci";
    const br = Math.sin(t * 2.4 + seed * 2) * 1.8, blink = (t * 0.9 + seed * 0.37) % 2.6 < 0.1, W = fem ? 0.88 : 1;
    const S1: P2 = [-51 * W, -383], S2: P2 = [51 * W, -383], M = ([a, b]: P2): P2 => (b > -200 ? [Math.sign(a) * 70 * W, -234 + Math.sin(t * 2 + a) * 1.5] : [a * 0.95, b - 104]);
    const [e1, h1] = elbow(S1, M(lh), 80, 74, 1), [e2, h2] = elbow(S2, M(rh), 80, 74, -1);
    const kind = (h: P2, r: boolean): Hand => h[1] > -290 || mood === "tired" ? "relax" : mood === "angry" ? (r && h[1] > -470 ? "point" : "fist") : "open";
    const kd: [Hand, Hand] = hands ?? [kind(h1, false), kind(h2, true)], sD = dk(shirt, 0.26), skD = dk(skin, 0.2);
    const arm = (a: P2, e: P2, h: P2, n: 0 | 1) => { const cu = at(e, h, 0.9), sl = at(a, e, 0.74), w = fem ? 0.84 : 1, cw = outfit === "jas" ? "#FFFFFF" : outfit === "hakim" ? "#3A3A48" : dk(shirt, 0.14); return <g>
      <HandG kind={kd[n]} skin={skin} p={h} e={e} side={n ? -1 : 1} />
      {long ? <><Tube c={shirt} w={13 * w} path={[a, e, cu]} d={[limb(a, e, 20 * w, 16 * w), band(e, cu, 16 * w, 12.500 * w), limb(e, at(e, h, 0.1), 16 * w, 15.500 * w)]} /><path d={band(at(e, h, 0.86), at(e, h, 0.97), 13 * w, 13 * w)} fill={cw} stroke={dk(cw, 0.3)} strokeWidth={1.600} />
        <path d={`M${e[0] - 9} ${e[1] - 6}q9 6 17 1M${e[0] - 6} ${e[1] + 5}q7 3 12 0`} stroke={sD} strokeWidth={2} fill="none" opacity={0.7} strokeLinecap="round" /></>
        : <><Tube c={skin} w={10 * w} path={[sl, e, h]} d={[limb(at(a, e, 0.5), e, 15 * w, 12.500 * w), limb(e, h, 12.500 * w, 8.500 * w)]} /><path d={band(sl, at(a, e, 0.84), 16 * w, 13 * w)} fill={skD} opacity={0.5} /><Tube c={shirt} w={16 * w} path={[a, sl]} d={[limb(a, at(a, e, 0.4), 20 * w, 19.500 * w), band(a, sl, 20 * w, 20.500 * w)]} /><path d={band(at(a, e, 0.655), at(a, e, 0.675), 20 * w, 20 * w)} fill={sD} opacity={0.55} /></>}
      {style !== "hijab" && <circle cx={a[0] - Math.sign(a[0]) * 3} cy={a[1] + 1} r={18.600 * w} data-n="1" fill={shirt} />}
      {outfit === "polisi" && <path d={limb([a[0] - 9, a[1] - 13], [a[0] + 9, a[1] - 13], 5, 5)} fill={C.yellow} />}</g>; };
    const hp = fem ? 20 : 22, tw = fem ? 22.500 : 24.500;
    const leg = (d: number) => { const sw = Math.sin(walk + (d > 0 ? Math.PI : 0)) * (walk ? 0.5 : 0), kn: P2 = [d * (hp + 2) + Math.sin(sw) * 118, -252 + Math.cos(sw) * 122], b2 = sw - (walk ? Math.max(0, Math.cos(walk + (d > 0 ? Math.PI : 0))) * 0.7 : 0), an: P2 = [kn[0] + d * 2.500 + Math.sin(b2) * 112, kn[1] + Math.cos(b2) * 113], hem: P2 = [an[0], an[1] - 1], sn = outfit === "santai";
      return <g key={d}><g transform={`translate(${an[0]} ${an[1] + 3}) scale(${d} 1)`}><path d="M-14 -10Q-17 10 -14 14H35Q38 2 22 -3Q14 -7 11 -14z" fill={sh(sn ? "#F4F5FB" : "#23263F")} /><path d="M-15 9H35.500V15Q35 18 31 18H-12Q-15 18 -15 15z" fill={sn ? "#B9C0DA" : "#0E1020"} />{sn && <><path d="M12 -5l8 -4M17 -1l7 -4" stroke="#8F98BC" strokeWidth={2.400} strokeLinecap="round" /><path d="M-13 3q10 -3 14 6" stroke={shirt} strokeWidth={4} fill="none" /></>}</g>
        <Tube c={pants} w={15} path={[[d * hp, -250], kn, hem]} d={[limb([d * hp, -250], kn, tw, 17.500), limb(kn, at(kn, hem, 0.3), 17.500, 17), band(kn, hem, 17.500, 15.500)]} />
        <path d={`M${kn[0] - 10} ${kn[1] - 5}q8 5 17 1M${kn[0] - 7} ${kn[1] + 5}q6 3 12 0M${hem[0] - 11} ${hem[1] - 14}q8 5 18 1`} stroke={dk(pants, 0.45)} strokeWidth={2} fill="none" opacity={0.7} strokeLinecap="round" /><path d={`M${hem[0] - 14} ${hem[1] - 6}q14 5 29 0`} stroke={lt(pants, 0.2)} strokeWidth={2} fill="none" opacity={0.6} /></g>; };
    const torso = `M-15 -412C-28 -403 -${55 * W} -404 -${61 * W} -380C-${58 * W} -345 -${(fem ? 45 : 48) * W} -318 -${(fem ? 45 : 47) * W} -296L-49 -240Q0 -229 49 -240L${(fem ? 45 : 47) * W} -296C${(fem ? 45 : 48) * W} -318 ${58 * W} -345 ${61 * W} -380C${55 * W} -404 28 -403 15 -412Q0 -396 -15 -412z`;
    const o = mood === "angry" ? 5 : 0, up = mood === "shock" ? 7 : talk ? 1.500 + Math.sin(t * 6) * 1.500 : 0, m = talk ? 1.500 + Math.abs(Math.sin(t * 15) * Math.sin(t * 6.3 + seed)) * 9 : 0, mw = 9 + Math.sin(t * 11 + seed) * 2.500;
    const hD = dk(hair, 0.35), hL = lt(hair, 0.22), eye = (q: number) => { const ry = mood === "shock" ? 10.500 : mood === "happy" ? 7.200 : 8.300, lid = blink ? 1 : mood === "tired" ? 0.52 : mood === "angry" ? 0.3 : 0.12; return <g key={q} transform={`translate(${q} -467)`}>
      <ellipse rx={9.500} ry={ry} fill="#fff" />{!blink && <><circle cx={look * 1.500} cy={mood === "tired" ? 2.500 : 0.5} r={mood === "shock" ? 4.600 : 5.800} fill="#4A2A1A" /><circle cx={look * 1.500} cy={mood === "tired" ? 2.500 : 0.5} r={mood === "shock" ? 2.300 : 3.200} fill="#120A0A" /><circle cx={look * 1.500 - 2} cy={-2} r={1.800} fill="#fff" /></>}
      <path d={`M-10.500 0.500A10.500 ${ry + 1} 0 0 1 10.500 0.500Q0 ${(lid * 2 - 1) * ry * 2} -10.500 0.500z`} data-n="1" fill={skD} /><path d={`M-10.500 0.500Q0 ${(lid * 2 - 1) * ry * 2} 10.500 0.500`} stroke="#25151A" strokeWidth={fem ? 3.400 : 2.600} fill="none" strokeLinecap="round" />{fem && <path d={q < 0 ? "M-10 0l-4 -3" : "M10 0l4 -3"} stroke="#25151A" strokeWidth={2.600} strokeLinecap="round" />}
      {mood === "tired" && <path d="M-7 11q7 4 14 0" stroke={skD} strokeWidth={2} fill="none" />}</g>; };
    return <g transform={`translate(${x} ${y}) scale(${flip ? -s : s} ${s})`}>
      <ellipse cx={4} cy={0} rx={112} ry={17} fill="url(#dim)" /><ellipse cx={0} cy={-1} rx={64} ry={8} fill="#0B0F2B" opacity={0.25} />
      {leg(-1)}{leg(1)}
      {(outfit === "hakim" || outfit === "dokter" || style === "hijab") && <><path d={`M-45 -262L-49 -242Q-56 -180 -${outfit === "hakim" ? 64 : 54} -${outfit === "hakim" ? 62 : 150}Q0 -${outfit === "hakim" ? 48 : 138} ${outfit === "hakim" ? 64 : 54} -${outfit === "hakim" ? 62 : 150}Q56 -180 49 -242L45 -262z`} fill={sh(shirt, "h")} /><path d={`M-20 -250Q-26 -190 -24 -${outfit === "hakim" ? 60 : 148}M18 -250Q26 -190 24 -${outfit === "hakim" ? 60 : 148}`} stroke={sD} strokeWidth={3} fill="none" opacity={0.6} />{outfit === "dokter" && <path d="M-7 -262L-13 -145H13L7 -262z" fill={dk(pants, 0.1)} />}</>}
      <g transform={`translate(0 ${br}) rotate(${lean} 0 -250)`}>
        <path d="M-15 -432L-17 -402Q0 -384 17 -402L15 -432z" fill={skin} /><path d="M-15 -425Q0 -406 15 -425L16 -410Q0 -396 -16 -410z" fill={skD} opacity={0.7} />
        <path d={torso} fill={shirt} stroke={sD} strokeWidth={1.600} strokeOpacity={0.6} /><path d={`M${59 * W} -362C${57 * W} -345 ${(fem ? 45 : 48) * W} -318 ${(fem ? 45 : 47) * W} -296L49 -240Q34 -235 18 -234Q36 -295 ${32 * W} -342Q${48 * W} -346 ${59 * W} -362z`} fill={sD} opacity={0.38} />
        <path d="M-42 -272q14 9 28 5M38 -288q-10 10 -24 8M-34 -345q-6 14 -3 26" stroke={sD} strokeWidth={2.600} fill="none" opacity={0.5} strokeLinecap="round" />
        {outfit === "santai" && (style === "peci" ? <><path d="M-6 -404L-5 -318H7L8 -404z" fill={lt(shirt, 0.35)} />{[-388, -366, -344].map(v => <circle key={v} cx={1} cy={v} r={2.600} fill={sD} />)}<path d="M-17 -411Q0 -393 17 -411L15 -402Q0 -387 -15 -402z" fill={lt(shirt, 0.35)} /></> : <><path d="M-17 -411Q0 -390 17 -411L21 -406Q0 -380 -21 -406z" fill={sD} opacity={0.8} />{seed % 2 === 0 ? <><path d="M14 -362h25v22q-12 8 -25 0z" fill={sD} opacity={0.4} /><path d="M14 -362h25" stroke={sD} strokeWidth={2.500} /></> : <path d={`M-${56 * W} -350Q0 -338 ${56 * W} -350L${52 * W} -330Q0 -318 -${52 * W} -330z`} fill="#fff" opacity={0.55} />}<path d="M-48 -246Q0 -235 48 -246" stroke={sD} strokeWidth={2} fill="none" opacity={0.6} /></>)}
        {outfit === "jas" && <><path d="M-17 -412L0 -296L17 -412Q0 -394 -17 -412z" fill="#fff" /><path d="M-6 -398h12l3 9l-4 5l6 58l-11 18l-11 -18l6 -58l-4 -5z" fill={sh("#D63B2A")} /><path d="M-17 -412L-30 -402L-36 -362L-24 -356L0 -290L-6 -330zM17 -412L30 -402L36 -362L24 -356L0 -290L6 -330z" fill={lt(shirt, 0.14)} stroke={sD} strokeWidth={1.500} /><path d="M0 -290L-3 -236" stroke={sD} strokeWidth={2.500} /><circle cx={5} cy={-280} r={3} fill={sD} /><circle cx={4} cy={-262} r={3} fill={sD} /><path d="M24 -346l18 -3l-3 -9l-6 4l-5 -5z" fill="#fff" /></>}
        {outfit === "hakim" && <><path d={`M-22 -408L-16 -236H16L22 -408Q0 -390 -22 -408z`} fill={sh("#D63B2A")} /><path d="M-13 -404Q0 -394 13 -404L17 -340Q0 -330 -17 -340z" fill="#fff" />{[-392, -376, -360].map(v => <path key={v} d={`M-13 ${v}q13 7 26 0`} stroke="#CBD0E2" strokeWidth={2} fill="none" />)}</>}
        {outfit === "polisi" && <><path d="M-17 -412L0 -394L17 -412L25 -402L10 -380L0 -392L-10 -380L-25 -402z" fill={lt(shirt, 0.16)} /><path d="M0 -392V-262" stroke={sD} strokeWidth={2.500} />{[-374, -346, -318, -290].map(v => <circle key={v} cx={0} cy={v} r={2.800} fill={C.yellow} />)}{[-1, 1].map(d => <g key={d}><rect x={d * 27 - 13} y={-352} width={26} height={27} rx={3} fill={sD} opacity={0.4} /><path d={`M${d * 27 - 13} -352h26v8l-13 5l-13 -5z`} fill={sD} opacity={0.6} /></g>)}<path d="M10 -378l8 -5l8 5v10l-8 7l-8 -7z" fill={C.yellow} /><rect x={-40} y={-364} width={26} height={7} rx={2} fill="#1B1B22" /><path d="M-48 -266Q0 -256 48 -266L49 -248Q0 -238 -49 -248z" fill="#1B1B22" /><rect x={-10} y={-263} width={20} height={17} rx={3} fill={C.yellow} /></>}
        {outfit === "dokter" && <><path d="M-17 -412L-9 -238H9L17 -412Q0 -394 -17 -412z" fill={sh("#4FA8C9")} /><path d="M-17 -412L-30 -400L-26 -366L-8 -330M17 -412L30 -400L26 -366L8 -330" stroke="#B9C2D8" strokeWidth={3} fill="none" /><path d="M-19 -405Q-24 -350 -4 -340Q18 -346 19 -405M-4 -340V-318" stroke="#2C3358" strokeWidth={4} fill="none" /><circle cx={-4} cy={-314} r={7} fill="#8F97BC" stroke="#2C3358" strokeWidth={2.500} /><path d="M20 -338h22v20h-22z" fill="#DCE2F0" /><path d="M36 -350v14" stroke={C.red} strokeWidth={4} strokeLinecap="round" /></>}
        <g transform={`translate(${look * 2.500} ${br * 0.3 - 415}) rotate(${Math.sin(t * 1.7 + seed) * 1.6 + (mood === "tired" ? 5 : 0)}) scale(.95) translate(0 415)`}>
          {style === "bun" && <><circle cx={6} cy={-548} r={22} fill={sh(hair)} /><path d="M-8 -558q12 -12 26 -4M-10 -546q14 -10 30 0" stroke={hL} strokeWidth={2.500} fill="none" opacity={0.6} /><path d="M-10 -532h32" stroke={C.red} strokeWidth={6} strokeLinecap="round" /></>}
          {style !== "hijab" && [-1, 1].map(d => <g key={d}><ellipse cx={d * 42} cy={-461} rx={8.500} ry={12} fill={skin} /><path d={`M${d * 44} -467q${-d * 6} 4 ${-d * 2} 12`} stroke={skD} strokeWidth={2.200} fill="none" />{style === "bun" && <circle cx={d * 44} cy={-445} r={3.600} fill={C.yellow} />}</g>)}
          <path d="M-41 -480C-42 -446 -36 -428 -20 -417Q0 -406 20 -417C36 -428 42 -446 41 -480C41 -514 22 -526 0 -526C-22 -526 -41 -514 -41 -480z" fill={sh(skin, "h")} /><path d="M41 -480C42 -446 36 -428 20 -417Q8 -410 -2 -411Q30 -424 31 -484z" fill={skD} opacity={0.35} />
          {[-1, 1].map(d => <ellipse key={d} cx={d * 26} cy={-446} rx={8} ry={5} fill="#E8604F" opacity={mood === "angry" ? 0.4 : 0.2} />)}
          <g transform={`translate(${look * 3.500} 0)`}>
            {eye(-17)}{eye(17)}
            <g fill="none" stroke={style === "hijab" ? "#3A2420" : hD} strokeWidth={fem ? 4 : 5.200} strokeLinecap="round" strokeLinejoin="round"><path d={`M-28 ${-482 - o - up + (mood === "tired" ? 5 : 0)}Q-19 ${-489 - up + o * 0.4} -8 ${-483 + o - up - (mood === "tired" ? 3 : 0)}`} /><path d={`M28 ${-482 - o - up + (mood === "tired" ? 5 : 0)}Q19 ${-489 - up + o * 0.4} 8 ${-483 + o - up - (mood === "tired" ? 3 : 0)}`} /></g>
            {mood === "angry" && <path d="M-3 -486v7M3 -486v7" stroke={skD} strokeWidth={2} strokeLinecap="round" />}
            <path d="M1 -462Q6 -452 5 -448Q0 -444 -5 -447" stroke={dk(skin, 0.36)} strokeWidth={2.600} fill="none" strokeLinecap="round" strokeLinejoin="round" />
            {m > 0 ? <g><ellipse cx={0} cy={-431} rx={mw} ry={Math.max(2, m)} fill="#6E1A26" />{m > 4 && <><path d={`M${-mw * 0.72} ${-431 - m * 0.68}Q0 ${-431 - m * 0.3} ${mw * 0.72} ${-431 - m * 0.68}Q0 ${-431 - m * 1.1} ${-mw * 0.72} ${-431 - m * 0.68}z`} fill="#fff" /><ellipse cx={0} cy={-431 + m * 0.62} rx={mw * 0.5} ry={m * 0.26} fill="#E0626A" /></>}</g>
              : mood === "happy" ? <><path d="M-15 -438Q0 -434 15 -438Q12 -421 0 -421Q-12 -421 -15 -438z" fill="#6E1A26" /><path d="M-13 -437Q0 -433 13 -437L11 -432Q0 -429 -11 -432z" fill="#fff" /></>
              : mood === "shock" ? <><ellipse cx={0} cy={-429} rx={8} ry={10} fill="#6E1A26" /><ellipse cx={0} cy={-423} rx={5} ry={3} fill="#E0626A" /></>
              : mood === "angry" ? <><path d="M-13 -427Q0 -439 13 -427Q0 -423 -13 -427z" fill="#6E1A26" /><path d="M-9 -430Q0 -436 9 -430L8 -428Q0 -431 -8 -428z" fill="#fff" /></>
              : <path d={mood === "tired" ? "M-10 -428q10 -7 20 0" : "M-10 -432q10 5 20 0"} stroke="#8A2B33" strokeWidth={3.400} fill="none" strokeLinecap="round" />}
          </g>
          {style === "short" && <><path d="M-44 -466C-53 -520 -34 -546 2 -546C40 -546 53 -518 44 -466L40 -474C42 -494 36 -504 29 -509C10 -498 -14 -499 -29 -511C-37 -502 -41 -490 -40 -474z" fill={sh(hair)} /><path d="M-26 -522Q-8 -538 18 -533M-14 -514Q8 -524 30 -518" stroke={hL} strokeWidth={3} fill="none" opacity={0.55} strokeLinecap="round" /></>}
          {style === "messy" && <><path d="M-45 -464C-55 -500 -50 -520 -42 -528L-46 -538L-30 -536C-24 -550 -10 -552 -6 -556L-4 -547C12 -556 26 -550 30 -544L42 -546L38 -534C52 -520 53 -490 44 -464L39 -480L32 -500L22 -488L14 -503L2 -489L-8 -504L-20 -489L-28 -503L-39 -480z" fill={sh(hair)} /><path d="M-30 -520Q-20 -536 0 -538M4 -524Q18 -532 32 -522" stroke={hL} strokeWidth={3} fill="none" opacity={0.55} strokeLinecap="round" /></>}
          {style === "bun" && <><path d="M-45 -452C-56 -516 -36 -544 2 -544C40 -544 56 -514 45 -452Q42 -486 26 -506Q-6 -486 -36 -492Q-41 -476 -45 -452z" fill={sh(hair)} /><path d="M22 -508Q-6 -512 -30 -504M24 -512Q4 -534 -20 -528" stroke={hL} strokeWidth={3} fill="none" opacity={0.5} strokeLinecap="round" /></>}
          {style === "peci" && <><path d="M-43 -468Q-46 -488 -40 -500H40Q46 -488 43 -468L38 -486H-38z" fill="#1E1518" /><path d="M-43 -497L-38 -546Q0 -558 38 -546L43 -497Q0 -511 -43 -497z" fill={sh("#24242C")} /><path d="M-38 -546Q0 -536 38 -546" stroke="#4A4A58" strokeWidth={2.500} fill="none" /></>}
          {style === "cap" && <><path d="M-44 -466Q-46 -486 -41 -496H41Q46 -486 44 -466L38 -484H-38z" fill="#2A1B1B" /><path d="M-45 -494C-48 -534 -26 -552 0 -552C28 -552 48 -534 45 -494Q0 -508 -45 -494z" fill={sh(hair)} /><path d="M0 -552Q-16 -530 -14 -502M2 -552Q22 -532 22 -500" stroke={hD} strokeWidth={2} fill="none" opacity={0.7} /><circle cy={-553} r={4} fill={hD} /><path d="M-6 -502Q30 -510 45 -496Q74 -490 78 -480Q40 -492 -6 -490z" fill={sh(dk(hair, 0.4))} /></>}
          {style === "hijab" && <><path fillRule="evenodd" d="M0 -552C-48 -552 -58 -512 -55 -470C-53 -436 -66 -410 -62 -384Q-30 -346 4 -340Q40 -350 62 -384C66 -410 53 -436 55 -470C58 -512 48 -552 0 -552zM0 -517C26 -517 37 -500 37 -474C37 -442 22 -416 0 -414C-22 -416 -37 -442 -37 -474C-37 -500 -26 -517 0 -517z" fill={sh(hair, "h")} /><path d="M-36 -480C-37 -502 -26 -518 0 -518C26 -518 37 -502 36 -480Q32 -508 0 -509Q-32 -508 -36 -480z" fill={hD} />
            <path d="M-34 -430Q-10 -396 40 -392M-46 -412Q-14 -370 46 -374M-50 -470Q-52 -520 -14 -540" stroke={hD} strokeWidth={3} fill="none" opacity={0.55} strokeLinecap="round" /><circle cx={35} cy={-395} r={4} fill={C.yellow} /></>}
          {style === "botak" && <>{[-1, 1].map(d => <path key={d} d={`M${d * 44} -466Q${d * 48} -488 ${d * 41} -500L${d * 36} -486L${d * 39} -468z`} fill={hair} />)}<ellipse cx={-14} cy={-514} rx={13} ry={5} fill="#fff" opacity={0.4} transform="rotate(-18 -14 -514)" /></>}
          {outfit === "polisi" && <><path d="M-46 -504C-62 -530 -44 -552 0 -554C44 -552 62 -530 46 -504z" fill={sh("#3A3228")} /><path d="M-45 -510Q0 -520 45 -510L43 -494Q0 -504 -43 -494z" fill="#1B1B22" /><path d="M-42 -495Q0 -506 42 -495Q30 -480 0 -481Q-30 -480 -42 -495z" fill="#0F0F14" /><path d="M-30 -491Q0 -498 30 -491" stroke="#5A5A6C" strokeWidth={2} fill="none" /><path d="M0 -540l9 6v9l-9 8l-9 -8v-9z" fill={C.yellow} /></>}
        </g>
        {arm(S1, e1, h1, 0)}{arm(S2, e2, h2, 1)}
      </g>
    </g>;
  };
/** Tokoh dari storyboard → tampilan karakter (sama di semua adegan) */
export const Actor: React.FC<{ c?: Cast } & Omit<React.ComponentProps<typeof Person>, "shirt" | "skin" | "style" | "outfit" | "pants" | "hair">> = ({ c = {}, ...q }) => {
  const k: Outfit = c.kostum ?? "santai", st: Hair = c.rambut ?? "short", own = BAJU[c.baju ?? ""] ?? BAJU.kuning;
  const a = k === "polisi" ? "#9A7B52" : k === "hakim" ? "#24242E" : k === "jas" ? "#34437C" : k === "dokter" ? "#F7F9FE" : own;
  return <Person shirt={a} pants={k === "polisi" ? "#5A452C" : k === "jas" ? "#2A3767" : k === "hakim" ? "#1B1B24" : undefined} skin={c.kulit === "gelap" ? C.skin2 : c.kulit === "terang" ? "#FAD0B0" : C.skin} style={st} outfit={k}
    hair={st === "hijab" ? (k === "santai" ? dk(own, 0.22) : own) : st === "bun" ? "#4A2A1A" : st === "cap" ? (c.baju === "merah" ? "#2F6FD0" : C.red) : "#2A1B1B"} {...q} />;
};
