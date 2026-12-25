/**
 * Furniture of the Live Office. Every function builds one piece into a Kit, standing on the floor at the origin with
 * its front towards +z; rooms.js moves and turns it with `kit.at()`. Sizes are real ones, in metres.
 */
import { logo, WORD_WIDTH } from './logo';

export const WOOD = {
    walnut: '#7a5237',
    dark: '#4b3225',
    oak: '#c39a6b',
    pale: '#dcc09a',
    teak: '#9a6a42',
};
export const BRASS = '#d8ab55';
export const IVORY = '#f3ede1';
export const NAVY = '#22355a';
const STEEL = '#c9cdd1';
const CHARCOAL = '#2b2d31';
const LEAVES = ['#3f6b35', '#4c7a3d', '#365f33', '#5a8645'];

/** A number 0..1 that is always the same for the same piece, so the room looks lived in but never changes. */
export function luck(seed) {
    const n = Math.sin(seed * 127.1 + 311.7) * 43758.5453;
    return n - Math.floor(n);
}
const choose = (list, seed) => list[Math.floor(luck(seed) * list.length)];

/* ----- Sitting ----- */

export function officeChair(k, color = CHARCOAL) {
    for (let i = 0; i < 5; i++) {
        const a = (i / 5) * Math.PI * 2;
        k.box(
            0.05,
            0.035,
            0.3,
            Math.sin(a) * 0.15,
            0.06,
            Math.cos(a) * 0.15,
            '#3a3c40',
            'black',
            { turn: a, ground: false },
        );
        k.ball(
            0.032,
            0.032,
            0.032,
            Math.sin(a) * 0.29,
            0.032,
            Math.cos(a) * 0.29,
            '#1c1d1f',
            'satin',
            { sides: 6, rings: 4 },
        );
    }
    k.tube(0.028, 0.34, 0, 0.08, 0, '#8d9297', 'steel', {
        sides: 8,
        ground: false,
    });
    k.loft(
        [
            { y: 0, w: 0.23, d: 0.22 },
            { y: 0.03, w: 0.25, d: 0.24 },
            { y: 0.075, w: 0.245, d: 0.235 },
            { y: 0.095, w: 0.2, d: 0.19 },
        ],
        0,
        0.4,
        0.01,
        color,
        'cloth',
        { round: 4, sides: 16 },
    );
    k.box(0.05, 0.3, 0.03, 0, 0.42, -0.25, '#3a3c40', 'black', { tilt: -0.08 });
    k.loft(
        [
            { y: 0, w: 0.17, d: 0.025, z: 0.02 },
            { y: 0.06, w: 0.215, d: 0.032, z: 0.012 },
            { y: 0.3, w: 0.225, d: 0.03, z: -0.012 },
            { y: 0.46, w: 0.19, d: 0.026, z: -0.05 },
            { y: 0.49, w: 0.15, d: 0.018, z: -0.055 },
        ],
        0,
        0.55,
        -0.235,
        color,
        'cloth',
        { round: 4, sides: 16 },
    );
    for (const side of [-1, 1]) {
        k.box(0.03, 0.2, 0.035, side * 0.27, 0.46, -0.04, '#3a3c40', 'black');
        k.box(
            0.055,
            0.028,
            0.25,
            side * 0.27,
            0.655,
            -0.01,
            '#26272a',
            'satin',
        );
    }
}

/** A chair at a dining or meeting table. */
export function sideChair(k, color, legs = WOOD.dark) {
    for (const [x, z, lean] of [
        [-0.19, 0.18, 0],
        [0.19, 0.18, 0],
        [-0.18, -0.2, 0.1],
        [0.18, -0.2, 0.1],
    ]) {
        k.box(0.036, 0.42, 0.036, x, 0, z, legs, 'wood', {
            tilt: lean,
            ground: false,
        });
    }
    k.ground(0, 0, 0.42, 0.42, 0, 0.7);
    k.loft(
        [
            { y: 0, w: 0.215, d: 0.205 },
            { y: 0.035, w: 0.23, d: 0.22 },
            { y: 0.075, w: 0.215, d: 0.205 },
        ],
        0,
        0.405,
        0,
        color,
        'cloth',
        { round: 4.5, sides: 16 },
    );
    k.loft(
        [
            { y: 0, w: 0.19, d: 0.024, z: 0.01 },
            { y: 0.08, w: 0.212, d: 0.03, z: 0 },
            { y: 0.36, w: 0.2, d: 0.028, z: -0.055 },
            { y: 0.41, w: 0.165, d: 0.018, z: -0.065 },
        ],
        0,
        0.5,
        -0.215,
        color,
        'cloth',
        { round: 4, sides: 16 },
    );
}

export function barStool(k, color) {
    k.tube(0.2, 0.02, 0, 0, 0, BRASS, 'brass', { sides: 20 });
    k.tube(0.022, 0.68, 0, 0.02, 0, BRASS, 'brass', { sides: 8 });
    k.lathe(
        [
            [0.14, 0],
            [0.155, 0.012],
            [0.14, 0.024],
        ],
        0,
        0.27,
        0,
        BRASS,
        'brass',
        { sides: 16 },
    );
    k.lathe(
        [
            [0, 0],
            [0.17, 0],
            [0.19, 0.03],
            [0.18, 0.075],
            [0, 0.085],
        ],
        0,
        0.69,
        0,
        color,
        'leather',
        { sides: 18, smooth: true },
    );
}

function cushion(k, w, h, d, x, y, z, color, surface, options = {}) {
    k.loft(
        [
            { y: 0, w: w * 0.45, d: d * 0.45 },
            { y: h * 0.22, w: w * 0.5, d: d * 0.5 },
            { y: h * 0.75, w: w * 0.5, d: d * 0.5 },
            { y: h, w: w * 0.43, d: d * 0.42 },
        ],
        x,
        y,
        z,
        color,
        surface,
        { round: 6, sides: 20, ...options },
    );
}

export function sofa(
    k,
    width,
    color,
    { surface = 'cloth', pillows = [] } = {},
) {
    const depth = 0.92;
    const seats = Math.max(1, Math.round((width - 0.36) / 0.72));
    for (const x of [-1, 1]) {
        for (const z of [-1, 1]) {
            k.tube(
                0.022,
                0.12,
                x * (width / 2 - 0.1),
                0,
                z * (depth / 2 - 0.1),
                WOOD.dark,
                'wood',
                { sides: 8, ground: false },
            );
        }
    }
    k.ground(0, 0, width, depth);
    k.box(width, 0.18, depth, 0, 0.12, 0, color, surface, { bevel: 0.05 });
    k.box(width, 0.5, 0.2, 0, 0.29, -depth / 2 + 0.1, color, surface, {
        bevel: 0.07,
    });
    for (const side of [-1, 1]) {
        k.box(
            0.17,
            0.34,
            depth,
            side * (width / 2 - 0.085),
            0.27,
            0,
            color,
            surface,
            { bevel: 0.06 },
        );
    }
    const inner = width - 0.36;
    const each = inner / seats;
    for (let i = 0; i < seats; i++) {
        const x = -inner / 2 + each * (i + 0.5);
        cushion(k, each - 0.015, 0.17, 0.66, x, 0.29, 0.1, color, surface);
        cushion(k, each - 0.03, 0.16, 0.42, x, 0.62, -0.2, color, surface, {
            tilt: 1.35,
        });
    }
    pillows.forEach((tone, i) => {
        const side = i % 2 ? 1 : -1;
        cushion(
            k,
            0.4,
            0.13,
            0.4,
            side * (inner / 2 - 0.2 - Math.floor(i / 2) * 0.24),
            0.62,
            -0.02,
            tone,
            'cloth',
            { tilt: 1.2, turn: side * -0.25 },
        );
    });
}

export function armchair(k, color, surface = 'cloth') {
    for (const [x, z] of [
        [-0.26, 0.26],
        [0.26, 0.26],
        [-0.24, -0.24],
        [0.24, -0.24],
    ]) {
        k.tube(0.02, 0.2, x, 0, z, WOOD.walnut, 'wood', {
            sides: 8,
            top: 0.026,
            ground: false,
        });
    }
    k.ground(0, 0, 0.7, 0.7, 0, 0.85);
    k.loft(
        [
            { y: 0, w: 0.3, d: 0.3 },
            { y: 0.08, w: 0.345, d: 0.34 },
            { y: 0.16, w: 0.35, d: 0.345 },
        ],
        0,
        0.19,
        0,
        color,
        surface,
        { round: 4, sides: 20 },
    );
    cushion(k, 0.56, 0.14, 0.56, 0, 0.32, 0.05, color, surface);
    // One wrapped shell for the back and the arms
    for (let i = -4; i <= 4; i++) {
        const a = Math.PI + i * 0.33;
        const tall = 0.62 - Math.abs(i) * 0.075;
        k.box(
            0.16,
            tall,
            0.1,
            Math.sin(a) * 0.35,
            0.27,
            Math.cos(a) * 0.33,
            color,
            surface,
            { turn: a, bevel: 0.045, ground: false },
        );
    }
}

/* ----- Tables ----- */

export function roundTable(
    k,
    radius,
    height,
    { top = '#efe8dc', surface = 'marble', base = BRASS, foot = 'brass' } = {},
) {
    k.tube(radius * 0.56, 0.02, 0, 0, 0, base, foot, { sides: 24 });
    k.tube(0.035, height - 0.05, 0, 0.02, 0, base, foot, {
        sides: 12,
        ground: false,
    });
    k.tube(radius, 0.03, 0, height - 0.03, 0, top, surface, { sides: 32 });
}

export function coffeeTable(k, w, d) {
    for (const [x, z] of [
        [-1, -1],
        [1, -1],
        [-1, 1],
        [1, 1],
    ]) {
        k.box(
            0.025,
            0.36,
            0.025,
            x * (w / 2 - 0.04),
            0,
            z * (d / 2 - 0.04),
            BRASS,
            'brass',
            { ground: false },
        );
    }
    k.ground(0, 0, w, d, 0, 0.6);
    k.box(w - 0.06, 0.018, d - 0.06, 0, 0.12, 0, WOOD.walnut, 'lacquer');
    k.box(w, 0.035, d, 0, 0.36, 0, '#f0e9dd', 'marble', { bevel: 0.008 });
}

export function diningTable(k, seed) {
    k.tube(0.27, 0.025, 0, 0, 0, '#2c2a28', 'black', { sides: 24 });
    k.tube(0.045, 0.68, 0, 0.025, 0, '#2c2a28', 'black', {
        sides: 12,
        ground: false,
    });
    // Tablecloth that hangs a little over the edge
    k.lathe(
        [
            [0.72, 0],
            [0.7, 0.02],
            [0.68, 0.21],
            [0.665, 0.225],
            [0, 0.227],
        ],
        0,
        0.525,
        0,
        '#f4efe6',
        'cloth',
        { sides: 32, ground: false },
    );
    for (const side of [-1, 1]) {
        k.at(0, 0.752, side * 0.42, 0, () => {
            k.lathe(
                [
                    [0.05, 0],
                    [0.075, 0.004],
                    [0.13, 0.018],
                    [0.128, 0.02],
                    [0.075, 0.009],
                    [0, 0.009],
                ],
                0,
                0,
                0,
                '#fbf9f4',
                'gloss',
                { sides: 20 },
            );
            k.box(0.012, 0.004, 0.2, 0.17, 0.001, 0, STEEL, 'steel', {
                bevel: 0,
            });
            k.box(0.018, 0.004, 0.2, -0.17, 0.001, 0, STEEL, 'steel', {
                bevel: 0,
            });
            k.lathe(
                [
                    [0.03, 0],
                    [0.004, 0.006],
                    [0.004, 0.08],
                    [0.034, 0.12],
                    [0.03, 0.17],
                ],
                0.15,
                0,
                -side * 0.16,
                '#dfe9ee',
                'gloss',
                { sides: 10 },
            );
            k.box(
                0.09,
                0.05,
                0.05,
                0,
                0.012,
                0,
                choose(['#8d3b2e', '#a8542f'], seed),
                'cloth',
                { bevel: 0.012 },
            );
        });
    }
    k.lathe(
        [
            [0.035, 0],
            [0.04, 0.02],
            [0.03, 0.07],
            [0.022, 0.1],
            [0.028, 0.12],
        ],
        0,
        0.752,
        0,
        '#e9e2d6',
        'gloss',
        { sides: 12, smooth: true },
    );
    for (let i = 0; i < 7; i++) {
        const a = i * 2.4;
        k.ball(
            0.028,
            0.024,
            0.028,
            Math.sin(a) * 0.035,
            0.89 + luck(seed + i) * 0.04,
            Math.cos(a) * 0.035,
            choose(['#e9b7a4', '#f3e3d3', '#c96f55', '#e8c36a'], seed + i),
            'matte',
            { sides: 6, rings: 4 },
        );
    }
}

/* ----- Lamps ----- */

export function floorLamp(k) {
    k.tube(0.15, 0.02, 0, 0, 0, BRASS, 'brass', { sides: 20 });
    k.tube(0.011, 1.42, 0, 0.02, 0, BRASS, 'brass', {
        sides: 6,
        ground: false,
    });
    k.lathe(
        [
            [0.21, 0],
            [0.15, 0.27],
        ],
        0,
        1.34,
        0,
        '#ffe3b8',
        'lamp',
        { sides: 20 },
    );
    k.lathe(
        [
            [0.146, 0.268],
            [0.2, 0.004],
        ],
        0,
        1.34,
        0,
        '#fff0d8',
        'lamp',
        { sides: 20 },
    );
    k.lamp(0, 1.5, 0, { reach: 4.2, power: 0.9 });
}

export function tableLamp(k) {
    k.lathe(
        [
            [0.06, 0],
            [0.075, 0.03],
            [0.05, 0.1],
            [0.07, 0.17],
            [0.02, 0.23],
            [0.012, 0.3],
        ],
        0,
        0,
        0,
        '#2d4a63',
        'gloss',
        { sides: 14, smooth: true, ground: false },
    );
    k.lathe(
        [
            [0.15, 0],
            [0.105, 0.19],
        ],
        0,
        0.27,
        0,
        '#ffe3b8',
        'lamp',
        { sides: 18 },
    );
    k.lamp(0, 0.4, 0, { reach: 2.6, power: 0.55 });
}

export function deskLamp(k) {
    k.tube(0.07, 0.015, 0, 0, 0, '#2c2d30', 'black', {
        sides: 14,
        ground: false,
    });
    k.box(0.014, 0.3, 0.014, 0, 0.01, -0.03, BRASS, 'brass', { tilt: -0.3 });
    k.box(0.014, 0.014, 0.26, 0, 0.3, 0.05, BRASS, 'brass', { tilt: 0.25 });
    k.lathe(
        [
            [0.075, 0],
            [0.03, 0.07],
            [0, 0.075],
        ],
        0,
        0.22,
        0.16,
        '#2c2d30',
        'black',
        { sides: 14 },
    );
    k.lathe(
        [
            [0.066, 0.004],
            [0, 0.01],
        ],
        0,
        0.22,
        0.16,
        '#ffe9c4',
        'lamp',
        { sides: 14 },
    );
    k.lamp(0, 0.25, 0.16, { reach: 1.7, power: 0.5, halo: 0.6 });
}

/** A brass light on a wall. */
export function sconce(k) {
    k.box(0.09, 0.2, 0.03, 0, 1.55, 0.015, BRASS, 'brass');
    k.lathe(
        [
            [0.05, 0],
            [0.075, 0.16],
        ],
        0,
        1.6,
        0.11,
        '#ffe6bf',
        'lamp',
        { sides: 12 },
    );
    k.lamp(0, 1.7, 0.2, { reach: 3, power: 0.6 });
}

/* ----- Plants ----- */

function pot(k, radius, height, style) {
    const [color, surface] = {
        clay: ['#b36a45', 'stone'],
        white: ['#efece6', 'satin'],
        brass: [BRASS, 'brass'],
        slate: ['#4b4f55', 'stone'],
    }[style];
    k.lathe(
        [
            [radius * 0.72, 0],
            [radius, height],
            [radius * 0.92, height],
            [radius * 0.88, height * 0.86],
            [0, height * 0.86],
        ],
        0,
        0,
        0,
        color,
        surface,
        { sides: 22 },
    );
    k.tube(radius * 0.87, 0.01, 0, height * 0.86, 0, '#4a3526', 'stone', {
        sides: 16,
        ground: false,
    });
}

/** Kentia palm: arching fronds with many narrow leaflets. */
export function palm(k, size = 1, style = 'white') {
    pot(k, 0.2 * size, 0.34 * size, style);
    const stems = 9;
    for (let i = 0; i < stems; i++) {
        const turn = (i / stems) * Math.PI * 2 + luck(i) * 0.5;
        const rise = 1.15 + luck(i + 20) * 0.5;
        const length = (0.95 + luck(i + 5) * 0.35) * size;
        k.at(0, 0.3 * size, 0, turn, () => {
            for (let n = 3; n <= 13; n++) {
                const t = n / 13;
                const z = length * (t - 0.1 * t * t) * 0.62;
                const y = length * (rise * t - 0.75 * t * t);
                for (const side of [-1, 1]) {
                    k.leaf(
                        0.36 * size * (1.1 - Math.abs(t - 0.45)),
                        0.018 * size,
                        0,
                        y,
                        z,
                        choose(LEAVES, i * 7 + n),
                        {
                            turn: side * (1.15 - t * 0.55),
                            rise: 0.35,
                            bend: 0.8,
                            steps: 2,
                        },
                    );
                }
            }
        });
    }
}

/** Fiddle-leaf fig: a small indoor tree with big round leaves. */
export function fig(k, size = 1, style = 'white') {
    pot(k, 0.19 * size, 0.33 * size, style);
    for (const [x, z, lean, tilt] of [
        [0, 0, 0.05, 0.03],
        [0.03, 0.02, -0.12, 0.1],
    ]) {
        k.tube(
            0.016 * size,
            1.15 * size,
            x,
            0.28 * size,
            z,
            '#7b6248',
            'wood',
            { sides: 6, lean, tilt, ground: false },
        );
    }
    for (let i = 0; i < 34; i++) {
        const t = i / 34;
        const turn = i * 2.4;
        const out = 0.03 + 0.05 * luck(i);
        k.leaf(
            (0.2 + 0.13 * luck(i + 3)) * size,
            (0.07 + 0.03 * luck(i + 8)) * size,
            Math.sin(turn) * out,
            (0.62 + t * 0.85) * size,
            Math.cos(turn) * out,
            choose(LEAVES, i),
            { turn, rise: 0.55 + luck(i + 1) * 0.7, bend: 0.9, steps: 3 },
        );
    }
}

/** Snake plant: upright blades. */
export function snakePlant(k, size = 1, style = 'slate') {
    pot(k, 0.15 * size, 0.26 * size, style);
    for (let i = 0; i < 15; i++) {
        const turn = i * 2.4;
        const out = 0.09 * Math.sqrt(luck(i)) * size;
        k.leaf(
            (0.5 + 0.25 * luck(i + 2)) * size,
            0.03 * size,
            Math.sin(turn) * out,
            0.22 * size,
            Math.cos(turn) * out,
            choose(['#56733f', '#466237', '#7d8f4a'], i),
            {
                turn,
                tilt: -1.3 + luck(i + 4) * 0.22,
                rise: 0.1,
                bend: 0.12,
                steps: 3,
            },
        );
    }
}

/** Low planter box with full green, for room edges. */
export function planter(k, width, depth = 0.34, height = 0.42) {
    k.box(width, height, depth, 0, 0, 0, '#5b4637', 'wood', { bevel: 0.01 });
    k.box(
        width + 0.015,
        0.02,
        depth + 0.015,
        0,
        height - 0.015,
        0,
        BRASS,
        'brass',
        { bevel: 0.004 },
    );
    const count = Math.round(width * 26);
    for (let i = 0; i < count; i++) {
        const x = (luck(i) - 0.5) * (width - 0.1);
        const z = (luck(i + 50) - 0.5) * (depth - 0.08);
        k.leaf(
            0.2 + luck(i + 7) * 0.16,
            0.035,
            x,
            height - 0.02,
            z,
            choose(LEAVES, i),
            {
                turn: luck(i + 11) * 6.28,
                rise: 1 + luck(i + 3),
                bend: 1.2,
                steps: 2,
            },
        );
    }
}

export function vaseOfFlowers(
    k,
    tone = ['#efe3d4', '#d9836b', '#e6b6a2'],
    size = 1,
) {
    k.lathe(
        [
            [0.04, 0],
            [0.065, 0.05],
            [0.05, 0.14],
            [0.03, 0.18],
            [0.04, 0.21],
        ].map(([r, y]) => [r * size, y * size]),
        0,
        0,
        0,
        '#e8e0d2',
        'gloss',
        { sides: 14, smooth: true, ground: false },
    );
    for (let i = 0; i < 9; i++) {
        const a = i * 2.4;
        const r = 0.025 + 0.055 * luck(i);
        const y = 0.3 + 0.1 * luck(i + 9);
        k.leaf(0.2 * size, 0.012 * size, 0, 0.18 * size, 0, choose(LEAVES, i), {
            turn: a,
            rise: 1.5,
            bend: 0.8,
            steps: 2,
        });
        k.ball(
            0.032 * size,
            0.026 * size,
            0.032 * size,
            Math.sin(a) * r * size,
            y * size,
            Math.cos(a) * r * size,
            choose(tone, i),
            'matte',
            { sides: 7, rings: 5 },
        );
    }
}

/* ----- Screens and small office things ----- */

/** What a monitor shows: a window with a menu, a few lines and a small chart in the department colour. */
export function screenPicture(k, w, h, y, z, accent, seed) {
    const paint = (pw, ph, x, py, color) =>
        k.box(
            pw * w,
            ph * h,
            0.001,
            (x - 0.5 + pw / 2) * w,
            y + py * h,
            z,
            color,
            'screen',
            { bevel: 0, ground: false },
        );
    paint(1, 1, 0, 0, '#e8edf4');
    k.at(0, 0, 0.0015, 0, () => {
        paint(1, 0.09, 0, 0.91, accent);
        paint(0.17, 0.91, 0, 0, '#22314a');
    });
    k.at(0, 0, 0.003, 0, () => {
        for (let i = 0; i < 4; i++)
            paint(
                0.1,
                0.028,
                0.035,
                0.78 - i * 0.1,
                i === seed % 4 ? '#dfe8f5' : '#5d7190',
            );
        if (seed % 2) {
            for (let i = 0; i < 6; i++) {
                paint(
                    0.75,
                    0.035,
                    0.21,
                    0.78 - i * 0.12,
                    i ? '#ffffff' : '#c9d4e4',
                );
                paint(
                    0.14 + luck(seed + i) * 0.2,
                    0.018,
                    0.23,
                    0.788 - i * 0.12,
                    '#8492a8',
                );
            }
        } else {
            for (let i = 0; i < 7; i++)
                paint(
                    0.07,
                    0.1 + luck(seed * 3 + i) * 0.42,
                    0.24 + i * 0.1,
                    0.1,
                    i % 2 ? accent : '#9fb2cc',
                );
            paint(0.3, 0.05, 0.22, 0.79, '#8492a8');
        }
    });
}

export function monitor(k, accent, seed, w = 0.56) {
    const h = w * 0.58;
    k.box(0.2, 0.012, 0.16, 0, 0, 0, '#2b2d31', 'black', { ground: false });
    k.box(0.04, 0.16, 0.025, 0, 0.01, -0.03, '#2b2d31', 'black');
    k.box(w, h, 0.028, 0, 0.12, 0, '#1b1c1f', 'black', { bevel: 0.006 });
    screenPicture(k, w - 0.022, h - 0.024, 0.132, 0.0155, accent, seed);
}

function deskThings(k, w, seed) {
    // Keyboard, mouse and what people leave on their desks
    k.box(0.42, 0.016, 0.13, 0, 0, 0.17, '#e4e6e8', 'satin', { bevel: 0.005 });
    k.box(0.4, 0.006, 0.11, 0, 0.014, 0.17, '#c5c9ce', 'matte', { bevel: 0 });
    k.loft(
        [
            { y: 0, w: 0.028, d: 0.05 },
            { y: 0.018, w: 0.026, d: 0.046 },
            { y: 0.03, w: 0.014, d: 0.03 },
        ],
        0.29,
        0,
        0.18,
        '#d9dbde',
        'satin',
        { sides: 10 },
    );
    const side = seed % 2 ? 1 : -1;
    const kind = seed % 5;
    if (kind !== 1) {
        k.lathe(
            [
                [0.034, 0],
                [0.038, 0.09],
                [0.033, 0.09],
                [0.031, 0.012],
                [0, 0.012],
            ],
            side * (w / 2 - 0.16),
            0,
            -0.02,
            choose(['#f4f1ea', '#2f4d73', '#b4533c', '#d9b25f'], seed),
            'gloss',
            { sides: 14, ground: false },
        );
    }
    if (kind === 0 || kind === 3) {
        for (let i = 0; i < 4; i++) {
            k.box(
                0.21,
                0.004,
                0.297,
                -side * (w / 2 - 0.2),
                i * 0.004,
                0.06,
                '#fbfaf6',
                'matte',
                { turn: (luck(seed + i) - 0.5) * 0.3, bevel: 0 },
            );
        }
    }
    if (kind === 1 || kind === 4) {
        k.at(side * (w / 2 - 0.14), 0, -0.14, 0, () => {
            k.lathe(
                [
                    [0.035, 0],
                    [0.05, 0.07],
                    [0.044, 0.07],
                    [0, 0.06],
                ],
                0,
                0,
                0,
                '#f1ede5',
                'satin',
                { sides: 12, ground: false },
            );
            for (let i = 0; i < 9; i++)
                k.leaf(0.11, 0.018, 0, 0.055, 0, choose(LEAVES, i + seed), {
                    turn: i * 0.7,
                    rise: 1.2,
                    bend: 1.3,
                    steps: 2,
                });
        });
    }
    if (kind === 2) {
        k.box(
            0.09,
            0.12,
            0.012,
            side * (w / 2 - 0.15),
            0,
            -0.13,
            '#8a5a34',
            'wood',
            { tilt: -0.2, turn: -side * 0.4 },
        );
        for (let i = 0; i < 3; i++)
            k.box(
                0.03,
                0.2,
                0.15,
                -side * (w / 2 - 0.08 - i * 0.033),
                0,
                -0.14,
                choose(['#2f4d73', '#8c3b30', '#d8d2c4', '#39664c'], seed + i),
                'matte',
                { bevel: 0.003 },
            );
    }
}

/** A staff desk; the person sits on the +z side. */
export function workstation(k, accent, seed, w = 1.5) {
    k.box(w, 0.028, 0.75, 0, 0.717, 0, WOOD.pale, 'wood', { bevel: 0.006 });
    for (const side of [-1, 1]) {
        k.box(
            0.04,
            0.7,
            0.045,
            side * (w / 2 - 0.05),
            0.015,
            -0.28,
            '#e9eaec',
            'satin',
            { ground: false },
        );
        k.box(
            0.04,
            0.7,
            0.045,
            side * (w / 2 - 0.05),
            0.015,
            0.28,
            '#e9eaec',
            'satin',
            { ground: false },
        );
        k.box(
            0.045,
            0.02,
            0.7,
            side * (w / 2 - 0.05),
            0,
            0,
            '#d6d8db',
            'satin',
            { ground: false },
        );
    }
    k.ground(0, 0, w, 0.75, 0, 0.55);
    // Drawers, and a cloth screen towards the next row
    k.box(0.38, 0.55, 0.52, w / 2 - 0.29, 0.04, -0.02, '#eceae5', 'satin', {
        ground: false,
    });
    for (let i = 0; i < 3; i++)
        k.box(
            0.34,
            0.012,
            0.01,
            w / 2 - 0.29,
            0.19 + i * 0.17,
            0.244,
            '#8d9297',
            'steel',
            { bevel: 0 },
        );
    k.box(w, 0.36, 0.03, 0, 0.74, -0.385, accent, 'cloth', { bevel: 0.008 });
    k.at(
        (luck(seed) - 0.5) * 0.12,
        0.745,
        -0.2,
        (luck(seed + 1) - 0.5) * 0.16,
        () => monitor(k, accent, seed),
    );
    k.at(0, 0.745, 0, 0, () => deskThings(k, w, seed));
}

/** A manager's desk in walnut with a lamp and a name plate. */
export function managerDesk(k, accent, seed, w = 2) {
    k.box(w, 0.045, 0.9, 0, 0.715, 0, WOOD.walnut, 'lacquer', { bevel: 0.01 });
    k.box(w - 0.12, 0.62, 0.03, 0, 0.09, -0.36, WOOD.walnut, 'lacquer');
    for (const side of [-1, 1]) {
        k.box(
            0.46,
            0.68,
            0.76,
            side * (w / 2 - 0.27),
            0.035,
            0,
            WOOD.walnut,
            'lacquer',
        );
        k.box(0.48, 0.035, 0.78, side * (w / 2 - 0.27), 0, 0, BRASS, 'brass', {
            bevel: 0.004,
        });
        for (let i = 0; i < 3; i++)
            k.box(
                0.13,
                0.014,
                0.018,
                side * (w / 2 - 0.27),
                0.2 + i * 0.2,
                0.387,
                BRASS,
                'brass',
                { bevel: 0 },
            );
    }
    k.box(0.72, 0.006, 0.42, 0, 0.76, 0.2, '#22262c', 'leather', {
        bevel: 0.002,
    });
    k.at(-0.05, 0.76, -0.18, 0.08, () => monitor(k, accent, seed, 0.62));
    k.at(0, 0.766, 0.03, 0, () => deskThings(k, w - 0.3, 4));
    k.at(w / 2 - 0.22, 0.76, -0.22, -0.6, () => deskLamp(k));
    k.box(0.26, 0.06, 0.04, -w / 2 + 0.4, 0.76, -0.36, BRASS, 'brass', {
        bevel: 0.008,
    });
}

/* ----- Storage ----- */

const BOOKS = [
    '#7a2e2a',
    '#23405f',
    '#2f5a45',
    '#c49a4a',
    '#d9d3c6',
    '#4b3a63',
    '#8a5a34',
    '#39434d',
    '#a8553a',
];

/** Shelves full of books and a few nice things. */
export function bookshelf(
    k,
    w,
    h,
    seed = 1,
    { color = WOOD.walnut, lit = false } = {},
) {
    const d = 0.32;
    const rows = Math.round((h - 0.1) / 0.37);
    const step = (h - 0.08) / rows;
    k.box(w, h, 0.02, 0, 0, -d / 2 + 0.01, color, 'wood', { ground: false });
    for (const side of [-1, 1])
        k.box(0.03, h, d, side * (w / 2 - 0.015), 0, 0, color, 'wood');
    k.ground(0, 0, w, d);
    for (let r = 0; r <= rows; r++) {
        const y = r * step + (r ? 0 : 0.05);
        k.box(w - 0.05, 0.026, d - 0.02, 0, y, 0, color, 'wood', {
            bevel: 0.004,
            ground: false,
        });
        if (lit && r)
            k.box(
                w - 0.08,
                0.008,
                0.012,
                0,
                y - 0.009,
                d / 2 - 0.03,
                '#ffe2b0',
                'lamp',
                { bevel: 0 },
            );
        if (r === rows) break;
        let x = -w / 2 + 0.06;
        let n = 0;
        while (x < w / 2 - 0.1) {
            const roll = luck(seed * 31 + r * 17 + n * 3.3);
            if (roll > 0.9) {
                k.lathe(
                    [
                        [0.04, 0],
                        [0.06, 0.06],
                        [0.03, 0.14],
                        [0.035, 0.17],
                    ],
                    x + 0.08,
                    y + 0.026,
                    0.02,
                    choose(['#e8e0d2', '#2d4a63', BRASS], seed + n),
                    'gloss',
                    { sides: 12, smooth: true, ground: false },
                );
                x += 0.19;
            } else if (roll > 0.82) {
                x += 0.14;
            } else {
                const thick = 0.024 + luck(seed + r * 5 + n) * 0.028;
                const tall = 0.2 + luck(seed + r + n * 2.1) * 0.09;
                k.box(
                    thick,
                    Math.min(tall, step - 0.06),
                    0.19,
                    x + thick / 2,
                    y + 0.026,
                    0.02,
                    choose(BOOKS, seed + r * 13 + n),
                    'matte',
                    { bevel: 0.003, ground: false },
                );
                x += thick + 0.002;
            }
            n++;
        }
    }
}

export function filingCabinet(k, tone = '#d7dadd') {
    k.box(0.9, 1.25, 0.45, 0, 0, 0, tone, 'satin', { bevel: 0.01 });
    for (let i = 0; i < 4; i++) {
        k.box(0.84, 0.27, 0.012, 0, 0.06 + i * 0.295, 0.226, tone, 'satin', {
            bevel: 0.004,
        });
        k.box(
            0.2,
            0.018,
            0.025,
            0,
            0.23 + i * 0.295,
            0.24,
            '#7d8288',
            'steel',
            { bevel: 0.004 },
        );
        k.box(
            0.12,
            0.045,
            0.004,
            -0.26,
            0.21 + i * 0.295,
            0.234,
            '#fbfaf6',
            'matte',
            { bevel: 0 },
        );
    }
}

/** Open shelves with labelled binders. */
export function binderShelf(k, w, accent, seed = 1) {
    k.box(w, 0.04, 0.36, 0, 0, 0, WOOD.pale, 'wood');
    for (const side of [-1, 0, 1])
        k.box(
            0.025,
            1.5,
            0.36,
            side * (w / 2 - 0.0125),
            0.02,
            0,
            WOOD.pale,
            'wood',
            { ground: false },
        );
    for (let r = 0; r < 4; r++) {
        const y = 0.04 + r * 0.38;
        k.box(w, 0.025, 0.36, 0, y + 0.34, 0, WOOD.pale, 'wood', {
            ground: false,
        });
        for (let i = 0; i < Math.floor((w - 0.1) / 0.075); i++) {
            if (luck(seed + r * 9 + i) > 0.86) continue;
            const x = -w / 2 + 0.07 + i * 0.075;
            if (Math.abs(x) < 0.04) continue;
            k.box(
                0.066,
                0.29,
                0.27,
                x,
                y,
                0.02,
                luck(seed + i * 2 + r) > 0.45 ? '#e9e7e1' : accent,
                'matte',
                { bevel: 0.004, ground: false },
            );
            k.box(0.036, 0.1, 0.003, x, y + 0.13, 0.157, '#fdfcf8', 'matte', {
                bevel: 0,
            });
        }
    }
}

export function printer(k) {
    k.box(0.62, 0.6, 0.55, 0, 0, 0, '#dfe1e4', 'satin', { bevel: 0.012 });
    for (let i = 0; i < 2; i++)
        k.box(
            0.52,
            0.16,
            0.012,
            0,
            0.09 + i * 0.22,
            0.276,
            '#cfd2d6',
            'satin',
            { bevel: 0.004 },
        );
    k.box(0.64, 0.34, 0.56, 0, 0.6, 0, '#f0f1f2', 'satin', { bevel: 0.03 });
    k.box(0.44, 0.05, 0.02, 0, 0.72, 0.278, '#2b2d31', 'black', {
        bevel: 0.004,
    });
    k.box(0.36, 0.012, 0.2, 0, 0.71, 0.34, '#e9eaec', 'satin', { tilt: 0.12 });
    k.box(0.21, 0.01, 0.24, 0, 0.722, 0.34, '#fdfdfb', 'matte', {
        tilt: 0.12,
        bevel: 0,
    });
    k.box(0.5, 0.06, 0.4, 0, 0.94, -0.04, '#d7dadd', 'satin', { bevel: 0.015 });
    k.box(0.17, 0.012, 0.11, 0.2, 0.95, 0.22, '#5fa8d8', 'screen', {
        tilt: 0.5,
        bevel: 0.003,
    });
}

export function safe(k) {
    k.box(0.85, 1.15, 0.75, 0, 0, 0, '#3c4149', 'black', { bevel: 0.02 });
    k.box(0.7, 0.98, 0.03, 0, 0.09, 0.38, '#4a505a', 'black', { bevel: 0.01 });
    k.lathe(
        [
            [0.13, 0],
            [0.13, 0.012],
            [0.1, 0.03],
            [0, 0.035],
        ],
        0.05,
        0.6,
        0.395,
        STEEL,
        'steel',
        { sides: 22, tilt: Math.PI / 2, ground: false },
    );
    for (let i = 0; i < 3; i++)
        k.box(0.32, 0.018, 0.018, 0.05, 0.591, 0.45, BRASS, 'brass', {
            lean: (i * Math.PI) / 3,
        });
    k.box(0.11, 0.15, 0.02, -0.2, 0.55, 0.4, '#22252a', 'black');
    k.box(0.08, 0.035, 0.004, -0.2, 0.65, 0.412, '#7fe0a0', 'screen', {
        bevel: 0,
    });
}

/* ----- On the walls ----- */

/** A window: daylight outside by day, dark at night. */
export function windowPanel(k, w, h = 1.35, y = 0.85) {
    k.box(w + 0.12, h + 0.12, 0.05, 0, y - 0.06, 0.02, '#f7f3ea', 'satin', {
        bevel: 0.01,
    });
    k.box(w, h, 0.012, 0, y, 0.044, '#cfe4f3', 'window', { bevel: 0 });
    k.box(w, h * 0.38, 0.004, 0, y, 0.051, '#b9d3b6', 'window', { bevel: 0 });
    k.box(0.035, h, 0.03, 0, y, 0.055, '#f7f3ea', 'satin', { bevel: 0.006 });
    k.box(w, 0.035, 0.03, 0, y + h * 0.66, 0.055, '#f7f3ea', 'satin', {
        bevel: 0.006,
    });
    k.box(w + 0.2, 0.035, 0.16, 0, y - 0.09, 0.08, '#f4efe4', 'marble', {
        bevel: 0.008,
    });
}

export function curtains(k, w, h, y, color) {
    k.box(w + 0.5, 0.025, 0.025, 0, y + h, 0.13, BRASS, 'brass');
    for (const side of [-1, 1]) {
        for (let i = 0; i < 6; i++) {
            k.box(
                0.055,
                h,
                0.05,
                side * (w / 2 + 0.17 - i * 0.05),
                y,
                0.11 + (i % 2) * 0.028,
                color,
                'cloth',
                { bevel: 0.022 },
            );
        }
    }
}

export function framed(k, w, h, y, seed) {
    k.box(
        w,
        h,
        0.03,
        0,
        y,
        0.015,
        choose([WOOD.dark, BRASS, '#2b2d31'], seed),
        'wood',
        { bevel: 0.006 },
    );
    k.box(w - 0.06, h - 0.06, 0.004, 0, y + 0.03, 0.032, '#f7f3ea', 'matte', {
        bevel: 0,
    });
    // A calm landscape in flat colours
    const tones = [
        ['#c9d8dc', '#7f9ea6', '#3f6470'],
        ['#ead9bd', '#cf9b62', '#7c4a35'],
        ['#d8dcc8', '#8fa37a', '#46603f'],
    ][seed % 3];
    tones.forEach((tone, i) =>
        k.box(
            w - 0.18,
            (h - 0.18) * (1 - i * 0.32),
            0.002,
            0,
            y + 0.09,
            0.036 + i * 0.002,
            tone,
            'matte',
            { bevel: 0 },
        ),
    );
    k.ball(
        w * 0.07,
        w * 0.07,
        0.002,
        w * 0.16,
        y + h * 0.68,
        0.0425,
        '#f3e6c8',
        'matte',
        { sides: 14, rings: 6 },
    );
}

export function wallClock(k, y = 1.75, hour = 10, minute = 9, size = 0.2) {
    k.lathe(
        [
            [size, 0],
            [size, 0.03],
            [size * 0.94, 0.035],
            [size * 0.92, 0.02],
            [0, 0.02],
        ],
        0,
        y,
        0.005,
        '#2b2d31',
        'black',
        { sides: 28, tilt: Math.PI / 2 },
    );
    k.lathe(
        [
            [size * 0.92, 0],
            [0, 0.001],
        ],
        0,
        y,
        0.027,
        '#fbf9f3',
        'matte',
        { sides: 28, tilt: Math.PI / 2 },
    );
    const hand = (length, angle, thick) =>
        k.box(
            thick,
            length,
            0.004,
            (Math.sin(angle) * length) / 2,
            y + (Math.cos(angle) * length) / 2 - length / 2,
            0.032,
            '#22252a',
            'matte',
            { lean: -angle, bevel: 0 },
        );
    hand(size * 0.5, ((hour % 12) + minute / 60) * (Math.PI / 6), 0.014);
    hand(size * 0.74, minute * (Math.PI / 30), 0.009);
}

export function whiteboard(k, w, kind, accent, seed = 1) {
    const [h, y] = [1.05, 0.95];
    k.box(w, h, 0.03, 0, y, 0.015, '#b9bec4', 'steel', { bevel: 0.006 });
    const cork = kind === 'jobs';
    k.box(
        w - 0.05,
        h - 0.05,
        0.006,
        0,
        y + 0.025,
        0.031,
        cork ? '#c08e5c' : '#fbfcfd',
        cork ? 'stone' : 'gloss',
        { bevel: 0 },
    );
    k.box(w * 0.5, 0.025, 0.07, 0, y - 0.03, 0.05, '#b9bec4', 'steel');
    const note = (pw, ph, x, py, color, turn = 0) =>
        k.box(pw, ph, 0.003, x, y + py, 0.037, color, 'matte', {
            lean: turn,
            bevel: 0,
        });
    if (kind === 'jobs') {
        for (let i = 0; i < Math.floor(w / 0.32); i++) {
            const x = -w / 2 + 0.24 + i * 0.32;
            const lean = (luck(seed + i) - 0.5) * 0.09;
            note(0.21, 0.297, x, 0.56 + luck(i) * 0.05, '#fdfcf7', lean);
            note(
                0.21,
                0.297,
                x,
                0.17 + luck(i + 5) * 0.05,
                choose(['#fdfcf7', '#fbeec2', '#d9e7f5'], seed + i),
                -lean,
            );
            note(0.15, 0.03, x, 0.79 + luck(i) * 0.05, accent, lean);
        }
    } else if (kind === 'calendar') {
        for (let r = 0; r < 5; r++) {
            for (let c = 0; c < 7; c++) {
                const cw = (w - 0.2) / 7;
                const busy = luck(seed + r * 7 + c);
                note(
                    cw - 0.02,
                    0.13,
                    -w / 2 + 0.1 + cw * (c + 0.5),
                    0.72 - r * 0.15,
                    busy > 0.72
                        ? accent
                        : busy > 0.5
                          ? '#f3cf7a'
                          : busy > 0.3
                            ? '#a9cfae'
                            : '#e6ebf0',
                );
            }
        }
        note(w - 0.2, 0.05, 0, 0.9, '#33415c');
    } else {
        // A chart, a list and some arrows
        for (let i = 0; i < 6; i++)
            note(
                0.07,
                0.12 + luck(seed + i) * 0.4,
                -w / 2 + 0.22 + i * 0.12,
                0.18,
                i % 2 ? accent : '#7e93b0',
            );
        for (let i = 0; i < 5; i++)
            note(
                0.24 + luck(seed + i * 3) * (w * 0.18),
                0.018,
                w * 0.2,
                0.8 - i * 0.12,
                i ? '#4a5568' : accent,
            );
    }
}

export function wallScreen(k, w, accent, seed, y = 1.05) {
    const h = w * 0.56;
    k.box(w, h, 0.045, 0, y, 0.03, '#17181b', 'black', { bevel: 0.008 });
    screenPicture(k, w - 0.04, h - 0.04, y + 0.02, 0.054, accent, seed * 2);
}

/* ----- Hotel lobby ----- */

/** The reception desk: fluted walnut under a marble top, with a brass kick plate and light under the edge. */
export function reception(k, w) {
    k.box(w, 0.1, 0.62, 0, 0, 0, '#3a2b22', 'wood');
    k.box(w + 0.02, 0.07, 0.64, 0, 0.02, 0.01, BRASS, 'brass', {
        bevel: 0.006,
    });
    k.box(w, 0.92, 0.58, 0, 0.1, 0, WOOD.walnut, 'wood', { ground: false });
    const ribs = Math.round(w / 0.11);
    for (let i = 0; i < ribs; i++) {
        k.box(
            0.066,
            0.86,
            0.04,
            -w / 2 + (w / ribs) * (i + 0.5),
            0.12,
            0.3,
            WOOD.walnut,
            'wood',
            { bevel: 0.022, ground: false },
        );
    }
    k.box(w, 0.012, 0.02, 0, 0.985, 0.325, '#ffe0ac', 'lamp', { bevel: 0 });
    k.box(w + 0.12, 0.05, 0.76, 0, 1.02, 0.02, '#f2ece1', 'marble', {
        bevel: 0.01,
    });
    k.box(w - 0.1, 0.03, 0.42, 0, 0.74, -0.46, WOOD.walnut, 'lacquer');
    for (let x = -w / 2 + 1; x < w / 2; x += 1.7)
        k.lamp(x, 1, 0.55, { reach: 2.1, power: 0.5, halo: 0 });
}

/** The wall behind reception with the flame and the name of the hotel in lit brass. */
export function featureWall(k, w, h) {
    k.box(w, h, 0.16, 0, 0, 0, WOOD.dark, 'wood', { bevel: 0.01 });
    k.box(w + 0.1, 0.07, 0.24, 0, h, 0, BRASS, 'brass', { bevel: 0.008 });
    k.box(w + 0.06, 0.1, 0.2, 0, 0, 0, BRASS, 'brass', { bevel: 0.006 });
    const slats = Math.round(w / 0.1);
    for (let i = 0; i < slats; i++) {
        k.box(
            0.055,
            h - 0.12,
            0.035,
            -w / 2 + (w / slats) * (i + 0.5),
            0.11,
            0.09,
            WOOD.walnut,
            'wood',
            { bevel: 0.01, ground: false },
        );
    }
    k.box(5.6, 1.12, 0.03, 0, 1.14, 0.12, '#efe7d9', 'marble', { bevel: 0.01 });
    k.add(logo('flame', 0.82, 0.05), -1.98, 1.29, 0.136, BRASS, 'sign');
    k.add(logo('word', 0.5, 0.05), 0.52, 1.42, 0.136, BRASS, 'sign');
    k.lamp(0, 1.7, 0.9, { reach: 4.4, power: 0.9, halo: 0.6 });
}

export function elevator(k) {
    k.box(1.5, 2.25, 0.12, 0, 0, 0.0, BRASS, 'brass', { bevel: 0.01 });
    for (const side of [-1, 1]) {
        k.box(0.58, 2.05, 0.03, side * 0.297, 0.03, 0.06, '#d9c08a', 'brass', {
            bevel: 0.006,
            ground: false,
        });
        for (let i = 0; i < 3; i++)
            k.box(
                0.014,
                1.95,
                0.008,
                side * (0.12 + i * 0.18),
                0.08,
                0.077,
                '#8a6a32',
                'brass',
                { bevel: 0 },
            );
    }
    k.box(0.36, 0.1, 0.02, 0, 2.11, 0.066, '#17181b', 'black');
    k.box(0.05, 0.05, 0.004, 0, 2.135, 0.078, '#ffb35c', 'lamp', { bevel: 0 });
    k.box(0.1, 0.2, 0.02, 0.92, 1.05, 0.02, BRASS, 'brass');
    k.ball(0.02, 0.02, 0.008, 0.92, 1.17, 0.035, '#ffd48a', 'lamp', {
        sides: 10,
        rings: 5,
    });
}

export function woodenDoor(k, w = 0.95, plate = BRASS) {
    k.box(w + 0.16, 2.14, 0.08, 0, 0, 0.0, '#efe8da', 'satin', {
        bevel: 0.008,
        ground: false,
    });
    k.box(w, 2.05, 0.05, 0, 0, 0.03, WOOD.walnut, 'lacquer', {
        bevel: 0.006,
        ground: false,
    });
    for (const [y, h] of [
        [0.14, 0.75],
        [1.02, 0.9],
    ])
        k.box(w - 0.24, h, 0.012, 0, y, 0.056, WOOD.teak, 'lacquer', {
            bevel: 0.005,
        });
    k.box(0.12, 0.022, 0.05, w / 2 - 0.14, 1, 0.08, BRASS, 'brass');
    k.box(0.16, 0.1, 0.01, 0, 1.6, 0.066, plate, 'brass');
}

/** The brass cart of the bell staff with two suitcases. */
export function luggageCart(k) {
    k.box(1.05, 0.06, 0.58, 0, 0.14, 0, '#7c2430', 'rug', {
        bevel: 0.012,
        ground: false,
    });
    k.ground(0, 0, 1.05, 0.58, 0, 0.7);
    k.box(1.1, 0.03, 0.63, 0, 0.12, 0, BRASS, 'brass');
    for (const x of [-0.42, 0.42]) {
        for (const z of [-0.2, 0.2])
            k.tube(0.055, 0.03, x, 0.04, z, '#1d1e20', 'satin', {
                sides: 12,
                lean: Math.PI / 2,
                ground: false,
            });
        for (const z of [-0.26, 0.26])
            k.tube(0.015, 1.25, x * 1.2, 0.16, z, BRASS, 'brass', {
                sides: 8,
                ground: false,
            });
        k.box(0.03, 0.03, 0.55, x * 1.2, 1.4, 0, BRASS, 'brass');
    }
    k.box(1.02, 0.03, 0.03, 0, 1.44, 0, BRASS, 'brass');
    suitcase(k, 0.2, 0.2, 0, '#2c4763', 0.1);
    suitcase(k, -0.22, 0.2, 0.03, '#8a5a34', -0.15);
}

export function suitcase(k, x, y, z, color, turn = 0) {
    k.box(0.4, 0.56, 0.24, x, y, z, color, 'satin', { turn, bevel: 0.035 });
    for (const s of [-0.11, 0, 0.11])
        k.box(
            0.014,
            0.5,
            0.25,
            x + s * Math.cos(turn),
            y + 0.03,
            z - s * Math.sin(turn),
            color,
            'satin',
            { turn, bevel: 0.005 },
        );
    k.box(0.16, 0.022, 0.03, x, y + 0.57, z, '#22252a', 'black', { turn });
}

/** Housekeeping cart: towels on top, a laundry bag at the end. */
export function linenCart(k) {
    k.box(1, 0.82, 0.5, 0, 0.12, 0, '#e8e3d8', 'satin', {
        bevel: 0.015,
        ground: false,
    });
    k.ground(0, 0, 1.2, 0.5, 0, 0.8);
    for (let r = 0; r < 2; r++) {
        k.box(0.9, 0.3, 0.02, 0, 0.18 + r * 0.38, 0.245, '#3a3d42', 'matte', {
            bevel: 0.004,
        });
        for (let i = 0; i < 4; i++)
            for (let n = 0; n < 3; n++)
                k.box(
                    0.19,
                    0.055,
                    0.1,
                    -0.33 + i * 0.22,
                    0.19 + r * 0.38 + n * 0.06,
                    0.225,
                    i % 2 ? '#fbfaf6' : '#cfdde6',
                    'cloth',
                    { bevel: 0.02 },
                );
    }
    for (let i = 0; i < 3; i++)
        k.box(0.28, 0.07, 0.3, -0.24, 0.94 + i * 0.07, 0, '#fdfcf9', 'cloth', {
            bevel: 0.028,
        });
    for (let i = 0; i < 5; i++)
        k.tube(
            0.026,
            0.16,
            0.1 + (i % 3) * 0.08,
            0.94,
            -0.1 + Math.floor(i / 3) * 0.12,
            choose(['#7fb3d3', '#f1c96b', '#e9e4d8'], i),
            'gloss',
            { sides: 10, ground: false },
        );
    k.loft(
        [
            { y: 0, w: 0.17, d: 0.2 },
            { y: 0.3, w: 0.2, d: 0.22 },
            { y: 0.62, w: 0.17, d: 0.2 },
        ],
        0.68,
        0.24,
        0,
        '#5f7d8f',
        'cloth',
        { round: 3 },
    );
    for (const x of [-0.4, 0.4])
        for (const z of [-0.18, 0.18])
            k.tube(0.055, 0.03, x, 0.06, z, '#1d1e20', 'satin', {
                sides: 10,
                lean: Math.PI / 2,
                ground: false,
            });
}

export function rug(k, w, d, color, border) {
    k.box(w, 0.014, d, 0, 0, 0, border, 'rug', { bevel: 0.005, ground: false });
    k.box(w - 0.3, 0.004, d - 0.3, 0, 0.012, 0, color, 'rug', {
        bevel: 0,
        ground: false,
    });
    k.box(w - 0.42, 0.003, d - 0.42, 0, 0.0145, 0, border, 'rug', {
        bevel: 0,
        ground: false,
    });
    k.box(w - 0.48, 0.003, d - 0.48, 0, 0.0165, 0, color, 'rug', {
        bevel: 0,
        ground: false,
    });
}

/* ----- Kitchen and restaurant ----- */

export function stove(k, seed) {
    k.box(1.5, 0.86, 0.8, 0, 0.04, 0, STEEL, 'steel', { bevel: 0.01 });
    k.box(0.9, 0.42, 0.012, -0.24, 0.2, 0.402, '#33373c', 'black', {
        bevel: 0.006,
    });
    k.box(0.72, 0.24, 0.006, -0.24, 0.29, 0.409, '#ffb066', 'lamp', {
        bevel: 0,
    });
    k.box(0.86, 0.025, 0.035, -0.24, 0.65, 0.42, STEEL, 'steel');
    for (let i = 0; i < 6; i++)
        k.tube(0.022, 0.03, -0.6 + i * 0.24, 0.76, 0.4, '#22252a', 'black', {
            sides: 10,
            tilt: Math.PI / 2,
            ground: false,
        });
    k.box(1.46, 0.03, 0.72, 0, 0.9, 0, '#24272b', 'black', { bevel: 0.006 });
    for (const [x, z] of [
        [-0.5, -0.17],
        [0, -0.17],
        [0.5, -0.17],
        [-0.5, 0.17],
        [0, 0.17],
        [0.5, 0.17],
    ]) {
        k.lathe(
            [
                [0.1, 0],
                [0.1, 0.012],
                [0.07, 0.012],
                [0.07, 0],
            ],
            x,
            0.93,
            z,
            '#3b3f45',
            'black',
            { sides: 12, ground: false },
        );
        k.lathe(
            [
                [0.055, 0],
                [0, 0.012],
            ],
            x,
            0.93,
            z,
            luck(seed + x * 7 + z) > 0.45 ? '#5aa8ff' : '#2b2e33',
            'lamp',
            { sides: 10, ground: false },
        );
    }
    const pan = (x, z, r, h, color) => {
        k.lathe(
            [
                [r * 0.92, 0],
                [r, h],
                [r * 0.95, h],
                [r * 0.88, 0.012],
                [0, 0.012],
            ],
            x,
            0.944,
            z,
            color,
            'steel',
            { sides: 18, ground: false },
        );
        k.box(
            0.022,
            0.014,
            0.2,
            x,
            0.944 + h * 0.8,
            z + r + 0.1,
            '#22252a',
            'black',
        );
    };
    pan(-0.5, 0.17, 0.14, 0.045, '#3b3f45');
    if (seed % 2) pan(0.5, -0.12, 0.13, 0.17, STEEL);
    k.box(1.5, 0.34, 0.02, 0, 0.9, -0.39, STEEL, 'steel', { ground: false });
}

/** The extractor hood over the cooking line, with lights. */
export function hood(k, w) {
    k.wall(
        -w / 2,
        0.34,
        w / 2,
        0.34,
        0.02,
        [1.92, 2.12],
        [1.92, 2.12],
        STEEL,
        'steel',
    );
    k.box(w, 0.05, 0.75, 0, 2.12, 0, STEEL, 'steel');
    for (const side of [-1, 1])
        k.box(0.02, 0.2, 0.7, side * (w / 2), 1.92, 0, STEEL, 'steel');
    for (let x = -w / 2 + 0.6; x < w / 2; x += 1.3) {
        k.box(0.5, 0.02, 0.12, x, 1.93, 0.05, '#fff2d8', 'lamp', { bevel: 0 });
        k.lamp(x, 1.9, 0.3, {
            reach: 2.4,
            power: 0.5,
            color: '#fff0d6',
            halo: 0,
        });
    }
}

export function fridge(k) {
    k.box(1.3, 2, 0.75, 0, 0.05, 0, STEEL, 'steel', { bevel: 0.012 });
    for (const side of [-1, 1]) {
        k.box(0.62, 1.86, 0.02, side * 0.317, 0.12, 0.38, '#d6dadd', 'steel', {
            bevel: 0.008,
        });
        k.box(0.022, 0.7, 0.04, side * 0.07, 0.75, 0.41, '#8d9297', 'steel');
    }
    k.box(0.16, 0.05, 0.006, 0.38, 1.86, 0.393, '#7fd0ff', 'screen', {
        bevel: 0,
    });
}

/** Stainless worktop with chopping boards, vegetables and bowls. */
export function worktop(k, w, seed) {
    k.box(w, 0.04, 0.72, 0, 0.86, 0, STEEL, 'steel', { bevel: 0.008 });
    k.box(w - 0.08, 0.025, 0.6, 0, 0.28, 0, STEEL, 'steel');
    for (const x of [-1, 1])
        for (const z of [-1, 1])
            k.tube(
                0.02,
                0.86,
                x * (w / 2 - 0.05),
                0,
                z * 0.31,
                STEEL,
                'steel',
                { sides: 8, ground: false },
            );
    k.ground(0, 0, w, 0.72, 0, 0.7);
    for (let i = 0; i < Math.floor(w / 0.75); i++) {
        const x = -w / 2 + 0.45 + i * 0.75;
        if ((i + seed) % 2) {
            k.box(0.42, 0.022, 0.28, x, 0.9, 0.08, WOOD.pale, 'wood');
            for (let n = 0; n < 7; n++)
                k.ball(
                    0.03,
                    0.026,
                    0.03,
                    x + (luck(seed + n) - 0.5) * 0.3,
                    0.945,
                    0.08 + (luck(seed + n * 3) - 0.5) * 0.18,
                    choose(
                        ['#d9452f', '#5f9a3f', '#eaa63a', '#7a4b8a'],
                        n + seed + i,
                    ),
                    'gloss',
                    { sides: 7, rings: 5 },
                );
        } else {
            k.lathe(
                [
                    [0.07, 0],
                    [0.14, 0.09],
                    [0.13, 0.09],
                    [0.06, 0.012],
                    [0, 0.012],
                ],
                x,
                0.9,
                0.05,
                '#f4f1ea',
                'gloss',
                { sides: 18, ground: false },
            );
            k.ball(
                0.1,
                0.04,
                0.1,
                x,
                0.965,
                0.05,
                choose(['#7ba653', '#e8d9b5', '#d98a4a'], seed + i),
                'matte',
                { sides: 10, rings: 5 },
            );
        }
        k.tube(0.09, 0.14, x + 0.1, 0.305, 0, '#aeb4b9', 'steel', {
            sides: 14,
            ground: false,
        });
    }
}

/** The pass between kitchen and restaurant, with heat lamps over the plates. */
export function pass(k, w) {
    k.box(w, 0.95, 0.46, 0, 0, 0, '#2f4a45', 'satin', { bevel: 0.01 });
    k.box(w + 0.02, 0.08, 0.5, 0, 0.02, 0.01, BRASS, 'brass', { bevel: 0.006 });
    const slats = Math.round(w / 0.13);
    for (let i = 0; i < slats; i++) {
        k.box(
            0.07,
            0.78,
            0.03,
            -w / 2 + (w / slats) * (i + 0.5),
            0.12,
            0.24,
            WOOD.walnut,
            'wood',
            { bevel: 0.008, ground: false },
        );
    }
    k.box(w + 0.06, 0.05, 0.62, 0, 0.95, 0, '#3a332d', 'marble', {
        bevel: 0.01,
    });
    k.box(w, 0.03, 0.24, 0, 1.44, 0, STEEL, 'steel', { ground: false });
    for (const side of [-1, 1])
        k.box(0.03, 0.46, 0.03, side * (w / 2 - 0.03), 1, 0, STEEL, 'steel');
    for (let x = -w / 2 + 0.7; x < w / 2 - 0.3; x += 1.15) {
        k.tube(0.006, 0.12, x, 1.32, 0, '#2b2d31', 'black', {
            sides: 5,
            ground: false,
        });
        k.lathe(
            [
                [0.1, 0],
                [0.05, 0.09],
                [0, 0.1],
            ],
            x,
            1.24,
            0,
            '#c4703c',
            'brass',
            { sides: 16 },
        );
        k.lathe(
            [
                [0.085, 0.004],
                [0, 0.03],
            ],
            x,
            1.24,
            0,
            '#ffcf8a',
            'lamp',
            { sides: 14 },
        );
        k.lamp(x, 1.2, 0, { reach: 1.5, power: 0.6, halo: 0.5 });
        if (luck(x + w) > 0.4) {
            k.lathe(
                [
                    [0.05, 0],
                    [0.075, 0.004],
                    [0.125, 0.016],
                    [0.07, 0.008],
                    [0, 0.008],
                ],
                x,
                1,
                0.02,
                '#fdfbf6',
                'gloss',
                { sides: 18, ground: false },
            );
            k.ball(
                0.055,
                0.03,
                0.05,
                x,
                1.02,
                0.02,
                choose(['#b5622f', '#d9a441', '#7f9a45'], Math.round(x * 3)),
                'matte',
                { sides: 9, rings: 5 },
            );
        }
    }
}

export function bar(k, w) {
    k.box(w, 1.05, 0.5, 0, 0, 0, NAVY, 'satin', { bevel: 0.01 });
    const panels = Math.round(w / 0.75);
    for (let i = 0; i < panels; i++) {
        const x = -w / 2 + (w / panels) * (i + 0.5);
        k.box(w / panels - 0.12, 0.74, 0.02, x, 0.18, 0.252, NAVY, 'satin', {
            bevel: 0.01,
        });
        k.box(w / panels - 0.2, 0.012, 0.012, x, 0.88, 0.265, BRASS, 'brass', {
            bevel: 0,
        });
        k.box(w / panels - 0.2, 0.012, 0.012, x, 0.22, 0.265, BRASS, 'brass', {
            bevel: 0,
        });
    }
    k.tube(0.02, w, 0, 0.18, 0.38, BRASS, 'brass', {
        sides: 8,
        lean: Math.PI / 2,
        ground: false,
    });
    k.box(w + 0.1, 0.05, 0.68, 0, 1.05, 0.03, '#26231f', 'marble', {
        bevel: 0.012,
    });
}

/** Lit glass shelves with bottles. */
export function bottleWall(k, w, h = 1.7) {
    k.box(w, h, 0.05, 0, 0.35, 0, WOOD.dark, 'wood', { ground: false });
    k.box(w, 0.35, 0.4, 0, 0, 0.15, WOOD.dark, 'wood');
    for (let r = 0; r < 4; r++) {
        const y = 0.45 + r * 0.4;
        k.box(w - 0.1, 0.3, 0.006, 0, y + 0.03, 0.03, '#ffcf8f', 'lamp', {
            bevel: 0,
        });
        k.box(w - 0.06, 0.02, 0.24, 0, y, 0.13, '#cfd8dc', 'gloss');
        for (let i = 0; i < Math.floor((w - 0.2) / 0.105); i++) {
            const x = -w / 2 + 0.15 + i * 0.105;
            const tall = 0.17 + luck(i + r * 9) * 0.09;
            const color = choose(
                [
                    '#2f5a35',
                    '#7a3b1c',
                    '#c98a35',
                    '#e9e4d6',
                    '#1f2f4a',
                    '#8c2a2a',
                ],
                i * 3 + r * 5,
            );
            k.lathe(
                [
                    [0.034, 0],
                    [0.036, tall * 0.6],
                    [0.013, tall * 0.78],
                    [0.013, tall],
                    [0, tall],
                ],
                x,
                y + 0.02,
                0.13,
                color,
                'gloss',
                { sides: 9, ground: false },
            );
        }
    }
    for (let x = -w / 2 + 0.8; x < w / 2; x += 1.4)
        k.lamp(x, 1.3, 0.6, {
            reach: 2.4,
            power: 0.55,
            color: '#ffc27a',
            halo: 0.4,
        });
}

/** Till with a screen towards the cashier (+z). */
export function till(k, w) {
    k.box(w, 0.98, 0.6, 0, 0, 0, WOOD.walnut, 'wood', { bevel: 0.01 });
    k.box(w + 0.06, 0.045, 0.68, 0, 0.98, 0, '#f0eadf', 'marble');
    k.at(0, 1.02, -0.05, 0, () => {
        k.box(0.22, 0.02, 0.2, 0, 0, 0, '#2b2d31', 'black', { ground: false });
        k.box(0.36, 0.26, 0.03, 0, 0.06, 0, '#1b1c1f', 'black', { tilt: -0.3 });
        k.at(0, 0.06, 0.018, 0, () =>
            screenPicture(k, 0.33, 0.23, 0.02, 0.0, '#d9572b', 3),
        );
        k.box(0.09, 0.05, 0.15, 0.32, 0, 0.05, '#3a3d42', 'black');
        k.box(0.12, 0.1, 0.14, -0.33, 0, 0, '#e4e6e8', 'satin');
    });
}

/* ----- Pantry ----- */

export function pantryCounter(k, w) {
    k.box(w, 0.86, 0.6, 0, 0, 0, '#e8e3d8', 'satin', { bevel: 0.008 });
    const doors = Math.round(w / 0.6);
    for (let i = 0; i < doors; i++) {
        const x = -w / 2 + (w / doors) * (i + 0.5);
        k.box(
            w / doors - 0.02,
            0.72,
            0.016,
            x,
            0.1,
            0.304,
            '#5d7a6c',
            'satin',
            { bevel: 0.006 },
        );
        k.box(0.12, 0.014, 0.02, x, 0.74, 0.32, BRASS, 'brass', {
            bevel: 0.003,
        });
    }
    k.box(w + 0.02, 0.04, 0.64, 0, 0.86, 0, WOOD.oak, 'wood');
    // Sink, tap, coffee machine, microwave, kettle and jars
    k.box(0.5, 0.01, 0.38, -w / 2 + 0.55, 0.898, 0, '#8d9297', 'steel', {
        bevel: 0,
    });
    k.lathe(
        [
            [0.012, 0],
            [0.012, 0.28],
        ],
        -w / 2 + 0.55,
        0.9,
        -0.22,
        STEEL,
        'steel',
        { sides: 8, ground: false },
    );
    k.box(0.022, 0.022, 0.18, -w / 2 + 0.55, 1.17, -0.14, STEEL, 'steel');
    k.at(-w / 2 + 1.5, 0.9, -0.03, 0, () => {
        k.box(0.36, 0.4, 0.4, 0, 0, 0, '#26282c', 'black', {
            bevel: 0.02,
            ground: false,
        });
        k.box(0.26, 0.1, 0.02, 0, 0.27, 0.2, STEEL, 'steel');
        k.box(0.08, 0.03, 0.006, 0, 0.31, 0.213, '#7fd0ff', 'screen', {
            bevel: 0,
        });
        k.lathe(
            [
                [0.026, 0],
                [0.034, 0.06],
                [0.028, 0.06],
                [0, 0.01],
            ],
            0,
            0.03,
            0.16,
            '#fdfbf6',
            'gloss',
            { sides: 12, ground: false },
        );
    });
    k.at(w / 2 - 0.5, 0.9, -0.04, 0, () => {
        k.box(0.5, 0.29, 0.38, 0, 0, 0, '#d9dcdf', 'steel', {
            bevel: 0.012,
            ground: false,
        });
        k.box(0.34, 0.2, 0.01, -0.06, 0.045, 0.192, '#1b1c1f', 'gloss', {
            bevel: 0.004,
        });
        k.box(0.07, 0.04, 0.006, 0.18, 0.2, 0.193, '#8fe0a5', 'screen', {
            bevel: 0,
        });
    });
    for (let i = 0; i < 4; i++)
        k.tube(
            0.05,
            0.13 + luck(i) * 0.05,
            w / 2 - 1.15 - i * 0.13,
            0.9,
            -0.16,
            choose(['#e9c67a', '#8a5a34', '#f4f1ea', '#7f9a7a'], i),
            'gloss',
            { sides: 14, ground: false },
        );
}

export function wallShelf(k, w, y, seed) {
    k.box(w, 0.035, 0.24, 0, y, 0.12, WOOD.oak, 'wood');
    for (let i = 0; i < Math.floor(w / 0.16); i++) {
        const x = -w / 2 + 0.1 + i * 0.16;
        if (luck(seed + i) > 0.3)
            k.lathe(
                [
                    [0.03, 0],
                    [0.04, 0.08],
                    [0.034, 0.08],
                    [0, 0.012],
                ],
                x,
                y + 0.035,
                0.12,
                choose(['#f4f1ea', '#cf7a55', '#2f4d73', '#dfc48a'], seed + i),
                'gloss',
                { sides: 12, ground: false },
            );
    }
}

export function homeFridge(k) {
    k.box(0.72, 1.8, 0.68, 0, 0.02, 0, '#d4d8db', 'steel', { bevel: 0.02 });
    k.box(0.7, 0.006, 0.01, 0, 1.18, 0.343, '#6d7277', 'steel', { bevel: 0 });
    for (const [y, h] of [
        [1.28, 0.36],
        [0.62, 0.46],
    ])
        k.box(0.022, h, 0.035, -0.28, y, 0.365, '#8d9297', 'steel');
}

export function vending(k) {
    k.box(1, 1.85, 0.8, 0, 0, 0, '#1f3a63', 'satin', { bevel: 0.02 });
    k.box(0.68, 1.35, 0.02, -0.1, 0.36, 0.4, '#dfeaf2', 'lamp', {
        bevel: 0.004,
    });
    for (let r = 0; r < 5; r++)
        for (let c = 0; c < 6; c++)
            k.box(
                0.075,
                0.15,
                0.05,
                -0.385 + c * 0.114,
                0.42 + r * 0.25,
                0.43,
                choose(
                    [
                        '#d9452f',
                        '#eaa63a',
                        '#5f9a3f',
                        '#3b7fc4',
                        '#f4f1ea',
                        '#7a4b8a',
                    ],
                    r * 7 + c * 3,
                ),
                'gloss',
                { bevel: 0.012 },
            );
    k.box(0.14, 0.24, 0.01, 0.38, 1.15, 0.403, '#17181b', 'black');
    k.box(0.1, 0.06, 0.004, 0.38, 1.29, 0.41, '#8fe0a5', 'screen', {
        bevel: 0,
    });
    k.lamp(0, 1, 0.8, { reach: 2, power: 0.4, color: '#dcebff', halo: 0.3 });
}

export function waterCooler(k) {
    k.box(0.34, 0.95, 0.34, 0, 0, 0, '#eef0f1', 'satin', { bevel: 0.02 });
    k.box(0.22, 0.16, 0.02, 0, 0.62, 0.17, '#c5cace', 'satin');
    for (const [x, c] of [
        [-0.05, '#3b7fc4'],
        [0.05, '#c8452f'],
    ])
        k.box(0.03, 0.045, 0.03, x, 0.7, 0.19, c, 'gloss');
    k.lathe(
        [
            [0.05, 0],
            [0.135, 0.06],
            [0.14, 0.32],
            [0.12, 0.37],
            [0, 0.39],
        ],
        0,
        0.95,
        0,
        '#a9d3ec',
        'gloss',
        { sides: 20, smooth: true },
    );
}

/** The attendance kiosk: a post with a face scanner. People stand in front of it (+z). */
export function kiosk(k) {
    k.tube(0.24, 0.025, 0, 0, 0, '#2b2d31', 'black', { sides: 28 });
    k.box(0.12, 1.12, 0.06, 0, 0.02, -0.02, '#e9ebed', 'satin', {
        bevel: 0.015,
        ground: false,
    });
    k.box(0.3, 0.46, 0.035, 0, 1.08, 0.03, '#17181b', 'black', {
        tilt: -0.22,
        bevel: 0.015,
    });
    k.at(0, 0, 0, 0, () => {
        k.box(0.27, 0.42, 0.004, 0, 1.1, 0.051, '#0f7fb8', 'screen', {
            tilt: -0.22,
            bevel: 0,
        });
        k.lathe(
            [
                [0.075, 0],
                [0.085, 0.002],
                [0.095, 0],
            ],
            0,
            1.33,
            0.056,
            '#8be4ff',
            'lamp',
            { sides: 24, tilt: Math.PI / 2 - 0.22, ground: false },
        );
        k.box(0.17, 0.035, 0.004, 0, 1.15, 0.062, '#e8f7ff', 'screen', {
            tilt: -0.22,
            bevel: 0,
        });
    });
    k.lamp(0, 1.3, 0.45, {
        reach: 1.8,
        power: 0.45,
        color: '#9fdcff',
        halo: 0.5,
    });
}

/* ----- Warehouse and garage ----- */

export function carton(k, x, y, z, w, h, d, seed, turn = 0) {
    k.box(
        w,
        h,
        d,
        x,
        y,
        z,
        choose(['#c49a68', '#b98d5a', '#cda674'], seed),
        'card',
        { turn, bevel: 0.006, ground: y < 0.1 },
    );
    k.box(
        0.05,
        h * 0.004 + 0.002,
        d + 0.002,
        x,
        y + h - 0.001,
        z,
        '#d9c08a',
        'gloss',
        { turn, bevel: 0 },
    );
    k.box(
        w * 0.36,
        h * 0.3,
        0.002,
        x + Math.sin(turn) * (d / 2 + 0.001),
        y + h * 0.45,
        z + Math.cos(turn) * (d / 2 + 0.001),
        '#fbfaf6',
        'matte',
        { turn, bevel: 0 },
    );
}

/** One bay of pallet racking, open to both sides. The goods stand in it as separate pieces, so stock can go down. */
export function rack(k, length, height = 2.3) {
    const depth = 0.85;
    const bays = Math.round(length / 2.15);
    for (let i = 0; i <= bays; i++) {
        const z = -length / 2 + (length / bays) * i;
        for (const side of [-1, 1]) {
            k.box(
                0.08,
                height,
                0.07,
                side * (depth / 2),
                0,
                z,
                '#2b5a96',
                'satin',
                { bevel: 0.006 },
            );
            k.box(
                0.14,
                0.012,
                0.12,
                side * (depth / 2),
                0,
                z,
                '#8d9297',
                'steel',
                { bevel: 0 },
            );
        }
        for (let y = 0.25; y < height - 0.3; y += 0.62)
            k.box(depth, 0.03, 0.03, 0, y, z, '#2b5a96', 'satin', {
                bevel: 0,
                lean: y % 1.24 > 0.6 ? 0.55 : -0.55,
            });
    }
    for (const y of RACK_LEVELS) {
        if (!y) continue;
        for (const side of [-1, 1])
            k.box(
                0.05,
                0.1,
                length,
                side * (depth / 2),
                y - 0.1,
                0,
                '#e07b28',
                'satin',
                { bevel: 0.006 },
            );
        k.box(
            depth - 0.06,
            0.025,
            length - 0.06,
            0,
            y - 0.025,
            0,
            '#b79a72',
            'wood',
            { bevel: 0.004 },
        );
    }
}
export const RACK_LEVELS = [0, 0.86, 1.62];

export function pallet(k, y = 0) {
    for (let i = 0; i < 5; i++)
        k.box(
            1.1,
            0.022,
            0.13,
            0,
            y + 0.1,
            -0.42 + i * 0.21,
            '#b08a5c',
            'wood',
            { bevel: 0.004, ground: false },
        );
    for (const x of [-0.46, 0, 0.46])
        k.box(0.1, 0.1, 0.96, x, y, 0, '#9a764c', 'wood', {
            bevel: 0.004,
            ground: !y,
        });
}

export function sack(k, x, y, z, turn, color = '#d9ccb0') {
    k.loft(
        [
            { y: 0, w: 0.3, d: 0.19 },
            { y: 0.05, w: 0.34, d: 0.225 },
            { y: 0.12, w: 0.33, d: 0.215 },
            { y: 0.17, w: 0.26, d: 0.16 },
        ],
        x,
        y,
        z,
        color,
        'cloth',
        { turn, round: 3.4, sides: 18 },
    );
    k.box(0.22, 0.002, 0.12, x, y + 0.171, z, '#2f6a45', 'matte', {
        turn,
        bevel: 0,
    });
}

export function palletJack(k) {
    for (const x of [-0.17, 0.17])
        k.box(0.15, 0.06, 1.1, x, 0.06, 0.25, '#e0a12a', 'satin', {
            bevel: 0.012,
        });
    k.box(0.5, 0.36, 0.2, 0, 0.08, -0.38, '#e0a12a', 'satin', { bevel: 0.02 });
    k.tube(0.02, 1.05, 0, 0.35, -0.5, '#2b2d31', 'black', {
        sides: 8,
        tilt: -0.25,
        ground: false,
    });
    k.box(0.34, 0.035, 0.035, 0, 1.36, -0.76, '#2b2d31', 'black');
}

export function rollerDoor(k, w, open = 0.55) {
    k.box(w + 0.3, 0.3, 0.3, 0, 2.05, 0, '#9aa0a6', 'steel');
    for (const side of [-1, 1])
        k.box(0.1, 2.1, 0.12, side * (w / 2 + 0.05), 0, 0, '#e0a12a', 'satin');
    const slats = Math.round(((1 - open) * 2) / 0.12);
    for (let i = 0; i < slats; i++)
        k.box(
            w,
            0.11,
            0.03,
            0,
            2.05 - 0.12 * (i + 1),
            0.02,
            '#b9bec4',
            'steel',
            { bevel: 0.01, ground: false },
        );
}

export function toolBench(k) {
    k.box(1.8, 0.06, 0.7, 0, 0.84, 0, WOOD.oak, 'wood');
    for (const x of [-0.78, 0.78])
        k.box(0.5 * 0.6, 0.84, 0.6, x * 0.9, 0, 0, '#b4332b', 'satin', {
            bevel: 0.012,
        });
    for (let i = 0; i < 4; i++)
        k.box(0.24, 0.012, 0.012, 0.7, 0.18 + i * 0.18, 0.307, STEEL, 'steel', {
            bevel: 0,
        });
    k.box(1.8, 0.8, 0.03, 0, 1.0, -0.33, '#5d6670', 'satin', { ground: false });
    for (let i = 0; i < 9; i++)
        k.box(
            0.035,
            0.18 + luck(i) * 0.2,
            0.02,
            -0.76 + i * 0.19,
            1.25 + luck(i + 4) * 0.12,
            -0.3,
            choose([STEEL, '#c8452f', '#e0a12a'], i),
            'steel',
            { bevel: 0.005 },
        );
    k.box(0.3, 0.16, 0.18, -0.3, 0.9, 0.05, '#c8452f', 'satin', {
        bevel: 0.02,
    });
}

export function tires(k) {
    for (let i = 0; i < 4; i++) {
        k.lathe(
            [
                [0.19, 0],
                [0.31, 0.012],
                [0.325, 0.1],
                [0.31, 0.188],
                [0.19, 0.2],
                [0.19, 0],
            ],
            0,
            i * 0.2,
            0,
            '#26272a',
            'matte',
            { sides: 26, ground: !i },
        );
    }
}

export function cone(k) {
    k.box(0.36, 0.03, 0.36, 0, 0, 0, '#e4632a', 'satin');
    k.lathe(
        [
            [0.13, 0],
            [0.025, 0.6],
            [0, 0.6],
        ],
        0,
        0.03,
        0,
        '#e4632a',
        'satin',
        { sides: 16, ground: false },
    );
    k.lathe(
        [
            [0.102, 0],
            [0.072, 0.17],
        ],
        0,
        0.21,
        0,
        '#fbfaf6',
        'gloss',
        { sides: 16, ground: false },
    );
}

/** Letters of the hotel standing on a marble plinth. */
export function standingSign(k, size, { plinth = true } = {}) {
    const w = WORD_WIDTH * size;
    if (plinth) {
        k.box(
            w + size * 1.7,
            0.32,
            0.55,
            -size * 0.55,
            0,
            0,
            '#e9e2d6',
            'marble',
            { bevel: 0.015 },
        );
        k.box(
            w + size * 1.74,
            0.04,
            0.59,
            -size * 0.55,
            0.05,
            0,
            BRASS,
            'brass',
            { bevel: 0.006 },
        );
    }
    const y = plinth ? 0.32 : 0;
    k.add(logo('word', size, 0.14), 0, y, -0.07, BRASS, 'sign');
    k.add(
        logo('flame', size * 1.35, 0.14),
        -w / 2 - size * 0.85,
        y,
        -0.07,
        BRASS,
        'sign',
    );
}

/* ----- Hanging lights ----- */

/** A brass dome on a cord. `y` is the underside of the shade. */
export function pendant(
    k,
    y = 1.95,
    radius = 0.17,
    { power = 0.7, reach = 2.2, color = BRASS } = {},
) {
    k.tube(
        0.006,
        2.62 - y - radius,
        0,
        y + radius * 0.95,
        0,
        '#2b2d31',
        'black',
        { sides: 5, ground: false },
    );
    k.lathe(
        [
            [radius, 0],
            [radius * 0.94, radius * 0.42],
            [radius * 0.62, radius * 0.8],
            [0.018, radius],
        ],
        0,
        y,
        0,
        color,
        'brass',
        { sides: 20, smooth: true },
    );
    k.lathe(
        [
            [radius * 0.93, 0.012],
            [0, 0.03],
        ],
        0,
        y,
        0,
        '#ffe2b4',
        'lamp',
        { sides: 16 },
    );
    k.lamp(0, y, 0, { reach, power, halo: 0.55 });
}

/** A slim brass bar of light above a long table. */
export function lightBar(k, w, y = 2.05) {
    for (const x of [-w * 0.36, w * 0.36])
        k.tube(0.005, 2.62 - y, x, y, 0, '#2b2d31', 'black', {
            sides: 4,
            ground: false,
        });
    k.box(w, 0.035, 0.05, 0, y, 0, BRASS, 'brass', { bevel: 0.006 });
    k.box(w - 0.04, 0.008, 0.036, 0, y - 0.007, 0, '#fff0d4', 'lamp', {
        bevel: 0,
    });
    for (let x = -w / 2 + 0.7; x < w / 2; x += 1.5)
        k.lamp(x, y, 0, { reach: 2.6, power: 0.45, halo: 0.25 });
}

/** Rings of light over the lobby. */
export function chandelier(k) {
    for (const [r, y, x, z] of [
        [1.15, 2.35, 0, 0],
        [0.78, 2.05, 0.35, 0.2],
        [0.5, 2.55, -0.3, -0.25],
    ]) {
        k.lathe(
            [
                [r, 0],
                [r, 0.05],
                [r - 0.025, 0.05],
                [r - 0.025, 0],
                [r, 0],
            ],
            x,
            y,
            z,
            BRASS,
            'brass',
            { sides: 48 },
        );
        k.lathe(
            [
                [r - 0.026, 0.045],
                [r - 0.028, 0.006],
            ],
            x,
            y,
            z,
            '#ffe6bd',
            'lamp',
            { sides: 48 },
        );
        k.lathe(
            [
                [r - 0.001, -0.004],
                [r - 0.024, -0.004],
            ],
            x,
            y,
            z,
            '#ffe6bd',
            'lamp',
            { sides: 48 },
        );
    }
    k.lamp(0, 2.3, 0, { reach: 6, power: 0.85, halo: 1.3 });
}

/* ----- Sitting areas and halls ----- */

export function bench(k, w, color) {
    k.box(w, 0.09, 0.42, 0, 0.38, 0, color, 'leather', { bevel: 0.03 });
    k.box(w - 0.06, 0.03, 0.38, 0, 0.35, 0, BRASS, 'brass');
    for (const x of [-1, 1])
        for (const z of [-1, 1])
            k.box(
                0.028,
                0.35,
                0.028,
                x * (w / 2 - 0.12),
                0,
                z * 0.16,
                BRASS,
                'brass',
                { ground: false },
            );
    k.ground(0, 0, w, 0.42, 0, 0.7);
}

export function consoleTable(k, w, seed = 1) {
    k.box(w, 0.04, 0.36, 0, 0.8, 0, '#efe8dc', 'marble', { bevel: 0.008 });
    for (const x of [-1, 1])
        k.box(0.03, 0.8, 0.32, x * (w / 2 - 0.08), 0, 0, BRASS, 'brass', {
            ground: false,
        });
    k.box(w - 0.2, 0.025, 0.3, 0, 0.22, 0, WOOD.walnut, 'lacquer');
    k.ground(0, 0, w, 0.36, 0, 0.8);
    k.at(-w * 0.26, 0.84, 0, 0, () => tableLamp(k));
    k.at(w * 0.24, 0.84, 0, 0, () =>
        vaseOfFlowers(
            k,
            seed % 2 ? undefined : ['#f7efe2', '#e9d9c4', '#d7b98f'],
            1.15,
        ),
    );
}

/** A tree in a round marble planter with a leather seat around it: the heart of the building. */
export function treeBench(k) {
    k.lathe(
        [
            [0.98, 0],
            [0.98, 0.5],
            [0.9, 0.56],
            [0.84, 0.56],
            [0.82, 0.48],
            [0, 0.48],
        ],
        0,
        0,
        0,
        '#efe8dc',
        'marble',
        { sides: 40 },
    );
    k.lathe(
        [
            [1.38, 0],
            [1.42, 0.02],
            [1.42, 0.07],
            [1.36, 0.1],
            [1, 0.1],
        ],
        0,
        0.35,
        0,
        '#7a4b2e',
        'leather',
        { sides: 40, smooth: true, ground: false },
    );
    k.lathe(
        [
            [1.3, 0],
            [1.3, 0.34],
            [1, 0.34],
        ],
        0,
        0.01,
        0,
        WOOD.walnut,
        'wood',
        { sides: 40, ground: false },
    );
    k.lathe(
        [
            [1.31, 0],
            [1.31, 0.05],
        ],
        0,
        0.02,
        0,
        BRASS,
        'brass',
        { sides: 40, ground: false },
    );
    k.lathe(
        [
            [0.82, 0],
            [0, 0.05],
        ],
        0,
        0.5,
        0,
        '#4a3526',
        'stone',
        { sides: 24, ground: false },
    );
    for (let i = 0; i < 40; i++) {
        const a = i * 2.4;
        const r = 0.25 + 0.5 * Math.sqrt(luck(i));
        k.leaf(
            0.2 + luck(i + 3) * 0.14,
            0.04,
            Math.sin(a) * r,
            0.52,
            Math.cos(a) * r,
            choose(LEAVES, i),
            { turn: a, rise: 0.9, bend: 1.1, steps: 2 },
        );
    }
    // Olive tree: a twisting trunk, a few branches and a light crown
    let [x, z] = [0, 0];
    for (let i = 0; i < 6; i++) {
        k.tube(
            0.085 - i * 0.009,
            0.27,
            x,
            0.5 + i * 0.24,
            z,
            '#7d6a52',
            'wood',
            {
                sides: 9,
                lean: 0.12 * Math.sin(i * 1.7),
                tilt: 0.1 * Math.cos(i * 2.1),
                top: 0.076 - i * 0.009,
                ground: false,
            },
        );
        x -= 0.03 * Math.sin(i * 1.7);
        z += 0.024 * Math.cos(i * 2.1);
    }
    for (let b = 0; b < 7; b++) {
        const a = b * 0.9 + 0.3;
        k.tube(
            0.026,
            0.62,
            x + Math.sin(a) * 0.17,
            1.72 + luck(b) * 0.2,
            z + Math.cos(a) * 0.17,
            '#7d6a52',
            'wood',
            { sides: 5, turn: a, tilt: 0.75, top: 0.014, ground: false },
        );
    }
    for (let i = 0; i < (k.light ? 190 : 420); i++) {
        const a = i * 2.39996;
        const v = 1 - 2 * luck(i * 1.31);
        const out = Math.sqrt(1 - v * v) * (0.62 + 0.38 * luck(i + 9));
        const y = 2.45 + v * 0.62;
        k.leaf(
            0.17,
            0.034,
            x + Math.sin(a) * out * 0.92,
            y,
            z + Math.cos(a) * out * 0.92,
            choose(['#6f8557', '#7f9563', '#5d7549', '#8ea374'], i),
            {
                turn: a + luck(i + 2) * 2,
                tilt: luck(i + 5) - 0.5,
                rise: 0.5,
                bend: 0.9,
                steps: 2,
            },
        );
    }
}

/* ----- December ----- */

/** A parol, the star lantern of a Philippine Christmas. */
export function parol(k, size, y, z = 0) {
    const star = (r, inner, depth, color, surface) => {
        const points = [];
        for (let i = 0; i < 10; i++) {
            const a = (i * Math.PI) / 5;
            const d = i % 2 ? inner : r;
            points.push([Math.sin(a) * d, Math.cos(a) * d]);
        }
        k.plate(points, depth, 0, y, z - depth / 2, color, surface);
    };
    star(size, size * 0.46, 0.05, '#e23b34', 'lamp');
    star(size * 0.76, size * 0.35, 0.065, '#ffc94d', 'lamp');
    star(size * 0.4, size * 0.19, 0.078, '#fff1c9', 'lamp');
    k.lathe(
        [
            [size * 1.02, 0],
            [size * 1.02, 0.03],
            [size * 0.96, 0.03],
            [size * 0.96, 0],
            [size * 1.02, 0],
        ],
        0,
        y,
        z - 0.015,
        '#3fae62',
        'lamp',
        { sides: 36, tilt: Math.PI / 2 },
    );
    for (const side of [-1, 1]) {
        for (let i = 0; i < 5; i++) {
            k.box(
                0.014,
                size * 0.55,
                0.006,
                side * size * 0.58 + (i - 2) * 0.022,
                y - size * 1.36,
                z,
                i % 2 ? '#e23b34' : '#f2d9a2',
                'cloth',
                { bevel: 0, lean: side * 0.06 },
            );
        }
    }
    k.lamp(0, y, z + 0.3, {
        reach: 2.6,
        power: 0.5,
        color: '#ffb27a',
        halo: 0.9,
    });
}

export function christmasTree(k, height = 2.5) {
    k.lathe(
        [
            [0.3, 0],
            [0.34, 0.3],
            [0.3, 0.3],
            [0, 0.26],
        ],
        0,
        0,
        0,
        '#8c2430',
        'satin',
        { sides: 20 },
    );
    k.tube(0.05, height * 0.9, 0, 0.2, 0, '#5b4632', 'wood', {
        sides: 8,
        ground: false,
    });
    const count = k.light ? 260 : 620;
    for (let i = 0; i < count; i++) {
        const t = i / count;
        const tier = 1 - ((t * 7) % 1) * 0.26;
        const r = (1 - t) * 0.86 * tier + 0.05;
        const a = i * 2.39996;
        k.leaf(
            0.3 - t * 0.12,
            0.028,
            Math.sin(a) * r * 0.62,
            0.36 + t * (height - 0.45),
            Math.cos(a) * r * 0.62,
            choose(['#2f5a3a', '#28503a', '#3a6a45', '#214534'], i),
            { turn: a, rise: -0.12, bend: 0.4, steps: 2 },
        );
    }
    for (let i = 0; i < 74; i++) {
        const t = (i + 0.5) / 74;
        const a = i * 2.05;
        const r = (1 - t) * 0.82 + 0.06;
        const at = [
            Math.sin(a) * r,
            0.42 + t * (height - 0.62),
            Math.cos(a) * r,
        ];
        if (i % 2)
            k.ball(
                0.045,
                0.045,
                0.045,
                ...at,
                choose(['#c8323a', BRASS, '#e7e2d6'], i),
                'gloss',
                { sides: 9, rings: 6 },
            );
        else
            k.ball(
                0.018,
                0.018,
                0.018,
                ...at,
                choose(['#ffd98a', '#ff8d7a', '#8fd4ff', '#a5ec9c'], i),
                'lamp',
                { sides: 6, rings: 4 },
            );
    }
    parol(k, 0.2, height + 0.1);
    for (const [x, z, s, c] of [
        [0.55, 0.42, 0.26, '#22355a'],
        [0.2, 0.72, 0.2, '#c8323a'],
        [-0.42, 0.6, 0.24, '#d8ab55'],
        [-0.66, 0.2, 0.18, '#3a6a45'],
    ]) {
        k.box(s, s * 0.8, s, x, 0, z, c, 'gloss', { turn: x * 2 });
        k.box(s + 0.004, s * 0.8 + 0.004, 0.03, x, 0, z, '#f3e6c8', 'gloss', {
            turn: x * 2,
            bevel: 0,
        });
    }
    k.lamp(0, 1.2, 0.6, {
        reach: 2.8,
        power: 0.6,
        color: '#ffc58a',
        halo: 0.7,
    });
}

/* ----- For the lobby and the restaurant ----- */

/** A marble column with brass rings. */
export function column(k, height = 2.56) {
    k.box(0.62, 0.1, 0.62, 0, 0, 0, '#d9cfbe', 'marble', { bevel: 0.012 });
    k.lathe(
        [
            [0.27, 0],
            [0.27, 0.05],
            [0.235, 0.1],
        ],
        0,
        0.1,
        0,
        BRASS,
        'brass',
        { sides: 28, ground: false },
    );
    k.lathe(
        [
            [0.225, 0],
            [0.205, height - 0.42],
        ],
        0,
        0.2,
        0,
        '#f3ece0',
        'marble',
        { sides: 28, ground: false },
    );
    k.lathe(
        [
            [0.21, 0],
            [0.25, 0.05],
            [0.25, 0.09],
        ],
        0,
        height - 0.22,
        0,
        BRASS,
        'brass',
        { sides: 28 },
    );
    k.box(0.58, 0.12, 0.58, 0, height - 0.12, 0, '#efe6d8', 'marble', {
        bevel: 0.012,
    });
}

/** Brass posts with a velvet rope, along z. */
export function ropeLine(k, length) {
    const posts = Math.max(2, Math.round(length / 1.3) + 1);
    const step = length / (posts - 1);
    for (let i = 0; i < posts; i++) {
        const z = -length / 2 + step * i;
        k.lathe(
            [
                [0.15, 0],
                [0.15, 0.015],
                [0.03, 0.04],
            ],
            0,
            0,
            z,
            BRASS,
            'brass',
            { sides: 22 },
        );
        k.tube(0.02, 0.88, 0, 0.03, z, BRASS, 'brass', {
            sides: 10,
            ground: false,
        });
        k.ball(0.036, 0.036, 0.036, 0, 0.93, z, BRASS, 'brass', {
            sides: 10,
            rings: 7,
        });
        if (!i) continue;
        const parts = 7;
        for (let n = 0; n < parts; n++) {
            const drop = (t) => 0.85 - 0.62 * t * (1 - t);
            const [a, b] = [n / parts, (n + 1) / parts];
            const [y0, y1] = [drop(a), drop(b)];
            const run = step / parts;
            k.box(
                0.034,
                0.034,
                Math.hypot(run, y1 - y0) + 0.012,
                0,
                (y0 + y1) / 2 - 0.017,
                z - step + (a + b) * 0.5 * step,
                '#8c2430',
                'cloth',
                { tilt: Math.atan2(y0 - y1, run), bevel: 0.012 },
            );
        }
    }
}

/** A grand piano; the player sits on the south side (+z). */
export function piano(k) {
    const shape = [
        [-0.74, -0.68],
        [0.74, -0.68],
        [0.74, 0.1],
        [0.66, 0.42],
        [0.44, 0.7],
        [0.3, 0.98],
        [0.06, 1.14],
        [-0.24, 1.12],
        [-0.5, 0.98],
        [-0.74, 0.7],
    ];
    const black = '#141416';
    k.plate(shape, 0.3, 0, 0.98, 0, black, 'gloss', { tilt: Math.PI / 2 });
    k.plate(
        shape.map(([x, y]) => [x * 0.94, y * 0.94]),
        0.012,
        0,
        0.99,
        0,
        '#b98a45',
        'brass',
        { tilt: Math.PI / 2 },
    );
    // The lid stands open towards the room
    k.plate(shape, 0.022, 0.34, 1.5, -0.03, black, 'gloss', {
        tilt: Math.PI / 2,
        lean: -0.72,
    });
    k.box(0.02, 0.62, 0.02, 0.42, 0.98, -0.1, '#c9a35a', 'brass', {
        lean: 0.25,
    });
    k.box(1.42, 0.05, 0.24, 0, 0.68, 0.76, black, 'gloss', { bevel: 0.012 });
    k.box(1.24, 0.024, 0.15, 0, 0.73, 0.78, '#fbfaf4', 'gloss', {
        bevel: 0.002,
    });
    for (let i = 0; i < 24; i++)
        if (![2, 6].includes(i % 7))
            k.box(
                0.022,
                0.018,
                0.09,
                -0.6 + i * 0.052,
                0.753,
                0.75,
                black,
                'gloss',
                { bevel: 0 },
            );
    k.box(0.7, 0.24, 0.02, 0, 1, 0.5, black, 'gloss', { tilt: -0.3 });
    for (const [x, z] of [
        [-0.6, 0.55],
        [0.6, 0.55],
        [-0.12, -0.95],
    ])
        k.tube(0.05, 0.68, x, 0, z, black, 'gloss', { sides: 12, top: 0.075 });
    k.ground(0, -0.15, 1.5, 1.8, 0, 0.8);
    k.box(0.74, 0.09, 0.34, 0, 0.4, 1.32, '#2a2320', 'leather', {
        bevel: 0.03,
    });
    for (const x of [-0.3, 0.3])
        for (const z of [1.2, 1.44])
            k.box(0.035, 0.4, 0.035, x, 0, z, black, 'gloss', {
                ground: false,
            });
    k.ground(0, 1.32, 0.74, 0.34, 0, 0.7);
}

/** Where guests are welcomed: a slim desk with a lamp and the menu. */
export function hostStand(k) {
    k.box(0.62, 1.02, 0.42, 0, 0, 0, WOOD.walnut, 'wood', { bevel: 0.012 });
    k.box(0.64, 0.06, 0.44, 0, 0.03, 0, BRASS, 'brass', { bevel: 0.006 });
    k.box(0.72, 0.04, 0.52, 0, 1.04, 0.02, WOOD.dark, 'lacquer', {
        tilt: 0.14,
    });
    k.box(0.24, 0.012, 0.33, -0.08, 1.09, 0.03, '#7c2430', 'leather', {
        tilt: 0.14,
        bevel: 0.003,
    });
    k.at(0.24, 1.07, -0.1, 0.5, () => deskLamp(k));
    k.add(logo('flame', 0.3, 0.02), 0, 0.42, 0.212, BRASS, 'sign');
}
