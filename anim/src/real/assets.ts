// Aset adegan realistis (Poly Haven CC0, Quaternius CC0; lihat public/real/CREDITS.txt).
// Semua dimuat sekali di awal render; komponen memakai salinan (clone).
import * as THREE from "three";
import { GLTFLoader, GLTF } from "three/examples/jsm/loaders/GLTFLoader.js";
import { RGBELoader } from "three/examples/jsm/loaders/RGBELoader.js";
import { MeshoptDecoder } from "three/examples/jsm/libs/meshopt_decoder.module.js";
import { staticFile } from "remotion";

export const PROPS = [
  "concrete_road_barrier", "cement_bag", "rusted_spade_01", "portable_generator", "flood_lights",
  "island_tree_01", "island_tree_02", "island_tree_03", "shrub_02", "wooden_crate_01", "barrel_03",
  "sand_rocks_small_01", "ocean_buoy", "sledgehammer_01", "metal_jerrycan",
] as const;
export type PropName = (typeof PROPS)[number];

const TEX = ["coast_sand_01_diff", "coast_sand_01_nor", "coast_sand_01_rough", "brown_mud_02_diff", "brown_mud_02_nor", "brown_mud_02_rough"] as const;
export type TexName = (typeof TEX)[number] | "waternormals";

export const A: {
  props: Map<string, THREE.Object3D>;
  /** kotak batas tiap properti (satuan meter, ukuran asli) */
  box: Map<string, THREE.Box3>;
  tex: Map<string, THREE.Texture>;
  hdr: THREE.DataTexture | null;
  char: GLTF | null;
} = { props: new Map(), box: new Map(), tex: new Map(), hdr: null, char: null };

let loading: Promise<void> | null = null;
export let realLoaded = false;

function shadowAll(o: THREE.Object3D) {
  o.traverse((c) => {
    const m = c as THREE.Mesh;
    if (m.isMesh) {
      m.castShadow = true;
      m.receiveShadow = true;
    }
  });
}

export function loadReal(): Promise<void> {
  if (loading) return loading;
  const gl = new GLTFLoader();
  gl.setMeshoptDecoder(MeshoptDecoder);
  const tl = new THREE.TextureLoader();
  const glb = (url: string) => new Promise<GLTF>((res, rej) => gl.load(url, res, undefined, (e) => rej(new Error(`Aset ${url} gagal dimuat: ${String((e as Error)?.message ?? e)}`))));
  const tex = (url: string) => new Promise<THREE.Texture>((res, rej) => tl.load(url, res, undefined, () => rej(new Error(`Tekstur ${url} gagal dimuat`))));
  const jobs: Promise<unknown>[] = [];
  for (const p of PROPS) {
    jobs.push(glb(staticFile(`real/models/${p}.glb`)).then((g) => {
      shadowAll(g.scene);
      g.scene.updateMatrixWorld(true);
      A.props.set(p, g.scene);
      A.box.set(p, new THREE.Box3().setFromObject(g.scene));
    }));
  }
  for (const t of TEX) {
    jobs.push(tex(staticFile(`real/tex/${t}.jpg`)).then((x) => {
      x.wrapS = x.wrapT = THREE.RepeatWrapping;
      x.anisotropy = 8;
      if (t.endsWith("_diff")) x.colorSpace = THREE.SRGBColorSpace;
      A.tex.set(t, x);
    }));
  }
  jobs.push(tex(staticFile("real/water/waternormals.jpg")).then((x) => {
    x.wrapS = x.wrapT = THREE.RepeatWrapping;
    A.tex.set("waternormals", x);
  }));
  jobs.push(new Promise<void>((res, rej) => new RGBELoader().load(staticFile("real/hdri/sky_1k.hdr"), (t) => {
    t.mapping = THREE.EquirectangularReflectionMapping;
    A.hdr = t;
    res();
  }, undefined, () => rej(new Error("HDRI gagal dimuat")))));
  jobs.push(glb(staticFile("real/chars/mannequin.glb")).then((g) => {
    A.char = g;
  }));
  loading = Promise.all(jobs).then(() => {
    realLoaded = true;
  });
  return loading;
}
