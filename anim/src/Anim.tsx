// Komposisi utama Clip animasi: adegan berurutan (adegan "world" yang berurutan = satu dunia 3D dengan kamera bergerak),
// transisi silang, penanda langkah di kiri atas, merek di kanan atas, catatan kecil di bawah. Subtitle & suara dipasang
// di luar (editor BisaClip), jadi area bawah layar (±68–80%) sengaja dibiarkan kosong.
import React from "react";
import { AbsoluteFill, Sequence, useCurrentFrame } from "remotion";
import { Props, Shot } from "./types";
import { WorldScene } from "./world/World";
import { BarsScene, CompareScene, ListScene, MapScene, NumberScene, ObjectScene, TimelineScene, TitleScene } from "./scenes/Scenes";
import { FONT, clamp, ease, fontCss } from "./ui";
import { ModelsGate } from "./world/models";

const XF = 0.4; // lama transisi silang antar adegan (detik)

type Seg = { s: number; e: number; shots: Shot[]; world: boolean };

function segments(shots: Shot[]): Seg[] {
  const out: Seg[] = [];
  for (const sh of shots) {
    const last = out[out.length - 1];
    if (last && last.world && sh.scene === "world") {
      last.e = sh.e;
      last.shots.push(sh);
    } else {
      out.push({ s: sh.s, e: sh.e, shots: [sh], world: sh.scene === "world" });
    }
  }
  return out;
}

const SceneAt: React.FC<{ p: Props; seg: Seg; from: number }> = ({ p, seg, from }) => {
  const f = useCurrentFrame();
  const t = (from + f) / p.fps;
  const fade = seg.s <= 0.01 ? 1 : ease(t, seg.s - XF, seg.s);
  let body: React.ReactNode;
  if (seg.world) body = <WorldScene p={p} t={t} />;
  else {
    const s = seg.shots[0];
    const P = { p, s, t };
    body = s.scene === "number" ? <NumberScene {...P} />
      : s.scene === "timeline" ? <TimelineScene {...P} />
      : s.scene === "bars" ? <BarsScene {...P} />
      : s.scene === "steps" || s.scene === "list" ? <ListScene {...P} />
      : s.scene === "map" ? <MapScene {...P} />
      : s.scene === "compare" ? <CompareScene {...P} />
      : s.scene === "object" ? <ObjectScene {...P} />
      : <TitleScene {...P} />;
  }
  return <AbsoluteFill style={{ opacity: fade }}>{body}</AbsoluteFill>;
};

const Tracker: React.FC<{ p: Props; t: number }> = ({ p, t }) => {
  const { names, ranges } = p.steps;
  const i = ranges.findIndex(([a, b]) => t >= a && t < b);
  if (i < 0 || names.length < 2) return null;
  const [a, b] = ranges[i];
  const k = Math.min(ease(t, a, a + 0.35), 1 - ease(t, b - 0.25, b));
  const W = p.width;
  return (
    <div style={{ position: "absolute", left: W * 0.05, top: p.height * (p.height > p.width ? 0.055 : 0.06), opacity: k, transform: `translateX(${(1 - k) * -30}px)`,
      background: p.theme.panel, borderRadius: W * 0.025, padding: `${W * 0.018}px ${W * 0.028}px`, boxShadow: "0 8px 22px rgba(0,0,0,.3)", fontFamily: FONT }}>
      <div style={{ display: "flex", gap: W * 0.008, marginBottom: W * 0.012 }}>
        {names.map((_, j) => (
          <div key={j} style={{ width: W * 0.045, height: W * 0.008, borderRadius: 4, background: j <= i ? p.theme.accent : "rgba(255,255,255,.3)" }} />
        ))}
      </div>
      <div style={{ color: "#fff", fontWeight: 900, fontSize: W * 0.042, whiteSpace: "nowrap" }}>
        <span style={{ color: p.theme.accent }}>{i + 1}</span> {names[i]}
      </div>
    </div>
  );
};

export const Anim: React.FC<Props> = (p) => {
  const f = useCurrentFrame();
  const t = f / p.fps;
  const segs = segments(p.shots);
  const W = p.width;
  return (
    <AbsoluteFill style={{ background: p.theme.bg1, fontFamily: FONT }}>
      <style>{fontCss}</style>
      <ModelsGate>
      {segs.map((sg, i) => {
        const from = Math.max(0, Math.round((sg.s - (i ? XF : 0)) * p.fps));
        const to = i === segs.length - 1 ? Math.round(p.duration * p.fps) : Math.round(sg.e * p.fps) + 1;
        return (
          <Sequence key={i} from={from} durationInFrames={Math.max(1, to - from)} layout="none">
            <SceneAt p={p} seg={sg} from={from} />
          </Sequence>
        );
      })}
      </ModelsGate>
      <Tracker p={p} t={t} />
      {p.brand && (
        <div style={{ position: "absolute", right: W * 0.05, top: p.height * (p.height > p.width ? 0.055 : 0.06), width: W * 0.15, height: W * 0.15, borderRadius: "50%",
          background: p.theme.accent, color: "#111", display: "grid", placeItems: "center", textAlign: "center", fontWeight: 900, fontSize: W * 0.03, lineHeight: 1.05,
          padding: W * 0.015, boxShadow: "0 8px 22px rgba(0,0,0,.3)" }}>{p.brand}</div>
      )}
      {p.note && (
        <div style={{ position: "absolute", bottom: p.height * 0.035, width: "100%", textAlign: "center", color: "rgba(255,255,255,.75)", fontSize: W * 0.022,
          fontWeight: 600, textShadow: "0 1px 4px rgba(0,0,0,.6)" }}>{p.note}</div>
      )}
      {/* Gelap tipis di bawah supaya subtitle selalu terbaca */}
      <AbsoluteFill style={{ background: `linear-gradient(180deg, transparent 62%, rgba(0,0,0,${clamp(0.28)}) 100%)`, pointerEvents: "none" }} />
    </AbsoluteFill>
  );
};
