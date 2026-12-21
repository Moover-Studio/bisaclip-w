// Objek 3D low-poly dari bentuk dasar (tanpa model eksternal). Satuan: 1 = ±1 meter "dunia mainan".
// Semua animasi berasal dari prop `f` (frame) — dilarang useFrame() supaya render tidak berkedip.
import React from "react";
import { ObjKind } from "../types";
import { Model, hasModel } from "./models";

type P = { f: number; seed?: number };
const M: React.FC<{ c: string; r?: number; m?: number; o?: number; e?: string }> = ({ c, r = 0.75, m = 0, o, e }) => (
  <meshStandardMaterial color={c} roughness={r} metalness={m} transparent={o !== undefined} opacity={o ?? 1} emissive={e ?? "#000"} emissiveIntensity={e ? 0.6 : 0} />
);
const rnd = (n: number) => {
  const x = Math.sin(n * 127.1 + 311.7) * 43758.5453;
  return x - Math.floor(x);
};

export const Building: React.FC<P & { h?: number; c?: string; night?: boolean }> = ({ seed = 1, h, c, night }) => {
  const H = h ?? 1.2 + rnd(seed) * 2.6;
  const col = c ?? ["#7f8fa6", "#8e9bb3", "#6d7f99", "#a3b1c6"][Math.floor(rnd(seed + 3) * 4)];
  const rows = Math.max(2, Math.floor(H / 0.32));
  return (
    <group>
      <mesh position={[0, H / 2, 0]} castShadow receiveShadow>
        <boxGeometry args={[0.7, H, 0.7]} />
        <M c={col} />
      </mesh>
      {Array.from({ length: rows }).map((_, i) => (
        <mesh key={i} position={[0, 0.22 + i * 0.32, 0.352]}>
          <planeGeometry args={[0.52, 0.12]} />
          <M c={night && rnd(seed * 7 + i) > 0.35 ? "#ffe08a" : "#cfe3f5"} e={night && rnd(seed * 7 + i) > 0.35 ? "#ffcc55" : undefined} />
        </mesh>
      ))}
      <mesh position={[0, H + 0.04, 0]}>
        <boxGeometry args={[0.74, 0.08, 0.74]} />
        <M c="#58667c" />
      </mesh>
    </group>
  );
};

export const House: React.FC<P> = ({ seed = 1 }) => {
  const wall = ["#f2e2c4", "#e9d3b0", "#f5efe4", "#dfe8ef"][Math.floor(rnd(seed) * 4)];
  const roof = ["#c0533c", "#a8442f", "#3f5b7a", "#7a4f3a"][Math.floor(rnd(seed + 2) * 4)];
  return (
    <group>
      <mesh position={[0, 0.3, 0]} castShadow>
        <boxGeometry args={[0.8, 0.6, 0.7]} />
        <M c={wall} />
      </mesh>
      <mesh position={[0, 0.78, 0]} rotation={[0, Math.PI / 4, 0]} castShadow>
        <coneGeometry args={[0.66, 0.42, 4]} />
        <M c={roof} />
      </mesh>
      <mesh position={[0, 0.2, 0.352]}>
        <planeGeometry args={[0.18, 0.32]} />
        <M c="#6b4b34" />
      </mesh>
    </group>
  );
};

export const Tree: React.FC<P> = ({ seed = 1 }) => {
  const s = 0.8 + rnd(seed) * 0.5;
  return (
    <group scale={s}>
      <mesh position={[0, 0.25, 0]}>
        <cylinderGeometry args={[0.06, 0.08, 0.5, 6]} />
        <M c="#7a5133" />
      </mesh>
      <mesh position={[0, 0.72, 0]} castShadow>
        <icosahedronGeometry args={[0.36, 0]} />
        <M c={["#3f9b4f", "#4caf5d", "#2f8a45"][Math.floor(rnd(seed + 1) * 3)]} r={0.9} />
      </mesh>
    </group>
  );
};

export const Person: React.FC<P> = ({ seed = 1 }) => (
  <group scale={0.55}>
    <mesh position={[0, 0.45, 0]}>
      <capsuleGeometry args={[0.16, 0.42, 4, 8]} />
      <M c={["#e8833a", "#3a7be8", "#e84a5f", "#2bb3a3"][Math.floor(rnd(seed) * 4)]} />
    </mesh>
    <mesh position={[0, 0.98, 0]}>
      <sphereGeometry args={[0.15, 12, 10]} />
      <M c="#f1c7a3" />
    </mesh>
  </group>
);

export const Ship: React.FC<P> = ({ f }) => {
  const bob = Math.sin(f / 18) * 0.04;
  return (
    <group position={[0, bob, 0]}>
      <mesh position={[0, 0.18, 0]} castShadow>
        <boxGeometry args={[2.6, 0.5, 0.9]} />
        <M c="#3b4a63" />
      </mesh>
      <mesh position={[0, 0.02, 0]}>
        <boxGeometry args={[2.62, 0.18, 0.92]} />
        <M c="#c0392b" />
      </mesh>
      <mesh position={[-0.1, 0.46, 0]}>
        <boxGeometry args={[1.4, 0.08, 0.7]} />
        <M c="#d9b26f" />
      </mesh>
      <mesh position={[0.85, 0.82, 0]} castShadow>
        <boxGeometry args={[0.6, 0.62, 0.72]} />
        <M c="#f4f6f9" />
      </mesh>
      <mesh position={[0.85, 1.05, 0.37]}>
        <planeGeometry args={[0.5, 0.12]} />
        <M c="#2b3a52" />
      </mesh>
      <mesh position={[0.98, 1.32, 0]}>
        <cylinderGeometry args={[0.07, 0.07, 0.4, 8]} />
        <M c="#e8a33d" />
      </mesh>
    </group>
  );
};

export const Boat: React.FC<P> = ({ f, seed = 1 }) => (
  <group position={[0, Math.sin(f / 15 + seed) * 0.04, 0]} scale={0.5}>
    <mesh position={[0, 0.15, 0]}>
      <boxGeometry args={[1.4, 0.3, 0.6]} />
      <M c="#f0f0f0" />
    </mesh>
    <mesh position={[0, 0.02, 0]}>
      <boxGeometry args={[1.42, 0.1, 0.62]} />
      <M c="#2d6cdf" />
    </mesh>
    <mesh position={[-0.2, 0.55, 0]}>
      <boxGeometry args={[0.5, 0.4, 0.5]} />
      <M c="#dde6ef" />
    </mesh>
  </group>
);

export const Crane: React.FC<P> = ({ f }) => (
  <group>
    <mesh position={[0, 1.4, 0]}>
      <boxGeometry args={[0.16, 2.8, 0.16]} />
      <M c="#f2b632" />
    </mesh>
    <group position={[0, 2.8, 0]} rotation={[0, Math.sin(f / 60) * 0.5, 0]}>
      <mesh position={[0.55, 0, 0]}>
        <boxGeometry args={[1.9, 0.12, 0.12]} />
        <M c="#f2b632" />
      </mesh>
      <mesh position={[1.3, -0.5, 0]}>
        <cylinderGeometry args={[0.01, 0.01, 1, 4]} />
        <M c="#333" />
      </mesh>
      <mesh position={[1.3, -1.02, 0]}>
        <boxGeometry args={[0.22, 0.14, 0.22]} />
        <M c="#555" />
      </mesh>
    </group>
    <mesh position={[0, 0.08, 0]}>
      <boxGeometry args={[0.6, 0.16, 0.6]} />
      <M c="#555" />
    </mesh>
  </group>
);

export const Truck: React.FC<P> = ({ seed = 1 }) => (
  <group scale={0.6}>
    <mesh position={[0, 0.35, 0]} castShadow>
      <boxGeometry args={[1.1, 0.42, 0.5]} />
      <M c={["#e8833a", "#d9534f", "#f2b632"][Math.floor(rnd(seed) * 3)]} />
    </mesh>
    <mesh position={[0.68, 0.38, 0]}>
      <boxGeometry args={[0.34, 0.5, 0.5]} />
      <M c="#eeeeee" />
    </mesh>
    {[-0.35, 0.35, 0.7].map((x, i) => (
      <mesh key={i} position={[x, 0.1, 0]} rotation={[Math.PI / 2, 0, 0]}>
        <cylinderGeometry args={[0.12, 0.12, 0.56, 10]} />
        <M c="#222" />
      </mesh>
    ))}
  </group>
);

export const Car: React.FC<P> = ({ seed = 1 }) => (
  <group scale={0.5}>
    <mesh position={[0, 0.25, 0]}>
      <boxGeometry args={[1, 0.3, 0.5]} />
      <M c={["#d9534f", "#3a7be8", "#f4f4f4", "#2bb3a3"][Math.floor(rnd(seed) * 4)]} m={0.2} />
    </mesh>
    <mesh position={[-0.05, 0.48, 0]}>
      <boxGeometry args={[0.55, 0.22, 0.46]} />
      <M c="#bcd6ee" />
    </mesh>
    {[-0.32, 0.32].map((x, i) => (
      <mesh key={i} position={[x, 0.1, 0]} rotation={[Math.PI / 2, 0, 0]}>
        <cylinderGeometry args={[0.11, 0.11, 0.54, 10]} />
        <M c="#222" />
      </mesh>
    ))}
  </group>
);

export const Factory: React.FC<P> = ({ f }) => (
  <group>
    <mesh position={[0, 0.5, 0]} castShadow>
      <boxGeometry args={[1.6, 1, 0.9]} />
      <M c="#9aa5b5" />
    </mesh>
    {[-0.4, 0.1].map((x, i) => (
      <mesh key={i} position={[x, 1.2, 0]} rotation={[0, 0, 0]}>
        <cylinderGeometry args={[0.12, 0.15, 1.2, 10]} />
        <M c="#c46b4f" />
      </mesh>
    ))}
    {[0, 1, 2].map((i) => {
      const p = ((f / 50 + i / 3) % 1);
      return (
        <mesh key={i} position={[-0.4 + p * 0.3, 1.9 + p * 1.2, 0]} scale={0.2 + p * 0.5}>
          <sphereGeometry args={[0.4, 8, 6]} />
          <M c="#dfe3ea" o={0.7 * (1 - p)} />
        </mesh>
      );
    })}
  </group>
);

export const Tower: React.FC<P> = () => (
  <group>
    <mesh position={[0, 1.6, 0]}>
      <cylinderGeometry args={[0.12, 0.4, 3.2, 4]} />
      <M c="#c9ced8" m={0.3} />
    </mesh>
    <mesh position={[0, 3.3, 0]}>
      <sphereGeometry args={[0.12, 8, 8]} />
      <M c="#ff5a4e" e="#ff3b30" />
    </mesh>
  </group>
);

export const Drill: React.FC<P & { depth?: number }> = ({ f, depth = 4 }) => (
  <group>
    <mesh position={[0, 0.15, 0]}>
      <boxGeometry args={[1.2, 0.3, 1]} />
      <M c="#f2b632" />
    </mesh>
    <mesh position={[0, 1.4, 0]}>
      <boxGeometry args={[0.12, 2.3, 0.12]} />
      <M c="#4c5566" />
    </mesh>
    <mesh position={[0.3, 0.6, 0]}>
      <boxGeometry args={[0.5, 0.6, 0.6]} />
      <M c="#eef1f5" />
    </mesh>
    <mesh position={[0, -depth / 2, 0]}>
      <cylinderGeometry args={[0.035, 0.035, depth, 6]} />
      <M c="#ffd95a" e="#ffb300" />
    </mesh>
    <mesh position={[0, -depth, 0]} rotation={[0, f / 4, 0]}>
      <coneGeometry args={[0.1, 0.25, 6]} />
      <M c="#ffd95a" />
    </mesh>
  </group>
);

export const Coin: React.FC<P> = ({ f, seed = 1 }) => (
  <mesh position={[0, 0.5, 0]} rotation={[Math.PI / 2, 0, f / 20 + seed]}>
    <cylinderGeometry args={[0.42, 0.42, 0.1, 24]} />
    <M c="#f5c542" m={0.7} r={0.3} />
  </mesh>
);

export const Phone: React.FC<P> = ({ f }) => (
  <group position={[0, 0.9, 0]} rotation={[0, Math.sin(f / 40) * 0.4, 0]}>
    <mesh>
      <boxGeometry args={[0.9, 1.7, 0.09]} />
      <M c="#20242c" m={0.4} r={0.3} />
    </mesh>
    <mesh position={[0, 0, 0.05]}>
      <planeGeometry args={[0.8, 1.55]} />
      <M c="#3b82f6" e="#1d4ed8" />
    </mesh>
  </group>
);

export const Rocket: React.FC<P> = ({ f }) => (
  <group position={[0, 0.2 + Math.max(0, Math.sin(f / 30)) * 0.05, 0]}>
    <mesh position={[0, 1, 0]}>
      <cylinderGeometry args={[0.28, 0.28, 1.6, 16]} />
      <M c="#f2f4f8" />
    </mesh>
    <mesh position={[0, 2.05, 0]}>
      <coneGeometry args={[0.28, 0.55, 16]} />
      <M c="#e84a5f" />
    </mesh>
    {[0, 1, 2].map((i) => (
      <mesh key={i} position={[Math.sin((i * Math.PI * 2) / 3) * 0.3, 0.3, Math.cos((i * Math.PI * 2) / 3) * 0.3]} rotation={[0, (i * Math.PI * 2) / 3, 0]}>
        <boxGeometry args={[0.06, 0.45, 0.3]} />
        <M c="#e84a5f" />
      </mesh>
    ))}
  </group>
);

export const Rock: React.FC<P> = ({ seed = 1 }) => (
  <mesh position={[0, 0.18, 0]} rotation={[rnd(seed), rnd(seed + 1) * 3, 0]} scale={0.6 + rnd(seed + 2) * 0.5}>
    <dodecahedronGeometry args={[0.3, 0]} />
    <M c={["#5b5f66", "#6d7178", "#4d5157"][Math.floor(rnd(seed + 3) * 3)]} r={1} />
  </mesh>
);

/** Satu objek berdasarkan jenis (untuk adegan "object" & item dunia). */
export const Obj: React.FC<P & { kind: ObjKind; night?: boolean }> = ({ kind, f, seed, night }) => {
  // Model detail (Kenney) kalau ada; crane & bor tetap prosedural (punya animasi sendiri)
  if (kind !== "crane" && kind !== "drill" && hasModel(kind)) return <Model kind={kind} seed={seed} />;
  switch (kind) {
    case "building": return <Building f={f} seed={seed} night={night} />;
    case "house": return <House f={f} seed={seed} />;
    case "tree": return <Tree f={f} seed={seed} />;
    case "ship": return <Ship f={f} />;
    case "boat": return <Boat f={f} seed={seed} />;
    case "crane": return <Crane f={f} />;
    case "truck": return <Truck f={f} seed={seed} />;
    case "car": return <Car f={f} seed={seed} />;
    case "person": return <Person f={f} seed={seed} />;
    case "factory": return <Factory f={f} />;
    case "tower": return <Tower f={f} />;
    case "drill": return <Drill f={f} />;
    case "coin": return <Coin f={f} seed={seed} />;
    case "phone": return <Phone f={f} />;
    case "rocket": return <Rocket f={f} />;
    case "rock": return <Rock f={f} seed={seed} />;
    default: return <Building f={f} seed={seed} />;
  }
};

export const SINGLE_KINDS: ObjKind[] = ["building", "house", "tree", "ship", "boat", "crane", "truck", "car", "person", "factory", "tower", "drill", "coin", "phone", "rocket", "rock",
  "excavator", "container", "windmill", "solar", "tank", "chimney", "watertower", "cone", "buoy", "cargo", "worker"];
export { rnd };
