/**
 * Puts the whole place together: rooms, street, garden and cars become a handful of meshes, and every lamp is painted
 * into the floor light (finish.js).
 */
import * as THREE from 'three';
import { BUILDING, ROOMS } from './floor-plan';
import { createFinish, paintFloorLight } from './finish';
import { createFloors } from './floors';
import { buildOutdoors, createWindows } from './outdoors';
import { buildRooms } from './rooms';
import { createSite } from './site';
import { loadGrains, loadRoomLight } from './surfaces';

/**
 * `colors`: department => colour, `count`: department => people, `rooms`: the hotel rooms ({ no, floor }), `tables`:
 * the tables of the restaurant ({ name, seats }).
 * Resolves when everything is there to be drawn.
 */
export async function createBuilding({
    renderer,
    scene,
    light,
    signal,
    colors,
    count,
    rooms,
    tables,
    christmas,
}) {
    const finish = createFinish();
    const anisotropy = light
        ? 2
        : Math.min(8, renderer.capabilities.getMaxAnisotropy());
    const site = createSite({ finish, light });
    Object.assign(site, {
        colors,
        christmas,
        tablePlan: tables,
        floors: createFloors(finish),
    });
    buildRooms(site, count);
    buildOutdoors(site, rooms);

    const world = new THREE.Group();
    const every = [...site.kits.values(), site.walls, site.glass];
    const lamps = every.flatMap((kit) => kit.lamps);
    finish.uniforms.officeLight.value = paintFloorLight({
        rooms: Object.entries(ROOMS).map(([key, { r }]) => ({
            r,
            glow: site.glows.get(key),
        })),
        lamps,
        footprints: every.flatMap((kit) => kit.footprints),
        building: BUILDING,
        glow: ['#ffe4c0', 0.42],
    });

    const meshes = {};
    const show = (name, kit, material) => {
        const mesh = new THREE.Mesh(kit.geometry(), material);
        mesh.name = name;
        // Weak devices leave out the shadows of what stands outside
        mesh.castShadow =
            material !== finish.glass &&
            name !== 'far' &&
            !(light && ['garden', 'street'].includes(name));
        mesh.receiveShadow = true;
        meshes[name] = mesh;
        world.add(mesh);
        return mesh;
    };
    for (const [key, kit] of site.kits) show(key, kit, finish.solid);
    show('walls', site.walls, finish.wall).customDepthMaterial =
        finish.wallShadow;
    show('glass', site.glass, finish.glass).renderOrder = 2;
    const windows = createWindows(site);
    world.add(windows.group);

    const [grains, roomLight] = await Promise.all([
        loadGrains({ light, anisotropy }),
        loadRoomLight(renderer, signal),
        site.floors.build(world, { anisotropy, light }),
    ]);
    finish.uniforms.officeGrain.value = grains;
    scene.environment = roomLight.texture;
    scene.environmentRotation.set(0, 0.6, 0);
    scene.add(world);
    const [x0, z0, x1, z1] = ROOMS.core1.r;
    const cartons = meshes.stock.geometry.index.count;

    return {
        finish,
        plan: site.plan,
        site,
        world,
        meshes,
        floors: world.children.filter((mesh) => mesh.name.startsWith('floor-')),
        marble: new THREE.Box3(
            new THREE.Vector3(x0, 0, z0),
            new THREE.Vector3(x1, 0.1, z1),
        ),
        lamps,
        windows,
        tables: site.tables,
        stools: site.stools,
        bays: site.bays,
        /** Shows this share (0..1) of the goods in the warehouse. */
        fillShelves(share) {
            meshes.stock.geometry.setDrawRange(
                0,
                Math.round((cartons * share) / 3) * 3,
            );
        },
        dispose() {
            finish.uniforms.officeLight.value.dispose();
            grains.dispose();
            roomLight.dispose();
        },
    };
}
