// Karakter pekerja: manekin Quaternius (rig + 46 animasi mocap) yang "didandani" lewat warna per-vertex berdasarkan
// tulang dominan (kulit, kemeja, rompi, celana, sepatu, sarung tangan), ditambah helm proyek yang menempel di tulang kepala.
// Animasi deterministik: pose dihitung dari waktu (mixer.setTime), bukan dari jam browser.
import React, { useMemo } from "react";
import * as THREE from "three";
import { clone as skClone } from "three/examples/jsm/utils/SkeletonUtils.js";
import { A } from "./assets";

export type Outfit = { hair: string; skin: string; shirt: string; vest: string; pants: string; boots: string; gloves: string; helmet: string };

export const OUTFITS: Outfit[] = [
  { hair: "#1d1612", skin: "#b07a58", shirt: "#2b3a55", vest: "#ff6a13", pants: "#3a4352", boots: "#3b2a1d", gloves: "#c9b48a", helmet: "#f4c20d" },
  { hair: "#141010", skin: "#8d5a3b", shirt: "#e9e4d8", vest: "#c8e000", pants: "#2c3340", boots: "#2a2420", gloves: "#3a3a3a", helmet: "#f7f7f2" },
  { hair: "#2a1e16", skin: "#c48d6a", shirt: "#5a6b3e", vest: "#ff7d1a", pants: "#4a3f35", boots: "#3b2a1d", gloves: "#c9b48a", helmet: "#f08a00" },
  { hair: "#181412", skin: "#a06a48", shirt: "#7d2e2e", vest: "#d5ef10", pants: "#30394a", boots: "#2a2420", gloves: "#c9b48a", helmet: "#2a6fd6" },
];

type Part = keyof Omit<Outfit, "helmet" | "hair">;
function partOf(bone: string): Part {
  const b = bone.toLowerCase();
  if (b.includes("head") || b.includes("neck")) return "skin";
  if (/(f_|thumb|hand)/.test(b)) return "gloves";
  if (b.includes("forearm") || b.includes("upper_arm")) return "shirt";
  if (b.includes("spine") || b.includes("shoulder")) return "vest";
  if (b.includes("foot") || b.includes("toe")) return "boots";
  return "pants"; // hips, thigh, shin
}

type Built = { root: THREE.Object3D; mixer: THREE.AnimationMixer; clips: Map<string, THREE.AnimationClip> };

function build(outfit: Outfit): Built | null {
  const g = A.char;
  if (!g) return null;
  const root = skClone(g.scene);
  const cols: Record<Part, THREE.Color> = {
    skin: new THREE.Color(outfit.skin), shirt: new THREE.Color(outfit.shirt), vest: new THREE.Color(outfit.vest),
    pants: new THREE.Color(outfit.pants), boots: new THREE.Color(outfit.boots), gloves: new THREE.Color(outfit.gloves),
  };
  const hair = new THREE.Color(outfit.hair);
  let head: THREE.Bone | null = null;
  const headIdx: { sm: THREE.SkinnedMesh; idx: number[] }[] = [];
  root.traverse((o) => {
    const sm = o as THREE.SkinnedMesh;
    if ((o as THREE.Bone).isBone && o.name.toLowerCase().includes("head")) head = o as THREE.Bone;
    if (!sm.isSkinnedMesh) return;
    sm.castShadow = true;
    sm.receiveShadow = true;
    sm.frustumCulled = false;
    const geo = sm.geometry.clone();
    const si = geo.getAttribute("skinIndex");
    const sw = geo.getAttribute("skinWeight");
    const pos = geo.getAttribute("position");
    const n = pos.count;
    const arr = new Float32Array(n * 3);
    const bones = sm.skeleton.bones;
    const hi: number[] = [];
    // posisi bisa terkuantisasi (KHR_mesh_quantization): ukur tinggi dalam meter dari telapak kaki (tinggi badan 1.83 m)
    geo.computeBoundingBox();
    const bb = geo.boundingBox!;
    const H = 1.83 / Math.max(1e-6, bb.max.y - bb.min.y);
    for (let i = 0; i < n; i++) {
      let best = 0;
      let bw = -1;
      for (let k = 0; k < 4; k++) {
        const w = sw.getComponent(i, k);
        if (w > bw) {
          bw = w;
          best = si.getComponent(i, k);
        }
      }
      const name = bones[best]?.name ?? "";
      const part = partOf(name);
      let c = cols[part];
      const y = (pos.getY(i) - bb.min.y) * H;
      // rambut di puncak kepala (di bawah helm)
      if (part === "skin" && name.toLowerCase().includes("head") && y > 1.78) c = hair;
      arr[i * 3] = c.r;
      arr[i * 3 + 1] = c.g;
      arr[i * 3 + 2] = c.b;
      if (name.toLowerCase().includes("head")) hi.push(i);
    }
    headIdx.push({ sm, idx: hi });
    geo.setAttribute("color", new THREE.BufferAttribute(arr, 3));
    sm.geometry = geo;
    sm.material = new THREE.MeshStandardMaterial({ vertexColors: true, roughness: 0.82, metalness: 0 });
  });
  // helm: posisi puncak kepala dihitung dari vertex yang sudah di-skin (ruang dunia), lalu dipasang di tulang kepala
  root.updateMatrixWorld(true);
  const hb = head as THREE.Bone | null;
  const box = new THREE.Box3();
  const v = new THREE.Vector3();
  for (const { sm, idx } of headIdx) {
    for (const i of idx) {
      sm.getVertexPosition(i, v);
      box.expandByPoint(v.applyMatrix4(sm.matrixWorld));
    }
  }
  if (hb && !box.isEmpty()) {
    const hat = new THREE.Group();
    const mat = new THREE.MeshPhysicalMaterial({ color: outfit.helmet, roughness: 0.35, clearcoat: 0.6, clearcoatRoughness: 0.3 });
    const r = Math.max(box.max.x - box.min.x, box.max.z - box.min.z) / 2;
    // helm proyek: kubah sedikit lonjong + tepi lonjong yang lebih panjang di depan
    const dome = new THREE.Mesh(new THREE.SphereGeometry(r * 1.1, 40, 20, 0, Math.PI * 2, 0, Math.PI / 2), mat);
    dome.scale.set(1, 0.92, 1.12);
    const brimShape = new THREE.Shape();
    brimShape.absellipse(0, 0, r * 1.22, r * 1.42, 0, Math.PI * 2, false, 0);
    const brim = new THREE.Mesh(new THREE.ExtrudeGeometry(brimShape, { depth: 0.008, bevelEnabled: false, curveSegments: 40 }), mat);
    brim.rotation.x = Math.PI / 2;
    brim.position.set(0, 0.006, r * 0.22);
    for (const m of [dome, brim]) {
      m.castShadow = true;
      m.receiveShadow = true;
      hat.add(m);
    }
    const c = box.getCenter(new THREE.Vector3());
    const want = new THREE.Matrix4().makeTranslation(c.x, box.max.y - r * 0.62, c.z);
    const local = new THREE.Matrix4().copy(hb.matrixWorld).invert().multiply(want);
    local.decompose(hat.position, hat.quaternion, hat.scale);
    hb.add(hat);
  }
  const mixer = new THREE.AnimationMixer(root);
  const clips = new Map(g.animations.map((c) => [c.name, c]));
  return { root, mixer, clips };
}

/** Titik di lintasan setelah menempuh jarak d (berulang di ujung): [x, z, arah hadap]. */
export function pathAt(path: [number, number][], dist: number): [number, number, number] {
  const seg: number[] = [];
  let total = 0;
  for (let i = 1; i < path.length; i++) {
    const d = Math.hypot(path[i][0] - path[i - 1][0], path[i][1] - path[i - 1][1]);
    seg.push(d);
    total += d;
  }
  let d = total > 0 ? ((dist % total) + total) % total : 0;
  let i = 0;
  while (i < seg.length - 1 && d > seg[i]) {
    d -= seg[i];
    i++;
  }
  const k = seg[i] > 0 ? Math.min(1, d / seg[i]) : 0;
  const [x0, z0] = path[i];
  const [x1, z1] = path[i + 1];
  return [x0 + (x1 - x0) * k, z0 + (z1 - z0) * k, Math.atan2(x1 - x0, z1 - z0)];
}

/**
 * Pekerja di posisi/arah tertentu dengan klip animasi. t = waktu (detik) untuk pose.
 * Jalan: berikan path (titik-titik) dan speed; posisi & arah dihitung dari t.
 */
export const Worker: React.FC<{
  outfit?: number; clip: string; t: number; offset?: number;
  pos?: [number, number, number]; yaw?: number;
  path?: [number, number][]; speed?: number;
}> = ({ outfit = 0, clip, t, offset = 0, pos = [0, 0, 0], yaw = 0, path, speed = 1.3 }) => {
  const b = useMemo(() => build(OUTFITS[outfit % OUTFITS.length]), [outfit]);
  const action = useMemo(() => {
    if (!b) return null;
    const c = b.clips.get(clip) ?? b.clips.get("Idle_Loop");
    if (!c) return null;
    b.mixer.stopAllAction();
    const a = b.mixer.clipAction(c);
    a.setLoop(THREE.LoopRepeat, Infinity);
    a.play();
    return a;
  }, [b, clip]);
  if (!b || !action) return null;
  b.mixer.setTime(Math.max(0, t + offset));
  let p = pos;
  let ry = yaw;
  if (path && path.length > 1) {
    const [x, z, a] = pathAt(path, (t + offset) * speed);
    p = [x, pos[1], z];
    ry = a;
  }
  return (
    <group position={p} rotation={[0, ry, 0]}>
      <primitive object={b.root} />
    </group>
  );
};
