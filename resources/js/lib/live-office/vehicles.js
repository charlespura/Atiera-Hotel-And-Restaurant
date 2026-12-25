/**
 * Cars of the Live Office: the hotel's own fleet and the traffic on the street. Bodies are lofts, so they have the
 * round shoulders of a real car. Every car looks towards +z and stands on the origin.
 */
import * as THREE from 'three';
import { BRASS } from './furniture';
import { Kit } from './kit';

const GLASS = '#1d262e';
const TRIM = '#1b1d20';

/** Body along the car: stations [z, half width, bottom, top]. Lofts stand up, so it is built standing and laid down. */
function hull(k, stations, color, surface, round) {
    const rings = stations.map(([z, w, low, high]) => ({
        y: z,
        w,
        d: (high - low) / 2,
        z: -(low + high) / 2,
    }));
    k.loft(rings, 0, 0, 0, color, surface, {
        round,
        sides: 28,
        tilt: Math.PI / 2,
        ground: false,
    });
}

function wheel(k, x, z, r, wide = 0.2) {
    const side = Math.sign(x);
    k.at(x, r, z, 0, () => {
        const lie = { lean: -side * (Math.PI / 2), ground: false };
        k.lathe(
            [
                [r * 0.62, 0],
                [r * 0.93, 0],
                [r, 0.03],
                [r, wide - 0.03],
                [r * 0.93, wide],
                [r * 0.62, wide],
            ],
            -side * wide * 0.5,
            0,
            0,
            '#17181a',
            'matte',
            { sides: 26, ...lie },
        );
        k.lathe(
            [
                [r * 0.64, wide * 0.72],
                [r * 0.6, wide * 0.94],
                [r * 0.52, wide * 0.8],
                [0, wide * 0.74],
            ],
            -side * wide * 0.5,
            0,
            0,
            '#b9bec3',
            'steel',
            { sides: 20, ...lie },
        );
        for (let i = 0; i < 5; i++)
            k.box(
                0.02,
                r * 1.12,
                0.05,
                side * wide * 0.36,
                -r * 0.56,
                0,
                '#d5d9dc',
                'steel',
                { tilt: (i * Math.PI) / 5, bevel: 0.006 },
            );
    });
}

function lights(k, front, back, y, x) {
    for (const side of [-1, 1]) {
        k.box(0.3, 0.12, 0.06, side * x, y, front, '#f7f4ea', 'lamp', {
            bevel: 0.02,
            turn: side * 0.35,
        });
        k.box(
            0.24,
            0.16,
            0.05,
            side * (x + 0.03),
            y + 0.05,
            back,
            '#c4262a',
            'lamp',
            { bevel: 0.015, turn: -side * 0.25 },
        );
    }
    k.box(0.42, 0.13, 0.015, 0, y - 0.24, front + 0.07, '#f4f1ea', 'satin', {
        bevel: 0.004,
    });
    k.box(0.42, 0.13, 0.015, 0, y + 0.02, back - 0.03, '#f4f1ea', 'satin', {
        bevel: 0.004,
    });
}

function shadow(k, w, d) {
    k.box(w - 0.3, 0.12, d - 0.5, 0, 0.16, 0, '#101113', 'matte', {
        bevel: 0,
        ground: false,
    });
}

export function sedan(k, color) {
    const [front, back] = [2.22, -2.24];
    shadow(k, 1.76, 4.4);
    hull(
        k,
        [
            [back, 0.7, 0.42, 0.86],
            [back + 0.12, 0.8, 0.3, 0.97],
            [-1.5, 0.88, 0.24, 1],
            [-0.4, 0.9, 0.22, 0.97],
            [0.75, 0.9, 0.22, 0.95],
            [1.5, 0.87, 0.24, 0.9],
            [front - 0.14, 0.78, 0.3, 0.76],
            [front, 0.66, 0.4, 0.66],
        ],
        color,
        'gloss',
        5,
    );
    hull(
        k,
        [
            [-1.78, 0.62, 0.86, 0.95],
            [-1.05, 0.72, 0.86, 1.4],
            [-0.35, 0.74, 0.86, 1.46],
            [0.3, 0.73, 0.86, 1.42],
            [1.15, 0.7, 0.86, 0.95],
        ],
        GLASS,
        'gloss',
        4,
    );
    hull(
        k,
        [
            [-1.2, 0.56, 1.36, 1.41],
            [-0.9, 0.64, 1.38, 1.455],
            [-0.3, 0.66, 1.4, 1.48],
            [0.16, 0.64, 1.38, 1.46],
            [0.36, 0.58, 1.37, 1.42],
        ],
        color,
        'gloss',
        4,
    );
    for (const side of [-1, 1]) {
        k.box(0.03, 0.58, 0.07, side * 0.715, 0.9, -0.36, color, 'gloss', {
            lean: side * 0.12,
        });
        k.box(0.17, 0.11, 0.09, side * 0.97, 0.96, 0.62, color, 'gloss', {
            bevel: 0.03,
        });
        for (const z of [-1.36, 1.34]) wheel(k, side * 0.82, z, 0.32);
        for (const z of [-0.62, 0.32])
            k.box(
                0.012,
                0.022,
                0.15,
                side * 0.905,
                0.79,
                z,
                '#d5d9dc',
                'steel',
                { bevel: 0 },
            );
    }
    lights(k, front - 0.1, back + 0.03, 0.62, 0.58);
    k.box(0.9, 0.1, 0.03, 0, 0.44, front - 0.015, TRIM, 'black');
}

/** The hotel's guest van, with the name of the hotel in gold along the side. */
export function van(k, color, stripe = BRASS) {
    const [front, back] = [2.4, -2.4];
    shadow(k, 1.86, 4.7);
    hull(
        k,
        [
            [back, 0.84, 0.34, 1.86],
            [back + 0.1, 0.92, 0.26, 2.02],
            [-1, 0.94, 0.24, 2.06],
            [0.7, 0.94, 0.24, 2.04],
            [1.2, 0.93, 0.24, 1.9],
            [1.62, 0.92, 0.24, 1.42],
            [2.1, 0.89, 0.26, 1.06],
            [front - 0.05, 0.82, 0.32, 0.92],
            [front, 0.72, 0.4, 0.8],
        ],
        color,
        'gloss',
        7,
    );
    for (const side of [-1, 1]) {
        k.box(0.03, 0.52, 2.5, side * 0.95, 1.24, -0.95, GLASS, 'gloss', {
            bevel: 0.01,
        });
        k.box(0.03, 0.5, 0.9, side * 0.948, 1.2, 0.83, GLASS, 'gloss', {
            bevel: 0.01,
        });
        k.box(0.02, 0.08, 4, side * 0.952, 0.98, -0.2, stripe, 'brass', {
            bevel: 0,
        });
        k.box(0.02, 0.03, 4, side * 0.952, 0.9, -0.2, stripe, 'brass', {
            bevel: 0,
        });
        k.box(0.17, 0.2, 0.09, side * 1.03, 1.16, 1.32, TRIM, 'black', {
            bevel: 0.03,
        });
        for (const z of [-1.5, 1.48]) wheel(k, side * 0.86, z, 0.34);
    }
    k.box(1.56, 0.74, 0.02, 0, 1.18, 1.43, GLASS, 'gloss', {
        tilt: -0.72,
        bevel: 0.01,
    });
    k.box(1.4, 0.56, 0.02, 0, 1.24, back - 0.004, GLASS, 'gloss', {
        bevel: 0.01,
    });
    lights(k, front - 0.06, back + 0.02, 0.66, 0.62);
    k.box(1.1, 0.14, 0.03, 0, 0.42, front - 0.005, TRIM, 'black');
}

/** A jeepney: long nose, open sides, polished steel and as much colour as fits. */
export function jeepney(k) {
    const red = '#c22f2b';
    const blue = '#1f4f9e';
    const yellow = '#f0b429';
    shadow(k, 1.9, 6);
    k.box(1.9, 0.62, 4.2, 0, 0.5, -0.95, '#cfd4d8', 'steel', { bevel: 0.04 });
    k.box(1.94, 0.12, 4.22, 0, 0.62, -0.95, red, 'gloss', { bevel: 0.02 });
    k.box(1.94, 0.1, 4.22, 0, 0.78, -0.95, yellow, 'gloss', { bevel: 0.02 });
    k.box(1.94, 0.1, 4.22, 0, 0.92, -0.95, blue, 'gloss', { bevel: 0.02 });
    k.box(1.98, 0.13, 4.7, 0, 1.92, -0.78, '#d5dade', 'steel', { bevel: 0.05 });
    k.box(1.7, 0.2, 3.9, 0, 2.05, -0.95, red, 'gloss', { bevel: 0.06 });
    for (const side of [-1, 1]) {
        for (let i = 0; i < 6; i++)
            k.box(
                0.06,
                0.86,
                0.07,
                side * 0.92,
                1.08,
                -2.95 + i * 0.8,
                i % 2 ? '#d5dade' : blue,
                'gloss',
            );
        k.box(0.36, 0.1, 3.2, side * 0.66, 0.98, -1.35, '#7c2430', 'leather', {
            bevel: 0.03,
        });
        k.box(0.28, 0.16, 0.92, side * 0.8, 0.62, 1.75, red, 'gloss', {
            bevel: 0.07,
        });
        for (const z of [-2.15, 1.75]) wheel(k, side * 0.84, z, 0.38, 0.22);
        k.ball(0.13, 0.13, 0.09, side * 0.52, 0.98, 2.47, '#fff4d8', 'lamp', {
            sides: 14,
            rings: 8,
        });
        k.box(0.2, 0.14, 0.05, side * 0.78, 0.7, -3.06, '#c4262a', 'lamp', {
            bevel: 0.01,
        });
        k.box(0.03, 0.4, 0.03, side * 0.6, 1.12, 2.1, '#d5dade', 'steel');
        k.ball(0.05, 0.08, 0.1, side * 0.6, 1.56, 2.1, '#d5dade', 'steel', {
            sides: 8,
            rings: 6,
        });
    }
    hull(
        k,
        [
            [1, 0.62, 0.55, 1.22],
            [1.6, 0.6, 0.52, 1.2],
            [2.3, 0.54, 0.5, 1.12],
            [2.44, 0.46, 0.54, 1.04],
        ],
        '#d5dade',
        'steel',
        6,
    );
    for (let i = 0; i < 6; i++)
        k.box(
            0.05,
            0.42,
            0.03,
            -0.25 + i * 0.1,
            0.56,
            2.44,
            '#aeb4b9',
            'steel',
            { bevel: 0.006 },
        );
    k.box(1.72, 0.72, 0.03, 0, 1.18, 1.08, GLASS, 'gloss', {
        tilt: -0.12,
        bevel: 0.01,
    });
    k.box(1.6, 0.27, 0.05, 0, 2.06, 1.42, yellow, 'gloss', { bevel: 0.02 });
    for (let i = 0; i < 7; i++)
        k.box(
            0.13,
            0.13,
            0.01,
            -0.54 + i * 0.18,
            2.13,
            1.45,
            i % 2 ? red : blue,
            'gloss',
            { bevel: 0 },
        );
    k.box(1.9, 0.16, 0.12, 0, 0.4, 2.52, '#d5dade', 'steel', { bevel: 0.04 });
    k.box(1.1, 0.05, 0.4, 0, 0.36, -3.2, '#d5dade', 'steel');
}

/** The hotel's delivery truck. */
export function truck(k) {
    shadow(k, 1.95, 5.6);
    k.box(2, 1.9, 3.7, 0, 0.62, -0.85, '#f1ede3', 'satin', { bevel: 0.03 });
    k.box(2.02, 0.16, 3.72, 0, 1.12, -0.85, '#22355a', 'satin', { bevel: 0 });
    hull(
        k,
        [
            [1.05, 0.93, 0.36, 1.98],
            [1.7, 0.93, 0.34, 1.96],
            [2.2, 0.9, 0.34, 1.5],
            [2.62, 0.86, 0.36, 1.12],
            [2.72, 0.78, 0.44, 1],
        ],
        '#22355a',
        'gloss',
        7,
    );
    k.box(1.6, 0.66, 0.02, 0, 1.18, 2.24, GLASS, 'gloss', {
        tilt: -0.78,
        bevel: 0.01,
    });
    for (const side of [-1, 1]) {
        k.box(0.02, 0.5, 0.66, side * 0.925, 1.24, 1.55, GLASS, 'gloss', {
            bevel: 0.01,
        });
        for (const z of [-1.9, 1.9]) wheel(k, side * 0.86, z, 0.38, 0.22);
    }
    lights(k, 2.66, -2.68, 0.66, 0.62);
}

const MAKERS = { sedan, van, jeepney, truck };

/** A car that can drive around, as one mesh. */
export function createCar(kind, site, color) {
    const k = new Kit({ light: site.light });
    MAKERS[kind](k, color);
    const mesh = new THREE.Mesh(k.geometry(), site.finish.solid);
    mesh.castShadow = true;
    mesh.receiveShadow = true;
    mesh.name = `car-${kind}`;
    return mesh;
}
