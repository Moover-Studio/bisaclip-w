// Sutradara kamera: shot dinyatakan dengan bahasa sinematografi, lalu diterjemahkan jadi posisi kamera.
// - Lensa dalam mm (sensor full-frame 36x24, video vertikal: sisi 36 mm = tinggi frame) -> FOV vertikal.
// - Ukuran shot (ELS/LS/FS/MS/MCU/CU/ECU) = tinggi area subjek yang terlihat (meter), jarak kamera dihitung dari lensa.
// - Headroom: puncak kepala ~10% di bawah tepi atas frame (ukuran MS ke bawah).
// - Aturan sepertiga: subjek di garis 1/3 kiri/kanan; arah hadap subjek ke ruang kosong (lead room).
// - Ketinggian kamera: eye level (~1.55 m), low angle (rendah, kamera mendongak), high angle (tinggi, menunduk).
// - Gerak termotivasi: dolly (maju/mundur), truck/follow (ikut subjek), arc (memutar), crane (naik/turun), zoom lensa.
// - Semua interpolasi pakai ease in-out; goyangan "handheld" halus & deterministik.
import * as THREE from "three";

export type V3 = [number, number, number];
export type Size = "ELS" | "LS" | "FS" | "MS" | "MCU" | "CU" | "ECU";

/** Tinggi area subjek yang terlihat (meter) per ukuran shot, untuk manusia 1.83 m. */
export const COVER: Record<Size, number> = { ELS: 40, LS: 6, FS: 2.3, MS: 1.25, MCU: 0.72, CU: 0.42, ECU: 0.2 };

export type ShotSpec = {
  s: number; e: number;
  /** titik kaki subjek (atau titik minat) pada waktu t */
  at: (t: number) => V3;
  /** tinggi puncak subjek dari titik kaki (manusia berdiri 1.83, berlutut ~1.2, benda: tingginya) */
  top?: number;
  size: Size | number | [Size | number, Size | number];
  lens: number | [number, number];
  /** arah kamera dilihat dari subjek, derajat (0 = kamera di +z subjek). Bisa berubah (arc). */
  az: number | [number, number];
  /** tinggi kamera dari tanah (meter) */
  camY: number | [number, number];
  /** -1 = subjek di sepertiga kiri, 1 = kanan, 0 = tengah */
  third?: number;
  /** titik fokus (default: mata subjek) */
  focus?: (t: number) => V3;
  /** goyangan handheld 0..1 */
  shake?: number;
};

export type Cam = { pos: V3; look: V3; fov: number; focus: V3; lens: number; dist: number };

const ease = (k: number) => (k < 0.5 ? 4 * k * k * k : 1 - Math.pow(-2 * k + 2, 3) / 2);
const lerp = (a: number, b: number, k: number) => a + (b - a) * k;
const val = (v: number | [number, number], k: number) => (Array.isArray(v) ? lerp(v[0], v[1], k) : v);
const cover = (v: Size | number) => (typeof v === "number" ? v : COVER[v]);

export const lensToFov = (mm: number) => (2 * Math.atan(18 / mm) * 180) / Math.PI;

export function frame(sh: ShotSpec, t: number, aspect: number): Cam {
  const k = ease(Math.min(1, Math.max(0, (t - sh.s) / Math.max(0.001, sh.e - sh.s))));
  const lens = val(sh.lens, k);
  const fov = lensToFov(lens);
  const tv = Math.tan((fov * Math.PI) / 360);
  const th = tv * aspect;
  const cv = Array.isArray(sh.size) ? lerp(cover(sh.size[0]), cover(sh.size[1]), k) : cover(sh.size);
  const top = sh.top ?? 1.83;
  const [fx, fy, fz] = sh.at(t);
  // jarak supaya area setinggi cv pas di frame
  const d = cv / (2 * tv);
  // pusat frame: kepala dekat tepi atas (headroom 10%) untuk shot dekat; untuk shot lebar pusat di tengah subjek
  const cy = cv <= 2.5 ? fy + top + 0.1 * cv - cv / 2 : fy + Math.min(top, cv) * 0.5;
  const camY = val(sh.camY, k);
  const az = (val(sh.az, k) * Math.PI) / 180;
  const dy = camY - cy;
  const hd = Math.sqrt(Math.max(d * d - dy * dy, 0.25));
  const dir = new THREE.Vector3(Math.sin(az), 0, Math.cos(az));
  const pos = new THREE.Vector3(fx + dir.x * hd, camY, fz + dir.z * hd);
  const look = new THREE.Vector3(fx, cy, fz);
  // aturan sepertiga: geser kamera & titik bidik ke samping (truck) sejauh 1/6 lebar frame
  if (sh.third) {
    const fwd = look.clone().sub(pos).normalize();
    const right = new THREE.Vector3().crossVectors(fwd, new THREE.Vector3(0, 1, 0)).normalize();
    const w = 2 * d * th;
    const off = right.multiplyScalar((-sh.third * w) / 6);
    pos.add(off);
    look.add(off);
  }
  // goyangan handheld (deterministik, frekuensi rendah)
  const sk = sh.shake ?? 0.4;
  pos.x += (Math.sin(t * 1.3) * 0.012 + Math.sin(t * 2.9 + 1) * 0.005) * sk;
  pos.y += (Math.sin(t * 1.7 + 2) * 0.009 + Math.sin(t * 3.7) * 0.003) * sk;
  const f = sh.focus ? sh.focus(t) : ([fx, fy + top - 0.12, fz] as V3);
  return { pos: pos.toArray() as V3, look: look.toArray() as V3, fov, focus: f, lens, dist: d };
}
