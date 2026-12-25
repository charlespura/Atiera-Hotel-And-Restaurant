/**
 * The window into the Live Office: renderer, camera and how heavy the picture may be. Phones and weak computers get a
 * lighter version by themselves, and any device that cannot keep up steps down until the picture runs smoothly.
 */
import * as THREE from 'three';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';
import { createLabels } from './labels';
import { createMirror } from './mirror';

/** Pixels per screen pixel, reflections in the marble, and how many frames a shadow stays as it is. */
const LEVELS = [
    { pixels: 2, mirror: true, shadow: 1 },
    { pixels: 1.5, mirror: false, shadow: 2 },
    { pixels: 1.1, mirror: false, shadow: 3 },
    { pixels: 0.8, mirror: false, shadow: 8 },
];
const SLOW = 1 / 23; // seconds a frame; slower than this for a while means one level down
const CLOSE = [34, 22]; // camera distance: from here walls in between start to be cut, and are cut

/** Set `lo-quality` to `full` or `light` in the browser's storage to choose by hand. */
function weakDevice(renderer) {
    try {
        const chosen = localStorage.getItem('lo-quality');
        if (chosen) return chosen === 'light';
    } catch {
        // private mode: decide by the device
    }
    const gl = renderer.getContext();
    const names = gl.getExtension('WEBGL_debug_renderer_info');
    const card = String(
        gl.getParameter(names ? names.UNMASKED_RENDERER_WEBGL : gl.RENDERER),
    );
    const { deviceMemory = 8, hardwareConcurrency } = navigator;
    const small = Math.min(window.screen.width, window.screen.height) < 820;
    return (
        (small && window.matchMedia('(pointer: coarse)').matches) ||
        deviceMemory <= 4 ||
        hardwareConcurrency <= 2 ||
        /swiftshader|llvmpipe|software|basic render/i.test(card)
    );
}

export function createStage({ host, calm, description }) {
    const renderer = new THREE.WebGLRenderer({
        antialias: true,
        powerPreference: 'high-performance',
    });
    const light = weakDevice(renderer);
    renderer.toneMapping = THREE.NeutralToneMapping;
    renderer.toneMappingExposure = 0.84;
    renderer.shadowMap.enabled = true;
    renderer.shadowMap.type = THREE.PCFShadowMap;
    renderer.shadowMap.autoUpdate = false;
    renderer.domElement.setAttribute('role', 'img');
    renderer.domElement.setAttribute('aria-label', description);
    host.prepend(renderer.domElement);
    const labels = createLabels(host);
    const scene = new THREE.Scene();
    const camera = new THREE.PerspectiveCamera(34, 1, 0.5, 600);
    camera.position.set(0, 80, 60);
    const controls = new OrbitControls(camera, labels.layer);
    Object.assign(controls, {
        enableDamping: true,
        dampingFactor: 0.08,
        maxPolarAngle: 1.36,
        minDistance: 4,
        maxDistance: 130,
        screenSpacePanning: false,
        zoomToCursor: true,
    });

    let level = light ? 1 : 0;
    let [width, height] = [1, 1];
    let onScreen = true;
    let touched = 0; // when the person last moved the view
    let frames = 0;
    let slow = 0;
    let parts = null; // { finish, day, mirror, hidden, marble }
    const eye = new IntersectionObserver(([entry]) => {
        onScreen = entry.isIntersecting;
    });
    eye.observe(host);
    const touch = () => {
        touched = performance.now();
    };
    controls.addEventListener('change', touch);

    function resize() {
        width = Math.max(1, host.clientWidth);
        height = Math.max(1, host.clientHeight);
        renderer.setPixelRatio(
            Math.min(window.devicePixelRatio, LEVELS[level].pixels),
        );
        renderer.setSize(width, height, false);
        camera.aspect = width / height;
        camera.updateProjectionMatrix();
    }

    /* ----- Camera ----- */

    const [right, up, forward] = [
        new THREE.Vector3(),
        new THREE.Vector3(),
        new THREE.Vector3(),
    ];
    const spot = new THREE.Vector3();
    /**
     * The nearest view that shows all `points`, looking down at `height` radians from the side `around` (0 is the
     * street). `edge` is how much of the picture may be used: [sideways, top, bottom].
     */
    function fit(
        points,
        { height: rise, around = 0, edge = [0.95, 0.9, 0.93] },
    ) {
        const away = new THREE.Vector3(
            Math.sin(around) * Math.cos(rise),
            Math.sin(rise),
            Math.cos(around) * Math.cos(rise),
        );
        forward.copy(away).negate();
        right.crossVectors(forward, THREE.Object3D.DEFAULT_UP).normalize();
        up.crossVectors(right, forward);
        const tall = Math.tan(THREE.MathUtils.degToRad(camera.fov / 2));
        const wide = tall * camera.aspect;
        const target = new THREE.Vector3();
        for (const p of points) target.addScaledVector(p, 1 / points.length);
        target.y = 0;
        let distance = 1;
        for (let i = 0; i < 24; i++) {
            const need = [-Infinity, -Infinity, -Infinity, -Infinity];
            for (const p of points) {
                spot.subVectors(p, target);
                const [x, y, z] = [
                    spot.dot(right),
                    spot.dot(up),
                    spot.dot(forward),
                ];
                [
                    x / (wide * edge[0]),
                    -x / (wide * edge[0]),
                    y / (tall * edge[1]),
                    -y / (tall * edge[2]),
                ].forEach((size, n) => {
                    need[n] = Math.max(need[n], size - z);
                });
            }
            distance = Math.max(...need);
            // Slide along the floor until left and right, and top and bottom, are equally tight
            const side = ((need[0] - need[1]) / 2) * wide;
            const depth = ((need[2] - need[3]) / 2) * tall;
            target.addScaledVector(right, side * 0.9);
            spot.set(-away.x, 0, -away.z).normalize();
            target.addScaledVector(spot, (depth * 0.9) / Math.sin(rise));
        }
        return { target, distance, height: rise, around };
    }

    const sphere = new THREE.Spherical();
    const nowView = () => {
        spot.subVectors(camera.position, controls.target);
        sphere.setFromVector3(spot);
        return {
            target: controls.target.clone(),
            distance: sphere.radius,
            height: Math.PI / 2 - sphere.phi,
            around: sphere.theta,
        };
    };
    function put({ target, distance, height: rise, around }) {
        controls.target.copy(target);
        camera.position
            .set(
                Math.sin(around) * Math.cos(rise),
                Math.sin(rise),
                Math.cos(around) * Math.cos(rise),
            )
            .multiplyScalar(distance)
            .add(target);
    }

    let flight = null;
    let turning = 0; // radians a second the view circles by itself (the tour)
    /** Moves the view there, in a curve; at once when `calm` people asked for less motion. */
    function fly(view, seconds = 1.5) {
        controls.maxDistance = Math.max(130, Math.ceil(view.distance * 1.15));
        if (calm || seconds <= 0) {
            flight = null;
            put(view);
            return;
        }
        const from = nowView();
        // The short way round
        const turn = view.around - from.around;
        from.around += Math.round(turn / (Math.PI * 2)) * Math.PI * 2;
        const far = from.target.distanceTo(view.target);
        flight = {
            t: 0,
            seconds,
            from,
            to: view,
            lift: Math.min(14, Math.max(0, far - 8) * 0.35),
        };
    }

    function moveCamera(seconds) {
        if (flight) {
            flight.t = Math.min(1, flight.t + seconds / flight.seconds);
            const t = flight.t ** 2 * (3 - 2 * flight.t);
            const { from, to, lift } = flight;
            const between = (key) => from[key] + (to[key] - from[key]) * t;
            put({
                target: spot.lerpVectors(from.target, to.target, t).clone(),
                distance:
                    Math.exp(
                        Math.log(from.distance) * (1 - t) +
                            Math.log(to.distance) * t,
                    ) +
                    Math.sin(t * Math.PI) * lift,
                height: between('height'),
                around: between('around'),
            });
            touch();
            if (flight.t >= 1) flight = null;
        } else if (turning && !calm) {
            const view = nowView();
            put({ ...view, around: view.around + turning * seconds });
            touch();
        }
        controls.update();
        // The view stays over the hotel and its street
        const { target } = controls;
        const [x, z] = [
            THREE.MathUtils.clamp(target.x, -44, 44),
            THREE.MathUtils.clamp(target.z, -34, 34),
        ];
        camera.position.x += x - target.x;
        camera.position.z += z - target.z;
        camera.position.y -= target.y;
        target.set(x, 0, z);
    }

    /** Follows something that moves, without turning the view. */
    function follow(x, z, seconds) {
        const { target } = controls;
        const t = Math.min(1, seconds * 3);
        const [dx, dz] = [(x - target.x) * t, (z - target.z) * t];
        target.x += dx;
        target.z += dz;
        camera.position.x += dx;
        camera.position.z += dz;
        touch();
    }

    /* ----- Drawing ----- */

    function draw(seconds) {
        if (!parts || !onScreen) return;
        frames++;
        const { finish, day, mirror, hidden, marble } = parts;
        const distance = camera.position.distanceTo(controls.target);
        const near = THREE.MathUtils.clamp(distance * 0.03, 0.12, 3);
        if (Math.abs(near - camera.near) > 0.02) {
            camera.near = near;
            camera.updateProjectionMatrix();
        }
        camera.updateMatrixWorld();
        finish.uniforms.officeFocus.value.set(
            controls.target.x,
            controls.target.z,
            1 - THREE.MathUtils.smoothstep(distance, CLOSE[1], CLOSE[0]),
        );
        day.aim(controls.target, distance);
        renderer.shadowMap.needsUpdate =
            frames < 3 || frames % LEVELS[level].shadow === 0;

        const reflects =
            LEVELS[level].mirror && distance < 60 && inView(marble);
        if (reflects) {
            if (renderer.shadowMap.needsUpdate) {
                // The reflection uses the same shadows, so they are made first
                renderer.shadowMap.needsUpdate = frames < 3;
            }
            mirror.draw(camera, hidden());
            renderer.shadowMap.needsUpdate = true;
        }
        mirror.strength(
            reflects ? 1 - THREE.MathUtils.smoothstep(distance, 38, 60) : 0,
        );
        renderer.render(scene, camera);
        labels.draw(camera, width, height);
        watchSpeed(seconds);
    }

    const cone = new THREE.Frustum();
    const both = new THREE.Matrix4();
    function inView(box) {
        cone.setFromProjectionMatrix(
            both.multiplyMatrices(
                camera.projectionMatrix,
                camera.matrixWorldInverse,
            ),
        );
        return cone.intersectsBox(box);
    }

    function watchSpeed(seconds) {
        if (frames < 60 || level === LEVELS.length - 1) return;
        slow = slow * 0.95 + (seconds > SLOW ? 0.05 : 0);
        if (slow > 0.7) {
            level++;
            slow = 0;
            frames = 3;
            resize();
        }
    }

    const ray = new THREE.Raycaster();
    const pointer = new THREE.Vector2();
    /** The line of sight through a point of the screen. */
    function rayAt(event) {
        const box = renderer.domElement.getBoundingClientRect();
        pointer.set(
            ((event.clientX - box.left) / box.width) * 2 - 1,
            ((event.clientY - box.top) / box.height) * -2 + 1,
        );
        ray.setFromCamera(pointer, camera);
        return ray.ray;
    }

    return {
        renderer,
        scene,
        camera,
        controls,
        labels,
        light,
        resize,
        fit,
        fly,
        moveCamera,
        follow,
        draw,
        rayAt,
        get distance() {
            return camera.position.distanceTo(controls.target);
        },
        get flying() {
            return flight !== null;
        },
        /** Ends every movement the camera makes by itself. */
        stopFlight() {
            flight = null;
            turning = 0;
        },
        drift(speed) {
            turning = speed;
        },
        /** Phones draw every second frame while nobody moves the view: that saves battery. */
        get pause() {
            const resting = performance.now() - touched > 400;
            return light && resting ? 30 : 12;
        },
        /** Hands over what is drawn: the building, the sun, and what must not show in the marble. */
        fill({ finish, day, hidden, marble }) {
            const mirror = createMirror({ renderer, scene, finish });
            parts = { finish, day, hidden, marble, mirror };
        },
        dispose() {
            eye.disconnect();
            controls.dispose();
            labels.dispose();
            parts?.mirror.dispose();
            const pictures = new Set();
            scene.traverse((object) => {
                object.geometry?.dispose();
                for (const material of [object.material].flat()) {
                    if (!material) continue;
                    if (material.map) pictures.add(material.map);
                    material.dispose();
                }
            });
            for (const picture of pictures) picture.dispose();
            renderer.dispose();
            renderer.forceContextLoss();
            renderer.domElement.remove();
        },
    };
}
