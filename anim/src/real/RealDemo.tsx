// Demo adegan realistis: lokasi proyek reklamasi di pantai saat sore. Tanpa teks: semua informasi lewat
// karakter, properti, cahaya, dan kamera. Delapan shot dengan kaidah sinematografi (lihat camera.ts).
import React, { useEffect, useMemo, useState } from "react";
import * as THREE from "three";
import { AbsoluteFill, cancelRender, continueRender, delayRender, useCurrentFrame, useVideoConfig } from "remotion";
import { ThreeCanvas } from "@remotion/three";
import { useThree } from "@react-three/fiber";
import { EffectComposer, N8AO, Bloom, DepthOfField, Vignette, ToneMapping } from "@react-three/postprocessing";
import { ToneMappingMode } from "postprocessing";
import { loadReal, realLoaded } from "./assets";
import { Site, groundY } from "./Site";
import { Worker, pathAt } from "./Worker";
import { Cam, ShotSpec, V3, frame } from "./camera";

// Posisi pemain. Kaidah 180°: semua shot percakapan A–B diambil dari sisi +z garis imajiner A–B.
const A_POS: [number, number] = [-1.6, 0.8];
const B_POS: [number, number] = [-0.45, 0.55];
const K_POS: [number, number] = [2.15, 1.2];
const K_YAW = 1.2;
// genset tepat dalam jangkauan tangan pekerja berlutut
const GEN_POS: [number, number] = [K_POS[0] + Math.sin(K_YAW) * 0.88, K_POS[1] + Math.cos(K_YAW) * 0.88];
const face = (from: [number, number], to: [number, number]) => Math.atan2(to[0] - from[0], to[1] - from[1]);
const deg = (r: number) => (r * 180) / Math.PI;
const feet = (p: [number, number]): V3 => [p[0], groundY(p[0], p[1]), p[1]];

const WALK: [number, number][] = [[-14, 9], [-6, 4], [2, -0.5], [7, -3.4], [12, -2]];
const WALK_SPEED = 1.25;
const walker = (t: number): V3 => {
  const [x, z] = pathAt(WALK, t * WALK_SPEED);
  return [x, groundY(x, z), z];
};
const walkHeading = (t: number) => deg(pathAt(WALK, t * WALK_SPEED)[2]);

const AB = deg(face(A_POS, B_POS)); // arah A -> B
const BA = deg(face(B_POS, A_POS));
type Shot = ShotSpec & { bokeh: number; range: number; name: string };

// Daftar shot (24 dtk). Ukuran shot bergantian lebar -> sedang -> dekat -> lebar (variasi ritme), potong langsung.
const SHOTS: Shot[] = [
  // 1. ELS establishing, high angle, drone turun pelan (crane down) memperlihatkan lokasi & laut. Horizon di sepertiga atas.
  { name: "ELS establishing", s: 0, e: 4, at: () => [0, 0, -6], top: 7, size: [30, 24], lens: 24, az: [-38, -26], camY: [12, 8], bokeh: 0, range: 200, shake: 0 },
  // 2. FS tracking: kamera ikut pekerja dari samping (profil), sedikit di bawah mata; ruang kosong di arah jalan (lead room).
  { name: "FS tracking (truck)", s: 4, e: 7.5, at: walker, size: [2.6, 2.4], lens: 35, az: (() => { const h = walkHeading(5); return [h - 75, h - 68] as [number, number]; })(), camY: 1.15, third: -1, bokeh: 2, range: 3, shake: 0.6 },
  // 3. Medium two-shot percakapan, eye level, dolly in pelan.
  { name: "Two-shot", s: 7.5, e: 10.5, at: () => [(A_POS[0] + B_POS[0]) / 2, groundY(-1, 0.7), (A_POS[1] + B_POS[1]) / 2], size: [3.3, 2.8], lens: 50, az: AB - 90, /* tegak lurus garis A–B, sisi +z */ camY: 1.55, bokeh: 2.5, range: 2.5, focus: () => feet(B_POS).map((v, i) => (i === 1 ? v + 1.7 : v)) as V3 },
  // 4. Over-the-shoulder dari belakang A ke B (B di sepertiga kanan, bahu A kabur di depan).
  { name: "OTS -> B", s: 10.5, e: 13, at: () => feet(B_POS), size: 0.95, lens: 85, az: BA + 16, camY: 1.62, third: 1, bokeh: 4.5, range: 0.6 },
  // 5. Reverse OTS dari belakang B ke A (A di sepertiga kiri). Tetap di sisi +z garis A–B.
  { name: "Reverse OTS -> A", s: 13, e: 15.5, at: () => feet(A_POS), size: 0.95, lens: 85, az: AB - 16, camY: 1.62, third: -1, bokeh: 4.5, range: 0.6 },
  // 6. Low angle, tiga perempat depan, pekerja berlutut di genset; arc pelan.
  { name: "Low-angle MS + arc", s: 15.5, e: 18.5, at: () => feet(K_POS), top: 1.3, size: 2.4, lens: 35, az: [deg(K_YAW) + 55, deg(K_YAW) + 38], camY: 0.45, third: 0, bokeh: 2, range: 1.6 },
  // 7. Insert close-up sepatu bot melangkah (kamera rendah sejajar tanah, ikut gerak) -> jembatan ke shot penutup.
  { name: "Insert CU boots", s: 18.5, e: 20.5, at: walker, top: 0.45, size: [0.75, 0.65], lens: 85, az: (() => { const h = walkHeading(19.5); return [h - 82, h - 76] as [number, number]; })(), camY: 0.22, third: -1, bokeh: 5, range: 0.35, focus: (t) => { const w = walker(t); return [w[0], w[1] + 0.12, w[2]]; }, shake: 0.35 },
  // 8. Penutup: crane up + mundur dari lokasi ke arah laut (high angle), membuka gambaran utuh.
  { name: "Crane up reveal", s: 20.5, e: 24, at: () => [0.5, 0, -2], top: 2, size: [7, 30], lens: [32, 24], az: [12, 24], camY: [2.2, 15], bokeh: 0, range: 200, shake: 0.2 },
];
export const REAL_DEMO_SECONDS = 24;

const shotAt = (t: number) => SHOTS.find((x) => t < x.e) ?? SHOTS[SHOTS.length - 1];

const Rig: React.FC<{ c: Cam }> = ({ c }) => {
  const { camera } = useThree();
  const cam = camera as THREE.PerspectiveCamera;
  cam.position.set(...c.pos);
  cam.lookAt(...c.look);
  cam.fov = c.fov;
  cam.near = 0.03;
  cam.far = 5000;
  cam.updateProjectionMatrix();
  return null;
};

const Scene: React.FC<{ t: number; aspect: number }> = ({ t, aspect }) => {
  const sh = shotAt(t);
  const c = frame(sh, t, aspect);
  const focusVec = useMemo(() => new THREE.Vector3(), []);
  focusVec.set(...c.focus);
  return (
    <>
      <Rig c={c} />
      <Site t={t} focus={[c.look[0], 0, c.look[2]]} gen={GEN_POS} genRot={K_YAW + Math.PI / 2} />
      {/* dua pekerja berdiskusi, saling berhadapan */}
      <Worker outfit={0} clip="Idle_Talking_Loop" t={t} pos={feet(A_POS)} yaw={face(A_POS, B_POS)} />
      <Worker outfit={1} clip="Idle_Loop" t={t} offset={1.3} pos={feet(B_POS)} yaw={face(B_POS, A_POS)} />
      {/* pekerja berlutut memperbaiki genset */}
      <Worker outfit={2} clip="Fixing_Kneeling" t={t} pos={feet(K_POS)} yaw={K_YAW} />
      {/* pekerja berjalan melintasi lokasi */}
      <Worker outfit={3} clip="Walk_Loop" t={t} path={WALK} speed={WALK_SPEED} pos={[0, groundY(0, 0), 0]} />
      {/* figuran di latar */}
      <Worker outfit={1} clip="Walk_Loop" t={t} offset={4} path={[[9, -4.1], [-9, -4.3]]} speed={1.1} pos={[0, 0.02, 0]} />
      <Worker outfit={0} clip="Crouch_Idle_Loop" t={t} offset={2} pos={feet([-3, -7.4])} yaw={Math.PI + 0.3} />
      <Worker outfit={2} clip="Interact" t={t} offset={0.5} pos={feet([5.1, 4.3])} yaw={2.6} />
      <EffectComposer multisampling={4}>
        <N8AO aoRadius={0.9} intensity={2.2} distanceFalloff={0.6} quality="high" />
        <DepthOfField key={sh.name} target={focusVec} worldFocusRange={sh.range} bokehScale={sh.bokeh} height={960} />
        <Bloom intensity={0.3} luminanceThreshold={0.85} luminanceSmoothing={0.2} mipmapBlur />
        <ToneMapping mode={ToneMappingMode.ACES_FILMIC} />
        <Vignette offset={0.3} darkness={0.5} />
      </EffectComposer>
    </>
  );
};

export const RealDemo: React.FC = () => {
  const frame = useCurrentFrame();
  const { fps, width, height } = useVideoConfig();
  const [handle] = useState(() => delayRender("Memuat aset realistis", { timeoutInMilliseconds: 120000 }));
  const [ready, setReady] = useState(realLoaded);
  useEffect(() => {
    loadReal().then(() => {
      setReady(true);
      continueRender(handle);
    }).catch((e) => cancelRender(e));
  }, [handle]);
  const t = frame / fps;
  return (
    <AbsoluteFill style={{ backgroundColor: "#000" }}>
      {ready ? (
        <ThreeCanvas width={width} height={height} shadows="percentage" camera={{ fov: 40, near: 0.05, far: 5000, position: [10, 5, 10] }}
          gl={{ antialias: false, powerPreference: "high-performance" }}>
          <Scene t={t} aspect={width / height} />
        </ThreeCanvas>
      ) : null}
    </AbsoluteFill>
  );
};
