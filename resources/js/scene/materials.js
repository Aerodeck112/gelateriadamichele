// Materialele scenei. Micro-textura, relieful vafei, banda manșonului, culoarea aromei și trecerile
// dintre arome se fac procedural în fragment shader (materiale standard/physical „peticite”) – fără imagini.
import { Color, DoubleSide, MeshPhysicalMaterial, MeshStandardMaterial, ShadowMaterial, Vector3, Vector4 } from 'three';

const NOISE_GLSL = /* glsl */ `
float gHash(vec3 p){ p = fract(p * 0.3183099 + vec3(0.1, 0.2, 0.3)); p *= 17.0; return fract(p.x * p.y * p.z * (p.x + p.y + p.z)); }
float gNoise(vec3 x){
    vec3 i = floor(x); vec3 f = fract(x); f = f * f * (3.0 - 2.0 * f);
    return mix(mix(mix(gHash(i), gHash(i + vec3(1,0,0)), f.x), mix(gHash(i + vec3(0,1,0)), gHash(i + vec3(1,1,0)), f.x), f.y),
               mix(mix(gHash(i + vec3(0,0,1)), gHash(i + vec3(1,0,1)), f.x), mix(gHash(i + vec3(0,1,1)), gHash(i + vec3(1,1,1)), f.x), f.y), f.z);
}
// Bucăți rare, rotunjite (puncte de celulă deplasate, căutare 2x2x2): 1 în interiorul unei bucăți, 0 în afară.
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
// Înclină o normală (spațiul camerei) după gradientul pe ecran al unei înălțimi (unități de obiect).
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

/* ------------------------------------------------------------------- vafă */

/**
 * Vafa: auriu-deschis, cu relief în grilă. Modelul „patrat” (inele orizontale + coaste verticale) este
 * cel din fotografiile produsului; „romb” păstrează grila diagonală a foii rulate.
 */
export function createConeMaterial(d, color) {
    const uniforms = {
        uConeCol: { value: new Color(color) },
        uCone: { value: new Vector3(d.height, d.sinA, d.cosA) },
        uWaffle: { value: new Vector4(d.cols, d.rowsPerUnit, d.pattern, d.rhombPerUnit) },
    };
    const mat = new MeshStandardMaterial({ color: 0xffffff, roughness: 0.8, metalness: 0 });
    patch(mat, {
        uniforms,
        vertexPars: 'varying vec2 vGUv;',
        vertexMain: 'vGUv = uv;',
        fragmentPars: /* glsl */ `
            uniform vec3 uConeCol; uniform vec3 uCone; uniform vec4 uWaffle;
            varying vec2 vGUv;
            float gH;
            // înălțimea reliefului: 1 pe creste, 0 în fundul alveolelor
            float gWaffle(vec2 uv){
                vec2 ab;
                if (uWaffle.z < 0.5) {
                    ab = vec2(uv.x * uWaffle.x, uv.y * uCone.x * uWaffle.y);
                } else {
                    // conul desfășurat în sectorul plat din care a fost rulat
                    float s = uv.y * uCone.x / uCone.z;
                    float phi = (uv.x - 0.5) * 6.2831853 * uCone.y;
                    vec2 q = s * vec2(sin(phi), cos(phi));
                    ab = vec2(q.x * 0.92 + q.y * 0.55, q.x * 0.92 - q.y * 0.55) * uWaffle.w;
                }
                vec2 f = abs(fract(ab) - 0.5);
                float dl = 0.5 - max(f.x, f.y);
                return 1.0 - smoothstep(0.07, 0.2, dl);
            }
        `,
        fragmentColor: /* glsl */ `
            float gOuter = 1.0 - smoothstep(1.0, 1.25, vGUv.y);
            float gRel = gWaffle(vGUv) * gOuter * smoothstep(0.015, 0.07, vGUv.y);
            float gA = gNoise(vObjPos * 7.0);
            float gB = gNoise(vObjPos * 44.0);
            float gC = gNoise(vObjPos * 120.0);
            vec3 gPocket = uConeCol * vec3(0.95, 0.91, 0.84);
            vec3 gRidge = uConeCol * vec3(1.06, 1.06, 1.05);
            vec3 gToast = uConeCol * vec3(0.84, 0.72, 0.56);
            vec3 gCol = mix(gPocket, gRidge, gRel);
            // coacere inegală: pete mai rumene, buză și vârf puțin mai închise
            float gBake = smoothstep(0.52, 0.82, gNoise(vObjPos * 2.3 + 4.0)) * 0.3
                        + 0.3 * smoothstep(0.94, 1.0, vGUv.y) * gOuter + 0.32 * (1.0 - gOuter) + 0.22 * smoothstep(0.1, 0.0, vGUv.y);
            gCol = mix(gCol, gToast, clamp(gBake, 0.0, 1.0));
            gCol *= 0.9 + 0.14 * gA + 0.07 * gB;
            gCol = mix(gCol, gCol * vec3(0.72, 0.6, 0.46), smoothstep(0.8, 0.93, gB) * 0.3); // pori
            gCol *= 1.0 - 0.1 * (1.0 - gRel) * gOuter; // umbră moale în alveole
            // luminile calde saturează culoarea: o aducem înapoi spre nuanța aleasă în setări
            gCol = mix(vec3(dot(gCol, vec3(0.3, 0.59, 0.11))), gCol, 0.8) * vec3(0.97, 1.0, 1.1);
            diffuseColor.rgb = gCol;
            gH = 0.013 * gRel + 0.0028 * gB + 0.0012 * gC + 0.004 * gA;
        `,
        fragmentNormal: 'normal = gBump(-vViewPosition, normal, gH);',
    });
    mat.userData.uniforms = uniforms;
    return mat;
}

/* ---------------------------------------------------------------- manșon */

/** Șervețelul alb cu bandă închisă. Fără text: doar bandă, linii subțiri și un ornament ondulat abstract. */
export function createSleeveMaterial(paperColor, bandColor) {
    const uniforms = {
        uPaper: { value: new Color(paperColor) },
        uBand: { value: new Color(bandColor) },
    };
    const mat = new MeshStandardMaterial({ color: 0xffffff, roughness: 0.93, metalness: 0, side: DoubleSide });
    patch(mat, {
        uniforms,
        vertexPars: 'varying vec2 vGUv;',
        vertexMain: 'vGUv = uv;',
        fragmentPars: /* glsl */ `
            uniform vec3 uPaper; uniform vec3 uBand;
            varying vec2 vGUv;
            float gH;
            float gLine(float x, float c, float w){ return 1.0 - smoothstep(w, w + 0.006, abs(x - c)); }
        `,
        fragmentColor: /* glsl */ `
            float gT = vGUv.x * 6.2831853;
            float gY = vGUv.y + 0.022 * sin(gT + 0.8); // banda stă puțin pieziș, ca pe hârtia înfășurată
            float gIn = smoothstep(0.235, 0.245, gY) * (1.0 - smoothstep(0.805, 0.815, gY));
            // chenar din linii subțiri + un ornament ondulat pe mijlocul benzii
            float gInk = max(gLine(gY, 0.275, 0.006), gLine(gY, 0.775, 0.006));
            gInk = max(gInk, 0.85 * max(gLine(gY, 0.295, 0.0015), gLine(gY, 0.755, 0.0015)));
            float gWave = 0.525 + 0.085 * sin(gT * 5.0) * (0.6 + 0.4 * sin(gT * 2.0 + 1.0));
            gInk = max(gInk, gLine(gY, gWave, 0.011));
            gInk = max(gInk, 0.8 * gLine(gY, 0.525 - 0.06 * sin(gT * 5.0 + 0.9), 0.004));
            float gFib = gNoise(vObjPos * vec3(60.0, 14.0, 60.0));
            float gWr = gNoise(vObjPos * vec3(9.0, 3.5, 9.0) + 2.0);
            vec3 gPap = uPaper * (0.94 + 0.05 * gWr + 0.03 * gFib);
            diffuseColor.rgb = mix(gPap, mix(uBand, gPap, gInk), gIn);
            #ifdef DOUBLE_SIDED
            if (!gl_FrontFacing) diffuseColor.rgb = gPap * 0.93; // interiorul șervețelului rămâne alb
            #endif
            gH = 0.012 * gWr + 0.0015 * gFib;
        `,
        fragmentNormal: 'normal = gBump(-vViewPosition, normal, gH);',
    });
    mat.userData.uniforms = uniforms;
    return mat;
}

/* ------------------------------------------------------------------- cupă */

/** textură → ponderi (panglică, bucăți, marmorare) folosite de shader */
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
    // gelato-ul real e mat, cu granulație fină; doar un luciu foarte slab pe calotă
    const mat = new MeshPhysicalMaterial({
        color: 0xffffff,
        roughness: 0.8,
        metalness: 0,
        sheen: 0.35,
        sheenRoughness: 0.6,
        sheenColor: new Color(0xfff3e2),
        clearcoat: 0.04,
        clearcoatRoughness: 0.55,
    });
    patch(mat, {
        uniforms,
        vertexPars: 'attribute float aCav;\nattribute float aRag;\nvarying float vCav;\nvarying float vRag;',
        vertexMain: 'vCav = aCav;\nvRag = aRag;',
        fragmentPars: /* glsl */ `
            uniform vec3 uColA; uniform vec3 uAccA; uniform vec3 uTexA;
            uniform vec3 uColB; uniform vec3 uAccB; uniform vec3 uTexB;
            uniform float uMix;
            varying float vCav; varying float vRag;
            float gH; float gRo;
            vec3 gFlavor(vec3 c, vec3 a, vec3 w, float ribbon, float chunk, float marble){
                c = mix(c, a, 0.22 * w.z * marble);
                c = mix(c, a, 0.9 * w.x * ribbon);
                c = mix(c, a, 0.6 * w.y * chunk);
                return c;
            }
        `,
        fragmentColor: /* glsl */ `
            vec3 gp = vObjPos;
            float gN1 = gNoise(gp * 2.6 + 11.3);
            float gN2 = gNoise(gp * 12.0 + 3.1);
            float gN3 = gNoise(gp * 44.0);
            float gN4 = gNoise(gp * 105.0);
            // incluziuni (bucăți de fistic / ciocolată / alune amestecate în gelato)
            float gChunk = gBits(gp * 8.5 + 2.0, 0.22 * (gN2 - 0.5) + 0.08 * (gN3 - 0.5));
            // panglici de variegato, întinse de-a lungul urmelor de spatulă
            vec3 gq = gp + 0.3 * vec3(gNoise(gp * 1.5 + 3.0), gNoise(gp * 1.5 + 7.0), gNoise(gp * 1.5 + 13.0));
            float gBand = sin(gq.y * 10.0 + atan(gp.z, gp.x) * 2.0 + gN1 * 5.0);
            float gRibbon = smoothstep(0.5, 0.86, gBand) * smoothstep(0.22, 0.5, gNoise(gp * 1.9 + 5.0));
            float gMarble = smoothstep(0.35, 0.8, gN1);
            vec3 gTex = mix(uTexA, uTexB, uMix);
            vec3 gCol = mix(
                gFlavor(uColA, uAccA, uTexA, gRibbon, gChunk, gMarble),
                gFlavor(uColB, uAccB, uTexB, gRibbon, gChunk, gMarble), uMix);
            // fusta fărâmicioasă: firimituri cu goluri mai închise între ele
            float gCr1 = gNoise(gp * 21.0 + 5.0);
            float gCr2 = gNoise(gp * 52.0 + 1.0);
            float gCrumb = 0.62 * gCr1 + 0.38 * gCr2;
            gCol *= 1.0 - 0.22 * vCav;               // ton mai adânc în cute
            gCol *= 1.0 - 0.34 * vRag * smoothstep(0.56, 0.24, gCrumb);
            gCol *= 0.95 + 0.08 * gN1 + 0.03 * gN3; // variație cremoasă de ton
            diffuseColor.rgb = gCol;
            // granulație fină de gelato + urme fine de spatulă pe calotă + incluziuni în relief
            float gLat = atan(gp.y, length(gp.xz));
            float gStri = sin(atan(gp.z, gp.x) * 22.0 + gLat * 30.0 + gN1 * 7.0);
            gH = 0.0026 * gN3 + 0.0013 * gN4 + 0.0009 * gStri * smoothstep(0.25, 0.65, gN1) * (1.0 - vRag)
               + 0.006 * gTex.y * gChunk + 0.004 * gTex.x * gRibbon
               + vRag * (0.034 * gCr1 + 0.014 * gCr2);
            gRo = 0.06 * gN3 - 0.12 * gTex.x * gRibbon + 0.14 * vRag;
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

/* ------------------------------------------------------------------- sol */

/** Captator de umbră: umbra reală din shadow-map, estompată radial + o pată moale de contact sub vârf. */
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
