/**
 * Modelling kit of the Live Office. Furniture is built from soft-edged boxes, tubes, balls and lofts, and every
 * piece lands in ONE shared mesh, so a full hotel costs about as much to draw as a single box did before.
 *
 * Sizes are metres, colours are hex strings, and `y` is always the underside of a piece (0 = the floor).
 */
import * as THREE from 'three';

/** The grains of surfaces/grain.webp, in its order: how often each one repeats in a metre, along and across. */
export const GRAINS = [
    ['plain', 0.6, 0.6],
    ['wood', 0.7, 1.5],
    ['cloth', 3, 3],
    ['leather', 1.8, 1.8],
    ['marble', 0.55, 0.55],
    ['metal', 0.9, 0.9],
    ['stone', 0.8, 0.8],
    ['card', 1.4, 1.4],
    ['leaf', 1, 1],
    ['rug', 2.6, 2.6],
];
const grain = (name) => GRAINS.findIndex(([own]) => own === name);

/** Surface => [roughness, metalness, glow by day, glow by night, grain], all but the grain 0..1. See finish.js. */
export const SURFACE = {
    matte: [0.93, 0, 0, 0, grain('plain')],
    satin: [0.5, 0, 0, 0, grain('plain')],
    gloss: [0.16, 0, 0, 0, grain('plain')],
    wood: [0.52, 0, 0, 0, grain('wood')],
    lacquer: [0.24, 0, 0, 0, grain('wood')],
    cloth: [0.95, 0, 0, 0, grain('cloth')],
    leather: [0.46, 0, 0, 0, grain('leather')],
    marble: [0.14, 0, 0, 0, grain('marble')],
    stone: [0.8, 0, 0, 0, grain('stone')],
    card: [0.92, 0, 0, 0, grain('card')],
    rug: [1, 0, 0, 0, grain('rug')],
    leaf: [0.5, 0, 0, 0, grain('leaf')],
    brass: [0.26, 0.92, 0, 0.03, grain('metal')],
    steel: [0.3, 0.85, 0, 0, grain('metal')],
    black: [0.42, 0.25, 0, 0, grain('metal')],
    screen: [0.22, 0, 0.75, 0.55, grain('plain')],
    window: [0.08, 0, 0.3, 0.01, grain('plain')],
    lamp: [0.6, 0, 0.3, 1, grain('plain')],
    water: [0.05, 0, 0.1, 0.5, grain('plain')],
    sign: [0.35, 0.35, 0.12, 0.9, grain('metal')],
};

const palette = new Map();
/** Hex => linear [r, g, b], remembered because the same few colours are used thousands of times. */
function rgb(color) {
    let value = palette.get(color);
    if (!value) {
        const c = new THREE.Color(color);
        value = [c.r, c.g, c.b];
        palette.set(color, value);
    }
    return value;
}

/*
 * The soft box: 24 corners points, three per corner, each with the flat normal of its face. The bevel faces share
 * them, so light rolls over the edges like on a machined part, at 44 triangles a box.
 */
const BOX_POINTS = [];
for (const sx of [-1, 1]) {
    for (const sy of [-1, 1]) {
        for (const sz of [-1, 1]) {
            for (let axis = 0; axis < 3; axis++) {
                BOX_POINTS.push([sx, sy, sz, axis]);
            }
        }
    }
}
const BOX_FACES = [];
const BOX_BEVELS = [];
{
    const at = (sx, sy, sz, axis) =>
        ((sx > 0 ? 4 : 0) + (sy > 0 ? 2 : 0) + (sz > 0 ? 1 : 0)) * 3 + axis;
    const corner = (signs, axis) => at(signs[0], signs[1], signs[2], axis);
    const nominal = (i) => {
        const [sx, sy, sz, axis] = BOX_POINTS[i];
        return [sx, sy, sz].map((s, n) => s * (n === axis ? 1 : 0.8));
    };
    /** Adds a triangle facing away from the middle of the box. */
    const face = (list, a, b, c) => {
        const [p, q, r] = [a, b, c].map(nominal);
        const u = q.map((v, n) => v - p[n]);
        const w = r.map((v, n) => v - p[n]);
        const normal = [
            u[1] * w[2] - u[2] * w[1],
            u[2] * w[0] - u[0] * w[2],
            u[0] * w[1] - u[1] * w[0],
        ];
        const out = normal.reduce(
            (sum, v, n) => sum + v * (p[n] + q[n] + r[n]),
            0,
        );
        list.push(...(out > 0 ? [a, b, c] : [a, c, b]));
    };
    const quad = (list, a, b, c, d) => {
        face(list, a, b, c);
        face(list, a, c, d);
    };
    for (let axis = 0; axis < 3; axis++) {
        const [u, v] = [0, 1, 2].filter((n) => n !== axis);
        for (const s of [-1, 1]) {
            const signs = (a, b) => {
                const out = [0, 0, 0];
                out[axis] = s;
                out[u] = a;
                out[v] = b;
                return out;
            };
            quad(
                BOX_FACES,
                corner(signs(-1, -1), axis),
                corner(signs(1, -1), axis),
                corner(signs(1, 1), axis),
                corner(signs(-1, 1), axis),
            );
            // The two bevels this face starts, each shared with the next axis
            for (const s2 of [-1, 1]) {
                const next = (axis + 1) % 3;
                const run = 3 - axis - next;
                const edge = (end, which) => {
                    const out = [0, 0, 0];
                    out[axis] = s;
                    out[next] = s2;
                    out[run] = end;
                    return corner(out, which);
                };
                quad(
                    BOX_BEVELS,
                    edge(-1, axis),
                    edge(-1, next),
                    edge(1, next),
                    edge(1, axis),
                );
            }
        }
    }
    for (let c = 0; c < 8; c++) {
        face(BOX_BEVELS, c * 3, c * 3 + 1, c * 3 + 2);
    }
}

const place = new THREE.Matrix4();
const spin = new THREE.Matrix4();
const point = new THREE.Vector3();
const direction = new THREE.Vector3();
const euler = new THREE.Euler();

export class Kit {
    /**
     * `grounded` darkens the foot of every piece a little, the way real furniture meets the floor. `light` builds
     * the same pieces with fewer triangles, for phones and weak computers.
     */
    constructor({ grounded = true, light = false } = {}) {
        this.positions = [];
        this.normals = [];
        this.colors = [];
        this.surfaces = [];
        this.grains = [];
        this.cuts = [];
        this.indices = [];
        this.side = 4; // walls only: on which side of the room the piece stands (finish.js officeCut)
        this.footprints = []; // [x, z, width, depth, turn, strength] for the contact shadows
        this.lamps = []; // { x, z, y, reach, color, power } for the light map and the halos
        this.grounded = grounded;
        this.light = light;
        this.frame = new THREE.Matrix4();
        this.turned = 0;
    }

    /** Everything built inside `build` is moved to (x, y, z) and turned around the vertical axis. */
    at(x, y, z, turn, build) {
        const before = this.frame.clone();
        const turnBefore = this.turned;
        place.makeRotationY(turn).setPosition(x, y, z);
        this.frame.multiply(place);
        this.turned += turn;
        build(this);
        this.frame.copy(before);
        this.turned = turnBefore;
        return this;
    }

    /** One vertex, already in the kit's own space; (u, v) is its place on the grain, in metres. */
    vertex(position, normal, color, surface, u = 0, v = 0) {
        this.positions.push(position.x, position.y, position.z);
        this.normals.push(normal.x, normal.y, normal.z);
        const shade = this.grounded
            ? 0.8 + 0.2 * Math.min(1, Math.max(0, position.y / 0.55))
            : 1;
        this.colors.push(color[0] * shade, color[1] * shade, color[2] * shade);
        this.surfaces.push(surface[0], surface[1], surface[2], surface[3]);
        const layer = surface[4];
        const [, along, across] = GRAINS[layer];
        this.grains.push(u * along, v * across, layer);
        this.cuts.push(this.side);
        return this.positions.length / 3 - 1;
    }

    /** How many sides a round piece gets. */
    rounds(sides) {
        return this.light ? Math.max(5, Math.round(sides * 0.6)) : sides;
    }

    /** Local transform of a piece: its middle, its own turn/tilt/lean, then the frame of `at()`. */
    local(x, y, z, { turn = 0, tilt = 0, lean = 0 } = {}) {
        spin.makeRotationFromEuler(euler.set(tilt, turn, lean, 'YXZ'));
        spin.setPosition(x, y, z);
        return spin.premultiply(this.frame);
    }

    /** A box with soft edges. `bevel: 0` gives sharp ones (12 triangles, for tiny or hidden pieces). */
    box(w, h, d, x, y, z, color, surface = 'matte', options = {}) {
        const matrix = this.local(x, y + h / 2, z, options);
        const small = Math.min(w, h, d);
        const wanted = options.bevel ?? Math.min(0.035, small * 0.22);
        const bevel =
            this.light && wanted < 0.03 ? 0 : Math.min(wanted, small * 0.49);
        const half = [w / 2, h / 2, d / 2];
        // The grain runs along the longest side; every piece is cut from another place of the plank
        const long = w >= h && w >= d ? 0 : h >= d ? 1 : 2;
        const [shiftU, shiftV] = [
            (this.positions.length * 0.0137) % 7,
            (x * 1.7 + z) % 7,
        ];
        const tint = rgb(color);
        const finish = SURFACE[surface];
        const base = this.positions.length / 3;
        for (const [sx, sy, sz, axis] of BOX_POINTS) {
            const signs = [sx, sy, sz];
            const inset = (n) =>
                signs[n] * (half[n] - (n === axis ? 0 : bevel));
            point.set(inset(0), inset(1), inset(2)).applyMatrix4(matrix);
            direction
                .set(
                    axis === 0 ? sx : 0,
                    axis === 1 ? sy : 0,
                    axis === 2 ? sz : 0,
                )
                .transformDirection(matrix);
            const [p, q] =
                axis === long
                    ? [(long + 1) % 3, (long + 2) % 3]
                    : [long, 3 - long - axis];
            this.vertex(
                point,
                direction,
                tint,
                finish,
                inset(p) + shiftU,
                inset(q) + shiftV,
            );
        }
        for (const i of BOX_FACES) this.indices.push(base + i);
        if (bevel > 0.0005) {
            for (const i of BOX_BEVELS) this.indices.push(base + i);
        }
        if (y < 0.3 && w > 0.18 && d > 0.18 && options.ground !== false) {
            this.ground(x, z, w, d, options.turn ?? 0, y < 0.05 ? 1 : 0.6);
        }
        return this;
    }

    /**
     * A standing wall from (x0, z0) to (x1, z1). Each end is [bottom, top], so the top can slope down like the cut
     * walls of an architect's model.
     */
    wall(x0, z0, x1, z1, thick, [b0, t0], [b1, t1], color, surface = 'matte') {
        const length = Math.hypot(x1 - x0, z1 - z0) || 1;
        const side = [
            ((z1 - z0) / length) * (thick / 2),
            ((x0 - x1) / length) * (thick / 2),
        ];
        const finish = SURFACE[surface];
        const tint = rgb(color);
        const corner = (end, up, s) => [
            (end ? x1 : x0) + side[0] * s,
            end ? (up ? t1 : b1) : up ? t0 : b0,
            (end ? z1 : z0) + side[1] * s,
        ];
        const quad = (a, b, c, d) => {
            const u = b.map((v, n) => v - a[n]);
            const w = d.map((v, n) => v - a[n]);
            direction
                .set(
                    u[2] * w[1] - u[1] * w[2],
                    u[0] * w[2] - u[2] * w[0],
                    u[1] * w[0] - u[0] * w[1],
                )
                .transformDirection(this.frame);
            const base = this.positions.length / 3;
            for (const p of [a, b, c, d]) {
                point.set(p[0], p[1], p[2]).applyMatrix4(this.frame);
                const level = Math.abs(direction.y) > 0.5;
                this.vertex(
                    point,
                    direction,
                    tint,
                    finish,
                    level ? p[0] : p[0] + p[2],
                    level ? p[2] : p[1],
                );
            }
            this.indices.push(base, base + 2, base + 1);
            this.indices.push(base, base + 3, base + 2);
        };
        quad(
            corner(0, 0, 1),
            corner(1, 0, 1),
            corner(1, 1, 1),
            corner(0, 1, 1),
        );
        quad(
            corner(1, 0, -1),
            corner(0, 0, -1),
            corner(0, 1, -1),
            corner(1, 1, -1),
        );
        quad(
            corner(0, 1, 1),
            corner(1, 1, 1),
            corner(1, 1, -1),
            corner(0, 1, -1),
        );
        quad(
            corner(0, 0, -1),
            corner(0, 0, 1),
            corner(0, 1, 1),
            corner(0, 1, -1),
        );
        quad(
            corner(1, 0, 1),
            corner(1, 0, -1),
            corner(1, 1, -1),
            corner(1, 1, 1),
        );
        if (b0 < 0.1) {
            this.ground(
                (x0 + x1) / 2,
                (z0 + z1) / 2,
                length,
                thick,
                Math.atan2(z0 - z1, x1 - x0),
            );
        }
        return this;
    }

    /** Notes where a piece stands, for the soft contact shadow around it. */
    ground(x, z, w, d, turn = 0, strength = 1) {
        point.set(x, 0, z).applyMatrix4(this.frame);
        this.footprints.push([
            point.x,
            point.z,
            w,
            d,
            this.turned + turn,
            strength,
        ]);
        return this;
    }

    /** A lamp: lights the floor map around it and gets a halo at night. */
    lamp(x, y, z, { reach = 5, color = '#ffd3a1', power = 1, halo = 1 } = {}) {
        point.set(x, y, z).applyMatrix4(this.frame);
        this.lamps.push({
            x: point.x,
            y: point.y,
            z: point.z,
            reach,
            color,
            power,
            halo,
        });
        return this;
    }

    /**
     * A turned shape: `profile` is a list of [radius, height] from the bottom up. Each step keeps its own edge, so
     * cups, vases, columns and lamp shades come out crisp; `smooth` rounds the steps into each other.
     */
    lathe(profile, x, y, z, color, surface = 'satin', options = {}) {
        const { smooth = false, squash = 1 } = options;
        const sides = this.rounds(options.sides ?? 16);
        const matrix = this.local(x, y, z, options).clone();
        const finish = SURFACE[surface];
        const tint = rgb(color);
        const slope = (i) => {
            const [r0, y0] = profile[i];
            const [r1, y1] = profile[i + 1];
            const length = Math.hypot(r1 - r0, y1 - y0) || 1;
            return [(y1 - y0) / length, (r0 - r1) / length];
        };
        const ring = ([radius, height], [out, up]) => {
            const base = this.positions.length / 3;
            for (let s = 0; s <= sides; s++) {
                const a = (s / sides) * Math.PI * 2;
                const [sin, cos] = [Math.sin(a), Math.cos(a)];
                point
                    .set(sin * radius, height, cos * radius * squash)
                    .applyMatrix4(matrix);
                direction
                    .set(sin * out, up, (cos * out) / squash)
                    .transformDirection(matrix);
                this.vertex(
                    point,
                    direction,
                    tint,
                    finish,
                    Math.abs(up) > 0.7 ? sin * radius : a * radius,
                    Math.abs(up) > 0.7 ? cos * radius : height,
                );
            }
            return base;
        };
        for (let i = 0; i < profile.length - 1; i++) {
            const own = slope(i);
            const mix = (j) => {
                if (!smooth || j < 0 || j > profile.length - 2) return own;
                const other = slope(j);
                const sum = [own[0] + other[0], own[1] + other[1]];
                const length = Math.hypot(...sum) || 1;
                return [sum[0] / length, sum[1] / length];
            };
            const low = ring(profile[i], mix(i - 1));
            const high = ring(profile[i + 1], mix(i + 1));
            for (let s = 0; s < sides; s++) {
                this.indices.push(low + s, low + s + 1, high + s);
                this.indices.push(low + s + 1, high + s + 1, high + s);
            }
        }
        const widest = Math.max(...profile.map(([radius]) => radius));
        if (y < 0.3 && widest > 0.12 && options.ground !== false) {
            this.ground(x, z, widest * 1.7, widest * 1.7, 0, 0.9);
        }
        return this;
    }

    /** A round post or disc with closed ends. */
    tube(radius, h, x, y, z, color, surface = 'satin', options = {}) {
        const top = options.top ?? radius;
        const edge = Math.min(0.02, h * 0.2, top * 0.3);
        return this.lathe(
            [
                [0, 0],
                [radius, 0],
                [top, h - edge],
                [Math.max(0, top - edge), h],
                [0, h],
            ],
            x,
            y,
            z,
            color,
            surface,
            options,
        );
    }

    /** A ball or egg; `shape(direction)` may push a point in or out (hair, leaves, stones). */
    ball(rx, ry, rz, x, y, z, color, surface = 'matte', options = {}) {
        const { shape = null } = options;
        const sides = this.rounds(options.sides ?? 12);
        const rings = this.light
            ? Math.max(3, Math.round((options.rings ?? 8) * 0.6))
            : (options.rings ?? 8);
        const matrix = this.local(x, y, z, options).clone();
        const finish = SURFACE[surface];
        const tint = rgb(color);
        const base = this.positions.length / 3;
        const spot = (r, s) => {
            const v = (r / rings) * Math.PI;
            const u = (s / sides) * Math.PI * 2;
            const dir = [
                Math.sin(v) * Math.sin(u),
                Math.cos(v),
                Math.sin(v) * Math.cos(u),
            ];
            const push = shape ? shape(dir) : 1;
            return [dir[0] * rx * push, dir[1] * ry * push, dir[2] * rz * push];
        };
        for (let r = 0; r <= rings; r++) {
            for (let s = 0; s <= sides; s++) {
                const p = spot(r, s);
                const n = shape
                    ? this.shapeNormal(spot, r, s, rings)
                    : [p[0] / (rx * rx), p[1] / (ry * ry), p[2] / (rz * rz)];
                point.set(p[0], p[1], p[2]).applyMatrix4(matrix);
                direction.set(n[0], n[1], n[2]).transformDirection(matrix);
                this.vertex(
                    point,
                    direction,
                    tint,
                    finish,
                    (s / sides) * 6.28 * rx,
                    p[1],
                );
            }
        }
        const row = sides + 1;
        for (let r = 0; r < rings; r++) {
            for (let s = 0; s < sides; s++) {
                const a = base + r * row + s;
                if (r > 0) this.indices.push(a, a + row, a + 1);
                if (r < rings - 1) {
                    this.indices.push(a + 1, a + row, a + row + 1);
                }
            }
        }
        return this;
    }

    /** Normal of a shaped ball from its neighbours. */
    shapeNormal(spot, r, s, rings) {
        const row = Math.min(Math.max(r, 0.35), rings - 0.35);
        const a = spot(row - 0.3, s);
        const b = spot(row + 0.3, s);
        const c = spot(row, s - 0.3);
        const d = spot(row, s + 0.3);
        const u = [b[0] - a[0], b[1] - a[1], b[2] - a[2]];
        const w = [d[0] - c[0], d[1] - c[1], d[2] - c[2]];
        return [
            u[1] * w[2] - u[2] * w[1],
            u[2] * w[0] - u[0] * w[2],
            u[0] * w[1] - u[1] * w[0],
        ];
    }

    /**
     * A body skinned over rounded slices, from the bottom up: each ring is { y, x, z, w, d } (middle and half sizes)
     * and `round` 2 is an ellipse, higher is boxier. For people, cushions and anything with a soft waist.
     */
    loft(rings, x, y, z, color, surface = 'matte', options = {}) {
        const { sides = 14, round = 2.4, caps = true } = options;
        const matrix = this.local(x, y, z, options).clone();
        const finish = SURFACE[surface];
        const tint = rgb(color);
        const spot = (i, s) => {
            const ring = rings[Math.min(rings.length - 1, Math.max(0, i))];
            const a = (s / sides) * Math.PI * 2;
            const [sin, cos] = [Math.sin(a), Math.cos(a)];
            const k =
                (Math.abs(sin) ** round + Math.abs(cos) ** round) **
                (-1 / round);
            return [
                (ring.x ?? 0) + sin * k * ring.w,
                ring.y,
                (ring.z ?? 0) + cos * k * ring.d,
            ];
        };
        const base = this.positions.length / 3;
        for (let i = 0; i < rings.length; i++) {
            for (let s = 0; s <= sides; s++) {
                const p = spot(i, s);
                const [below, above] = [spot(i - 1, s), spot(i + 1, s)];
                const [left, right] = [spot(i, s - 0.5), spot(i, s + 0.5)];
                const u = above.map((v, n) => v - below[n]);
                const w = right.map((v, n) => v - left[n]);
                point.set(p[0], p[1], p[2]).applyMatrix4(matrix);
                direction
                    .set(
                        w[1] * u[2] - w[2] * u[1],
                        w[2] * u[0] - w[0] * u[2],
                        w[0] * u[1] - w[1] * u[0],
                    )
                    .transformDirection(matrix);
                this.vertex(
                    point,
                    direction,
                    tint,
                    finish,
                    (s / sides) * 3.2 * (rings[i].w + rings[i].d),
                    p[1],
                );
            }
        }
        const row = sides + 1;
        for (let i = 0; i < rings.length - 1; i++) {
            for (let s = 0; s < sides; s++) {
                const a = base + i * row + s;
                this.indices.push(a, a + 1, a + row);
                this.indices.push(a + 1, a + row + 1, a + row);
            }
        }
        if (caps) {
            for (const end of [0, rings.length - 1]) {
                const ring = rings[end];
                point
                    .set(ring.x ?? 0, ring.y, ring.z ?? 0)
                    .applyMatrix4(matrix);
                direction.set(0, end ? 1 : -1, 0).transformDirection(matrix);
                const middle = this.vertex(point, direction, tint, finish);
                for (let s = 0; s < sides; s++) {
                    const a = base + end * row + s;
                    this.indices.push(
                        ...(end ? [a, a + 1, middle] : [a + 1, a, middle]),
                    );
                }
            }
        }
        return this;
    }

    /** Any three.js geometry (letters, the logo, car bodies). */
    add(geometry, x, y, z, color, surface = 'matte', options = {}) {
        const matrix = this.local(x, y, z, options).clone();
        const finish = SURFACE[surface];
        const tint = rgb(color);
        const base = this.positions.length / 3;
        const { position, normal } = geometry.attributes;
        for (let i = 0; i < position.count; i++) {
            point.fromBufferAttribute(position, i).applyMatrix4(matrix);
            direction.fromBufferAttribute(normal, i).transformDirection(matrix);
            this.vertex(
                point,
                direction,
                tint,
                finish,
                position.getX(i) + position.getZ(i),
                position.getY(i),
            );
        }
        if (geometry.index) {
            for (const i of geometry.index.array) this.indices.push(base + i);
        } else {
            for (let i = 0; i < position.count; i++) {
                this.indices.push(base + i);
            }
        }
        geometry.dispose();
        return this;
    }

    /** A flat piece with straight edges, given by its outline [[x, y], ...], standing up and facing +z. */
    plate(points, depth, x, y, z, color, surface = 'satin', options = {}) {
        const shape = new THREE.Shape(
            points.map(([a, b]) => new THREE.Vector2(a, b)),
        );
        const solid = new THREE.ExtrudeGeometry(shape, {
            depth,
            bevelEnabled: false,
        });
        return this.add(solid, x, y, z, color, surface, options);
    }

    /** A flat blade that bends down along its length (palm fronds, big leaves). */
    leaf(length, width, x, y, z, color, options = {}) {
        const { bend = 1, rise = 0.5, steps = 5 } = options;
        const matrix = this.local(x, y, z, options).clone();
        const finish = SURFACE.leaf;
        const tint = rgb(color);
        const base = this.positions.length / 3;
        for (let i = 0; i <= steps; i++) {
            const t = i / steps;
            const along = length * (t - 0.12 * bend * t * t);
            const height = length * (rise * t - bend * 0.62 * t * t);
            const half = width * Math.sin(Math.PI * Math.min(1, t * 0.9 + 0.1));
            for (const side of [-1, 0, 1]) {
                point
                    .set(
                        side * half,
                        height - Math.abs(side) * half * 0.35,
                        along,
                    )
                    .applyMatrix4(matrix);
                direction
                    .set(side * 0.35, 1, 0.2 * t)
                    .transformDirection(matrix);
                const across = 0.5 + side * 0.48;
                this.vertex(point, direction, tint, finish, t, across);
            }
        }
        for (let i = 0; i < steps; i++) {
            for (const side of [0, 1]) {
                const a = base + i * 3 + side;
                this.indices.push(a, a + 3, a + 1, a + 1, a + 3, a + 4);
                this.indices.push(a, a + 1, a + 3, a + 1, a + 4, a + 3);
            }
        }
        return this;
    }

    get triangles() {
        return this.indices.length / 3;
    }

    /** The finished geometry, packed small. The kit can be thrown away afterwards. */
    geometry() {
        const count = this.positions.length / 3;
        const geometry = new THREE.BufferGeometry();
        const pack = (name, List, size, most, value) => {
            const list = new List(count * size);
            for (let i = 0; i < count; i++) {
                for (let n = 0; n < size; n++) {
                    list[i * size + n] = Math.round(value(i, n) * most);
                }
            }
            geometry.setAttribute(
                name,
                new THREE.BufferAttribute(list, size, most > 1),
            );
        };
        geometry.setAttribute(
            'position',
            new THREE.BufferAttribute(new Float32Array(this.positions), 3),
        );
        pack('normal', Int8Array, 4, 127, (i, n) =>
            n < 3 ? this.normals[i * 3 + n] : 0,
        );
        pack('color', Uint16Array, 4, 65535, (i, n) =>
            n < 3 ? Math.min(1, this.colors[i * 3 + n]) : 1,
        );
        pack('surface', Uint8Array, 4, 255, (i, n) => this.surfaces[i * 4 + n]);
        // Place on the grain in 1/256 of a picture, then which grain, then the side of the room (finish.js)
        pack('grain', Int16Array, 4, 1, (i, n) => {
            if (n < 2) return this.grains[i * 3 + n] * 256;
            return n === 2 ? this.grains[i * 3 + 2] : this.cuts[i];
        });
        geometry.setIndex(this.indices);
        geometry.computeBoundingSphere();
        return geometry;
    }
}
