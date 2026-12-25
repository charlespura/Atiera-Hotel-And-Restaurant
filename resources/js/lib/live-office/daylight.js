/**
 * Sun, sky and lamps of the Live Office. The hour is the one in Manila: the sun moves through the day, the lamps come
 * on at dusk, and the night is lit by the hotel itself.
 */
import * as THREE from 'three';

const DAY = [
    // hour, sun colour, sun strength, sky top, horizon, room light, lamps
    [0, '#93abe2', 0.95, '#0a1226', '#1d2a45', 0.2, 1],
    [5, '#93abe2', 0.95, '#0f1a33', '#2b3854', 0.22, 1],
    [6, '#ffb27a', 1.2, '#5d7fae', '#f1b98f', 0.42, 0.75],
    [7.2, '#ffe0bd', 2.4, '#6fa3d8', '#e6dccb', 0.62, 0.34],
    [10, '#fff4e4', 3.1, '#5b97d6', '#d5e3ec', 0.72, 0.22],
    [14, '#fff4e4', 3.1, '#5b97d6', '#d5e3ec', 0.72, 0.22],
    [16.4, '#ffdcae', 2.9, '#6a9dd2', '#eadcc2', 0.68, 0.32],
    [17.6, '#ff9f62', 1.9, '#5a74ae', '#f3a878', 0.46, 0.7],
    [18.4, '#c08ab0', 0.6, '#273459', '#a9737e', 0.28, 0.95],
    [19.2, '#93abe2', 0.95, '#0f1a33', '#2a3553', 0.21, 1],
    [24, '#93abe2', 0.95, '#0a1226', '#1d2a45', 0.2, 1],
];

const SKY_VERTEX = /* glsl */ `
varying vec3 vWay;
void main() {
    vWay = position;
    vec4 at = projectionMatrix * mat4(mat3(modelViewMatrix)) * vec4(position, 1.0);
    gl_Position = at.xyww;
}
`;
const SKY_FRAGMENT = /* glsl */ `
uniform vec3 top;
uniform vec3 horizon;
uniform vec3 sunColor;
uniform vec3 sunWay;
uniform float night;
varying vec3 vWay;
float dot2(vec2 p) { return fract(sin(dot(p, vec2(12.9898, 78.233))) * 43758.5453); }
void main() {
    vec3 way = normalize(vWay);
    float up = max(way.y, 0.0);
    vec3 color = mix(horizon, top, 1.0 - pow(1.0 - up, 3.2));
    float near = max(dot(way, sunWay), 0.0);
    color += sunColor * (pow(near, 6.0) * 0.12 + pow(near, 420.0) * 2.0) * (1.0 - night * 0.7);
    vec2 cell = floor(way.xz / (0.25 + way.y) * 90.0);
    color += step(0.9965, dot2(cell)) * night * smoothstep(0.05, 0.4, way.y) * 0.8;
    gl_FragColor = vec4(color, 1.0);
    #include <tonemapping_fragment>
    #include <colorspace_fragment>
}
`;

const smooth = (t) => t * t * (3 - 2 * t);

export function createDaylight({ scene, finish, light }) {
    const sun = new THREE.DirectionalLight('#ffffff', 3);
    sun.castShadow = true;
    sun.shadow.mapSize.setScalar(light ? 1024 : 2048);
    sun.shadow.bias = -0.0005;
    sun.shadow.radius = 2.2;
    scene.add(sun, sun.target);
    // A little sky light from above and warm light back from the floors
    const bounce = new THREE.HemisphereLight('#ffffff', '#c9ad86', 0.5);
    scene.add(bounce);

    const uniforms = {
        top: { value: new THREE.Color() },
        horizon: { value: new THREE.Color() },
        sunColor: { value: new THREE.Color() },
        sunWay: { value: new THREE.Vector3(0, 1, 0) },
        night: { value: 0 },
    };
    const sky = new THREE.Mesh(
        new THREE.SphereGeometry(300, 32, 20),
        new THREE.ShaderMaterial({
            uniforms,
            vertexShader: SKY_VERTEX,
            fragmentShader: SKY_FRAGMENT,
            side: THREE.BackSide,
            depthWrite: false,
        }),
    );
    sky.frustumCulled = false;
    sky.renderOrder = -1;
    scene.add(sky);
    scene.fog = new THREE.Fog('#ffffff', 150, 300);

    const way = new THREE.Vector3();
    const [a, b] = [new THREE.Color(), new THREE.Color()];
    let reach = 0;

    /** The shadow only covers what the camera looks at, so it stays sharp up close. */
    function aim(target, distance) {
        const wanted = Math.min(58, Math.max(16, distance * 0.62));
        // In steps, and snapped to the shadow's own pixels: otherwise edges crawl while the view moves
        const size = Math.ceil(wanted / 7) * 7;
        const pixel = (size * 2) / sun.shadow.mapSize.x;
        const x = Math.round(target.x / (pixel * 8)) * pixel * 8;
        const z = Math.round(target.z / (pixel * 8)) * pixel * 8;
        sun.target.position.set(x, 0, z);
        sun.position.copy(sun.target.position).addScaledVector(way, 120);
        if (size !== reach) {
            reach = size;
            Object.assign(sun.shadow.camera, {
                left: -size,
                right: size,
                top: size,
                bottom: -size,
                near: 20,
                far: 230,
            });
            sun.shadow.camera.updateProjectionMatrix();
            // Wide shadows have coarse pixels: lift them off the walls a little more
            sun.shadow.normalBias = 0.012 + pixel * 1.4;
        }
    }

    /** Sets the light for an hour of the day, 0 to 24. */
    function set(hour) {
        const next = Math.max(
            1,
            DAY.findIndex(([at]) => at > hour),
        );
        const [from, to] = [DAY[next - 1], DAY[next]];
        const t = smooth((hour - from[0]) / (to[0] - from[0]));
        const color = (n, into) =>
            into.copy(a.set(from[n])).lerp(b.set(to[n]), t);
        const number = (n) => from[n] + (to[n] - from[n]) * t;

        // East in the morning, high at noon, west in the evening; the moon stands still in the south-west
        const up = hour > 5.4 && hour < 18.6;
        const day = (Math.min(18.2, Math.max(5.8, hour)) - 5.8) / 12.4;
        const height = up ? 0.42 + Math.sin(day * Math.PI) * 0.62 : 0.95;
        const around = up ? (day - 0.5) * -2.1 : -0.7;
        way.set(
            Math.sin(around) * Math.cos(height),
            Math.sin(height),
            Math.cos(around) * Math.cos(height),
        ).normalize();

        color(1, sun.color);
        sun.intensity = number(2);
        color(3, uniforms.top.value);
        color(4, uniforms.horizon.value);
        uniforms.sunColor.value.copy(sun.color);
        uniforms.sunWay.value.copy(way);
        uniforms.night.value = Math.max(0, number(6) * 1.4 - 0.4);
        scene.fog.color.copy(uniforms.horizon.value);
        scene.environmentIntensity = number(5);
        bounce.intensity = number(5) * 0.55;
        bounce.color.copy(uniforms.top.value).lerp(b.set('#ffffff'), 0.55);
        finish.uniforms.officeLamp.value = number(6);
        reach = 0;
    }

    return {
        sun,
        sky,
        set,
        aim,
        dispose() {
            sky.geometry.dispose();
            sky.material.dispose();
            sun.dispose();
        },
    };
}
