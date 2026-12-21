// Demo adegan realistis: lokasi proyek reklamasi di pantai saat sore. Tanpa teks: semua informasi lewat
// karakter, properti, cahaya, dan kamera. Empat shot (potong langsung) untuk menilai kualitas visual.
import React, { useEffect, useState } from "react";
import * as THREE from "three";
import { AbsoluteFill, cancelRender, continueRender, delayRender, useCurrentFrame, useVideoConfig } from "remotion";
import { ThreeCanvas } from "@remotion/three";
import { useThree } from "@react-three/fiber";
import { EffectComposer, N8AO, Bloom, DepthOfField, Vignette, ToneMapping } from "@react-three/postprocessing";
import { ToneMappingMode } from "postprocessing";
import { loadReal, realLoaded } from "./assets";
import { Site, groundY } from "./Site";
import { Worker, pathAt } from "./Worker";

type V3 = [number, number, number];
type ShotDef = { s: number; e: number; from: V3; to: V3; lookFrom: V3; lookTo: V3; fov: number; focus?: V3; bokeh: number; follow?: boolean };

const WALK: [number, number][] = [[-14, 9], [-6, 4], [2, -0.5], [7, -3.4], [12, -2]];
const WALK_SPEED = 1.25;


const SHOTS: ShotDef[] = [
  { s: 0, e: 5, from: [17, 8, 21], to: [11, 4.2, 14], lookFrom: [0, 0.4, -6], lookTo: [-1, 1, -1], fov: 40, bokeh: 0 },
  { s: 5, e: 10, from: [-4.1, 1.55, 4.3], to: [-3.4, 1.5, 3.7], lookFrom: [-1.05, 1.4, 0.7], lookTo: [-1.05, 1.35, 0.7], fov: 30, focus: [-1.05, 1.35, 0.7], bokeh: 4 },
  { s: 10, e: 15, from: [0.1, 1.35, 4.7], to: [0.55, 1.2, 4.1], lookFrom: [2.5, 0.7, 1.3], lookTo: [2.6, 0.65, 1.3], fov: 34, focus: [2.2, 0.8, 1.2], bokeh: 4 },
  { s: 15, e: 20, from: [-2.4, 1.7, 3.0], to: [-2.6, 1.75, 3.4], lookFrom: [0, 1.25, 0], lookTo: [0, 1.25, 0], fov: 34, bokeh: 3, follow: true },
];

const smooth = (k: number) => k * k * (3 - 2 * k);
const lerp3 = (a: V3, b: V3, k: number): V3 => [a[0] + (b[0] - a[0]) * k, a[1] + (b[1] - a[1]) * k, a[2] + (b[2] - a[2]) * k];

function shotAt(t: number): { pos: V3; look: V3; fov: number; focus: V3; bokeh: number } {
  const sh = SHOTS.find((x) => t < x.e) ?? SHOTS[SHOTS.length - 1];
  const k = smooth(Math.min(1, Math.max(0, (t - sh.s) / (sh.e - sh.s))));
  let pos = lerp3(sh.from, sh.to, k);
  let look = lerp3(sh.lookFrom, sh.lookTo, k);
  let focus = sh.focus ?? look;
  if (sh.follow) {
    const [x, z] = pathAt(WALK, t * WALK_SPEED);
    const y = groundY(x, z);
    pos = [x + pos[0], y + pos[1], z + pos[2]];
    look = [x + 0.6, y + look[1], z - 0.4];
    focus = [x, y + 1.3, z];
  }
  return { pos, look, fov: sh.fov, focus, bokeh: sh.bokeh };
}

const Rig: React.FC<{ t: number }> = ({ t }) => {
  const { camera } = useThree();
  const c = shotAt(t);
  const cam = camera as THREE.PerspectiveCamera;
  // goyangan tangan halus (kamera dipegang), deterministik
  const hx = Math.sin(t * 1.3) * 0.012 + Math.sin(t * 2.9) * 0.006;
  const hy = Math.sin(t * 1.7 + 1) * 0.01;
  cam.position.set(c.pos[0] + hx, c.pos[1] + hy, c.pos[2]);
  cam.lookAt(c.look[0], c.look[1], c.look[2]);
  if (cam.fov !== c.fov) {
    cam.fov = c.fov;
    cam.updateProjectionMatrix();
  }
  cam.near = 0.05;
  cam.far = 5000;
  cam.updateProjectionMatrix();
  return null;
};

const Scene: React.FC<{ t: number }> = ({ t }) => {
  const c = shotAt(t);
  const focusVec = new THREE.Vector3(...c.focus);
  return (
    <>
      <Rig t={t} />
      <Site t={t} focus={[c.look[0], 0, c.look[2]]} />
      {/* dua pekerja berdiskusi */}
      <Worker outfit={0} clip="Idle_Talking_Loop" t={t} pos={[-1.6, groundY(-1.6, 0.8), 0.8]} yaw={Math.PI / 2 - 0.2} />
      <Worker outfit={1} clip="Idle_Loop" t={t} offset={1.3} pos={[-0.45, groundY(-0.45, 0.55), 0.55]} yaw={-Math.PI / 2 - 0.25} />
      {/* pekerja berlutut memperbaiki genset */}
      <Worker outfit={2} clip="Fixing_Kneeling" t={t} pos={[2.15, groundY(2.15, 1.2), 1.2]} yaw={1.2} />
      {/* pekerja berjalan melintasi lokasi (diikuti kamera di shot 4) */}
      <Worker outfit={3} clip="Walk_Loop" t={t} path={WALK} speed={WALK_SPEED} pos={[0, groundY(0, 0), 0]} />
      {/* pekerja lain di latar */}
      <Worker outfit={1} clip="Walk_Loop" t={t} offset={4} path={[[9, -4.1], [-9, -4.3]]} speed={1.1} pos={[0, 0.02, 0]} />
      <Worker outfit={0} clip="Crouch_Idle_Loop" t={t} offset={2} pos={[-3, groundY(-3, -7.4), -7.4]} yaw={Math.PI + 0.3} />
      <Worker outfit={2} clip="Interact" t={t} offset={0.5} pos={[5.1, groundY(5.1, 4.2), 4.2]} yaw={2.6} />
      <EffectComposer multisampling={4}>
        <N8AO aoRadius={0.9} intensity={2.2} distanceFalloff={0.6} quality="high" />
        <DepthOfField target={focusVec} focalLength={0.02} bokehScale={c.bokeh} height={720} />
        <Bloom intensity={0.35} luminanceThreshold={0.82} luminanceSmoothing={0.2} mipmapBlur />
        <ToneMapping mode={ToneMappingMode.ACES_FILMIC} />
        <Vignette offset={0.28} darkness={0.55} />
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
          <Scene t={t} />
        </ThreeCanvas>
      ) : null}
    </AbsoluteFill>
  );
};
