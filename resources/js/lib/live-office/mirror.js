/**
 * Polished marble shows what stands on it. The scene is drawn once more from below the floor into a small picture,
 * which the marble (finish.js) mixes in, a little blurred. Only strong computers do this, and only near the lobby.
 */
import * as THREE from 'three';

export function createMirror({ renderer, scene, finish }) {
    const target = new THREE.WebGLRenderTarget(16, 16, {
        type: THREE.HalfFloatType,
        generateMipmaps: true,
        minFilter: THREE.LinearMipmapLinearFilter,
        magFilter: THREE.LinearFilter,
    });
    const below = new THREE.PerspectiveCamera();
    const flip = new THREE.Matrix4().makeScale(1, -1, 1);
    const turn = new THREE.Matrix4().makeScale(-1, 1, 1);
    const half = new THREE.Matrix4().set(
        0.5,
        0,
        0,
        0.5,
        0,
        0.5,
        0,
        0.5,
        0,
        0,
        0.5,
        0.5,
        0,
        0,
        0,
        1,
    );
    const clearColor = new THREE.Color();
    finish.uniforms.officeMirror.value = target.texture;

    return {
        /** `hidden`: what must not show in the floor (the floor itself, the sky, labels). */
        draw(camera, hidden) {
            const size = renderer.getDrawingBufferSize(new THREE.Vector2());
            const [w, h] = [size.x >> 1, size.y >> 1];
            if (target.width !== w || target.height !== h) target.setSize(w, h);

            // The camera mirrored at the floor. Left and right are swapped too, so faces keep their front in front
            below.matrixAutoUpdate = false;
            below.matrixWorldAutoUpdate = false;
            below.matrixWorld
                .copy(camera.matrixWorld)
                .premultiply(flip)
                .multiply(turn);
            below.matrixWorldInverse.copy(below.matrixWorld).invert();
            below.projectionMatrix.copy(camera.projectionMatrix);
            below.projectionMatrixInverse.copy(camera.projectionMatrixInverse);
            finish.uniforms.officeMirrorPlace.value
                .copy(half)
                .multiply(below.projectionMatrix)
                .multiply(below.matrixWorldInverse);

            const shown = hidden.filter((object) => object.visible);
            for (const object of shown) object.visible = false;
            const alpha = renderer.getClearAlpha();
            renderer.getClearColor(clearColor);
            const { autoUpdate } = renderer.shadowMap;
            const { background } = scene;
            scene.background = null;
            renderer.shadowMap.autoUpdate = false;
            renderer.setClearColor(0x000000, 0);
            renderer.setRenderTarget(target);
            renderer.clear();
            renderer.render(scene, below);
            renderer.setRenderTarget(null);
            renderer.setClearColor(clearColor, alpha);
            renderer.shadowMap.autoUpdate = autoUpdate;
            scene.background = background;
            for (const object of shown) object.visible = true;
        },
        /** 0 without the picture, 1 with it. */
        strength(value) {
            finish.uniforms.officeMirrorOn.value = value;
        },
        dispose() {
            target.dispose();
        },
    };
}
