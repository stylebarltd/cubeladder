// The aim trainer on /play (templates/Play/index.php): you stand on the lawn of cl_lost's Barracks and look around as
// in AssaultCube; players come up at different distances, some standing, some strafing. The rules and the numbers are
// in src/Service/AimTrainer.php (the page hands them in as `rules`); the server replays every round from its shots.
//
// - when a target comes up is fixed (spawnTimes, the same for everyone);
// - where it stands and how it moves comes from the round's seed (layout);
// - hits are tested as AC does (aim3d.js hitTarget: a head sphere, a body cylinder), on the target's place at
//   that moment (placeAt).

import * as THREE from "three";
import { loadMd2 } from "./md2.js";
import { rng } from "./aim3d.js";

const BASE = new URL("models/game/", import.meta.url).href;
// MD2 frame ranges of the Quake 2 layout the AC player model uses: [first frame, count]
const ANIM = { idle: [0, 40], run: [40, 6], pain: [54, 4], death: [178, 6] };
// the MD2 model's front, measured once in a screenshot (as aim3d.js): added to the angle of the facing
const MODEL_YAW = Math.PI / 2;

/**
 * Where the player stands and the middle of the view (AC map coordinates): the Barracks' lawn on cl_lost, looking
 * east along it (ac-maps gen_lost.py: the Barracks' middle is 423/363, the house rows stand at y 319 and 407, the
 * east house at x 501; the lawn between them is flat).
 */
export const STAND = { x: 412.5, y: 363.5 }; // just past the swing set (403/369): it is behind you, the view is clear
export const LOOK = { x: 480.5, y: 363.5 };
/** Targets stand in a fan in front of the player: this many degrees to each side, and never further to the side
 *  than the lawn is wide */
const FAN_DEG = 46, SIDE = 22;
/**
 * How near and how far they stand (cubes), per weapon. The SMG's bullets spread as in AC (up to +-35 per 1000 of
 * distance on each axis in a long burst): past 50 cubes half of a perfectly aimed burst misses a player, so its
 * targets stand at the distances AC's fights happen at. The sniper's reach to the east house's porch.
 */
const RANGE = { smg: [10, 46], sniper: [22, 66] };
/** Things on the lawn nobody stands in: the two picnic tables [x, y, radius] */
const KEEP_OFF = [[445, 355, 5], [453, 377, 5]];
/** AC's run speed is 16 cubes a second; strafing targets move at part of it */
const RUN_SPEED = 16;

/** When target k comes up, ms of game time (AimTrainer::spawnTimes() is the same) */
export function spawnTimes(rules) {
  const out = [];
  for (let t = 0, k = 0; t < rules.roundMs; k++) {
    out.push(t);
    t += Math.max(rules.spawnMinMs, rules.spawnFirstMs - rules.spawnStepMs * k);
  }
  return out;
}

/**
 * The round's targets from its seed: for each a place, and for the strafing ones a line to run along.
 * Near and far mix from the start; later targets strafe more often and faster.
 * Two targets that are up together never stand closer than 6 cubes.
 */
export function layout(seed, rules, feet = 0, weapon = "smg") {
  const r = rng(seed), times = spawnTimes(rules), out = [], [NEAR, FAR] = RANGE[weapon] || RANGE.smg;
  times.forEach((at, k) => {
    let x = 0, y = 0, d = 0, a = 0;
    for (let tries = 0; tries < 60; tries++) {
      a = (r() * 2 - 1) * FAN_DEG * Math.PI / 180;
      d = NEAR + (FAR - NEAR) * Math.pow(r(), 1.35); // more near and middle than far
      // the view goes east (+x); to the side is y
      x = STAND.x + d * Math.cos(a); y = STAND.y + Math.max(-SIDE, Math.min(SIDE, d * Math.sin(a)));
      if (KEEP_OFF.some(([ox, oy, rad]) => Math.hypot(ox - x, oy - y) < rad)) continue;
      if (!out.some((o) => at - o.at < rules.lifeMs + 500 && Math.hypot(o.x - x, o.y - y) < 6)) break;
    }
    const progress = k / times.length;
    const strafes = r() < 0.4 + 0.35 * progress;
    const speed = RUN_SPEED * (0.45 + 0.4 * r() + 0.15 * progress);
    const amp = 3 + 5 * r();
    // the line of a strafe: across the player's view of the target
    const los = Math.atan2(y - STAND.y, x - STAND.x);
    out.push({ k, at, x, y, feet, team: k % 2, strafes, speed, amp, phase: r(), ax: -Math.sin(los), ay: Math.cos(los), dist: Math.hypot(x - STAND.x, y - STAND.y) });
  });
  return out;
}

/** A target's place at game time ms (AC coordinates) and which way it runs (-1, 0, 1 along its line). */
export function placeAt(t, ms) {
  if (!t.strafes) return { x: t.x, y: t.y, feet: t.feet, dir: 0 };
  // a triangle wave: back and forth along the line at a steady speed, as a player strafing
  const period = 4 * t.amp / t.speed * 1000;
  const u = (((ms - t.at) / period + t.phase) % 1 + 1) % 1;
  const tri = u < 0.25 ? u * 4 : u < 0.75 ? 2 - u * 4 : u * 4 - 4;
  return { x: t.x + t.ax * t.amp * tri, y: t.y + t.ay * t.amp * tri, feet: t.feet, dir: u < 0.25 || u >= 0.75 ? 1 : -1 };
}

const SHADOW = new THREE.CircleGeometry(1.5, 24);

/** The players on the floor: AC's player model with its idle, run, pain and death frames. */
export class Crowd {
  constructor(scene) {
    this.group = new THREE.Group();
    scene.add(this.group);
    this.floor = 0;        // height of the lawn (three y): pieces and the grenade land on it
    this.up = new Map();   // k -> { mesh, t, hurtAt, deadAt }
    this.fx = [];          // short effects: { obj, born, life, step(age 0..1) }
    const loader = new THREE.TextureLoader();
    const tex = (url) => new Promise((res) => loader.load(url, (t) => { t.colorSpace = THREE.SRGBColorSpace; res(t); }, undefined, () => res(null)));
    const frames = [];
    for (const [first, n] of Object.values(ANIM)) for (let f = first; f < first + n; f++) frames.push(f);
    this.ready = Promise.all([
      Promise.all(frames.map((f) => loadMd2(BASE + "playermodels/tris.md2", { scale: 1.55, trans: [2, 2, 24], frame: f }).then((m) => [f, m.geometry]))),
      tex(BASE + "playermodels/CLA/01.jpg"), tex(BASE + "playermodels/RVSF/01.jpg"),
      loadMd2(BASE + "weapons/grenade/static/tris.md2", { scale: 1.2 }).catch(() => null), tex(BASE + "weapons/grenade/static/skin.jpg"),
    ]).then(([geo, cla, rvsf, nade, nadeSkin]) => {
      this.frames = new Map(geo);
      this.skins = [cla, rvsf];
      this.nade = nade ? { geometry: nade.geometry, skin: nadeSkin } : null;
    });
  }

  frame(name, i) { const [first, n] = ANIM[name]; return this.frames.get(first + Math.max(0, Math.min(n - 1, i))); }

  show(t) {
    // AC's skins are dark and the map's light is low: unlit and lifted, so the team colours read at every distance
    const mesh = new THREE.Mesh(this.frame("idle", 0), new THREE.MeshBasicMaterial({ map: this.skins[t.team], color: new THREE.Color().setScalar(1.7) }));
    mesh.scale.set(1, 1, -1); // the viewer's AC -> three mapping mirrors; unmirror so the skin reads right
    mesh.frustumCulled = false; // the frames differ, the bounding box is the first one's
    // a soft round shadow puts the player on the lawn
    const shadow = new THREE.Mesh(SHADOW, new THREE.MeshBasicMaterial({ color: 0x000000, transparent: true, opacity: 0.26, depthWrite: false }));
    shadow.rotation.x = -Math.PI / 2;
    this.group.add(mesh, shadow);
    this.up.set(t.k, { mesh, shadow, t, hurtAt: -1e9, deadAt: null });
  }

  hurt(k, ms) { const e = this.up.get(k); if (e) e.hurtAt = ms; }

  /** Shot dead: the model falls and is taken away. Gibbed: gone at once, in a burst. */
  kill(k, ms, gib = false) {
    const e = this.up.get(k);
    if (!e || e.deadAt !== null) return;
    if (gib) { this.burst(e.mesh.position.clone().setY(e.mesh.position.y + 2.5), 0xb3261e, 26, 9); this.remove(k); return; }
    e.deadAt = ms;
  }

  remove(k) { const e = this.up.get(k); if (e) { this.group.remove(e.mesh, e.shadow); e.mesh.material.dispose(); e.shadow.material.dispose(); this.up.delete(k); } }
  clear() { for (const k of [...this.up.keys()]) this.remove(k); for (const f of this.fx) this.group.remove(f.obj); this.fx = []; }

  /** Per frame: every target at its place for game time ms, facing the player or the way it runs. eye: AC coordinates. */
  update(ms, eye) {
    for (const [k, e] of this.up) {
      const p = placeAt(e.t, e.deadAt ?? ms);
      e.mesh.position.set(p.x, p.feet, p.y);
      e.shadow.position.set(p.x, p.feet + 0.04, p.y);
      if (e.deadAt !== null) {
        const age = ms - e.deadAt;
        if (age > 650) { this.remove(k); continue; }
        e.mesh.geometry = this.frame("death", Math.floor(age / 70));
        e.mesh.material.opacity = age > 400 ? 1 - (age - 400) / 250 : 1;
        e.mesh.material.transparent = age > 400;
        e.shadow.material.opacity = 0.26 * Math.max(0, 1 - age / 400);
        continue;
      }
      const toPlayer = Math.atan2(eye.x - p.x, eye.y - p.y);
      if (ms - e.hurtAt < 160) e.mesh.geometry = this.frame("pain", Math.floor((ms - e.hurtAt) / 40));
      else if (p.dir) e.mesh.geometry = this.frame("run", Math.floor((ms - e.t.at) / 90) % ANIM.run[1]);
      else e.mesh.geometry = this.frame("idle", Math.floor((ms - e.t.at) / 110) % ANIM.idle[1]);
      // a strafing player still looks at you (AC players strafe facing their enemy)
      e.mesh.rotation.y = toPlayer + MODEL_YAW;
      // coming up: a short rise out of the floor, so a new target catches the eye without popping
      const age = ms - e.t.at;
      e.mesh.scale.y = age < 140 ? 0.25 + 0.75 * age / 140 : 1;
    }
    const now = performance.now();
    this.fx = this.fx.filter((f) => {
      const age = (now - f.born) / f.life;
      if (age >= 1) { this.group.remove(f.obj); f.obj.geometry?.dispose?.(); f.obj.material?.dispose?.(); return false; }
      f.step(age);
      return true;
    });
  }

  /** A burst of small pieces flying apart (a gib, an impact). at: three coordinates. */
  burst(at, color, n, speed) {
    const pos = new Float32Array(n * 3), vel = [];
    for (let i = 0; i < n; i++) {
      pos.set([at.x, at.y, at.z], i * 3);
      const a = Math.random() * Math.PI * 2, up = Math.random();
      vel.push([Math.cos(a) * speed * (0.3 + Math.random()), speed * (0.4 + up), Math.sin(a) * speed * (0.3 + Math.random())]);
    }
    const geo = new THREE.BufferGeometry();
    geo.setAttribute("position", new THREE.BufferAttribute(pos, 3));
    const obj = new THREE.Points(geo, new THREE.PointsMaterial({ color, size: 0.45, transparent: true, depthWrite: false }));
    obj.frustumCulled = false;
    this.group.add(obj);
    this.fx.push({ obj, born: performance.now(), life: 700, step: (age) => {
      const s = age * 0.7;
      for (let i = 0; i < n; i++) pos.set([at.x + vel[i][0] * s, Math.max(this.floor + 0.05, at.y + vel[i][1] * s - 22 * s * s), at.z + vel[i][2] * s], i * 3);
      geo.attributes.position.needsUpdate = true;
      obj.material.opacity = 1 - age;
    } });
  }

  /** A bullet's line from the muzzle to where it went, for a moment. from / to: three coordinates. */
  tracer(from, to, color = 0xfff2b0) {
    const geo = new THREE.BufferGeometry().setFromPoints([from, to]);
    const obj = new THREE.Line(geo, new THREE.LineBasicMaterial({ color, transparent: true, opacity: 0.7, depthWrite: false }));
    obj.frustumCulled = false;
    this.group.add(obj);
    this.fx.push({ obj, born: performance.now(), life: 90, step: (age) => { obj.material.opacity = 0.7 * (1 - age); } });
  }

  /** The bang of a grenade: a fireball that swells and fades, and pieces. at: three coordinates. */
  explosion(at, radius) {
    const obj = new THREE.Mesh(new THREE.SphereGeometry(1, 20, 14), new THREE.MeshBasicMaterial({ color: 0xffb347, transparent: true, opacity: 0.85, depthWrite: false }));
    obj.position.copy(at);
    this.group.add(obj);
    this.fx.push({ obj, born: performance.now(), life: 420, step: (age) => {
      obj.scale.setScalar(0.5 + radius * Math.sqrt(age));
      obj.material.opacity = 0.85 * (1 - age);
      obj.material.color.setHex(age < 0.3 ? 0xfff0c0 : 0xff8a2a);
    } });
    this.burst(at, 0x3a3a3a, 30, 12);
  }

  /** The grenade in the air: flies its arc in game time, the caller says when it goes off. Returns { at(ms) -> three position, remove() }. */
  grenade(from, vel, thrownAt) {
    let obj = null;
    if (this.nade) {
      obj = new THREE.Mesh(this.nade.geometry, new THREE.MeshLambertMaterial({ map: this.nade.skin, color: 0xffffff }));
      obj.frustumCulled = false;
      this.group.add(obj);
    }
    const G = 38; // cubes / s^2: a flat, far throw as AC's
    let rest = null;
    const at = (ms) => {
      if (rest) return rest;
      const s = (ms - thrownAt) / 1000;
      const p = new THREE.Vector3(from.x + vel.x * s, from.y + vel.y * s - G * s * s / 2, from.z + vel.z * s);
      if (p.y <= this.floor + 0.3 && s > 0) { p.y = this.floor + 0.3; rest = p; } // lands and stays (no bounce: the lawn is flat)
      return p;
    };
    return {
      at,
      update: (ms) => { if (obj) { obj.position.copy(at(ms)); obj.rotation.set(ms / 90, ms / 130, 0); } },
      remove: () => { if (obj) { this.group.remove(obj); obj.material.dispose(); } },
    };
  }
}
