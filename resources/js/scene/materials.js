// Materials for the hero scene. Micro-texture, flavour colouring and crossfades are done
// procedurally in the fragment shader (patched standard/physical materials) – no image textures.
import { Color, MeshPhysicalMaterial, MeshStandardMaterial, ShadowMaterial, Vector3 } from 'three';

const NOISE_GLSL = /* glsl */ `
float gHash(vec3 p){ p = fract(p * 0.3183099 + vec3(0.1, 0.2, 0.3)); p *= 17.0; return fract(p.x * p.y * p.z * (p.x + p.y + p.z)); }
float gNoise(vec3 x){
    vec3 i = floor(x); vec3 f = fract(x); f = f * f * (3.0 - 2.0 * f);
    return mix(mix(mix(gHash(i), gHash(i + vec3(1,0,0)), f.x), mix(gHash(i + vec3(0,1,0)), gHash(i + vec3(1,1,0)), f.x), f.y),
               mix(mix(gHash(i + vec3(0,0,1)), gHash(i + vec3(1,0,1)), f.x), mix(gHash(i + vec3(0,1,1)), gHash(i + vec3(1,1,1)), f.x), f.y), f.z);
}
// Sparse rounded bits (jittered cell points, 2x2x2 search): 1 inside a piece, 0 outside.
float gBits(vec3 x, float wobble){
    vec3 base = floor(x - 0.5); float m = 0.0;
    for (int a = 0; a < 2; a++) for (int b = 0; b < 2; b++) for (int c = 0; c < 2; c++) {
        vec3 id = base + vec3(float(a), float(b), float(c));
        float present = step(0.42, gHash(id + 3.7));
        vec3 pt = id + 0.5 + 0.5 * (vec3(gHash(id + 1.3), gHash(id + 5.1), gHash(id + 9.9)) - 0.5);
        float rad = 0.2 + 0.22 * gHash(id + 7.3);
        float d = length(x - pt) + wobble;
        m = max(m, present * (1.0 - smoothstep(rad * 0.82, rad, d)));
    }
    return m;
}
// Perturb a view-space normal by the screen-space gradient of a height value (object units).
vec3 gBump(vec3 vp, vec3 n, float h){
    vec3 dpx = dFdx(vp); vec3 dpy = dFdy(vp);
    vec3 r1 = cross(dpy, n); vec3 r2 = cross(n, dpx);
    float det = dot(dpx, r1);
    if (abs(det) < 1e-12) return n;
    vec3 g = (dFdx(h) * r1 + dFdy(h) * r2) / det;
    return normalize(n - g);
}
`;

function patch(material, { vertexPars = '', vertexMain = '', fragmentPars, fragmentColor, fragmentNormal, uniforms = {} }) {
    material.onBeforeCompile = (shader) => {
        Object.assign(shader.uniforms, uniforms);
        shader.vertexShader = shader.vertexShader
            .replace('#include <common>', `#include <common>\nvarying vec3 vObjPos;\n${vertexPars}`)
            .replace('#include <begin_vertex>', `#include <begin_vertex>\nvObjPos = position;\n${vertexMain}`);
        shader.fragmentShader = shader.fragmentShader
            .replace('#include <common>', `#include <common>\nvarying vec3 vObjPos;\n${NOISE_GLSL}\n${fragmentPars}`)
            .replace('#include <color_fragment>', `#include <color_fragment>\n${fragmentColor}`)
            .replace('#include <normal_fragment_maps>', `#include <normal_fragment_maps>\n${fragmentNormal}`);
    };
    return material;
}

/* ------------------------------------------------------------------- cone */

export function createConeMaterial() {
    const mat = new MeshStandardMaterial({ vertexColors: true, roughness: 0.78, metalness: 0 });
    return patch(mat, {
        fragmentPars: 'float gH;',
        fragmentColor: /* glsl */ `
            float gA = gNoise(vObjPos * 9.0);
            float gB = gNoise(vObjPos * 46.0);
            float gC = gNoise(vObjPos * 120.0);
            diffuseColor.rgb *= 0.86 + 0.2 * gA + 0.1 * gB;
            diffuseColor.rgb = mix(diffuseColor.rgb, diffuseColor.rgb * vec3(0.5, 0.36, 0.26), smoothstep(0.74, 0.9, gB) * 0.55);
            gH = 0.0035 * gB + 0.0016 * gC + 0.006 * gA;
        `,
        fragmentNormal: 'normal = gBump(-vViewPosition, normal, gH);',
    });
}

/* ------------------------------------------------------------------ scoop */

/** texture → (ribbon, chunk, marbling) weights used by the shader */
const TEXTURE_WEIGHTS = {
    neted: [0, 0, 1],
    bucati: [0, 1, 0.35],
    striat: [1, 0, 0.3],
};

export function flavorParams(flavor) {
    const w = TEXTURE_WEIGHTS[flavor.texture] || TEXTURE_WEIGHTS.neted;
    return {
        color: new Color(flavor.color || '#f2e6cf'),
        accent: new Color(flavor.accent || flavor.color || '#e6d5b5'),
        tex: new Vector3(w[0], w[1], w[2]),
    };
}

export function createScoopMaterial(initial) {
    const uniforms = {
        uColA: { value: initial.color.clone() },
        uAccA: { value: initial.accent.clone() },
        uTexA: { value: initial.tex.clone() },
        uColB: { value: initial.color.clone() },
        uAccB: { value: initial.accent.clone() },
        uTexB: { value: initial.tex.clone() },
        uMix: { value: 0 },
    };
    const mat = new MeshPhysicalMaterial({
        color: 0xffffff,
        roughness: 0.64,
        metalness: 0,
        sheen: 0.3,
        sheenRoughness: 0.55,
        sheenColor: new Color(0xfff3e2),
        clearcoat: 0.2,
        clearcoatRoughness: 0.5,
    });
    patch(mat, {
        uniforms,
        vertexPars: 'attribute float aCav;\nvarying float vCav;',
        vertexMain: 'vCav = aCav;',
        fragmentPars: /* glsl */ `
            uniform vec3 uColA; uniform vec3 uAccA; uniform vec3 uTexA;
            uniform vec3 uColB; uniform vec3 uAccB; uniform vec3 uTexB;
            uniform float uMix;
            varying float vCav;
            float gH; float gRo;
            vec3 gFlavor(vec3 c, vec3 a, vec3 w, float ribbon, float chunk, float marble){
                c = mix(c, a, 0.22 * w.z * marble);
                c = mix(c, a, 0.9 * w.x * ribbon);
                c = mix(c, a, 0.95 * w.y * chunk);
                return c;
            }
        `,
        fragmentColor: /* glsl */ `
            vec3 gp = vObjPos;
            float gN1 = gNoise(gp * 2.6 + 11.3);
            float gN2 = gNoise(gp * 12.0 + 3.1);
            float gN3 = gNoise(gp * 44.0);
            float gN4 = gNoise(gp * 105.0);
            // inclusions (nut / chocolate pieces folded into the gelato)
            float gChunk = gBits(gp * 5.6 + 2.0, 0.1 * (gN2 - 0.5) + 0.05 * (gN3 - 0.5));
            // variegato ribbons folded along the spatula strokes
            vec3 gq = gp + 0.3 * vec3(gNoise(gp * 1.5 + 3.0), gNoise(gp * 1.5 + 7.0), gNoise(gp * 1.5 + 13.0));
            float gBand = sin(gq.y * 10.0 + atan(gp.z, gp.x) * 2.0 + gN1 * 5.0);
            float gRibbon = smoothstep(0.5, 0.86, gBand) * smoothstep(0.22, 0.5, gNoise(gp * 1.9 + 5.0));
            float gMarble = smoothstep(0.35, 0.8, gN1);
            vec3 gTex = mix(uTexA, uTexB, uMix);
            vec3 gCol = mix(
                gFlavor(uColA, uAccA, uTexA, gRibbon, gChunk, gMarble),
                gFlavor(uColB, uAccB, uTexB, gRibbon, gChunk, gMarble), uMix);
            gCol *= 1.0 - 0.2 * vCav;            // deeper tone inside the spatula creases
            gCol *= 0.95 + 0.09 * gN1 + 0.03 * gN3; // creamy tonal variation
            diffuseColor.rgb = gCol;
            // fine drag lines of the spatula + frozen micro grain + raised inclusions
            float gLat = atan(gp.y, length(gp.xz));
            float gStri = sin(atan(gp.z, gp.x) * 34.0 + gLat * 46.0 + gN1 * 7.0);
            gH = 0.0013 * gN3 + 0.0007 * gN4 + 0.0022 * gStri * smoothstep(0.2, 0.6, gN1) * smoothstep(1.2, 0.85, gLat)
               + 0.01 * gTex.y * gChunk + 0.004 * gTex.x * gRibbon;
            gRo = 0.06 * gN3 - 0.12 * gTex.x * gRibbon;
        `,
        fragmentNormal: 'normal = gBump(-vViewPosition, normal, gH);\nroughnessFactor = clamp(roughnessFactor + gRo, 0.0, 1.0);',
    });
    mat.userData.uniforms = uniforms;
    return mat;
}

/* ---------------------------------------------------------------- topping */

export function createToppingMaterial() {
    return new MeshStandardMaterial({ roughness: 0.6, metalness: 0 });
}

/* ----------------------------------------------------------------- ground */

/** Shadow catcher: real shadow-map shadow faded radially + a soft contact blob under the tip. */
export function createGroundMaterial() {
    const mat = new ShadowMaterial({ color: 0x4a2c14, opacity: 0.27, depthWrite: false });
    const uFade = { value: 3.1 };
    const uAlpha = { value: 1 };
    mat.userData.uFade = uFade;
    mat.userData.uAlpha = uAlpha;
    mat.onBeforeCompile = (shader) => {
        shader.uniforms.uFade = uFade;
        shader.uniforms.uAlpha = uAlpha;
        shader.vertexShader = shader.vertexShader
            .replace('#include <common>', '#include <common>\nvarying vec2 vGround;')
            .replace('#include <begin_vertex>', '#include <begin_vertex>\nvGround = position.xy;');
        shader.fragmentShader = shader.fragmentShader
            .replace('#include <common>', '#include <common>\nvarying vec2 vGround;\nuniform float uFade;\nuniform float uAlpha;')
            .replace(
                'gl_FragColor = vec4( color, opacity * ( 1.0 - getShadowMask() ) );',
                /* glsl */ `
                float gR = length(vGround);
                float gFade = 1.0 - smoothstep(uFade * 0.3, uFade, gR);
                float gCast = opacity * (1.0 - getShadowMask()) * gFade;
                float gContact = 0.42 * exp(-gR * gR / 0.035) + 0.16 * exp(-gR * gR / 0.4);
                gl_FragColor = vec4(color, uAlpha * (1.0 - (1.0 - gCast) * (1.0 - gContact)));
                `,
            );
    };
    return mat;
}
