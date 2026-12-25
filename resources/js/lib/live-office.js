import { t, tc } from './i18n';
import { screenScope } from './screen-scope';
/**
 * Live Office: the whole hotel and restaurant in 3D (/shared/executive/live-office).
 *
 * Every employee is a person on the floor. Real work comes from the audit trail through the feed
 * (app/Shared/Executive/LiveOffice.php) and is marked LIVE. Demo mode plays sample workflows of every department so
 * the floor is busy even with little real activity; those scenes are marked DEMO. A real event always interrupts a
 * demo scene.
 * VIEWING: the feed also says which page each person has open. After 12 seconds on another department's
 * page they walk to that room and read; LIVE beats it, it beats DEMO, and it never goes in the activity list.
 *
 * This file is what people do. How the place looks is in live-office/ (see docs/live-office.md):
 *  1. Set-up: names, time in Manila, the building
 *  2. Asides: hotel rooms, tables, cars and stock from the database
 *  3. People: walking, sitting and the action primitives (walkTo, act, say)
 *  4. Jobs: who is busy with what (idle < demo < live)
 *  5. Idle life: coffee, chats, stretching, GM walk-arounds
 *  6. Demo workflows of each department, and the stories
 *  7. Live events from the feed, and viewing (which page people have open)
 *  8. Camera, picking, panel and the main loop
 */
import * as THREE from 'three';
import { createBuilding } from './live-office/building';
import { clothOf, outfitFor, Props } from './live-office/crew';
import { Crowd } from './live-office/crowd';
import { createDaylight } from './live-office/daylight';
import { ENTRANCE, ROOMS, STREET } from './live-office/floor-plan';
import { createHalos } from './live-office/halos';
import { createStage } from './live-office/stage';
import { createTraffic } from './live-office/traffic';

export function mountOffice(CONFIG) {
 const scope = screenScope();
 const root = document.getElementById('lo-root');
 let frameId;
const ZONES = CONFIG.zones; // key => [label, tag, color]
const REDUCED_MOTION = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const rand = (a, b) => a + Math.random() * (b - a);
const pickOne = (list) => list[Math.floor(Math.random() * list.length)];
const sleep = (ms) => new Promise((resolve) => scope.later(resolve, ms));
const shuffle = (list) => list.map((v) => [Math.random(), v]).sort((a, b) => a[0] - b[0]).map((p) => p[1]);
const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

/* =====================================================================
 * 1. Set-up
 * ===================================================================== */
/** Short room names for the zoomed-out floor and the activity rows; the full name shows when zoomed in. */
const SHORT = { core1: t('Front office'), core2: t('Restaurant'), hr1: t('Recruitment'), hr2: t('Training'), hr3: t('Time & leave'), hr4: t('Payroll'), fin: t('Finance'), log1: t('Warehouse'), log2: t('Fleet'), adm: t('Admin'), gm: t('Office'), pantry: t('Pantry'), meeting: t('Meeting room') };
const zoneName = (key) => (key === 'gm' ? t('General Manager') : ZONES[key] ? ZONES[key][0].split(' · ').pop() : SHORT[key] || key);
const zoneShort = (key) => SHORT[key] || zoneName(key);
/** "Ana Attendant (Demo)" => "AA" */
function initials(name) {
  const words = String(name || '?').replace(/\(.*?\)/g, ' ').trim().split(/\s+/).filter(Boolean);
  if (!words.length) return '?';
  return ((words[0][0] || '') + (words.length > 1 ? words[words.length - 1][0] : '')).toUpperCase();
}

/** Month, day and hour (with minutes as a fraction) in Manila. */
function manilaNow() {
  const parts = new Intl.DateTimeFormat('en-US', { month: 'numeric', day: 'numeric', hour: 'numeric', minute: 'numeric', hourCycle: 'h23', timeZone: 'Asia/Manila' }).formatToParts(new Date());
  const number = (type) => Number(parts.find((part) => part.type === type).value);
  return { month: number('month'), day: number('day'), hour: number('hour') + number('minute') / 60 };
}
const manilaHour = () => Math.floor(manilaNow().hour);
function isChristmas() {
  const { month, day } = manilaNow();
  return month >= 11 || (month === 1 && day <= 6);
}

// Filled by start(), once the staff list is here
let building, stage, day, crowd, props, traffic, ring;
let zoneSpots = {}; // zone => { name: [{x, z, face, seat}] }
let homes = {}; // zone => [{x, z, face, seat, tag, taken}]
let SPOTS = {}; // spots of no department: kiosk, cooler, exit
let core2Tables = [];
const { toCell, cellCenter, isFree, nearestFree, findPath } = {
  toCell: (...a) => building.plan.toCell(...a),
  cellCenter: (...a) => building.plan.cellCenter(...a),
  isFree: (...a) => building.plan.isFree(...a),
  nearestFree: (...a) => building.plan.nearestFree(...a),
  findPath: (...a) => building.plan.findPath(...a),
};
/** Where people come from and go to: the far side of the crossing. */
const outside = () => ({ x: ENTRANCE.x + rand(-1.4, 1.4), z: ENTRANCE.z + rand(-0.4, 0.6) });

/* =====================================================================
 * 2. Asides: what the database says about rooms, tables, cars and stock (feed: floor)
 * ===================================================================== */
const asides = createAsides();
function createAsides() {
  let floor = {};
  const things = []; // { box, at, text() } that tell what they are when pointed at
  const roomState = { stay: () => t('Occupied'), empty: () => t('Ready'), dirty: () => t('To be cleaned'), closed: () => t('Out of order') };
  const carState = { ready: () => t('Available'), trip: () => t('On a trip'), repair: () => t('Under maintenance') };
  const notes = {}; // zone => text under the room sign
  const count = (list, state) => list.filter((item) => item.state === state).length;

  function update(next) {
    if (!next) return;
    floor = next;
    const { rooms = [], tables = [], vehicles = [], stock = null } = floor;
    const stateOf = new Map(rooms.map((room) => [room.no, room.state]));
    building.windows.show((room) => stateOf.get(room.no) ?? 'empty');
    notes.wing = rooms.length ? t(':count of :total rooms occupied', { count: count(rooms, 'stay'), total: rooms.length }) + (count(rooms, 'dirty') ? ' · ' + tc(':count to clean|:count to clean', count(rooms, 'dirty')) : '') : '';
    notes.core2 = tables.length ? t(':count of :total tables taken', { count: count(tables, 'busy'), total: tables.length }) : '';
    notes.log2 = vehicles.length ? t(':count of :total vehicles here', { count: vehicles.length - count(vehicles, 'trip'), total: vehicles.length }) : '';
    notes.log1 = stock ? (stock.low ? tc(':count item is low on stock|:count items are low on stock', stock.low) : t('All items in stock')) : '';
    // Shelves get emptier with every item that runs low
    if (stock && stock.items) building.fillShelves(1 - Math.min(0.75, (stock.low / stock.items) * 0.9));
    traffic?.cars.forEach((car, i) => {
      const own = vehicles[i];
      if (!own || car.busy) return;
      car.own = own;
      traffic.show(car, own.state !== 'trip');
    });
    seatGuests(tables);
    showNotes();
  }

  /** A table with an open order has guests at it, whether demo scenes play or not. */
  function seatGuests(tables) {
    for (const table of core2Tables) {
      const own = tables.find((item) => item.name === table.name);
      if (own?.state === 'busy' && !table.busy) {
        table.busy = true;
        table.guests = table.seats.slice(0, table.places > 3 ? 3 : 2).map((seat) => {
          const guest = makeNpc(t('Guest'), '#8a8a8a');
          guest.real = true;
          guest.job = { priority: 3, label: 'table' };
          guest.activity = t('Eating at table :name', { name: table.name });
          if (started) void goTo(guest, seat).catch(() => {});
          else { guest.show(seat); guest.place = seat; guest.seated = true; }
          return guest;
        });
      } else if (table.guests && own?.state !== 'busy') {
        table.guests.forEach((guest) => void npcLeave(guest));
        table.guests = null;
        table.busy = false;
      }
    }
  }

  /** The things of the building people can point at. Called once, when it stands. */
  function collect() {
    const box = (x0, y0, z0, x1, y1, z1) => new THREE.Box3(new THREE.Vector3(x0, y0, z0), new THREE.Vector3(x1, y1, z1));
    const { list, z, step } = building.windows;
    for (const bay of list) {
      if (!bay.room) continue;
      things.push({
        box: box(bay.x - step / 2, bay.y, z - 0.3, bay.x + step / 2, bay.y + 2.4, z + 1.1),
        at: [bay.x, bay.y + 2.5, z + 1.1],
        text: () => {
          const room = (floor.rooms || []).find((own) => own.no === bay.room.no) || bay.room;
          return t('Room :no', { no: room.no }) + ' · ' + (room.type ? room.type + ' · ' : '') + (roomState[room.state] || roomState.empty)();
        },
      });
    }
    building.tables.forEach((table) => {
      if (!table.name) return;
      things.push({
        box: box(table.x - 0.75, 0, table.z - 0.75, table.x + 0.75, 1, table.z + 0.75),
        at: [table.x, 1.35, table.z],
        text: () => {
          const own = (floor.tables || []).find((item) => item.name === table.name);
          return t('Table :name', { name: table.name }) + ' · ' + (own?.state === 'busy' ? t('Taken') : t('Free')) + ' · ' + tc(':count seat|:count seats', table.places);
        },
      });
    });
    traffic.cars.forEach((car) => {
      things.push({
        get box() { const { x, z: cz } = car.mesh.position; return car.mesh.visible && car.own ? box(x - 1, 0, cz - 2.3, x + 1, 1.9, cz + 2.3) : null; },
        get at() { return [car.mesh.position.x, 2.2, car.mesh.position.z]; },
        text: () => car.own.name + ' · ' + (carState[car.own.state] || carState.ready)(),
      });
    });
  }

  const hit = new THREE.Vector3();
  /** What the line of sight meets first, or null. */
  function at(ray) {
    let best = null;
    for (const thing of things) {
      const { box } = thing;
      if (!box || !ray.intersectBox(box, hit)) continue;
      const away = hit.distanceTo(ray.origin);
      if (!best || away < best.away) best = { thing, away };
    }
    return best;
  }
  return { update, collect, at, notes, get floor() { return floor; } };
}

/* =====================================================================
 * 3. People
 * ===================================================================== */
const people = new Map(); // id => Person
let nextNpc = 1;

class Cancelled extends Error {}

/** anim of a scene => [recorded movement when standing, for the upper body when sitting]. */
const MOVES = {
  type: ['work', null], talk: ['talk', 'chat'], laugh: ['laugh', 'laugh'], cook: ['work', null], clean: ['reach', null], stamp: ['note', null],
  handover: ['give', 'chat'], pin: ['reach', null], present: ['present', 'chat'], scan: ['reach', null], read: ['read', 'read'], file: ['reach', null],
  print: ['work', null], serve: ['give', null], inspect: ['look', null], wave: ['wave', 'chat'], drink: ['drink', 'drink'], stretch: ['stretch', 'stretch'], cheer: ['clap', 'clap'],
  phone: ['phone', 'phone'],
};
const REST = ['idle', 'sway', 'look'];
const HELD = new Set(['folder', 'box', 'tray', 'paper', 'tablet']); // carried in front, with both hands

class Person {
  constructor(data) {
    Object.assign(this, data); // id, name, role, zone, department, status, manager, female, npc, user
    this.color = data.color || (ZONES[data.zone] ? ZONES[data.zone][2] : '#64748b');
    this.pos = new THREE.Vector3();
    this.heading = 0; // where the body points now
    this.face = 0; // where it wants to point
    this.pace = 0; // metres a second
    this.aside = 0; // step to the right for somebody who comes the other way
    this.seen = 0; // 0..1: people fade in and out at doors
    this.rest = pickOne(REST);
    this.anim = 'idle';
    this.path = null;
    this.op = null; // { kind, resolve, reject, until }
    this.job = null; // { priority, label }
    this.activity = t('At work');
    this.visible = false;
    this.home = null;
    this.place = null; // the spot this person stands or sits at, or is on the way to
    this.away = false;
    this.seated = false;
    this.item = null;
    this.liveCount = 0;
    this.nextIdle = performance.now() + rand(1500, 9000);
    this.figure = null;
    // Name tag and speech bubble
    const el = document.createElement('div');
    el.className = 'lo-tag';
    el.innerHTML = '<div class="lo-bubble" hidden></div><div class="lo-name"></div>';
    el.querySelector('.lo-name').textContent = this.npc ? this.name : this.name.split(' ')[0];
    this.tagEl = el;
    this.bubbleEl = el.querySelector('.lo-bubble');
    this.label = stage.labels.create(el, (point) => point.set(this.drawnX, this.seated ? 1.45 : 1.98, this.drawnZ), { inside: true });
    this.drawnX = this.drawnZ = 0;
    void this.dress();
  }

  async dress() {
    const figure = await crowd.add(outfitFor(this), clothOf(this.color));
    if (!figure) return;
    if (this.gone || scope.signal.aborted) { figure.remove(); return; }
    this.figure = figure;
    this.wear = /chef|cook|kitchen|baker/i.test(this.role || '') && !this.npc ? 'hat' : null;
  }

  setItem(kind) { this.item = kind || null; }

  show(at) {
    if (at) { this.pos.set(at.x, 0, at.z); if (at.face !== undefined) this.heading = this.face = at.face; }
    this.visible = true;
  }
  hide() {
    this.visible = false;
    this.place = null;
    this.say(null);
  }
  /** For good: guests who went home. */
  remove() {
    this.hide();
    this.gone = true;
    this.figure?.remove();
    this.figure = null;
    stage.labels.hide(this.label);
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
    this.anim = 'walk';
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
    this.face = this.home.face;
    this.place = this.home;
    this.seated = !!this.home.seat;
    this.anim = this.seated ? 'type' : 'idle';
  }

  async goHome() {
    if (!this.home || !this.visible) return;
    this.place = this.home;
    await this.walkTo(this.home, this.home.face);
    this.sitOrStand();
    this.activity = this.seated ? t('Working at the desk') : t('At their post');
  }

  say(text, live) {
    const el = this.bubbleEl;
    if (!text) { el.hidden = true; this.tagEl.classList.remove('is-talking'); return; }
    el.hidden = false;
    el.className = 'lo-bubble' + (live === true ? ' is-live' : live === 'fun' ? ' is-fun' : live === 'view' ? ' is-view' : '');
    el.innerHTML = (live === true ? '<b>' + t('LIVE') + '</b> ' : live === 'view' ? '<b>' + t('VIEWING') + '</b> ' : '') + esc(text);
    this.tagEl.classList.add('is-talking');
    stage.labels.changed(this.label);
  }

  /** One step along the path. Returns how far the person went. */
  walk(seconds) {
    const { path, pos } = this;
    // Corners are taken in a curve: the next one counts as soon as this one is near
    while (path.length > 1 && Math.hypot(path[0].x - pos.x, path[0].z - pos.z) < 0.35) path.shift();
    const [target] = path;
    const dx = target.x - pos.x, dz = target.z - pos.z;
    const left = Math.hypot(dx, dz);
    const way = left > 0.02 ? Math.atan2(dx, dz) : this.heading;
    this.heading = turnToward(this.heading, way, seconds * 7 * speed);
    const ahead = Math.max(0.1, Math.cos(way - this.heading) * 1.15); // turn first, then walk
    const top = (this.npc ? 1.45 : 1.8) * speed;
    const wanted = Math.min(top, path.length > 1 ? top : Math.max(0.4 * speed, left * 3)) * Math.min(1, ahead);
    this.pace += Math.max(-9 * seconds * speed, Math.min(4.5 * seconds * speed, wanted - this.pace));
    const step = Math.min(left, this.pace * seconds);
    if (left > 0.02) { pos.x += (dx / left) * step; pos.z += (dz / left) * step; }
    if (path.length === 1 && left - step < 0.03) {
      pos.x = target.x; pos.z = target.z;
      this.path = null;
      this.pace = 0;
      this.face = this.faceAfter ?? this.heading;
      this.anim = 'idle';
      if (this.op && this.op.kind === 'walk') this._finish();
    }
    return step;
  }

  update(dt, now) {
    this.seen = Math.max(0, Math.min(1, this.seen + (this.visible ? dt : -dt) * 2.4));
    const { figure } = this;
    let walked = 0;
    if (this.visible) {
      if (this.path && this.path.length) walked = this.walk(dt);
      else this.heading = turnToward(this.heading, this.face, dt * 6);
      if (this.op && this.op.kind === 'act' && now >= this.op.until) this._finish();
      if (!this.path) this.stepAside(0, dt);
    }
    this.drawnX = this.pos.x - Math.cos(this.heading) * this.aside;
    this.drawnZ = this.pos.z + Math.sin(this.heading) * this.aside;
    if (!figure) return;
    figure.visible = this.seen > 0.01;
    if (!figure.visible) return;
    figure.x = this.drawnX;
    figure.z = this.drawnZ;
    figure.heading = this.heading;
    figure.seen = this.seen;
    this.pose(figure, walked > 0);
    figure.advance(dt * Math.min(2, speed), walked);
    // What they hold; a mop only while they clean
    if (this.wear) props.give(this.wear, figure);
    const thing = this.anim === 'clean' ? 'mop' : this.anim === 'phone' ? 'phone' : this.item;
    if (thing && this.seen > 0.5) props.give(thing, figure);
  }

  stepAside(wanted, dt) { this.aside += (wanted - this.aside) * Math.min(1, dt * 4); }

  /** Picks the recorded movement for what the person is doing. */
  pose(figure, walking) {
    const holds = HELD.has(this.item);
    figure.carry = holds ? 'read' : null;
    figure.typing = this.anim === 'type' && this.seated ? figure.typing || 0.01 : 0;
    if (walking || (this.path && this.path.length)) { figure.play('walk', 'walk', { fade: 0.22 }); return; }
    const [stand, sit] = MOVES[this.anim] || [];
    if (this.anim === 'handover' || this.anim === 'serve') figure.carry = null;
    if (this.seated) {
      const legs = this.place && ['lounge', 'visitor'].includes(this.place.name) ? 'sit' : 'desk';
      figure.play(legs, sit || (this.anim === 'type' || legs === 'sit' ? legs : this.rest === 'look' ? 'think' : legs), { fade: 0.5 });
      return;
    }
    const move = stand || this.rest;
    figure.play(move, move, { fade: 0.3 });
  }
}

function turnToward(current, target, amount) {
  let diff = ((target - current + Math.PI) % (Math.PI * 2) + Math.PI * 2) % (Math.PI * 2) - Math.PI;
  return current + Math.max(-amount, Math.min(amount, diff));
}

/** People who would walk into each other both step to the right. */
function keepApart(dt) {
  const walkers = [...people.values()].filter((p) => p.visible && p.path);
  for (const a of walkers) {
    let wanted = 0;
    const [sin, cos] = [Math.sin(a.heading), Math.cos(a.heading)];
    for (const b of people.values()) {
      if (a === b || !b.visible || b.seated) continue;
      const dx = b.pos.x - a.pos.x, dz = b.pos.z - a.pos.z;
      const ahead = dx * sin + dz * cos;
      const side = Math.abs(dx * cos - dz * sin);
      if (ahead > 0 && ahead < 1.8 && side < 0.55) wanted = 0.34;
    }
    a.stepAside(wanted, dt);
  }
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
  if (index !== undefined) return list[index % list.length];
  const taken = new Set([...people.values()].map((p) => p.place));
  return pickOne(list.filter((one) => !taken.has(one))) || pickOne(list);
}
/** A point just in front of a person, facing them. */
function meetPoint(person) {
  const face = person.face;
  const x = person.pos.x + Math.sin(face) * (person.seated ? 1.35 : 0.95);
  const z = person.pos.z + Math.cos(face) * (person.seated ? 1.35 : 0.95);
  return { x, z, face: face + Math.PI };
}
async function goTo(person, where) {
  if (!where) return;
  person.place = where;
  await person.walkTo(inLine(person, where), where.face);
  if (where.seat) person.seated = true;
}
/** The spot itself, or a place behind the people who are already there. */
function inLine(person, where) {
  if (where.seat || where.x === undefined) return where;
  const [sin, cos] = [Math.sin(where.face ?? 0), Math.cos(where.face ?? 0)];
  for (let n = 0; n < 4; n++) {
    const at = { x: where.x - sin * n * 0.8, z: where.z - cos * n * 0.8, face: where.face };
    const stands = (p) => p !== person && p.visible && !p.path && Math.hypot(p.pos.x - at.x, p.pos.z - at.z) < 0.5;
    if (![...people.values()].some(stands)) return at;
  }
  return where;
}
/** a walks to b, both talk, the item moves from a to b. */
async function handOff(a, b, item, line, reply, live) {
  a.setItem(item);
  await goTo(a, meetPoint(b));
  if (!b.seated) b.face = Math.atan2(a.pos.x - b.pos.x, a.pos.z - b.pos.z);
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
  npc.show({ ...outside(), face: Math.PI });
  return npc;
}
async function npcLeave(npc) {
  npc.job = { priority: 3, label: 'leave' };
  npc.say(null);
  npc.seated = false;
  if (npc.visible) try { await npc.walkTo(outside()); } catch { /* cancelled */ }
  npc.hide();
  await sleep(600); // fade out first
  npc.remove();
  people.delete(npc.id);
  if (selected === npc) selectPerson(null);
}

/* =====================================================================
 * 5. Idle life
 * ===================================================================== */
const FUN_LINES = ['Kape muna ☕', 'Haha 😂', 'Lunch tayo mamaya?', 'Grabe, ang daming guests today!', 'Nice work kanina 👏', 'Salamat!', 'Weekend plans?', 'Ang sarap ng adobo ni Chef 😋', 'Game ka mamaya?', 'Push lang! 💪', 'Ayos!', 'Good morning! 🌞'];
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
      person.activity = t('On break');
      await goTo(person, spot('pantry', 'table'));
      person.setItem('cup');
      await person.act('drink', 25);
    });
    return;
  }
  const lunch = manilaHour() === 12;
  const roll = Math.random();
  person.rest = pickOne(REST);
  if (person.zone === 'gm' && roll < 0.35) return gmWalkAround(person);
  if (roll < (lunch ? 0.3 : 0.1)) {
    await run([person], PRIORITY.idle, 'coffee', async () => {
      person.activity = lunch ? t('Lunch break') : t('Coffee break');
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
      person.activity = friend.activity = t('Chatting');
      // By the water, the tree or in the hall, wherever nobody talks yet
      const mid = SPOTS.cooler.find((at) => ![...people.values()].some((p) => p.place === at)) || pickOne(SPOTS.cooler);
      person.place = friend.place = mid;
      const a = { x: mid.x - 0.48, z: mid.z }, b = { x: mid.x + 0.48, z: mid.z };
      await Promise.all([person.walkTo(a, Math.PI / 2 - 0.2), friend.walkTo(b, -Math.PI / 2 + 0.2)]);
      for (let i = 0; i < 3; i++) {
        const [talker, listener] = i % 2 ? [friend, person] : [person, friend];
        listener.say(null); listener.anim = 'idle';
        await talker.act(i === 2 ? 'laugh' : 'talk', 2.2, pickOne(FUN_LINES), 'fun');
      }
      person.say(null); friend.say(null);
    });
  } else if (roll < 0.25) {
    await run([person], PRIORITY.idle, 'phone', async () => {
      person.activity = t('On the phone');
      await person.act('phone', rand(4, 8));
    });
  } else if (roll < 0.29) {
    await run([person], PRIORITY.idle, 'stretch', async () => {
      person.seated = false;
      await person.act('stretch', 2.5, Math.random() < 0.4 ? 'Unat muna 🙆' : null, 'fun');
    });
  }
}

async function gmWalkAround(gm) {
  const zones = shuffle(Object.keys(ZONES).filter((z) => z !== 'gm')).slice(0, 2);
  await run([gm], PRIORITY.idle, 'walkaround', async () => {
    gm.activity = t('Walking around the floor');
    for (const zone of zones) {
      const staff = presentIn(zone, PRIORITY.idle).find((p) => !p.job);
      if (!staff) continue;
      await goTo(gm, meetPoint(staff));
      if (!staff.seated) staff.face = Math.atan2(gm.pos.x - staff.pos.x, gm.pos.z - staff.pos.z);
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
      log('demo', clerk, t('Checks in a walk-in guest at the front desk'), 'core1');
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
      log('demo', hk, t('Cleans a room and marks it ready (Housekeeping board)'), 'core1');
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
        log('demo', waiter, t('Takes a table order and sends it to the kitchen (POS → kitchen ticket)'), 'core2');
        await goTo(waiter, table.side);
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
        await goTo(waiter, table.side);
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
      log('demo', coord, t('Meets a client to book a banquet (Banquets & events)'), 'core2');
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
      log('demo', recruiter, t('Posts a job opening, then interviews an applicant (Recruitment → Applicants)'), 'hr1');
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
      log('demo', trainer, t('Runs a training session in the meeting room (Training → Sessions)'), 'hr2');
      await Promise.all([goTo(trainer, spot('meeting', 'whiteboard')), ...attendees.map((a, i) => goTo(a, spot('meeting', 'table', 4 + i)))]);
      attendees.forEach((a) => { a.seated = true; a.anim = 'idle'; a.activity = t('In training'); });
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
      log('demo', employee, t('Files a leave request; HR3 checks the balance and approves it (Leave)'), 'hr3');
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
      log('demo', person, t('Scans in at the attendance kiosk (Time & attendance)'), 'hr3');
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
      log('demo', hr4, t('Computes payroll, gets approval, then creates the Finance voucher for release (Payroll periods)'), 'hr4');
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
      log('demo', fin, t('Prepares a supplier voucher and gets it approved (Payables)'), 'fin');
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
      log('demo', chef, t('Kitchen asks for stock → purchase request → Finance budget check → goods received'), 'log1');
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
    const car = traffic.cars.find((c) => !c.busy && !c.away && c.own?.state !== 'repair');
    const requester = pickAnyStaff(['log2', 'gm']);
    if (!officer || !driver || !car || !requester) return false;
    car.busy = true;
    try {
      return await run(officer === driver ? [officer, requester] : [officer, driver, requester], D, 'trip', async () => {
        log('demo', requester, t('Requests a vehicle; Fleet approves and dispatches a driver (Trips)'), 'log2');
        await handOff(requester, officer, 'folder', 'Need a van for the market run', 'Trip approved ✔');
        officer.setItem(null); officer.say(null);
        requester.goHome().catch(() => {});
        await goTo(driver, spot('log2', 'keys'));
        await driver.act('scan', 1, 'Got the keys 🔑');
        const door = { x: car.home.x - 1.3, z: car.home.z - 0.4, face: Math.PI / 2 };
        await goTo(driver, door);
        driver.hide();
        await sleep(500);
        await traffic.leave(car);
        await sleep(rand(6000, 10000) / speed);
        await traffic.comeHome(car);
        guard('trip', driver);
        driver.show(door);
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
      log('demo', admin, t('Logs a visitor and gives a badge (Visitors)'), 'adm');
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
      log('demo', admin, t('Files a signed contract in the records cabinet (Documents & Records)'), admin.zone);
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
      log('demo', manager, t('Probation review with an employee (Performance)'), 'hr1');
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
      log('demo', person, t('Prints a report (PDF / Excel export)'), person.zone);
      await goTo(person, spot(person.zone, 'printer'));
      await person.act('print', 2, 'Printing report…');
      person.setItem('paper');
      await person.act('hold', 0.6);
    });
  },
};
function npcLeaveSilently(npc) { if (people.has(npc.id)) void npcLeave(npc); }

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
  if (info.zone) { atWhole = false; stage.fly(roomView(info.zone)); }
  if (cast.some((p) => !p)) {
    setCaptionNote(t('No one is free in :place right now, so this step is skipped.', { place: zoneShort(info.zone) }));
    await sleep(3200 / speed);
    return false;
  }
  log('story', lead, info.text, info.zone);
  following = lead;
  const ok = await run(cast, S, 'story', scene);
  if (!ok) { setCaptionNote(t('Someone in this step is busy with a live action, so it is skipped.')); await sleep(2500 / speed); }
  if (!storyRunning || storyRunning.token !== token) throw new StoryStopped();
  await sleep(900 / speed);
  return ok;
}

/** The tour: one look into every part of the hotel, without waiting for anybody. */
const TOUR = [
  { zone: 'core1', title: t('Lobby and front desk'), text: t('Guests check in and out here. Housekeeping starts from the linen cart by the doors.') },
  { zone: 'wing', title: t('Hotel rooms'), text: t('Every window is a real room. Light means a guest stays in it; bed sheets on the balcony mean it waits for cleaning.') },
  { zone: 'core2', title: t('Restaurant and kitchen'), text: t('Orders go from the table to the kitchen and back. Point at a table to see if it is taken.') },
  { zone: 'log1', title: t('Warehouse'), text: t('Deliveries come in through the dock. The shelves get emptier when items run low on stock.') },
  { zone: 'log2', title: t('Garage'), text: t('The hotel’s vehicles. A car that is on a trip leaves its place empty.') },
  { zone: 'hr3', title: t('HR offices'), text: t('Recruitment, training, time and leave, and payroll work side by side at the back.') },
  { zone: 'fin', title: t('Finance'), text: t('Sales, payroll and supplier payments all end up in the ledger here.') },
  { zone: 'gm', title: t('General Manager'), text: t('Approvals come to this desk, and the day ends with a report.') },
];
const STORIES = [
  {
    id: 'tour',
    steps: TOUR.length,
    zones: 0,
    title: t('Tour of the hotel'),
    summary: t('A look into every part of the building'),
    async play(story) {
      const token = storyToken;
      for (const [index, stop] of TOUR.entries()) {
        showCaption(story, index, stop);
        atWhole = false;
        stage.fly(roomView(stop.zone), 2.4);
        stage.drift(0.022);
        await sleep(7600 / Math.min(speed, 2));
        if (!storyRunning || storyRunning.token !== token) throw new StoryStopped();
      }
    },
  },
  {
    id: 'stay',
    steps: 6,
    zones: 4,
    title: t('A guest’s stay'),
    summary: t('Check-in, housekeeping, dinner, check-out, night audit, GM report'),
    async play(story) {
      const guest = makeNpc('Guest (story)', '#0ea5e9');
      try {
        const clerk = storyPick('core1', /front|recept|desk|clerk|agent|officer|supervisor/i);
        await chapter(story, 0, { zone: 'core1', title: t('Check-in'), module: 'CORE1 › Front desk › Check-in', text: t('The front desk checks the guest in and gives the room key.') }, [clerk, guest], async () => {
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
        await chapter(story, 1, { zone: 'core1', title: t('Housekeeping'), module: 'CORE1 › Housekeeping board', text: t('Housekeeping gets the room task, cleans and marks the room clean.') }, [hk], async () => {
          await hk.act('type', 1.5, 'Task: turndown, room 214');
          await goTo(hk, spot('core1', 'rooms'));
          await hk.act('clean', 4, 'Cleaning room 214');
          await hk.act('type', 1.5, 'Room 214 → Clean ✔');
        });
        const showGuest = () => { if (!guest.visible) { const door = spot('core1', 'rooms', 0); guest.show({ x: door.x, z: door.z }); } };
        showGuest();
        const waiter = storyPick('core2', /waiter|server|crew|staff|captain|host|reservation/i);
        const chef = storyPick('core2', /chef|cook|kitchen/i);
        await chapter(story, 2, { zone: 'core2', title: t('Dinner charged to the room'), module: 'CORE2 › POS › Charge to room', text: t('The guest eats at the restaurant; the bill goes on the room folio, not cash.') }, [waiter, chef !== waiter ? chef : null, guest], async () => {
          const table = shuffle(core2Tables.filter((t) => !t.busy))[0] || core2Tables[0];
          table.busy = true;
          try {
            await goTo(guest, table.seats[0]);
            guest.seated = true;
            await goTo(waiter, table.side);
            await guest.act('talk', 2, 'Kare-kare, please. Charge it to 214');
            guest.say(null);
            await waiter.act('type', 2, 'POS order → kitchen ticket');
            await goTo(chef, spot('core2', 'stove'));
            await chef.act('cook', 3.5, 'Cooking kare-kare 🔥');
            chef.say(null);
            waiter.setItem('tray');
            await goTo(waiter, table.side);
            await waiter.act('serve', 1.5, 'Enjoy! Posted to room 214 ✔');
            waiter.setItem(null);
            await guest.act('laugh', 1.5, 'Ang sarap! 😋', 'fun');
          } finally { table.busy = false; guest.seated = false; }
        });
        showGuest();
        const clerk2 = storyPick('core1', /front|recept|desk|clerk|agent|officer|supervisor/i);
        await chapter(story, 3, { zone: 'core1', title: t('Check-out'), module: 'CORE1 › Folio › Check-out', text: t('At check-out the folio shows room nights plus the dinner; the guest pays once.') }, [clerk2, guest], async () => {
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
        await chapter(story, 4, { zone: 'fin', title: t('Night audit to Finance'), module: 'FIN › General ledger › Revenue', text: t('The day’s room and restaurant sales are posted to the ledger by Finance.') }, [audit, fin], async () => {
          await handOff(audit, fin, 'folder', 'Night audit: rooms + F&B sales', 'Posting to the ledger');
          audit.goHome().catch(() => {});
          await fin.act('type', 3, 'Journal entry: revenue posted ✔');
          fin.setItem(null);
        });
        const fin2 = storyPick('fin', /accountant|financial|finance|analyst|manager/i);
        const gm = storyPick('gm');
        await chapter(story, 5, { zone: 'gm', title: t('GM daily report'), module: 'Executive › GM dashboard', text: t('The GM sees occupancy and revenue for the day on the dashboard.') }, [fin2, gm], async () => {
          await handOff(fin2, gm, 'paper', 'Daily revenue report po', 'Occupancy is up, good work!');
          await gm.act('type', 2, 'GM dashboard updated ✔');
          gm.setItem(null);
        });
      } finally { npcLeaveSilently(guest); }
    },
  },
  {
    id: 'supply',
    steps: 5,
    zones: 4,
    title: t('Empty shelf to paid supplier'),
    summary: t('Kitchen request, purchase, budget, delivery, stock-in, voucher, payment'),
    async play(story) {
      const chef = storyPick('core2', /chef|cook|kitchen/i);
      const buyer = storyPick('log1', /purchas|officer|staff|manager|logistic|inventory/i);
      await chapter(story, 0, { zone: 'core2', title: t('Kitchen runs low'), module: 'CORE2 › Kitchen › Stock request', text: t('The kitchen sees rice is low and asks the warehouse for stock.') }, [chef, buyer], async () => {
        await chef.act('type', 2, 'Rice: 1 sack left ⚠');
        chef.say(null);
        await handOff(chef, buyer, 'paper', 'Chef needs 10 sacks of rice', 'I’ll make the purchase request');
        chef.goHome().catch(() => {});
      });
      const buyer2 = storyPick('log1', /purchas|officer|staff|manager|logistic|inventory/i);
      const fin = storyPick('fin', /analyst|budget|accountant|financial/i);
      await chapter(story, 1, { zone: 'log1', title: t('Purchase request and budget'), module: 'LOG1 › Purchase requests → FIN › Budget check', text: t('LOG1 makes a purchase request; Finance checks it against the budget.') }, [buyer2, fin], async () => {
        await buyer2.act('type', 2.5, 'PR-' + (1000 + Math.floor(Math.random() * 9000)) + ': 10 sacks rice');
        buyer2.say(null);
        await handOff(buyer2, fin, 'folder', 'Budget check please', 'Within the F&B budget ✔');
        await fin.act('stamp', 1.5);
        fin.setItem(null);
        fin.goHome().catch(() => {});
        await buyer2.act('type', 2, 'PO sent to supplier ✔');
      });
      const buyer3 = storyPick('log1', /purchas|officer|staff|manager|logistic|inventory|warehouse/i);
      await chapter(story, 2, { zone: 'log1', title: t('Delivery and stock-in'), module: 'LOG1 › Goods received › Inventory', text: t('The delivery arrives at the dock, is checked against the PO and put on the shelf.') }, [buyer3], async () => {
        await goTo(buyer3, spot('log1', 'dock'));
        buyer3.setItem('box');
        await buyer3.act('hold', 1.5, 'Received: 10 of 10 ✔');
        await goTo(buyer3, spot('log1', 'shelves'));
        await buyer3.act('file', 2, 'Stock in: +10 sacks');
        buyer3.setItem(null);
      });
      const runner = storyPick('log1', /purchas|officer|staff|manager|logistic|inventory|warehouse/i);
      const chef2 = storyPick('core2', /chef|cook|kitchen/i);
      await chapter(story, 3, { zone: 'core2', title: t('Issued to the kitchen'), module: 'LOG1 › Stock issue', text: t('The warehouse issues the rice to the kitchen; the stock card goes down.') }, [runner, chef2], async () => {
        await handOff(runner, chef2, 'box', 'Your 10 sacks, Chef', 'Salamat! Back in business');
        chef2.setItem(null);
      });
      const ap = storyPick('fin', /accountant|assistant|finance|payable/i);
      const gm = storyPick('gm');
      await chapter(story, 4, { zone: 'gm', title: t('Voucher and payment'), module: 'FIN › Payables › Voucher → GM approval', text: t('Finance makes a voucher from the supplier invoice; the GM approves the payment.') }, [ap, gm], async () => {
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
    steps: 6,
    zones: 7,
    title: t('Hire to first payslip'),
    summary: t('Job post, interview, contract, onboarding, clock-in, payroll, approval'),
    async play(story) {
      const applicant = makeNpc('New hire (story)', '#38bdf8', 'Applicant');
      try {
        const recruiter = storyPick('hr1', /staff|recruit|officer|specialist|manager/i);
        await chapter(story, 0, { zone: 'hr1', title: t('Job post and interview'), module: 'HR1 › Job openings › Applicants', text: t('HR1 posts the opening and interviews the applicant.') }, [recruiter, applicant], async () => {
          recruiter.setItem('paper');
          await goTo(recruiter, spot('hr1', 'board'));
          await recruiter.act('pin', 2, 'Hiring: Front Desk Agent');
          recruiter.setItem(null); recruiter.say(null);
          await goTo(applicant, { x: recruiter.pos.x + 0.9, z: recruiter.pos.z + 0.3, face: -Math.PI / 2 });
          recruiter.face = Math.PI / 2;
          await applicant.act('talk', 2.2, 'I have 2 years in hotels');
          applicant.say(null);
          await recruiter.act('talk', 2, 'You’re hired! 🎉');
          await recruiter.act('type', 1.5, 'Applicant → Hired ✔');
        });
        const admin = storyPick('adm', /admin|clerk|officer|staff|assistant/i) || storyPick('hr3');
        await chapter(story, 1, { zone: 'adm', title: t('Contract and 201 file'), module: 'ADM › Documents & Records', text: t('The contract is signed and filed with the ID copies in the 201 file.') }, [admin, applicant], async () => {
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
        await chapter(story, 2, { zone: 'hr2', title: t('Orientation training'), module: 'HR2 › Training', text: t('HR2 runs orientation and records the new hire’s attendance.') }, [trainer, applicant], async () => {
          await Promise.all([goTo(trainer, spot('meeting', 'whiteboard')), goTo(applicant, spot('meeting', 'table', 0))]);
          applicant.seated = true;
          await trainer.act('present', 3, 'Welcome to ATIERA! House rules');
          await trainer.act('present', 2.5, 'Guest service basics');
          trainer.say(null);
          await trainer.act('type', 1.5, 'Onboarding complete ✔');
          applicant.seated = false;
        });
        await chapter(story, 3, { zone: 'hr3', title: t('First day: clock in'), module: 'HR3 › Time & attendance › Kiosk', text: t('On the first shift the new hire clocks in at the kiosk with a face scan.') }, [applicant], async () => {
          await goTo(applicant, SPOTS.kiosk[0]);
          await applicant.act('scan', 2, 'Clock in ✔ face match');
          applicant.say(null);
          void npcLeave(applicant);
        });
        const hr4 = storyPick('hr4', /payroll|specialist|manager|assistant/i);
        const fin = storyPick('fin', /accountant|financial|finance|analyst/i);
        await chapter(story, 4, { zone: 'hr4', title: t('Payroll cut-off'), module: 'HR3 cut-off → HR4 › Payroll periods', text: t('HR4 computes pay from the attendance, with SSS, PhilHealth and Pag-IBIG, and sends it to Finance.') }, [hr4, fin], async () => {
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
        await chapter(story, 5, { zone: 'gm', title: t('Approval and payslip'), module: 'Approvals inbox → ESS › Payslips', text: t('The GM approves payroll; the payslip appears in the new hire’s self-service.') }, [fin2, gm], async () => {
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
  captionEl.querySelector('[data-cap-step]').textContent = t('Step :step of :total', { step: index + 1, total: story.steps });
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
  liveRegion.textContent = t(':story, step :step: :title. :text', { story: story.title, step: index + 1, title: info.title, text: info.text });
}
function setCaptionNote(text) {
  const note = captionEl.querySelector('[data-cap-note]');
  note.textContent = text;
  note.hidden = !text;
}
function stopStory() {
  if (!storyRunning) return;
  stage.drift(0);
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
      captionEl.querySelector('[data-cap-title]').textContent = t('The end');
      captionEl.querySelector('[data-cap-text]').textContent = story.zones ? t('That was “:story”, from start to end, across :count departments.', { story: story.title, count: story.zones }) : t('That was the whole hotel. Click a department to look around by yourself.');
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
for (const story of STORIES) {
  const item = document.createElement('button');
  item.type = 'button';
  item.setAttribute('role', 'menuitem');
  item.innerHTML = '<strong></strong><span></span>';
  item.querySelector('strong').textContent = story.title;
  item.querySelector('span').textContent = tc(':count step · :summary|:count steps · :summary', story.steps, { summary: story.summary });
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
const statusLabel = { in: t('On duty (clocked in)'), break: t('On break'), online: t('Signed in to the system (not clocked in)'), out: t('Clocked out'), leave: t('On leave'), none: t('Not clocked in today') };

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
  if (!person.visible) person.show({ ...outside(), face: Math.PI });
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
      await person.walkTo(outside());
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
let polls = 1;
let sessionEnded = false;
async function poll() {
  scope.cancel(pollTimer);
  if (sessionEnded) return;
  try {
    // Rooms, tables, cars and stock change slowly: ask for them every fifth time
    const data = await fetchFeed('?cursor=' + encodeURIComponent(cursor) + (polls++ % 5 === 0 ? '&floor=1' : ''));
    if(scope.signal.aborted)return;
    cursor = data.cursor;
    if (Array.isArray(data.events) && data.events.length) {
      liveQueue.push(...data.events);
      void liveLoop();
    }
    if (data.status) applyStatus(data.status);
    if (data.viewing) applyViewing(data.viewing);
    if (data.floor) asides.update(data.floor);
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
    p.activity = t('Left the floor');
    await p.walkTo(outside());
    p.hide();
  });
}
function refreshPresence() {
  for (const p of people.values()) {
    if (p.npc) continue;
    const want = shouldBePresent(p);
    if (want && !p.visible) {
      p.show({ ...outside(), face: Math.PI });
      void run([p], PRIORITY.idle, 'arrive', () => p.goHome());
    } else if (!want && p.visible) {
      leaveFloor(p);
    }
  }
  updateCounts();
}

/* =====================================================================
 * 8. Camera, picking, panel
 * ===================================================================== */
const host = root.querySelector('[data-lo-stage]');

/* ----- Light of the day: Manila time, or an hour the person picks to look at ----- */
const PREVIEWS = [null, 10.5, 17.7, 21];
let preview = null;
function applyDaylight() {
  const hour = preview ?? manilaNow().hour;
  day.set(hour);
  const night = hour < 5.6 || hour >= 18.8;
  const dusk = !night && (hour < 6.8 || hour >= 17.3);
  host.dataset.sky = night ? 'night' : dusk ? 'dusk' : 'day';
  daylightButton.textContent = night ? t('🌙 Night shift') : dusk ? t('🌇 Shift change') : t('☀️ Day shift');
  daylightButton.setAttribute('aria-pressed', String(preview !== null));
}
const daylightButton = root.querySelector('[data-lo-daylight]');
scope.listen(daylightButton, 'click', () => {
  if (!day) return;
  // Skip the preview that looks like it does outside right now
  const now = host.dataset.sky;
  for (let i = 0; i < PREVIEWS.length; i++) {
    preview = PREVIEWS[(PREVIEWS.indexOf(preview) + 1) % PREVIEWS.length];
    applyDaylight();
    if (host.dataset.sky !== now) break;
  }
});

/* ----- Camera moves ----- */
let atWhole = true; // showing the whole floor: refit it when the stage changes size
let following = null;
const corners = (x0, z0, x1, z1, top) => [
  [x0, 0, z0], [x1, 0, z0], [x0, 0, z1], [x1, 0, z1], [x0, top, z0], [x1, top, z0],
].map(([x, y, z]) => new THREE.Vector3(x, y, z));
/** The whole building with the hotel wing behind it, from across the street. Narrow screens look down more steeply. */
function wholeView() {
  const narrow = host.clientWidth < host.clientHeight * 1.1;
  if (narrow) return stage.fit(corners(-35.5, -23, 35.5, 23.5, 2.6), { height: 1, edge: [0.98, 0.95, 0.95] });
  return stage.fit(corners(-35.5, -28, 35.5, 25, 11.8), { height: 0.74, around: -0.2, edge: [0.98, 0.96, 0.97] });
}
/** Each room from its best side: [turn, how steep] in radians. */
const ANGLES = {
  core1: [-0.16, 0.7], core2: [0.12, 0.74], log1: [0.2, 0.78], log2: [-0.2, 0.7], gm: [-0.22, 0.76], adm: [0.14, 0.8],
  hr1: [0.16, 0.76], hr2: [0.1, 0.76], hr3: [-0.08, 0.76], hr4: [-0.12, 0.76], fin: [-0.18, 0.76], pantry: [0.2, 0.78], meeting: [0.16, 0.76],
};
function roomView(key) {
  if (key === 'wing') return stage.fit(corners(-20, -28, 20, -27, 11), { height: 0.36, edge: [0.98, 0.8, 0.6] });
  const [x0, z0, x1, z1] = ROOMS[key].r;
  const [around, height] = ANGLES[key];
  return stage.fit(corners(x0 + 0.6, z0, x1 - 0.6, z1 - 0.8, 2.7), { height, around, edge: [0.97, 0.84, 0.95] });
}
function showWholeFloor(animate = true) {
  following = null;
  selectPerson(null);
  atWhole = true;
  setActiveZone(null);
  stage.fly(wholeView(), animate ? 1.6 : 0);
}
function zoneCenter(zone) {
  const r = ROOMS[zone] && ROOMS[zone].r;
  return r ? { x: (r[0] + r[2]) / 2, z: (r[1] + r[3]) / 2 } : { x: 0, z: 0 };
}
/** Close to a person, or to any other place on the floor. */
function flyTo(target, distance = 17) {
  atWhole = false;
  stage.fly({ target: new THREE.Vector3(target.x, 0, target.z), distance, height: 0.62, around: 0.12 }, 1.3);
}
function goToZone(key) {
  following = null;
  atWhole = false;
  stage.fly(roomView(key));
  setActiveZone(key);
}

function resize() {
  stage.resize();
  root.classList.toggle('is-compact', host.clientWidth < 620);
  if (atWhole && building) stage.fly(wholeView(), 0);
}
const observer = new ResizeObserver(resize);

/* ----- Room signs: colour tag and name above the back wall; clicking one flies there ----- */
const signs = []; // { nameEl, noteEl, key, short, full }
function roomSign(key, x, y, z) {
  const zone = ZONES[key];
  const [full, short] = key === 'wing' ? [t('Hotel rooms'), t('Rooms')] : [zoneName(key), zoneShort(key)];
  const el = document.createElement('button');
  el.type = 'button';
  el.className = 'lo-sign';
  el.innerHTML = (zone ? '<span class="lo-sign-tag"></span>' : '') + '<span class="lo-sign-name"></span><span class="lo-sign-note" hidden></span>';
  if (zone) {
    el.style.setProperty('--zone', zone[2]);
    el.querySelector('.lo-sign-tag').textContent = zone[1];
  }
  const nameEl = el.querySelector('.lo-sign-name');
  nameEl.textContent = short;
  const label = zone ? zone[0] : full;
  el.setAttribute('aria-label', t('Zoom to :place', { place: label }));
  el.title = label;
  el.addEventListener('click', () => goToZone(key));
  const sign = stage.labels.create(el, (point) => point.set(x, y, z));
  stage.labels.show(sign);
  signs.push({ nameEl, noteEl: el.querySelector('.lo-sign-note'), key, short, full });
}
function showNotes() {
  for (const { key, noteEl } of signs) {
    const text = asides.notes[key] || '';
    noteEl.hidden = !text;
    noteEl.textContent = text;
  }
}

/* Hint and camera state: any drag or zoom by the user leaves the whole-floor view */
const hint = root.querySelector('[data-lo-hint]');
if (window.matchMedia('(pointer: coarse)').matches) hint.textContent = t('Drag to rotate · Pinch to zoom');
scope.later(() => { hint.hidden = true; }, 15000);

/* ----- Picking ----- */
let selected = null;
let downAt = null;
const [feet, top3] = [new THREE.Vector3(), new THREE.Vector3()];
/** The person under the pointer, or the room, table or car. */
function whatIsAt(event) {
  const ray = stage.rayAt(event);
  const reach = Math.max(0.34, stage.distance * 0.011);
  let best = null;
  for (const p of people.values()) {
    if (!p.visible) continue;
    feet.set(p.drawnX, 0.2, p.drawnZ);
    top3.set(p.drawnX, p.seated ? 1.2 : 1.6, p.drawnZ);
    if (ray.distanceSqToSegment(feet, top3) > reach * reach) continue;
    const away = feet.distanceTo(ray.origin);
    if (!best || away < best.away) best = { person: p, away };
  }
  const thing = asides.at(ray);
  return thing && (!best || thing.away < best.away - 0.6) ? thing : best;
}
const tip = document.createElement('div');
tip.className = 'lo-tip';
let tipAt = [0, 0, 0];
let tipTimer = null;
function showTip(thing) {
  scope.cancel(tipTimer);
  if (!thing) { stage.labels.hide(tipLabel); return; }
  tipAt = thing.at;
  const text = thing.text();
  if (tip.textContent !== text) { tip.textContent = text; stage.labels.changed(tipLabel); }
  stage.labels.show(tipLabel);
}
let tipLabel = null;
let hovered = null;
function startPicking() {
  tipLabel = stage.labels.create(tip, (point) => point.fromArray(tipAt), { inside: true });
  const { layer } = stage.labels;
  scope.listen(layer, 'pointerdown', (e) => { downAt = [e.clientX, e.clientY]; });
  scope.listen(layer, 'pointerup', (e) => {
    if (!downAt || Math.hypot(e.clientX - downAt[0], e.clientY - downAt[1]) > 6) return;
    if (e.target.closest && e.target.closest('.lo-sign')) return; // a room sign handles its own click
    const found = whatIsAt(e);
    selectPerson(found?.person ?? null);
    if (found?.thing) {
      showTip(found.thing);
      tipTimer = scope.later(() => showTip(null), 4000);
    } else showTip(null);
  });
  // The mouse is looked at once a frame, however often it moves (see frame())
  scope.listen(layer, 'pointermove', (e) => { if (e.pointerType === 'mouse' && !e.buttons) hovered = e; });
  scope.listen(layer, 'pointerleave', () => { hovered = null; hover(null); });
  stage.controls.addEventListener('start', () => { atWhole = false; stage.stopFlight(); hint.hidden = true; });
}
let hoverPerson = null;
function hover(found) {
  const person = found?.person ?? null;
  if (hoverPerson !== person) {
    hoverPerson?.tagEl.classList.remove('is-hover');
    person?.tagEl.classList.add('is-hover');
    hoverPerson = person;
  }
  showTip(found?.thing ?? null);
  stage.labels.layer.style.cursor = found ? 'pointer' : '';
}

const card = root.querySelector('[data-lo-card]');
function selectPerson(person) {
  selected?.tagEl.classList.remove('is-selected');
  selected = person;
  following = null;
  if (!person) { card.hidden = true; return; }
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
  card.querySelector('[data-card-role]').textContent = p.real ? t('Restaurant') : p.npc ? t(':role (sample visitor)', { role: t(p.role) }) : p.role + ' · ' + (zone ? zone[1] + ' ' + zoneShort(p.zone) : p.department);
  const status = card.querySelector('[data-card-status]');
  status.textContent = p.real ? t('Guest') : p.npc ? t('Visitor') : statusLabel[p.status] || t('Unknown');
  status.dataset.status = p.npc ? 'visitor' : p.status || 'none';
  const kind = p.job ? (p.job.priority === PRIORITY.live ? 'live' : p.job.priority === PRIORITY.view ? 'view' : p.job.priority === D ? 'demo' : '') : '';
  const badge = card.querySelector('[data-card-kind]');
  badge.hidden = !kind;
  badge.className = 'lo-badge' + (kind === 'live' ? ' is-live' : kind === 'view' ? ' is-view' : '');
  badge.textContent = kind === 'view' ? t('VIEWING') : kind === 'live' ? t('LIVE') : t('DEMO');
  card.querySelector('[data-card-now]').textContent = p.activity;
  card.querySelector('[data-card-count]').textContent = p.npc ? '—' : String((CONFIG_COUNTS[p.id] || 0) + p.liveCount);
  card.querySelector('[data-card-follow]').textContent = following === p ? t('Stop following') : t('Follow');
}
scope.listen(card.querySelector('[data-card-close]'), 'click', () => selectPerson(null));
scope.listen(card.querySelector('[data-card-follow]'), 'click', () => {
  following = following === selected ? null : selected;
  if (following) { flyTo(following.pos, 11); setActiveZone(null); }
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
    + '<div class="lo-log-meta"><span class="lo-badge' + (kind === 'live' ? ' is-live' : kind === 'story' ? ' is-story' : '') + '">' + (kind === 'live' ? t('LIVE') : kind === 'story' ? t('STORY') : t('DEMO')) + '</span><span data-zone></span></div></div>';
  const name = person && person.name ? person.name : t('Someone');
  li.querySelector('.lo-avatar').textContent = initials(name);
  li.querySelector('strong').textContent = name;
  li.querySelector('time').textContent = time;
  li.querySelector('p').textContent = text;
  li.querySelector('[data-zone]').textContent = ZONES[zone] ? ZONES[zone][1] + ' · ' + zoneShort(zone) : '';
  if (person && person.pos) {
    li.tabIndex = 0;
    li.setAttribute('aria-label', t(':name: :text (:time). Follow on the floor.', { name, text, time }));
    li.addEventListener('click', () => { selectPerson(person); setActiveZone(null); flyTo(person.pos, 13); });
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
    root.querySelector('[data-lo-empty-title]').textContent = filter === 'live' ? t('No live actions yet') : filter === 'demo' ? t('No demo scenes') : t('No activity yet');
    root.querySelector('[data-lo-empty-text]').textContent = filter === 'demo' && !demoOn ? t('Turn on Demo workflows to see sample scenes.') : t('Actions show up here as people work in the system.');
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
    chip.el.setAttribute('aria-label', tc('Go to :place, :count person there|Go to :place, :count people there', Number(n), { place: ZONES[key][0] }));
  }
}
function setConnection(ok) {
  const el = root.querySelector('[data-lo-conn]');
  el.textContent = ok ? t('Live') : t('Reconnecting…');
  el.title = ok ? t('Connected to the live feed (checks every few seconds)') : t('The live feed is not answering; trying again');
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
      if (p.npc) { if (!p.real) npcLeaveSilently(p); }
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
  if (document.fullscreenElement) void document.exitFullscreen(); else root.requestFullscreen().catch(() => { /* the browser said no */ });
});
scope.listen(document, 'fullscreenchange', () => {
  const on = document.fullscreenElement === root;
  fullButton.setAttribute('aria-pressed', String(on));
  fullButton.title = on ? t('Exit full screen') : t('Full screen');
  fullButton.querySelector('[data-lo-full-label]').textContent = on ? t('Exit full screen') : t('Full screen');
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
  b.setAttribute('aria-label', t('Go to :place', { place: label }));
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
  if (person.manager || person.zone === 'gm') return 'manager';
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

/** The building with everybody's desk, then the people. */
async function build(data) {
  const staff = data.staff || [];
  const count = {};
  staff.forEach((s) => { count[s.zone] = (count[s.zone] || 0) + 1; });
  const floor = data.floor || {};
  building = await createBuilding({
    renderer: stage.renderer,
    scene: stage.scene,
    light: stage.light,
    signal: scope.signal,
    colors: Object.fromEntries(Object.entries(ZONES).map(([key, zone]) => [key, zone[2]])),
    count,
    rooms: floor.rooms || [],
    tables: floor.tables || [],
    christmas: isChristmas(),
  });
  if (scope.signal.aborted) return;
  const { finish, plan, site } = building;
  ({ zoneSpots, homes, common: SPOTS } = plan);
  core2Tables = building.tables;
  day = createDaylight({ scene: stage.scene, finish, light: stage.light });
  const halos = createHalos(building.lamps, finish);
  stage.scene.add(halos);
  crowd = new Crowd({ finish, parent: stage.scene, signal: scope.signal, light: stage.light });
  props = new Props({ finish, parent: stage.scene, light: stage.light });
  // The two parking places hold the first two vehicles of the fleet
  const shapes = { Van: 'van', Bus: 'van', Truck: 'truck', Pickup: 'truck' };
  const vehicles = floor.vehicles?.length ? floor.vehicles : [{ type: 'Van' }, { type: 'Car' }];
  traffic = createTraffic({
    site,
    scene: stage.scene,
    fleet: building.bays.slice(0, vehicles.length).map((bay, i) => ({ bay, kind: shapes[vehicles[i].type] || 'sedan', color: ['#e9e4d8', '#7d2128'][i] })),
    onCrossing: () => [...people.values()].some((p) => p.visible && p.pos.z > STREET.near - 0.4 && p.pos.z < STREET.far + 0.2 && Math.abs(p.pos.x - ENTRANCE.x) < 2.4),
  });
  ring = new THREE.Mesh(new THREE.RingGeometry(0.4, 0.5, 40).rotateX(-Math.PI / 2), new THREE.MeshBasicMaterial({ color: '#f5c542', transparent: true, opacity: 0.95, toneMapped: false }));
  ring.visible = false;
  stage.scene.add(ring);
  stage.fill({ finish, day, marble: building.marble, hidden: () => [...building.floors, day.sky, halos, building.meshes.glass, building.meshes.far, ring] });
  asides.collect();

  for (const [key, room] of Object.entries(ROOMS)) roomSign(key, (room.r[0] + room.r[2]) / 2, 2.75, room.r[1]);
  roomSign('wing', 16, 9.2, building.windows.z + 1.2);
  await crowd.loadMotion();
  if (scope.signal.aborted) return;
  asides.update(floor);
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
    p.activity = p.seated ? t('Working at the desk') : t('At their post');
  }
  updateCounts();
}

/* ----- Main loop ----- */
let lastZoomed = null;
let lastTime = 0;
let nextCar = 9000;
function frame(time) {
  frameId = requestAnimationFrame(frame);
  // A little earlier than due counts too, or a 60 Hz screen would skip every other frame
  if (time - lastTime < stage.pause) return;
  const dt = Math.min((time - lastTime) / 1000, 0.1);
  lastTime = time;
  const now = performance.now();
  stage.moveCamera(dt);
  if (following && following.visible && !stage.flying) stage.follow(following.drawnX, following.drawnZ, dt);
  keepApart(dt);
  props.begin();
  for (const p of people.values()) {
    p.update(dt, now);
    const labelled = p.visible && (!p.bubbleEl.hidden || p === selected || p === hoverPerson);
    stage.labels[labelled ? 'show' : 'hide'](p.label);
    if (!p.job && !p.npc && p.visible) void idleTick(p);
    if (p.real && p.seated && now > p.nextIdle) {
      p.nextIdle = now + rand(3500, 9000);
      p.anim = pickOne(['idle', 'idle', 'talk', 'drink', 'laugh']);
      p.setItem(p.anim === 'drink' ? 'cup' : null);
    }
  }
  props.end();
  crowd.draw();
  traffic.update(dt * Math.min(2, speed));
  if (!REDUCED_MOTION && now > nextCar) {
    nextCar = now + rand(9000, 26000);
    void traffic.pass();
  }
  ring.visible = !!(selected && selected.visible);
  if (ring.visible) {
    ring.position.set(selected.drawnX, 0.035, selected.drawnZ);
    ring.scale.setScalar(1 + Math.sin(now / 260) * 0.05);
  }
  const zoomed = stage.distance < 46;
  if (zoomed !== lastZoomed) {
    lastZoomed = zoomed;
    root.classList.toggle('is-zoomed', zoomed);
    for (const s of signs) s.nameEl.textContent = zoomed ? s.full : s.short;
  }
  if (hovered) { hover(whatIsAt(hovered)); hovered = null; }
  stage.draw(dt);
  if (selected && Math.floor(now / 500) !== Math.floor((now - dt * 1000) / 500)) renderCard();
  if (Math.floor(now / 1000) !== Math.floor((now - dt * 1000) / 1000)) updateCounts(); // people walk in and out
}

async function start() {
  try {
    try { const saved = localStorage.getItem('lo-demo'); if (saved !== null) demoOn = saved === '1'; } catch { /* private mode */ }
    const data = await fetchFeed('');
    if (scope.signal.aborted) return;
    cursor = data.cursor;
    CONFIG_COUNTS = data.counts || {};
    stage.resize();
    await build(data);
    if (scope.signal.aborted) return;
    startPicking();
    applyDaylight();
    scope.repeat(applyDaylight, 60000);
    observer.observe(host);
    showWholeFloor(false);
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
    frameId = requestAnimationFrame(frame);
    pollTimer = scope.later(poll, 3000);
  } catch (error) {
    if (scope.signal.aborted) return;
    if (error.session) return endSession();
    console.error(error);
    showLoadingError(t('The Live Office could not start: :reason', { reason: error.message }));
  }
}
function showLoadingError(text) {
  const loading = root.querySelector('[data-lo-loading]');
  loading.classList.add('is-error');
  loading.querySelector('[data-lo-loading-text]').textContent = text;
}

try {
  stage = createStage({ host, calm: REDUCED_MOTION, description: t('3D view of the hotel with every department. The activity list next to it describes the same actions as text.') });
} catch {
  showLoadingError(t('This browser cannot show 3D graphics (WebGL is off). The activity list still works on the GM dashboard.'));
}
if (stage) void start();

// Leaving the page stops everything and gives the memory of the graphics card back
return () => {
    scope.dispose();
    cancelAnimationFrame(frameId);
    observer.disconnect();
    for (const p of people.values()) p.gone = true;
    crowd?.dispose();
    props?.dispose();
    day?.dispose();
    building?.dispose();
    stage?.dispose();
    storyMenu.replaceChildren();
    zoneBar.querySelectorAll('button').forEach(button=>button.remove());
};
}
