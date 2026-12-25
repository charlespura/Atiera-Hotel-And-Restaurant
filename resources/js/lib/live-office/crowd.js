/**
 * The people of the Live Office: realistic figures that move with recorded human motion.
 *
 * Models and motion come from the Microsoft Rocketbox library (MIT, see models/LICENSE.md), made small by
 * tools/live-office. Everyone who wears the same outfit is drawn in one go: the turns of all bones of all people go
 * into one little picture that the graphics card reads, so 100 people cost about as many draw calls as 20.
 */
import * as THREE from 'three';

const files = import.meta.glob('./models/*.{webp,bin}', {
    query: '?url',
    import: 'default',
    eager: true,
});
const fileOf = (name) => files[`./models/${name}`];

/** Parent of each bone, in the order of tools/live-office/people.json. */
const PARENT = [
    -1, 0, 1, 2, 3, 4, 3, 6, 7, 8, 3, 10, 11, 12, 0, 14, 15, 16, 0, 18, 19, 20,
];
const BONES = PARENT.length;
const HEAD = 5;
const LEFT_HAND = 9;
const RIGHT_HAND = 13;
const isLeg = (bone) => bone === 0 || bone >= 14;
const ROWS = 256; // people the bone picture has room for

/** Reads a packed file: a line of JSON and then lists of numbers, each starting on 4 bytes. */
function unpack(buffer) {
    const size = new DataView(buffer).getUint32(0, true);
    const head = JSON.parse(
        new TextDecoder().decode(new Uint8Array(buffer, 4, size)),
    );
    let at = 4 + size;
    return {
        head,
        next: (Type, count) => {
            const list = new Type(buffer, at, count);
            at += Math.ceil((count * Type.BYTES_PER_ELEMENT) / 4) * 4;
            return list;
        },
    };
}

async function fetchBuffer(name, signal) {
    const response = await fetch(fileOf(name), { signal });
    if (!response.ok) throw new Error(`${name}: ${response.status}`);
    return response.arrayBuffer();
}

/** Quaternion product a * b, written into out at o. */
function multiply(out, o, a, i, b, j) {
    const [ax, ay, az, aw] = [a[i], a[i + 1], a[i + 2], a[i + 3]];
    const [bx, by, bz, bw] = [b[j], b[j + 1], b[j + 2], b[j + 3]];
    out[o] = ax * bw + aw * bx + ay * bz - az * by;
    out[o + 1] = ay * bw + aw * by + az * bx - ax * bz;
    out[o + 2] = az * bw + aw * bz + ax * by - ay * bx;
    out[o + 3] = aw * bw - ax * bx - ay * by - az * bz;
}

/** Turns the vector (x, y, z) by the quaternion at q[i]; the result goes into `turned`. */
const turned = [0, 0, 0];
function turn(q, i, x, y, z) {
    const [qx, qy, qz, qw] = [q[i], q[i + 1], q[i + 2], q[i + 3]];
    const tx = 2 * (qy * z - qz * y);
    const ty = 2 * (qz * x - qx * z);
    const tz = 2 * (qx * y - qy * x);
    turned[0] = x + qw * tx + qy * tz - qz * ty;
    turned[1] = y + qw * ty + qz * tx - qx * tz;
    turned[2] = z + qw * tz + qx * ty - qy * tx;
    return turned;
}

/** One moment of a movement: `turns` is 4 numbers a bone, `hip` where the hip is. */
class Pose {
    constructor() {
        this.turns = new Float32Array(BONES * 4);
        this.hip = new Float32Array(3);
    }

    /** Reads the movement at a time, between two recorded frames. */
    read(clip, seconds, hipScale) {
        const { frames, fps, loops, turns, places } = clip;
        let at = seconds * fps;
        at = loops
            ? ((at % frames) + frames) % frames
            : Math.min(at, frames - 1.001);
        const a = Math.floor(at);
        const b = loops ? (a + 1) % frames : Math.min(a + 1, frames - 1);
        const t = at - a;
        for (let bone = 0; bone < BONES; bone++) {
            const i = (a * BONES + bone) * 3;
            const j = (b * BONES + bone) * 3;
            const [ax, ay, az] = [
                turns[i] / 32767,
                turns[i + 1] / 32767,
                turns[i + 2] / 32767,
            ];
            const [bx, by, bz] = [
                turns[j] / 32767,
                turns[j + 1] / 32767,
                turns[j + 2] / 32767,
            ];
            const aw = Math.sqrt(Math.max(0, 1 - ax * ax - ay * ay - az * az));
            const bw = Math.sqrt(Math.max(0, 1 - bx * bx - by * by - bz * bz));
            const same = ax * bx + ay * by + az * bz + aw * bw < 0 ? -t : t;
            this.set(
                bone,
                ax * (1 - t) + bx * same,
                ay * (1 - t) + by * same,
                az * (1 - t) + bz * same,
                aw * (1 - t) + bw * same,
            );
        }
        for (let n = 0; n < 3; n++) {
            const from = places[a * 3 + n];
            this.hip[n] = (from + (places[b * 3 + n] - from) * t) * clip.metres;
        }
        this.hip[1] *= hipScale;
        return this;
    }

    set(bone, x, y, z, w) {
        const k = 1 / (Math.hypot(x, y, z, w) || 1);
        const o = bone * 4;
        this.turns[o] = x * k;
        this.turns[o + 1] = y * k;
        this.turns[o + 2] = z * k;
        this.turns[o + 3] = w * k;
    }

    /** Moves this pose towards another, for all bones or only those `which` accepts. */
    mix(other, amount, which = null) {
        const [p, q] = [this.turns, other.turns];
        for (let bone = 0; bone < BONES; bone++) {
            if (which && !which(bone)) continue;
            const o = bone * 4;
            const dot =
                p[o] * q[o] +
                p[o + 1] * q[o + 1] +
                p[o + 2] * q[o + 2] +
                p[o + 3] * q[o + 3];
            const t = dot < 0 ? -amount : amount;
            this.set(
                bone,
                p[o] * (1 - amount) + q[o] * t,
                p[o + 1] * (1 - amount) + q[o + 1] * t,
                p[o + 2] * (1 - amount) + q[o + 2] * t,
                p[o + 3] * (1 - amount) + q[o + 3] * t,
            );
        }
        if (!which || which(0)) {
            for (let n = 0; n < 3; n++) {
                this.hip[n] += (other.hip[n] - this.hip[n]) * amount;
            }
        }
        return this;
    }

    copy(other) {
        this.turns.set(other.turns);
        this.hip.set(other.hip);
        return this;
    }
}

const tilt = new Float32Array(4);
const result = new Float32Array(4);

/** One person on the floor. The simulation says where they are and what they do; this makes the body follow. */
class Figure {
    constructor(crowd, outfit, row, tint) {
        this.crowd = crowd;
        this.outfit = outfit;
        this.row = row;
        this.tint = tint;
        this.visible = false;
        this.x = 0;
        this.y = 0;
        this.z = 0;
        this.heading = 0;
        this.seen = 1; // 0..1 while somebody appears or leaves
        this.legs = null; // the movement of hips and legs
        this.body = null; // the movement of back, arms and head
        this.legsAt = 0;
        this.bodyAt = 0;
        this.carry = null; // a movement whose arms hold something while the legs walk
        this.typing = 0;
        this.fade = 1;
        this.fadeTime = 0.35;
        this.offset = Math.random() * 20;
        this.now = new Pose();
        this.before = new Pose();
        this.places = new Float32Array(BONES * 3); // bone positions against the feet
        this.hands = [new THREE.Vector3(), new THREE.Vector3()];
        this.head = new THREE.Vector3();
        this.headTurn = new THREE.Quaternion();
        this.handTurn = new THREE.Quaternion();
    }

    /** Starts a movement; the body melts from the old one into it. */
    play(legs, body = legs, { fade = 0.35, restart = false } = {}) {
        if (!restart && this.legs === legs && this.body === body) return;
        this.before.copy(this.now);
        this.fade = this.legs ? 0 : 1;
        this.fadeTime = fade;
        const starts = (name) =>
            this.crowd.clip(this.outfit.sex, name).loops ? this.offset : 0;
        if (this.legs !== legs || restart) this.legsAt = starts(legs);
        if (this.body !== body || restart) {
            this.bodyAt = body === legs ? this.legsAt : starts(body);
        }
        this.legs = legs;
        this.body = body;
    }

    /** `walked` is how far they went since the last frame: steps follow the distance, so feet do not slide. */
    advance(seconds, walked) {
        if (!this.legs) return;
        const { sex, hipScale } = this.outfit;
        const walk = this.crowd.clip(sex, 'walk');
        const stride = walk.travel * hipScale;
        const step = (name) =>
            name === 'walk'
                ? (walked / stride) * (walk.frames / walk.fps)
                : seconds;
        this.legsAt += step(this.legs);
        this.bodyAt += step(this.body);
        const { now } = this;
        const scratch = this.crowd.scratch;
        now.read(this.crowd.clip(sex, this.legs), this.legsAt, hipScale);
        if (this.body !== this.legs) {
            scratch.read(
                this.crowd.clip(sex, this.body),
                this.bodyAt,
                hipScale,
            );
            now.mix(scratch, 1, (bone) => !isLeg(bone));
        }
        if (this.carry) {
            scratch.read(
                this.crowd.clip(sex, this.carry),
                this.offset,
                hipScale,
            );
            now.mix(scratch, 1, (bone) => bone >= 6 && bone <= 13);
        }
        if (this.typing) this.type(seconds);
        if (this.fade < 1) {
            this.fade = Math.min(1, this.fade + seconds / this.fadeTime);
            const t = this.fade * this.fade * (3 - 2 * this.fade);
            scratch.copy(now);
            now.copy(this.before).mix(scratch, t);
            this.settled = false;
        }
        this.solve();
    }

    /** Fingers on a keyboard: both hands dance a little, now and then one reaches for the mouse. */
    type(seconds) {
        this.typing += seconds;
        const t = this.typing + this.offset;
        const busy = Math.sin(t * 0.7) > -0.55 ? 1 : 0.15;
        for (const [arm, hand, speed] of [
            [8, LEFT_HAND, 15],
            [12, RIGHT_HAND, 17],
        ]) {
            const beat = Math.sin(t * speed) * Math.sin(t * 3.1 + speed);
            this.nudge(arm, beat * 0.025 * busy, 0);
            this.nudge(
                hand,
                beat * 0.16 * busy,
                Math.sin(t * 2.3 + speed) * 0.05,
            );
        }
        this.nudge(
            HEAD,
            0.1 + Math.sin(t * 0.6) * 0.03,
            Math.sin(t * 0.37) * 0.09,
        );
    }

    /** Leans a bone forward and turns it sideways, on top of the recorded movement. */
    nudge(bone, forward, sideways) {
        const o = bone * 4;
        const [sx, sy] = [Math.sin(forward / 2), Math.sin(sideways / 2)];
        const [cx, cy] = [Math.cos(forward / 2), Math.cos(sideways / 2)];
        tilt[0] = sx * cy;
        tilt[1] = cx * sy;
        tilt[2] = -sx * sy;
        tilt[3] = cx * cy;
        multiply(result, 0, tilt, 0, this.now.turns, o);
        this.now.turns.set(result, o);
    }

    /** From turns to places: walks down the bones and writes this person's row of the bone picture. */
    solve() {
        const { rest, back, offsets } = this.outfit;
        const { turns, hip } = this.now;
        const { places } = this;
        const { pixels } = this.crowd;
        let o = this.row * BONES * 12;
        for (let bone = 0; bone < BONES; bone++, o += 12) {
            const p = bone * 3;
            const parent = PARENT[bone];
            if (parent < 0) {
                places.set(hip, 0);
            } else {
                turn(
                    turns,
                    parent * 4,
                    offsets[p],
                    offsets[p + 1],
                    offsets[p + 2],
                );
                places[p] = places[parent * 3] + turned[0];
                places[p + 1] = places[parent * 3 + 1] + turned[1];
                places[p + 2] = places[parent * 3 + 2] + turned[2];
            }
            multiply(result, 0, turns, bone * 4, back, bone * 4);
            const [x, y, z, w] = result;
            const [r00, r01, r02] = [
                1 - 2 * (y * y + z * z),
                2 * (x * y - z * w),
                2 * (x * z + y * w),
            ];
            const [r10, r11, r12] = [
                2 * (x * y + z * w),
                1 - 2 * (x * x + z * z),
                2 * (y * z - x * w),
            ];
            const [r20, r21, r22] = [
                2 * (x * z - y * w),
                2 * (y * z + x * w),
                1 - 2 * (x * x + y * y),
            ];
            const [a, b, c] = [rest[p], rest[p + 1], rest[p + 2]];
            pixels[o] = r00;
            pixels[o + 1] = r01;
            pixels[o + 2] = r02;
            pixels[o + 3] = places[p] - (r00 * a + r01 * b + r02 * c);
            pixels[o + 4] = r10;
            pixels[o + 5] = r11;
            pixels[o + 6] = r12;
            pixels[o + 7] = places[p + 1] - (r10 * a + r11 * b + r12 * c);
            pixels[o + 8] = r20;
            pixels[o + 9] = r21;
            pixels[o + 10] = r22;
            pixels[o + 11] = places[p + 2] - (r20 * a + r21 * b + r22 * c);
            if (bone === HEAD) this.headTurn.copy(result4(result));
            if (bone === RIGHT_HAND) this.handTurn.copy(result4(result));
        }
        this.hands[0].fromArray(places, LEFT_HAND * 3);
        this.hands[1].fromArray(places, RIGHT_HAND * 3);
        this.head.fromArray(places, HEAD * 3);
    }

    remove() {
        this.crowd.remove(this);
    }
}

const held = new THREE.Quaternion();
const result4 = (list) => held.set(list[0], list[1], list[2], list[3]);

export class Crowd {
    constructor({ finish, parent, signal, light = false }) {
        this.finish = finish;
        this.parent = parent;
        this.signal = signal;
        this.light = light; // smaller pictures on weak devices
        this.outfits = new Map(); // key => promise
        this.ready = [];
        this.figures = new Set();
        this.rows = Array.from({ length: ROWS }, (_, i) => ROWS - 1 - i);
        this.pixels = new Float32Array(BONES * 3 * ROWS * 4);
        this.texture = new THREE.DataTexture(
            this.pixels,
            BONES * 3,
            ROWS,
            THREE.RGBAFormat,
            THREE.FloatType,
        );
        this.texture.needsUpdate = true;
        this.scratch = new Pose();
        this.matrix = new THREE.Matrix4();
    }

    /** The recorded movements, once. */
    async loadMotion() {
        const { head, next } = unpack(
            await fetchBuffer('motion.bin', this.signal),
        );
        this.motion = {};
        for (const [sex, { hip, clips }] of Object.entries(head.sexes)) {
            this.motion[sex] = { hip };
            for (const [name, clip] of Object.entries(clips)) {
                this.motion[sex][name] = {
                    ...clip,
                    metres: head.metres / 32767,
                    turns: next(Int16Array, clip.frames * BONES * 3),
                    places: next(Int16Array, clip.frames * 3),
                };
            }
        }
    }

    clip(sex, name) {
        return this.motion[sex][name];
    }

    /** Loads an outfit (m-suit, f-cook, ...) the first time somebody wears it. */
    outfit(key) {
        if (!this.outfits.has(key)) {
            this.outfits.set(key, this.loadOutfit(key));
        }
        return this.outfits.get(key);
    }

    async loadOutfit(key) {
        const [buffer, picture] = await Promise.all([
            fetchBuffer(`${key}.bin`, this.signal),
            this.loadPicture(`${key}.webp`),
        ]);
        const { head, next } = unpack(buffer);
        const { points, triangles } = head;
        const geometry = new THREE.InstancedBufferGeometry();
        const set = (name, list, size, normalized = false) =>
            geometry.setAttribute(
                name,
                new THREE.BufferAttribute(list, size, normalized),
            );
        const metres = head.metres / 32767;
        set(
            'position',
            Float32Array.from(next(Int16Array, points * 3), (v) => v * metres),
            3,
        );
        set('normal', next(Int8Array, points * 3), 3, true);
        set('uv', next(Uint16Array, points * 2), 2, true);
        set('joints', next(Uint8Array, points * 4), 4);
        set('shares', next(Uint8Array, points * 4), 4, true);
        set('part', next(Uint8Array, points), 1);
        geometry.setIndex(
            new THREE.BufferAttribute(next(Uint16Array, triangles * 3), 1),
        );

        const sex = key[0];
        const rest = new Float32Array(BONES * 3);
        const back = new Float32Array(BONES * 4);
        head.rest.forEach(([x, y, z, qx, qy, qz, qw], bone) => {
            rest.set([x, y, z], bone * 3);
            back.set([-qx, -qy, -qz, qw], bone * 4);
        });
        const offsets = new Float32Array(BONES * 3);
        for (let bone = 1; bone < BONES; bone++) {
            const [p, q] = [bone * 3, PARENT[bone] * 3];
            offsets.set(
                turn(
                    back,
                    PARENT[bone] * 4,
                    rest[p] - rest[q],
                    rest[p + 1] - rest[q + 1],
                    rest[p + 2] - rest[q + 2],
                ),
                p,
            );
        }
        const { material, shadow } = this.finish.person(picture, this.texture);
        const outfit = {
            key,
            sex,
            rest,
            back,
            offsets,
            hipScale: rest[1] / this.motion[sex].hip,
            geometry,
            material,
            shadow,
            picture,
            room: 0,
            mesh: null,
            people: [],
        };
        this.ready.push(outfit);
        return outfit;
    }

    loadPicture(name) {
        const url = fileOf(name);
        return new Promise((resolve, reject) => {
            new THREE.TextureLoader().load(
                url,
                (texture) => {
                    texture.colorSpace = THREE.SRGBColorSpace;
                    texture.flipY = false;
                    texture.anisotropy = this.light ? 1 : 4;
                    resolve(texture);
                },
                undefined,
                () => reject(new Error(name)),
            );
        });
    }

    /** Makes sure an outfit can be worn by this many people at once. */
    makeRoom(outfit, count) {
        if (outfit.room >= count) return;
        const room = Math.max(4, count * 2);
        if (outfit.mesh) {
            this.parent.remove(outfit.mesh);
            outfit.mesh.dispose();
        }
        const { geometry } = outfit;
        const attribute = (size) => {
            const list = new THREE.InstancedBufferAttribute(
                new Float32Array(room * size),
                size,
            );
            list.setUsage(THREE.DynamicDrawUsage);
            return list;
        };
        geometry.setAttribute('row', attribute(1));
        geometry.setAttribute('tint', attribute(4));
        const mesh = new THREE.InstancedMesh(geometry, outfit.material, room);
        mesh.instanceMatrix.setUsage(THREE.DynamicDrawUsage);
        mesh.customDepthMaterial = outfit.shadow;
        mesh.castShadow = true;
        mesh.receiveShadow = true;
        mesh.frustumCulled = false;
        this.parent.add(mesh);
        outfit.mesh = mesh;
        outfit.room = room;
    }

    /** A new person in this outfit; `tint` is the colour of the department cloth. */
    async add(key, tint) {
        const outfit = await this.outfit(key);
        const row = this.rows.pop();
        if (row === undefined) return null; // more than 256 people at once
        const figure = new Figure(this, outfit, row, new THREE.Color(tint));
        outfit.people.push(figure);
        this.figures.add(figure);
        this.makeRoom(outfit, outfit.people.length);
        return figure;
    }

    remove(figure) {
        if (!this.figures.delete(figure)) return;
        const { people } = figure.outfit;
        people.splice(people.indexOf(figure), 1);
        this.rows.push(figure.row);
    }

    /** After everybody moved: hands the numbers to the graphics card. */
    draw() {
        for (const outfit of this.ready) {
            const { mesh } = outfit;
            if (!mesh) continue;
            const { row, tint } = mesh.geometry.attributes;
            let n = 0;
            for (const figure of outfit.people) {
                if (!figure.visible || !figure.legs) continue;
                this.matrix.makeRotationY(figure.heading);
                this.matrix.setPosition(figure.x, figure.y, figure.z);
                mesh.setMatrixAt(n, this.matrix);
                row.array[n] = figure.row;
                figure.tint.toArray(tint.array, n * 4);
                tint.array[n * 4 + 3] = figure.seen;
                n++;
            }
            mesh.count = n;
            mesh.visible = n > 0;
            mesh.instanceMatrix.needsUpdate = true;
            row.needsUpdate = true;
            tint.needsUpdate = true;
        }
        this.texture.needsUpdate = true;
    }

    dispose() {
        for (const outfit of this.ready) {
            outfit.geometry.dispose();
            outfit.material.dispose();
            outfit.shadow.dispose();
            outfit.picture.dispose();
            outfit.mesh?.dispose();
        }
        this.texture.dispose();
    }
}
