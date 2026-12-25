/**
 * Floor plan of the Live Office: where the rooms and doors are, which spots people use, and how they walk there.
 *
 * The building stands on x -35..35, z -23..23 (metres, south is towards the street), with a street in front of it.
 * The furniture in rooms.js marks what it covers as blocked, and people find their way around it with A* on a
 * half-metre grid. Rooms that touch share the wall between them.
 */
export const BUILDING = [-35, -23, 35, 23];
export const ROOMS = {
    hr1: { r: [-35, -23, -21.5, -12], doors: [['S', -28.5]], kind: 'office' },
    hr2: { r: [-21.5, -23, -7.5, -12], doors: [['S', -14.5]], kind: 'office' },
    hr3: { r: [-7.5, -23, 6.5, -12], doors: [['S', -0.5]], kind: 'office' },
    hr4: { r: [6.5, -23, 20.5, -12], doors: [['S', 13.5]], kind: 'office' },
    fin: { r: [20.5, -23, 35, -12], doors: [['S', 27.75]], kind: 'office' },
    pantry: {
        r: [-35, -8, -25, 3],
        doors: [
            ['N', -30],
            ['E', -2.5],
        ],
        kind: 'pantry',
        label: 'Pantry',
    },
    meeting: {
        r: [-23, -8, -11, 3],
        doors: [
            ['N', -17],
            ['W', -2.5],
        ],
        kind: 'meeting',
        label: 'Meeting room',
    },
    adm: {
        r: [8, -8, 21, 3],
        doors: [
            ['N', 14.5],
            ['W', -2.5],
        ],
        kind: 'adm',
    },
    gm: { r: [23, -8, 35, 3], doors: [['W', -2.5]], kind: 'gm' },
    core1: {
        r: [-35, 7, -15, 23],
        doors: [
            ['N', -25],
            ['S', -25, 4],
        ],
        kind: 'core1',
    },
    core2: {
        r: [-13, 7, 11, 23],
        doors: [
            ['N', -1],
            ['W', 15],
        ],
        kind: 'core2',
    },
    log1: {
        r: [11, 7, 25, 23],
        doors: [
            ['N', 18],
            ['S', 18, 3.4],
        ],
        kind: 'log1',
    },
    log2: {
        r: [25, 7, 35, 23],
        doors: [
            ['N', 30],
            ['S', 30, 5.4],
        ],
        kind: 'log2',
    },
};

/** Where people come in from: the far side of the street, over the crossing in front of the lobby doors. */
export const ENTRANCE = { x: -25, z: 30.4 };

/** The road: where it starts and ends (z), its two lanes, and the crossing (x from, to). */
export const STREET = {
    near: 25,
    far: 29.4,
    lanes: [26.1, 28.3],
    crossing: [-26.8, -23.2],
};

const CELL = 0.5;
const GX0 = -37;
const GZ0 = -25;
const GW = 148;
const GH = 114;

/** A fresh plan for one visit to the page. */
export function createPlan() {
    const blocked = new Uint8Array(GW * GH);
    const crowded = new Uint8Array(GW * GH); // chairs and posts: people walk around them when they can
    const zoneSpots = {}; // zone => { name: [{x, z, face, seat}] }
    const homes = {}; // zone => [{x, z, face, seat, tag, taken}]
    const common = {}; // spots that belong to no department: kiosk, cooler, exit

    const toCell = (x, z) => [
        Math.floor((x - GX0) / CELL),
        Math.floor((z - GZ0) / CELL),
    ];
    const cellCenter = (cx, cz) => ({
        x: GX0 + (cx + 0.5) * CELL,
        z: GZ0 + (cz + 0.5) * CELL,
    });
    const inGrid = (cx, cz) => cx >= 0 && cz >= 0 && cx < GW && cz < GH;
    const isFree = (cx, cz) => inGrid(cx, cz) && !blocked[cz * GW + cx];

    /** Nobody walks through this rectangle (`pad` keeps shoulders off it). */
    function blockRect(x0, z0, x1, z1, pad = 0.25) {
        const [a, b] = toCell(Math.min(x0, x1) - pad, Math.min(z0, z1) - pad);
        const [c, d] = toCell(Math.max(x0, x1) + pad, Math.max(z0, z1) + pad);
        for (let cz = Math.max(0, b); cz <= Math.min(GH - 1, d); cz++) {
            for (let cx = Math.max(0, a); cx <= Math.min(GW - 1, c); cx++) {
                blocked[cz * GW + cx] = 1;
            }
        }
    }
    /** Free to walk on, but better left to the person who sits or works there. */
    function crowd(x, z, radius = 0.35) {
        const [a, b] = toCell(x - radius, z - radius);
        const [c, d] = toCell(x + radius, z + radius);
        for (let cz = b; cz <= d; cz++) {
            for (let cx = a; cx <= c; cx++) {
                if (inGrid(cx, cz)) crowded[cz * GW + cx] = 1;
            }
        }
    }
    /** Blocks a piece of furniture given by its middle and size. */
    function solid(x, z, w, d, pad = 0.2) {
        blockRect(x - w / 2, z - d / 2, x + w / 2, z + d / 2, pad);
    }
    /** A place people go to: a counter, a stove, a chair (`seat`: they sit down there). */
    function addSpot(zone, name, x, z, face, seat = false) {
        const spots = (zoneSpots[zone] ??= {});
        (spots[name] ??= []).push({ x, z, face, seat, name });
        if (seat) crowd(x, z);
    }
    /** A desk or post that belongs to one person. */
    function addHome(zone, x, z, face, seat, tag = null) {
        (homes[zone] ??= []).push({ x, z, face, seat, tag, taken: null });
        crowd(x, z);
    }

    function nearestFree(cx, cz) {
        if (isFree(cx, cz)) return [cx, cz];
        for (let r = 1; r < 12; r++) {
            for (let dz = -r; dz <= r; dz++) {
                for (let dx = -r; dx <= r; dx++) {
                    if (
                        Math.max(Math.abs(dx), Math.abs(dz)) === r &&
                        isFree(cx + dx, cz + dz)
                    )
                        return [cx + dx, cz + dz];
                }
            }
        }
        return [cx, cz];
    }
    function lineFree(a, b) {
        const dist = Math.hypot(b.x - a.x, b.z - a.z);
        const steps = Math.ceil(dist / 0.2);
        for (let i = 1; i < steps; i++) {
            const t = i / steps;
            const [cx, cz] = toCell(
                a.x + (b.x - a.x) * t,
                a.z + (b.z - a.z) * t,
            );
            if (!isFree(cx, cz) || crowded[cz * GW + cx]) return false;
        }
        return true;
    }
    function findPath(from, to) {
        const [sx, sz] = nearestFree(...toCell(from.x, from.z));
        const [tx, tz] = nearestFree(...toCell(to.x, to.z));
        const start = sz * GW + sx,
            goal = tz * GW + tx;
        const g = new Float32Array(GW * GH).fill(Infinity);
        const came = new Int32Array(GW * GH).fill(-1);
        const closed = new Uint8Array(GW * GH);
        const heap = [[0, start]];
        const push = (item) => {
            heap.push(item);
            let i = heap.length - 1;
            while (i > 0) {
                const p = (i - 1) >> 1;
                if (heap[p][0] <= heap[i][0]) break;
                [heap[p], heap[i]] = [heap[i], heap[p]];
                i = p;
            }
        };
        const pop = () => {
            const top = heap[0];
            const last = heap.pop();
            if (heap.length) {
                heap[0] = last;
                let i = 0;
                for (;;) {
                    const l = 2 * i + 1,
                        r = l + 1;
                    let m = i;
                    if (l < heap.length && heap[l][0] < heap[m][0]) m = l;
                    if (r < heap.length && heap[r][0] < heap[m][0]) m = r;
                    if (m === i) break;
                    [heap[m], heap[i]] = [heap[i], heap[m]];
                    i = m;
                }
            }
            return top;
        };
        const h = (cx, cz) => {
            const dx = Math.abs(cx - tx),
                dz = Math.abs(cz - tz);
            return dx + dz + (Math.SQRT2 - 2) * Math.min(dx, dz);
        };
        g[start] = 0;
        let found = start === goal;
        let guard = 0;
        while (heap.length && !found && guard++ < 40000) {
            const [, current] = pop();
            if (closed[current]) continue;
            closed[current] = 1;
            if (current === goal) {
                found = true;
                break;
            }
            const cx = current % GW,
                cz = (current / GW) | 0;
            for (let dz = -1; dz <= 1; dz++) {
                for (let dx = -1; dx <= 1; dx++) {
                    if (!dx && !dz) continue;
                    const nx = cx + dx,
                        nz = cz + dz;
                    if (!isFree(nx, nz)) continue;
                    if (
                        dx &&
                        dz &&
                        (!isFree(cx + dx, cz) || !isFree(cx, cz + dz))
                    )
                        continue; // no corner cutting
                    const n = nz * GW + nx;
                    const cost =
                        g[current] +
                        (dx && dz ? Math.SQRT2 : 1) +
                        crowded[n] * 4;
                    if (cost < g[n]) {
                        g[n] = cost;
                        came[n] = current;
                        push([cost + h(nx, nz), n]);
                    }
                }
            }
        }
        const points = [];
        if (found) {
            for (let n = goal; n !== -1 && n !== start; n = came[n])
                points.push(cellCenter(n % GW, (n / GW) | 0));
            points.reverse();
        }
        points.push({ x: to.x, z: to.z });
        // Straighten: skip every point the person can see past
        const smooth = [];
        let anchor = { x: from.x, z: from.z };
        for (let i = 0; i < points.length; i++) {
            const next = points[i + 1];
            if (next && i < points.length - 2 && lineFree(anchor, next))
                continue;
            smooth.push(points[i]);
            anchor = points[i];
        }
        return smooth;
    }

    // Nobody walks off the map, or over the road next to the crossing
    blockRect(GX0, GZ0, 38, -23.4, 0);
    blockRect(GX0, 31.6, 38, 33, 0);
    blockRect(GX0, GZ0, -35.6, 33, 0);
    blockRect(35.6, GZ0, 38, 33, 0);
    blockRect(-36, STREET.near, STREET.crossing[0], STREET.far, 0);
    blockRect(STREET.crossing[1], STREET.near, 36, STREET.far, 0);

    return {
        zoneSpots,
        homes,
        common,
        toCell,
        cellCenter,
        isFree,
        blockRect,
        crowdAt: crowd,
        solid,
        addSpot,
        addHome,
        nearestFree,
        findPath,
    };
}
