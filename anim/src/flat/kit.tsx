// Perangkat dasar Clip animasi 2D: palet, fungsi waktu, teks yang selalu muat, karakter bersendi, properti gambar.
// Semua waktu dalam detik; gerakan dihitung murni dari waktu (render tiap frame berdiri sendiri).
import React, { useEffect, useState } from "react";
import { Easing, continueRender, delayRender, interpolate, staticFile } from "remotion";

export const C = { ink: "#131A3A", night: "#1B2559", night2: "#2C3A85", cream: "#FFF1D6", paper: "#FFFAF0", red: "#F04E37", yellow: "#FFB930",
  teal: "#13A89E", tealD: "#0B6E70", sky: "#8FD3F4", wood: "#8A4B2A", woodD: "#5E2F1B", white: "#fff", skin: "#F2B48C", skin2: "#C98558", grey: "#A9B0CF" };
export const F = "Mont";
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
    Promise.all([600, 800, 900].map(async w => { const f = new FontFace(F, `url(${staticFile(`fonts/montserrat-w${w}.ttf`)})`, { weight: String(w) }); await f.load(); (document.fonts as any).add(f); }))
      .then(() => { setOk(true); continueRender(h); });
  }, []);
  return ok ? <>{children}</> : null;
};
export const textW = (s: string, size: number, w = 900) => { ctx ??= document.createElement("canvas").getContext("2d")!; ctx.font = `${w} ${size}px ${F}`; return ctx.measureText(s).width; };
/** Teks SVG yang ukurannya selalu muat di lebar `max` */
export const T: React.FC<{ x: number; y: number; s: string; size: number; max?: number; fill?: string; w?: number; anchor?: "middle" | "start" | "end"; o?: number; fit?: string }> =
  ({ x, y, s, size, max = 940, fill = C.white, w = 900, anchor = "middle", o = 1, fit }) => {
    const z = Math.min(size, (size * max) / Math.max(1, textW(fit ?? s, size, w)));
    return <text x={x} y={y} fontFamily={F} fontWeight={w} fontSize={z} fill={fill} textAnchor={anchor} dominantBaseline="central" opacity={o}>{s}</text>;
  };
export const G: React.FC<{ x?: number; y?: number; s?: number; r?: number; o?: number; children: React.ReactNode }> = ({ x = 0, y = 0, s = 1, r = 0, o = 1, children }) =>
  <g transform={`translate(${x} ${y}) rotate(${r}) scale(${Math.max(0, s)})`} opacity={o}>{children}</g>;
/** Label dengan latar, lebar mengikuti teks */
export const Tag: React.FC<{ x: number; y: number; s: string; size?: number; bg?: string; fill?: string; k?: number; r?: number }> = ({ x, y, s, size = 46, bg = C.ink, fill = C.white, k = 1, r = 0 }) => {
  const z = Math.min(size, size * (900 / Math.max(1, textW(s, size, 800) + size * 1.3))); size = z;
  const w = textW(s, size, 800) + size * 1.3, h = size * 1.75;
  return <G x={x} y={y} s={k} r={r}><rect x={-w / 2} y={-h / 2} width={w} height={h} rx={h * 0.3} fill={bg} /><T x={0} y={2} s={s} size={size} w={800} fill={fill} max={2000} /></G>;
};

type P2 = [number, number];
const elbow = (s: P2, h: P2, l1: number, l2: number, side: number): [P2, P2] => {
  let dx = h[0] - s[0], dy = h[1] - s[1], d = Math.hypot(dx, dy) || 1;
  const m = l1 + l2 - 1; if (d > m) { dx *= m / d; dy *= m / d; d = m; }
  const a = Math.acos(cl((l1 * l1 + d * d - l2 * l2) / (2 * l1 * d), -1, 1)), c = Math.atan2(dy, dx);
  // Siku selalu ke arah luar badan (side: 1 = kiri layar, -1 = kanan), jadi lengan tidak menutupi wajah
  const q = [c + a, c - a].map(b => [s[0] + Math.cos(b) * l1, s[1] + Math.sin(b) * l1] as P2).sort((m, n) => (m[0] - n[0]) * side);
  return [q[0], [s[0] + dx, s[1] + dy]];
};
/** Tokoh dari storyboard → tampilan karakter (sama di semua adegan) */
export type Cast = { nama?: string; rambut?: any; kulit?: string; baju?: string; kostum?: any };
const BAJU: Record<string, [string, string]> = { kuning: ["#FFB930", "#E09A12"], biru: ["#5B8DEF", "#3F6CC4"], merah: ["#F04E37", "#C5341F"], hijau: ["#7BC36A", "#569A47"], ungu: ["#C9B6F2", "#A48CDB"], putih: ["#F3F0FA", "#C9C2DD"], tosca: ["#13A89E", "#0B6E70"], pink: ["#FF9BB8", "#E0708F"] };
export const Actor: React.FC<{ c?: Cast } & Omit<React.ComponentProps<typeof Person>, "shirt" | "shirtD" | "skin" | "style" | "outfit">> = ({ c = {}, ...q }) => {
  const k = c.kostum ?? "santai", [a, b] = k === "polisi" ? ["#8A6B45", "#6B5133"] : k === "hakim" ? ["#23232B", "#101016"] : k === "jas" ? ["#33406F", "#232D52"] : k === "dokter" ? ["#FFFFFF", "#D5DBEA"] : BAJU[c.baju ?? ""] ?? BAJU.kuning;
  const st = c.rambut ?? "short";
  return <Person shirt={a} shirtD={b} skin={c.kulit === "gelap" ? C.skin2 : c.kulit === "terang" ? "#FAD0B0" : C.skin} style={st} outfit={k} hair={st === "hijab" ? (BAJU[c.baju ?? ""] ?? BAJU.ungu)[1] : st === "bun" ? "#4A2A1A" : st === "cap" ? C.red : "#2A1B1B"} {...q} />;
};
export type Mood = "happy" | "angry" | "shock" | "flat" | "tired";
/** Karakter datar, titik (0,0) di antara kaki, tinggi ±450. lh / rh = posisi tangan kiri / kanan layar */
export const Person: React.FC<{ x: number; y: number; s?: number; flip?: boolean; shirt: string; shirtD: string; pants?: string; skin?: string; hair?: string; style?: "messy" | "short" | "cap" | "bun" | "peci" | "hijab" | "botak"; mood?: Mood;
  lh?: P2; rh?: P2; t?: number; seed?: number; lean?: number; look?: number; legs?: boolean; walk?: number; talk?: boolean; outfit?: "santai" | "polisi" | "hakim" | "jas" | "dokter"; held?: (side: "l" | "r", p: P2, e: P2) => React.ReactNode }> =
  ({ x, y, s = 1, flip, shirt, shirtD, pants = "#2B3264", skin = C.skin, hair = "#2A1B1B", style = "short", mood = "flat", lh = [-84, -140], rh = [84, -140], t = 0, seed = 0, lean = 0, look = 0, legs = true, walk = 0, talk, outfit = "santai", held }) => {
    const br = Math.sin(t * 3 + seed * 2) * 3, bl = (t * 0.9 + seed * 0.37) % 2.6 < 0.1 ? 0.12 : 1;
    const [le, lp] = elbow([-60, -282 + br], lh, 84, 82, 1), [re, rp] = elbow([60, -282 + br], rh, 84, 82, -1);
    const arm = (sh: P2, e: P2, h: P2) => <g fill="none" strokeLinecap="round" strokeLinejoin="round"><path d={`M${sh}L${e}L${h}`} stroke={skin} strokeWidth={30} />
      <path d={`M${sh}L${e}`} stroke={shirtD} strokeWidth={40} /><circle cx={h[0]} cy={h[1]} r={21} fill={skin} /></g>;
    const by = mood === "angry" ? 9 : mood === "shock" ? -10 : 0, w1 = Math.sin(walk) * 34, m = talk ? 5 + Math.abs(Math.sin(t * 17)) * 11 : 0;
    return <g transform={`translate(${x} ${y}) scale(${flip ? -s : s} ${s})`}>
      {legs && <><ellipse cx={0} cy={4} rx={92} ry={13} fill="#000" opacity={0.18} />
        <g stroke={pants} strokeWidth={46} strokeLinecap="round" fill="none"><path d={`M-26 -160L${-29 + w1} -26`} /><path d={`M26 -160L${29 - w1} -26`} /></g>
        <g fill="#fff"><path d={`M${-56 + w1} 2q0 -30 30 -30q24 0 24 30z`} /><path d={`M${2 - w1} 2q0 -30 24 -30q30 0 30 30z`} /></g></>}
      <g transform={`rotate(${lean} 0 -150)`}>
        <rect x={-19} y={-338 + br} width={38} height={50} fill={skin} /><rect x={-19} y={-330 + br} width={38} height={15} fill="#000" opacity={0.12} />
        <path d={`M-66 ${-268 + br}q0 -40 42 -42h48q42 2 42 42L58 -136q-2 14 -18 14h-80q-16 0 -18 -14z`} fill={shirt} />
        <path d={`M24 ${-310 + br}q42 2 42 42L58 -136q-2 14 -18 14h-26q24 -80 10 -188z`} fill={shirtD} opacity={0.55} />
        {outfit === "jas" && <><path d={`M-24 ${-310 + br}L0 -232L24 ${-310 + br}z`} fill="#fff" /><path d={`M-8 ${-304 + br}h16l5 52l-13 22l-13 -22z`} fill={C.red} /></>}
        {outfit === "hakim" && <><path d={`M-26 ${-310 + br}h52l14 84l-40 60l-40 -60z`} fill={C.red} /><path d={`M-15 ${-306 + br}h30l5 62h-40z`} fill="#fff" /></>}
        {outfit === "polisi" && <><path d={`M-44 ${-262 + br}h30v26l-15 12l-15 -12z`} fill={C.yellow} /><rect x={-60} y={-156} width={120} height={16} fill={C.ink} /><rect x={-13} y={-159} width={26} height={22} rx={4} fill={C.yellow} /></>}
        {outfit === "dokter" && <path d={`M-28 ${-306 + br}q-8 66 26 76q36 -8 30 -76`} stroke={C.ink} strokeWidth={7} fill="none" />}
        <g transform={`translate(${look * 6} ${br * 1.4})`}>
          <circle cx={-62} cy={-384} r={14} fill={skin} /><circle cx={62} cy={-384} r={14} fill={skin} />
          <rect x={-62} y={-456} width={124} height={134} rx={58} fill={skin} />
          {style === "messy" && <path d="M-72 -394q-14 -76 40 -92q14 -22 40 -10q30 -12 44 14q32 20 18 88q-10 -34 -26 -42q-22 12 -46 2q-26 14 -46 0q-16 8 -24 40z" fill={hair} />}
          {style === "short" && <path d="M-68 -400q-6 -74 68 -76q74 2 68 76q-8 -30 -22 -36q-46 10 -92 0q-14 6 -22 36z" fill={hair} />}
          {style === "bun" && <><circle cx={0} cy={-488} r={30} fill={hair} /><path d="M-70 -376q-10 -96 70 -98q80 2 70 98q-8 -44 -44 -60q-50 30 -80 12q-12 12 -16 48z" fill={hair} /></>}
          {style === "peci" && <path d="M-64 -418l8 -62q56 -16 112 0l8 62q-64 -14 -128 0z" fill="#161616" />}
          {style === "cap" && <><path d="M-66 -412q0 -66 66 -66t66 66z" fill={hair} /><path d="M-10 -414h104q-8 -22 -40 -20z" fill={C.ink} /></>}
          {style === "hijab" && <path fillRule="evenodd" d="M0 -478q-88 2 -84 96q0 60 -14 100q50 40 98 40t98 -40q-14 -40 -14 -100q4 -94 -84 -96zM0 -446q50 0 50 58t-50 62t-50 -62t50 -58z" fill={hair} />}
          {style === "botak" && <><path d="M-66 -384q-8 -26 0 -44l12 10v34z" fill={hair} /><path d="M66 -384q8 -26 0 -44l-12 10v34z" fill={hair} /></>}
          {outfit === "polisi" && <><path d="M-74 -432q-6 -54 74 -56q80 2 74 56z" fill="#2B2B2B" /><path d="M-66 -436h132q-6 26 -66 26t-66 -26z" fill="#111" /><circle cx={0} cy={-458} r={13} fill={C.yellow} /></>}
          <g transform={`translate(${look * 12} 0)`}>
            {[-25, 25].map(q => <ellipse key={q} cx={q} cy={-388} rx={mood === "shock" ? 10 : 7.5} ry={(mood === "shock" ? 13 : mood === "tired" ? 4 : 10) * bl} fill={C.ink} />)}
            <g stroke={hair === "#D8D8E4" ? "#8d8da0" : "#2A1B1B"} strokeWidth={7} strokeLinecap="round"><path d={`M-38 ${-410 - by + (mood === "shock" ? -4 : 0)}L-14 ${-410 + by}`} /><path d={`M38 ${-410 - by}L14 ${-410 + by}`} /></g>
            {m > 0 ? <ellipse cx={0} cy={-351} rx={15} ry={m} fill="#7A1F2B" />
              : mood === "happy" ? <path d="M-20 -358q20 28 40 0z" fill="#7A1F2B" />
              : mood === "shock" ? <ellipse cx={0} cy={-350} rx={12} ry={15} fill="#7A1F2B" />
              : <path d={mood === "angry" || mood === "tired" ? "M-16 -347q16 -14 32 0" : "M-14 -352h28"} stroke="#7A1F2B" strokeWidth={6} fill="none" strokeLinecap="round" />}
          </g>
        </g>
        {held?.("l", lp, le)}{arm([-60, -282 + br], le, lp)}{held?.("r", rp, re)}{arm([60, -282 + br], re, rp)}
      </g>
    </g>;
  };

export const Rings: React.FC<{ x: number; y: number; t: number; n?: number; r?: number; color?: string; from?: number; speed?: number; dir?: [number, number] }> = ({ x, y, t, n = 4, r = 330, color = C.yellow, from = 60, speed = 1.3, dir }) =>
  <g fill="none" stroke={color} strokeLinecap="round">{Array.from({ length: n }).map((_, i) => { const k = ((t * speed + i / n) % 1), R = mix(from, r, k);
    const p = dir ? `M${x + Math.cos(dir[0]) * R} ${y + Math.sin(dir[0]) * R}A${R} ${R} 0 0 1 ${x + Math.cos(dir[1]) * R} ${y + Math.sin(dir[1]) * R}` : `M${x - R} ${y}a${R} ${R} 0 1 1 ${R * 2} 0a${R} ${R} 0 1 1 ${-R * 2} 0`;
    return <path key={i} d={p} strokeWidth={mix(16, 3, k)} opacity={(1 - k) * 0.85} />; })}</g>;
export const Burst: React.FC<{ x: number; y: number; k: number; r?: number; n?: number; color?: string }> = ({ x, y, k, r = 260, n = 12, color = C.yellow }) => k <= 0 || k >= 1 ? null :
  <g stroke={color} strokeWidth={14 * (1 - k)} strokeLinecap="round">{Array.from({ length: n }).map((_, i) => { const a = (i / n) * 6.283 + 0.2, a0 = r * (0.35 + 0.5 * k), a1 = r * (0.5 + 0.75 * k); return <path key={i} d={`M${x + Math.cos(a) * a0} ${y + Math.sin(a) * a0}L${x + Math.cos(a) * a1} ${y + Math.sin(a) * a1}`} />; })}</g>;
export const Gavel: React.FC<{ x: number; y: number; s?: number; r: number }> = ({ x, y, s = 1, r }) => <G x={x} y={y} s={s} r={r}>
  <rect x={40} y={-17} width={400} height={34} rx={17} fill={C.wood} /><rect x={40} y={0} width={400} height={17} rx={8} fill={C.woodD} />
  <rect x={-75} y={-125} width={150} height={250} rx={18} fill={C.wood} /><rect x={10} y={-125} width={65} height={250} rx={18} fill={C.woodD} />
  <rect x={-86} y={-96} width={172} height={30} rx={8} fill={C.yellow} /><rect x={-86} y={66} width={172} height={30} rx={8} fill={C.yellow} /></G>;
export const Note: React.FC<{ x: number; y: number; r: number; s?: number; flip?: number }> = ({ x, y, r, s = 1, flip = 1 }) => <g transform={`translate(${x} ${y}) rotate(${r}) scale(${s} ${s * flip})`}>
  <rect x={-120} y={-58} width={240} height={116} rx={12} fill="#E5484D" /><rect x={-106} y={-44} width={212} height={88} rx={8} fill="none" stroke="#FFC9C2" strokeWidth={5} /><circle r={30} fill="#FFC9C2" /><T x={0} y={1} s="Rp" size={30} fill="#B3262B" /></g>;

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
