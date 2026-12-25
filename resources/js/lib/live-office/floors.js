/**
 * Floor coverings of the Live Office: marble, oak, carpet, tiles and the ground outside. The pictures in surfaces/ are
 * painted by tools/live-office/make_surfaces.py and repeat without a seam. A tint colours each area, so one grey
 * carpet serves every department.
 */
import * as THREE from 'three';
import { surfaceUrl } from './surfaces';

/** kind => [metres one picture covers, roughness, height of the joints and the grain]. */
const KINDS = {
    marble: [4, 0.2, 0.35],
    stone: [3.6, 0.46, 0.7],
    oak: [4.8, 0.42, 1.2],
    carpet: [1, 0.98, 1.6],
    tile: [1.6, 0.26, 1.2],
    concrete: [6, 0.62, 0.8],
    asphalt: [3, 0.94, 1.8],
    paving: [3.2, 0.84, 2],
    grass: [4, 1, 3],
    deck: [2.2, 0.6, 1.6],
};

/** Collects floor areas and turns them into one mesh per covering. */
export function createFloors(finish) {
    const areas = new Map();

    return {
        /** Lays a covering from corner to corner at height `y`. `turn` lays the picture a quarter turn round. */
        lay(kind, x0, z0, x1, z1, y, tint = '#ffffff', turn = false) {
            const list = areas.get(kind) ?? [];
            areas.set(kind, list);
            list.push({ x0, z0, x1, z1, y, tint: new THREE.Color(tint), turn });
        },
        /** Loads the pictures and puts the floors in `parent`; resolves when every picture is there. */
        async build(parent, anisotropy) {
            const loader = new THREE.TextureLoader();
            await Promise.all(
                [...areas].map(async ([kind, list]) => {
                    const [metres, roughness, bump] = KINDS[kind];
                    const map = await loader.loadAsync(
                        surfaceUrl(`floor-${kind}.webp`),
                    );
                    map.wrapS = THREE.RepeatWrapping;
                    map.wrapT = THREE.RepeatWrapping;
                    map.colorSpace = THREE.SRGBColorSpace;
                    map.anisotropy = anisotropy;
                    const mesh = new THREE.Mesh(
                        sheet(list, metres),
                        finish.floor(map, roughness, bump, {
                            polished: kind === 'marble',
                            wild: kind === 'grass',
                        }),
                    );
                    mesh.receiveShadow = true;
                    mesh.name = `floor-${kind}`;
                    parent.add(mesh);
                }),
            );
        },
    };
}

function sheet(list, metres) {
    const position = [];
    const normal = [];
    const uv = [];
    const color = [];
    const index = [];
    for (const { x0, z0, x1, z1, y, tint, turn } of list) {
        const base = position.length / 3;
        for (const [x, z] of [
            [x0, z0],
            [x0, z1],
            [x1, z1],
            [x1, z0],
        ]) {
            position.push(x, y, z);
            normal.push(0, 1, 0);
            uv.push((turn ? z : x) / metres, (turn ? x : -z) / metres);
            color.push(tint.r, tint.g, tint.b);
        }
        index.push(base, base + 1, base + 2, base, base + 2, base + 3);
    }
    const geometry = new THREE.BufferGeometry();
    const set = (name, data, size) =>
        geometry.setAttribute(
            name,
            new THREE.Float32BufferAttribute(data, size),
        );
    set('position', position, 3);
    set('normal', normal, 3);
    set('uv', uv, 2);
    set('color', color, 3);
    geometry.setIndex(index);
    return geometry;
}
