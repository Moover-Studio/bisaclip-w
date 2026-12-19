import React from "react";
import { Easing, interpolate, spring, staticFile } from "remotion";
import { Theme } from "./types";

export const FONT = "AnimSans";
export const fontCss = `
@font-face { font-family: ${FONT}; src: url(${staticFile("fonts/montserrat-w600.ttf")}); font-weight: 600; }
@font-face { font-family: ${FONT}; src: url(${staticFile("fonts/montserrat-w800.ttf")}); font-weight: 800; }
@font-face { font-family: ${FONT}; src: url(${staticFile("fonts/montserrat-w900.ttf")}); font-weight: 900; }
`;

export const clamp = (v: number, a = 0, b = 1) => Math.max(a, Math.min(b, v));
export const ease = (f: number, a: number, b: number) =>
  interpolate(f, [a, b], [0, 1], { extrapolateLeft: "clamp", extrapolateRight: "clamp", easing: Easing.bezier(0.33, 0, 0.2, 1) });
export const pop = (f: number, fps: number, delay = 0) =>
  spring({ frame: f - delay, fps, config: { damping: 14, stiffness: 160, mass: 0.7 } });

/** Chip gelap (label / keterangan). */
export const Chip: React.FC<{ t: Theme; children: React.ReactNode; size?: number; style?: React.CSSProperties; accent?: boolean }> = ({ t, children, size = 34, style, accent }) => (
  <div style={{
    display: "inline-block", padding: `${size * 0.34}px ${size * 0.6}px`, borderRadius: size * 0.42,
    background: accent ? t.accent : t.panel, color: accent ? "#111" : "#fff", fontFamily: FONT, fontWeight: 800,
    fontSize: size, lineHeight: 1.1, boxShadow: "0 6px 18px rgba(0,0,0,.28)", whiteSpace: "nowrap", ...style,
  }}>{children}</div>
);

export const fmtNum = (v: number, dec = 0) =>
  v.toLocaleString("id-ID", { minimumFractionDigits: dec, maximumFractionDigits: dec });
