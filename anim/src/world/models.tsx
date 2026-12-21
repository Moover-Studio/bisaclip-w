// Model 3D siap pakai (Kenney, CC0; lihat public/models/CREDITS.txt) untuk objek dunia & adegan objek.
// Semua model dimuat sekali di awal render (delayRender), lalu tiap pemakaian memakai salinan (clone) yang ukurannya
// dinormalkan: alas di y = 0, titik tengah di x/z = 0, ukuran sesuai "size" katalog.
import React, { useEffect, useMemo, useState } from "react";
import * as THREE from "three";
import { GLTFLoader } from "three/examples/jsm/loaders/GLTFLoader.js";
import { clone as skClone } from "three/examples/jsm/utils/SkeletonUtils.js";
import { MeshoptDecoder } from "three/examples/jsm/libs/meshopt_decoder.module.js";
import { cancelRender, continueRender, delayRender, staticFile } from "remotion";

// fit: ukuran yang dipakai untuk menskalakan (w = lebar terbesar alas, h = tinggi). rot: putar (radian, sumbu Y) supaya profil
// panjang kendaraan / kapal menghadap kamera (sumbu x dunia).
type Entry = { file: string; fit: "w" | "h"; size: number; rot?: number };
const V = Math.PI / 2;
export const CATALOG: Record<string, Entry[]> = {
  building: ["a", "c", "e", "g", "i", "k"].map((k) => ({ file: `city-kit-commercial/building-${k}.glb`, fit: "w" as const, size: 1.05 })),
  tower: ["a", "b", "c", "d"].map((k) => ({ file: `city-kit-commercial/building-skyscraper-${k}.glb`, fit: "w" as const, size: 1.0 })),
  house: ["a", "c", "e", "g"].map((k) => ({ file: `city-kit-suburban/building-type-${k}.glb`, fit: "w" as const, size: 1.0 })),
  factory: [{ file: "city-kit-industrial/building-a.glb", fit: "w", size: 1.6 }, { file: "city-kit-industrial/building-c.glb", fit: "w", size: 1.6 },
    { file: "city-kit-industrial/building-e.glb", fit: "w", size: 1.5 }],
  chimney: [{ file: "city-kit-industrial/chimney-large.glb", fit: "h", size: 1.4 }],
  tank: [{ file: "city-kit-industrial/detail-tank-large.glb", fit: "w", size: 1.1 }],
  watertower: [{ file: "city-kit-industrial/water-tower.glb", fit: "h", size: 1.6 }],
  windmill: [{ file: "city-kit-industrial/windmill.glb", fit: "h", size: 1.8 }],
  solar: [{ file: "city-kit-industrial/solar-panel-landscape-group.glb", fit: "w", size: 1.1 }],
  container: [{ file: "city-kit-industrial/shipping-container-a.glb", fit: "w", size: 1.0, rot: V }, { file: "city-kit-industrial/shipping-container-b.glb", fit: "w", size: 1.0, rot: V }],
  tree: [{ file: "nature-kit/tree_default.glb", fit: "h", size: 1.0 }, { file: "nature-kit/tree_oak.glb", fit: "h", size: 0.9 },
    { file: "nature-kit/tree_pineTallA.glb", fit: "h", size: 1.1 }, { file: "nature-kit/tree_pineRoundA.glb", fit: "h", size: 1.0 }],
  rock: [{ file: "nature-kit/rock_largeA.glb", fit: "w", size: 0.7 }, { file: "nature-kit/rock_largeB.glb", fit: "w", size: 0.7 },
    { file: "nature-kit/rock_tallA.glb", fit: "w", size: 0.6 }],
  car: ["sedan", "suv", "taxi", "van", "police"].map((k) => ({ file: `car-kit/${k}.glb`, fit: "w" as const, size: 0.75, rot: V })),
  truck: ["truck", "truck-flat", "delivery"].map((k) => ({ file: `car-kit/${k}.glb`, fit: "w" as const, size: 0.95, rot: V })),
  excavator: [{ file: "car-kit/tractor-shovel.glb", fit: "w", size: 0.9, rot: V }],
  cone: [{ file: "car-kit/cone.glb", fit: "h", size: 0.22 }],
  ship: [{ file: "watercraft-kit/ship-cargo-a.glb", fit: "w", size: 3.2, rot: V }, { file: "watercraft-kit/ship-large.glb", fit: "w", size: 3.2, rot: V }],
  boat: [{ file: "watercraft-kit/boat-tug-a.glb", fit: "w", size: 1.2, rot: V }, { file: "watercraft-kit/boat-fishing-small.glb", fit: "w", size: 1.2, rot: V }],
  buoy: [{ file: "watercraft-kit/buoy.glb", fit: "h", size: 0.5 }],
  cargo: [{ file: "watercraft-kit/cargo-pile-a.glb", fit: "w", size: 1.2 }],
  person: ["worker", "male-a", "female-a", "male-c", "female-c"].map((k) => ({ file: `mini-characters/${k}.glb`, fit: "h" as const, size: 0.42 })),
  worker: [{ file: "mini-characters/worker.glb", fit: "h", size: 0.42 }],
  // dekorasi (tidak dipilih AI)
  grass: [{ file: "nature-kit/grass_large.glb", fit: "w", size: 0.35 }],
  flower: [{ file: "nature-kit/flower_yellowA.glb", fit: "h", size: 0.2 }, { file: "nature-kit/flower_redA.glb", fit: "h", size: 0.25 }],
  smalltree: [{ file: "city-kit-suburban/tree-large.glb", fit: "h", size: 0.8 }, { file: "city-kit-suburban/tree-small.glb", fit: "h", size: 0.6 }],
};

type Loaded = { scene: THREE.Object3D; box: THREE.Box3 };
const cache = new Map<string, Loaded>();
let loading: Promise<void> | null = null;
let loaded = false;

function loadAll(): Promise<void> {
  if (loading) return loading;
  const loader = new GLTFLoader();
  loader.setMeshoptDecoder(MeshoptDecoder);   // model karakter memakai kompresi meshopt
  const files = [...new Set(Object.values(CATALOG).flat().map((e) => e.file))];
  loading = Promise.all(files.map((file) => new Promise<void>((res, rej) => {
    loader.load(staticFile(`models/${file}`), (g) => {
      g.scene.traverse((o) => {
        const m = o as THREE.Mesh;
        if (m.isMesh) {
          m.castShadow = true;
          m.receiveShadow = true;
        }
      });
      g.scene.updateMatrixWorld(true);
      cache.set(file, { scene: g.scene, box: new THREE.Box3().setFromObject(g.scene) });
      res();
    }, undefined, (e) => rej(new Error(`Model ${file} gagal dimuat: ${String((e as Error)?.message ?? e)}`)));
  }))).then(() => {
    loaded = true;
  });
  return loading;
}

/** Tahan render sampai semua model siap (dipasang sekali di komposisi utama). */
export const ModelsGate: React.FC<{ children: React.ReactNode }> = ({ children }) => {
  const [handle] = useState(() => delayRender("Memuat model 3D", { timeoutInMilliseconds: 60000 }));
  const [ready, setReady] = useState(loaded);
  useEffect(() => {
    loadAll().then(() => {
      setReady(true);
      continueRender(handle);
    }).catch((e) => cancelRender(e));
  }, [handle]);
  return ready ? <>{children}</> : null;
};

export const hasModel = (kind: string) => !!CATALOG[kind]?.length;

/** Satu model dari katalog; seed memilih variasi. */
export const Model: React.FC<{ kind: string; seed?: number; scale?: number }> = ({ kind, seed = 1, scale = 1 }) => {
  const list = CATALOG[kind];
  const e = list[Math.abs(Math.floor(seed)) % list.length];
  const obj = useMemo(() => {
    const src = cache.get(e.file);
    if (!src) return null;
    const c = skClone(src.scene);
    const size = src.box.getSize(new THREE.Vector3());
    const ctr = src.box.getCenter(new THREE.Vector3());
    const dim = e.fit === "h" ? size.y : Math.max(size.x, size.z);
    const k = dim > 0 ? e.size / dim : 1;
    const g = new THREE.Group();
    c.position.set(-ctr.x, -src.box.min.y, -ctr.z);
    g.add(c);
    g.scale.setScalar(k);
    return g;
  }, [e]);
  if (!obj) return null;
  return (
    <group rotation={[0, e.rot ?? 0, 0]} scale={scale}>
      <primitive object={obj} />
    </group>
  );
};
