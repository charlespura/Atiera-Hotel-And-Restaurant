/** The soft glow around every lamp, strongest at night. All of them are one draw call. */
import * as THREE from 'three';

const VERTEX = /* glsl */ `
attribute vec4 lamp;
attribute vec3 glow;
uniform float officeLamp;
varying vec2 vAt;
varying vec3 vGlow;
void main() {
    vAt = position.xy;
    vGlow = glow * officeLamp * officeLamp;
    vec4 at = viewMatrix * vec4(lamp.xyz, 1.0);
    // A little towards the camera, so the lamp does not cut its own glow in half
    at.xyz += normalize(-at.xyz) * 0.25;
    at.xy += position.xy * lamp.w;
    gl_Position = projectionMatrix * at;
}
`;
const FRAGMENT = /* glsl */ `
varying vec2 vAt;
varying vec3 vGlow;
void main() {
    float d = length(vAt);
    if (d > 1.0) discard;
    float soft = pow(1.0 - d, 2.6) * 0.4 + pow(1.0 - d, 9.0) * 0.8;
    gl_FragColor = vec4(vGlow * soft, 1.0);
    #include <tonemapping_fragment>
    #include <colorspace_fragment>
}
`;

export function createHalos(lamps, finish) {
    const shown = lamps.filter((lamp) => lamp.halo > 0);
    const geometry = new THREE.InstancedBufferGeometry();
    geometry.setAttribute(
        'position',
        new THREE.Float32BufferAttribute(
            [-1, -1, 0, 1, -1, 0, 1, 1, 0, -1, 1, 0],
            3,
        ),
    );
    geometry.setIndex([0, 1, 2, 0, 2, 3]);
    geometry.instanceCount = shown.length;
    const color = new THREE.Color();
    geometry.setAttribute(
        'lamp',
        new THREE.InstancedBufferAttribute(
            new Float32Array(
                shown.flatMap(({ x, y, z, halo }) => [x, y, z, halo * 0.85]),
            ),
            4,
        ),
    );
    geometry.setAttribute(
        'glow',
        new THREE.InstancedBufferAttribute(
            new Float32Array(
                shown.flatMap((lamp) => {
                    color.set(lamp.color).multiplyScalar(lamp.power * 0.9);
                    return color.toArray();
                }),
            ),
            3,
        ),
    );
    const mesh = new THREE.Mesh(
        geometry,
        new THREE.ShaderMaterial({
            uniforms: { officeLamp: finish.uniforms.officeLamp },
            vertexShader: VERTEX,
            fragmentShader: FRAGMENT,
            transparent: true,
            blending: THREE.AdditiveBlending,
            depthWrite: false,
        }),
    );
    mesh.frustumCulled = false;
    mesh.renderOrder = 3;
    mesh.name = 'halos';
    return mesh;
}
