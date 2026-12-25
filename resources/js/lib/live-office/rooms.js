/**
 * The rooms of the Live Office. Every function furnishes one kind of room: floor, walls, furniture, and the places
 * where people work (`home`) or have something to do (`spot`, by the names the scenes and the live feed use).
 *
 * People look towards +z at 0 and towards the back wall at PI.
 */
import { ROOMS } from './floor-plan';
import * as F from './furniture';
import { mix } from './site';

const { WOOD, BRASS, NAVY, luck } = F;
const HALF = Math.PI / 2;

/** Puts a piece in the room and keeps people from walking through it. */
function stand(site, k, x, z, turn, build, size, pad = 0.12) {
    k.at(x, 0, z, turn, () => build(k));
    if (!size) return;
    const sideways = Math.abs(Math.sin(turn)) > 0.7;
    const [w, d] = sideways ? [size[1], size[0]] : size;
    site.plan.solid(x, z, w, d, pad);
}

/** A desk with its chair. The person sits on the south side, or on the north side when `facing` south. */
function desk(
    site,
    k,
    key,
    x,
    z,
    seed,
    { accent, width = 1.5, tag = null } = {},
) {
    stand(
        site,
        k,
        x,
        z,
        0,
        () => F.workstation(k, accent, seed, width),
        [width, 0.75],
        0.08,
    );
    k.at(x, 0, z + 0.74, Math.PI, () =>
        F.officeChair(k, mix(accent, '#2b2d31', 0.72)),
    );
    site.plan.addHome(key, x, z + 0.7, Math.PI, true, tag);
}

function headDesk(site, k, key, x, z, seed, accent, width = 2.1) {
    stand(
        site,
        k,
        x,
        z,
        Math.PI,
        () => F.managerDesk(k, accent, seed, width),
        [width, 0.9],
        0.1,
    );
    k.at(x, 0, z - 0.86, 0, () => F.officeChair(k, '#26231f'));
    site.plan.addHome(key, x, z - 0.82, 0, true, 'manager');
    site.plan.addSpot(key, 'desk', x, z + 1.05, Math.PI);
}

/* ----- The offices: HR1-HR4 and Finance ----- */

function office(site, key, count) {
    const [x0, z0, x1, z1] = ROOMS[key].r;
    const [cx, width] = [(x0 + x1) / 2, x1 - x0];
    const k = site.kit(key);
    const { plan } = site;
    const color = site.colors[key];
    const accent = mix(color, '#7d8794', 0.5);

    site.floors.lay(
        'carpet',
        x0,
        z0,
        x1,
        z1,
        0.012,
        mix(color, '#cfc6b8', 0.8),
    );
    site.enclose(key);
    site.panel(key, 'N', {
        color: mix(color, '#f1eadf', 0.72),
        surface: 'matte',
    });
    site.panel(key, 'N', {
        to: 0.9,
        color: mix(color, '#e9e0d2', 0.45),
        surface: 'satin',
    });
    site.hang(key, 'N', cx, (w) =>
        w.box(width - 0.16, 0.035, 0.05, 0, 0.9, 0.025, WOOD.walnut, 'wood'),
    );
    site.skirting(key);

    // The head of the department in front of a wall of books, looking at the room
    const back = z0 + 2.5;
    k.at(cx, 0, back - 0.1, 0, () =>
        F.rug(
            k,
            4.4,
            2.9,
            mix(color, '#343a45', 0.74),
            mix(BRASS, '#6b5a3c', 0.4),
        ),
    );
    headDesk(site, k, key, cx, back, 2, accent);
    stand(
        site,
        k,
        cx,
        z0 + 0.27,
        0,
        () => F.bookshelf(k, 2.6, 2.15, cx, { lit: true }),
        [2.6, 0.32],
    );
    for (const side of [-1, 1]) {
        k.at(cx + side * 0.75, 0, back + 1.3, Math.PI, () =>
            F.sideChair(k, mix(accent, '#5b5148', 0.3)),
        );
        plan.addSpot(
            key,
            'visitor',
            cx + side * 0.75,
            back + 1.3,
            Math.PI,
            true,
        );
    }

    // Windows and what the department needs on its walls
    const [left, right] = [cx - 3.55, cx + 3.55];
    const pane = (x) =>
        site.hang(key, 'N', x, (w) => {
            F.windowPanel(w, 2, 1.3, 0.98);
            F.curtains(w, 2, 1.62, 0.8, mix(color, '#f3ecdf', 0.68));
        });
    const boards = {
        hr1: () => {
            pane(right);
            site.hang(key, 'N', left, (w) =>
                F.whiteboard(w, 2.4, 'jobs', color, 3),
            );
            plan.addSpot(key, 'board', left, z0 + 1, Math.PI);
        },
        hr2: () => {
            pane(left);
            site.hang(key, 'N', right, (w) =>
                F.whiteboard(w, 2.4, 'chart', color, 5),
            );
            plan.addSpot(key, 'whiteboard', right, z0 + 1, Math.PI);
        },
        hr3: () => {
            pane(right);
            site.hang(key, 'N', left, (w) =>
                F.whiteboard(w, 2.6, 'calendar', color, 7),
            );
            plan.addSpot(key, 'board', left, z0 + 1, Math.PI);
            site.hang(key, 'W', z0 + 3.2, (w) =>
                F.wallClock(w, 1.85, 10, 9, 0.24),
            );
        },
        hr4: () => {
            pane(left);
            site.hang(key, 'N', right, (w) =>
                F.wallScreen(w, 2, color, 2, 1.12),
            );
        },
        fin: () => {
            pane(left);
            site.hang(key, 'N', right, (w) =>
                F.wallScreen(w, 2, color, 1, 1.12),
            );
            stand(
                site,
                k,
                x1 - 2.05,
                z0 + 0.55,
                0,
                () => F.safe(k),
                [0.85, 0.75],
            );
        },
    };
    boards[key]();

    // Corners: files, printer, plants
    stand(
        site,
        k,
        x0 + 0.65,
        z0 + 0.4,
        0,
        () => F.filingCabinet(k, mix(color, '#dcdfe2', 0.86)),
        [0.9, 0.45],
    );
    plan.addSpot(key, 'cabinet', x0 + 0.65, z0 + 1.2, Math.PI);
    stand(site, k, x1 - 0.7, z0 + 0.45, 0, () => F.printer(k), [0.65, 0.6]);
    plan.addSpot(key, 'printer', x1 - 0.7, z0 + 1.3, Math.PI);
    stand(
        site,
        k,
        x1 - 0.55,
        z1 - 0.6,
        1,
        () => F.fig(k, 1.05, 'white'),
        [0.5, 0.5],
    );
    stand(
        site,
        k,
        x0 + 0.55,
        z1 - 0.6,
        2,
        () => (cx > 0 ? F.snakePlant(k, 1.15) : F.palm(k, 0.95, 'clay')),
        [0.5, 0.5],
    );
    stand(
        site,
        k,
        x0 + 0.27,
        z0 + 5.6,
        HALF,
        () => F.binderShelf(k, 2.3, accent, cx),
        [2.3, 0.36],
        0.05,
    );
    site.hang(key, 'W', z0 + 8.6, (w) =>
        F.framed(w, 1.1, 0.8, 1.15, Math.round(cx + 40)),
    );

    // Desks left and right of the way in; every chair faces the back wall
    const needed = Math.max(4, count - 1);
    const across = needed > 12 ? 3 : 2;
    const rows = Math.min(3, Math.max(2, Math.ceil(needed / (across * 2))));
    const wide = across === 3 ? 1.32 : 1.5;
    const step = across === 3 ? 1.55 : 2.15;
    const top = z0 + (rows === 3 ? 4.95 : 5.5);
    let made = 0;
    for (let r = 0; r < rows; r++) {
        for (
            let c = 0;
            c < across * 2 && made < Math.max(needed, 8);
            c++, made++
        ) {
            const side = c < across ? -1 : 1;
            const n = side < 0 ? across - 1 - c : c - across;
            const x = cx + side * (1.95 + n * step);
            desk(
                site,
                k,
                key,
                x,
                top + r * (rows === 3 ? 2.02 : 2.5),
                made + Math.round(cx),
                { accent, width: wide },
            );
        }
    }
    site.glows.set(key, ['#ffe9cd', 0.5]);
}

/** Administration: a visitors' counter by the door, records along the wall. */
function administration(site, key, count) {
    const [x0, z0, x1, z1] = ROOMS[key].r;
    const k = site.kit(key);
    const { plan } = site;
    const color = site.colors[key];
    const accent = mix(color, '#7d8794', 0.5);

    site.floors.lay(
        'carpet',
        x0,
        z0,
        x1,
        z1,
        0.012,
        mix(color, '#cfc6b8', 0.8),
    );
    site.enclose(key, { glazed: 'W' });
    site.panel(key, 'N', {
        color: mix(color, '#f1eadf', 0.72),
        surface: 'matte',
    });
    site.panel(key, 'E', {
        color: mix(color, '#f1eadf', 0.72),
        surface: 'matte',
    });
    site.skirting(key);

    // Records: a row of filing cabinets with binders above
    for (let i = 0; i < 4; i++) {
        stand(
            site,
            k,
            x0 + 0.75 + i * 0.95,
            z0 + 0.34,
            0,
            () => F.filingCabinet(k, mix(color, '#dcdfe2', 0.84)),
            [0.9, 0.45],
            0.05,
        );
        plan.addSpot(key, 'cabinet', x0 + 0.75 + i * 0.95, z0 + 1.15, Math.PI);
    }
    site.hang(key, 'N', x0 + 2.2, (w) => F.framed(w, 1.5, 0.72, 1.55, 3));

    const boss = x1 - 2.6;
    k.at(boss, 0, z0 + 2.3, 0, () =>
        F.rug(
            k,
            4,
            2.8,
            mix(color, '#343a45', 0.74),
            mix(BRASS, '#6b5a3c', 0.4),
        ),
    );
    headDesk(site, k, key, boss, z0 + 2.4, 2, accent, 2);
    stand(
        site,
        k,
        boss,
        z0 + 0.27,
        0,
        () => F.bookshelf(k, 2.6, 2.1, 5, { lit: true }),
        [2.6, 0.32],
    );
    for (const side of [-1, 1]) {
        k.at(boss + side * 0.7, 0, z0 + 3.7, Math.PI, () =>
            F.sideChair(k, mix(accent, '#5b5148', 0.3)),
        );
        plan.addSpot(
            key,
            'visitor',
            boss + side * 0.7,
            z0 + 3.7,
            Math.PI,
            true,
        );
    }

    // Visitors' counter: they stand on the west side, by the glass wall
    stand(
        site,
        k,
        x0 + 2,
        z1 - 2.5,
        -HALF,
        () => F.reception(k, 2.6),
        [2.6, 0.76],
    );
    for (const dz of [-0.6, 0.6]) {
        plan.addSpot(key, 'counter', x0 + 2.95, z1 - 2.5 + dz, -HALF);
        plan.addSpot(key, 'guest', x0 + 1.05, z1 - 2.5 + dz, HALF);
    }
    stand(
        site,
        k,
        x0 + 0.5,
        z1 - 4.45,
        HALF,
        () => F.bench(k, 1.1, NAVY),
        [1.1, 0.42],
        0.05,
    );

    const needed = Math.max(4, count - 1);
    const columns = Math.min(4, Math.max(3, Math.ceil(needed / 2)));
    for (let i = 0; i < Math.max(needed, 6) && i < columns * 2; i++) {
        const x = x1 - 1.35 - (columns - 1 - (i % columns)) * 1.95;
        desk(site, k, key, x, z0 + 5.6 + Math.floor(i / columns) * 2.5, i + 3, {
            accent,
            width: 1.45,
        });
    }
    stand(
        site,
        k,
        x1 - 0.5,
        z1 - 0.6,
        0,
        () => F.fig(k, 1, 'white'),
        [0.5, 0.5],
    );
    stand(
        site,
        k,
        x0 + 4.4,
        z1 - 0.6,
        Math.PI,
        () => F.printer(k),
        [0.65, 0.6],
    );
    plan.addSpot(key, 'printer', x0 + 4.4, z1 - 1.45, 0);
    site.hang(key, 'E', z0 + 5.6, (w) => F.wallClock(w, 1.8, 10, 9, 0.22));
    site.hang(key, 'E', z0 + 8.4, (w) => F.framed(w, 1.2, 0.85, 1.1, 4));
    site.glows.set(key, ['#ffe9cd', 0.5]);
}

/* ----- General Manager ----- */

function managersOffice(site, key, count) {
    const [x0, z0, x1, z1] = ROOMS[key].r;
    const k = site.kit(key);
    const { plan } = site;
    const accent = '#31507d';
    const cx = (x0 + x1) / 2 + 1.1;

    site.floors.lay('oak', x0, z0, x1, z1, 0.012, '#ffffff');
    site.enclose(key, { glazed: 'S' });
    site.panel(key, 'N', { color: '#33475f', surface: 'matte' });
    site.panel(key, 'N', {
        to: 0.95,
        color: WOOD.walnut,
        depth: 0.036,
        surface: 'wood',
    });
    site.panel(key, 'W', {
        to: 0.95,
        color: WOOD.walnut,
        depth: 0.036,
        surface: 'wood',
    });
    site.panel(key, 'E', {
        to: 0.95,
        color: WOOD.walnut,
        depth: 0.036,
        surface: 'wood',
    });
    site.skirting(key, WOOD.dark);

    k.at(cx, 0, z0 + 3.2, 0, () => F.rug(k, 5, 4, '#31415e', BRASS));
    headDesk(site, k, key, cx, z0 + 3, 2, accent, 2.4);
    stand(
        site,
        k,
        cx,
        z0 + 0.28,
        0,
        () => F.bookshelf(k, 4.4, 2.3, 9, { lit: true, color: WOOD.dark }),
        [4.4, 0.32],
    );
    for (const side of [-1, 1]) {
        k.at(cx + side * 0.8, 0, z0 + 4.5, Math.PI, () =>
            F.armchair(k, '#8a4b2f', 'leather'),
        );
        plan.addSpot(key, 'visitor', cx + side * 0.8, z0 + 4.46, Math.PI, true);
    }
    // Credenza with the trophies, and the hotel's flame on the wall above it
    stand(
        site,
        k,
        x0 + 1.75,
        z0 + 0.42,
        0,
        () => {
            k.box(2.2, 0.78, 0.46, 0, 0.06, 0, WOOD.walnut, 'lacquer');
            for (let i = 0; i < 4; i++)
                k.box(
                    0.52,
                    0.66,
                    0.012,
                    -0.81 + i * 0.54,
                    0.12,
                    0.234,
                    WOOD.walnut,
                    'lacquer',
                    { bevel: 0.004 },
                );
            k.box(2.24, 0.03, 0.5, 0, 0.84, 0, '#efe8dc', 'marble');
            for (const [x, s] of [
                [-0.7, 1],
                [-0.45, 0.8],
            ])
                k.lathe(
                    [
                        [0.05, 0],
                        [0.05, 0.03],
                        [0.012, 0.05],
                        [0.012, 0.1],
                        [0.055, 0.2],
                        [0.05, 0.21],
                    ].map(([r, y]) => [r * s, y * s]),
                    x,
                    0.87,
                    0,
                    BRASS,
                    'brass',
                    { sides: 14, ground: false },
                );
            k.at(0.6, 0.87, 0, 0, () => F.vaseOfFlowers(k, undefined, 1.2));
        },
        [2.2, 0.5],
    );
    plan.addSpot(key, 'cabinet', x0 + 1.75, z0 + 1.25, Math.PI);
    site.hang(key, 'N', x0 + 1.75, (w) => F.framed(w, 1.5, 0.95, 1.2, 1));
    for (const z of [z0 + 2.4, z0 + 5.6, z0 + 8.8]) {
        site.hang(key, 'E', z, (w) => {
            F.windowPanel(w, 1.9, 1.35, 1);
            F.curtains(w, 1.9, 1.72, 0.78, '#8b2f36');
        });
    }

    // Sofa corner by the door
    const [sx, sz] = [x0 + 2.4, z1 - 2.3];
    k.at(sx, 0, sz, 0, () => F.rug(k, 3.7, 3.1, '#cdbfa8', '#8a7a62'));
    stand(
        site,
        k,
        x0 + 0.72,
        sz,
        HALF,
        () => F.sofa(k, 2.3, '#5a6b80', { pillows: [BRASS, '#b8543a'] }),
        [2.3, 0.92],
    );
    stand(
        site,
        k,
        sx - 0.1,
        sz,
        HALF,
        () => F.coffeeTable(k, 1.15, 0.62),
        [1.15, 0.62],
        0.02,
    );
    for (const dz of [-0.62, 0.62]) {
        k.at(sx + 1.3, 0, sz + dz, -HALF, () => F.armchair(k, '#c2a57c'));
        plan.crowdAt(sx + 1.3, sz + dz);
        plan.addSpot(key, 'lounge', x0 + 0.78, sz + dz, HALF, true);
    }
    stand(site, k, x0 + 0.5, z1 - 0.55, 0, () => F.floorLamp(k), [0.3, 0.3]);
    stand(
        site,
        k,
        x1 - 0.6,
        z1 - 0.65,
        0,
        () => F.palm(k, 1.2, 'brass'),
        [0.5, 0.5],
    );
    stand(
        site,
        k,
        x1 - 0.55,
        z0 + 0.65,
        0,
        () => F.fig(k, 1.1, 'white'),
        [0.5, 0.5],
    );

    for (let i = 1; i < count; i++) {
        desk(site, k, key, x1 - 1.6 - (i - 1) * 2, z1 - 2.4, i, {
            accent,
            width: 1.45,
        });
    }
    site.glows.set(key, ['#ffe2bd', 0.52]);
}

/* ----- Pantry and meeting room ----- */

function pantry(site, key) {
    const [x0, z0, x1, z1] = ROOMS[key].r;
    const k = site.kit(key);
    const { plan } = site;
    site.floors.lay('tile', x0, z0, x1, z1, 0.012, '#f0e9dc');
    site.enclose(key);
    site.panel(key, 'W', { color: '#5f7f73', surface: 'matte' });
    site.panel(key, 'W', {
        from: 0.9,
        to: 1.5,
        color: '#f3efe6',
        surface: 'gloss',
    });
    site.panel(key, 'N', { color: '#dfe6dc', surface: 'matte' });
    site.skirting(key);

    // Coffee along the west wall
    const cz = z0 + 4.6;
    stand(
        site,
        k,
        x0 + 0.4,
        cz,
        HALF,
        () => F.pantryCounter(k, 5.2),
        [5.2, 0.64],
    );
    site.hang(key, 'W', cz + 0.7, (w) => {
        F.wallShelf(w, 2.9, 1.62, 2);
        F.wallShelf(w, 2.9, 1.98, 8);
    });
    for (let i = 0; i < 3; i++)
        plan.addSpot(
            'pantry',
            'coffee',
            x0 + 1.25,
            cz + 1.75 - i * 1.15,
            -HALF,
        );
    stand(
        site,
        k,
        x0 + 0.48,
        z0 + 1.15,
        HALF,
        () => F.homeFridge(k),
        [0.72, 0.68],
    );
    stand(site, k, x0 + 2.1, z0 + 0.52, 0, () => F.vending(k), [1, 0.8]);
    stand(
        site,
        k,
        x0 + 3.05,
        z0 + 0.35,
        0,
        () => F.waterCooler(k),
        [0.34, 0.34],
    );
    site.hang(key, 'N', x1 - 1.9, (w) =>
        F.whiteboard(w, 1.9, 'jobs', '#5f7f73', 9),
    );
    site.hang(key, 'N', x1 - 3.3, (w) => F.wallClock(w, 1.85, 12, 5, 0.2));

    const seats = ['#d28a4a', '#5f7f73', '#d9b25f', '#b8543a'];
    for (const [n, [x, z]] of [
        [x0 + 5, z0 + 2.9],
        [x0 + 7.9, z0 + 6.9],
        [x0 + 4.4, z0 + 8.3],
    ].entries()) {
        stand(
            site,
            k,
            x,
            z,
            0,
            () =>
                F.roundTable(k, 0.55, 0.74, {
                    top: WOOD.pale,
                    surface: 'wood',
                    base: '#2c2a28',
                    foot: 'black',
                }),
            [0.8, 0.8],
            0,
        );
        k.at(x, 0.74, z, n, () => F.vaseOfFlowers(k, undefined, 0.7));
        for (let i = 0; i < 4; i++) {
            const a = i * HALF + n * 0.4;
            const [sx, sz] = [x + Math.sin(a) * 0.82, z + Math.cos(a) * 0.82];
            k.at(sx, 0, sz, a + Math.PI, () =>
                F.sideChair(k, seats[(i + n) % 4], WOOD.oak),
            );
            plan.addSpot('pantry', 'table', sx, sz, a + Math.PI, true);
        }
        k.at(x, 0, z, 0, () => F.pendant(k, 1.9, 0.19));
    }
    stand(
        site,
        k,
        x1 - 0.6,
        z1 - 0.65,
        0,
        () => F.palm(k, 1.05, 'white'),
        [0.5, 0.5],
    );
    stand(
        site,
        k,
        x0 + 0.55,
        z1 - 0.6,
        0,
        () => F.fig(k, 0.9, 'clay'),
        [0.5, 0.5],
    );
    site.glows.set(key, ['#fff0d9', 0.55]);
}

function meetingRoom(site, key) {
    const [x0, z0, x1, z1] = ROOMS[key].r;
    const k = site.kit(key);
    const { plan } = site;
    const [cx, cz] = [(x0 + x1) / 2, (z0 + z1) / 2 + 0.6];
    site.floors.lay('carpet', x0, z0, x1, z1, 0.012, '#8d97a8');
    site.enclose(key, { glazed: 'EWS' });
    site.panel(key, 'N', { color: WOOD.walnut, surface: 'wood' });
    site.hang(key, 'N', cx + 3.6, (w) =>
        F.wallScreen(w, 2.5, '#2f6fb0', 1, 0.98),
    );
    site.hang(key, 'N', cx - 3.5, (w) =>
        F.whiteboard(w, 2.4, 'chart', '#2f6fb0', 4),
    );
    plan.addSpot('meeting', 'whiteboard', cx - 3.5, z0 + 1.05, 0.35);

    k.at(cx, 0, cz, 0, () => F.rug(k, 8.2, 4.6, '#5b6880', '#46526a'));
    // One long table with rounded ends
    k.loft(
        [
            { y: 0, w: 3.05, d: 0.83 },
            { y: 0.02, w: 3.1, d: 0.86 },
            { y: 0.05, w: 3.1, d: 0.86 },
            { y: 0.06, w: 3.07, d: 0.84 },
        ],
        cx,
        0.69,
        cz,
        WOOD.walnut,
        'lacquer',
        { round: 5, sides: 40 },
    );
    for (const side of [-1, 1]) {
        k.box(0.9, 0.66, 0.5, cx + side * 1.75, 0.03, cz, WOOD.dark, 'wood');
        k.box(0.96, 0.035, 0.56, cx + side * 1.75, 0, cz, BRASS, 'brass', {
            bevel: 0.006,
        });
    }
    k.box(2.2, 0.004, 0.18, cx, 0.75, cz, '#26282c', 'black', { bevel: 0 });
    plan.solid(cx, cz, 6.2, 1.7, 0);
    k.ground(cx, cz, 6, 1.6, 0, 0.7);
    for (let i = 0; i < 4; i++) {
        const x = cx - 2.25 + i * 1.5;
        for (const side of [-1, 1]) {
            const face = side < 0 ? 0 : Math.PI;
            k.at(x, 0, cz + side * 1.2, face, () =>
                F.officeChair(k, '#3a4150'),
            );
            plan.addSpot('meeting', 'table', x, cz + side * 1.16, face, true);
            if (luck(i * 3 + side) > 0.35) {
                k.box(
                    0.21,
                    0.006,
                    0.3,
                    x + 0.02,
                    0.75,
                    cz + side * 0.55,
                    '#fbfaf6',
                    'matte',
                    { bevel: 0, turn: side * 0.1 },
                );
                k.tube(
                    0.032,
                    0.09,
                    x + 0.3,
                    0.75,
                    cz + side * 0.5,
                    '#f4f1ea',
                    'gloss',
                    { sides: 12, ground: false },
                );
            }
        }
    }
    k.at(cx, 0.755, cz, 0.6, () =>
        F.vaseOfFlowers(k, ['#f7efe2', '#e9d9c4', '#d7b98f'], 1),
    );
    k.at(cx, 0, cz, 0, () => F.lightBar(k, 4.6));
    stand(
        site,
        k,
        x1 - 0.6,
        z1 - 0.65,
        0,
        () => F.fig(k, 1.15, 'brass'),
        [0.5, 0.5],
    );
    stand(
        site,
        k,
        x0 + 0.6,
        z1 - 0.65,
        0,
        () => F.palm(k, 1.1, 'white'),
        [0.5, 0.5],
    );
    stand(
        site,
        k,
        x1 - 0.45,
        cz,
        -HALF,
        () => {
            k.box(2, 0.72, 0.42, 0, 0.04, 0, WOOD.walnut, 'lacquer');
            k.tube(0.07, 0.24, -0.5, 0.76, 0, F.IVORY, 'gloss', {
                sides: 14,
                ground: false,
            });
            for (let i = 0; i < 4; i++)
                k.tube(
                    0.035,
                    0.1,
                    0.1 + i * 0.12,
                    0.76,
                    0.04,
                    '#dfe9ee',
                    'gloss',
                    { sides: 10, ground: false },
                );
        },
        [2, 0.42],
        0.05,
    );
    site.glows.set(key, ['#ffeccf', 0.5]);
}

/* ----- CORE1: the lobby ----- */

function lobby(site, key) {
    const [x0, z0, x1, z1] = ROOMS[key].r;
    const k = site.kit(key);
    const { plan, floors } = site;
    const [cx, cz] = [-25, 13];

    floors.lay('marble', x0, z0, x1, z1, 0.012);
    // A frame of dark stone with brass lines around the hall, and the way in from the street
    const line = (ax, az, bx, bz) =>
        floors.lay('stone', ax, az, bx, bz, 0.016, '#b98f4e');
    const dark = (ax, az, bx, bz) =>
        floors.lay('marble', ax, az, bx, bz, 0.015, '#4a4541');
    for (const [a, b] of [
        [z0 + 1, z0 + 1.3],
        [z1 - 1.3, z1 - 1],
    ])
        dark(x0 + 1.9, a, x1 - 1, b);
    for (const [a, b] of [
        [x0 + 1.9, x0 + 2.2],
        [x1 - 1.3, x1 - 1],
    ])
        dark(a, z0 + 1.3, b, z1 - 1.3);
    for (const z of [z0 + 1.34, z1 - 1.38])
        line(x0 + 2.2, z, x1 - 1.3, z + 0.04);
    for (const x of [x0 + 2.24, x1 - 1.38])
        line(x, z0 + 1.34, x + 0.04, z1 - 1.34);

    site.enclose(key, { glazed: 'S' });
    site.panel(key, 'N', { color: '#e8dcc6', surface: 'matte' });
    site.panel(key, 'N', {
        to: 1.05,
        color: WOOD.walnut,
        depth: 0.036,
        surface: 'wood',
    });
    site.panel(key, 'W', { color: '#e8dcc6', surface: 'matte' });
    site.panel(key, 'E', { color: '#e8dcc6', surface: 'matte' });
    site.panel(key, 'E', {
        to: 1.05,
        color: WOOD.walnut,
        depth: 0.036,
        surface: 'wood',
    });
    site.skirting(key, WOOD.dark, 0.14);

    // Reception in front of the wall with the hotel's name
    stand(site, k, cx, cz, 0, () => F.reception(k, 7), [7, 0.76], 0.12);
    stand(
        site,
        k,
        cx,
        z0 + 3.5,
        0,
        () => F.featureWall(k, 7.4, 2.5),
        [7.4, 0.3],
        0.1,
    );
    for (let i = 0; i < 4; i++) {
        const x = cx - 2.6 + i * 1.75;
        plan.addSpot(key, 'counter', x, cz - 0.92, 0);
        plan.addSpot(key, 'guest', x, cz + 0.98, Math.PI);
        plan.addHome(key, x, cz - 0.92, 0, false, 'front');
        k.at(x + 0.32, 1.07, cz - 0.02, Math.PI, () => {
            F.monitor(k, '#9a6b2f', i, 0.42);
            k.box(0.34, 0.014, 0.12, 0, 0, 0.2, '#e4e6e8', 'satin', {
                bevel: 0.004,
            });
        });
    }
    k.at(cx + 3.15, 1.07, cz + 0.05, 0, () =>
        F.vaseOfFlowers(k, ['#f7efe2', '#e6b6a2', '#d9836b'], 1.7),
    );
    k.at(cx - 3.2, 1.07, cz + 0.05, 0, () => F.tableLamp(k));
    k.lathe(
        [
            [0.05, 0],
            [0.05, 0.012],
            [0.036, 0.034],
            [0.01, 0.045],
            [0, 0.055],
        ],
        cx - 0.1,
        1.07,
        cz + 0.2,
        BRASS,
        'brass',
        { sides: 16, ground: false },
    );
    plan.addSpot(key, 'desk', cx, cz - 0.92, 0);

    // The way to the rooms: lifts in the middle, doors left and right of them
    for (let i = 0; i < 6; i++) {
        const z = z0 + 1.7 + i * 2.35;
        site.hang(key, 'W', z, (w) =>
            i === 2 || i === 3 ? F.elevator(w) : F.woodenDoor(w),
        );
        if (i < 5) site.hang(key, 'W', z + 1.17, (w) => F.sconce(w));
        plan.addSpot(key, 'rooms', x0 + 0.8, z, -HALF);
        k.at(x0 + 0.65, 0, z, HALF, () =>
            F.rug(k, 1.3, 0.75, '#7c2430', '#5d1b25'),
        );
    }

    // Two sitting groups with a clear axis from the street to the desk
    const lounge = (x, z, mirror, cloth, pillows) => {
        k.at(x, 0, z, 0, () => F.rug(k, 4.6, 3.6, '#27385a', BRASS));
        stand(
            site,
            k,
            x,
            z - 1.35,
            0,
            () => F.sofa(k, 2.5, cloth, { pillows }),
            [2.5, 0.92],
        );
        stand(
            site,
            k,
            x,
            z,
            0,
            () => F.coffeeTable(k, 1.25, 0.66),
            [1.25, 0.66],
            0,
        );
        k.at(x - 0.25, 0.4, z, 0, () => F.vaseOfFlowers(k, undefined, 0.8));
        k.box(0.24, 0.03, 0.17, x + 0.3, 0.395, z + 0.05, '#8c3b30', 'matte', {
            turn: 0.3,
            bevel: 0.004,
        });
        for (const side of [-1, 1]) {
            k.at(x + side * 1.65, 0, z + 0.1, -side * HALF, () =>
                F.armchair(k, side === mirror ? '#b98a56' : '#8f9d8b'),
            );
            plan.addSpot(
                key,
                'lounge',
                x + side * 1.63,
                z + 0.1,
                -side * HALF,
                true,
            );
            plan.addSpot(key, 'lounge', x + side * 0.62, z - 1.27, 0, true);
        }
        stand(
            site,
            k,
            x + mirror * 1.75,
            z - 1.5,
            0,
            () => F.floorLamp(k),
            [0.3, 0.3],
            0.02,
        );
    };
    lounge(-19, 18.4, 1, '#e2d6c2', ['#27385a', BRASS]);
    lounge(-30.4, 18.2, -1, '#e2d6c2', ['#8c3b30', '#27385a']);

    k.at(cx, 0, 18.6, 0, () => F.rug(k, 2.6, 6.6, '#7c2430', BRASS));
    k.at(cx, 0, 16.4, 0, () => F.chandelier(k));
    for (const side of [-1, 1])
        stand(
            site,
            k,
            cx + side * 2.75,
            z1 - 0.75,
            0,
            () => F.palm(k, 1.35, 'brass'),
            [0.5, 0.5],
        );
    stand(
        site,
        k,
        x1 - 0.75,
        z1 - 0.8,
        0,
        () => F.fig(k, 1.3, 'white'),
        [0.5, 0.5],
    );
    stand(
        site,
        k,
        x1 - 0.8,
        z0 + 0.8,
        0,
        () => F.palm(k, 1.25, 'white'),
        [0.5, 0.5],
    );
    stand(
        site,
        k,
        x1 - 0.35,
        z0 + 4,
        -HALF,
        () => F.consoleTable(k, 1.7, 1),
        [1.7, 0.36],
    );
    site.hang(key, 'E', z0 + 4, (w) => F.framed(w, 1.7, 1.05, 1.32, 1));
    site.hang(key, 'E', z0 + 9.4, (w) => F.framed(w, 1.5, 1.1, 1.2, 2));
    for (const z of [z0 + 2.4, z0 + 6.6, z0 + 11.6])
        site.hang(key, 'E', z, (w) => F.sconce(w));
    for (const x of [-33, -28.4, -21.6, -17])
        site.hang(key, 'N', x, (w) => F.sconce(w));

    for (const side of [-1, 1]) {
        stand(
            site,
            k,
            cx + side * 4.75,
            z0 + 3.55,
            0,
            () => F.column(k),
            [0.6, 0.6],
            0.05,
        );
        stand(
            site,
            k,
            cx + side * 2.05,
            16,
            0,
            () => F.ropeLine(k, 2.6),
            [0.2, 2.6],
            0,
        );
    }

    // Bell desk and housekeeping
    stand(site, k, -21.4, 21.3, 0.25, () => F.luggageCart(k), [1.1, 0.7]);
    const linen = x0 + 3;
    stand(site, k, linen - 0.6, z1 - 0.95, 0, () => F.linenCart(k), [1.7, 0.6]);
    for (let i = 0; i < 6; i++)
        plan.addHome(
            key,
            linen - 0.9 + (i % 3) * 0.85,
            z1 - 1.95 - Math.floor(i / 3) * 0.75,
            0,
            false,
            'hk',
        );

    if (site.christmas) {
        stand(
            site,
            k,
            x1 - 2.3,
            z0 + 2.4,
            0,
            () => F.christmasTree(k, 2.6),
            [1.3, 1.3],
        );
    } else {
        stand(
            site,
            k,
            x1 - 2.3,
            z0 + 2.4,
            0,
            () => F.fig(k, 1.35, 'brass'),
            [0.5, 0.5],
        );
    }
    site.glows.set(key, ['#ffe0b4', 0.55]);
}

/* ----- CORE2: kitchen, restaurant and bar ----- */

function restaurant(site, key) {
    const [x0, z0, x1, z1] = ROOMS[key].r;
    const k = site.kit(key);
    const { plan, floors } = site;
    const kz = z0 + 4.4; // the pass between kitchen and tables
    const tables = [];

    floors.lay('tile', x0, z0, x1, kz + 0.1, 0.012, '#e3e6e4');
    floors.lay('oak', x0, kz + 0.1, x1, z1, 0.012);
    floors.lay('stone', x0, kz + 0.06, x1, kz + 0.16, 0.014, '#b98f4e');
    site.enclose(key, { glazed: 'S' });
    site.panel(key, 'N', { color: '#f4f2ec', surface: 'gloss' });
    site.panel(key, 'E', { color: '#2f4a45', surface: 'matte' });
    site.panel(key, 'W', { color: '#2f4a45', surface: 'matte' });
    site.panel(key, 'E', {
        to: 0.95,
        color: WOOD.walnut,
        depth: 0.036,
        surface: 'wood',
    });
    site.panel(key, 'W', {
        to: 0.95,
        color: WOOD.walnut,
        depth: 0.036,
        surface: 'wood',
    });

    // Kitchen: stoves under one hood, cold storage and worktops on the other side of the door
    for (let i = 0; i < 5; i++) {
        const x = x0 + 1.45 + i * 1.9;
        stand(site, k, x, z0 + 0.52, 0, () => F.stove(k, i), [1.5, 0.8], 0.1);
        plan.addSpot(key, 'stove', x, z0 + 1.32, Math.PI);
        plan.addHome(key, x, z0 + 1.32, Math.PI, false, 'kitchen');
    }
    k.at(x0 + 5.25, 0, z0 + 0.55, 0, () => F.hood(k, 9.3));
    stand(
        site,
        k,
        x0 + 5,
        z0 + 2.75,
        0,
        () => F.worktop(k, 5.6, 1),
        [5.6, 0.72],
        0.05,
    );
    for (let i = 0; i < 2; i++)
        stand(
            site,
            k,
            x1 - 0.95 - i * 1.4,
            z0 + 0.5,
            0,
            () => F.fridge(k),
            [1.3, 0.75],
            0.1,
        );
    stand(
        site,
        k,
        x1 - 6.6,
        z0 + 0.5,
        0,
        () => F.worktop(k, 4.6, 0),
        [4.6, 0.72],
        0.1,
    );
    site.hang(key, 'N', x1 - 6.6, (w) => {
        for (const y of [1.45, 1.85]) {
            w.box(4.4, 0.03, 0.3, 0, y, 0.16, '#c9cdd1', 'steel');
            for (let i = 0; i < 12; i++)
                w.tube(
                    0.09,
                    0.1 + luck(i + y) * 0.1,
                    -2 + i * 0.36,
                    y + 0.03,
                    0.16,
                    luck(i * y) > 0.5 ? '#b4bac0' : '#c4703c',
                    'steel',
                    { sides: 14 },
                );
        }
    });
    for (let i = 0; i < 4; i++)
        plan.addHome(
            key,
            x1 - 2.6 - i * 1.5,
            z0 + 1.5,
            Math.PI,
            false,
            'kitchen',
        );
    for (const x of [x0 + 5, x1 - 6.2])
        stand(site, k, x, kz, 0, () => F.pass(k, 8), [8, 0.6], 0.1);
    for (let i = 0; i < 3; i++) {
        const x = x0 + 3 + i * 2.2;
        plan.addSpot(key, 'pass', x, kz + 0.9, Math.PI);
        plan.addSpot(key, 'passk', x, kz - 0.8, 0);
        plan.addHome(key, x, kz + 0.9, Math.PI, false, 'floor');
    }

    // The restaurant's own tables, each under its lamp. Tables for more than two get four chairs
    const places =
        site.tablePlan.length > 0
            ? site.tablePlan.slice(0, 12)
            : Array.from({ length: 8 }, (_, i) => ({ seats: i % 2 ? 2 : 4 }));
    const rows = Math.max(2, Math.ceil(places.length / 4));
    places.forEach(({ name = null, seats: chairs = 2 }, n) => {
        const [r, c] = [Math.floor(n / 4), n % 4];
        const x = x0 + 4.1 + c * 3.95;
        const z = rows === 2 ? kz + 4.05 + r * 4.4 : kz + 3.35 + r * 3.35;
        stand(site, k, x, z, 0, () => F.diningTable(k, n), [1.4, 1.4], 0);
        k.at(x, 0, z, 0, () => F.pendant(k, 1.92, 0.2));
        const turns = chairs > 2 ? [0, Math.PI, HALF, -HALF] : [0, Math.PI];
        const seats = turns.map((a) => {
            const seat = {
                x: x + Math.sin(a),
                z: z + Math.cos(a),
                face: a + Math.PI,
                seat: true,
            };
            k.at(seat.x, 0, seat.z, seat.face, () =>
                F.sideChair(k, c % 2 ? '#a5552f' : '#2f5a52'),
            );
            plan.crowdAt(seat.x, seat.z);
            return seat;
        });
        // The waiter stands between two chairs
        const side =
            chairs > 2
                ? { x: x + 0.95, z: z + 0.95, face: -2.356 }
                : { x: x + 1.15, z, face: -HALF };
        tables.push({ x, z, seats, side, name, places: chairs, busy: false });
        plan.addSpot(key, 'tables', side.x, side.z, side.face);
    });

    // The bar along the east wall
    const bz = z0 + 9.6;
    stand(site, k, x1 - 2.1, bz, -HALF, () => F.bar(k, 6.4), [6.4, 0.6], 0.1);
    stand(
        site,
        k,
        x1 - 0.18,
        bz,
        -HALF,
        () => F.bottleWall(k, 6, 1.95),
        [6, 0.4],
        0.05,
    );
    const stools = [];
    for (let i = 0; i < 5; i++) {
        const z = bz - 2.4 + i * 1.2;
        k.at(x1 - 2.95, 0, z, HALF, () => F.barStool(k, '#a5552f'));
        plan.crowdAt(x1 - 2.95, z);
        stools.push({ x: x1 - 2.95, z, face: HALF });
        k.at(x1 - 2.1, 0, z, 0, () =>
            F.pendant(k, 1.85, 0.1, { power: 0.45, reach: 1.6 }),
        );
    }
    plan.addSpot(key, 'bar', x1 - 1.15, bz, -HALF);
    plan.addHome(key, x1 - 1.15, bz - 0.9, -HALF, false, 'floor');

    // Cashier at the guests' door
    stand(
        site,
        k,
        x0 + 1.05,
        z1 - 2.7,
        HALF,
        () => k.at(0, 0, 0, Math.PI, () => F.till(k, 1.9)),
        [1.9, 0.6],
        0.1,
    );
    plan.addSpot(key, 'pos', x0 + 0.45, z1 - 2.7, HALF);
    plan.addSpot(key, 'desk', x0 + 0.45, z1 - 2.7, HALF);
    plan.addHome(key, x0 + 0.45, z1 - 2.7, HALF, false, 'cashier');
    plan.addSpot(key, 'hall', x0 + 2.2, z1 - 1.3, HALF);
    for (const [x, z, w] of [
        [x0 + 2.05, kz + 1.55, 2.2],
        [x0 + 12, kz + 1.45, 3.2],
    ])
        stand(site, k, x, z, 0, () => F.planter(k, w), [w, 0.34], 0.05);
    stand(
        site,
        k,
        x0 + 0.7,
        z1 - 0.7,
        0,
        () => F.palm(k, 1.25, 'brass'),
        [0.5, 0.5],
    );
    stand(
        site,
        k,
        x1 - 0.75,
        z1 - 0.7,
        0,
        () => F.fig(k, 1.2, 'white'),
        [0.5, 0.5],
    );
    stand(
        site,
        k,
        x0 + 1.5,
        z0 + 10.35,
        HALF,
        () => F.hostStand(k),
        [0.62, 0.44],
        0.05,
    );
    // A grand piano by the window
    k.at(x1 - 4.9, 0, z1 - 1.9, 0, () =>
        k.lathe(
            [
                [1.75, 0],
                [1.75, 0.02],
                [0, 0.021],
            ],
            0,
            0,
            0,
            '#5d1b25',
            'rug',
            { sides: 48, ground: false },
        ),
    );
    stand(site, k, x1 - 5, z1 - 2.1, 0.5, () => F.piano(k), [1.7, 2], 0);
    site.hang(key, 'W', kz + 1.5, (w) => F.framed(w, 1, 0.75, 1.3, 2));
    site.hang(key, 'W', z1 - 2.7, (w) => F.framed(w, 1.5, 0.95, 1.25, 1));
    for (const z of [kz + 0.7, z1 - 4.4, z1 - 1.2])
        site.hang(key, 'W', z, (w) => F.sconce(w));

    for (let i = 0; i < 15; i++) {
        plan.addHome(
            key,
            x0 + 6.1 + (i % 4) * 3.95,
            i < 4
                ? kz + 1.9 + (i % 2) * 0.3
                : kz + 6.3 + Math.floor(i / 4) * 0.7,
            i % 2 ? 0.6 : -0.6,
            false,
            'floor',
        );
    }
    site.tables = tables;
    site.stools = stools;
    site.glows.set(key, ['#ffd9a6', 0.42]);
}

/* ----- LOG1: warehouse ----- */

function warehouse(site, key, count) {
    const [x0, z0, x1, z1] = ROOMS[key].r;
    const k = site.kit(key);
    const { plan, floors } = site;
    const accent = '#41658f';
    floors.lay('concrete', x0, z0, x1, z1, 0.012, '#d6d5d0');
    site.enclose(key);
    site.panel(key, 'N', { color: '#dfe3e6', surface: 'matte' });
    site.panel(key, 'N', {
        to: 1.1,
        color: '#4c6b8f',
        depth: 0.036,
        surface: 'satin',
    });
    site.panel(key, 'W', {
        to: 1.1,
        color: '#4c6b8f',
        depth: 0.036,
        surface: 'satin',
    });
    const stripe = (ax, az, bx, bz) =>
        floors.lay('concrete', ax, az, bx, bz, 0.017, '#f0b429');
    const [ra, rb] = [z0 + 4, z0 + 11];
    for (const x of [x0 + 0.7, x1 - 0.8])
        stripe(x, ra - 0.6, x + 0.09, rb + 0.7);
    for (const z of [ra - 0.6, rb + 0.61])
        stripe(x0 + 0.7, z, x1 - 0.71, z + 0.09);

    // Racks, with their goods as separate pieces: kit `stock` holds the cartons in the order they run out
    const goods = site.kit('stock');
    const xs = [x0 + 2.1, x0 + 5.1, x0 + 8.9, x0 + 11.9];
    const loads = [];
    xs.forEach((x, n) => {
        stand(
            site,
            k,
            x,
            (ra + rb) / 2,
            0,
            () => F.rack(k, 6.6),
            [0.95, 6.6],
            0.1,
        );
        const aisle = n < 2 ? 1.2 : -1.2;
        for (const z of [ra + 1.6, rb - 1.6])
            plan.addSpot(key, 'shelves', x + aisle, z, n < 2 ? -HALF : HALF);
        for (let level = 0; level < 3; level++) {
            for (let i = 0; i < 6; i++)
                loads.push({
                    x,
                    z: ra + 0.75 + i * 1.09,
                    level,
                    seed: n * 40 + level * 9 + i,
                });
        }
    });
    loads.sort((a, b) => luck(a.seed * 3.7) - luck(b.seed * 3.7));
    for (const { x, z, level, seed } of loads) {
        const y = F.RACK_LEVELS[level] + (level ? 0 : 0.03);
        const kind = luck(seed);
        if (level === 0 && kind > 0.6) {
            for (let i = 0; i < 4; i++)
                F.sack(
                    goods,
                    x + (i % 2 ? 0.02 : -0.02),
                    y + i * 0.17,
                    z,
                    i % 2 ? HALF : 0,
                    luck(seed + 1) > 0.5 ? '#d9ccb0' : '#c9d3d6',
                );
        } else if (kind > 0.35) {
            F.carton(goods, x - 0.02, y, z, 0.66, 0.44, 0.78, seed, 0);
            if (kind > 0.55)
                F.carton(
                    goods,
                    x + 0.03,
                    y + 0.44,
                    z - 0.12,
                    0.5,
                    0.26,
                    0.42,
                    seed + 1,
                    0.08,
                );
        } else {
            for (const dz of [-0.26, 0.26])
                F.carton(
                    goods,
                    x,
                    y,
                    z + dz,
                    0.6,
                    0.34 + luck(seed + dz) * 0.18,
                    0.46,
                    seed + dz * 10,
                    0.03,
                );
        }
    }

    // Purchasing: desks along the back wall
    const seats = [x0 + 1.5, x0 + 3.6, x0 + 10.4, x0 + 12.5];
    const desks = Math.max(2, Math.min(4, count));
    seats.slice(0, desks).forEach((x, i) =>
        desk(site, k, key, x, z0 + 1.15, i, {
            accent,
            width: 1.45,
            tag: i ? null : 'manager',
        }),
    );
    plan.addSpot(key, 'desk', x0 + 2.55, z0 + 2.5, Math.PI);
    site.hang(key, 'N', x0 + 2.5, (w) =>
        F.whiteboard(w, 2.2, 'chart', accent, 6),
    );
    site.hang(key, 'N', x1 - 2.6, (w) =>
        F.whiteboard(w, 2.2, 'jobs', '#e07b28', 8),
    );
    for (let i = desks; i < count; i++) {
        const n = i - desks;
        plan.addHome(
            key,
            xs[n % 4] + (n % 4 < 2 ? 1.25 : -1.25),
            ra + 2.6 + Math.floor(n / 4) * 1.4,
            n % 4 < 2 ? -HALF : HALF,
            false,
        );
    }

    // Dock: goods in and out through the roller door
    site.hang(key, 'S', 18, (w) => F.rollerDoor(w, 3.4, 0.86));
    for (const [x, z, n] of [
        [x0 + 2, z1 - 1.8, 3],
        [x0 + 3.5, z1 - 1.6, 2],
        [x1 - 1.9, z1 - 1.8, 3],
    ]) {
        stand(
            site,
            k,
            x,
            z,
            0,
            () => {
                F.pallet(k);
                for (let i = 0; i < n; i++)
                    for (const dx of [-0.26, 0.26])
                        for (const dz of [-0.24, 0.24])
                            F.carton(
                                k,
                                dx,
                                0.12 + i * 0.38,
                                dz,
                                0.5,
                                0.37,
                                0.46,
                                i * 4 + dx * 3 + dz + x,
                                0,
                            );
            },
            [1.1, 0.96],
            0.05,
        );
    }
    stand(
        site,
        k,
        x1 - 3.7,
        z1 - 1.9,
        0.5,
        () => F.palletJack(k),
        [0.7, 1.4],
        0,
    );
    plan.addSpot(key, 'dock', 18, z1 - 1.4, 0);
    site.glows.set(key, ['#f3f1e6', 0.5]);
}

/* ----- LOG2: garage and dispatch ----- */

function garage(site, key, count) {
    const [x0, z0, x1, z1] = ROOMS[key].r;
    const k = site.kit(key);
    const { plan, floors } = site;
    const accent = '#3f6f73';
    floors.lay('concrete', x0, z0, x1, z1, 0.012, '#c3c5c4');
    site.enclose(key);
    site.panel(key, 'N', { color: '#dfe3e6', surface: 'matte' });
    site.panel(key, 'N', {
        to: 1.1,
        color: '#c0573a',
        depth: 0.036,
        surface: 'satin',
    });
    site.panel(key, 'E', {
        to: 1.1,
        color: '#c0573a',
        depth: 0.036,
        surface: 'satin',
    });
    const stripe = (ax, az, bx, bz, tint = '#f4f1ea') =>
        floors.lay('concrete', ax, az, bx, bz, 0.017, tint);
    const bays = [x0 + 3.75, x0 + 6.45];
    const bayZ = z1 - 4.6;
    for (const x of [bays[0] - 1.35, bays[0] + 1.35, bays[1] + 1.35])
        stripe(x - 0.045, bayZ - 2.7, x + 0.045, bayZ + 2.5);
    stripe(bays[0] - 1.35, bayZ - 2.75, bays[1] + 1.35, bayZ - 2.66);
    site.bays = bays.map((x) => {
        plan.solid(x, bayZ, 1.75, 4.5, 0.05);
        plan.addSpot(key, 'cars', x - 1.35, bayZ - 0.4, HALF);
        return { x, z: bayZ };
    });

    // Dispatch desk and the key board
    desk(site, k, key, x0 + 1.7, z0 + 1.2, 6, {
        accent,
        width: 1.5,
        tag: 'manager',
    });
    plan.addSpot(key, 'desk', x0 + 1.7, z0 + 2.7, Math.PI);
    site.hang(key, 'N', x0 + 1.8, (w) =>
        F.whiteboard(w, 2, 'calendar', accent, 11),
    );
    site.hang(key, 'N', x1 - 1.5, (w) => {
        w.box(1.1, 0.75, 0.06, 0, 1.15, 0.03, WOOD.walnut, 'wood');
        for (let i = 0; i < 12; i++) {
            const [x, y] = [
                -0.42 + (i % 6) * 0.17,
                1.62 - Math.floor(i / 6) * 0.32,
            ];
            w.box(0.02, 0.02, 0.04, x, y, 0.075, BRASS, 'brass', { bevel: 0 });
            if (luck(i) > 0.3)
                w.box(
                    0.035,
                    0.09,
                    0.008,
                    x,
                    y - 0.1,
                    0.085,
                    ['#c8452f', '#3b7fc4', '#eaa63a'][i % 3],
                    'satin',
                    { bevel: 0.002 },
                );
        }
    });
    plan.addSpot(key, 'keys', x1 - 1.5, z0 + 0.95, Math.PI);
    for (let i = 1; i < count; i++)
        plan.addHome(
            key,
            x0 + 4.3 + ((i - 1) % 3) * 1.5,
            z0 + 2.9 + Math.floor((i - 1) / 3) * 1.1,
            Math.PI,
            false,
        );

    stand(
        site,
        k,
        x1 - 0.55,
        z0 + 5.3,
        -HALF,
        () => F.toolBench(k),
        [1.8, 0.7],
        0.05,
    );
    stand(site, k, x1 - 0.6, z0 + 7.3, 0, () => F.tires(k), [0.65, 0.65], 0.02);
    stand(site, k, x0 + 0.55, z1 - 7.6, 0, () => F.cone(k), [0.3, 0.3], 0);
    stand(site, k, x0 + 0.55, z1 - 6.9, 0, () => F.cone(k), [0.3, 0.3], 0);
    stand(
        site,
        k,
        x0 + 0.5,
        z1 - 1,
        0,
        () => F.snakePlant(k, 1.1),
        [0.4, 0.4],
        0,
    );
    site.hang(key, 'S', 30, (w) => F.rollerDoor(w, 5.4, 0.88));
    site.glows.set(key, ['#f3f1e6', 0.5]);
}

/* ----- Corridors and the open hall in the middle ----- */

function halls(site) {
    const k = site.kit('hall');
    const { plan, floors } = site;
    // Stone everywhere the rooms leave open, with a woven runner down both corridors
    for (const [ax, az, bx, bz] of [
        [-35, -12, 35, -8],
        [-35, 3, 35, 7],
        [-25, -8, -23, 3],
        [-11, -8, 8, 3],
        [21, -8, 23, 3],
    ]) {
        floors.lay('stone', ax, az, bx, bz, 0.012, '#eadfcd');
    }
    for (const [az, bz] of [
        [-10.9, -9.1],
        [4.1, 5.9],
    ]) {
        floors.lay('carpet', -34, az, 34, bz, 0.016, '#2b3d61');
        for (const z of [az + 0.1, bz - 0.16])
            floors.lay('carpet', -33.9, z, 33.9, z + 0.06, 0.018, '#d3a85c');
    }
    // The ends of the corridors have a window
    for (const [z0, z1] of [
        [-12, -8],
        [3, 7],
    ]) {
        site.glaze(-35, z0, -35, z1, 'W');
        site.glaze(35, z0, 35, z1, 'E');
        stand(
            site,
            k,
            -34.3,
            (z0 + z1) / 2 - 1.3,
            0,
            () => F.fig(k, 1.1, 'white'),
            [0.5, 0.5],
        );
        stand(
            site,
            k,
            34.3,
            (z0 + z1) / 2 + 1.3,
            0,
            () => F.palm(k, 1.1, 'clay'),
            [0.5, 0.5],
        );
    }

    // The heart of the building: a tree with a round bench, a sitting corner and the attendance kiosk
    stand(site, k, -6.6, -2.5, 0, () => F.treeBench(k), [2.4, 2.4], 0.1);
    stand(site, k, -2, 0, 0, () => F.kiosk(k), [0.5, 0.4], 0.05);
    k.at(3.4, 0, -4.2, 0, () => F.rug(k, 5, 4, '#b9654a', '#d9c7a6'));
    stand(
        site,
        k,
        3.4,
        -5.75,
        0,
        () =>
            F.sofa(k, 2.9, '#3f5878', {
                pillows: [BRASS, '#e2d6c2', '#b8543a'],
            }),
        [2.9, 0.92],
    );
    stand(
        site,
        k,
        3.4,
        -4.2,
        0,
        () => F.coffeeTable(k, 1.35, 0.7),
        [1.35, 0.7],
        0,
    );
    k.at(3.65, 0.4, -4.2, 0, () => F.vaseOfFlowers(k, undefined, 0.9));
    for (const side of [-1, 1])
        k.at(3.4 + side * 1.85, 0, -3.9, -side * HALF, () =>
            F.armchair(k, '#cbb48e'),
        );
    for (const side of [-1, 1]) plan.crowdAt(3.4 + side * 1.85, -3.9);
    stand(site, k, 1.4, -6.2, 0, () => F.floorLamp(k), [0.3, 0.3], 0.02);
    stand(site, k, 5.6, -6.6, 0, () => F.waterCooler(k), [0.36, 0.36], 0.05);
    stand(site, k, 6.9, -7.2, 0, () => F.palm(k, 1.25, 'brass'), [0.5, 0.5]);
    stand(site, k, 6.9, 2.2, 0, () => F.fig(k, 1.2, 'white'), [0.5, 0.5]);
    for (const x of [-9.7, -3.4])
        stand(site, k, x, 2.55, 0, () => F.planter(k, 2), [2, 0.34], 0.05);
    for (const x of [-9.7, -3.2])
        stand(site, k, x, -7.5, 0, () => F.planter(k, 2), [2, 0.34], 0.05);
    plan.common.exit = [{ x: -25, z: 27.2, face: 0 }];
    plan.common.kiosk = [{ x: -2, z: 0.72, face: Math.PI }];
    plan.common.cooler = [
        { x: 5.6, z: -5.6, face: Math.PI },
        { x: -6.6, z: 0.2, face: Math.PI },
        { x: 0.2, z: -2.6, face: 0 },
    ];
}

/** Furnishes the whole building. `count` says how many people work in each department. */
export function buildRooms(site, count) {
    const builders = {
        office,
        adm: administration,
        gm: managersOffice,
        pantry,
        meeting: meetingRoom,
        core1: lobby,
        core2: restaurant,
        log1: warehouse,
        log2: garage,
    };
    for (const [key, room] of Object.entries(ROOMS)) {
        builders[room.kind](site, key, Math.max(1, count[key] ?? 0));
    }
    halls(site);
}
