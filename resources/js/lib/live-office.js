import { screenScope } from './screen-scope';
/**
 * Live Office: a 3D floor of the whole hotel and restaurant (/shared/executive/live-office.php).
 *
 * Every employee is a small low-poly person. Real work comes from the audit trail through
 * shared/executive/live-office-feed.php (scenes built in app/Shared/Executive/live-office.php) and is marked LIVE.
 * Demo mode plays sample workflows of every department so the floor is busy even with little
 * real activity; those scenes are marked DEMO. A real event always interrupts a demo scene.
 * VIEWING: the feed also says which page each person has open. After 12 seconds on another department's
 * page they walk to that room and read; LIVE beats it, it beats DEMO, and it never goes in the activity list.
 *
 * Parts of this file, top to bottom:
 *  1. Floor layout: rooms, doors, furniture and named spots per zone
 *  2. Walk grid and A* path finding (people walk around walls and desks)
 *  3. People: the model, animations and the action primitives (walkTo, act, say)
 *  4. Jobs: who is busy with what (idle < demo < live)
 *  5. Idle life: coffee, chats, stretching, GM walk-arounds
 *  6. Demo workflows of each department
 *  7. Live events from the feed, and viewing (which page people have open)
 *  8. Scene, camera, picking, panel and the main loop
 */
import * as THREE from 'three';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';
import { CSS2DRenderer, CSS2DObject } from 'three/addons/renderers/CSS2DRenderer.js';

export function mountOffice(CONFIG) {
 const scope = screenScope();
 const root = document.getElementById('lo-root');
 let frameId;
 const daylight = new MutationObserver(applyDaylight);
const ZONES = CONFIG.zones; // key => [label, tag, color]
const REDUCED_MOTION = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const rand = (a, b) => a + Math.random() * (b - a);
const pickOne = (list) => list[Math.floor(Math.random() * list.length)];
const sleep = (ms) => new Promise((resolve) => scope.later(resolve, ms));
const shuffle = (list) => list.map((v) => [Math.random(), v]).sort((a, b) => a[0] - b[0]).map((p) => p[1]);
const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
/** Short room names for the zoomed-out floor and the activity rows; the full name shows when zoomed in. */
const SHORT = { core1: 'Front office', core2: 'Restaurant', hr1: 'Recruitment', hr2: 'Training', hr3: 'Time & leave', hr4: 'Payroll', fin: 'Finance', log1: 'Warehouse', log2: 'Fleet', adm: 'Admin', gm: 'Office' };
const zoneName = (key) => (key === 'gm' ? 'General Manager' : ZONES[key] ? ZONES[key][0].split(' · ').pop() : key);
const zoneShort = (key) => SHORT[key] || zoneName(key);
/** "Ana Attendant (Demo)" => "AA" */
function initials(name) {
  const words = String(name || '?').replace(/\(.*?\)/g, ' ').trim().split(/\s+/).filter(Boolean);
  if (!words.length) return '?';
  return ((words[0][0] || '') + (words.length > 1 ? words[words.length - 1][0] : '')).toUpperCase();
}

/* =====================================================================
 * 1. Floor layout
 * Floor: x -36..36, z -24..23 inside, plus a street strip z 23..28 in front.
 * ===================================================================== */
const ROOMS = {
  hr1: { r: [-35, -23, -22, -12], doors: [['S', -28.5]], kind: 'office' },
  hr2: { r: [-21, -23, -8, -12], doors: [['S', -14.5]], kind: 'office' },
  hr3: { r: [-7, -23, 6, -12], doors: [['S', -0.5]], kind: 'office' },
  hr4: { r: [7, -23, 20, -12], doors: [['S', 13.5]], kind: 'office' },
  fin: { r: [21, -23, 35, -12], doors: [['S', 28]], kind: 'office' },
  pantry: { r: [-35, -8, -25, 3], doors: [['N', -30], ['E', -2.5]], kind: 'pantry', label: 'Pantry' },
  meeting: { r: [-23, -8, -11, 3], doors: [['N', -17], ['W', -2.5]], kind: 'meeting', label: 'Meeting room' },
  adm: { r: [8, -8, 21, 3], doors: [['N', 14.5], ['W', -2.5]], kind: 'office' },
  gm: { r: [23, -8, 35, 3], doors: [['W', -2.5]], kind: 'gm' },
  core1: { r: [-35, 7, -15, 23], doors: [['N', -25], ['S', -25, 4]], kind: 'core1' },
  core2: { r: [-13, 7, 10, 23], doors: [['N', -1], ['W', 15]], kind: 'core2' },
  log1: { r: [12, 7, 24, 23], doors: [['N', 18], ['S', 18, 3.4]], kind: 'log1' },
  log2: { r: [26, 7, 35, 23], doors: [['N', 30.5], ['S', 30.5, 5]], kind: 'log2' },
};
const ENTRANCE = { x: -25, z: 26.5 };
const SPOTS = { exit: [{ x: -25, z: 27.5, face: 0 }], kiosk: [{ x: -2, z: 0.6, face: Math.PI }], cooler: [{ x: 3.4, z: -2.8, face: Math.PI / 2 }] };
const zoneSpots = {}; // zone => { name: [{x, z, face}] }
const homes = {}; // zone => [{x, z, face, seat}]


const scene = new THREE.Scene();
const matCache = new Map();
const mat = (color, extra = {}) => {
  const key = color + JSON.stringify(extra);
  if (!matCache.has(key)) matCache.set(key, new THREE.MeshStandardMaterial({ color, roughness: 0.85, metalness: 0.05, ...extra }));
  return matCache.get(key);
};
const boxGeo = new THREE.BoxGeometry(1, 1, 1);
const cylGeo = new THREE.CylinderGeometry(1, 1, 1, 16);
const sphereGeo = new THREE.SphereGeometry(1, 16, 12);
const world = new THREE.Group();
scene.add(world);

function box(w, h, d, color, x, y, z, parent = world, options = {}) {
  const mesh = new THREE.Mesh(boxGeo, mat(color, options.mat));
  mesh.scale.set(w, h, d);
  mesh.position.set(x, y, z);
  mesh.castShadow = options.shadow !== false;
  mesh.receiveShadow = true;
  parent.add(mesh);
  return mesh;
}
function cyl(r, h, color, x, y, z, parent = world) {
  const mesh = new THREE.Mesh(cylGeo, mat(color));
  mesh.scale.set(r, h, r);
  mesh.position.set(x, y, z);
  mesh.castShadow = true;
  parent.add(mesh);
  return mesh;
}
function addSpot(zone, name, x, z, face) {
  ((zoneSpots[zone] = zoneSpots[zone] || {})[name] = zoneSpots[zone][name] || []).push({ x, z, face });
}
function addHome(zone, x, z, face, seat, tag = null) {
  (homes[zone] = homes[zone] || []).push({ x, z, face, seat, tag, taken: null });
}

/* ----- 2. Walk grid (declared here because furniture blocks cells while it is built) ----- */
const CELL = 0.5, GX0 = -37, GZ0 = -25, GW = 148, GH = 108;
const blocked = new Uint8Array(GW * GH);
const toCell = (x, z) => [Math.floor((x - GX0) / CELL), Math.floor((z - GZ0) / CELL)];
const cellCenter = (cx, cz) => ({ x: GX0 + (cx + 0.5) * CELL, z: GZ0 + (cz + 0.5) * CELL });
const inGrid = (cx, cz) => cx >= 0 && cz >= 0 && cx < GW && cz < GH;
const isFree = (cx, cz) => inGrid(cx, cz) && !blocked[cz * GW + cx];
function blockRect(x0, z0, x1, z1, pad = 0.25) {
  const [a, b] = toCell(Math.min(x0, x1) - pad, Math.min(z0, z1) - pad);
  const [c, d] = toCell(Math.max(x0, x1) + pad, Math.max(z0, z1) + pad);
  for (let cz = Math.max(0, b); cz <= Math.min(GH - 1, d); cz++) {
    for (let cx = Math.max(0, a); cx <= Math.min(GW - 1, c); cx++) blocked[cz * GW + cx] = 1;
  }
}
/** A solid piece of furniture: drawn and blocked for walking. */
function solid(w, h, d, color, x, y, z, options) {
  blockRect(x - w / 2, z - d / 2, x + w / 2, z + d / 2, options?.pad ?? 0.2);
  return box(w, h, d, color, x, y, z, world, options);
}

const PALETTE = {
  floor: '#d9d4cb', corridor: '#cfc9bf', wall: '#f3f0ea', wallTop: '#b9b2a6', wood: '#a8794f', woodDark: '#6e4d33',
  desk: '#e9e4dc', metal: '#8b9199', dark: '#2d3138', screen: '#1b2733', plant: '#3f8f4f', pot: '#b86b3c', sofa: '#56708f',
  shelf: '#7b8794', carton: '#c49a62', street: '#5e636b', line: '#e9e2c8', carpet: '#b9c4cf', tile: '#e6e6e1', steel: '#c7ccd2',
};

function buildFloor() {
  const floor = new THREE.Mesh(new THREE.PlaneGeometry(74, 54), mat(PALETTE.corridor));
  floor.rotation.x = -Math.PI / 2;
  floor.position.set(0, 0, 1.5);
  floor.receiveShadow = true;
  world.add(floor);
  // A raised base under the floor so the building reads as a model on a table
  box(74, 1.2, 54, '#a59d90', 0, -0.65, 1.5, world, { shadow: false });
  // Street with lane marks in front of the building
  const street = box(74, 0.02, 5, PALETTE.street, 0, 0.01, 26, world, { shadow: false });
  street.receiveShadow = true;
  for (let x = -34; x < 36; x += 4) box(2, 0.03, 0.15, PALETTE.line, x, 0.03, 26.4, world, { shadow: false });
  // Outer edge: nobody walks off the map
  blockRect(-38, -26, 38, -24, 0);
  blockRect(-38, 28.2, 38, 30, 0);
  blockRect(-38, -26, -36, 30, 0);
  blockRect(36, -26, 38, 30, 0);
  // Outer building wall along the front (z = 23.5) except room doors open to the street
  // (rooms' own south walls are the facade).
}

function buildWalls(key, room) {
  const [x0, z0, x1, z1] = room.r;
  const h = 1.15, t = 0.2;
  const zoneColor = ZONES[key] ? ZONES[key][2] : '#9aa3ad';
  // Floor tint per room
  const tint = room.kind === 'core2' || room.kind === 'pantry' ? PALETTE.tile : room.kind === 'log1' || room.kind === 'log2' ? '#c9c6bf' : PALETTE.floor;
  const slab = box(x1 - x0, 0.04, z1 - z0, tint, (x0 + x1) / 2, 0.02, (z0 + z1) / 2, world, { shadow: false });
  slab.receiveShadow = true;
  // A colored strip at the door side so each department is easy to spot
  box(x1 - x0, 0.05, 0.35, zoneColor, (x0 + x1) / 2, 0.03, z0 + 0.2, world, { shadow: false });

  const sides = { N: [[x0, z0], [x1, z0]], S: [[x0, z1], [x1, z1]], W: [[x0, z0], [x0, z1]], E: [[x1, z0], [x1, z1]] };
  for (const [side, [[ax, az], [bx, bz]]] of Object.entries(sides)) {
    const horizontal = az === bz;
    const from = horizontal ? ax : az, to = horizontal ? bx : bz;
    const gaps = room.doors.filter((d) => d[0] === side).map((d) => {
      const width = d[2] || 2.4;
      const center = d[1];
      return [center - width / 2, center + width / 2];
    }).sort((a, b) => a[0] - b[0]);
    let cursor = from;
    const segments = [];
    for (const [g0, g1] of gaps) {
      if (g0 > cursor) segments.push([cursor, g0]);
      cursor = Math.max(cursor, g1);
    }
    if (cursor < to) segments.push([cursor, to]);
    for (const [s0, s1] of segments) {
      const len = s1 - s0, mid = (s0 + s1) / 2;
      if (horizontal) {
        box(len, h, t, PALETTE.wall, mid, h / 2, az);
        box(len, 0.06, t + 0.04, PALETTE.wallTop, mid, h, az, world, { shadow: false });
        blockRect(s0, az - t / 2, s1, az + t / 2, 0.3);
      } else {
        box(t, h, len, PALETTE.wall, ax, h / 2, mid);
        box(t + 0.04, 0.06, len, PALETTE.wallTop, ax, h, mid, world, { shadow: false });
        blockRect(ax - t / 2, s0, ax + t / 2, s1, 0.3);
      }
    }
  }
}

/* Furniture helpers */
function plant(x, z, size = 1) {
  cyl(0.28 * size, 0.45 * size, PALETTE.pot, x, 0.22 * size, z);
  const leaves = new THREE.Mesh(sphereGeo, mat(PALETTE.plant));
  leaves.scale.set(0.5 * size, 0.6 * size, 0.5 * size);
  leaves.position.set(x, 0.85 * size, z);
  leaves.castShadow = true;
  world.add(leaves);
  blockRect(x - 0.3, z - 0.3, x + 0.3, z + 0.3, 0.15);
}
function chair(x, z, face, color = PALETTE.dark) {
  const g = new THREE.Group();
  box(0.5, 0.08, 0.5, color, 0, 0.45, 0, g);
  box(0.5, 0.55, 0.08, color, 0, 0.75, -0.24, g);
  box(0.06, 0.45, 0.06, PALETTE.metal, 0, 0.22, 0, g);
  g.position.set(x, 0, z);
  g.rotation.y = face;
  world.add(g);
}
/** A desk with a computer; the person sits south of it, facing north. */
function desk(zone, x, z, manager = false) {
  const w = manager ? 2.2 : 1.6;
  solid(w, 0.06, 0.8, manager ? PALETTE.wood : PALETTE.desk, x, 0.75, z, { pad: 0.15 });
  box(0.06, 0.72, 0.7, PALETTE.metal, x - w / 2 + 0.1, 0.37, z);
  box(0.06, 0.72, 0.7, PALETTE.metal, x + w / 2 - 0.1, 0.37, z);
  box(0.7, 0.42, 0.04, PALETTE.dark, x, 1.05, z - 0.25);
  box(0.64, 0.36, 0.01, PALETTE.screen, x, 1.05, z - 0.225, world, { mat: { emissive: '#18324a', emissiveIntensity: 0.6 } });
  box(0.45, 0.02, 0.15, '#444', x, 0.79, z + 0.1);
  if (Math.random() < 0.4) cyl(0.05, 0.1, '#fff', x + w / 2 - 0.25, 0.83, z + 0.1);
  chair(x, z + 0.75, Math.PI);
  addHome(zone, x, z + 0.75, Math.PI, true);
}
function cabinet(zone, x, z, face) {
  solid(0.9, 1.3, 0.5, PALETTE.metal, x, 0.65, z);
  for (let i = 0; i < 3; i++) box(0.84, 0.02, 0.02, '#666', x, 0.35 + i * 0.4, z + (face === 0 ? 0.26 : -0.26), world, { shadow: false });
  addSpot(zone, 'cabinet', x, z + (face === 0 ? 0.9 : -0.9), face === 0 ? Math.PI : 0);
}
function printer(zone, x, z) {
  solid(0.8, 0.9, 0.6, '#e1e3e6', x, 0.45, z);
  box(0.6, 0.04, 0.4, '#333', x, 0.92, z);
  addSpot(zone, 'printer', x, z + 0.9, Math.PI);
}
/** A board on a north wall: job board (HR1) or whiteboard. */
function wallBoard(zone, x, z, name, color) {
  box(2.2, 1.0, 0.06, color, x, 1.5, z + 0.15, world, { shadow: false });
  box(2.3, 0.06, 0.1, PALETTE.wood, x, 0.98, z + 0.16, world, { shadow: false });
  if (name === 'board') {
    for (let i = 0; i < 5; i++) box(0.3, 0.38, 0.01, pickOne(['#fff', '#fde68a', '#bfdbfe']), x - 0.8 + i * 0.4, 1.5 + (i % 2) * 0.1, z + 0.19, world, { shadow: false });
  }
  addSpot(zone, name, x, z + 1.1, Math.PI);
}

function buildOffice(zone, room, count) {
  const [x0, z0, x1, z1] = room.r;
  const width = x1 - x0;
  const isAdm = zone === 'adm';
  // Manager desk at the back, then rows of staff desks
  desk(zone, x0 + width / 2, z0 + 1.9, true);
  const needed = Math.max(4, count - 1);
  const top = z0 + 4.2, bottom = z1 - (isAdm ? 3.4 : 1.6);
  const cols = Math.max(2, Math.floor((width - 2.2) / 2.3));
  const rows = Math.max(1, Math.ceil(needed / cols));
  const rowGap = Math.min(2.6, (bottom - top) / Math.max(1, rows - 0.4));
  let made = 0;
  for (let r = 0; r < rows && made < needed; r++) {
    for (let c = 0; c < cols && made < needed; c++, made++) {
      desk(zone, x0 + 1.6 + c * ((width - 3.2) / Math.max(1, cols - 1)), top + r * rowGap);
    }
  }
  cabinet(zone, x0 + 0.8, z0 + 0.6, 0);
  printer(zone, x1 - 0.9, z0 + 0.7);
  plant(x1 - 0.7, z1 - 0.7);
  if (zone === 'hr1') wallBoard(zone, x0 + 3.2, z0, 'board', '#c8a27a');
  if (zone === 'hr2') wallBoard(zone, x1 - 3.4, z0, 'whiteboard', '#f8fafc');
  if (zone === 'fin') { solid(0.8, 1.0, 0.8, '#3d4450', x1 - 2.2, 0.5, z0 + 0.7); }
  if (isAdm) {
    // Reception counter at the west door: visitors stand outside it
    solid(0.6, 1.0, 2.6, PALETTE.wood, x0 + 1.6, 0.5, z1 - 2.8);
    addSpot(zone, 'counter', x0 + 2.4, z1 - 2.8, -Math.PI / 2);
    addSpot(zone, 'guest', x0 + 0.85, z1 - 2.8, Math.PI / 2);
  }
  addSpot(zone, 'desk', x0 + width / 2, z0 + 2.6, Math.PI);
}

function buildPantry(room) {
  const [x0, z0, x1, z1] = room.r;
  solid(5, 0.95, 0.7, PALETTE.wood, x0 + 3, 0.47, z1 - 0.6);
  box(0.5, 0.5, 0.4, PALETTE.dark, x0 + 1.6, 1.2, z1 - 0.6);
  box(0.7, 0.9, 0.6, '#e5e7eb', x0 + 4.6, 1.4, z1 - 0.6);
  for (let i = 0; i < 3; i++) addSpot('pantry', 'coffee', x0 + 1.6 + i * 1.3, z1 - 1.5, 0);
  [[x0 + 3, z0 + 3], [x0 + 7, z0 + 3], [x0 + 5, z0 + 6.5]].forEach(([x, z]) => {
    cyl(0.6, 0.05, PALETTE.desk, x, 0.75, z);
    cyl(0.06, 0.74, PALETTE.metal, x, 0.37, z);
    blockRect(x - 0.6, z - 0.6, x + 0.6, z + 0.6, 0.1);
    [0, Math.PI / 2, Math.PI, -Math.PI / 2].forEach((a) => addSpot('pantry', 'table', x + Math.sin(a) * 1.05, z + Math.cos(a) * 1.05, a + Math.PI));
  });
  plant(x1 - 0.7, z0 + 0.7);
}

function buildMeeting(room) {
  const [x0, z0, x1, z1] = room.r;
  const cx = (x0 + x1) / 2, cz = (z0 + z1) / 2 + 0.6;
  solid(6, 0.08, 2, PALETTE.woodDark, cx, 0.75, cz, { pad: 0.1 });
  box(0.3, 0.7, 1.4, PALETTE.dark, cx - 2.4, 0.37, cz);
  box(0.3, 0.7, 1.4, PALETTE.dark, cx + 2.4, 0.37, cz);
  for (let i = 0; i < 4; i++) {
    const x = cx - 2.25 + i * 1.5;
    chair(x, cz - 1.45, 0); addSpot('meeting', 'table', x, cz - 1.45, 0);
    chair(x, cz + 1.45, Math.PI); addSpot('meeting', 'table', x, cz + 1.45, Math.PI);
  }
  wallBoard('meeting', cx - 3.5, z0, 'whiteboard', '#f8fafc');
  plant(x0 + 0.7, z1 - 0.7);
}

function buildGm(room, count) {
  const [x0, z0, x1, z1] = room.r;
  const cx = (x0 + x1) / 2 + 1;
  desk('gm', cx, z0 + 3.4, true);
  for (let i = 1; i < count; i++) desk('gm', x0 + 2 + (i - 1) * 2.4, z1 - 2.2);
  chair(cx - 0.6, z0 + 2.0, 0, '#7c2d12'); chair(cx + 0.6, z0 + 2.0, 0, '#7c2d12');
  addSpot('gm', 'visitor', cx - 0.6, z0 + 2.0, 0);
  addSpot('gm', 'visitor', cx + 0.6, z0 + 2.0, 0);
  solid(2.6, 0.5, 0.9, PALETTE.sofa, x1 - 1.6, 0.25, z1 - 0.9);
  // Cabinet on the north wall (face 0 points its doors south)
  cabinet('gm', x0 + 1, z0 + 0.6, 0);
  plant(x0 + 0.7, z1 - 0.7, 1.2);
  addSpot('gm', 'desk', cx - 1.9, z0 + 3.4, Math.PI / 2);
}

function buildCore1(room, _count) {
  const [x0, z0, x1, z1] = room.r;
  // Front desk counter facing the entrance
  const cx = -25, cz = 13;
  solid(7, 1.05, 0.7, PALETTE.wood, cx, 0.52, cz);
  box(7.1, 0.06, 0.8, '#e7dcc7', cx, 1.07, cz);
  for (let i = 0; i < 4; i++) {
    const x = cx - 2.6 + i * 1.75;
    addSpot('core1', 'counter', x, cz - 0.9, 0);
    addSpot('core1', 'guest', x, cz + 0.95, Math.PI);
    box(0.5, 0.32, 0.04, PALETTE.dark, x, 1.25, cz - 0.1);
  }
  // Guest rooms along the west wall (doors only, the rooms are "behind" the wall)
  for (let i = 0; i < 6; i++) {
    const z = z0 + 1.5 + i * 2.4;
    box(0.08, 1.0, 0.9, i % 2 ? '#8a5a3b' : '#9a6a4b', x0 + 0.15, 0.5, z, world, { shadow: false });
    box(0.05, 0.18, 0.3, '#f5f5f5', x0 + 0.2, 1.1, z, world, { shadow: false });
    addSpot('core1', 'rooms', x0 + 0.85, z, -Math.PI / 2);
  }
  // Lobby sofas and plants
  solid(2.8, 0.5, 0.9, PALETTE.sofa, -21, 0.25, 19.5);
  solid(2.8, 0.5, 0.9, PALETTE.sofa, -29, 0.25, 19.5);
  solid(1.2, 0.4, 0.8, PALETTE.woodDark, -25, 0.2, 18.2, { pad: 0.1 });
  addSpot('core1', 'lounge', -21, 18.4, 0); addSpot('core1', 'lounge', -29, 18.4, 0);
  plant(x1 - 0.8, z0 + 0.8, 1.3); plant(x1 - 0.8, z1 - 0.8, 1.3); plant(-20, z1 - 0.8, 1.1); plant(-30, z1 - 0.8, 1.1);
  // Linen closet and housekeeping cart
  solid(1.2, 1.5, 0.6, '#d4d4d8', x0 + 2.4, 0.75, z1 - 0.6);
  // Homes: front desk staff behind the counter, the rest near the linen closet
  for (let i = 0; i < 4; i++) addHome('core1', cx - 2.6 + i * 1.75, cz - 0.9, 0, false, 'front');
  for (let i = 0; i < 6; i++) addHome('core1', x0 + 2.4 + (i % 3) * 0.9, z1 - 1.7 - Math.floor(i / 3) * 0.9, 0, false, 'hk');
  addSpot('core1', 'desk', cx, cz - 0.9, 0);
}

function buildCore2(room, _count) {
  const [x0, z0, x1, z1] = room.r;
  // Kitchen on the north side behind a pass counter
  const kz = z0 + 4.4;
  for (let i = 0; i < 5; i++) {
    const x = x0 + 2 + i * 2.2;
    solid(1.6, 0.9, 0.8, PALETTE.steel, x, 0.45, z0 + 0.6);
    box(1.5, 0.04, 0.7, '#22252b', x, 0.92, z0 + 0.6);
    cyl(0.2, 0.18, '#555', x - 0.35, 1.03, z0 + 0.6);
    cyl(0.2, 0.18, '#555', x + 0.35, 1.03, z0 + 0.6);
    addSpot('core2', 'stove', x, z0 + 1.5, Math.PI);
  }
  solid(1.4, 2.0, 0.8, '#e5e7eb', x1 - 1.2, 1.0, z0 + 0.6); // fridge
  // Pass counter with a gap for staff
  solid(8, 1.05, 0.6, PALETTE.steel, x0 + 5, 0.52, kz);
  solid(8, 1.05, 0.6, PALETTE.steel, x1 - 5.5, 0.52, kz);
  for (let i = 0; i < 3; i++) {
    addSpot('core2', 'pass', x0 + 3 + i * 2.2, kz + 0.9, Math.PI);
    addSpot('core2', 'passk', x0 + 3 + i * 2.2, kz - 0.9, 0);
  }
  // Dining tables
  const tables = [];
  for (let r = 0; r < 2; r++) {
    for (let c = 0; c < 4; c++) {
      const x = x0 + 3.2 + c * 5.4, z = kz + 4.6 + r * 5.2;
      cyl(0.85, 0.05, '#f4efe6', x, 0.75, z);
      cyl(0.07, 0.74, PALETTE.dark, x, 0.37, z);
      blockRect(x - 0.85, z - 0.85, x + 0.85, z + 0.85, 0.1);
      const seats = [];
      [0, Math.PI].forEach((a) => {
        const sx = x + Math.sin(a) * 1.25, sz = z + Math.cos(a) * 1.25;
        chair(sx, sz, a + Math.PI, '#7c4a2d');
        seats.push({ x: sx, z: sz, face: a + Math.PI });
      });
      tables.push({ x, z, seats, busy: false });
      addSpot('core2', 'tables', x + 1.25, z, -Math.PI / 2);
    }
  }
  core2Tables.push(...tables);
  // Cashier / POS at the west door
  solid(0.7, 1.05, 2.0, PALETTE.wood, x0 + 1.0, 0.52, z1 - 2.6);
  box(0.4, 0.3, 0.3, PALETTE.dark, x0 + 1.0, 1.2, z1 - 2.6);
  addSpot('core2', 'pos', x0 + 1.95, z1 - 2.6, -Math.PI / 2);
  addSpot('core2', 'hall', x1 - 2, z1 - 2, Math.PI);
  plant(x1 - 0.8, z1 - 0.8, 1.2); plant(x0 + 0.8, z1 - 0.8, 1.2);
  // Homes: cooks at the stoves, waiters by the pass, cashier at the POS
  for (let i = 0; i < 5; i++) addHome('core2', x0 + 2 + i * 2.2, z0 + 1.5, Math.PI, false, 'kitchen');
  for (let i = 0; i < 4; i++) addHome('core2', x1 - 2 - i * 1.6, kz - 1.0, Math.PI, false, 'kitchen');
  addHome('core2', x0 + 1.95, z1 - 2.6, -Math.PI / 2, false, 'cashier');
  for (let i = 0; i < 3; i++) addHome('core2', x0 + 3 + i * 2.2, kz + 0.9, Math.PI, false, 'floor');
  for (let i = 0; i < 16; i++) addHome('core2', x0 + 4.3 + (i % 8) * 2.3, i < 8 ? kz + 2.0 : kz + 7.2, Math.PI, false, 'floor');
  addSpot('core2', 'desk', x0 + 1.95, z1 - 2.6, -Math.PI / 2);
}

function buildLog1(room, count) {
  const [x0, z0, , z1] = room.r;
  for (let i = 0; i < 4; i++) {
    const x = x0 + 2 + i * 2.6;
    solid(0.9, 2.2, 6.5, PALETTE.shelf, x, 1.1, z0 + 7.2, { pad: 0.15 });
    for (let s = 0; s < 3; s++) {
      for (let b = 0; b < 4; b++) box(0.7, 0.45, 0.8, PALETTE.carton, x, 0.35 + s * 0.7, z0 + 4.8 + b * 1.6, world, { shadow: false });
    }
    addSpot('log1', 'shelves', x + 1.25, z0 + 5 + (i % 2) * 3, -Math.PI / 2);
  }
  // Dock with pallets at the south door
  solid(1.2, 0.15, 1.2, PALETTE.woodDark, x0 + 3, 0.07, z1 - 1.4, { pad: 0.05 });
  box(1.0, 0.8, 1.0, PALETTE.carton, x0 + 3, 0.55, z1 - 1.4);
  addSpot('log1', 'dock', 18, z1 - 1.2, 0);
  // Purchasing desks near the door
  const deskX = [x0 + 1.6, x0 + 3.6, x0 + 8.4, x0 + 10.4];
  const deskCount = Math.max(2, Math.min(4, count));
  for (let i = 0; i < deskCount; i++) desk('log1', deskX[i], z0 + 1.5);
  addSpot('log1', 'desk', x0 + 1.6, z0 + 2.4, Math.PI);
  for (let i = deskCount; i < count; i++) {
    const n = i - deskCount;
    addHome('log1', x0 + 3.3 + (n % 3) * 2.6, z0 + 11.8 + Math.floor(n / 3) * 1.0, Math.PI, false);
  }
}

function buildLog2(room, count) {
  const [x0, z0, x1, z1] = room.r;
  for (let i = 0; i < 2; i++) fleetCars.push(makeCar(x0 + 2.9 + i * 3.2, z1 - 4.5, i));
  solid(1.6, 0.06, 0.8, PALETTE.desk, x0 + 2, 0.75, z0 + 1.4, { pad: 0.15 });
  box(0.6, 0.38, 0.04, PALETTE.dark, x0 + 2, 1.02, z0 + 1.15);
  chair(x0 + 2, z0 + 2.15, Math.PI);
  addHome('log2', x0 + 2, z0 + 2.15, Math.PI, true);
  box(0.7, 0.9, 0.1, '#334155', x1 - 1, 1.4, z0 + 0.2); // key box
  addSpot('log2', 'desk', x0 + 2, z0 + 2.4, Math.PI);
  addSpot('log2', 'keys', x1 - 1, z0 + 1.0, Math.PI);
  for (let i = 1; i < count; i++) addHome('log2', x0 + 4 + (i % 3) * 1.4, z0 + 2.6 + Math.floor(i / 3) * 1.2, Math.PI, false);
  solid(1.6, 1.0, 0.7, '#475569', x1 - 1.2, 0.5, z0 + 5.5); // tool bench
}

function makeCar(x, z, index) {
  const g = new THREE.Group();
  const color = ['#e2e8f0', '#1e3a5f', '#7f1d1d'][index % 3];
  box(1.8, 0.6, 3.6, color, 0, 0.55, 0, g);
  box(1.6, 0.5, 2.0, color, 0, 1.08, -0.2, g);
  box(1.62, 0.36, 1.9, '#9cc3e0', 0, 1.1, -0.2, g, { mat: { roughness: 0.2, metalness: 0.3 } });
  [[-0.9, 1.1], [0.9, 1.1], [-0.9, -1.1], [0.9, -1.1]].forEach(([wx, wz]) => {
    const wheel = new THREE.Mesh(cylGeo, mat('#111'));
    wheel.scale.set(0.35, 0.25, 0.35);
    wheel.rotation.z = Math.PI / 2;
    wheel.position.set(wx, 0.35, wz);
    g.add(wheel);
  });
  g.position.set(x, 0, z);
  world.add(g);
  blockRect(x - 0.9, z - 1.8, x + 0.9, z + 1.8, 0.2);
  addSpot('log2', 'cars', x - 1.4, z - 0.6, Math.PI / 2);
  return { group: g, home: { x, z }, busy: false };
}

function buildLounge() {
  // Open lobby between the HR rooms and the hotel: attendance kiosk, water cooler, sofas
  solid(0.6, 1.4, 0.4, '#334155', -2, 0.7, 0, { pad: 0.1 });
  box(0.4, 0.28, 0.05, '#38bdf8', -2, 1.15, 0.22, world, { mat: { emissive: '#0ea5e9', emissiveIntensity: 0.8 } });
  solid(0.45, 1.2, 0.45, '#bae6fd', 3.4, 0.6, -3.6, { pad: 0.1 });
  solid(3, 0.5, 0.9, PALETTE.sofa, -3, 0.25, -4.6);
  plant(-6, -5, 1.2); plant(5.5, 1.5, 1.1); plant(-9.5, 5, 1); plant(11, 5, 1); plant(22, 5, 1);
  // Labels on the floor for the commons
  floorLabel('Attendance kiosk', -2, 1.6);
}

/** A plain label on the floor (not clickable). */
function floorLabel(text, x, z) {
  const div = document.createElement('div');
  div.className = 'lo-sign is-plain';
  div.innerHTML = '<span class="lo-sign-name"></span>';
  div.firstChild.textContent = text;
  const label = new CSS2DObject(div);
  label.position.set(x, 0.1, z);
  world.add(label);
  return label;
}

/**
 * A room sign: the department's color tag and a short name; zoomed in it shows the full name.
 * Clicking it flies the camera into the room.
 */
const signs = []; // { nameEl, short, full }
function roomSign(key, room, x, z) {
  const zone = ZONES[key];
  const full = zone ? zoneName(key) : room.label;
  const short = zone ? zoneShort(key) : room.label;
  const el = document.createElement('button');
  el.type = 'button';
  el.className = 'lo-sign';
  el.innerHTML = (zone ? '<span class="lo-sign-tag"></span>' : '') + '<span class="lo-sign-name"></span>';
  if (zone) {
    el.style.setProperty('--zone', zone[2]);
    el.querySelector('.lo-sign-tag').textContent = zone[1];
  }
  const nameEl = el.querySelector('.lo-sign-name');
  nameEl.textContent = short;
  el.setAttribute('aria-label', 'Zoom to ' + (zone ? zone[0] : room.label));
  el.title = zone ? zone[0] : room.label;
  el.addEventListener('click', () => goToZone(key));
  const label = new CSS2DObject(el);
  label.position.set(x, 0.1, z);
  world.add(label);
  signs.push({ nameEl, short, full });
}

/* =====================================================================
 * 2. Path finding: A* on the walk grid, then straightened.
 * ===================================================================== */
function nearestFree(cx, cz) {
  if (isFree(cx, cz)) return [cx, cz];
  for (let r = 1; r < 12; r++) {
    for (let dz = -r; dz <= r; dz++) {
      for (let dx = -r; dx <= r; dx++) {
        if (Math.max(Math.abs(dx), Math.abs(dz)) === r && isFree(cx + dx, cz + dz)) return [cx + dx, cz + dz];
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
    const [cx, cz] = toCell(a.x + (b.x - a.x) * t, a.z + (b.z - a.z) * t);
    if (!isFree(cx, cz)) return false;
  }
  return true;
}
function findPath(from, to) {
  const [sx, sz] = nearestFree(...toCell(from.x, from.z));
  const [tx, tz] = nearestFree(...toCell(to.x, to.z));
  const start = sz * GW + sx, goal = tz * GW + tx;
  const g = new Float32Array(GW * GH).fill(Infinity);
  const came = new Int32Array(GW * GH).fill(-1);
  const closed = new Uint8Array(GW * GH);
  const heap = [[0, start]];
  const push = (item) => { heap.push(item); let i = heap.length - 1; while (i > 0) { const p = (i - 1) >> 1; if (heap[p][0] <= heap[i][0]) break; [heap[p], heap[i]] = [heap[i], heap[p]]; i = p; } };
  const pop = () => { const top = heap[0]; const last = heap.pop(); if (heap.length) { heap[0] = last; let i = 0; for (;;) { const l = 2 * i + 1, r = l + 1; let m = i; if (l < heap.length && heap[l][0] < heap[m][0]) m = l; if (r < heap.length && heap[r][0] < heap[m][0]) m = r; if (m === i) break; [heap[m], heap[i]] = [heap[i], heap[m]]; i = m; } } return top; };
  const h = (cx, cz) => { const dx = Math.abs(cx - tx), dz = Math.abs(cz - tz); return (dx + dz) + (Math.SQRT2 - 2) * Math.min(dx, dz); };
  g[start] = 0;
  let found = start === goal;
  let guard = 0;
  while (heap.length && !found && guard++ < 40000) {
    const [, current] = pop();
    if (closed[current]) continue;
    closed[current] = 1;
    if (current === goal) { found = true; break; }
    const cx = current % GW, cz = (current / GW) | 0;
    for (let dz = -1; dz <= 1; dz++) {
      for (let dx = -1; dx <= 1; dx++) {
        if (!dx && !dz) continue;
        const nx = cx + dx, nz = cz + dz;
        if (!isFree(nx, nz)) continue;
        if (dx && dz && (!isFree(cx + dx, cz) || !isFree(cx, cz + dz))) continue; // no corner cutting
        const n = nz * GW + nx;
        const cost = g[current] + (dx && dz ? Math.SQRT2 : 1);
        if (cost < g[n]) { g[n] = cost; came[n] = current; push([cost + h(nx, nz), n]); }
      }
    }
  }
  const points = [];
  if (found) {
    for (let n = goal; n !== -1 && n !== start; n = came[n]) points.push(cellCenter(n % GW, (n / GW) | 0));
    points.reverse();
  }
  points.push({ x: to.x, z: to.z });
  // Straighten: skip every point the person can see past
  const smooth = [];
  let anchor = { x: from.x, z: from.z };
  for (let i = 0; i < points.length; i++) {
    const next = points[i + 1];
    if (next && i < points.length - 2 && lineFree(anchor, next)) continue;
    smooth.push(points[i]);
    anchor = points[i];
  }
  return smooth;
}

/* =====================================================================
 * 3. People
 * ===================================================================== */
const SKIN = ['#f1c9a5', '#e0ac85', '#c68863', '#a86f4c', '#8d5a3b'];
const HAIR = ['#1f1a17', '#2e2019', '#3b2a20', '#4a3426', '#14110f'];
const pickables = [];
const people = new Map(); // id => Person
let nextNpc = 1;

class Cancelled extends Error {}

class Person {
  constructor(data) {
    Object.assign(this, data); // id, name, role, zone, department, status, manager, female, npc, user
    this.color = data.color || (ZONES[data.zone] ? ZONES[data.zone][2] : '#64748b');
    this.group = new THREE.Group();
    this.parts = {};
    this.build();
    this.pos = this.group.position;
    this.heading = 0;
    this.anim = 'idle';
    this.animT = Math.random() * 10;
    this.path = null;
    this.op = null; // { kind, resolve, reject, until }
    this.job = null; // { priority, label }
    this.activity = 'At work';
    this.visible = false;
    this.home = null;
    this.away = false;
    this.seated = false;
    this.liveCount = 0;
    this.nextIdle = performance.now() + rand(1500, 9000);
  }

  build() {
    const g = this.group, p = this.parts;
    const skin = mat(pickOne(SKIN)), hair = mat(pickOne(HAIR));
    const isChef = /chef|cook|kitchen/i.test(this.role || '');
    const isGm = this.zone === 'gm' && !this.npc;
    const shirt = mat(isChef ? '#f8fafc' : isGm ? '#1f2937' : this.color);
    const pants = mat(isGm ? '#111827' : this.npc ? '#475569' : '#2f3a4a');
    const make = (geo, material, sx, sy, sz, x, y, z, parent) => {
      const m = new THREE.Mesh(geo, material);
      m.scale.set(sx, sy, sz); m.position.set(x, y, z); m.castShadow = true;
      parent.add(m);
      return m;
    };
    p.body = new THREE.Group(); g.add(p.body);
    p.hips = new THREE.Group(); p.hips.position.y = 0.85; p.body.add(p.hips);
    const leg = (side) => {
      const pivot = new THREE.Group(); pivot.position.set(side * 0.12, 0, 0); p.hips.add(pivot);
      make(boxGeo, pants, 0.17, 0.8, 0.2, 0, -0.4, 0, pivot);
      make(boxGeo, mat('#1f2937'), 0.19, 0.08, 0.3, 0, -0.81, 0.05, pivot);
      return pivot;
    };
    p.legL = leg(-1); p.legR = leg(1);
    p.torso = make(boxGeo, shirt, 0.48, 0.6, 0.28, 0, 0.3, 0, p.hips);
    if (this.manager || isGm) make(boxGeo, mat(isGm ? '#b91c1c' : '#f8fafc'), 0.08, 0.36, 0.02, 0, 0.36, 0.15, p.hips); // tie / collar
    const arm = (side) => {
      const pivot = new THREE.Group(); pivot.position.set(side * 0.31, 0.56, 0); p.hips.add(pivot);
      make(boxGeo, shirt, 0.13, 0.55, 0.15, 0, -0.27, 0, pivot);
      make(sphereGeo, skin, 0.07, 0.07, 0.07, 0, -0.58, 0, pivot);
      return pivot;
    };
    p.armL = arm(-1); p.armR = arm(1);
    p.head = new THREE.Group(); p.head.position.y = 0.87; p.hips.add(p.head);
    make(sphereGeo, skin, 0.2, 0.22, 0.2, 0, 0, 0, p.head);
    make(sphereGeo, hair, 0.215, 0.13, 0.215, 0, 0.09, -0.02, p.head);
    if (this.female) make(boxGeo, hair, 0.36, 0.34, 0.12, 0, -0.08, -0.15, p.head);
    make(sphereGeo, mat('#111'), 0.025, 0.03, 0.02, -0.07, 0.02, 0.19, p.head);
    make(sphereGeo, mat('#111'), 0.025, 0.03, 0.02, 0.07, 0.02, 0.19, p.head);
    if (isChef) { make(cylGeo, mat('#ffffff'), 0.17, 0.22, 0.17, 0, 0.28, 0, p.head); }
    if (/driver/i.test(this.role || '')) make(cylGeo, mat('#1e3a8a'), 0.22, 0.06, 0.22, 0, 0.17, 0.02, p.head);
    p.hand = new THREE.Group(); p.hand.position.set(0, 0.12, 0.32); p.hips.add(p.hand);
    // Selection ring
    p.ring = new THREE.Mesh(new THREE.RingGeometry(0.42, 0.55, 32), new THREE.MeshBasicMaterial({ color: '#facc15', side: THREE.DoubleSide, transparent: true, opacity: 0.9 }));
    p.ring.rotation.x = -Math.PI / 2; p.ring.position.y = 0.04; p.ring.visible = false; g.add(p.ring);
    // Click target (invisible, bigger than the body)
    p.hit = new THREE.Mesh(new THREE.CylinderGeometry(0.4, 0.4, 1.9, 8), new THREE.MeshBasicMaterial({ visible: false }));
    p.hit.position.y = 0.95; p.hit.userData.person = this; g.add(p.hit);
    pickables.push(p.hit);
    // Label: name tag and speech bubble
    const el = document.createElement('div');
    el.className = 'lo-tag';
    el.innerHTML = '<div class="lo-bubble" hidden></div><div class="lo-name"></div>';
    el.querySelector('.lo-name').textContent = this.npc ? this.name : this.name.split(' ')[0];
    this.tagEl = el;
    this.bubbleEl = el.querySelector('.lo-bubble');
    this.label = new CSS2DObject(el);
    this.label.position.y = 2.2;
    g.add(this.label);
  }

  setItem(kind) {
    const hand = this.parts.hand;
    hand.clear();
    this.item = kind || null;
    if (!kind) return;
    const add = (w, h, d, color, y = 0) => { const m = new THREE.Mesh(boxGeo, mat(color)); m.scale.set(w, h, d); m.position.y = y; m.castShadow = true; hand.add(m); };
    if (kind === 'folder') { add(0.3, 0.04, 0.24, '#e8b04b'); add(0.27, 0.05, 0.21, '#fff', 0.01); }
    else if (kind === 'box') { add(0.45, 0.38, 0.4, PALETTE.carton, 0.1); }
    else if (kind === 'tray') { const t = new THREE.Mesh(cylGeo, mat('#cbd5e1')); t.scale.set(0.26, 0.03, 0.26); hand.add(t); add(0.14, 0.1, 0.14, '#f97316', 0.07); }
    else if (kind === 'paper') { add(0.22, 0.01, 0.3, '#ffffff'); }
    else if (kind === 'card') { add(0.12, 0.01, 0.08, '#fde047'); }
    else if (kind === 'tablet') {
      add(0.3, 0.02, 0.22, '#1f2937');
      const screen = new THREE.Mesh(boxGeo, mat('#7dd3fc', { emissive: '#38bdf8', emissiveIntensity: 0.55 }));
      screen.scale.set(0.26, 0.005, 0.18); screen.position.y = 0.012; hand.add(screen);
    }
    else if (kind === 'cup') { const c = new THREE.Mesh(cylGeo, mat('#ffffff')); c.scale.set(0.05, 0.1, 0.05); c.position.set(0.18, 0.05, -0.1); hand.add(c); }
    else if (kind === 'bag') { add(0.32, 0.42, 0.16, '#334155', -0.3); hand.position.set(0.32, -0.1, 0); return; }
    hand.position.set(0, 0.12, 0.32);
  }

  show(at) {
    if (at) this.pos.set(at.x, 0, at.z);
    if (!this.visible) { world.add(this.group); this.visible = true; }
  }
  hide() {
    if (this.visible) { world.remove(this.group); this.visible = false; }
    this.say(null);
  }

  /** Stop whatever the person is doing (the running job's next step throws Cancelled). */
  interrupt() {
    if (this.op) { const op = this.op; this.op = null; op.reject(new Cancelled()); }
    this.path = null;
    this.job = null;
    this.setItem(null);
    this.say(null);
    this.anim = 'idle';
    this.seated = false;
  }

  _wait(kind, extra = {}) {
    return new Promise((resolve, reject) => { this.op = { kind, resolve, reject, ...extra }; });
  }
  _finish() { if (this.op) { const op = this.op; this.op = null; op.resolve(); } }

  walkTo(target, face) {
    // Someone who left the floor stays gone; only show() brings a person back.
    if (!this.visible) return Promise.resolve();
    this.seated = false;
    this.path = findPath({ x: this.pos.x, z: this.pos.z }, target);
    this.faceAfter = face;
    this.anim = this.item === 'tray' || this.item === 'box' || this.item === 'folder' ? 'carry' : 'walk';
    return this._wait('walk');
  }

  /** Play an animation for a few seconds, optionally with a bubble. */
  act(anim, seconds, text, live) {
    this.anim = anim;
    if (text) this.say(text, live);
    return this._wait('act', { until: performance.now() + seconds * 1000 / speed });
  }

  sitOrStand() {
    if (!this.home) return;
    this.heading = this.home.face;
    this.seated = !!this.home.seat;
    this.anim = this.seated ? 'type' : 'idle';
  }

  async goHome() {
    if (!this.home || !this.visible) return;
    await this.walkTo(this.home, this.home.face);
    this.sitOrStand();
    this.activity = this.seated ? 'Working at the desk' : 'At their post';
  }

  say(text, live) {
    const el = this.bubbleEl;
    if (!text) { el.hidden = true; this.tagEl.classList.remove('is-talking'); return; }
    el.hidden = false;
    el.className = 'lo-bubble' + (live === true ? ' is-live' : live === 'fun' ? ' is-fun' : live === 'view' ? ' is-view' : '');
    el.innerHTML = (live === true ? '<b>LIVE</b> ' : live === 'view' ? '<b>VIEWING</b> ' : '') + esc(text);
    this.tagEl.classList.add('is-talking');
  }

  update(dt, now) {
    if (!this.visible) return;
    this.animT += dt;
    // Movement along the path
    if (this.path && this.path.length) {
      const target = this.path[0];
      const dx = target.x - this.pos.x, dz = target.z - this.pos.z;
      const dist = Math.hypot(dx, dz);
      const step = (this.npc ? 1.9 : 2.3) * dt * speed;
      if (dist <= step) {
        this.pos.x = target.x; this.pos.z = target.z; this.path.shift();
      } else {
        this.pos.x += (dx / dist) * step; this.pos.z += (dz / dist) * step;
        this.heading = turnToward(this.heading, Math.atan2(dx, dz), dt * 10);
      }
      if (!this.path.length) {
        this.path = null;
        if (this.faceAfter !== undefined) this.heading = this.faceAfter;
        this.anim = ['folder', 'box', 'tray'].includes(this.item) ? 'hold' : 'idle';
        if (this.op && this.op.kind === 'walk') this._finish();
      }
    }
    if (this.op && this.op.kind === 'act' && now >= this.op.until) { this._finish(); }
    this.group.rotation.y = this.heading;
    this.pose(this.animT);
  }

  pose(t) {
    const p = this.parts;
    let legL = 0, legR = 0, armL = 0, armR = 0, armRz = 0, armLz = 0, bob = 0, headX = 0, headY = 0, lower = 0;
    const walk = Math.sin(t * 9);
    switch (this.anim) {
      case 'walk': legL = walk * 0.6; legR = -walk * 0.6; armL = -walk * 0.5; armR = walk * 0.5; bob = Math.abs(Math.cos(t * 9)) * 0.05; break;
      case 'carry': legL = walk * 0.6; legR = -walk * 0.6; armL = armR = -1.25; bob = Math.abs(Math.cos(t * 9)) * 0.05; break;
      case 'hold': armL = armR = -1.2; break;
      case 'type': armL = -1.15 + Math.sin(t * 14) * 0.08; armR = -1.15 + Math.cos(t * 13) * 0.08; headX = 0.12; break;
      case 'talk': armR = -0.6 + Math.sin(t * 4) * 0.35; armRz = 0.2; headX = Math.sin(t * 6) * 0.08; headY = Math.sin(t * 1.7) * 0.2; break;
      case 'laugh': armL = -0.4; armR = -0.4; bob = Math.abs(Math.sin(t * 10)) * 0.07; headX = -0.25 + Math.sin(t * 10) * 0.1; break;
      case 'cook': armR = -1.1; armRz = Math.sin(t * 6) * 0.35; armL = -0.9; headX = 0.25; break;
      case 'clean': armR = -1.0 + Math.sin(t * 5) * 0.2; armRz = Math.sin(t * 5) * 0.6; headX = 0.2; break;
      case 'stamp': armR = -1.0 - Math.max(0, Math.sin(t * 5)) * 0.9; armL = -1.0; headX = 0.2; break;
      case 'handover': armR = -1.3; armL = -0.2; break;
      case 'pin': case 'present': armR = -2.6 + Math.sin(t * 3) * 0.15; armL = -0.3; headX = -0.15; break;
      case 'scan': armR = -1.4; headX = 0.15; break;
      case 'read': armL = armR = -0.95; armLz = 0.12; armRz = -0.12; headX = 0.38 + Math.sin(t * 0.7) * 0.04; headY = Math.sin(t * 0.45) * 0.12; break;
      case 'file': armL = armR = -1.4 + Math.sin(t * 3) * 0.15; break;
      case 'print': armL = armR = -1.0; headX = 0.3; break;
      case 'serve': armL = armR = -1.25; break;
      case 'inspect': armL = -0.2; armR = -0.2; armLz = -0.5; armRz = 0.5; headY = Math.sin(t * 1.3) * 0.5; break;
      case 'wave': armR = -2.7; armRz = Math.sin(t * 8) * 0.4; break;
      case 'drink': armR = -1.6 - Math.max(0, Math.sin(t * 1.5)) * 0.9; headX = -Math.max(0, Math.sin(t * 1.5)) * 0.2; break;
      case 'stretch': armL = armR = -3.0; armLz = -0.25; armRz = 0.25; bob = Math.sin(t * 2) * 0.03; break;
      case 'cheer': armL = armR = -2.9; bob = Math.abs(Math.sin(t * 8)) * 0.12; break;
      default: armL = Math.sin(t * 1.4) * 0.04; armR = -armL; headY = Math.sin(t * 0.5) * 0.25; break;
    }
    if (this.seated) { legL = legR = -1.5; lower = 0.37; if (this.anim === 'idle') { armL = armR = -1.0; } }
    p.legL.rotation.x = legL; p.legR.rotation.x = legR;
    p.armL.rotation.x = armL; p.armR.rotation.x = armR;
    p.armL.rotation.z = armLz; p.armR.rotation.z = armRz;
    p.head.rotation.x = headX; p.head.rotation.y = headY;
    p.body.position.y = bob - lower;
  }
}

function turnToward(current, target, amount) {
  let diff = ((target - current + Math.PI) % (Math.PI * 2) + Math.PI * 2) % (Math.PI * 2) - Math.PI;
  return current + Math.max(-amount, Math.min(amount, diff));
}

/* =====================================================================
 * 4. Jobs: priority 0 idle life, 1 demo workflow, 1.2 viewing a page, 2 live event.
 * ===================================================================== */
// view: real but not work, so it beats sample scenes and loses to live ones; exit: walking out, only a live event stops it
const PRIORITY = { idle: 0, demo: 1, view: 1.2, exit: 1.5, live: 2 };
function available(person, priority) {
  return person && person.visible && !person.away && (!person.job || person.job.priority < priority);
}
function claim(list, priority, label) {
  if (!list.every((p) => available(p, priority))) return false;
  for (const p of list) {
    if (p.job) p.interrupt();
    p.job = { priority, label };
  }
  return true;
}
function release(list) {
  for (const p of list) {
    if (p.job) { p.job = null; p.nextIdle = performance.now() + rand(300, 1500); }
  }
}
/** Run a scene with the given people; a Cancelled step stops it quietly. */
async function run(list, priority, label, script) {
  list = list.filter(Boolean);
  if (priority === PRIORITY.demo && !demoOn) return false;
  if (!list.length || !claim(list, priority, label)) return false;
  try { await script(); } catch (error) { if (!(error instanceof Cancelled)) console.error(error); }
  finally {
    const mine = list.filter((p) => p.job && p.job.label === label);
    for (const p of mine) { p.say(null); p.setItem(null); }
    release(mine);
    for (const p of mine) if (!p.npc) settle(p);
  }
  return true;
}

/** After a plain wait, stop if any of the people was taken over by another job. */
function guard(label, ...list) {
  if (list.some((p) => !p.job || p.job.label !== label)) throw new Cancelled();
}
/** The meeting room holds one scene at a time. */
let meetingBusy = false;
async function inMeetingRoom(fn) {
  if (meetingBusy) return false;
  meetingBusy = true;
  try { return await fn(); } finally { meetingBusy = false; }
}

function presentIn(zone, priority = PRIORITY.demo, roleRe) {
  const list = [...people.values()].filter((p) => !p.npc && p.zone === zone && available(p, priority));
  if (roleRe) {
    const matched = list.filter((p) => roleRe.test(p.role));
    if (matched.length) return shuffle(matched);
  }
  return shuffle(list);
}
const pick = (zone, roleRe, priority) => presentIn(zone, priority, roleRe)[0] || null;
const pickAnyStaff = (exceptZones = []) => shuffle([...people.values()].filter((p) => !p.npc && !exceptZones.includes(p.zone) && available(p, PRIORITY.demo)))[0] || null;
function spot(zone, name, index) {
  const list = (zoneSpots[zone] && zoneSpots[zone][name]) || SPOTS[name];
  if (!list || !list.length) return null;
  return index === undefined ? pickOne(list) : list[index % list.length];
}
/** A point just in front of a person, facing them. */
function meetPoint(person) {
  const face = person.heading;
  const x = person.pos.x + Math.sin(face) * (person.seated ? 1.35 : 0.95);
  const z = person.pos.z + Math.cos(face) * (person.seated ? 1.35 : 0.95);
  return { x, z, face: face + Math.PI };
}
async function goTo(person, where) {
  if (!where) return;
  await person.walkTo(where, where.face);
}
/** a walks to b, both talk, the item moves from a to b. */
async function handOff(a, b, item, line, reply, live) {
  a.setItem(item);
  await goTo(a, meetPoint(b));
  b.heading = Math.atan2(a.pos.x - b.pos.x, a.pos.z - b.pos.z);
  b.seated = false;
  await a.act('handover', 2.2, line, live);
  a.setItem(null);
  b.setItem(item);
  a.say(null);
  b.anim = 'talk';
  b.say(reply, live);
  await a.act('talk', 1.6);
  b.say(null);
}
/** NPCs: guests, applicants, visitors. They come in from the street and leave again. */
function makeNpc(name, color, role = 'Guest') {
  const id = 'npc-' + nextNpc++;
  const npc = new Person({ id, name, role, zone: 'npc', npc: true, color, female: Math.random() < 0.5, department: 'Visitor' });
  people.set(id, npc);
  npc.show({ x: ENTRANCE.x + rand(-1.5, 1.5), z: 27.4 });
  return npc;
}
async function npcLeave(npc) {
  npc.job = { priority: 3, label: 'leave' };
  npc.say(null);
  if (npc.visible) try { await npc.walkTo({ x: ENTRANCE.x + rand(-1, 1), z: 27.8 }); } catch { /* cancelled */ }
  npc.hide();
  const i = pickables.indexOf(npc.parts.hit);
  if (i >= 0) pickables.splice(i, 1);
  people.delete(npc.id);
  if (selected === npc) selectPerson(null);
}

/* =====================================================================
 * 5. Idle life
 * ===================================================================== */
const FUN_LINES = ['Kape muna ☕', 'Haha 😂', 'Lunch tayo mamaya?', 'Grabe, ang daming guests today!', 'Nice work kanina 👏', 'Salamat!', 'Weekend plans?', 'Ang sarap ng adobo ni Chef 😋', 'Game ka mamaya?', 'Push lang! 💪', 'Ayos!', 'Good morning! 🌞'];
function manilaHour() {
  return Number(new Intl.DateTimeFormat('en-US', { hour: 'numeric', hour12: false, timeZone: 'Asia/Manila' }).format(new Date())) % 24;
}

async function idleTick(person) {
  if (person.npc) return;
  const now = performance.now();
  if (person.job || now < person.nextIdle) return;
  person.nextIdle = now + rand(7000, 20000) / speed;
  if (person.path) return;
  const atHome = person.home && Math.hypot(person.pos.x - person.home.x, person.pos.z - person.home.z) < 0.4;
  if (!atHome) {
    await run([person], PRIORITY.idle, 'home', () => person.goHome());
    return;
  }
  if (person.status === 'break') {
    await run([person], PRIORITY.idle, 'break', async () => {
      person.activity = 'On break';
      await goTo(person, spot('pantry', 'table'));
      person.setItem('cup');
      await person.act('drink', 25);
    });
    return;
  }
  const lunch = manilaHour() === 12;
  const roll = Math.random();
  if (person.zone === 'gm' && roll < 0.35) return gmWalkAround(person);
  if (roll < (lunch ? 0.3 : 0.1)) {
    await run([person], PRIORITY.idle, 'coffee', async () => {
      person.activity = lunch ? 'Lunch break' : 'Coffee break';
      await goTo(person, spot('pantry', Math.random() < 0.5 ? 'coffee' : 'table'));
      person.setItem('cup');
      await person.act('drink', rand(5, 9));
      if (Math.random() < 0.5) await person.act('laugh', 1.5, pickOne(FUN_LINES), 'fun');
    });
  } else if (roll < 0.22) {
    const friend = shuffle([...people.values()].filter((p) => p !== person && !p.npc && available(p, PRIORITY.idle) && !p.job
      && Math.hypot(p.pos.x - person.pos.x, p.pos.z - person.pos.z) < 18))[0];
    if (!friend) return;
    await run([person, friend], PRIORITY.idle, 'chat', async () => {
      person.activity = friend.activity = 'Chatting';
      const mid = Math.random() < 0.5 ? SPOTS.cooler[0] : { x: (person.pos.x + friend.pos.x) / 2, z: (person.pos.z + friend.pos.z) / 2 };
      const a = { x: mid.x, z: mid.z + 0.6 }, b = { x: mid.x, z: mid.z - 0.6 };
      await Promise.all([person.walkTo(a, Math.PI), friend.walkTo(b, 0)]);
      for (let i = 0; i < 3; i++) {
        const [talker, listener] = i % 2 ? [friend, person] : [person, friend];
        listener.say(null); listener.anim = 'idle';
        await talker.act(i === 2 ? 'laugh' : 'talk', 2.2, pickOne(FUN_LINES), 'fun');
      }
      person.say(null); friend.say(null);
    });
  } else if (roll < 0.27) {
    await run([person], PRIORITY.idle, 'stretch', async () => {
      person.seated = false;
      await person.act('stretch', 2.5, Math.random() < 0.4 ? 'Unat muna 🙆' : null, 'fun');
    });
  }
}

async function gmWalkAround(gm) {
  const zones = shuffle(Object.keys(ZONES).filter((z) => z !== 'gm')).slice(0, 2);
  await run([gm], PRIORITY.idle, 'walkaround', async () => {
    gm.activity = 'Walking around the floor';
    for (const zone of zones) {
      const staff = presentIn(zone, PRIORITY.idle).find((p) => !p.job);
      if (!staff) continue;
      await goTo(gm, meetPoint(staff));
      staff.heading = Math.atan2(gm.pos.x - staff.pos.x, gm.pos.z - staff.pos.z);
      await gm.act('talk', 2.5, pickOne(['Kumusta ang team?', 'Good job today!', 'Any issues?', 'Keep it up!']), 'fun');
      gm.say(null);
      if (!staff.job) { staff.say(pickOne(['Okay po, sir!', 'All good po!', 'Thank you po!']), 'fun'); scope.later(() => { if (!staff.job) staff.say(null); }, 2200); }
      await sleep(400);
      guard('walkaround', gm);
    }
  });
}

/* =====================================================================
 * 6. Demo workflows: what each department and role really does in the system.
 * Each one logs to the activity panel as DEMO.
 * ===================================================================== */
const D = PRIORITY.demo;
const WORKFLOWS = {
  async checkIn() {
    const clerk = pick('core1', /front|recept|desk|clerk|agent|officer|supervisor/i);
    if (!clerk) return false;
    const guest = makeNpc('Guest', '#94a3b8');
    guest.setItem('bag');
    return run([clerk, guest], D, 'checkin', async () => {
      const i = Math.floor(Math.random() * 4);
      await Promise.all([goTo(clerk, spot('core1', 'counter', i)), goTo(guest, spot('core1', 'guest', i))]);
      log('demo', clerk, 'Checks in a walk-in guest at the front desk', 'core1');
      await guest.act('talk', 2, 'Hi, check-in please');
      guest.say(null);
      await clerk.act('type', 2.5, 'Front desk check-in');
      clerk.setItem('card');
      await clerk.act('handover', 1.8, 'Room key, enjoy your stay!');
      clerk.setItem(null); clerk.say(null);
      guest.setItem('bag');
      await goTo(guest, spot('core1', 'rooms'));
      guest.hide();
    }).finally(() => npcLeaveSilently(guest));
  },

  async housekeeping() {
    const hk = pick('core1', /housekeep|attendant|room/i);
    if (!hk) return false;
    return run([hk], D, 'hk', async () => {
      const door = spot('core1', 'rooms');
      log('demo', hk, 'Cleans a room and marks it ready (Housekeeping board)', 'core1');
      await goTo(hk, door);
      await hk.act('clean', 5, 'Cleaning room ' + (200 + Math.floor(Math.random() * 20)));
      await hk.act('type', 1.5, 'Room status → Clean');
    });
  },

  async dineIn() {
    const waiter = pick('core2', /waiter|server|crew|staff|captain|host|reservation/i);
    const chef = pick('core2', /chef|cook|kitchen/i);
    const table = shuffle(core2Tables.filter((t) => !t.busy))[0];
    if (!waiter || !chef || !table || waiter === chef) return false;
    table.busy = true;
    const guests = [makeNpc('Diner', '#a3a3a3'), makeNpc('Diner', '#78716c')];
    try {
      await run([waiter, chef, ...guests], D, 'dine', async () => {
        await Promise.all(guests.map((g, i) => goTo(g, table.seats[i])));
        guests.forEach((g) => { g.seated = true; g.anim = 'idle'; });
        log('demo', waiter, 'Takes a table order and sends it to the kitchen (POS → kitchen ticket)', 'core2');
        await goTo(waiter, { x: table.x + 1.25, z: table.z, face: -Math.PI / 2 });
        guests[0].say('Sinigang and rice, please'); guests[0].anim = 'talk';
        await waiter.act('type', 2.5, 'New order on the POS');
        guests[0].say(null); guests[0].anim = 'idle';
        waiter.setItem('paper');
        await goTo(waiter, spot('core2', 'pass', 1));
        await waiter.act('handover', 1.2, 'Order in!');
        waiter.setItem(null); waiter.say(null);
        await goTo(chef, spot('core2', 'stove'));
        await chef.act('cook', 5, 'Cooking the order 🔥');
        chef.say(null);
        await goTo(chef, spot('core2', 'passk', 1));
        await chef.act('handover', 1, 'Order up!');
        chef.say(null);
        waiter.setItem('tray');
        await goTo(waiter, { x: table.x + 1.25, z: table.z, face: -Math.PI / 2 });
        await waiter.act('serve', 1.5, 'Enjoy your meal!');
        waiter.setItem(null); waiter.say(null);
        guests.forEach((g) => { g.say(pickOne(['Salamat!', 'Yum 😋', 'Ang sarap!']), 'fun'); });
        await sleep(2500 / speed);
        guests.forEach((g) => g.say(null));
      }).then((ok) => ok && sleep(rand(6000, 12000) / speed));
    } finally {
      table.busy = false;
      guests.forEach((g) => { g.seated = false; void npcLeave(g); });
    }
    return true;
  },

  banquet: () => inMeetingRoom(async () => {
    const coord = pick('core2', /event|banquet|coordinator|manager/i);
    if (!coord) return false;
    const client = makeNpc('Event client', '#c084fc', 'Client');
    return run([coord, client], D, 'banquet', async () => {
      log('demo', coord, 'Meets a client to book a banquet (Banquets & events)', 'core2');
      await Promise.all([goTo(coord, spot('meeting', 'table', 0)), goTo(client, spot('meeting', 'table', 1))]);
      coord.seated = client.seated = true;
      await client.act('talk', 2.5, 'Wedding for 150 pax 💍');
      client.say(null);
      await coord.act('type', 3, 'Booking the function room');
      await coord.act('talk', 2, 'Confirmed! Deposit at Finance');
    }).finally(() => { client.seated = false; void npcLeave(client); });
  }),

  recruitment: () => inMeetingRoom(async () => {
    const recruiter = pick('hr1', /staff|recruit|officer|specialist|manager/i);
    if (!recruiter) return false;
    const applicant = makeNpc('Applicant', '#38bdf8', 'Applicant');
    return run([recruiter, applicant], D, 'hire', async () => {
      log('demo', recruiter, 'Posts a job opening, then interviews an applicant (Recruitment → Applicants)', 'hr1');
      recruiter.setItem('paper');
      await goTo(recruiter, spot('hr1', 'board'));
      await recruiter.act('pin', 2.2, 'Posting: Front Desk Agent');
      recruiter.setItem(null); recruiter.say(null);
      await Promise.all([goTo(recruiter, spot('meeting', 'table', 2)), goTo(applicant, spot('meeting', 'table', 3))]);
      recruiter.seated = applicant.seated = true;
      await recruiter.act('talk', 2.5, 'Tell me about yourself');
      recruiter.say(null);
      await applicant.act('talk', 2.5, 'I have 2 years in hotels');
      applicant.say(null);
      await recruiter.act('type', 2, 'Interview score saved ✔');
    }).finally(() => { applicant.seated = false; void npcLeave(applicant); });
  }),

  training: () => inMeetingRoom(async () => {
    const trainer = pick('hr2', /trainer|training|coordinator|manager/i);
    if (!trainer) return false;
    const attendees = shuffle([...people.values()].filter((p) => !p.npc && p !== trainer && p.zone !== 'gm' && available(p, D))).slice(0, 4);
    if (attendees.length < 2) return false;
    return run([trainer, ...attendees], D, 'training', async () => {
      log('demo', trainer, 'Runs a training session in the meeting room (Training → Sessions)', 'hr2');
      await Promise.all([goTo(trainer, spot('meeting', 'whiteboard')), ...attendees.map((a, i) => goTo(a, spot('meeting', 'table', 4 + i)))]);
      attendees.forEach((a) => { a.seated = true; a.anim = 'idle'; a.activity = 'In training'; });
      await trainer.act('present', 4, 'Guest service excellence 101');
      await trainer.act('present', 3, 'Any questions?');
      trainer.say(null);
      attendees[0].anim = 'talk';
      attendees[0].say('Paano po kapag fully booked?');
      await trainer.act('talk', 2.5, 'Offer the waitlist!');
      attendees[0].say(null);
      await trainer.act('type', 1.5, 'Attendance recorded ✔');
    });
  }),

  async leaveRequest() {
    const officer = pick('hr3', /hr3|officer|manager|staff|associate|specialist|admin/i);
    const employee = pickAnyStaff(['hr3', 'gm']);
    if (!officer || !employee) return false;
    return run([officer, employee], D, 'leave', async () => {
      log('demo', employee, 'Files a leave request; HR3 checks the balance and approves it (Leave)', 'hr3');
      await handOff(employee, officer, 'folder', 'Leave request po, 2 days', 'Got it, checking your balance');
      await officer.act('stamp', 2, 'Leave approved ✔');
      officer.setItem(null);
      officer.say(null);
      await employee.act('cheer', 1.2, 'Yes! Salamat po 🙏', 'fun');
    });
  },

  async clockIn() {
    const person = pickAnyStaff(['gm']);
    if (!person) return false;
    return run([person], D, 'kiosk', async () => {
      log('demo', person, 'Scans in at the attendance kiosk (Time & attendance)', 'hr3');
      await goTo(person, SPOTS.kiosk[0]);
      await person.act('scan', 1.8, 'Clock in ✔ face match');
    });
  },

  async payroll() {
    const hr4 = pick('hr4', /payroll|specialist|manager|assistant/i);
    const fin = pick('fin', /accountant|financial|finance|analyst/i);
    const gm = pick('gm') || pick('fin', /manager/i);
    if (!hr4 || !fin || !gm || gm === fin) return false;
    return run([hr4, fin, gm], D, 'payroll', async () => {
      log('demo', hr4, 'Computes payroll, gets approval, then creates the Finance voucher for release (Payroll periods)', 'hr4');
      hr4.seated = true;
      await hr4.act('type', 3, 'Computing payroll: SSS, PhilHealth, Pag-IBIG');
      hr4.say(null);
      await handOff(hr4, fin, 'folder', 'Payroll for review', 'I\'ll check the totals');
      hr4.goHome().catch(() => {});
      await fin.act('type', 2.5, 'Reviewing payroll journal');
      await handOff(fin, gm, 'folder', 'Payroll ready for approval', 'Let me sign that');
      await gm.act('stamp', 2, 'Payroll approved ✔');
      gm.setItem(null); gm.say(null);
    });
  },

  async voucher() {
    const fin = pick('fin', /accountant|assistant|finance/i);
    const gm = pick('gm') || pick('fin', /manager/i);
    if (!fin || !gm || fin === gm) return false;
    return run([fin, gm], D, 'voucher', async () => {
      log('demo', fin, 'Prepares a supplier voucher and gets it approved (Payables)', 'fin');
      await fin.act('type', 2.5, 'Voucher for the supplier invoice');
      fin.say(null);
      await handOff(fin, gm, 'folder', 'Voucher for approval po', 'Approved, release it');
      await gm.act('stamp', 1.8);
      gm.setItem(null); gm.say(null);
    });
  },

  async purchase() {
    const chef = pick('core2', /chef|cook|kitchen/i);
    const buyer = pick('log1', /purchas|officer|staff|manager|logistic|inventory/i);
    const fin = pick('fin', /analyst|budget|accountant|financial/i);
    if (!chef || !buyer || !fin) return false;
    return run([chef, buyer, fin], D, 'purchase', async () => {
      log('demo', chef, 'Kitchen asks for stock → purchase request → Finance budget check → goods received', 'log1');
      await handOff(chef, buyer, 'paper', 'Ubos na ang bigas, Chef needs 10 sacks', 'Creating the purchase request');
      chef.goHome().catch(() => {});
      buyer.seated = false;
      await buyer.act('type', 2, 'Purchase request PR-' + (1000 + Math.floor(Math.random() * 9000)));
      buyer.say(null);
      await handOff(buyer, fin, 'folder', 'Budget check please', 'Within budget ✔');
      await fin.act('stamp', 1.5);
      fin.setItem(null); fin.say(null);
      fin.goHome().catch(() => {});
      await goTo(buyer, spot('log1', 'dock'));
      buyer.setItem('box');
      await buyer.act('hold', 1.2, 'Delivery received ✔');
      await goTo(buyer, spot('log1', 'shelves'));
      await buyer.act('file', 2, 'Stock in: +10 sacks rice');
      buyer.say(null);
      await goTo(buyer, spot('core2', 'passk', 0) || spot('core2', 'stove'));
      await buyer.act('handover', 1.5, 'Stock issued to the kitchen');
    });
  },

  async trip() {
    const officer = pick('log2', /fleet|officer|dispatch|manager|staff|coordinator/i);
    const driver = pick('log2', /driver/i) || pick('log2');
    const car = fleetCars.find((c) => !c.busy);
    const requester = pickAnyStaff(['log2', 'gm']);
    if (!officer || !driver || !car || !requester) return false;
    car.busy = true;
    try {
      return await run(officer === driver ? [officer, requester] : [officer, driver, requester], D, 'trip', async () => {
        log('demo', requester, 'Requests a vehicle; Fleet approves and dispatches a driver (Trips)', 'log2');
        await handOff(requester, officer, 'folder', 'Need a van for the market run', 'Trip approved ✔');
        officer.setItem(null); officer.say(null);
        requester.goHome().catch(() => {});
        await goTo(driver, spot('log2', 'keys'));
        await driver.act('scan', 1, 'Got the keys 🔑');
        await goTo(driver, { x: car.home.x - 1.4, z: car.home.z - 0.6 });
        driver.hide();
        await driveCar(car);
        guard('trip', driver);
        driver.show({ x: car.home.x - 1.4, z: car.home.z - 0.6 });
        await driver.act('type', 1.2, 'Trip done, mileage logged');
      });
    } finally { car.busy = false; }
  },

  async visitor() {
    const admin = pick('adm', /admin|clerk|officer|staff|assistant/i);
    const gm = pick('gm', null, D);
    if (!admin) return false;
    const visitor = makeNpc('Visitor', '#f59e0b', 'Visitor');
    return run(gm ? [admin, visitor, gm] : [admin, visitor], D, 'visitor', async () => {
      log('demo', admin, 'Logs a visitor and gives a badge (Visitors)', 'adm');
      await Promise.all([goTo(admin, spot('adm', 'counter')), goTo(visitor, spot('adm', 'guest'))]);
      await visitor.act('talk', 2, 'I have a meeting with the GM');
      visitor.say(null);
      admin.setItem('card');
      await admin.act('handover', 2, 'Visitor badge #' + Math.floor(rand(10, 99)));
      admin.setItem(null); admin.say(null);
      if (gm) {
        await goTo(visitor, spot('gm', 'visitor'));
        visitor.seated = true;
        await gm.act('talk', 3, 'Welcome! Have a seat');
        gm.say(null);
        await visitor.act('talk', 2.5, 'Partnership proposal po');
      }
    }).finally(() => { visitor.seated = false; void npcLeave(visitor); });
  },

  async records() {
    const admin = pick('adm') || pick('hr3');
    if (!admin) return false;
    return run([admin], D, 'records', async () => {
      log('demo', admin, 'Files a signed contract in the records cabinet (Documents & Records)', admin.zone);
      admin.setItem('folder');
      await goTo(admin, spot(admin.zone, 'cabinet'));
      await admin.act('file', 2.5, 'Filed: contract & ID copies');
    });
  },

  appraisal: () => inMeetingRoom(async () => {
    const manager = pick('hr1', /manager/i) || pick('hr1');
    const staff = pickAnyStaff(['gm', 'hr1']);
    if (!manager || !staff) return false;
    return run([manager, staff], D, 'appraisal', async () => {
      log('demo', manager, 'Probation review with an employee (Performance)', 'hr1');
      await Promise.all([goTo(manager, spot('meeting', 'table', 6)), goTo(staff, spot('meeting', 'table', 7))]);
      manager.seated = staff.seated = true;
      await manager.act('talk', 3, 'Great job this quarter!');
      manager.say(null);
      await staff.act('laugh', 1.5, 'Thank you po! 😊', 'fun');
      await manager.act('type', 1.5, 'Rating: Exceeds ✔');
    });
  }),

  async report() {
    const person = pickAnyStaff(['core2', 'core1']);
    if (!person) return false;
    return run([person], D, 'report', async () => {
      log('demo', person, 'Prints a report (PDF / Excel export)', person.zone);
      await goTo(person, spot(person.zone, 'printer'));
      await person.act('print', 2, 'Printing report…');
      person.setItem('paper');
      await person.act('hold', 0.6);
    });
  },
};
function npcLeaveSilently(npc) { if (people.has(npc.id)) void npcLeave(npc); }

async function driveCar(car) {
  const g = car.group;
  const { x, z } = car.home;
  const legs = [[x, 26.2], [37, 26.2]];
  const move = async (tx, tz) => {
    for (;;) {
      const dx = tx - g.position.x, dz = tz - g.position.z;
      const d = Math.hypot(dx, dz);
      if (d < 0.1) return;
      g.rotation.y = Math.atan2(dx, dz);
      const step = Math.min(d, 0.25 * speed);
      g.position.x += (dx / d) * step; g.position.z += (dz / d) * step;
      await sleep(16);
    }
  };
  for (const [tx, tz] of legs) await move(tx, tz);
  g.visible = false;
  await sleep(rand(6000, 10000) / speed);
  g.visible = true;
  g.position.set(37, 0, 25.4);
  await move(x, 25.4);
  await move(x, z);
  g.rotation.y = 0;
}

let demoOn = CONFIG.demo !== false;
let demoTimer = null;
function demoLoop() {
  scope.cancel(demoTimer);
  if (!demoOn || storyRunning) return; // a story pauses the sample scenes
  const busy = [...people.values()].filter((p) => p.job && p.job.priority === D).length;
  if (busy < Math.max(6, people.size * 0.25)) {
    const names = shuffle(Object.keys(WORKFLOWS));
    void (async () => { for (const n of names.slice(0, 3)) { if (!demoOn || await WORKFLOWS[n]() !== false) break; } })();
  }
  demoTimer = scope.later(demoLoop, rand(2200, 4500) / speed);
}

/* =====================================================================
 * 6b. Story mode: one process followed from start to end across departments.
 * Each chapter flies the camera to the room, follows the main person and shows a caption.
 * A story beats demo scenes and page views, never a live event; demo scenes pause while it plays.
 * ===================================================================== */
PRIORITY.story = 1.8;
const S = PRIORITY.story;
let storyRunning = null; // { id, token }
let storyToken = 0;
const storyPick = (zone, roleRe) => pick(zone, roleRe, S);

class StoryStopped extends Error {}

/**
 * One chapter: caption, camera, then the scene with its cast.
 * If someone needed is missing or busy with a live action, the chapter says so and the story moves on.
 */
async function chapter(story, index, info, cast, scene) {
  const token = storyToken;
  if (!storyRunning || storyRunning.token !== token) throw new StoryStopped();
  showCaption(story, index, info);
  const lead = cast.find(Boolean);
  if (info.zone) flyTo(zoneCenter(info.zone), 19);
  if (cast.some((p) => !p)) {
    setCaptionNote('No one free in ' + zoneShort(info.zone) + ' right now, so this step is skipped.');
    await sleep(3200 / speed);
    return false;
  }
  log('story', lead, info.text, info.zone);
  following = lead;
  const ok = await run(cast, S, 'story', scene);
  if (!ok) { setCaptionNote('Someone in this step is busy with a live action, so it is skipped.'); await sleep(2500 / speed); }
  if (!storyRunning || storyRunning.token !== token) throw new StoryStopped();
  await sleep(900 / speed);
  return ok;
}

const STORIES = [
  {
    id: 'stay',
    title: 'A guest’s stay',
    summary: 'Check-in, housekeeping, dinner, check-out, night audit, GM report',
    async play(story) {
      const guest = makeNpc('Guest (story)', '#0ea5e9');
      try {
        const clerk = storyPick('core1', /front|recept|desk|clerk|agent|officer|supervisor/i);
        await chapter(story, 0, { zone: 'core1', title: 'Check-in', module: 'CORE1 › Front desk › Check-in', text: 'The front desk checks the guest in and gives the room key.' }, [clerk, guest], async () => {
          guest.setItem('bag');
          await Promise.all([goTo(clerk, spot('core1', 'counter', 0)), goTo(guest, spot('core1', 'guest', 0))]);
          await guest.act('talk', 2.2, 'Hi, I booked online: 2 nights');
          guest.say(null);
          await clerk.act('type', 2.5, 'Reservation found, room 214 assigned');
          clerk.setItem('card');
          await clerk.act('handover', 1.8, 'Your key. Enjoy your stay!');
          clerk.setItem(null);
          await goTo(guest, spot('core1', 'rooms'));
          guest.hide();
        });
        const hk = storyPick('core1', /housekeep|attendant|room/i);
        await chapter(story, 1, { zone: 'core1', title: 'Housekeeping', module: 'CORE1 › Housekeeping board', text: 'Housekeeping gets the room task, cleans and marks the room clean.' }, [hk], async () => {
          await hk.act('type', 1.5, 'Task: turndown, room 214');
          await goTo(hk, spot('core1', 'rooms'));
          await hk.act('clean', 4, 'Cleaning room 214');
          await hk.act('type', 1.5, 'Room 214 → Clean ✔');
        });
        const showGuest = () => { if (!guest.visible) { const door = spot('core1', 'rooms', 0); guest.show({ x: door.x, z: door.z }); } };
        showGuest();
        const waiter = storyPick('core2', /waiter|server|crew|staff|captain|host|reservation/i);
        const chef = storyPick('core2', /chef|cook|kitchen/i);
        await chapter(story, 2, { zone: 'core2', title: 'Dinner charged to the room', module: 'CORE2 › POS › Charge to room', text: 'The guest eats at the restaurant; the bill goes on the room folio, not cash.' }, [waiter, chef !== waiter ? chef : null, guest], async () => {
          const table = shuffle(core2Tables.filter((t) => !t.busy))[0] || core2Tables[0];
          table.busy = true;
          try {
            await goTo(guest, table.seats[0]);
            guest.seated = true;
            await goTo(waiter, { x: table.x + 1.25, z: table.z, face: -Math.PI / 2 });
            await guest.act('talk', 2, 'Kare-kare, please. Charge it to 214');
            guest.say(null);
            await waiter.act('type', 2, 'POS order → kitchen ticket');
            await goTo(chef, spot('core2', 'stove'));
            await chef.act('cook', 3.5, 'Cooking kare-kare 🔥');
            chef.say(null);
            waiter.setItem('tray');
            await goTo(waiter, { x: table.x + 1.25, z: table.z, face: -Math.PI / 2 });
            await waiter.act('serve', 1.5, 'Enjoy! Posted to room 214 ✔');
            waiter.setItem(null);
            await guest.act('laugh', 1.5, 'Ang sarap! 😋', 'fun');
          } finally { table.busy = false; guest.seated = false; }
        });
        showGuest();
        const clerk2 = storyPick('core1', /front|recept|desk|clerk|agent|officer|supervisor/i);
        await chapter(story, 3, { zone: 'core1', title: 'Check-out', module: 'CORE1 › Folio › Check-out', text: 'At check-out the folio shows room nights plus the dinner; the guest pays once.' }, [clerk2, guest], async () => {
          guest.setItem('bag');
          await Promise.all([goTo(clerk2, spot('core1', 'counter', 1)), goTo(guest, spot('core1', 'guest', 1))]);
          await guest.act('talk', 1.8, 'Checking out, room 214');
          guest.say(null);
          await clerk2.act('type', 2.5, 'Folio: 2 nights + restaurant');
          clerk2.setItem('paper');
          await clerk2.act('handover', 1.8, 'Paid ✔ Here is your receipt');
          clerk2.setItem(null);
          await guest.act('cheer', 1.2, 'Salamat! Babalik ako 🙏', 'fun');
          guest.say(null);
          void npcLeave(guest);
        });
        const audit = storyPick('core1', /front|night|audit|supervisor|manager|clerk|agent/i);
        const fin = storyPick('fin', /accountant|financial|finance|analyst/i);
        await chapter(story, 4, { zone: 'fin', title: 'Night audit to Finance', module: 'FIN › General ledger › Revenue', text: 'The day’s room and restaurant sales are posted to the ledger by Finance.' }, [audit, fin], async () => {
          await handOff(audit, fin, 'folder', 'Night audit: rooms + F&B sales', 'Posting to the ledger');
          audit.goHome().catch(() => {});
          await fin.act('type', 3, 'Journal entry: revenue posted ✔');
          fin.setItem(null);
        });
        const fin2 = storyPick('fin', /accountant|financial|finance|analyst|manager/i);
        const gm = storyPick('gm');
        await chapter(story, 5, { zone: 'gm', title: 'GM daily report', module: 'Executive › GM dashboard', text: 'The GM sees occupancy and revenue for the day on the dashboard.' }, [fin2, gm], async () => {
          await handOff(fin2, gm, 'paper', 'Daily revenue report po', 'Occupancy is up, good work!');
          await gm.act('type', 2, 'GM dashboard updated ✔');
          gm.setItem(null);
        });
      } finally { npcLeaveSilently(guest); }
    },
  },
  {
    id: 'supply',
    title: 'Empty shelf to paid supplier',
    summary: 'Kitchen request, purchase, budget, delivery, stock-in, voucher, payment',
    async play(story) {
      const chef = storyPick('core2', /chef|cook|kitchen/i);
      const buyer = storyPick('log1', /purchas|officer|staff|manager|logistic|inventory/i);
      await chapter(story, 0, { zone: 'core2', title: 'Kitchen runs low', module: 'CORE2 › Kitchen › Stock request', text: 'The kitchen sees rice is low and asks the warehouse for stock.' }, [chef, buyer], async () => {
        await chef.act('type', 2, 'Rice: 1 sack left ⚠');
        chef.say(null);
        await handOff(chef, buyer, 'paper', 'Chef needs 10 sacks of rice', 'I’ll make the purchase request');
        chef.goHome().catch(() => {});
      });
      const buyer2 = storyPick('log1', /purchas|officer|staff|manager|logistic|inventory/i);
      const fin = storyPick('fin', /analyst|budget|accountant|financial/i);
      await chapter(story, 1, { zone: 'log1', title: 'Purchase request and budget', module: 'LOG1 › Purchase requests → FIN › Budget check', text: 'LOG1 makes a purchase request; Finance checks it against the budget.' }, [buyer2, fin], async () => {
        await buyer2.act('type', 2.5, 'PR-' + (1000 + Math.floor(Math.random() * 9000)) + ': 10 sacks rice');
        buyer2.say(null);
        await handOff(buyer2, fin, 'folder', 'Budget check please', 'Within the F&B budget ✔');
        await fin.act('stamp', 1.5);
        fin.setItem(null);
        fin.goHome().catch(() => {});
        await buyer2.act('type', 2, 'PO sent to supplier ✔');
      });
      const buyer3 = storyPick('log1', /purchas|officer|staff|manager|logistic|inventory|warehouse/i);
      await chapter(story, 2, { zone: 'log1', title: 'Delivery and stock-in', module: 'LOG1 › Goods received › Inventory', text: 'The delivery arrives at the dock, is checked against the PO and put on the shelf.' }, [buyer3], async () => {
        await goTo(buyer3, spot('log1', 'dock'));
        buyer3.setItem('box');
        await buyer3.act('hold', 1.5, 'Received: 10 of 10 ✔');
        await goTo(buyer3, spot('log1', 'shelves'));
        await buyer3.act('file', 2, 'Stock in: +10 sacks');
        buyer3.setItem(null);
      });
      const runner = storyPick('log1', /purchas|officer|staff|manager|logistic|inventory|warehouse/i);
      const chef2 = storyPick('core2', /chef|cook|kitchen/i);
      await chapter(story, 3, { zone: 'core2', title: 'Issued to the kitchen', module: 'LOG1 › Stock issue', text: 'The warehouse issues the rice to the kitchen; the stock card goes down.' }, [runner, chef2], async () => {
        await handOff(runner, chef2, 'box', 'Your 10 sacks, Chef', 'Salamat! Back in business');
        chef2.setItem(null);
      });
      const ap = storyPick('fin', /accountant|assistant|finance|payable/i);
      const gm = storyPick('gm');
      await chapter(story, 4, { zone: 'gm', title: 'Voucher and payment', module: 'FIN › Payables › Voucher → GM approval', text: 'Finance makes a voucher from the supplier invoice; the GM approves the payment.' }, [ap, gm], async () => {
        await ap.act('type', 2.5, 'Voucher: invoice + PO + receipt match');
        ap.say(null);
        await handOff(ap, gm, 'folder', 'Supplier payment for approval po', 'Approved, release it');
        await gm.act('stamp', 1.8, 'Payment approved ✔');
        gm.setItem(null);
      });
    },
  },
  {
    id: 'hire',
    title: 'Hire to first payslip',
    summary: 'Job post, interview, contract, onboarding, clock-in, payroll, approval',
    async play(story) {
      const applicant = makeNpc('New hire (story)', '#38bdf8', 'Applicant');
      try {
        const recruiter = storyPick('hr1', /staff|recruit|officer|specialist|manager/i);
        await chapter(story, 0, { zone: 'hr1', title: 'Job post and interview', module: 'HR1 › Job openings › Applicants', text: 'HR1 posts the opening and interviews the applicant.' }, [recruiter, applicant], async () => {
          recruiter.setItem('paper');
          await goTo(recruiter, spot('hr1', 'board'));
          await recruiter.act('pin', 2, 'Hiring: Front Desk Agent');
          recruiter.setItem(null); recruiter.say(null);
          await goTo(applicant, meetPoint(recruiter));
          recruiter.heading = Math.atan2(applicant.pos.x - recruiter.pos.x, applicant.pos.z - recruiter.pos.z);
          await applicant.act('talk', 2.2, 'I have 2 years in hotels');
          applicant.say(null);
          await recruiter.act('talk', 2, 'You’re hired! 🎉');
          await recruiter.act('type', 1.5, 'Applicant → Hired ✔');
        });
        const admin = storyPick('adm', /admin|clerk|officer|staff|assistant/i) || storyPick('hr3');
        await chapter(story, 1, { zone: 'adm', title: 'Contract and 201 file', module: 'ADM › Documents & Records', text: 'The contract is signed and filed with the ID copies in the 201 file.' }, [admin, applicant], async () => {
          await goTo(applicant, meetPoint(admin));
          admin.setItem('paper');
          await admin.act('handover', 2, 'Sign here po');
          admin.setItem(null); admin.say(null);
          await applicant.act('type', 1.5, 'Signed ✍');
          applicant.say(null);
          admin.setItem('folder');
          await goTo(admin, spot(admin.zone, 'cabinet'));
          await admin.act('file', 2, 'Filed: 201 file ✔');
        });
        const trainer = storyPick('hr2', /trainer|training|coordinator|manager/i) || storyPick('hr2');
        await chapter(story, 2, { zone: 'hr2', title: 'Orientation training', module: 'HR2 › Training', text: 'HR2 runs orientation and records the new hire’s attendance.' }, [trainer, applicant], async () => {
          await Promise.all([goTo(trainer, spot('meeting', 'whiteboard')), goTo(applicant, spot('meeting', 'table', 0))]);
          applicant.seated = true;
          await trainer.act('present', 3, 'Welcome to ATIERA! House rules');
          await trainer.act('present', 2.5, 'Guest service basics');
          trainer.say(null);
          await trainer.act('type', 1.5, 'Onboarding complete ✔');
          applicant.seated = false;
        });
        await chapter(story, 3, { zone: 'hr3', title: 'First day: clock in', module: 'HR3 › Time & attendance › Kiosk', text: 'On the first shift the new hire clocks in at the kiosk with a face scan.' }, [applicant], async () => {
          await goTo(applicant, SPOTS.kiosk[0]);
          await applicant.act('scan', 2, 'Clock in ✔ face match');
          applicant.say(null);
          void npcLeave(applicant);
        });
        const hr4 = storyPick('hr4', /payroll|specialist|manager|assistant/i);
        const fin = storyPick('fin', /accountant|financial|finance|analyst/i);
        await chapter(story, 4, { zone: 'hr4', title: 'Payroll cut-off', module: 'HR3 cut-off → HR4 › Payroll periods', text: 'HR4 computes pay from the attendance, with SSS, PhilHealth and Pag-IBIG, and sends it to Finance.' }, [hr4, fin], async () => {
          hr4.seated = true;
          await hr4.act('type', 3, 'Payroll: hours from HR3 cut-off');
          hr4.say(null);
          await handOff(hr4, fin, 'folder', 'Payroll for review', 'Checking the totals');
          hr4.goHome().catch(() => {});
          await fin.act('type', 2, 'Payroll journal ✔');
          fin.setItem(null);
        });
        const fin2 = storyPick('fin', /accountant|financial|finance|analyst|manager/i);
        const gm = storyPick('gm');
        await chapter(story, 5, { zone: 'gm', title: 'Approval and payslip', module: 'Approvals inbox → ESS › Payslips', text: 'The GM approves payroll; the payslip appears in the new hire’s self-service.' }, [fin2, gm], async () => {
          await handOff(fin2, gm, 'folder', 'Payroll ready for approval', 'Signing it now');
          await gm.act('stamp', 2, 'Payroll approved ✔ Payslips out');
          gm.setItem(null);
        });
      } finally { npcLeaveSilently(applicant); }
    },
  },
];

/* Caption bar and menu */
const captionEl = root.querySelector('[data-lo-caption]');
const storyButton = root.querySelector('[data-lo-story]');
const storyMenu = root.querySelector('[data-lo-story-menu]');
function showCaption(story, index, info) {
  captionEl.hidden = false;
  captionEl.style.setProperty('--zone', ZONES[info.zone] ? ZONES[info.zone][2] : '#64748b');
  captionEl.querySelector('[data-cap-story]').textContent = story.title;
  captionEl.querySelector('[data-cap-step]').textContent = 'Step ' + (index + 1) + ' of ' + story.steps;
  captionEl.querySelector('[data-cap-title]').textContent = info.title;
  captionEl.querySelector('[data-cap-text]').textContent = info.text;
  captionEl.querySelector('[data-cap-module]').textContent = info.module || '';
  setCaptionNote('');
  const dots = captionEl.querySelector('[data-cap-dots]');
  dots.innerHTML = '';
  for (let i = 0; i < story.steps; i++) {
    const d = document.createElement('span');
    d.className = i < index ? 'is-done' : i === index ? 'is-now' : '';
    dots.append(d);
  }
  liveRegion.textContent = story.title + ', step ' + (index + 1) + ': ' + info.title + '. ' + info.text;
}
function setCaptionNote(text) {
  const note = captionEl.querySelector('[data-cap-note]');
  note.textContent = text;
  note.hidden = !text;
}
function stopStory() {
  if (!storyRunning) return;
  storyRunning = null;
  storyToken++;
  for (const p of people.values()) if (p.job && p.job.label === 'story') p.interrupt();
  captionEl.hidden = true;
  following = null;
  storyButton.setAttribute('aria-pressed', 'false');
  demoLoop();
}
async function playStory(story) {
  stopStory();
  storyMenu.hidden = true;
  storyButton.setAttribute('aria-expanded', 'false');
  selectPerson(null);
  storyRunning = { id: story.id, token: ++storyToken };
  storyButton.setAttribute('aria-pressed', 'true');
  scope.cancel(demoTimer);
  // Free the cast from sample scenes so the story can start right away.
  for (const p of people.values()) if (!p.npc && p.job && p.job.priority === D) p.interrupt();
  const token = storyToken;
  try {
    await story.play(story);
    if (storyRunning && storyRunning.token === token) {
      captionEl.querySelector('[data-cap-title]').textContent = 'The end';
      captionEl.querySelector('[data-cap-text]').textContent = 'That is the whole ' + story.title.toLowerCase() + ' process, across ' + story.zones + ' departments.';
      captionEl.querySelector('[data-cap-module]').textContent = '';
      captionEl.querySelectorAll('[data-cap-dots] span').forEach((d) => { d.className = 'is-done'; });
      await sleep(4500);
    }
  } catch (error) {
    if (!(error instanceof StoryStopped) && !(error instanceof Cancelled)) console.error(error);
  } finally {
    if (storyRunning && storyRunning.token === token) { stopStory(); showWholeFloor(); }
  }
}
// Steps and departments per story, counted from the source so the caption stays right when a story changes.
for (const story of STORIES) {
  const src = story.play.toString();
  story.steps = (src.match(/await chapter\(/g) || []).length;
  story.zones = new Set([...src.matchAll(/zone: '([a-z0-9]+)'/g)].map((m) => m[1])).size;
  const item = document.createElement('button');
  item.type = 'button';
  item.setAttribute('role', 'menuitem');
  item.innerHTML = '<strong></strong><span></span>';
  item.querySelector('strong').textContent = story.title;
  item.querySelector('span').textContent = story.steps + ' steps · ' + story.summary;
  item.addEventListener('click', () => playStory(story));
  storyMenu.append(item);
}
scope.listen(storyButton, 'click', () => {
  if (storyRunning) { stopStory(); showWholeFloor(); return; }
  const open = storyMenu.hidden;
  storyMenu.hidden = !open;
  storyButton.setAttribute('aria-expanded', String(open));
  if (open) storyMenu.querySelector('button').focus();
});
scope.listen(captionEl.querySelector('[data-cap-stop]'), 'click', () => { stopStory(); showWholeFloor(); });
scope.listen(document, 'click', (e) => {
  if (!storyMenu.hidden && !e.target.closest('[data-lo-story-wrap]')) { storyMenu.hidden = true; storyButton.setAttribute('aria-expanded', 'false'); }
});
scope.listen(document, 'keydown', (e) => {
  if (e.key === 'Escape' && !storyMenu.hidden) { storyMenu.hidden = true; storyButton.setAttribute('aria-expanded', 'false'); storyButton.focus(); }
});

/* =====================================================================
 * 7. Live events from the audit trail
 * ===================================================================== */
const liveQueue = [];
let cursor = null;
let liveRunning = false;
const statusLabel = { in: 'On duty (clocked in)', break: 'On break', online: 'Signed in to the system (not clocked in)', out: 'Clocked out', leave: 'On leave', none: 'Not clocked in today' };

function personFor(event) {
  if (event.employee && people.has(event.employee)) return people.get(event.employee);
  const key = 'user-' + (event.user || event.name);
  if (people.has(key)) return people.get(key);
  const person = new Person({ id: key, user: event.user, name: event.name, role: event.role || 'User', zone: event.home || 'adm', department: 'System user', status: 'online' });
  person.home = takeHome(person.zone, person);
  people.set(key, person);
  return person;
}

async function playLive(event) {
  // A guest or applicant on the public website: whoever is free in that department handles it.
  const person = event.online ? pick(event.zone, null, PRIORITY.live) : personFor(event);
  if (!person) { log('live', { name: event.name }, event.text, event.zone, event.at); return; }
  person.away = false;
  if (!person.visible) person.show({ x: ENTRANCE.x + rand(-1, 1), z: 27.4 });
  person.liveCount++;
  log('live', person, event.text, event.zone, event.at);
  announce(person.name + ': ' + event.text);
  await run([person], PRIORITY.live, 'live-' + event.id, async () => {
    person.activity = event.text;
    if (event.kind === 'arrive') {
      if (event.spot === 'kiosk') { await goTo(person, SPOTS.kiosk[0]); await person.act('scan', 1.6, event.text, true); }
      await person.goHome();
      person.say(event.text, true);
      await person.act(person.seated ? 'type' : 'idle', 2.5);
      return;
    }
    if (event.kind === 'leave') {
      if (event.spot === 'kiosk') { await goTo(person, SPOTS.kiosk[0]); await person.act('scan', 1.6, event.text, true); }
      await person.act('wave', 1.4, event.text, true);
      await person.walkTo({ x: ENTRANCE.x + rand(-1, 1), z: 27.6 });
      // Signed out or clocked out: gone until their next real action, in demo mode too.
      person.away = true;
      person.hide();
      return;
    }
    const where = spot(event.zone, event.spot) || (event.zone === person.zone ? person.home : spot(event.zone, 'desk')) || person.home;
    if (event.item) person.setItem(event.item);
    await goTo(person, where);
    if (where === person.home) person.sitOrStand();
    await person.act(event.anim || 'type', 4, event.text, true);
    if (event.handoff) {
      const target = pick(event.handoff, /manager|head|supervisor|general/i, PRIORITY.live) || pick(event.handoff, null, PRIORITY.live);
      if (target && target !== person) {
        await run([target], PRIORITY.live, 'live-recv-' + event.id, () => handOff(person, target, event.item || 'folder', event.text, 'Received ✔', true));
      }
    }
  });
}

async function liveLoop() {
  if (liveRunning) return;
  liveRunning = true;
  while (liveQueue.length) {
    void playLive(liveQueue.shift());
    await sleep(700);
  }
  liveRunning = false;
}

/* ----- Viewing: the page each person has open (user_presence, app/Shared/Executive/presence.php) ----- */
const VIEW_SETTLE = 12; // seconds a page must be open before the person walks to its room
let viewRuns = 0;
const visitSpots = {}; // zone => standing spots for people looking at that department's pages

/** Free standing spots in a room, away from desks and work spots, facing into the room. */
function visitSpotsFor(zone) {
  if (visitSpots[zone]) return visitSpots[zone];
  const list = [];
  if (zoneSpots[zone] && zoneSpots[zone].visitor) list.push(...zoneSpots[zone].visitor); // the GM's guest chairs
  const r = ROOMS[zone] && ROOMS[zone].r;
  if (r) {
    const [x0, z0, x1, z1] = r;
    const centre = zoneCenter(zone);
    const busy = [...(homes[zone] || []), ...Object.values(zoneSpots[zone] || {}).flat()];
    const open = (cx, cz) => [[0, 0], [1, 0], [-1, 0], [0, 1], [0, -1]].every(([dx, dz]) => isFree(cx + dx, cz + dz));
    for (let i = 0; i < 80 && list.length < 6; i++) {
      const [cx, cz] = toCell(rand(x0 + 1.2, x1 - 1.2), rand(z0 + 1.6, z1 - 1.2));
      if (!open(cx, cz)) continue;
      const c = cellCenter(cx, cz);
      if ([...busy, ...list].some((s) => Math.hypot(s.x - c.x, s.z - c.z) < 1.1)) continue;
      list.push({ x: c.x, z: c.z, face: Math.atan2(centre.x - c.x, centre.z - c.z) });
    }
    if (!list.length) {
      const [cx, cz] = nearestFree(...toCell(centre.x, centre.z));
      list.push({ ...cellCenter(cx, cz), face: Math.PI });
    }
  }
  visitSpots[zone] = list;
  return list;
}
/** The spot in the room that the fewest other viewers stand at. */
function visitSpot(zone, person) {
  const list = visitSpotsFor(zone);
  if (!list.length) return null;
  const used = new Map();
  for (const p of people.values()) if (p !== person && p.viewSpot) used.set(p.viewSpot, (used.get(p.viewSpot) || 0) + 1);
  return shuffle(list).sort((a, b) => (used.get(a) || 0) - (used.get(b) || 0))[0];
}

/** Walk to the room of the page the person has open and read there until the page changes. */
function startViewing(p) {
  const view = p.viewing;
  if (!view || !p.visible || p.away || !available(p, PRIORITY.view)) return;
  void run([p], PRIORITY.view, 'view-' + (++viewRuns), async () => {
    const spot = p.viewSpot = visitSpot(view.zone, p);
    try {
      p.activity = view.text;
      p.setItem('tablet');
      await goTo(p, spot);
      let shown = null;
      while (p.viewing === view) {
        if (shown !== view.text) { // the bubble shows on arrival and when the page changes, then the pose says it
          shown = view.text;
          p.activity = view.text;
          await p.act('read', 8, view.text, 'view');
          p.say(null);
        } else {
          await p.act('read', 5);
        }
      }
    } finally {
      if (p.viewSpot === spot) p.viewSpot = null; // a newer viewing run may already hold another spot
    }
  });
}
const isViewing = (p) => !!(p.job && p.job.priority === PRIORITY.view);

/**
 * map: employee id => { zone (null: at their own desk), text, age (seconds the page has been open) }.
 * A person missing from the map has not opened a page for 15 minutes or signed out: back to the desk.
 */
function applyViewing(map) {
  for (const p of people.values()) {
    if (p.npc) continue;
    const v = map[p.id];
    const zone = v && v.zone && ROOMS[v.zone] ? v.zone : null;
    if (zone !== (p.viewing ? p.viewing.zone : null)) {
      if (v && v.age < VIEW_SETTLE) continue; // clicking through the menu: wait until the page has been open a while
      p.viewing = zone ? { zone, text: v.text || zoneShort(zone) } : null;
      if (isViewing(p)) { p.interrupt(); settle(p); } // leave the old room: on to the new one, or home
    } else if (zone && v.text && p.viewing.text !== v.text) {
      p.viewing.text = v.text; // another page of the same department
    }
    if (p.viewing) startViewing(p); // also brings back someone who arrived or finished a live scene meanwhile
  }
  if (selected) renderCard();
}

let pollTimer = null;
let sessionEnded = false;
async function poll() {
  scope.cancel(pollTimer);
  if (sessionEnded) return;
  try {
    const data = await fetchFeed('?cursor=' + encodeURIComponent(cursor));
    if(scope.signal.aborted)return;
    cursor = data.cursor;
    if (Array.isArray(data.events) && data.events.length) {
      liveQueue.push(...data.events);
      void liveLoop();
    }
    if (data.status) applyStatus(data.status);
    if (data.viewing) applyViewing(data.viewing);
    setConnection(true);
  } catch (error) {
    if(scope.signal.aborted)return;
    if (error.session) return endSession();
    setConnection(false);
  }
  pollTimer = scope.later(poll, document.hidden ? 15000 : 3000);
}
async function fetchFeed(query) {
  const response = await fetch(CONFIG.feed + query, { signal: scope.signal, credentials: 'same-origin', headers: { Accept: 'application/json' } });
  const type = response.headers.get('Content-Type') || '';
  if (response.redirected || !/json/.test(type) || response.status === 401 || response.status === 403) {
    const error = new Error('session'); error.session = true; throw error;
  }
  const data = await response.json();
  if (!data.ok) throw new Error(data.message || 'Feed error');
  return data;
}
function endSession() {
  sessionEnded = true;
  demoOn = false;
  stopStory();
  scope.cancel(demoTimer);
  root.querySelector('[data-lo-session]').hidden = false;
}

function applyStatus(map) {
  for (const [id, status] of Object.entries(map)) {
    const p = people.get(id);
    if (!p || p.status === status) continue;
    p.status = status;
    if (p.job && p.job.label === 'break') p.interrupt();
    refreshPresence();
  }
  if (selected) renderCard();
}

/**
 * Who belongs on the floor. Demo on: everyone except people on leave or who signed out.
 * Demo off: only people who are really here: clocked in, on break, or signed in to the system.
 */
function shouldBePresent(p) {
  if (p.npc) return true;
  if (p.away) return false;
  if (demoOn) return p.status !== 'leave';
  return p.status === 'in' || p.status === 'break' || p.status === 'online';
}
/** After a scene: back to the room of the page they have open, to the desk, or out of the building. */
function settle(p) {
  if (!p.visible) return;
  if (!shouldBePresent(p)) leaveFloor(p);
  else if (p.viewing) startViewing(p);
  else p.goHome().catch(() => {});
}
function leaveFloor(p) {
  if (!p.visible || (p.job && p.job.priority >= PRIORITY.exit)) return;
  void run([p], PRIORITY.exit, 'exit', async () => {
    p.activity = 'Left the floor';
    await p.walkTo({ x: ENTRANCE.x + rand(-1, 1), z: 27.6 });
    p.hide();
  });
}
function refreshPresence() {
  for (const p of people.values()) {
    if (p.npc) continue;
    const want = shouldBePresent(p);
    if (want && !p.visible) {
      p.show({ x: ENTRANCE.x + rand(-1.5, 1.5), z: 27.4 });
      void run([p], PRIORITY.idle, 'arrive', () => p.goHome());
    } else if (!want && p.visible) {
      leaveFloor(p);
    }
  }
  updateCounts();
}

/* =====================================================================
 * 8. Scene, camera, panel
 * ===================================================================== */
const stage = root.querySelector('[data-lo-stage]');
// Transparent canvas: the sky behind the floor is a CSS gradient that follows the theme and the hour.
const renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true });
renderer.setClearColor(0x000000, 0);
renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
renderer.shadowMap.enabled = true;
renderer.shadowMap.type = THREE.PCFSoftShadowMap;
renderer.outputColorSpace = THREE.SRGBColorSpace;
renderer.domElement.setAttribute('role', 'img');
renderer.domElement.setAttribute('aria-label', '3D view of the office floor with every department. The activity list next to it describes the same actions as text.');
stage.prepend(renderer.domElement);
const labels = new CSS2DRenderer();
labels.domElement.className = 'lo-labels';
stage.appendChild(labels.domElement);

const camera = new THREE.PerspectiveCamera(38, 1, 0.5, 400);
camera.position.set(0, 62, 58);
const controls = new OrbitControls(camera, labels.domElement);
controls.target.set(0, 0, 1);
controls.enableDamping = true;
controls.maxPolarAngle = 1.25;
controls.minDistance = 8;
controls.maxDistance = 130;
controls.screenSpacePanning = false;

const hemi = new THREE.HemisphereLight('#ffffff', '#b7a98f', 0.9);
scene.add(hemi);
const sun = new THREE.DirectionalLight('#fff6e5', 1.6);
sun.position.set(-30, 60, 25);
sun.castShadow = true;
sun.shadow.mapSize.set(2048, 2048);
Object.assign(sun.shadow.camera, { left: -45, right: 45, top: 40, bottom: -40, near: 1, far: 160 });
scene.add(sun);
const ambient = new THREE.AmbientLight('#ffffff', 0.25);
scene.add(ambient);

function applyDaylight() {
  const hour = manilaHour();
  const night = hour < 6 || hour >= 19;
  const dusk = hour === 18 || hour === 6;
  const dark = document.documentElement.getAttribute('data-theme') === 'dark';
  scene.background = null;
  stage.dataset.sky = night ? 'night' : dusk ? 'dusk' : 'day';
  // A little less light in dark mode so the floor does not glare against the dark page.
  sun.intensity = night ? 0.35 : dusk ? 0.9 : dark ? 1.35 : 1.6;
  sun.color.set(night ? '#9fb4ff' : dusk ? '#ffc58a' : '#fff6e5');
  hemi.intensity = night ? 0.55 : dark ? 0.78 : 0.9;
  root.querySelector('[data-lo-daylight]').textContent = night ? '🌙 Night shift' : dusk ? '🌇 Shift change' : '☀️ Day shift';
}

/* Camera moves */
let flight = null;
let atWhole = true; // showing the whole floor: refit it when the stage changes size
// The whole-floor view looks down a little steeper than room views, so the back rooms do not crowd.
const WHOLE_DIR = new THREE.Vector3(0, Math.sin(1.1), Math.cos(1.1));
const FLOOR_POINTS = [
  [-37, 0, -25.5], [37, 0, -25.5], [-37, -1.25, 28.5], [37, -1.25, 28.5], [-35, 1.3, -23.2], [35, 1.3, -23.2],
].map(([x, y, z]) => new THREE.Vector3(x, y, z));
/** Closest camera that still shows the whole floor in the current stage size. */
function wholeView() {
  const probe = camera.clone();
  probe.updateProjectionMatrix();
  const v = new THREE.Vector3(), target = new THREE.Vector3();
  const fits = (tz, d) => {
    target.set(0, 0, tz);
    probe.position.copy(target).addScaledVector(WHOLE_DIR, d);
    probe.lookAt(target);
    probe.updateMatrixWorld();
    return FLOOR_POINTS.every((p) => { v.copy(p).project(probe); return Math.abs(v.x) <= 0.96 && v.y <= 0.9 && v.y >= -0.94; });
  };
  let best = null;
  for (let tz = -3; tz <= 9; tz += 0.5) {
    let near = 12, far = 400;
    if (!fits(tz, far)) continue;
    for (let i = 0; i < 18; i++) { const mid = (near + far) / 2; if (fits(tz, mid)) far = mid; else near = mid; }
    if (!best || far < best.d) best = { tz, d: far };
  }
  best = best || { tz: 2, d: 100 };
  // A narrow stage (phone, half screen) needs the camera further out than the usual zoom limit.
  controls.maxDistance = Math.max(130, Math.ceil(best.d * 1.15));
  const t = new THREE.Vector3(0, 0, best.tz);
  return { target: t, position: t.clone().addScaledVector(WHOLE_DIR, best.d) };
}
function flyToView(view) {
  if (REDUCED_MOTION) { controls.target.copy(view.target); camera.position.copy(view.position); flight = null; return; }
  flight = { t: 0, fromT: controls.target.clone(), toT: view.target, fromC: camera.position.clone(), toC: view.position };
}
function flyTo(target, distance = 26) {
  const end = new THREE.Vector3(target.x, 0, target.z);
  atWhole = false;
  flyToView({ target: end, position: end.clone().add(new THREE.Vector3(0, distance * 0.95, distance * 0.85)) });
}
function showWholeFloor(animate = true) {
  following = null;
  selectPerson(null);
  atWhole = true;
  setActiveZone(null);
  const view = wholeView();
  if (animate) flyToView(view);
  else { flight = null; controls.target.copy(view.target); camera.position.copy(view.position); }
}
function zoneCenter(zone) {
  const r = ROOMS[zone] && ROOMS[zone].r;
  return r ? { x: (r[0] + r[2]) / 2, z: (r[1] + r[3]) / 2 } : { x: 0, z: 0 };
}
function goToZone(key) {
  following = null;
  flyTo(zoneCenter(key), 19);
  setActiveZone(key);
}
let following = null;

function resize() {
  const w = stage.clientWidth, h = stage.clientHeight;
  renderer.setSize(w, h);
  labels.setSize(w, h);
  camera.aspect = w / Math.max(1, h);
  camera.updateProjectionMatrix();
  root.classList.toggle('is-compact', w < 620);
  if (atWhole && !flight) showWholeFloor(false);
}
const observer=new ResizeObserver(resize); observer.observe(stage);

/* Hint and camera state: any drag or zoom by the user leaves the whole-floor view */
const hint = root.querySelector('[data-lo-hint]');
if (window.matchMedia('(pointer: coarse)').matches) hint.textContent = 'Drag to rotate · Pinch to zoom';
scope.later(() => { hint.hidden = true; }, 15000);
controls.addEventListener('start', () => { atWhole = false; flight = null; hint.hidden = true; });

/* Picking */
const raycaster = new THREE.Raycaster();
const pointer = new THREE.Vector2();
let selected = null;
let downAt = null;
scope.listen(labels.domElement, 'pointerdown', (e) => { downAt = [e.clientX, e.clientY]; });
scope.listen(labels.domElement, 'pointerup', (e) => {
  if (!downAt || Math.hypot(e.clientX - downAt[0], e.clientY - downAt[1]) > 5) return;
  if (e.target.closest && e.target.closest('.lo-sign')) return; // a room sign handles its own click
  const rect = renderer.domElement.getBoundingClientRect();
  pointer.set(((e.clientX - rect.left) / rect.width) * 2 - 1, -((e.clientY - rect.top) / rect.height) * 2 + 1);
  raycaster.setFromCamera(pointer, camera);
  const hit = raycaster.intersectObjects(pickables.filter((m) => m.parent && m.parent.parent), false)[0];
  selectPerson(hit ? hit.object.userData.person : null);
});
scope.listen(labels.domElement, 'pointermove', (e) => {
  const rect = renderer.domElement.getBoundingClientRect();
  pointer.set(((e.clientX - rect.left) / rect.width) * 2 - 1, -((e.clientY - rect.top) / rect.height) * 2 + 1);
  raycaster.setFromCamera(pointer, camera);
  const hit = raycaster.intersectObjects(pickables.filter((m) => m.parent && m.parent.parent), false)[0];
  labels.domElement.style.cursor = hit ? 'pointer' : '';
  for (const p of people.values()) p.tagEl.classList.toggle('is-hover', !!hit && hit.object.userData.person === p);
});

const card = root.querySelector('[data-lo-card]');
function selectPerson(person) {
  if (selected) { selected.parts.ring.visible = false; selected.tagEl.classList.remove('is-selected'); }
  selected = person;
  following = null;
  if (!person) { card.hidden = true; return; }
  person.parts.ring.visible = true;
  person.tagEl.classList.add('is-selected');
  renderCard();
  card.hidden = false;
}
function renderCard() {
  const p = selected;
  if (!p) return;
  const zone = ZONES[p.zone];
  card.style.setProperty('--zone', p.color);
  card.querySelector('[data-card-avatar]').textContent = initials(p.name);
  card.querySelector('[data-card-name]').textContent = p.name;
  card.querySelector('[data-card-role]').textContent = p.npc ? p.role + ' (sample visitor)' : p.role + ' · ' + (zone ? zone[1] + ' ' + zoneShort(p.zone) : p.department);
  const status = card.querySelector('[data-card-status]');
  status.textContent = p.npc ? 'Visitor' : statusLabel[p.status] || 'Unknown';
  status.dataset.status = p.npc ? 'visitor' : p.status || 'none';
  const kind = p.job ? (p.job.priority === PRIORITY.live ? 'live' : p.job.priority === PRIORITY.view ? 'view' : p.job.priority === D ? 'demo' : '') : '';
  const badge = card.querySelector('[data-card-kind]');
  badge.hidden = !kind;
  badge.className = 'lo-badge' + (kind === 'live' ? ' is-live' : kind === 'view' ? ' is-view' : '');
  badge.textContent = kind === 'view' ? 'VIEWING' : kind.toUpperCase();
  card.querySelector('[data-card-now]').textContent = p.activity;
  card.querySelector('[data-card-count]').textContent = p.npc ? '—' : String((CONFIG_COUNTS[p.id] || 0) + p.liveCount);
  card.querySelector('[data-card-follow]').textContent = following === p ? 'Stop following' : 'Follow';
}
scope.listen(card.querySelector('[data-card-close]'), 'click', () => selectPerson(null));
scope.listen(card.querySelector('[data-card-follow]'), 'click', () => {
  following = following === selected ? null : selected;
  if (following) { flyTo(following.pos, 14); setActiveZone(null); }
  renderCard();
});
scope.listen(document, 'keydown', (e) => {
  if (e.key === 'Escape' && selected && !e.defaultPrevented) selectPerson(null);
});

/* Activity panel */
const list = root.querySelector('[data-lo-log]');
const liveRegion = root.querySelector('[data-lo-announce]');
const emptyState = root.querySelector('[data-lo-empty]');
let filter = 'all';
let started = false; // rows logged after the first load slide in
function log(kind, person, text, zone, at) {
  const li = document.createElement('li');
  li.className = 'lo-log-item is-' + kind + (started && !REDUCED_MOTION ? ' is-new' : '');
  li.dataset.kind = kind;
  li.hidden = filter !== 'all' && filter !== kind;
  li.style.setProperty('--zone', ZONES[zone] ? ZONES[zone][2] : '#64748b');
  const time = at || new Date().toLocaleTimeString('en-PH', { hour: 'numeric', minute: '2-digit', timeZone: 'Asia/Manila' });
  li.innerHTML = '<span class="lo-avatar" aria-hidden="true"></span><div><div class="lo-log-head"><strong></strong><time></time></div><p></p>'
    + '<div class="lo-log-meta"><span class="lo-badge' + (kind === 'live' ? ' is-live' : kind === 'story' ? ' is-story' : '') + '">' + (kind === 'live' ? 'LIVE' : kind === 'story' ? 'STORY' : 'DEMO') + '</span><span data-zone></span></div></div>';
  const name = person && person.name ? person.name : 'Someone';
  li.querySelector('.lo-avatar').textContent = initials(name);
  li.querySelector('strong').textContent = name;
  li.querySelector('time').textContent = time;
  li.querySelector('p').textContent = text;
  li.querySelector('[data-zone]').textContent = ZONES[zone] ? ZONES[zone][1] + ' · ' + zoneShort(zone) : '';
  if (person && person.pos) {
    li.tabIndex = 0;
    li.setAttribute('aria-label', name + ': ' + text + ' (' + time + '). Follow on the floor.');
    li.addEventListener('click', () => { selectPerson(person); setActiveZone(null); flyTo(person.pos, 16); });
    li.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); li.click(); } });
  }
  list.prepend(li);
  while (list.children.length > 80) list.lastElementChild.remove();
  if (kind === 'live') { liveToday++; updateCounts(); }
  if (person && kind === 'demo') person.activity = text;
  updateList();
}
function announce(text) { liveRegion.textContent = ''; scope.later(() => { liveRegion.textContent = text; }, 50); }
/** Filter counts and the empty state. */
function updateList() {
  const live = list.querySelectorAll('li[data-kind="live"]').length;
  const all = list.children.length;
  const counts = { all, live, demo: all - live };
  for (const [key, n] of Object.entries(counts)) root.querySelector('[data-lo-filter-count="' + key + '"]').textContent = String(n);
  const shown = filter === 'all' ? all : counts[filter];
  emptyState.hidden = shown > 0;
  list.hidden = shown === 0;
  if (!shown) {
    root.querySelector('[data-lo-empty-title]').textContent = filter === 'live' ? 'No live actions yet' : filter === 'demo' ? 'No demo scenes' : 'No activity yet';
    root.querySelector('[data-lo-empty-text]').textContent = filter === 'demo' && !demoOn ? 'Turn on Demo workflows to see sample scenes.' : 'Actions show up here as people work in the system.';
  }
}
root.querySelectorAll('[data-lo-filter]').forEach((button) => button.addEventListener('click', () => {
  filter = button.dataset.loFilter;
  root.querySelectorAll('[data-lo-filter]').forEach((b) => b.setAttribute('aria-pressed', String(b === button)));
  list.querySelectorAll('li').forEach((li) => { li.hidden = filter !== 'all' && li.dataset.kind !== filter; });
  updateList();
}));

let liveToday = 0;
function updateCounts() {
  const staff = [...people.values()].filter((p) => !p.npc && !String(p.id).startsWith('user-'));
  const onDuty = staff.filter((p) => p.status === 'in' || p.status === 'break').length;
  root.querySelector('[data-lo-count-floor]').textContent = String(staff.filter((p) => p.visible).length);
  root.querySelector('[data-lo-count-duty]').textContent = String(onDuty);
  root.querySelector('[data-lo-count-live]').textContent = String(liveToday);
  // People in each department right now, on the department chips
  const perZone = {};
  for (const p of people.values()) if (!p.npc && p.visible) perZone[p.zone] = (perZone[p.zone] || 0) + 1;
  for (const [key, chip] of zoneChips) {
    const n = String(perZone[key] || 0);
    if (chip.count.textContent === n) continue;
    chip.count.textContent = n;
    chip.el.setAttribute('aria-label', 'Go to ' + ZONES[key][0] + ', ' + n + (n === '1' ? ' person' : ' people') + ' there');
  }
}
function setConnection(ok) {
  const el = root.querySelector('[data-lo-conn]');
  el.textContent = ok ? 'Live' : 'Reconnecting…';
  el.title = ok ? 'Connected to the live feed (checks every few seconds)' : 'The live feed is not answering; trying again';
  el.classList.remove('is-wait');
  el.classList.toggle('is-off', !ok);
}

/* Toolbar */
const demoButton = root.querySelector('[data-lo-demo]');
function setDemo(on) {
  demoOn = on;
  demoButton.setAttribute('aria-checked', String(on));
  if (!on) {
    // Stop every sample scene, send sample guests home and clear the DEMO lines from the list.
    for (const p of people.values()) {
      if (p.npc) npcLeaveSilently(p);
      else if (p.job && p.job.priority === D) p.interrupt();
    }
    list.querySelectorAll('li[data-kind="demo"]').forEach((li) => li.remove());
  }
  updateList();
  try { localStorage.setItem('lo-demo', on ? '1' : '0'); } catch { /* private mode */ }
  refreshPresence();
  demoLoop();
}
scope.listen(demoButton, 'click', () => setDemo(!demoOn));
let speed = 1;
const speedButtons = root.querySelectorAll('[data-lo-speed]');
speedButtons.forEach((button) => button.addEventListener('click', () => {
  speed = Number(button.dataset.loSpeed) || 1;
  speedButtons.forEach((b) => b.setAttribute('aria-pressed', String(b === button)));
}));
scope.listen(root.querySelector('[data-lo-reset]'), 'click', () => showWholeFloor());
const fullButton = root.querySelector('[data-lo-full]');
if (!root.requestFullscreen) fullButton.hidden = true; // e.g. iPhone Safari
scope.listen(fullButton, 'click', () => {
  if (document.fullscreenElement) void document.exitFullscreen(); else void root.requestFullscreen();
});
scope.listen(document, 'fullscreenchange', () => {
  const on = document.fullscreenElement === root;
  fullButton.setAttribute('aria-pressed', String(on));
  fullButton.title = on ? 'Exit full screen' : 'Full screen';
  fullButton.querySelector('[data-lo-full-label]').textContent = on ? 'Exit full screen' : 'Full screen';
});

/* Department chips: jump to a room; the number is how many people are there now */
const zoneBar = root.querySelector('[data-lo-zones]');
const zoneChips = new Map();
for (const [key, [label, tag, color]] of Object.entries(ZONES)) {
  const b = document.createElement('button');
  b.type = 'button';
  b.className = 'lo-chip';
  b.style.setProperty('--zone', color);
  b.setAttribute('aria-pressed', 'false');
  b.innerHTML = '<span class="lo-dot" aria-hidden="true"></span><span></span><span class="lo-chip-count" aria-hidden="true">0</span>';
  b.children[1].textContent = tag;
  b.title = label;
  b.setAttribute('aria-label', 'Go to ' + label);
  b.addEventListener('click', () => (b.getAttribute('aria-pressed') === 'true' ? showWholeFloor() : goToZone(key)));
  zoneBar.appendChild(b);
  zoneChips.set(key, { el: b, count: b.querySelector('.lo-chip-count') });
}
function setActiveZone(key) {
  for (const [k, chip] of zoneChips) chip.el.setAttribute('aria-pressed', String(k === key));
}

/* Homes: give each person a desk or post in their zone */
function roleTag(person) {
  const role = person.role || '';
  if (/housekeep|room attendant|laundry|linen/i.test(role)) return 'hk';
  if (/chef|cook|kitchen|steward|baker/i.test(role)) return 'kitchen';
  if (/cashier/i.test(role)) return 'cashier';
  if (person.zone === 'core1') return 'front';
  if (person.zone === 'core2') return 'floor';
  return null;
}
function takeHome(zone, person) {
  const list = homes[zone] || [];
  const tag = roleTag(person);
  let home = list.find((h) => !h.taken && h.tag === tag) || list.find((h) => !h.taken && !h.tag)
    || list.find((h) => !h.taken && (h.tag === 'floor' || h.tag === 'front')) || list.find((h) => !h.taken);
  if (!home) {
    // More people than desks: a standing spot in the zone
    const c = zoneCenter(zone);
    const [cx, cz] = nearestFree(...toCell(c.x + rand(-3, 3), c.z + rand(-2, 2)));
    home = { ...cellCenter(cx, cz), face: Math.PI, seat: false, taken: null };
    list.push(home); homes[zone] = list;
  }
  home.taken = person.id;
  return home;
}

let CONFIG_COUNTS = {};
const core2Tables = [];
const fleetCars = [];

function build(staff) {
  const perZone = {};
  staff.forEach((s) => { perZone[s.zone] = (perZone[s.zone] || 0) + 1; });
  buildFloor();
  for (const [key, room] of Object.entries(ROOMS)) {
    buildWalls(key, room);
    const n = perZone[key] || 0;
    if (room.kind === 'office') buildOffice(key, room, n);
    else if (room.kind === 'pantry') buildPantry(room);
    else if (room.kind === 'meeting') buildMeeting(room);
    else if (room.kind === 'gm') buildGm(room, Math.max(1, n));
    else if (room.kind === 'core1') buildCore1(room, n);
    else if (room.kind === 'core2') buildCore2(room, n);
    else if (room.kind === 'log1') buildLog1(room, n);
    else if (room.kind === 'log2') buildLog2(room, n);
    const [x0, z0, x1] = room.r;
    roomSign(key, room, (x0 + x1) / 2, z0 + 0.9);
  }
  buildLounge();
  for (const s of staff) {
    const person = new Person(s);
    person.home = takeHome(s.zone, person);
    people.set(s.id, person);
  }
}

function placeEveryone() {
  for (const p of people.values()) {
    if (p.npc || !shouldBePresent(p)) continue;
    p.show(p.home);
    p.sitOrStand();
    p.activity = p.seated ? 'Working at the desk' : 'At their post';
  }
  updateCounts();
}

/* Main loop */
const clock = new THREE.Clock();
let lastZoomed = null;
function frame() {
  const dt = Math.min(clock.getDelta(), 0.1);
  const now = performance.now();
  if (flight) {
    flight.t = Math.min(1, flight.t + dt * 1.2);
    const e = 1 - Math.pow(1 - flight.t, 3);
    controls.target.lerpVectors(flight.fromT, flight.toT, e);
    camera.position.lerpVectors(flight.fromC, flight.toC, e);
    if (flight.t >= 1) flight = null;
  } else if (following && following.visible) {
    const delta = new THREE.Vector3(following.pos.x - controls.target.x, 0, following.pos.z - controls.target.z).multiplyScalar(Math.min(1, dt * 3));
    controls.target.add(delta); camera.position.add(delta);
  }
  controls.update();
  for (const p of people.values()) {
    p.update(dt, now);
    if (!p.job && !p.npc && p.visible) void idleTick(p);
  }
  const zoomed = camera.position.distanceTo(controls.target) < 40;
  if (zoomed !== lastZoomed) {
    lastZoomed = zoomed;
    root.classList.toggle('is-zoomed', zoomed);
    for (const s of signs) s.nameEl.textContent = zoomed ? s.full : s.short;
  }
  renderer.render(scene, camera);
  labels.render(scene, camera);
  if (selected && Math.floor(now / 500) !== Math.floor((now - dt * 1000) / 500)) renderCard();
  if (Math.floor(now / 1000) !== Math.floor((now - dt * 1000) / 1000)) updateCounts(); // people walk in and out
  frameId = requestAnimationFrame(frame);
}

async function start() {
  try {
    try { const saved = localStorage.getItem('lo-demo'); if (saved !== null) demoOn = saved === '1'; } catch { /* private mode */ }
    const data = await fetchFeed('');
    if(scope.signal.aborted)return;
    cursor = data.cursor;
    CONFIG_COUNTS = data.counts || {};
    build(data.staff || []);
    resize();
    showWholeFloor(false);
    applyDaylight();
    scope.repeat(applyDaylight, 60000);
    daylight.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
    placeEveryone();
    (data.recent || []).forEach((event) => {
      const person = event.employee ? people.get(event.employee) : null;
      log('live', person || { name: event.name }, event.text, event.zone, event.at);
    });
    root.querySelector('[data-lo-loading]').hidden = true;
    setDemo(demoOn);
    applyViewing(data.viewing || {});
    setConnection(true);
    started = true;
    frame();
    pollTimer = scope.later(poll, 3000);
  } catch (error) {
    if(scope.signal.aborted)return;
    if (error.session) return endSession();
    console.error(error);
    showLoadingError('The Live Office could not start: ' + error.message);
  }
}
function showLoadingError(text) {
  const loading = root.querySelector('[data-lo-loading]');
  loading.classList.add('is-error');
  loading.querySelector('[data-lo-loading-text]').textContent = text;
}

if (!window.WebGLRenderingContext) {
  showLoadingError('This browser cannot show 3D graphics (WebGL is off). The activity list still works on the GM dashboard.');
} else {
  void start();
}

return () => {
    scope.dispose();
    cancelAnimationFrame(frameId);
    observer.disconnect();
    daylight.disconnect();
    controls.dispose();
    scene.traverse(object=>{
        object.geometry?.dispose();
        const materials=Array.isArray(object.material)?object.material:[object.material];
        for (const material of materials) {
            material?.map?.dispose();
            material?.dispose();
        }
    });
    renderer.dispose();
    renderer.domElement.remove();
    labels.domElement.remove();
    storyMenu.replaceChildren();
    zoneBar.querySelectorAll('button').forEach(button=>button.remove());
};
}
