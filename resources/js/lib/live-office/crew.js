/**
 * What people wear and carry in the Live Office. The outfit follows the role and the department; what they hold is
 * drawn at their hands (one draw call per kind of thing).
 */
import * as THREE from 'three';
import { BRASS, WOOD } from './furniture';
import { Kit } from './kit';

/** The same person gets the same clothes on every visit. */
function numberOf(id) {
    let n = 7;
    for (const letter of String(id)) n = (n * 31 + letter.charCodeAt(0)) >>> 0;
    return n;
}
const pickFrom = (list, id) => list[numberOf(id) % list.length];

const GUESTS = {
    m: ['m-guest', 'm-visitor', 'm-tourist'],
    f: ['f-guest', 'f-visitor', 'f-tourist'],
};

/** Which figure (models/) a person is. */
export function outfitFor(person) {
    const role = person.role ?? '';
    const sex = person.female ? 'f' : 'm';
    const choose = (male, female) =>
        pickFrom(person.female ? female : male, person.id);
    if (person.npc) {
        if (/applicant|client/i.test(role)) {
            return choose(['m-check', 'm-visitor'], ['f-visitor', 'f-guest']);
        }
        return pickFrom(GUESTS[sex], person.id);
    }
    if (person.zone === 'gm') return choose(['m-boss'], ['f-boss']);
    if (/chef|cook|kitchen|baker|steward/i.test(role)) return `${sex}-cook`;
    if (/housekeep|room attendant|laundry|linen/i.test(role)) {
        return choose(['m-bell'], ['f-house']);
    }
    if (/driver/i.test(role)) return choose(['m-driver'], ['f-store']);
    if (/bell|porter|concierge/i.test(role))
        return choose(['m-bell'], ['f-suit']);
    if (/waiter|waitress|server|bartend|barista|captain|crew/i.test(role)) {
        return choose(['m-vest'], ['f-blazer']);
    }
    if (/warehouse|stock|store|mechanic|maintenance/i.test(role)) {
        return `${sex}-store`;
    }
    if (person.manager)
        return choose(['m-suit', 'm-check'], ['f-boss', 'f-suit']);
    if (person.zone === 'core1') return choose(['m-suit'], ['f-suit']);
    if (person.zone === 'core2') return choose(['m-vest'], ['f-blazer']);
    if (person.zone === 'log2')
        return choose(['m-driver', 'm-blue'], ['f-blouse']);
    return choose(
        ['m-shirt', 'm-blue', 'm-check'],
        ['f-blouse', 'f-skirt', 'f-blazer'],
    );
}

/** Cloth in the colour of a department, calm enough to be worn. */
export function clothOf(color) {
    const cloth = new THREE.Color(color);
    const hsl = cloth.getHSL({});
    return cloth.setHSL(
        hsl.h,
        Math.min(0.42, hsl.s * 0.55),
        0.4 + hsl.l * 0.24,
    );
}

/* ----- Things in people's hands ----- */

const SHEET = '#fbfaf6';
/** kind => how it is built; the origin is where the hands are, +z is away from the person. */
const THINGS = {
    folder(k) {
        k.box(0.24, 0.014, 0.32, 0, 0, 0, '#c99a45', 'matte', { bevel: 0.003 });
        k.box(0.21, 0.01, 0.295, 0.004, 0.013, 0, SHEET, 'matte', { bevel: 0 });
    },
    paper(k) {
        k.box(0.21, 0.003, 0.297, 0, 0, 0, SHEET, 'matte', { bevel: 0 });
        for (let i = 0; i < 6; i++)
            k.box(
                0.15,
                0.001,
                0.008,
                0,
                0.003,
                -0.1 + i * 0.034,
                '#7d8794',
                'matte',
                { bevel: 0 },
            );
    },
    tablet(k) {
        k.box(0.2, 0.011, 0.28, 0, 0, 0, '#1b1c1f', 'black', { bevel: 0.003 });
        k.box(0.18, 0.002, 0.255, 0, 0.011, 0, '#9fd0ec', 'screen', {
            bevel: 0,
        });
        for (let i = 0; i < 5; i++)
            k.box(
                0.13,
                0.001,
                0.014,
                0,
                0.013,
                -0.08 + i * 0.038,
                i ? '#f4f8fb' : '#2f6fb0',
                'screen',
                { bevel: 0 },
            );
    },
    box(k) {
        k.box(0.42, 0.3, 0.34, 0, -0.06, 0.13, '#c49a68', 'card', {
            bevel: 0.006,
        });
        k.box(0.05, 0.302, 0.342, 0, -0.061, 0.13, '#d9c08a', 'gloss', {
            bevel: 0,
        });
        k.box(0.15, 0.09, 0.003, 0.09, 0.06, 0.302, SHEET, 'matte', {
            bevel: 0,
        });
    },
    tray(k) {
        k.lathe(
            [
                [0.19, 0],
                [0.205, 0.022],
                [0.198, 0.022],
                [0.185, 0.006],
                [0, 0.006],
            ],
            0,
            0.02,
            0.09,
            '#c9cdd1',
            'steel',
            { sides: 26 },
        );
        k.lathe(
            [
                [0.06, 0],
                [0.1, 0.02],
                [0.055, 0.01],
                [0, 0.01],
            ],
            -0.05,
            0.028,
            0.11,
            '#fdfbf6',
            'gloss',
            { sides: 18 },
        );
        k.ball(0.05, 0.03, 0.045, -0.05, 0.05, 0.11, '#c7702f', 'matte', {
            sides: 9,
            rings: 5,
        });
        k.ball(0.022, 0.012, 0.022, -0.02, 0.06, 0.09, '#6f9a45', 'leaf', {
            sides: 6,
            rings: 4,
        });
        k.lathe(
            [
                [0.03, 0],
                [0.036, 0.11],
                [0.031, 0.11],
                [0, 0.02],
            ],
            0.1,
            0.028,
            0.06,
            '#d9e6ea',
            'gloss',
            { sides: 12 },
        );
        k.tube(0.03, 0.07, 0.1, 0.04, 0.06, '#d98a3a', 'gloss', { sides: 10 });
    },
    card(k) {
        k.box(0.086, 0.002, 0.054, 0, 0, 0.05, '#22355a', 'gloss', {
            bevel: 0,
        });
        k.box(0.086, 0.001, 0.012, 0, 0.002, 0.06, BRASS, 'brass', {
            bevel: 0,
        });
    },
    cup(k) {
        k.lathe(
            [
                [0.026, 0],
                [0.038, 0.085],
                [0.033, 0.085],
                [0.024, 0.012],
                [0, 0.012],
            ],
            0,
            -0.04,
            0.03,
            SHEET,
            'gloss',
            { sides: 14 },
        );
        k.tube(0.032, 0.004, 0, 0.032, 0.03, '#4a2c1a', 'gloss', { sides: 12 });
        k.box(0.012, 0.045, 0.024, 0.045, -0.02, 0.03, SHEET, 'gloss', {
            bevel: 0.004,
        });
    },
    phone(k) {
        k.box(0.072, 0.15, 0.009, 0, 0, 0, '#17181a', 'black', {
            bevel: 0.003,
        });
        k.box(0.064, 0.136, 0.001, 0, 0.007, 0.005, '#8fc7ea', 'screen', {
            bevel: 0,
        });
    },
    bag(k) {
        k.box(0.38, 0.54, 0.24, 0, 0.06, 0, '#33506e', 'satin', {
            bevel: 0.035,
        });
        for (const x of [-0.11, 0, 0.11])
            k.box(0.014, 0.5, 0.25, x, 0.08, 0, '#2a4560', 'satin', {
                bevel: 0.005,
            });
        for (const x of [-0.1, 0.1])
            k.box(0.014, 0.42, 0.014, x, 0.58, -0.08, '#b9bec3', 'steel', {
                bevel: 0,
            });
        k.box(0.24, 0.028, 0.03, 0, 0.99, -0.08, '#22252a', 'black', {
            bevel: 0.008,
        });
        for (const x of [-0.14, 0.14])
            for (const z of [-0.08, 0.08])
                k.tube(0.028, 0.02, x, 0.028, z, '#1b1c1f', 'satin', {
                    sides: 8,
                    lean: Math.PI / 2,
                });
    },
    mop(k) {
        k.box(0.026, 1.35, 0.026, 0, 0.04, 0, WOOD.oak, 'wood', {
            bevel: 0.006,
        });
        k.box(0.42, 0.035, 0.12, 0, 0.012, 0, '#3b7fa6', 'satin', {
            bevel: 0.01,
        });
        k.box(0.46, 0.022, 0.16, 0, 0, 0, '#e8e4da', 'cloth', { bevel: 0.008 });
    },
    hat(k) {
        k.lathe(
            [
                [0.098, 0],
                [0.1, 0.07],
                [0.104, 0.075],
            ],
            0,
            0,
            0,
            '#fdfcf9',
            'cloth',
            { sides: 20 },
        );
        k.lathe(
            [
                [0.102, 0.07],
                [0.135, 0.12],
                [0.13, 0.17],
                [0.08, 0.2],
                [0, 0.205],
            ],
            0,
            0,
            0,
            '#fdfcf9',
            'cloth',
            { sides: 14, smooth: true },
        );
    },
};

const figurePlace = new THREE.Matrix4();
const local = new THREE.Matrix4();
const turnTo = new THREE.Quaternion();
const middle = new THREE.Vector3();
const one = new THREE.Vector3(1, 1, 1);
const euler = new THREE.Euler();
const BOTH_HANDS = new Set(['folder', 'paper', 'tablet', 'box', 'tray']);
const HAT = new THREE.Vector3();

export class Props {
    constructor({ finish, parent, light }) {
        this.meshes = {};
        for (const [kind, build] of Object.entries(THINGS)) {
            const kit = new Kit({ grounded: false, light });
            build(kit);
            const mesh = new THREE.InstancedMesh(
                kit.geometry(),
                finish.solid,
                48,
            );
            mesh.castShadow = true;
            mesh.receiveShadow = true;
            mesh.frustumCulled = false;
            mesh.count = 0;
            this.meshes[kind] = mesh;
            parent.add(mesh);
        }
    }

    begin() {
        for (const mesh of Object.values(this.meshes)) mesh.count = 0;
    }

    /** Puts a thing into the hands of a figure. */
    give(kind, figure) {
        const mesh = this.meshes[kind];
        if (!mesh || mesh.count >= 48) return;
        const [left, right] = figure.hands;
        figurePlace
            .makeRotationY(figure.heading)
            .setPosition(figure.x, figure.y, figure.z);
        if (kind === 'hat') {
            // On the crown of the head, wherever the head looks
            HAT.set(0, 0.155, -0.005).applyQuaternion(figure.headTurn);
            local.compose(HAT.add(figure.head), figure.headTurn, one);
        } else if (kind === 'bag') {
            local.compose(
                middle.set(right.x + 0.02, 0, -0.3),
                turnTo.identity(),
                one,
            );
        } else if (kind === 'mop') {
            local.compose(
                middle.set(right.x * 0.5 + 0.02, 0, right.z + 0.24),
                turnTo.setFromEuler(euler.set(-0.32, 0, 0.05)),
                one,
            );
        } else if (BOTH_HANDS.has(kind)) {
            middle.addVectors(left, right).multiplyScalar(0.5);
            const flat = kind === 'box' || kind === 'tray';
            middle.y += flat ? 0.01 : 0.03;
            middle.z += flat ? 0.03 : 0.05;
            // Papers lean towards the reader
            turnTo.setFromEuler(euler.set(flat ? 0 : 0.55, 0, 0));
            local.compose(middle, turnTo, one);
        } else {
            middle.copy(right);
            middle.z += 0.02;
            turnTo.setFromEuler(euler.set(0, 0, 0));
            local.compose(middle, turnTo, one);
        }
        mesh.setMatrixAt(mesh.count++, figurePlace.multiply(local));
    }

    end() {
        for (const mesh of Object.values(this.meshes)) {
            mesh.visible = mesh.count > 0;
            mesh.instanceMatrix.needsUpdate = true;
        }
    }

    dispose() {
        for (const mesh of Object.values(this.meshes)) {
            mesh.geometry.dispose();
            mesh.dispose();
        }
    }
}
