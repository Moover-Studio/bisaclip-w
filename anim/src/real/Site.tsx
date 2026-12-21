// Lingkungan realistis: langit fisik (Sky), cahaya lingkungan HDRI (PMREM), matahari sore + bayangan lembut,
// tanah pasir/lumpur PBR dengan pantai melandai, laut (Water: pantulan + ombak normal map), buih di garis pantai,
// properti Poly Haven (ukuran asli, satuan meter) dan pohon kelapa yang bergoyang pelan.
import React, { useLayoutEffect, useMemo } from "react";
import * as THREE from "three";
import { useThree } from "@react-three/fiber";
import { Sky } from "three/examples/jsm/objects/Sky.js";
import { Water } from "three/examples/jsm/objects/Water.js";
import { A } from "./assets";

export const SUN_DIR = new THREE.Vector3(-0.85, 0.3, -0.22).normalize();
export const WATER_Y = -0.38;
export const FOG = "#b9b3ad";

// garis pantai (z) sebagai fungsi x
export const shoreZ = (x: number) => -9 + 2.2 * Math.sin(x * 0.045) + 1.1 * Math.sin(x * 0.13 + 1.3);

function hash(x: number, z: number) {
  const s = Math.sin(x * 127.1 + z * 311.7) * 43758.5453;
  return s - Math.floor(s);
}
function noise(x: number, z: number) {
  const xi = Math.floor(x), zi = Math.floor(z);
  const xf = x - xi, zf = z - zi;
  const u = xf * xf * (3 - 2 * xf), v = zf * zf * (3 - 2 * zf);
  const a = hash(xi, zi), b = hash(xi + 1, zi), c = hash(xi, zi + 1), d = hash(xi + 1, zi + 1);
  return a + (b - a) * u + (c - a) * v + (a - b - c + d) * u * v;
}
const fbm = (x: number, z: number) => noise(x, z) * 0.5 + noise(x * 2.1, z * 2.1) * 0.25 + noise(x * 4.3, z * 4.3) * 0.125;

export function groundY(x: number, z: number) {
  const s = shoreZ(x);
  const dz = z - s; // >0 = darat
  let h: number;
  if (dz > 2) h = 0.02 + (dz > 30 ? Math.min(3.5, (dz - 30) * 0.12) * fbm(x * 0.05, z * 0.05) * 2 : 0);
  else if (dz > -14) {
    const k = (2 - dz) / 16;
    h = 0.02 - 1.4 * (k * k * (3 - 2 * k));
  } else h = -1.38 - Math.min(4, (-14 - dz) * 0.08);
  return h + (fbm(x * 0.35, z * 0.35) - 0.45) * 0.09;
}

const Environment: React.FC = () => {
  const { gl, scene } = useThree();
  useLayoutEffect(() => {
    if (!A.hdr) return;
    const pm = new THREE.PMREMGenerator(gl);
    const env = pm.fromEquirectangular(A.hdr).texture;
    scene.environment = env;
    scene.environmentIntensity = 0.55;
    scene.fog = new THREE.FogExp2(new THREE.Color(FOG), 0.0045);
    pm.dispose();
    return () => {
      scene.environment = null;
      scene.fog = null;
    };
  }, [gl, scene]);
  const sky = useMemo(() => {
    const s = new Sky();
    s.scale.setScalar(4000);
    const u = s.material.uniforms;
    u.turbidity.value = 6;
    u.rayleigh.value = 1.6;
    u.mieCoefficient.value = 0.006;
    u.mieDirectionalG.value = 0.86;
    u.sunPosition.value.copy(SUN_DIR).multiplyScalar(1000);
    // langit fisik terlalu terang untuk tone mapping filmis -> redam
    s.material.onBeforeCompile = (sh) => {
      sh.fragmentShader = sh.fragmentShader.replace("gl_FragColor = vec4( retColor, 1.0 );", "gl_FragColor = vec4( retColor * 0.32, 1.0 );");
    };
    return s;
  }, []);
  return <primitive object={sky} />;
};

const Sun: React.FC<{ focus: [number, number, number] }> = ({ focus }) => {
  const light = useMemo(() => {
    const l = new THREE.DirectionalLight("#ffd6a8", 3.4);
    l.castShadow = true;
    l.shadow.mapSize.set(4096, 4096);
    const c = l.shadow.camera;
    c.left = -22; c.right = 22; c.top = 22; c.bottom = -22; c.near = 1; c.far = 160;
    l.shadow.bias = -0.0002;
    l.shadow.normalBias = 0.025;
    l.shadow.radius = 3;
    return l;
  }, []);
  const [fx, fy, fz] = focus;
  light.position.set(fx + SUN_DIR.x * 70, fy + SUN_DIR.y * 70, fz + SUN_DIR.z * 70);
  light.target.position.set(fx, fy, fz);
  light.target.updateMatrixWorld();
  return (
    <>
      <primitive object={light} />
      <primitive object={light.target} />
      <hemisphereLight args={["#bcd3ff", "#8a6a4a", 0.35]} />
    </>
  );
};

// Area kerja berlumpur (mask) di tengah lokasi, tepi tidak rata + bekas ban
function mudMask(): THREE.CanvasTexture {
  const cv = document.createElement("canvas");
  cv.width = cv.height = 512;
  const g = cv.getContext("2d")!;
  g.fillStyle = "#000";
  g.fillRect(0, 0, 512, 512);
  g.filter = "blur(10px)";
  g.fillStyle = "#fff";
  g.beginPath();
  // area 40x40 m -> 512 px (12.8 px/m); pusat di (0,0)
  const pts = 48;
  for (let i = 0; i <= pts; i++) {
    const a = (i / pts) * Math.PI * 2;
    const rx = 10.5 * 12.8 * (0.86 + 0.14 * hash(i, 3));
    const rz = 7.5 * 12.8 * (0.86 + 0.14 * hash(i, 7));
    const x = 256 + Math.cos(a) * rx;
    const y = 256 + 1.5 * 12.8 + Math.sin(a) * rz;
    if (i === 0) g.moveTo(x, y);
    else g.lineTo(x, y);
  }
  g.fill();
  g.filter = "blur(3px)";
  g.strokeStyle = "rgba(255,255,255,0.9)";
  g.lineWidth = 7;
  for (const off of [-9, 9]) {
    g.beginPath();
    g.moveTo(80, 330 + off);
    g.bezierCurveTo(200, 300 + off, 300, 360 + off, 470, 250 + off);
    g.stroke();
  }
  const t = new THREE.CanvasTexture(cv);
  t.colorSpace = THREE.NoColorSpace;
  return t;
}

const Ground: React.FC = () => {
  const mesh = useMemo(() => {
    const size = 700, seg = 350;
    const geo = new THREE.PlaneGeometry(size, size, seg, seg);
    geo.rotateX(-Math.PI / 2);
    const pos = geo.getAttribute("position");
    const col = new Float32Array(pos.count * 3);
    for (let i = 0; i < pos.count; i++) {
      const x = pos.getX(i), z = pos.getZ(i);
      const y = groundY(x, z);
      pos.setY(i, y);
      // pasir basah di dekat air lebih gelap
      const wet = THREE.MathUtils.clamp((y - WATER_Y) / 0.35, 0, 1);
      const k = 0.55 + 0.45 * wet;
      const v = 0.92 + 0.16 * fbm(x * 0.08 + 9, z * 0.08);
      col[i * 3] = k * v;
      col[i * 3 + 1] = k * v * (0.97 + 0.03 * wet);
      col[i * 3 + 2] = k * v * (0.93 + 0.07 * wet);
    }
    geo.setAttribute("color", new THREE.BufferAttribute(col, 3));
    geo.computeVertexNormals();
    const rep = size / 3.2;
    const sd = A.tex.get("coast_sand_01_diff")!.clone();
    const sn = A.tex.get("coast_sand_01_nor")!.clone();
    const sr = A.tex.get("coast_sand_01_rough")!.clone();
    for (const t of [sd, sn, sr]) {
      t.repeat.set(rep, rep);
      t.needsUpdate = true;
    }
    const mat = new THREE.MeshStandardMaterial({ map: sd, normalMap: sn, roughnessMap: sr, roughness: 1, vertexColors: true, normalScale: new THREE.Vector2(1.2, 1.2) });
    const mud = A.tex.get("brown_mud_02_diff")!;
    const mudN = A.tex.get("brown_mud_02_nor")!;
    const mask = mudMask();
    mat.onBeforeCompile = (sh) => {
      sh.uniforms.mudMap = { value: mud };
      sh.uniforms.mudNor = { value: mudN };
      sh.uniforms.mask = { value: mask };
      sh.vertexShader = sh.vertexShader
        .replace("#include <common>", "#include <common>\nvarying vec2 vWXZ;")
        .replace("#include <begin_vertex>", "#include <begin_vertex>\nvWXZ = position.xz;");
      sh.fragmentShader = sh.fragmentShader
        .replace("#include <common>", "#include <common>\nvarying vec2 vWXZ;\nuniform sampler2D mudMap;\nuniform sampler2D mudNor;\nuniform sampler2D mask;\nfloat mudK;")
        .replace("#include <map_fragment>", `#include <map_fragment>
          vec2 mUv = (vWXZ + 20.0) / 40.0;
          mudK = (mUv.x > 0.0 && mUv.x < 1.0 && mUv.y > 0.0 && mUv.y < 1.0) ? texture2D(mask, mUv).r : 0.0;
          vec4 mudC = texture2D(mudMap, vWXZ / 2.6);
          diffuseColor.rgb = mix(diffuseColor.rgb, mudC.rgb * 0.95, mudK);`)
        .replace("#include <roughnessmap_fragment>", "#include <roughnessmap_fragment>\nroughnessFactor = mix(roughnessFactor, 0.78, mudK);")
        .replace("#include <normal_fragment_maps>", `#include <normal_fragment_maps>
          if (mudK > 0.01) {
            vec3 mn = texture2D(mudNor, vWXZ / 2.6).xyz * 2.0 - 1.0;
            mn.xy *= 1.4;
            normal = normalize(mix(normal, normalize(tbn * mn), mudK));
          }`);
    };
    const m = new THREE.Mesh(geo, mat);
    m.receiveShadow = true;
    return m;
  }, []);
  return <primitive object={mesh} />;
};

const Sea: React.FC<{ t: number }> = ({ t }) => {
  const water = useMemo(() => {
    const w = new Water(new THREE.PlaneGeometry(3000, 3000), {
      textureWidth: 1024, textureHeight: 1024,
      waterNormals: A.tex.get("waternormals")!,
      sunDirection: SUN_DIR.clone(),
      sunColor: 0xffe0b8,
      waterColor: 0x0c3f4c,
      distortionScale: 2.2,
      fog: true,
    });
    w.rotation.x = -Math.PI / 2;
    w.position.y = WATER_Y;
    (w.material as THREE.ShaderMaterial).uniforms.size.value = 2.2;
    return w;
  }, []);
  (water.material as THREE.ShaderMaterial).uniforms.time.value = t * 0.55;
  return <primitive object={water} />;
};

// Pita buih yang menyapu pantai (maju-mundur), mengikuti garis pantai
const Foam: React.FC<{ t: number }> = ({ t }) => {
  const { mesh, mat } = useMemo(() => {
    const cv = document.createElement("canvas");
    cv.width = 1024; cv.height = 64;
    const g = cv.getContext("2d")!;
    g.clearRect(0, 0, 1024, 64);
    let seed = 7;
    const rnd = () => ((seed = (seed * 16807) % 2147483647) / 2147483647);
    for (let i = 0; i < 2600; i++) {
      const x = rnd() * 1024, y = 8 + rnd() * 48;
      const a = 0.25 + 0.6 * rnd() * (1 - Math.abs(y - 26) / 30);
      g.fillStyle = `rgba(255,255,255,${a.toFixed(2)})`;
      g.beginPath();
      g.arc(x, y, 0.6 + rnd() * 2.2, 0, Math.PI * 2);
      g.fill();
    }
    const tex = new THREE.CanvasTexture(cv);
    tex.wrapS = THREE.RepeatWrapping;
    tex.repeat.set(14, 1);
    const xs: number[] = [];
    for (let x = -160; x <= 160; x += 2) xs.push(x);
    const geo = new THREE.BufferGeometry();
    const v: number[] = [], uv: number[] = [], idx: number[] = [];
    xs.forEach((x, i) => {
      const z = shoreZ(x);
      // lebar 2.4 m ke arah laut dari garis air
      v.push(x, 0, z - 1.0, x, 0, z - 3.4);
      uv.push(i / (xs.length - 1), 0, i / (xs.length - 1), 1);
      if (i > 0) {
        const a = (i - 1) * 2;
        idx.push(a, a + 1, a + 2, a + 1, a + 3, a + 2);
      }
    });
    geo.setAttribute("position", new THREE.Float32BufferAttribute(v, 3));
    geo.setAttribute("uv", new THREE.Float32BufferAttribute(uv, 2));
    geo.setIndex(idx);
    const m = new THREE.MeshStandardMaterial({ map: tex, transparent: true, depthWrite: false, roughness: 0.6, color: "#fffaf0" });
    const me = new THREE.Mesh(geo, m);
    me.renderOrder = 2;
    return { mesh: me, mat: m };
  }, []);
  const ph = (t % 6) / 6; // satu sapuan ombak tiap 6 detik
  const reach = Math.sin(ph * Math.PI); // 0 -> 1 -> 0
  mesh.position.set(0, WATER_Y + 0.015, 0.8 + reach * 1.4);
  mat.opacity = 0.35 + 0.45 * (1 - ph);
  (mat.map as THREE.Texture).offset.x = t * 0.004;
  return <primitive object={mesh} />;
};

/**
 * Salinan properti Poly Haven (ukuran asli, meter). Alas model diletakkan tepat di permukaan tanah
 * (banyak model titik asalnya di tengah). lie = rebahkan di tanah (alat panjang), y = tinggi tambahan (tumpukan).
 */
export const Prop: React.FC<{ name: string; pos: [number, number, number]; rot?: number; scale?: number; lie?: boolean; y?: number }> = ({ name, pos, rot = 0, scale = 1, lie, y = 0 }) => {
  const obj = useMemo(() => A.props.get(name)?.clone(true) ?? null, [name]);
  const box = A.box.get(name);
  if (!obj || !box) return null;
  const g = groundY(pos[0], pos[2]);
  if (lie) {
    // rebah: sumbu panjang (y model) jadi horizontal; ketebalan (z model) jadi tinggi
    const th = (box.max.z - box.min.z) * scale;
    const mid = (box.max.y + box.min.y) / 2;
    return (
      <group position={[pos[0], g + y + th / 2, pos[2]]} rotation={[0, rot, 0]}>
        <primitive object={obj} rotation={[-Math.PI / 2, 0, 0]} position={[0, 0, mid * scale]} scale={scale} />
      </group>
    );
  }
  return <primitive object={obj} position={[pos[0], g + y - box.min.y * scale, pos[2]]} rotation={[0, rot, 0]} scale={scale} />;
};

const Palm: React.FC<{ v: number; pos: [number, number]; s: number; rot: number; t: number }> = ({ v, pos, s, rot, t }) => {
  const sway = Math.sin(t * 0.7 + pos[0] * 0.3) * 0.012 + Math.sin(t * 1.9 + pos[1]) * 0.004;
  return (
    <group position={[pos[0], groundY(pos[0], pos[1]) - 0.05, pos[1]]} rotation={[sway, rot, sway * 0.6]}>
      <primitive object={useMemo(() => A.props.get(`island_tree_0${v}`)!.clone(true), [v])} scale={s} />
    </group>
  );
};

export const Site: React.FC<{ t: number; focus: [number, number, number]; gen?: [number, number]; genRot?: number }> = ({ t, focus, gen = [3.2, 1.6], genRot = -0.4 }) => {
  const bob = Math.sin(t * 1.3) * 0.08;
  // pohon pantai (tinggi asli 2.6–5 m), ditempatkan di luar area kerja
  const palms: [number, [number, number], number, number][] = [
    [1, [-15, -5.0], 1.25, 0.3], [2, [-19, -1.5], 1.3, 2.1], [3, [-13, 9], 1.2, 1.2], [1, [14.5, -5.5], 1.3, 4.0],
    [3, [18.5, -1.5], 1.2, 0.7], [2, [12.5, 10.5], 1.25, 3.1], [1, [-26, 6], 1.4, 5.2], [3, [27, 4], 1.3, 2.6],
    [2, [-34, 16], 1.5, 0.2], [1, [36, 18], 1.4, 1.7], [3, [-8, 23], 1.2, 4.4], [2, [7, 25], 1.3, 0.9],
  ];
  const shrubs: [number, number][] = [[-11, 3], [-13.5, 6], [11, 4.5], [14, 1], [-17, 10], [16, 9], [-6, 14], [5, 14.5], [-22, 1], [21, 2]];
  const rocks: [number, number, number][] = [[-9, -9.8, 0.4], [-3.5, -10.4, 2.2], [6, -9.3, 1.1], [11, -8.8, 3.3]];
  // barrier beton (panjang 1.55 m) disambung ujung-ke-ujung membentuk pagar di sisi laut
  const barriers = Array.from({ length: 11 }, (_, i) => -8 + i * 1.58);
  return (
    <>
      <Environment />
      <Sun focus={focus} />
      <Ground />
      <Sea t={t} />
      <Foam t={t} />
      {palms.map(([v, p, sc, r], i) => <Palm key={i} v={v} pos={p} s={sc} rot={r} t={t} />)}
      {shrubs.map(([x, z], i) => <Prop key={i} name="shrub_02" pos={[x, 0, z]} rot={i * 1.7} scale={0.45 + (i % 3) * 0.12} />)}
      {rocks.map(([x, z, r], i) => <Prop key={i} name="sand_rocks_small_01" pos={[x, 0, z]} rot={r} scale={0.9} />)}
      {barriers.map((x, i) => <Prop key={i} name="concrete_road_barrier" pos={[x, 0, -5.2 + Math.sin(i * 0.7) * 0.06]} rot={Math.sin(i * 2) * 0.03} />)}
      <Prop name="portable_generator" pos={[gen[0], 0, gen[1]]} rot={genRot} />
      <Prop name="metal_jerrycan" pos={[3.95, 0, 2.15]} rot={0.6} />
      {/* satu set lampu sorot (4.6 m) di tepi area kerja */}
      <Prop name="flood_lights" pos={[-7.5, 0, -2.4]} rot={0.5} />
      {/* tumpukan karung semen (0.46 x 0.18 x 0.70 m): 3 + 2 + 1 */}
      {[[0, 0], [0.48, 0], [0.96, 0], [0.24, 1], [0.72, 1], [0.48, 2]].map(([dx, row], i) => (
        <Prop key={i} name="cement_bag" pos={[-3.9 + dx, 0, 2.5]} y={row * 0.17} rot={0.03 * ((i % 3) - 1)} />
      ))}
      {/* peti kayu (0.83 x 0.35 x 0.41 m) bertumpuk */}
      <Prop name="wooden_crate_01" pos={[5.6, 0, 3.2]} rot={0.3} />
      <Prop name="wooden_crate_01" pos={[5.75, 0, 3.65]} rot={0.25} />
      <Prop name="wooden_crate_01" pos={[5.65, 0, 3.4]} y={0.35} rot={0.32} />
      <Prop name="barrel_03" pos={[-5.4, 0, 4.2]} />
      <Prop name="barrel_03" pos={[-4.7, 0, 4.55]} rot={1} />
      <Prop name="rusted_spade_01" pos={[4.9, 0, 2.6]} rot={1.2} lie />
      <Prop name="sledgehammer_01" pos={[-0.3, 0, 3.1]} rot={0.5} lie />
      {/* pelampung: titik asal model = garis air */}
      <primitive object={useMemo(() => A.props.get("ocean_buoy")!.clone(true), [])} position={[5, WATER_Y + bob, -34]} rotation={[bob * 0.3, 0, 0]} />
      <primitive object={useMemo(() => A.props.get("ocean_buoy")!.clone(true), [])} position={[-18, WATER_Y - bob, -52]} rotation={[-bob * 0.3, 0, 0]} />
    </>
  );
};
