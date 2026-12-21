// Dunia diorama 3D: potongan melintang (langit, air, lapisan tanah) yang bertahan sepanjang video.
// Objek dari semua adegan "world" menumpuk sesuai waktunya, kamera bergerak mulus antar fokus.
import React, { useMemo } from "react";
import { ThreeCanvas } from "@remotion/three";
import { useThree } from "@react-three/fiber";
import * as THREE from "three";
import { AbsoluteFill } from "remotion";
import { Focus, Item, Props, Shot } from "../types";
import { Drill, Obj, rnd } from "./objects";
import { Model } from "./models";
import { Chip, clamp, ease } from "../ui";

export const WW = 12;      // lebar area objek
export const WD = 6;       // tebal area objek (depan–belakang)
// Balok diorama: potongan dunia yang "melayang" di tengah layar, muka depan (z = WD / 2) memperlihatkan lapisan tanah
const WX = 14, ZB = -WD / 2 - 1;
const ZC = (WD / 2 + ZB) / 2, ZL = WD / 2 - ZB;
const FOV = 52;

type Cam = { pos: [number, number, number]; look: [number, number, number] };

/** Titik yang dibahas shot ini: objek pertama yang ditambahkan (x, dan y kalau di bawah tanah). */
function target(p: Props, s: Shot, depth: number): { x: number; y: number } | null {
  // Objek berlabel (yang sedang dibahas) didahulukan, lalu terowongan / bor, lalu objek pertama
  const adds = s.add ?? [];
  const it = adds.find((a) => a.label) ?? adds.find((a) => a.kind === "tunnel" || a.kind === "drill") ?? adds[0];
  if (!it) return null;
  const x = clamp(it.x, -1, 1) * (WW / 2);
  const L = Math.min(p.world.layers.length - 1, Math.max(0, it.layer ?? Math.min(1, p.world.layers.length - 1)));
  let top = 0;
  for (let i = 0; i < L; i++) top += p.world.layers[i]?.depth ?? 0;
  const mid = -(top + (p.world.layers[L]?.depth ?? 1) / 2);
  if (it.kind === "tunnel") return { x: x + ((it.w ?? 0.5) * WW) / 4, y: mid };
  if (it.kind === "shaft" || it.kind === "rods" || it.kind === "drill" || it.kind === "bubbles") return { x, y: Math.max(-depth * 0.5, mid) };
  return { x, y: p.world.water };
}

function preset(f: Focus, fx: number, water: number, depth: number, portrait: boolean, tg: { x: number; y: number } | null): Cam {
  // Kamera mengikuti objek yang dibahas; kalau tidak ada, posisi fx
  const X = tg ? clamp(tg.x, -WW / 2 + 1.5, WW / 2 - 1.5) : clamp(fx, -1, 1) * (WW / 2 - 2);
  const k = portrait ? 1 : 0.55;   // lanskap: bidang pandang lebih lebar → kamera lebih dekat
  const ug = tg && tg.y < 0 ? tg.y : -depth * 0.45;
  switch (f) {
    case "surface": return { pos: [X, 5 + water, 11 * k], look: [X, water - 0.4, -0.5] };
    case "under": return { pos: [X * 0.8, ug + 0.6, 12.5 * k], look: [X * 0.8, ug, 0] };     // lurus ke potongan tanah
    case "close": {
      const y = tg ? tg.y : water;
      return { pos: [X, y + 1.6, 9.5 * k], look: [X, y - 0.1, 0] };
    }
    case "top": return { pos: [X * 0.5, 21 * k, 9 * k], look: [X * 0.5, -0.5, -0.5] };
    default: return { pos: [X * 0.25, 5.5 + water, 25 * k], look: [X * 0.25, -depth * 0.5 + water * 0.3, 0] };   // seluruh balok terlihat
  }
}
// Tekstur prosedural (sekali per warna): butiran, kerikil, retakan untuk lapisan tanah, helai rumput untuk permukaan
const texCache = new Map<string, THREE.CanvasTexture>();
function shade(hex: string, k: number): string {
  const c = new THREE.Color(hex);
  c.offsetHSL(0, 0, k);
  return `#${c.getHexString()}`;
}
function soilTex(color: string, i: number, rock: boolean, rx: number, ry: number): THREE.CanvasTexture {
  const key = `${color}-${i}-${rock}-${rx}-${ry}`;
  const hit = texCache.get(key);
  if (hit) return hit;
  const S = 256, cv = document.createElement("canvas");
  cv.width = cv.height = S;
  const g = cv.getContext("2d")!;
  g.fillStyle = color;
  g.fillRect(0, 0, S, S);
  for (let n = 0; n < 1400; n++) {   // butiran halus
    g.fillStyle = shade(color, (rnd(n * 3 + i) - 0.5) * 0.16);
    g.fillRect(rnd(n * 7 + i) * S, rnd(n * 11 + i) * S, 1 + rnd(n) * 2.5, 1 + rnd(n + 5) * 2.5);
  }
  for (let n = 0; n < (rock ? 10 : 22); n++) {   // kerikil / bongkah
    const x = rnd(n * 13 + i * 7) * S, y = rnd(n * 17 + i * 3) * S, r = (rock ? 9 : 3) + rnd(n * 19) * (rock ? 16 : 6);
    g.fillStyle = shade(color, rock ? -0.07 + rnd(n) * 0.06 : 0.06 + rnd(n) * 0.08);
    g.strokeStyle = shade(color, -0.14);
    g.lineWidth = 1.5;
    g.beginPath();
    g.ellipse(x, y, r, r * (0.55 + rnd(n + 2) * 0.35), rnd(n + 9) * 3, 0, Math.PI * 2);
    g.fill();
    g.stroke();
  }
  if (rock) {   // retakan
    g.strokeStyle = shade(color, -0.18);
    g.lineWidth = 1.2;
    for (let n = 0; n < 9; n++) {
      let x = rnd(n * 23 + i) * S, y = rnd(n * 29 + i) * S;
      g.beginPath();
      g.moveTo(x, y);
      for (let q = 0; q < 4; q++) {
        x += (rnd(n * 31 + q) - 0.5) * 50;
        y += (rnd(n * 37 + q) - 0.3) * 40;
        g.lineTo(x, y);
      }
      g.stroke();
    }
  }
  const tx = new THREE.CanvasTexture(cv);
  tx.wrapS = tx.wrapT = THREE.RepeatWrapping;
  tx.colorSpace = THREE.SRGBColorSpace;
  tx.repeat.set(rx, ry);   // ±3 satuan dunia per ubin, jadi kerikil tidak ikut melebar
  texCache.set(key, tx);
  return tx;
}
function grassTex(color: string): THREE.CanvasTexture {
  const key = `grass-${color}`;
  const hit = texCache.get(key);
  if (hit) return hit;
  const S = 256, cv = document.createElement("canvas");
  cv.width = cv.height = S;
  const g = cv.getContext("2d")!;
  g.fillStyle = color;
  g.fillRect(0, 0, S, S);
  for (let n = 0; n < 2200; n++) {
    g.fillStyle = shade(color, (rnd(n * 5) - 0.5) * 0.18);
    g.fillRect(rnd(n * 7) * S, rnd(n * 13) * S, 1.5, 3 + rnd(n) * 4);
  }
  const tx = new THREE.CanvasTexture(cv);
  tx.wrapS = tx.wrapT = THREE.RepeatWrapping;
  tx.colorSpace = THREE.SRGBColorSpace;
  tx.repeat.set(5, 3);
  texCache.set(key, tx);
  return tx;
}

const mix = (a: number[], b: number[], t: number) => a.map((v, i) => v + (b[i] - v) * t) as [number, number, number];

/** Kamera pada detik t (fokus adegan world yang sedang / terakhir aktif). */
export function camAt(p: Props, t: number): Cam {
  const ws = p.shots.filter((s) => s.scene === "world");
  const portrait = p.height > p.width;
  const depth = p.world.layers.reduce((a, l) => a + l.depth, 0);
  if (!ws.length) return preset("wide", 0, p.world.water, depth, portrait, null);
  let i = ws.findIndex((s) => t < s.e);
  if (i < 0) i = ws.length - 1;
  if (t < ws[i].s && i > 0) i -= 1;
  const cur = ws[i];
  // Shot tanpa objek baru tetap menyorot objek terakhir yang dibahas
  const tgAt = (j: number) => {
    for (let q = j; q >= 0; q--) {
      const tg = target(p, ws[q], depth);
      if (tg) return tg;
    }
    return null;
  };
  const c1 = preset(cur.focus ?? "wide", cur.fx ?? 0, p.world.water, depth, portrait, tgAt(i));
  const prev = i > 0 ? ws[i - 1] : null;
  const c0 = prev ? preset(prev.focus ?? "wide", prev.fx ?? 0, p.world.water, depth, portrait, tgAt(i - 1)) : c1;
  const k = prev ? ease(t, cur.s, cur.s + 1.1) : 1;
  // Dorong pelan selama adegan (kamera tidak pernah diam)
  const drift = clamp((t - cur.s) / Math.max(1, cur.e - cur.s));
  const pos = mix(c0.pos, c1.pos, k);
  const look = mix(c0.look, c1.look, k);
  const dir = [look[0] - pos[0], look[1] - pos[1], look[2] - pos[2]];
  return { pos: [pos[0] + dir[0] * 0.06 * drift + Math.sin(t / 3) * 0.15, pos[1] + dir[1] * 0.06 * drift, pos[2] + dir[2] * 0.06 * drift], look };
}

/** Semua item dunia (dari semua adegan world) yang sudah muncul di detik t. */
function itemsAt(p: Props): (Item & { key: string; until: number })[] {
  const out: (Item & { key: string; until: number })[] = [];
  p.shots.forEach((s, si) => {
    if (s.scene !== "world") return;
    (s.add ?? []).forEach((it, ii) => out.push({ ...it, at: it.at ?? s.s + 0.3, until: s.e, key: `${si}-${ii}` }));
  });
  return out;
}

const rise = (t: number, at: number, dur = 0.7) => clamp((t - at) / dur);
const back = (x: number) => (x <= 0 ? 0 : x >= 1 ? 1 : 1 + 2.2 * Math.pow(x - 1, 3) + 1.2 * Math.pow(x - 1, 2));

/** Tinggi permukaan tanah di posisi X (urugan / pulau yang sedang naik). */
function groundY(items: Item[], X: number, t: number, water: number): number {
  let y = 0;
  for (const it of items) {
    if (it.kind !== "fill") continue;
    const cx = it.x * (WW / 2), hw = ((it.w ?? 0.5) * WW) / 2;
    if (Math.abs(X - cx) <= hw) y = Math.max(y, (water + 0.4) * ease(t, it.at, it.at + 2.6));
  }
  return y;
}

const CamRig: React.FC<{ cam: Cam }> = ({ cam }) => {
  const camera = useThree((s) => s.camera) as THREE.PerspectiveCamera;
  camera.fov = FOV;
  camera.near = 0.1;
  camera.far = 200;
  camera.position.set(...cam.pos);
  camera.lookAt(...cam.look);
  camera.updateProjectionMatrix();
  return null;
};

export const SKY: Record<string, [string, string]> = {
  day: ["#7cc8f2", "#e6f4fb"], dusk: ["#f3a77d", "#5b6c9e"], night: ["#0c1631", "#253867"],
};

export const WorldScene: React.FC<{ p: Props; t: number }> = ({ p, t }) => {
  const { width, height, fps } = p;
  const f = Math.round(t * fps);
  const water = p.world.water;
  const night = p.world.sky === "night";
  const layers = p.world.layers.length ? p.world.layers : [{ name: "", color: "#a07a52", depth: 3 }];
  const depth = layers.reduce((a, l) => a + l.depth, 0);
  const all = useMemo(() => itemsAt(p), [p]);
  // Semprotan & gelembung hanya selama adegannya (+ sebentar); objek lain bertahan sampai akhir video
  const items = all.filter((it) => t >= it.at - 0.05 && (!(it.kind === "spray" || it.kind === "bubbles") || t < it.until + 0.6));
  const cam = camAt(p, t);
  const cur = p.shots.find((s) => s.scene === "world" && t >= s.s && t < s.e);

  // Proyeksi titik 3D → layar untuk label
  const proj = useMemo(() => new THREE.PerspectiveCamera(FOV, width / height, 0.1, 200), [width, height]);
  proj.position.set(...cam.pos);
  proj.lookAt(...cam.look);
  proj.updateMatrixWorld();
  proj.updateProjectionMatrix();
  const toScreen = (x: number, y: number, z: number) => {
    const v = new THREE.Vector3(x, y, z).project(proj);
    return { x: (v.x + 1) / 2, y: (1 - v.y) / 2, vis: v.z < 1 && Math.abs(v.x) < 0.95 && Math.abs(v.y) < 0.95 };
  };

  // Lapisan tanah (dari atas)
  let acc = 0;
  const bands = layers.map((l, i) => {
    const top = -acc;
    acc += l.depth;
    return { ...l, top, mid: top - l.depth / 2, i };
  });
  const hlPulse = cur?.hl !== undefined ? 0.25 + 0.2 * Math.sin(t * 5) : 0;

  const placed: React.ReactNode[] = [];
  const labels: { text: string; x: number; y: number; at: number; until: number }[] = [];
  for (const it of items) {
    const g = rise(t, it.at, it.kind === "city" ? 1.6 : 0.6);
    let lab: [number, number, number] | null = null;   // posisi label khusus (terowongan / shaft)
    const cx = it.x * (WW / 2), w = (it.w ?? 0.2) * WW;
    const seed = parseInt(it.key.replace(/\D/g, "") || "1", 10) + 1;
    switch (it.kind) {
      case "fill": {
        const h = (water + 0.4) * ease(t, it.at, it.at + 2.6);
        if (h > 0.01) placed.push(
          <mesh key={it.key} position={[cx, h / 2, 0]}>
            <boxGeometry args={[w, h, WD - 0.02]} />
            <meshStandardMaterial color="#e3c88f" roughness={0.95} />
          </mesh>);
        break;
      }
      case "pile": {
        const base = groundY(items, cx, t, water);
        const h = 0.7 * ease(t, it.at, it.at + 1.4);
        if (h > 0.01) placed.push(
          <mesh key={it.key} position={[cx, base + h / 2, 0]}>
            <boxGeometry args={[w, h, WD * 0.8]} />
            <meshStandardMaterial color="#d9b977" roughness={1} />
          </mesh>);
        break;
      }
      case "rods": {
        const n = Math.min(40, it.count ?? 22);
        const base = groundY(items, cx, t, water);
        const len = (depth * 0.75 + base) * ease(t, it.at, it.at + 2.2);
        for (let i = 0; i < n; i++) {
          const x = cx - w / 2 + (w * (i + 0.5)) / n;
          placed.push(
            <mesh key={`${it.key}-${i}`} position={[x, base - len / 2, WD / 2 + 0.03]}>
              <boxGeometry args={[0.05, Math.max(0.01, len), 0.05]} />
              <meshStandardMaterial color="#f5f7fa" emissive="#ffffff" emissiveIntensity={0.15} />
            </mesh>);
        }
        break;
      }
      case "bubbles": {
        const n = Math.min(40, it.count ?? 26);
        const yTop = groundY(items, cx, t, water) - 0.1, yBot = -(bands[1]?.top !== undefined ? -bands[1].top + layers[1].depth : depth * 0.6);
        for (let i = 0; i < n; i++) {
          const ph = ((t - it.at) * 0.35 + rnd(seed * 13 + i)) % 1;
          if (t < it.at) break;
          const y = yBot + (yTop - yBot) * ph;
          placed.push(
            <mesh key={`${it.key}-${i}`} position={[cx - w / 2 + w * rnd(i * 7 + seed), y, WD / 2 + 0.02]}>
              <sphereGeometry args={[0.05 + rnd(i) * 0.05, 8, 6]} />
              <meshStandardMaterial color="#bfe9ff" transparent opacity={0.85 * Math.sin(ph * Math.PI)} emissive="#6fd0ff" emissiveIntensity={0.5} />
            </mesh>);
        }
        break;
      }
      case "wall": {
        const base = 0;
        const n = Math.max(8, Math.round(WD / 0.5));
        [cx - w / 2, cx + w / 2].forEach((ex, side) => {
          for (let i = 0; i < n; i++) {
            const k = clamp((t - it.at) * 4 - i * 0.12);
            if (k <= 0) continue;
            placed.push(
              <group key={`${it.key}-${side}-${i}`} position={[ex, base + water * 0.5, -WD / 2 + (WD * (i + 0.5)) / n]} scale={back(k) * 1.6}>
                <Obj kind="rock" f={f} seed={i + side * 31 + seed} />
              </group>);
          }
        });
        break;
      }
      case "city": {
        const n = Math.min(30, it.count ?? 14);
        const cols = Math.max(2, Math.round(Math.sqrt(n * (w / WD))));
        const rows = Math.ceil(n / cols);
        for (let i = 0; i < n; i++) {
          const gx = cx - w / 2 + (w * ((i % cols) + 0.5)) / cols;
          const gz = -WD / 2 + 0.6 + ((WD - 1.2) * (Math.floor(i / cols) + 0.5)) / rows;
          const k = clamp((t - it.at) * 1.6 - rnd(i + seed) * 0.8);
          if (k <= 0) continue;
          const r = rnd(i * 7 + seed * 3);
          const kind = r < 0.22 ? "tower" : r < 0.82 ? "building" : "tree";
          placed.push(
            <group key={`${it.key}-${i}`} position={[gx, groundY(items, gx, t, water), gz]} scale={[1, back(k), 1]}>
              <Obj kind={kind} f={f} seed={i * 3 + seed} night={night} />
            </group>);
        }
        break;
      }
      case "spray": {
        // Semprotan pasir melengkung dari kapal (x) ke arah urugan (x + w)
        const n = 40;
        if (t < it.at) break;
        const x0 = cx, x1 = cx + (it.w ?? -0.3) * WW, y0 = water + 0.9;
        for (let i = 0; i < n; i++) {
          const ph = ((t - it.at) * 0.8 + i / n) % 1;
          const x = x0 + (x1 - x0) * ph, y = y0 + Math.sin(ph * Math.PI) * 1.3 - ph * (y0 - water);
          placed.push(
            <mesh key={`${it.key}-${i}`} position={[x, y, 0.3 * Math.sin(i)]}>
              <sphereGeometry args={[0.05, 6, 5]} />
              <meshStandardMaterial color="#e8c886" />
            </mesh>);
        }
        break;
      }
      case "tunnel": {
        // Terowongan horizontal di dalam lapisan tanah (potongan melintang): lubang gelap memanjang, cincin beton
        // di belakang mesin bor (TBM) yang maju dari kiri ke kanan dengan kepala pemotong berputar
        const L = Math.min(bands.length - 1, Math.max(0, it.layer ?? Math.min(1, bands.length - 1)));
        const yc = bands[L].mid, r = Math.min(0.62, Math.max(0.3, bands[L].depth * 0.36));
        const x0 = cx - w / 2, k = ease(t, it.at, it.at + 3.4), len = w * k;
        const zf = WD / 2;
        if (len > 0.02) {
          placed.push(
            <group key={it.key}>
              <mesh position={[x0 + len / 2, yc, zf + 0.012]}>
                <planeGeometry args={[len, r * 2]} />
                <meshBasicMaterial color="#39404b" />
              </mesh>
              {[yc + r, yc - r].map((y, j) => (
                <mesh key={j} position={[x0 + len / 2, y, zf + 0.02]}>
                  <planeGeometry args={[len, 0.11]} />
                  <meshStandardMaterial color="#c9ced6" />
                </mesh>
              ))}
              {Array.from({ length: Math.max(0, Math.floor((len - 0.5) / 0.42)) }).map((_, j) => (
                <mesh key={`r${j}`} position={[x0 + 0.25 + j * 0.42, yc, zf + 0.018]}>
                  <planeGeometry args={[0.035, r * 2]} />
                  <meshBasicMaterial color="#7d8693" transparent opacity={0.7} />
                </mesh>
              ))}
              {/* lantai & rel */}
              <mesh position={[x0 + len / 2, yc - r + 0.16, zf + 0.022]}>
                <planeGeometry args={[len, 0.1]} />
                <meshBasicMaterial color="#8c7b66" />
              </mesh>
              {[0.2, 0.26].map((dy, j) => (
                <mesh key={`rl${j}`} position={[x0 + len / 2, yc - r + dy, zf + 0.024]}>
                  <planeGeometry args={[len, 0.018]} />
                  <meshBasicMaterial color="#c7ccd4" />
                </mesh>
              ))}
              {Array.from({ length: Math.max(0, Math.floor((len - 0.8) / 1.1)) }).map((_, j) => (
                <mesh key={`l${j}`} position={[x0 + 0.5 + j * 1.1, yc + r * 0.72, zf + 0.025]}>
                  <circleGeometry args={[0.05, 10]} />
                  <meshBasicMaterial color="#ffd86b" />
                </mesh>
              ))}
            </group>);
        }
        if (k > 0 && k < 1) {
          // Mesin bor: badan silinder kuning + kepala pemotong berputar di ujung depan
          placed.push(
            <group key={`${it.key}-tbm`} position={[x0 + len - 0.45, yc, zf - r * 0.35]}>
              <mesh rotation={[0, 0, Math.PI / 2]}>
                <cylinderGeometry args={[r * 0.92, r * 0.92, 0.9, 24]} />
                <meshStandardMaterial color={p.theme.accent} roughness={0.5} metalness={0.2} />
              </mesh>
              <group position={[0.48, 0, 0]} rotation={[f * 0.12, 0, 0]}>
                <mesh rotation={[0, 0, Math.PI / 2]}>
                  <cylinderGeometry args={[r * 0.98, r * 0.98, 0.08, 24]} />
                  <meshStandardMaterial color="#5b6470" metalness={0.4} />
                </mesh>
                {Array.from({ length: 6 }).map((_, j) => (
                  <mesh key={j} position={[0.07, Math.cos((j * Math.PI) / 3) * r * 0.6, Math.sin((j * Math.PI) / 3) * r * 0.6]}>
                    <boxGeometry args={[0.1, 0.1, 0.1]} />
                    <meshStandardMaterial color="#e8ebef" />
                  </mesh>
                ))}
              </group>
            </group>);
          // Serpihan tanah di depan kepala bor
          for (let j = 0; j < 10; j++) {
            const ph = (t * 1.6 + j / 10) % 1;
            placed.push(
              <mesh key={`${it.key}-d${j}`} position={[x0 + len + 0.05 - ph * 0.5, yc + (rnd(j + seed) - 0.5) * r * 1.4, zf + 0.06]}>
                <sphereGeometry args={[0.035 + rnd(j) * 0.03, 6, 5]} />
                <meshStandardMaterial color={bands[L].color} />
              </mesh>);
          }
        }
        lab = [x0 + Math.max(len, 0.5) - 0.3, yc + r + 0.45, zf];
        break;
      }
      case "shaft": {
        // Lubang vertikal (sumur kerja) dari permukaan sampai lapisan tujuan, dinding beton di kiri-kanan
        const L = Math.min(bands.length - 1, Math.max(0, it.layer ?? Math.min(1, bands.length - 1)));
        const top = groundY(items, cx, t, water), bot = bands[L].mid - 0.6;
        const sw = Math.max(0.7, Math.min(2.2, w));
        const h = (top - bot) * ease(t, it.at, it.at + 2.4);
        if (h > 0.02) placed.push(
          <group key={it.key}>
            <mesh position={[cx, top - h / 2, WD / 2 + 0.012]}>
              <planeGeometry args={[sw, h]} />
              <meshBasicMaterial color="#2a211b" />
            </mesh>
            {[cx - sw / 2, cx + sw / 2].map((x, j) => (
              <mesh key={j} position={[x, top - h / 2, WD / 2 + 0.02]}>
                <planeGeometry args={[0.12, h]} />
                <meshStandardMaterial color="#c9ced6" />
              </mesh>
            ))}
            <mesh position={[cx, top + 0.04, 0.4]}>
              <boxGeometry args={[sw + 0.3, 0.08, WD * 0.5]} />
              <meshStandardMaterial color="#b9bec6" />
            </mesh>
          </group>);
        lab = [cx, top + 0.9, WD / 2];
        if (h > 0.3) [[-0.9, 0.9], [0.95, 0.4], [1.3, -0.6]].forEach(([dx, dz], j) => placed.push(
          <group key={`${it.key}-w${j}`} position={[cx + dx * (sw / 2 + 0.3), top, dz]} rotation={[0, -0.6 + j, 0]}>
            <Model kind="worker" seed={j} />
          </group>));
        if (h > 0.3) placed.push(
          <group key={`${it.key}-cone`}>
            {[-1, 1].map((sx) => <group key={sx} position={[cx + sx * (sw / 2 + 0.15), top, WD / 2 - 0.35]}><Model kind="cone" /></group>)}
          </group>);
        break;
      }
      default: {
        const n = Math.min(12, it.count ?? 1);
        for (let i = 0; i < n; i++) {
          const x = n === 1 ? cx : cx - w / 2 + (w * (i + 0.5)) / n;
          const z = n === 1 ? 0.6 : -1.4 + rnd(i * 5 + seed) * 2.8;
          const gy = groundY(items, x, t, water);
          const floats = it.kind === "ship" || it.kind === "boat" || it.kind === "drill";
          const y = floats ? Math.max(water, gy) : gy;
          const k = back(clamp((t - it.at) / 0.6 - i * 0.08));
          if (k <= 0) continue;
          placed.push(
            <group key={`${it.key}-${i}`} position={[x, y, z]} scale={k}>
              {it.kind === "drill" ? <Drill f={f} depth={y + depth * 0.55 * ease(t, it.at + 0.4, it.at + 2)} /> : <Obj kind={it.kind} f={f} seed={i + seed} night={night} />}
            </group>);
        }
      }
    }
    if (it.label && g > 0.3 && t < it.until - 0.1 && lab) {
      const s = toScreen(...lab);
      if (s.vis) labels.push({ text: it.label, x: s.x, y: s.y, at: it.at, until: it.until });
    } else if (it.label && g > 0.3 && t < it.until - 0.1) {
      const gy = it.kind === "rods" ? -depth * 0.35 : groundY(items, cx, t, water) + (it.kind === "ship" ? 1.6 : 1.2);
      const s = toScreen(cx, Math.max(gy, it.kind === "ship" ? water + 1.6 : gy), it.kind === "rods" ? WD / 2 : 0);
      if (s.vis) labels.push({ text: it.label, x: s.x, y: s.y, at: it.at, until: it.until });
    }
  }

  // Nama lapisan: di sisi kiri muka depan, terlihat saat kamera di bawah / lebar
  const layerLabels = cur?.focus === "under" ? bands.filter((b) => b.name).map((b) => {
    const s = toScreen(cam.look[0] - 2.3, b.mid, WD / 2);
    return { ...b, sx: s.x, sy: s.y, vis: s.vis };
  }) : [];

  const decor = useMemo(() => {
    if (water > 0) return null;
    const out: React.ReactNode[] = [];
    for (let i = 0; i < 18; i++) {   // baris belakang
      const x = -WX / 2 + 0.5 + (i + rnd(i)) * ((WX - 1) / 18), z = ZB + 0.45 + rnd(i + 3) * 0.6;
      out.push(<group key={`db${i}`} position={[x, 0, z]} rotation={[0, rnd(i) * 6, 0]}><Model kind={rnd(i + 7) < 0.7 ? "tree" : "smalltree"} seed={i} /></group>);
    }
    for (let i = 0; i < 8; i++) {   // sisi kiri / kanan
      const sx = i % 2 ? 1 : -1, z = ZB + 1.2 + rnd(i + 21) * (ZL - 2.2);
      out.push(<group key={`ds${i}`} position={[sx * (WX / 2 - 0.45), 0, z]} rotation={[0, rnd(i) * 6, 0]}><Model kind={i % 3 ? "tree" : "rock"} seed={i + 3} /></group>);
    }
    for (let i = 0; i < 26; i++) {   // rumput & bunga di tepi depan
      const x = -WX / 2 + 0.3 + rnd(i * 3 + 1) * (WX - 0.6), z = WD / 2 - 0.15 - rnd(i * 5) * 0.45;
      out.push(<group key={`df${i}`} position={[x, 0, z]} rotation={[0, rnd(i) * 6, 0]}><Model kind={rnd(i + 2) < 0.7 ? "grass" : "flower"} seed={i} /></group>);
    }
    return out;
  }, [water]);

  const [s0, s1] = SKY[p.world.sky] ?? SKY.day;
  return (
    <AbsoluteFill style={{ background: `linear-gradient(180deg, ${s0} 0%, ${s1} 55%)` }}>
      <ThreeCanvas width={width} height={height} shadows gl={{ alpha: true, antialias: true }} style={{ background: "transparent" }}>
        <CamRig cam={cam} />
        <ambientLight intensity={night ? 0.55 : 0.75} />
        <hemisphereLight args={[night ? "#7f9cff" : "#ffffff", "#8a6a45", night ? 0.5 : 0.7]} />
        <directionalLight position={[7, 13, 10]} intensity={night ? 0.6 : 1.7} color={p.world.sky === "dusk" ? "#ffd2a8" : "#fff6e8"} castShadow
          shadow-mapSize={[2048, 2048]} shadow-bias={-0.0004} shadow-normalBias={0.02}
          shadow-camera-left={-11} shadow-camera-right={11} shadow-camera-top={11} shadow-camera-bottom={-11} shadow-camera-near={1} shadow-camera-far={45} />
        {/* Lapisan tanah */}
        {bands.map((b, i) => {
          const d = b.depth + (i === bands.length - 1 ? 0.6 : 0);   // dasar balok sedikit di bawah lapisan terakhir
          return (
            <mesh key={b.i} position={[0, b.top - d / 2, ZC]} receiveShadow>
              <boxGeometry args={[WX, d, ZL]} />
              <meshStandardMaterial map={soilTex(b.color, b.i, /7d7f86|9a948a|d8d2c2/i.test(b.color), Math.round(WX / 2.6), Math.max(1, Math.round(d / 1.3)))} roughness={1}
                emissive={cur?.hl === b.i ? b.color : "#000"} emissiveIntensity={cur?.hl === b.i ? hlPulse : 0} />
            </mesh>
          );
        })}
        {bands.slice(1).map((b) => (
          <mesh key={`ln${b.i}`} position={[0, b.top, WD / 2 + 0.005]}>
            <planeGeometry args={[WX, 0.04]} />
            <meshBasicMaterial color="#000" transparent opacity={0.18} />
          </mesh>
        ))}
        {/* Permukaan darat (tanpa air) */}
        {water <= 0 && (
          <mesh position={[0, 0.01, ZC]} rotation={[-Math.PI / 2, 0, 0]} receiveShadow>
            <planeGeometry args={[WX, ZL]} />
            <meshStandardMaterial map={grassTex(p.world.ground || "#7fbf5a")} roughness={1} />
          </mesh>
        )}
        {decor}
        {placed}
        {/* Air: kotak transparan + permukaan */}
        {water > 0 && (
          <group>
            <mesh position={[0, water / 2, ZC]}>
              <boxGeometry args={[WX, water, ZL]} />
              <meshStandardMaterial color="#2f8fd0" transparent opacity={0.5} roughness={0.2} depthWrite={false} />
            </mesh>
            <mesh position={[0, water + 0.005, ZC]} rotation={[-Math.PI / 2, 0, 0]}>
              <planeGeometry args={[WX, ZL]} />
              <meshStandardMaterial color="#5ab8e6" transparent opacity={0.85} roughness={0.15} metalness={0.1} depthWrite={false} />
            </mesh>
          </group>
        )}
        {/* Ombak: garis terang bergerak pelan di permukaan air (memberi kesan jarak) */}
        {water > 0 && Array.from({ length: 22 }).map((_, i) => {
          const z = WD / 2 - 0.4 - ((i * 0.9 + t * 0.5) % (ZL - 0.8));
          return (
            <mesh key={`wv${i}`} position={[((i * 37) % 11) - 5.5, water + 0.02, z]} rotation={[-Math.PI / 2, 0, 0]}>
              <planeGeometry args={[1.2 + (i % 3) * 0.6, 0.06]} />
              <meshBasicMaterial color="#e8f7ff" transparent opacity={0.55} />
            </mesh>
          );
        })}
      </ThreeCanvas>
      {/* Label objek & lapisan */}
      {layerLabels.map((b) => b.vis && (
        <div key={`ll${b.i}`} style={{ position: "absolute", left: `${clamp(b.sx, 0.16, 0.84) * 100}%`, top: `${b.sy * 100}%`, transform: "translate(-50%,-50%)", opacity: 0.92 }}>
          <Chip t={p.theme} size={width * 0.026}>{b.name}</Chip>
        </div>
      ))}
      {labels.map((l, i) => {
        const k = Math.min(ease(t, l.at + 0.3, l.at + 0.7), 1 - ease(t, l.until - 0.35, l.until - 0.1));
        return (
          <div key={`lb${i}`} style={{ position: "absolute", left: `${clamp(l.x, 0.18, 0.82) * 100}%`, top: `${clamp(l.y, 0.12, 0.85) * 100}%`,
            transform: `translate(-50%,-100%) scale(${0.85 + 0.15 * k})`, opacity: k }}>
            <Chip t={p.theme} size={width * 0.03}>{l.text}</Chip>
          </div>
        );
      })}
      {(cur?.labels ?? []).map((l, i) => {
        const k = ease(t, cur!.s + 0.35 + i * 0.25, cur!.s + 0.75 + i * 0.25);
        return (
          <div key={`fl${i}`} style={{ position: "absolute", left: `${clamp(l.x, 0.1, 0.9) * 100}%`, top: `${clamp(l.y, 0.12, 0.8) * 100}%`,
            transform: `translate(-50%,-50%) translateY(${(1 - k) * 20}px)`, opacity: k }}>
            <Chip t={p.theme} size={width * 0.032}>{l.text}</Chip>
          </div>
        );
      })}
    </AbsoluteFill>
  );
};
