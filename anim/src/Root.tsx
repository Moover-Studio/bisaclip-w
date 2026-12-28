import React from "react";
import { Composition } from "remotion";
import { Anim } from "./Anim";
import { Props } from "./types";
import sample from "./sample.json";
import { Flat, FlatProps, FlatStills } from "./flat/Flat";
import flat from "./flat/sample.json";
import { RealDemo } from "./real/RealDemo";

// Ukuran, fps & durasi mengikuti props (storyboard dari BisaClip)
export const Root: React.FC = () => (
  <>
  <Composition
    id="Anim"
    component={Anim as unknown as React.FC<Record<string, unknown>>}
    defaultProps={sample as unknown as Record<string, unknown>}
    width={1080}
    height={1920}
    fps={30}
    durationInFrames={300}
    calculateMetadata={({ props }) => {
      const p = props as unknown as Props;
      return { width: p.width, height: p.height, fps: p.fps, durationInFrames: Math.max(1, Math.round(p.duration * p.fps)) };
    }}
  />
  {/* Gaya 2D (default): video & pratinjau storyboard (satu frame per adegan) */}
  <Composition id="Flat" component={Flat as unknown as React.FC<Record<string, unknown>>} defaultProps={flat as unknown as Record<string, unknown>} width={1080} height={1920} fps={30} durationInFrames={300}
    calculateMetadata={({ props }) => { const p = props as unknown as FlatProps; return { width: p.width, height: p.height, fps: p.fps, durationInFrames: Math.max(1, Math.round(p.duration * p.fps)) }; }} />
  <Composition id="FlatStills" component={FlatStills as unknown as React.FC<Record<string, unknown>>} defaultProps={flat as unknown as Record<string, unknown>} width={1080} height={1920} fps={30} durationInFrames={1}
    calculateMetadata={({ props }) => ({ durationInFrames: Math.max(1, (props as unknown as FlatProps).shots.length) })} />
  {/* Demo adegan realistis (karakter + lingkungan PBR) */}
  <Composition id="RealDemo" component={RealDemo} width={1080} height={1920} fps={30} durationInFrames={720} />
  </>
);
