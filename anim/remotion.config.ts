import { Config } from "@remotion/cli/config";
// Three.js butuh WebGL: ANGLE (GPU) di Mac / Windows
Config.setChromiumOpenGlRenderer("angle");
Config.setVideoImageFormat("jpeg");
