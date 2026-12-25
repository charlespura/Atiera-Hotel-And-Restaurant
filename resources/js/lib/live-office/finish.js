/**
 * How surfaces look and catch light in the Live Office.
 *
 * One material draws all furniture: each vertex says which colour, which surface (kit.js SURFACE) and which grain
 * (wood, cloth, leather, marble ...) it has. On top of three.js lighting everything reads the "floor light": a small
 * picture of the whole floor from above, painted once, that holds the glow of every lamp (red, green, blue) and the
 * soft contact shadow of every piece (alpha). That gives the hotel a hundred lamps at night for the price of one
 * texture lookup, on a phone too.
 */
import * as THREE from 'three';

/** The part of the floor the light picture covers: x, z, width, depth. */
export const LIT_AREA = { x: -43, z: -37, w: 86, d: 70 };
const PIXELS = 12; // per metre
const BRIGHTEST = 1.7; // lamp light a pixel of the picture can hold

const LIGHT_VERTEX_HEAD = /* glsl */ `
varying vec3 vOffice;
`;
const LIGHT_VERTEX = /* glsl */ `
{
    vec4 officePosition = vec4(transformed, 1.0);
    #ifdef USE_INSTANCING
    officePosition = instanceMatrix * officePosition;
    #endif
    vOffice = (modelMatrix * officePosition).xyz;
}
`;
const LIGHT_FRAGMENT_HEAD = /* glsl */ `
uniform sampler2D officeLight;
uniform vec4 officeArea;
uniform float officeLamp;
varying vec3 vOffice;
`;
const LIGHT_FRAGMENT = /* glsl */ `
{
    vec4 painted = texture2D(officeLight, (vOffice.xz - officeArea.xy) * officeArea.zw);
    vec3 facing = inverseTransformDirection(normal, viewMatrix);
    float inside = 1.0 - smoothstep(2.6, 6.5, vOffice.y);
    // Lamps hang above: tops get the most, walls and faces a good part, undersides little
    vec3 lamps = painted.rgb * painted.rgb * ${BRIGHTEST.toFixed(1)} * officeLamp * inside
        * mix(0.42, 1.0, facing.y * 0.5 + 0.5);
    float contact = 1.0 - painted.a * 0.8 * (1.0 - smoothstep(0.0, 0.85, vOffice.y));
    reflectedLight.indirectDiffuse += lamps * diffuseColor.rgb * (1.0 - 0.6 * metalnessFactor);
    float sheen = pow(1.0 - roughnessFactor, 2.0);
    reflectedLight.indirectSpecular += lamps * material.specularColorBlended * (0.25 + 1.6 * sheen);
    reflectedLight.indirectDiffuse *= contact;
    reflectedLight.indirectSpecular *= contact;
    reflectedLight.directDiffuse *= mix(1.0, contact, 0.45);
}
`;

const SOLID_VERTEX_HEAD = /* glsl */ `
attribute vec4 surface;
attribute vec4 grain;
varying vec4 vSurface;
varying vec2 vGrain;
flat varying float vLayer;
`;
const SOLID_VERTEX = /* glsl */ `
vSurface = surface;
vGrain = grain.xy / 256.0;
vLayer = grain.z;
`;
const SOLID_FRAGMENT_HEAD = /* glsl */ `
uniform mediump sampler2DArray officeGrain;
varying vec4 vSurface;
varying vec2 vGrain;
flat varying float vLayer;
float grainLight = 0.5;
`;
const SOLID_COLOR = /* glsl */ `
{
    vec3 grainColor = texture(officeGrain, vec3(vGrain, vLayer)).rgb;
    grainLight = grainColor.g;
    diffuseColor.rgb *= grainColor * 2.0;
}
`;
/** Polished floors: what stands on them shows in them, blurred a little more where the picture is darker. */
const MIRROR_HEAD = /* glsl */ `
uniform sampler2D officeMirror;
uniform mat4 officeMirrorPlace;
uniform float officeMirrorOn;
`;
const MIRROR = /* glsl */ `
if (officeMirrorOn > 0.0) {
    vec4 spot = officeMirrorPlace * vec4(vOffice.x, 0.0, vOffice.z, 1.0);
    vec2 at = spot.xy / spot.w + (normal.xy - geometryNormal.xy) * 0.02;
    vec4 seen = textureLod(officeMirror, at, 1.4) * 0.6 + textureLod(officeMirror, at, 3.2) * 0.4;
    float grazing = pow(1.0 - saturate(dot(geometryNormal, geometryViewDir)), 3.0);
    vec3 shine = seen.rgb * (0.13 + 0.6 * grazing);
    reflectedLight.indirectSpecular = mix(reflectedLight.indirectSpecular, shine, seen.a * officeMirrorOn);
}
`;
/** Tiny bumps from the light and dark of a picture (the bump mapping of three.js, for any height). */
const BUMP = /* glsl */ `
vec3 officeBump(vec3 surfaceNormal, float height, float strength) {
    vec3 across = normalize(dFdx(-vViewPosition));
    vec3 along = normalize(dFdy(-vViewPosition));
    vec3 r1 = cross(along, surfaceNormal);
    vec3 r2 = cross(surfaceNormal, across);
    float area = dot(across, r1);
    vec3 slope = sign(area) * (dFdx(height) * r1 + dFdy(height) * r2) * strength;
    return normalize(abs(area) * surfaceNormal - slope);
}
`;

/*
 * A wall that stands between the camera and its room is cut low, like in an architect's model, and rises again when the
 * view turns. `grain.w` says on which side of its room a wall stands (0 north, 1 south, 2 west, 3 east, 4 never cut).
 * Seen from close by, walls between the camera and the spot it looks at are cut too. The cut itself is the inside of
 * the wall in one colour.
 */
const CUT_VERTEX_HEAD = /* glsl */ `
uniform vec4 officeCut;
uniform vec3 officeFocus;
flat varying float vCut;
float cutAt(vec2 spot, float side) {
    if (side > 3.5) return 99.0;
    vec2 outward = side < 0.5 ? vec2(0.0, -1.0) : side < 1.5 ? vec2(0.0, 1.0)
        : side < 2.5 ? vec2(-1.0, 0.0) : vec2(1.0, 0.0);
    float viewer = dot(cameraPosition.xz - spot, outward);
    float watched = dot(officeFocus.xy - spot, outward);
    float between = smoothstep(0.0, 1.5, -viewer) * smoothstep(0.6, 2.2, watched) * officeFocus.z;
    return mix(officeCut.x, officeCut.y, max(smoothstep(-1.2, 1.2, viewer), between));
}
`;
const CUT_FRAGMENT_HEAD = /* glsl */ `
uniform vec3 officeCutColor;
flat varying float vCut;
`;

const PERSON_VERTEX_HEAD = /* glsl */ `
attribute vec4 joints;
attribute vec4 shares;
attribute float row;
attribute float part;
uniform highp sampler2D officeBones;
varying vec2 vPersonMask;
flat varying float vPart;
mat4 boneAt(float joint) {
    ivec2 at = ivec2(int(joint + 0.5) * 3, int(row + 0.5));
    vec4 a = texelFetch(officeBones, at, 0);
    vec4 b = texelFetch(officeBones, at + ivec2(1, 0), 0);
    vec4 c = texelFetch(officeBones, at + ivec2(2, 0), 0);
    return mat4(a.x, b.x, c.x, 0.0, a.y, b.y, c.y, 0.0, a.z, b.z, c.z, 0.0, a.w, b.w, c.w, 1.0);
}
`;
const PERSON_BONES = /* glsl */ `
mat4 officeSkin = boneAt(joints.x) * shares.x + boneAt(joints.y) * shares.y
    + boneAt(joints.z) * shares.z + boneAt(joints.w) * shares.w;
`;
// The masks sit in the last quarter of the bottom row of every person's picture (tools/live-office/pack_people.py)
const PERSON_MASK = /* glsl */ `
vPart = part;
vPersonMask = part < 0.5
    ? vec2(0.75 + uv.x * 0.25, 0.75 + uv.y / 0.75 * 0.125)
    : vec2(uv.x + 0.25, 0.875 + (uv.y - 0.75) * 0.5);
`;
const PERSON_FRAGMENT_HEAD = /* glsl */ `
varying vec2 vPersonMask;
flat varying float vPart;
`;
const PERSON_DISCARD = /* glsl */ `
if (vPart > 1.5 && vPart < 2.5 && texture2D(map, vPersonMask).g < 0.17) discard;
`;

/** People fade in and out as a fine grain, so they need no sorting. */
const PERSON_FADE = /* glsl */ `
if (vTint.a < 0.99 && fract(52.9829189 * fract(dot(gl_FragCoord.xy, vec2(0.06711056, 0.00583715)))) > vTint.a) discard;
`;

export function createFinish() {
    const uniforms = {
        officeLight: { value: null },
        officeArea: {
            value: new THREE.Vector4(
                LIT_AREA.x,
                LIT_AREA.z,
                1 / LIT_AREA.w,
                1 / LIT_AREA.d,
            ),
        },
        officeLamp: { value: 0 },
        officeGrain: { value: null },
        officeCut: { value: new THREE.Vector4(3.2, 0.42, 0, 0) }, // height of a whole wall and of a cut one
        officeCutColor: { value: new THREE.Color('#57493d') },
        officeMirror: { value: null }, // the scene seen from below the marble (mirror.js)
        officeMirrorPlace: { value: new THREE.Matrix4() },
        officeMirrorOn: { value: 0 },
        officeFocus: { value: new THREE.Vector3() }, // x and z the camera looks at, and how close it is (0..1)
    };

    /** Adds shader pieces after (with `=`: instead of) the named three.js chunks. */
    function teach(material, key, { vertex = {}, fragment = {}, extra = {} }) {
        const edit = (source, pieces) => {
            let out = source;
            for (const [chunk, code] of Object.entries(pieces)) {
                const include = `#include <${chunk.replace('=', '')}>`;
                if (!out.includes(include)) {
                    throw new Error(`three.js changed: no ${include}`);
                }
                out = out.replace(
                    include,
                    chunk.startsWith('=') ? code : `${include}\n${code}`,
                );
            }
            return out;
        };
        material.onBeforeCompile = (shader) => {
            Object.assign(shader.uniforms, uniforms, extra);
            shader.vertexShader = edit(shader.vertexShader, vertex);
            shader.fragmentShader = edit(shader.fragmentShader, fragment);
        };
        material.customProgramCacheKey = () => key;
        return material;
    }

    const solidPieces = {
        vertex: {
            common: LIGHT_VERTEX_HEAD + SOLID_VERTEX_HEAD,
            project_vertex: LIGHT_VERTEX + SOLID_VERTEX,
        },
        fragment: {
            common: LIGHT_FRAGMENT_HEAD + SOLID_FRAGMENT_HEAD,
            normal_pars_fragment: BUMP,
            color_fragment: SOLID_COLOR,
            '=roughnessmap_fragment':
                'float roughnessFactor = clamp(vSurface.x + (0.5 - grainLight) * 0.4, 0.04, 1.0);',
            '=metalnessmap_fragment': 'float metalnessFactor = vSurface.y;',
            // From far away the bumps are smaller than a pixel and would only flicker
            normal_fragment_maps: `{
                float fine = length(fwidth(vGrain)) * 512.0;
                normal = officeBump(normal, grainLight, (vLayer < 0.5 ? 0.6 : 1.6) * (1.0 - smoothstep(2.0, 9.0, fine)));
            }`,
            '=emissivemap_fragment':
                'totalEmissiveRadiance = diffuseColor.rgb * mix(vSurface.z, vSurface.w, officeLamp) * 1.5;',
            lights_fragment_end: LIGHT_FRAGMENT,
        },
    };

    // The same for walls, and for the glass in them
    const cutPieces = (inside) => ({
        vertex: {
            ...solidPieces.vertex,
            common: solidPieces.vertex.common + CUT_VERTEX_HEAD,
            project_vertex: `${solidPieces.vertex.project_vertex}vCut = cutAt(vOffice.xz, grain.w);\n`,
        },
        fragment: {
            ...solidPieces.fragment,
            common: solidPieces.fragment.common + CUT_FRAGMENT_HEAD,
            clipping_planes_fragment: 'if (vOffice.y > vCut) discard;',
            opaque_fragment: inside,
        },
    });

    return {
        uniforms,
        /** Furniture: everything comes from the vertices. */
        solid: teach(
            new THREE.MeshStandardMaterial({ vertexColors: true }),
            'office-solid',
            solidPieces,
        ),
        glass: teach(
            new THREE.MeshStandardMaterial({
                vertexColors: true,
                transparent: true,
                opacity: 0.2,
                depthWrite: false,
                side: THREE.DoubleSide,
            }),
            'office-glass',
            cutPieces(''),
        ),
        /** Walls and what hangs on them. */
        wall: teach(
            new THREE.MeshStandardMaterial({
                vertexColors: true,
                side: THREE.DoubleSide,
                shadowSide: THREE.BackSide, // a wall must not shade its own front
            }),
            'office-wall',
            cutPieces(
                'if (!gl_FrontFacing) gl_FragColor.rgb = officeCutColor;',
            ),
        ),
        /** Sunlight passes over the cut walls, so rooms stay bright. */
        wallShadow: teach(new THREE.MeshDepthMaterial(), 'office-wall-shadow', {
            vertex: {
                common: LIGHT_VERTEX_HEAD,
                project_vertex: LIGHT_VERTEX,
            },
            fragment: {
                common: 'varying vec3 vOffice;\n',
                clipping_planes_fragment: 'if (vOffice.y > 1.25) discard;',
            },
        }),
        /** Floors: a repeating picture tinted by the vertex colour. Marble is `polished`, a lawn is `wild`. */
        floor: (
            map,
            roughness,
            bump,
            { polished = false, wild = false } = {},
        ) =>
            teach(
                new THREE.MeshStandardMaterial({
                    map,
                    roughness,
                    vertexColors: true,
                }),
                `office-floor-${bump}-${polished}-${wild}`,
                {
                    vertex: {
                        common: LIGHT_VERTEX_HEAD,
                        project_vertex: LIGHT_VERTEX,
                    },
                    fragment: {
                        common:
                            LIGHT_FRAGMENT_HEAD + (polished ? MIRROR_HEAD : ''),
                        // A lawn is read at two sizes, so nobody sees it repeat
                        ...(wild && {
                            map_fragment:
                                'diffuseColor.rgb = (sampledDiffuseColor.rgb + texture2D(map, vMapUv.yx * 0.23 + 0.37).rgb) * 0.5;',
                        }),
                        normal_pars_fragment: BUMP,
                        normal_fragment_maps: `normal = officeBump(normal, sampledDiffuseColor.g, ${bump.toFixed(3)});`,
                        '=roughnessmap_fragment':
                            'float roughnessFactor = clamp(roughness + (0.6 - sampledDiffuseColor.g) * 0.3, 0.05, 1.0);',
                        lights_fragment_end:
                            LIGHT_FRAGMENT + (polished ? MIRROR : ''),
                    },
                },
            ),
        /** People: skin and clothes from one picture, moved by the bones in the `bones` picture. */
        person: (map, bones) => {
            const extra = { officeBones: { value: bones } };
            const material = teach(
                new THREE.MeshStandardMaterial({
                    map,
                    roughness: 0.82,
                    side: THREE.DoubleSide,
                }),
                'office-person',
                {
                    extra,
                    vertex: {
                        common: `${PERSON_VERTEX_HEAD}${LIGHT_VERTEX_HEAD}attribute vec4 tint;\nvarying vec4 vTint;\n`,
                        uv_vertex: `${PERSON_MASK}vTint = tint;\n`,
                        beginnormal_vertex: `${PERSON_BONES}objectNormal = mat3(officeSkin) * objectNormal;\n`,
                        begin_vertex:
                            'transformed = (officeSkin * vec4(transformed, 1.0)).xyz;\n',
                        project_vertex: LIGHT_VERTEX,
                    },
                    fragment: {
                        common: `${LIGHT_FRAGMENT_HEAD}${PERSON_FRAGMENT_HEAD}varying vec4 vTint;\n`,
                        map_fragment: `${PERSON_DISCARD}${PERSON_FADE}
                            if (vPart < 0.5) {
                                float cloth = sqrt(texture2D(map, vPersonMask).r);
                                diffuseColor.rgb *= mix(vec3(1.0), vTint.rgb, cloth);
                            }`,
                        '=roughnessmap_fragment':
                            'float roughnessFactor = vPart > 0.5 && vPart < 1.5 ? 0.56 : roughness;',
                        lights_fragment_end: LIGHT_FRAGMENT,
                    },
                },
            );
            const shadow = teach(
                new THREE.MeshDepthMaterial({ map }),
                'office-person-shadow',
                {
                    extra,
                    vertex: {
                        common: PERSON_VERTEX_HEAD,
                        uv_vertex: PERSON_MASK,
                        begin_vertex: `${PERSON_BONES}transformed = (officeSkin * vec4(transformed, 1.0)).xyz;\n`,
                    },
                    fragment: {
                        common: PERSON_FRAGMENT_HEAD,
                        map_fragment: PERSON_DISCARD,
                    },
                },
            );
            return { material, shadow };
        },
    };
}

/** Distance from a point to a turned rectangle, 0 inside it. */
function outside(px, pz, [x, z, w, d], sin, cos) {
    const dx = px - x;
    const dz = pz - z;
    const u = Math.abs(dx * cos - dz * sin) - w / 2;
    const v = Math.abs(dx * sin + dz * cos) - d / 2;
    return Math.hypot(Math.max(u, 0), Math.max(v, 0));
}

/**
 * Paints the floor light. `rooms` is a list of { r: [x0, z0, x1, z1], glow: [color, power] }: a lamp only lights the
 * room it stands in, so walls stop it. `glow` is the ceiling light of the corridors.
 */
export function paintFloorLight({
    rooms,
    lamps,
    footprints,
    building,
    glow = null,
}) {
    const width = LIT_AREA.w * PIXELS;
    const height = LIT_AREA.d * PIXELS;
    const light = new Float32Array(width * height * 3);
    const contact = new Float32Array(width * height);
    const region = new Uint8Array(width * height); // 0 outdoors, 1 corridors, 2+ rooms
    const column = (x) => (x - LIT_AREA.x) * PIXELS;
    const row = (z) => (z - LIT_AREA.z) * PIXELS;
    const each = (x0, z0, x1, z1, visit) => {
        const c0 = Math.max(0, Math.floor(column(x0)));
        const c1 = Math.min(width - 1, Math.ceil(column(x1)));
        const r0 = Math.max(0, Math.floor(row(z0)));
        const r1 = Math.min(height - 1, Math.ceil(row(z1)));
        for (let r = r0; r <= r1; r++) {
            const z = LIT_AREA.z + (r + 0.5) / PIXELS;
            for (let c = c0; c <= c1; c++) {
                visit(r * width + c, LIT_AREA.x + (c + 0.5) / PIXELS, z);
            }
        }
    };
    const color = new THREE.Color();
    const add = (i, amount) => {
        light[i * 3] += color.r * amount;
        light[i * 3 + 1] += color.g * amount;
        light[i * 3 + 2] += color.b * amount;
    };

    const inside = ([x0, z0, x1, z1], x, z) =>
        x >= x0 && x <= x1 && z >= z0 && z <= z1;
    each(...building, (i, x, z) => {
        if (inside(building, x, z)) region[i] = 1;
    });
    rooms.forEach(({ r, glow }, n) => {
        const [x0, z0, x1, z1] = r;
        color.set(glow[0]);
        each(x0, z0, x1, z1, (i, x, z) => {
            if (!inside(r, x, z)) return;
            region[i] = n + 2;
            // Ceiling light: even in the middle, softer along the walls
            const edge = Math.min(x - x0, x1 - x, z - z0, z1 - z);
            add(i, glow[1] * (0.62 + 0.38 * Math.min(1, edge / 2.4)));
        });
    });

    if (glow) {
        color.set(glow[0]);
        for (let i = 0; i < region.length; i++) {
            if (region[i] === 1) add(i, glow[1]);
        }
    }

    const regionAt = (x, z) => {
        const c = Math.round(column(x) - 0.5);
        const r = Math.round(row(z) - 0.5);
        return c < 0 || r < 0 || c >= width || r >= height
            ? 0
            : region[r * width + c];
    };
    for (const lamp of lamps) {
        const { x: lx, z: lz, reach, power } = lamp;
        const home = lamp.region ?? regionAt(lx, lz);
        color.set(lamp.color);
        each(lx - reach, lz - reach, lx + reach, lz + reach, (i, x, z) => {
            if (region[i] !== home) return;
            const d = Math.hypot(x - lx, z - lz) / reach;
            if (d < 1) add(i, power * (1 - d * d) ** 2);
        });
    }

    for (const print of footprints) {
        const [x, z, w, d, turn, strength] = print;
        const soft = Math.min(0.5, 0.16 + Math.min(w, d) * 0.2);
        const far = Math.hypot(w, d) / 2 + soft * 2;
        const [sin, cos] = [Math.sin(turn), Math.cos(turn)];
        each(x - far, z - far, x + far, z + far, (i, px, pz) => {
            const away = outside(px, pz, print, sin, cos) / soft;
            if (away > 2) return;
            const dark = strength * Math.exp(-away * away * 1.6);
            contact[i] = 1 - (1 - contact[i]) * (1 - dark * 0.85);
        });
    }

    const pixels = new Uint8Array(width * height * 4);
    for (let i = 0; i < width * height; i++) {
        for (let n = 0; n < 3; n++) {
            pixels[i * 4 + n] = Math.min(
                255,
                Math.round(Math.sqrt(light[i * 3 + n] / BRIGHTEST) * 255),
            );
        }
        pixels[i * 4 + 3] = Math.round(contact[i] * 255);
    }
    const texture = new THREE.DataTexture(pixels, width, height);
    texture.magFilter = THREE.LinearFilter;
    texture.minFilter = THREE.LinearFilter;
    texture.needsUpdate = true;
    return texture;
}
