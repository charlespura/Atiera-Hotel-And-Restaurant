/**
 * Around the building: the street with its crossing, the garden, and the hotel wing behind the offices. Every window
 * of the wing is a real room of the hotel, and shows whether somebody stays in it (feed.js).
 */
import * as THREE from 'three';
import { STREET } from './floor-plan';
import { BRASS, luck, parol, planter, standingSign, WOOD } from './furniture';
import { Kit } from './kit';

const LEAVES = ['#4d7a3a', '#5c8a45', '#416b34', '#6b9650'];
const choose = (list, seed) => list[Math.floor(luck(seed) * list.length)];

/* ----- Plants outside ----- */

/** Coconut palm: a leaning ringed trunk and a crown of long fronds. */
export function coconut(k, height, seed) {
    const lean = 0.05 + luck(seed) * 0.1;
    const way = luck(seed + 1) * 6.28;
    let [x, z] = [0, 0];
    const parts = 9;
    for (let i = 0; i < parts; i++) {
        const bend = lean * (1 - i / parts) * 2;
        const [tilt, side] = [Math.cos(way) * bend, -Math.sin(way) * bend];
        k.tube(
            0.17 - i * 0.008,
            height / parts + 0.03,
            x,
            (height / parts) * i,
            z,
            i % 2 ? '#8b7a62' : '#94836a',
            'wood',
            {
                sides: 9,
                tilt,
                lean: side,
                top: 0.155 - i * 0.008,
                ground: i === 0,
            },
        );
        x += Math.sin(way) * Math.sin(bend) * (height / parts);
        z += Math.cos(way) * Math.sin(bend) * (height / parts);
    }
    const fronds = k.light ? 9 : 15;
    for (let i = 0; i < fronds; i++) {
        const turn = i * 2.4 + luck(seed + i);
        const rise = 0.95 - (i / fronds) * 0.75;
        const length = 2.3 + luck(seed + i * 3) * 0.7;
        const color = choose(LEAVES, seed + i);
        k.at(x, height - 0.05, z, turn, () => {
            k.leaf(length, 0.035, 0, 0, 0, '#7b8f4a', {
                rise,
                bend: 1.35,
                steps: 6,
            });
            const leaflets = k.light ? 7 : 13;
            for (let n = 2; n <= leaflets; n++) {
                const t = n / leaflets;
                const at = length * (t - 0.12 * 1.35 * t * t);
                const up = length * (rise * t - 1.35 * 0.62 * t * t);
                for (const side of [-1, 1]) {
                    k.leaf(
                        0.78 * (1.12 - Math.abs(t - 0.42) * 1.2),
                        k.light ? 0.075 : 0.042,
                        0,
                        up,
                        at,
                        color,
                        {
                            turn: side * (1.05 - t * 0.5),
                            rise: 0.12,
                            bend: 0.75,
                            steps: 2,
                        },
                    );
                }
            }
        });
    }
    for (let i = 0; i < 5; i++)
        k.ball(
            0.12,
            0.14,
            0.12,
            x + Math.sin(i * 1.3) * 0.2,
            height - 0.22,
            z + Math.cos(i * 1.3) * 0.2,
            i % 2 ? '#7d8a3c' : '#8a6a35',
            'satin',
            { sides: 8, rings: 6 },
        );
}

/** A round garden tree. */
export function tree(k, size, seed, leaves = k.light ? 150 : 380) {
    k.tube(0.13 * size, 1.5 * size, 0, 0, 0, '#6f5b46', 'wood', {
        sides: 9,
        top: 0.09 * size,
    });
    for (let b = 0; b < 5; b++)
        k.tube(0.05 * size, 1 * size, 0, 1.3 * size, 0, '#6f5b46', 'wood', {
            sides: 5,
            turn: b * 1.26 + seed,
            tilt: 0.55,
            top: 0.025 * size,
            ground: false,
        });
    const count = leaves;
    // Fewer leaves are bigger, so the crown stays closed
    const length = Math.min(0.95, 6.4 / Math.sqrt(count));
    for (let i = 0; i < count; i++) {
        const a = i * 2.39996;
        const v = 1 - (2 * (i + 0.5)) / count;
        const out = Math.sqrt(1 - v * v) * (0.72 + 0.34 * luck(i + seed));
        k.leaf(
            length * size,
            length * (count < 100 ? 0.4 : 0.3) * size,
            Math.sin(a) * out * 1.25 * size,
            (2.45 + v * 0.95) * size,
            Math.cos(a) * out * 1.25 * size,
            choose(LEAVES, i + seed),
            {
                turn: a + luck(i) - 0.5,
                rise: 0.4 + v * 0.6,
                bend: 0.9,
                steps: count < 100 ? 1 : 2,
            },
        );
    }
    k.ground(0, 0, 2.2 * size, 2.2 * size, 0, 0.35);
}

export function shrub(k, size, seed, flowers = null) {
    const count = k.light ? 26 : 60;
    for (let i = 0; i < count; i++) {
        const a = i * 2.39996;
        const v = (i + 0.5) / count;
        const out = Math.sqrt(1 - v * v) * 0.34;
        k.leaf(
            0.28 * size,
            0.07 * size,
            Math.sin(a) * out * size,
            (0.05 + v * 0.38) * size,
            Math.cos(a) * out * size,
            choose(LEAVES, i + seed),
            { turn: a, rise: 0.4 + v, bend: 0.9, steps: 2 },
        );
        if (flowers && i % 5 === 0)
            k.ball(
                0.04 * size,
                0.035 * size,
                0.04 * size,
                Math.sin(a) * (out + 0.13) * size,
                (0.2 + v * 0.42) * size,
                Math.cos(a) * (out + 0.13) * size,
                choose(flowers, i),
                'matte',
                { sides: 6, rings: 4 },
            );
    }
    k.ground(0, 0, 0.8 * size, 0.8 * size, 0, 0.6);
}

function hedge(k, w, h = 0.75, d = 0.5) {
    k.box(w, h - 0.06, d - 0.08, 0, 0, 0, '#3d5f31', 'matte', { bevel: 0.05 });
    const count = Math.round(w * (k.light ? 14 : 44));
    for (let i = 0; i < count; i++) {
        const top = i % 3 === 0;
        const x = (luck(i * 1.7) - 0.5) * w;
        k.leaf(
            0.13,
            0.035,
            x,
            top ? h - 0.07 : luck(i + 5) * (h - 0.12),
            top ? (luck(i + 2) - 0.5) * d : (i % 2 ? 0.5 : -0.5) * (d - 0.1),
            choose(LEAVES, i),
            {
                turn: i % 2 ? luck(i) - 0.5 : Math.PI + luck(i),
                rise: 0.7,
                bend: 0.7,
                steps: 1,
            },
        );
    }
}

function streetLamp(k, christmas) {
    k.tube(0.13, 0.35, 0, 0, 0, '#26292e', 'black', { sides: 12, top: 0.09 });
    k.tube(0.05, 3.9, 0, 0.3, 0, '#26292e', 'black', {
        sides: 10,
        top: 0.036,
        ground: false,
    });
    k.box(0.05, 0.05, 1, 0, 4.12, 0.42, '#26292e', 'black');
    k.box(0.2, 0.05, 0.46, 0, 4.08, 0.86, '#26292e', 'black');
    k.box(0.15, 0.012, 0.38, 0, 4.068, 0.86, '#ffe6bd', 'lamp', { bevel: 0 });
    k.lamp(0, 4, 0.9, { reach: 5.4, power: 0.95, halo: 1.1 });
    if (christmas) parol(k, 0.34, 3.05, 0.14);
}

/* ----- The hotel wing ----- */

const WING = { x0: -33, x1: 33, z: -28.2, depth: 6.4, floor: 2.95, base: 0.4 };

/** Places of the windows: `rooms` real ones, floor by floor, the bays that are left stay plain. */
function bays(rooms) {
    const levels = [...new Set(rooms.map((room) => room.floor))].sort(
        (a, b) => a - b,
    );
    while (levels.length < 3) levels.push((levels.at(-1) ?? 0) + 1);
    const across = Math.min(
        16,
        Math.max(
            11,
            ...levels.map(
                (f) => rooms.filter((room) => room.floor === f).length,
            ),
        ),
    );
    const step = (WING.x1 - WING.x0) / across;
    const list = [];
    levels.slice(0, 5).forEach((floor, level) => {
        const own = rooms.filter((room) => room.floor === floor);
        const first = Math.floor((across - own.length) / 2);
        for (let i = 0; i < across; i++) {
            list.push({
                x: WING.x0 + step * (i + 0.5),
                y: WING.base + level * WING.floor,
                room: own[i - first] ?? null,
            });
        }
    });
    return { list, step, levels: Math.min(5, levels.length) };
}

/** One window bay per state, drawn as copies. */
const BAYS = {
    empty(k) {
        curtain(k, 0.32, '#e9dfcd');
        k.box(2.3, 2.05, 0.03, 0, 0.12, -0.12, '#3f4d5c', 'gloss', {
            bevel: 0,
        });
    },
    stay(k) {
        curtain(k, 0.5, '#f3dfb8');
        k.box(2.3, 2.05, 0.03, 0, 0.12, -0.12, '#ffcf8c', 'lamp', { bevel: 0 });
        k.box(0.5, 0.3, 0.02, -0.5, 1.3, -0.1, '#b9713f', 'matte');
        k.lathe(
            [
                [0.13, 0],
                [0.09, 0.18],
            ],
            0.55,
            0.95,
            -0.05,
            '#fff1d2',
            'lamp',
            { sides: 12 },
        );
    },
    dirty(k) {
        curtain(k, 0.16, '#e9dfcd');
        k.box(2.3, 2.05, 0.03, 0, 0.12, -0.12, '#59646f', 'gloss', {
            bevel: 0,
        });
        // Bed sheets airing over the railing
        for (const [x, w] of [
            [-0.45, 0.7],
            [0.4, 0.55],
        ])
            k.box(w, 0.75, 0.05, x, 0.3, 1.02, '#fbfaf6', 'cloth', {
                bevel: 0.02,
            });
    },
    closed(k) {
        for (let i = 0; i < 14; i++)
            k.box(
                2.3,
                0.12,
                0.03,
                0,
                0.13 + i * 0.145,
                -0.03,
                '#a7a196',
                'satin',
                { tilt: 0.35, bevel: 0 },
            );
        k.box(1.5, 0.1, 0.02, 0, 1.1, 0.03, '#e8842c', 'satin', {
            lean: 0.35,
            bevel: 0,
        });
    },
};
function curtain(k, width, color) {
    for (const side of [-1, 1]) {
        for (let i = 0; i < 5; i++)
            k.box(
                width / 5 + 0.02,
                2,
                0.05,
                side * (1.13 - (i + 0.5) * (width / 5)),
                0.13,
                -0.07 + (i % 2) * 0.03,
                color,
                'cloth',
                { bevel: 0.02 },
            );
    }
}
const STATES = Object.keys(BAYS);

function wing(site, rooms) {
    const k = site.kit('wing');
    const { list, step, levels } = bays(rooms);
    const { x0, x1, z, depth, floor, base } = WING;
    const [width, cx] = [x1 - x0, (x0 + x1) / 2];
    const top = base + levels * floor;
    const cream = '#e9dfcd';
    k.box(width, base, depth, cx, 0, z - depth / 2, '#a79a86', 'stone', {
        bevel: 0.02,
    });
    k.box(
        width,
        top - base,
        depth - 0.5,
        cx,
        base,
        z - depth / 2 - 0.25,
        cream,
        'matte',
        { bevel: 0.02, ground: false },
    );
    for (let i = 0; i <= levels; i++) {
        k.box(
            width + 0.3,
            0.22,
            1.5,
            cx,
            base + i * floor - 0.2,
            z + 0.42,
            '#f5efe3',
            'matte',
            { bevel: 0.015, ground: false },
        );
        // A line of light under every balcony
        k.box(
            width,
            0.012,
            0.05,
            cx,
            base + i * floor - 0.243,
            z + 1.08,
            '#ffe2b0',
            'lamp',
            { bevel: 0, ground: false },
        );
        k.box(
            width + 0.32,
            0.04,
            1.52,
            cx,
            base + i * floor - 0.23,
            z + 0.42,
            BRASS,
            'brass',
            { bevel: 0 },
        );
    }
    // Walls between the balconies, and the railings
    const across = Math.round(width / step);
    for (let i = 0; i <= across; i++)
        k.box(
            0.16,
            top - base,
            1.15,
            x0 + i * step,
            base,
            z + 0.2,
            cream,
            'matte',
            { bevel: 0.01, ground: false },
        );
    for (const { x, y } of list) {
        k.box(step - 0.2, 0.045, 0.05, x, y + 1, z + 1.02, BRASS, 'brass', {
            bevel: 0.006,
        });
        for (const dx of [-step / 2 + 0.16, 0, step / 2 - 0.16])
            k.box(0.03, 1, 0.03, x + dx, y, z + 1.02, BRASS, 'brass', {
                bevel: 0,
            });
        k.box(2.5, 0.09, 0.14, x, y + 2.2, z + 0.02, WOOD.walnut, 'wood');
        for (const side of [-1, 1])
            k.box(
                0.09,
                2.2,
                0.14,
                x + side * 1.2,
                y,
                z + 0.02,
                WOOD.walnut,
                'wood',
            );
        for (let s = -1; s <= 1; s++)
            k.box(
                0.05,
                2.1,
                0.05,
                x + s * 0.58,
                y + 0.08,
                z + 0.03,
                '#33363b',
                'black',
                { bevel: 0 },
            );
        site.glass.box(
            step - 0.24,
            0.86,
            0.012,
            x,
            y + 0.08,
            z + 1.02,
            '#cfe3ec',
            'gloss',
            { bevel: 0 },
        );
    }
    // Roof garden with the name of the hotel
    k.box(width + 0.4, 0.5, 0.2, cx, top, z + 1.05, '#f5efe3', 'matte', {
        bevel: 0.02,
    });
    k.box(width, 0.06, depth, cx, top, z - depth / 2, '#c4a582', 'wood', {
        bevel: 0,
    });
    k.at(cx, top + 0.1, z - 1.2, 0, () =>
        standingSign(k, 2.4, { plinth: false }),
    );
    for (let x = x0 + 2.5; x < x1; x += 5)
        k.lamp(x, 1.6, z + 1.6, { reach: 5.5, power: 0.75, halo: 0 });
    // Pool on the left, sun beds on the right of the name
    const poolX = x0 + 9;
    k.box(12.4, 0.22, 3.6, poolX, top, z - 3.5, '#f1ece1', 'marble', {
        bevel: 0.02,
        ground: false,
    });
    k.box(11.8, 0.02, 3, poolX, top + 0.215, z - 3.5, '#2fa9c4', 'water', {
        bevel: 0,
        ground: false,
    });
    for (let i = 0; i < 5; i++) {
        const x = i < 2 ? x0 + 3.4 + i * 5.6 : x1 - 3 - (i - 2) * 5.4;
        k.at(x, top + 0.06, z - 0.7, i, () =>
            shrub(k, 1.5, i, ['#d95f6e', '#f2e2d2']),
        );
        k.at(x + 1.9, top + 0.06, z - 1.1, i, () =>
            parasol(k, i % 2 ? '#c9573c' : '#22355a'),
        );
        if (i > 1)
            for (const dx of [-0.6, 0.9])
                k.at(x + dx, top + 0.06, z - 3, 0, () => sunBed(k));
    }
    site.wing = { list, z, step, top: top + 3.2 };
}

function sunBed(k) {
    k.box(0.62, 0.08, 1.35, 0, 0.26, 0.28, '#f5efe3', 'cloth', { bevel: 0.03 });
    k.box(0.62, 0.08, 0.75, 0, 0.42, -0.66, '#f5efe3', 'cloth', {
        bevel: 0.03,
        tilt: 0.75,
    });
    for (const x of [-0.26, 0.26])
        for (const z of [-0.3, 0.85])
            k.box(0.05, 0.26, 0.05, x, 0, z, WOOD.teak, 'wood', {
                ground: false,
            });
}

function parasol(k, color) {
    k.tube(0.025, 2.1, 0, 0, 0, '#e8e2d6', 'satin', { sides: 8 });
    k.lathe(
        [
            [1.15, 0],
            [0.55, 0.3],
            [0, 0.42],
        ],
        0,
        1.9,
        0,
        color,
        'cloth',
        { sides: 8 },
    );
    k.tube(0.34, 0.04, 0, 0.66, 0, '#f3ede1', 'satin', { sides: 16 });
}

/** The windows as copies of four bays. `show(rooms)` puts every room in the bay of its state. */
export function createWindows(site) {
    const { list, z, step, top } = site.wing;
    const group = new THREE.Group();
    const matrix = new THREE.Matrix4();
    const meshes = {};
    for (const state of STATES) {
        const k = new Kit({ grounded: false, light: site.light });
        BAYS[state](k);
        const mesh = new THREE.InstancedMesh(
            k.geometry(),
            site.finish.solid,
            list.length,
        );
        mesh.receiveShadow = true;
        mesh.frustumCulled = false;
        meshes[state] = mesh;
        group.add(mesh);
    }
    return {
        group,
        list,
        z,
        step,
        top,
        show(stateOf) {
            for (const state of STATES) {
                let n = 0;
                for (const bay of list) {
                    const own = bay.room ? stateOf(bay.room) : 'empty';
                    if (own !== state) continue;
                    meshes[state].setMatrixAt(
                        n++,
                        matrix.makeTranslation(bay.x, bay.y, z),
                    );
                }
                meshes[state].count = n;
                meshes[state].visible = n > 0;
                meshes[state].instanceMatrix.needsUpdate = true;
            }
        },
    };
}

/* ----- Ground, street and garden ----- */

export function buildOutdoors(site, rooms) {
    const { floors, christmas } = site;
    const k = site.kit('street');
    const g = site.kit('garden');
    const { near, far, crossing } = STREET;

    floors.lay('grass', -160, -160, 160, 160, -0.05, '#eef3dd');
    floors.lay('paving', -36.6, -27.6, 36.6, near, -0.012, '#d8cdbb');
    floors.lay('asphalt', -160, near, 160, far, -0.02, '#d9dade');
    floors.lay('paving', -160, far, 160, far + 2.6, -0.012, '#cfc5b4');
    floors.lay('paving', -160, near - 1.9, -36.6, near, -0.012, '#cfc5b4');
    floors.lay('paving', 36.6, near - 1.9, 160, near, -0.012, '#cfc5b4');
    const paint = (x0, z0, x1, z1, tint = '#f6f3ea') =>
        floors.lay('asphalt', x0, z0, x1, z1, 0.004, tint);
    for (let x = -120; x < 120; x += 4) {
        if (x + 2 > crossing[0] - 1 && x < crossing[1] + 1) continue;
        paint(
            x,
            (near + far) / 2 - 0.06,
            x + 2,
            (near + far) / 2 + 0.06,
            '#f0b429',
        );
    }
    for (let z = near + 0.35; z < far - 0.4; z += 0.86)
        paint(crossing[0] + 0.3, z, crossing[1] - 0.3, z + 0.46);
    for (const z of [near, far]) {
        const side = z === near ? -0.09 : 0.09;
        for (const [a, b] of [
            [-90, crossing[0]],
            [crossing[1], 16.2],
            [19.8, 27.2],
            [32.8, 90],
        ]) {
            if (z === far && a > 0) continue;
            const to = z === far && b > 0 ? 90 : b;
            k.box(
                to - a,
                0.12,
                0.18,
                (a + to) / 2,
                -0.06,
                z + side,
                '#b9b1a3',
                'stone',
                { bevel: 0.02, ground: false },
            );
        }
    }

    // In front of the building: the lobby's canopy, planters, lamps
    for (const side of [-1, 1]) {
        k.at(-25 + side * 3.1, 0, 23.75, 0, () => planter(k, 1.5, 0.5, 0.5));
        site.plan.solid(-25 + side * 3.1, 23.75, 1.5, 0.5, 0);
    }
    for (const x of [-32, -18.6, -9, -1, 7]) {
        k.at(x, 0, 23.65, 0, () => planter(k, 2.6, 0.42, 0.45));
        site.plan.solid(x, 23.65, 2.6, 0.42, 0);
    }
    for (const x of [-34.5, -13.9, 12.6, 25.4]) {
        k.at(x, 0, near - 0.45, 0, () => streetLamp(k, christmas));
        site.plan.solid(x, near - 0.45, 0.2, 0.2, 0);
    }
    if (christmas) {
        for (const x of [-32.4, -29.7, -20.3, -17.6])
            site.hang('core1', 'S', x, (w) =>
                w.at(0, 0, -0.3, Math.PI, () => parol(w, 0.3, 1.75)),
            );
    }
    for (const [i, x] of [-46, -38, -16, -4, 8, 20.6, 35, 47].entries())
        k.at(x, 0, far + 1.9, i, () => coconut(k, 5.2 + luck(i) * 1.3, i * 7));
    for (let i = 0; i < 16; i++)
        k.at(-41 + i * 5.6 + luck(i), 0, far + 3.6, i, () =>
            shrub(
                k,
                1.5 + luck(i),
                i,
                i % 3 ? null : ['#e06b7d', '#f3dfe0', '#d6466a'],
            ),
        );

    // Garden around the back
    for (const side of [-1, 1]) {
        for (const z of [-21, -12.5, -3.5, 5.5, 14.5])
            g.at(side * 37.4, 0, z, Math.PI / 2, () => hedge(g, 7.4));
        for (const [i, z] of [-24, -14, -4, 7, 17].entries())
            g.at(side * (41 + luck(i + side) * 2), 0, z, i, () =>
                i % 2
                    ? coconut(g, 5.6 + luck(i), i + side * 9)
                    : tree(g, 1.15 + luck(i) * 0.3, i + side * 5),
            );
        for (let i = 0; i < 9; i++)
            g.at(
                side * (39 + luck(i * 3 + side) * 5),
                0,
                -26 + i * 5.4,
                i,
                () =>
                    shrub(
                        g,
                        1.2 + luck(i),
                        i + 20,
                        i % 2 ? ['#e06b7d', '#f3dfe0'] : null,
                    ),
            );
    }
    floors.lay('grass', -34, -26.8, 34, -23.7, 0.004, '#f6f9e6');
    for (let i = 0; i < 26; i++)
        g.at(
            -33 + i * 2.6 + luck(i) * 0.8,
            0,
            -25.6 + luck(i + 3) * 1.2,
            i,
            () =>
                shrub(
                    g,
                    0.9 + luck(i) * 0.6,
                    i + 40,
                    i % 3 ? null : ['#e06b7d', '#f3dfe0', '#f1c96b'],
                ),
        );
    for (const [i, x] of [-27, -14.5, 0.6, 13, 27.6].entries())
        g.at(x, 0, -25.4, i, () => coconut(g, 4.6 + luck(i) * 0.8, i + 60));

    wing(site, rooms);
    neighbourhood(site.kit('far'));
}

/** Low houses and trees around the hotel, and a few taller buildings behind them. Only shapes: they are far away. */
function neighbourhood(k) {
    k.light = true;
    const plaster = ['#d8c8b0', '#cfd3d2', '#e2d6c4', '#c9b8a2', '#d9cdbd'];
    const place = (seed, a, r, storeys, w, d) => {
        k.at(Math.sin(a) * r, 0, Math.cos(a) * r, a + Math.PI, () => {
            const h = storeys * 3.1 + 0.6;
            const flat = { bevel: 0, ground: false };
            k.box(w, h, d, 0, -0.1, 0, choose(plaster, seed), 'matte', flat);
            for (let n = 0; n < storeys; n++) {
                k.box(
                    w - 1.4,
                    1.35,
                    d + 0.08,
                    0,
                    1.05 + n * 3.1,
                    0,
                    '#4d5f6d',
                    'window',
                    flat,
                );
                k.box(
                    w + 0.08,
                    1.35,
                    d - 1.4,
                    0,
                    1.05 + n * 3.1,
                    0,
                    '#4d5f6d',
                    'window',
                    flat,
                );
                for (let c = 0; c < 3; c++) {
                    if (luck(seed * 7 + n * 3 + c) > 0.72)
                        k.box(
                            1.6,
                            1.35,
                            0.1,
                            (luck(seed + n + c) - 0.5) * (w - 4),
                            1.05 + n * 3.1,
                            d / 2 + 0.03,
                            '#e8b670',
                            'lamp',
                            flat,
                        );
                }
            }
            if (storeys < 4)
                k.box(
                    w + 1.2,
                    0.28,
                    d + 1.2,
                    0,
                    h - 0.1,
                    0,
                    choose(['#9c5a42', '#7d6a5b', '#8c4a3a'], seed),
                    'matte',
                    flat,
                );
            else
                k.box(
                    w * 0.4,
                    1.6,
                    d * 0.4,
                    w * 0.14,
                    h - 0.1,
                    0,
                    '#b9b2a6',
                    'matte',
                    flat,
                );
        });
    };
    for (let i = 0; i < 40; i++) {
        const a = (i / 40) * Math.PI * 2;
        place(
            i,
            a,
            74 + luck(i) * 16,
            1 + Math.floor(luck(i + 1) * 2.6),
            9 + luck(i + 2) * 5,
            8 + luck(i + 3) * 4,
        );
        place(
            i + 60,
            a + 0.08,
            112 + luck(i + 4) * 26,
            3 + Math.floor(luck(i + 5) * 6),
            12 + luck(i + 6) * 7,
            11 + luck(i + 7) * 5,
        );
        for (const [n, r] of [
            [0, 62],
            [1, 98],
        ]) {
            const b = a + luck(i * 2 + n) * 0.14;
            k.at(
                Math.sin(b) * (r + luck(i + n) * 7),
                0,
                Math.cos(b) * (r + luck(i + n) * 7),
                i,
                () => tree(k, 1.5 + luck(i + n), i + n, 40),
            );
        }
    }
}
