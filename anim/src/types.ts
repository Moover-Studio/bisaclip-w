// Data storyboard Clip animasi (dibuat narasi_lib.php / anim_lib.php → props JSON → dirender Remotion).
// Semua waktu dalam detik dari awal video.

export type ObjKind =
  | "building" | "house" | "tree" | "ship" | "crane" | "truck" | "person" | "factory" | "tower"
  | "drill" | "car" | "coin" | "phone" | "rocket" | "boat" | "rock"
  | "excavator" | "container" | "windmill" | "solar" | "tank" | "chimney" | "watertower" | "cone" | "buoy" | "cargo" | "worker"
  // khusus dunia diorama
  | "fill" | "rods" | "pile" | "wall" | "city" | "spray" | "bubbles" | "tunnel" | "shaft";

export type Layer = { name: string; color: string; depth: number };

export type World = {
  sky: "day" | "dusk" | "night";
  water: number;         // tinggi air di atas tanah (0 = darat)
  ground: string;        // warna permukaan tanah (kalau tanpa air)
  layers: Layer[];       // lapisan tanah dari atas ke bawah
};

export type Item = { kind: ObjKind; x: number; w?: number; count?: number; at: number; label?: string; layer?: number };

export type Focus = "wide" | "surface" | "under" | "close" | "top";

export type Shot = {
  s: number; e: number;
  scene: "world" | "object" | "number" | "timeline" | "bars" | "steps" | "title" | "map" | "compare" | "list";
  // world
  focus?: Focus; fx?: number; add?: Item[]; labels?: { text: string; x: number; y: number }[]; hl?: number;
  // object
  kind?: ObjKind; count?: number;
  // number
  value?: number; prefix?: string; suffix?: string; decimals?: number;
  // timeline / bars / steps / list / compare
  points?: { label: string; note?: string }[]; active?: number;
  items?: { label: string; value?: number; note?: string }[]; unit?: string;
  left?: { title: string; lines: string[] }; right?: { title: string; lines: string[] };
  // umum
  title?: string; caption?: string; place?: string; region?: string; icon?: string;
};

export type Theme = { accent: string; accent2: string; ink: string; panel: string; bg1: string; bg2: string };

export type Props = {
  fps: number; width: number; height: number; duration: number;
  theme: Theme;
  world: World;
  shots: Shot[];
  steps: { names: string[]; ranges: [number, number][] };
  brand: string;
  note: string;          // teks kecil di bawah (mis. "Ilustrasi animasi, skala disederhanakan")
};
