/**
 * Moving cars: the hotel's fleet leaves and comes back for trips, and now and then a jeepney or a car passes on the
 * street. Cars keep right and wait while somebody is on the crossing.
 */
import * as THREE from 'three';
import { STREET } from './floor-plan';
import { createCar } from './vehicles';

const FAST = 8.5; // metres a second on the street
const [WEST, EAST] = STREET.lanes; // the lane next to the building goes west, the other one east

/** A line through points that a car can follow at any speed. */
function road(points) {
    const curve = new THREE.CatmullRomCurve3(
        points.map(([x, z]) => new THREE.Vector3(x, 0, z)),
        false,
        'centripetal',
    );
    curve.arcLengthDivisions = 240;
    return { curve, length: curve.getLength() };
}

const at = new THREE.Vector3();
const way = new THREE.Vector3();

export function createTraffic({ site, scene, fleet, onCrossing }) {
    const moving = new Set();

    /** Drives `mesh` along the points; resolves at the end. `back`: in reverse. */
    function drive(
        mesh,
        points,
        { speed = FAST, back = false, from = 0, to = 0 } = {},
    ) {
        return new Promise((done) => {
            const { curve, length } = road(points);
            mesh.position.set(points[0][0], 0, points[0][1]);
            moving.add({
                mesh,
                curve,
                length,
                gone: 0,
                now: from,
                speed,
                back,
                to,
                done,
            });
        });
    }

    function update(seconds) {
        for (const car of moving) {
            const left = car.length - car.gone;
            // Slow down for the end of the way and for people on the crossing
            let wanted = car.speed;
            if (car.to < car.speed)
                wanted = Math.min(
                    wanted,
                    car.to + Math.sqrt(2 * 2.4 * Math.max(0, left)),
                );
            car.curve.getPointAt(Math.min(1, car.gone / car.length), at);
            const { crossing } = STREET;
            const west = Math.abs(at.z - WEST) < 0.6;
            const gap = west ? at.x - crossing[1] : crossing[0] - at.x;
            if (at.z > STREET.near && gap > 2.4 && gap < 16 && onCrossing()) {
                wanted = Math.min(
                    wanted,
                    Math.sqrt(2 * 3.4 * Math.max(0, gap - 4)),
                );
            }
            const change = wanted - car.now;
            car.now += Math.max(-7 * seconds, Math.min(2.6 * seconds, change));
            car.gone +=
                Math.max(0.12, car.now) * seconds * (wanted < 0.05 ? 0 : 1);
            const t = Math.min(1, car.gone / car.length);
            car.curve.getPointAt(t, at);
            car.curve.getTangentAt(t, way);
            car.mesh.position.set(at.x, 0, at.z);
            car.mesh.rotation.y =
                Math.atan2(way.x, way.z) + (car.back ? Math.PI : 0);
            // The body leans a little when it brakes or pulls away
            car.mesh.rotation.x +=
                (Math.max(-1, Math.min(1, change)) * -0.012 -
                    car.mesh.rotation.x) *
                Math.min(1, seconds * 5);
            if (t >= 1) {
                car.mesh.rotation.x = 0;
                moving.delete(car);
                car.done();
            }
        }
    }

    /* ----- The fleet ----- */

    const cars = fleet.map(({ kind, color, bay }) => {
        const mesh = createCar(kind, site, color);
        mesh.position.set(bay.x, 0, bay.z);
        scene.add(mesh);
        return { mesh, home: bay, busy: false, away: false };
    });
    const show = (car, on) => {
        car.mesh.visible = on;
        car.away = !on;
    };
    /** Out of the garage, right onto the street and away. */
    async function leave(car) {
        const { x, z } = car.home;
        await drive(
            car.mesh,
            [
                [x, z],
                [x, z + 4],
                [x - 0.3, WEST - 1.6],
                [x - 2.6, WEST - 0.15],
                [x - 7, WEST],
                [-75, WEST],
            ],
            { speed: 6.5 },
        );
        show(car, false);
    }
    /** Back from the east, past the garage, and in reverse into its own place. */
    async function comeHome(car) {
        const { x, z } = car.home;
        show(car, true);
        await drive(
            car.mesh,
            [
                [80, WEST],
                [x + 6, WEST],
                [x - 3.4, WEST + 0.2],
            ],
            { from: FAST },
        );
        await drive(
            car.mesh,
            [
                [x - 3.4, WEST + 0.2],
                [x - 1.6, WEST - 0.1],
                [x - 0.15, WEST - 1.9],
                [x, z + 3],
                [x, z],
            ],
            { speed: 2.2, back: true },
        );
        car.mesh.rotation.y = 0;
    }

    /* ----- Everybody else on the street ----- */

    const others = [
        ['jeepney'],
        ['sedan', '#41607a'],
        ['sedan', '#d8d5cc'],
        ['van', '#6d7f86'],
        ['truck'],
    ].slice(0, site.light ? 2 : 5);
    const waiting = others.map(([kind, color]) => {
        const mesh = createCar(kind, site, color);
        mesh.visible = false;
        scene.add(mesh);
        return mesh;
    });
    /** Sends one car past the hotel. */
    async function pass() {
        const mesh = waiting.shift();
        if (!mesh) return;
        const west = Math.random() < 0.5;
        const z = west ? WEST : EAST;
        const side = west ? 1 : -1;
        mesh.visible = true;
        await drive(
            mesh,
            [
                [side * 95, z],
                [0, z],
                [side * -95, z],
            ],
            {
                speed: FAST * (0.8 + Math.random() * 0.4),
                from: FAST,
                to: FAST * 2,
            },
        );
        mesh.visible = false;
        waiting.push(mesh);
    }

    return { cars, update, leave, comeHome, pass, show };
}
