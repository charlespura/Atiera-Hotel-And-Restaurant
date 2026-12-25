/**
 * What the building is put together with: the floor plan, the floors, the walls and one modelling kit per room. One
 * kit becomes one mesh, so the graphics card skips every room that is out of view.
 */
import * as THREE from 'three';
import { createPlan, ROOMS } from './floor-plan';
import { BRASS, WOOD } from './furniture';
import { Kit } from './kit';

export const WALL = { height: 2.6, door: 2.16, thick: 0.14 };
export const PLASTER = '#efe7da';
const SIDE = { N: 0, S: 1, W: 2, E: 3 }; // the numbers finish.js cuts walls by
const TURN = { N: 0, S: Math.PI, W: Math.PI / 2, E: -Math.PI / 2 };

/** A colour between two others; `share` 0 is the first one. */
export function mix(a, b, share) {
    return `#${new THREE.Color(a).lerp(new THREE.Color(b), share).getHexString()}`;
}

/** The stretches of wall on one side of a room, with the doors left open: [[from, to], ...] along the wall. */
export function spans(key, side) {
    const [x0, z0, x1, z1] = ROOMS[key].r;
    const level = side === 'N' || side === 'S';
    const [from, to] = level ? [x0, x1] : [z0, z1];
    const doors = ROOMS[key].doors
        .filter(([own]) => own === side)
        .map(([, middle, width = 2]) => [
            middle - width / 2,
            middle + width / 2,
        ])
        .sort((a, b) => a[0] - b[0]);
    const list = [];
    let at = from;
    for (const [a, b] of doors) {
        if (a > at) list.push([at, a]);
        at = b;
    }
    if (at < to) list.push([at, to]);
    return { list, doors };
}

export function createSite({ finish, light }) {
    const plan = createPlan();
    const kits = new Map();
    const walls = new Kit({ grounded: false, light });
    const glass = new Kit({ grounded: false, light });
    const glows = new Map(); // room => [colour, power] of its ceiling light

    /** The furniture of a room (or of "hall", "street", ...). */
    const kit = (key) => {
        if (!kits.has(key)) kits.set(key, new Kit({ light }));
        return kits.get(key);
    };

    /** Builds something on the inside of a wall, facing into the room. `along` is x or z on the floor. */
    function hang(key, side, along, build, { out = 0, into = walls } = {}) {
        const [x0, z0, x1, z1] = ROOMS[key].r;
        const skin = WALL.thick / 2 + out;
        const [x, z] = {
            N: [along, z0 + skin],
            S: [along, z1 - skin],
            W: [x0 + skin, along],
            E: [x1 - skin, along],
        }[side];
        const before = into.side;
        into.side = SIDE[side];
        into.at(x, 0, z, TURN[side], () => build(into));
        into.side = before;
    }

    /** One straight piece of wall. */
    function raise(x0, z0, x1, z1, side, options = {}) {
        const {
            color = PLASTER,
            thick = WALL.thick,
            from = 0,
            to = WALL.height,
        } = options;
        walls.side = SIDE[side];
        walls.wall(
            x0,
            z0,
            x1,
            z1,
            thick,
            [from, to],
            [from, to],
            color,
            'matte',
        );
        walls.side = 4;
        if (from < 1) plan.blockRect(x0, z0, x1, z1, 0.3);
    }

    /** A glass wall in slim brass frames, from the floor up. */
    function glaze(x0, z0, x1, z1, side, { from = 0.12, to = 2.45 } = {}) {
        const length = Math.hypot(x1 - x0, z1 - z0);
        const turn = Math.atan2(z0 - z1, x1 - x0);
        const panes = Math.max(1, Math.round(length / 1.5));
        for (const kitUsed of [walls, glass]) kitUsed.side = SIDE[side];
        walls.at((x0 + x1) / 2, 0, (z0 + z1) / 2, turn, () => {
            walls.box(length, from, 0.1, 0, 0, 0, WOOD.dark, 'wood');
            walls.box(length, 0.07, 0.08, 0, to, 0, BRASS, 'brass');
            for (let i = 0; i <= panes; i++) {
                const x = -length / 2 + (length / panes) * i;
                walls.box(0.045, to - from, 0.06, x, from, 0, BRASS, 'brass');
            }
        });
        glass.at((x0 + x1) / 2, 0, (z0 + z1) / 2, turn, () => {
            glass.box(
                length,
                to - from,
                0.012,
                0,
                from,
                0,
                '#cfe3ec',
                'gloss',
                {
                    bevel: 0,
                },
            );
        });
        for (const kitUsed of [walls, glass]) kitUsed.side = 4;
        walls.ground(
            (x0 + x1) / 2,
            (z0 + z1) / 2,
            length,
            0.1,
            Math.atan2(z0 - z1, x1 - x0),
            0.6,
        );
        plan.blockRect(x0, z0, x1, z1, 0.3);
    }

    /** All walls of a room with door frames. `glazed` lists the sides that are glass; shared walls are built once. */
    function enclose(key, { glazed = '', color = PLASTER, open = '' } = {}) {
        const [x0, z0, x1, z1] = ROOMS[key].r;
        const shared = Object.values(ROOMS).some(
            ({ r }) => r[0] === x1 && r[1] < z1 && r[3] > z0,
        );
        for (const side of ['N', 'S', 'W', 'E']) {
            if ((side === 'E' && shared) || open.includes(side)) continue;
            const level = side === 'N' || side === 'S';
            const at = { N: z0, S: z1, W: x0, E: x1 }[side];
            const line = (a, b) => (level ? [a, at, b, at] : [at, a, at, b]);
            const { list, doors } = spans(key, side);
            for (const [a, b] of list) {
                if (glazed.includes(side)) glaze(...line(a, b), side);
                else raise(...line(a, b), side, { color });
            }
            for (const [a, b] of doors) {
                raise(...line(a, b), side, { color, from: WALL.door });
                frame(side, at, a, b);
            }
        }
    }

    /** Door frame in walnut with a brass sill. */
    function frame(side, at, a, b) {
        const level = side === 'N' || side === 'S';
        walls.side = SIDE[side];
        walls.at(
            level ? (a + b) / 2 : at,
            0,
            level ? at : (a + b) / 2,
            TURN[side],
            () => {
                const w = b - a;
                const deep = WALL.thick + 0.05;
                for (const end of [-1, 1]) {
                    walls.box(
                        0.09,
                        WALL.door,
                        deep,
                        end * (w / 2 - 0.03),
                        0,
                        0,
                        WOOD.walnut,
                        'lacquer',
                    );
                }
                walls.box(
                    w,
                    0.09,
                    deep,
                    0,
                    WALL.door - 0.05,
                    0,
                    WOOD.walnut,
                    'lacquer',
                );
                walls.box(w, 0.012, deep, 0, 0.004, 0, BRASS, 'brass', {
                    bevel: 0,
                    ground: false,
                });
            },
        );
        walls.side = 4;
    }

    /** Covers the inside of one wall with panelling or colour, doors left out. */
    function panel(key, side, { from = 0, to = WALL.height, color, surface }) {
        // Panelling that does not reach the top lies on the paint behind it, never in it
        const depth = from === 0 && to === WALL.height ? 0.02 : 0.036;
        for (const [a, b] of spans(key, side).list) {
            hang(key, side, (a + b) / 2, (k) =>
                k.box(
                    b - a,
                    to - from,
                    depth,
                    0,
                    from,
                    depth / 2,
                    color,
                    surface,
                    {
                        bevel: 0.004,
                        ground: false,
                    },
                ),
            );
        }
    }

    /** Skirting board all around a room. */
    function skirting(key, color = '#fbf7ef', height = 0.11) {
        for (const side of ['N', 'S', 'W', 'E']) {
            for (const [a, b] of spans(key, side).list) {
                hang(key, side, (a + b) / 2, (k) =>
                    k.box(b - a, height, 0.055, 0, 0, 0.0275, color, 'satin', {
                        bevel: 0.006,
                        ground: false,
                    }),
                );
            }
        }
    }

    return {
        plan,
        finish,
        light,
        walls,
        glass,
        kits,
        glows,
        kit,
        hang,
        raise,
        glaze,
        enclose,
        panel,
        skirting,
    };
}
