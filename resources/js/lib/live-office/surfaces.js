/**
 * Pictures the Live Office is made of (surfaces/): the grains of wood, cloth and marble, and the light of a real room
 * that every surface reflects. They are only downloaded by the Live Office page.
 */
import * as THREE from 'three';

const FILES = import.meta.glob('./surfaces/*.{webp,bin}', {
    query: '?url',
    import: 'default',
    eager: true,
});
export const surfaceUrl = (name) => FILES[`./surfaces/${name}`];

/** A picture as a texture. Weak devices get it at half the size, which takes a quarter of the memory. */
export async function loadPicture(url, light) {
    const image = await new THREE.ImageLoader().loadAsync(url);
    let source = image;
    if (light) {
        source = document.createElement('canvas');
        source.width = image.width >> 1;
        source.height = image.height >> 1;
        const pen = source.getContext('2d');
        pen.imageSmoothingQuality = 'high';
        pen.drawImage(image, 0, 0, source.width, source.height);
    }
    const texture = new THREE.Texture(source);
    texture.colorSpace = THREE.SRGBColorSpace;
    texture.needsUpdate = true;
    return texture;
}

const LAYERS = 10; // grain.webp: ten square pictures below each other

/** The grains as one texture with a layer for each (kit.js GRAINS). `light` keeps them small for a phone. */
export async function loadGrains({ light, anisotropy }) {
    const image = await new THREE.ImageLoader().loadAsync(
        surfaceUrl('grain.webp'),
    );
    const size = light ? 256 : 512;
    const canvas = document.createElement('canvas');
    canvas.width = size;
    canvas.height = size * LAYERS;
    const pen = canvas.getContext('2d', { willReadFrequently: true });
    pen.drawImage(image, 0, 0, size, size * LAYERS);
    const { data } = pen.getImageData(0, 0, size, size * LAYERS);
    const texture = new THREE.DataArrayTexture(
        new Uint8Array(data.buffer),
        size,
        size,
        LAYERS,
    );
    texture.wrapS = THREE.RepeatWrapping;
    texture.wrapT = THREE.RepeatWrapping;
    texture.magFilter = THREE.LinearFilter;
    texture.minFilter = THREE.LinearMipmapLinearFilter;
    texture.generateMipmaps = true;
    texture.anisotropy = anisotropy;
    texture.needsUpdate = true;
    return texture;
}

/** The light of a bright room (light.bin: 192 x 96 points, shared exponent), ready to be reflected. */
export async function loadRoomLight(renderer, signal) {
    const response = await fetch(surfaceUrl('light.bin'), { signal });
    if (!response.ok) throw new Error('light.bin');
    const points = new THREE.DataTexture(
        new Uint32Array(await response.arrayBuffer()),
        192,
        96,
        THREE.RGBFormat,
        THREE.UnsignedInt5999Type,
        THREE.EquirectangularReflectionMapping,
        THREE.RepeatWrapping,
        THREE.ClampToEdgeWrapping,
        THREE.LinearFilter,
        THREE.LinearFilter,
    );
    points.needsUpdate = true;
    const maker = new THREE.PMREMGenerator(renderer);
    const target = maker.fromEquirectangular(points);
    points.dispose();
    maker.dispose();
    return target;
}
