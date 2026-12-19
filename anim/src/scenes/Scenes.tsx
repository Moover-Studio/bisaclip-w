// Adegan 2D (dan satu adegan objek 3D) untuk Clip animasi. Waktu `t` = detik dari awal video; `s` = adegan.
import React from "react";
import { AbsoluteFill } from "remotion";
import { ThreeCanvas } from "@remotion/three";
import { useThree } from "@react-three/fiber";
import * as THREE from "three";
import { Props, Shot } from "../types";
import { Chip, FONT, clamp, ease, fmtNum } from "../ui";
import { Obj } from "../world/objects";

type SP = { p: Props; s: Shot; t: number };

const Bg: React.FC<{ p: Props; children: React.ReactNode }> = ({ p, children }) => (
  <AbsoluteFill style={{ background: `radial-gradient(120% 80% at 50% 20%, ${p.theme.bg2} 0%, ${p.theme.bg1} 70%)`, fontFamily: FONT, color: "#fff" }}>
    <AbsoluteFill style={{ backgroundImage: "radial-gradient(rgba(255,255,255,.07) 2px, transparent 2px)", backgroundSize: "44px 44px" }} />
    {children}
  </AbsoluteFill>
);

const Center: React.FC<{ children: React.ReactNode; top?: string }> = ({ children, top = "40%" }) => (
  <div style={{ position: "absolute", left: 0, right: 0, top, transform: "translateY(-50%)", display: "flex", flexDirection: "column", alignItems: "center", gap: 28, padding: "0 7%" }}>{children}</div>
);

const Caption: React.FC<{ p: Props; text?: string; k: number }> = ({ p, text, k }) => !text ? null : (
  <div style={{ fontSize: p.width * 0.045, fontWeight: 800, textAlign: "center", opacity: k, transform: `translateY(${(1 - k) * 24}px)`, lineHeight: 1.2, maxWidth: "88%" }}>{text}</div>
);

export const TitleScene: React.FC<SP> = ({ p, s, t }) => {
  const k = ease(t, s.s, s.s + 0.5), q = ease(t, s.s + 0.25, s.s + 0.8);
  const W = p.width;
  return (
    <Bg p={p}>
      <Center top="34%">
        {s.icon !== "" && (
          <div style={{ fontSize: W * 0.3, fontWeight: 900, color: p.theme.accent, transform: `scale(${0.4 + 0.6 * q}) rotate(${(1 - q) * -20 + Math.sin(t * 2) * 4}deg)`, opacity: q, lineHeight: 1 }}>
            {s.icon || "?"}
          </div>
        )}
        <div style={{ fontSize: W * 0.075, fontWeight: 900, textAlign: "center", lineHeight: 1.12, opacity: k, transform: `translateY(${(1 - k) * 40}px)` }}>{s.title}</div>
        <Caption p={p} text={s.caption} k={ease(t, s.s + 0.5, s.s + 1)} />
      </Center>
    </Bg>
  );
};

export const NumberScene: React.FC<SP> = ({ p, s, t }) => {
  const k = ease(t, s.s + 0.1, s.s + Math.min(1.6, (s.e - s.s) * 0.6));
  const v = (s.value ?? 0) * k;
  const W = p.width;
  return (
    <Bg p={p}>
      <Center top="36%">
        {s.title && <Chip t={p.theme} size={W * 0.036}>{s.title}</Chip>}
        <div style={{ fontSize: W * 0.2, fontWeight: 900, color: p.theme.accent, lineHeight: 1, fontVariantNumeric: "tabular-nums", textShadow: "0 10px 40px rgba(0,0,0,.35)" }}>
          {s.prefix}{fmtNum(v, s.decimals ?? 0)}
        </div>
        {s.suffix && <div style={{ fontSize: W * 0.07, fontWeight: 900, marginTop: -10 }}>{s.suffix}</div>}
        <Caption p={p} text={s.caption} k={ease(t, s.s + 0.4, s.s + 0.9)} />
      </Center>
    </Bg>
  );
};

export const TimelineScene: React.FC<SP> = ({ p, s, t }) => {
  const pts = (s.points ?? []).slice(0, 6);
  const W = p.width, H = p.height;
  const act = s.active ?? pts.length - 1;
  const top = H * 0.2, bot = H * 0.58;
  const draw = ease(t, s.s, s.s + 1.2);
  return (
    <Bg p={p}>
      {s.title && <div style={{ position: "absolute", top: H * 0.1, width: "100%", textAlign: "center", fontSize: W * 0.055, fontWeight: 900 }}>{s.title}</div>}
      <div style={{ position: "absolute", left: W * 0.2, top, width: 8, height: (bot - top) * draw, background: "rgba(255,255,255,.25)", borderRadius: 4 }} />
      {pts.map((pt, i) => {
        const y = top + ((bot - top) * i) / Math.max(1, pts.length - 1);
        const k = ease(t, s.s + 0.3 + i * 0.3, s.s + 0.7 + i * 0.3);
        const on = i === act;
        return (
          <div key={i} style={{ position: "absolute", left: W * 0.2 - 22, top: y - 22, display: "flex", alignItems: "center", gap: 30, opacity: k, transform: `translateX(${(1 - k) * 40}px)` }}>
            <div style={{ width: 52, height: 52, borderRadius: 26, background: on ? p.theme.accent : "#fff", boxShadow: on ? `0 0 0 12px ${p.theme.accent}44` : "none" }} />
            <div>
              <div style={{ fontSize: W * (on ? 0.07 : 0.055), fontWeight: 900, color: on ? p.theme.accent : "#fff" }}>{pt.label}</div>
              {pt.note && <div style={{ fontSize: W * 0.036, fontWeight: 600, opacity: 0.85, maxWidth: W * 0.62 }}>{pt.note}</div>}
            </div>
          </div>
        );
      })}

    </Bg>
  );
};

export const BarsScene: React.FC<SP> = ({ p, s, t }) => {
  const it = (s.items ?? []).slice(0, 5);
  const max = Math.max(1, ...it.map((x) => Math.abs(x.value ?? 0)));
  const W = p.width, H = p.height;
  const area = H * 0.34, bw = Math.min(W * 0.16, (W * 0.78) / Math.max(1, it.length) - 30);
  return (
    <Bg p={p}>
      {s.title && <div style={{ position: "absolute", top: H * 0.1, width: "100%", textAlign: "center", fontSize: W * 0.055, fontWeight: 900, padding: "0 6%" }}>{s.title}</div>}
      <div style={{ position: "absolute", left: 0, right: 0, top: H * 0.2, height: area + 160, display: "flex", justifyContent: "center", alignItems: "flex-end", gap: 30 }}>
        {it.map((x, i) => {
          const k = ease(t, s.s + 0.2 + i * 0.18, s.s + 1.2 + i * 0.18);
          const h = (area * Math.abs(x.value ?? 0)) / max * k;
          const on = (s.active ?? -1) === i;
          return (
            <div key={i} style={{ width: bw, display: "flex", flexDirection: "column", alignItems: "center", gap: 12 }}>
              <div style={{ fontSize: W * 0.042, fontWeight: 900, color: on ? p.theme.accent : "#fff", opacity: k }}>{fmtNum((x.value ?? 0) * k, Number.isInteger(x.value) ? 0 : 1)}{s.unit ? ` ${s.unit}` : ""}</div>
              <div style={{ width: "100%", height: h, borderRadius: "14px 14px 4px 4px", background: on ? p.theme.accent : `linear-gradient(180deg, ${p.theme.accent2}, ${p.theme.accent2}aa)` }} />
              <div style={{ fontSize: W * 0.032, fontWeight: 800, textAlign: "center", lineHeight: 1.15, height: W * 0.08 }}>{x.label}</div>
            </div>
          );
        })}
      </div>

    </Bg>
  );
};

export const ListScene: React.FC<SP> = ({ p, s, t }) => {
  const it = (s.items ?? []).slice(0, 7);
  const W = p.width, H = p.height;
  return (
    <Bg p={p}>
      {s.title && <div style={{ position: "absolute", top: H * 0.12, width: "100%", textAlign: "center", fontSize: W * 0.06, fontWeight: 900, padding: "0 6%" }}>{s.title}</div>}
      <div style={{ position: "absolute", top: H * 0.24, left: W * 0.1, right: W * 0.1, display: "flex", flexDirection: "column", gap: H * 0.018 }}>
        {it.map((x, i) => {
          const k = ease(t, s.s + 0.25 + i * 0.22, s.s + 0.6 + i * 0.22);
          const on = (s.active ?? -1) === i;
          return (
            <div key={i} style={{ display: "flex", alignItems: "center", gap: 26, padding: "22px 30px", borderRadius: 26, background: on ? p.theme.accent : p.theme.panel,
              color: on ? "#111" : "#fff", opacity: k, transform: `translateX(${(1 - k) * -60}px)`, boxShadow: "0 10px 26px rgba(0,0,0,.25)" }}>
              <div style={{ width: W * 0.08, height: W * 0.08, borderRadius: W * 0.04, background: on ? "#111" : p.theme.accent, color: on ? p.theme.accent : "#111",
                display: "grid", placeItems: "center", fontSize: W * 0.045, fontWeight: 900, flex: "none" }}>{i + 1}</div>
              <div>
                <div style={{ fontSize: W * 0.048, fontWeight: 900 }}>{x.label}</div>
                {x.note && <div style={{ fontSize: W * 0.032, fontWeight: 600, opacity: 0.85 }}>{x.note}</div>}
              </div>
            </div>
          );
        })}
      </div>
    </Bg>
  );
};

export const MapScene: React.FC<SP> = ({ p, s, t }) => {
  const W = p.width, H = p.height;
  const k = ease(t, s.s, s.s + 0.8), pin = ease(t, s.s + 0.5, s.s + 1.0);
  const z = 1 + 0.08 * clamp((t - s.s) / Math.max(1, s.e - s.s));
  return (
    <Bg p={p}>
      {/* Daratan bergaya (bukan peta asli): pulau abstrak + garis lintang */}
      <AbsoluteFill style={{ transform: `scale(${z})`, opacity: k }}>
        <svg viewBox="0 0 1000 1000" style={{ position: "absolute", left: "5%", top: H > W ? "18%" : "5%", width: "90%" }}>
          <defs>
            <pattern id="g" width="50" height="50" patternUnits="userSpaceOnUse"><path d="M50 0H0V50" fill="none" stroke="rgba(255,255,255,.08)" strokeWidth="2" /></pattern>
          </defs>
          <rect width="1000" height="1000" fill="url(#g)" />
          <path d="M120 520 C160 380 300 330 420 360 C520 300 640 300 720 380 C820 400 900 470 870 560 C840 660 700 700 600 680 C480 720 330 700 240 650 C160 630 100 600 120 520 Z" fill={p.theme.accent2} opacity="0.85" />
          <path d="M600 260 C640 220 720 230 740 280 C720 320 650 320 610 300 Z" fill={p.theme.accent2} opacity="0.6" />
          <path d="M200 760 C260 740 320 760 330 800 C290 830 220 820 200 790 Z" fill={p.theme.accent2} opacity="0.6" />
        </svg>
      </AbsoluteFill>
      <div style={{ position: "absolute", left: "50%", top: H > W ? "42%" : "45%", transform: `translate(-50%,-100%) translateY(${(1 - pin) * -80}px)`, opacity: pin, display: "flex", flexDirection: "column", alignItems: "center" }}>
        <Chip t={p.theme} size={W * 0.045} accent>{s.place || s.title}</Chip>
        <svg width={W * 0.09} height={W * 0.12} viewBox="0 0 30 40" style={{ marginTop: 10 }}><path d="M15 0C7 0 1 6 1 14c0 10 14 26 14 26s14-16 14-26C29 6 23 0 15 0z" fill="#ff4d4d" /><circle cx="15" cy="14" r="6" fill="#fff" /></svg>
      </div>
      {s.region && <div style={{ position: "absolute", top: H > W ? "52%" : "70%", width: "100%", textAlign: "center", fontSize: W * 0.042, fontWeight: 800, opacity: ease(t, s.s + 0.8, s.s + 1.2) }}>{s.region}</div>}
      <div style={{ position: "absolute", top: H > W ? "57%" : "80%", width: "100%", display: "flex", justifyContent: "center" }}><Caption p={p} text={s.caption} k={ease(t, s.s + 1, s.s + 1.4)} /></div>
    </Bg>
  );
};

export const CompareScene: React.FC<SP> = ({ p, s, t }) => {
  const W = p.width, H = p.height;
  const col = (c: { title: string; lines: string[] } | undefined, i: number) => {
    const k = ease(t, s.s + 0.2 + i * 0.35, s.s + 0.7 + i * 0.35);
    return (
      <div style={{ flex: 1, background: i ? p.theme.accent : p.theme.panel, color: i ? "#111" : "#fff", borderRadius: 30, padding: "34px 28px", opacity: k,
        transform: `translateY(${(1 - k) * 50}px)`, boxShadow: "0 14px 30px rgba(0,0,0,.3)" }}>
        <div style={{ fontSize: W * 0.055, fontWeight: 900, marginBottom: 18 }}>{c?.title}</div>
        {(c?.lines ?? []).slice(0, 4).map((l, j) => <div key={j} style={{ fontSize: W * 0.036, fontWeight: 700, marginTop: 12, lineHeight: 1.2 }}>• {l}</div>)}
      </div>
    );
  };
  return (
    <Bg p={p}>
      {s.title && <div style={{ position: "absolute", top: H * 0.12, width: "100%", textAlign: "center", fontSize: W * 0.06, fontWeight: 900, padding: "0 6%" }}>{s.title}</div>}
      <div style={{ position: "absolute", top: H * 0.24, left: W * 0.06, right: W * 0.06, display: "flex", gap: 26, alignItems: "stretch" }}>{col(s.left, 0)}{col(s.right, 1)}</div>
    </Bg>
  );
};

const ObjCam: React.FC<{ t: number }> = ({ t }) => {
  const camera = useThree((st) => st.camera) as THREE.PerspectiveCamera;
  const a = t * 0.35;
  camera.fov = 40;
  camera.position.set(Math.sin(a) * 6, 3.2, Math.cos(a) * 6);
  camera.lookAt(0, 1, 0);
  camera.updateProjectionMatrix();
  return null;
};

export const ObjectScene: React.FC<SP> = ({ p, s, t }) => {
  const W = p.width, H = p.height;
  const n = Math.min(5, Math.max(1, s.count ?? 1));
  const k = ease(t, s.s, s.s + 0.6);
  return (
    <Bg p={p}>
      <div style={{ position: "absolute", left: 0, right: 0, top: H > W ? H * 0.1 : H * 0.03, height: H > W ? H * 0.44 : H * 0.7 }}>
        <ThreeCanvas width={W} height={Math.round(H > W ? H * 0.44 : H * 0.7)} gl={{ alpha: true, antialias: true }} style={{ background: "transparent" }}>
          <ObjCam t={t - s.s} />
          <ambientLight intensity={0.8} />
          <directionalLight position={[4, 8, 6]} intensity={1.4} />
          <mesh position={[0, -0.05, 0]}>
            <cylinderGeometry args={[2.4, 2.6, 0.1, 48]} />
            <meshStandardMaterial color={p.theme.accent2} />
          </mesh>
          {Array.from({ length: n }).map((_, i) => (
            <group key={i} position={[n === 1 ? 0 : -1.4 + (2.8 * i) / (n - 1), 0, n === 1 ? 0 : (i % 2) * 0.6 - 0.3]}
              scale={(n === 1 ? 1.5 : 0.9) * clamp(k * 1.4 - i * 0.12)}>
              <Obj kind={s.kind ?? "building"} f={Math.round(t * p.fps)} seed={i + 1} />
            </group>
          ))}
        </ThreeCanvas>
      </div>
      {s.title && <div style={{ position: "absolute", top: H > W ? H * 0.53 : H * 0.74, width: "100%", display: "flex", justifyContent: "center" }}><Chip t={p.theme} size={W * 0.05} accent>{s.title}</Chip></div>}
      <div style={{ position: "absolute", top: H > W ? H * 0.6 : H * 0.86, width: "100%", display: "flex", justifyContent: "center" }}><Caption p={p} text={s.caption} k={ease(t, s.s + 0.4, s.s + 0.9)} /></div>
    </Bg>
  );
};
