// Flag distance of AssaultCube maps, for the Hall of Fame's minimum map size (Ladder.hallOfFame.minFlagDistance,
// App\Service\MapSizes): on a map whose flags stand too close, flags are scored and stolen far faster than anywhere
// else, so its games do not count for "Most Flags scored" and "Flag Helper".
//
//   node tools/hof/flag_distance.mjs <folder with .cgz files> [<folder> ...]
//
// Adds every map with a CLA and an RVSF flag to config/flag_distance.json: { map: cubes between the two flags }
// (straight line, rounded). Maps already in the file are measured again; nothing is removed. Uses the viewer's own
// parser (webroot/map3d/cgz.js). A map that is not in the file counts as big enough: measure new small maps.
import fs from "node:fs";
import path from "node:path";
import zlib from "node:zlib";
import { fileURLToPath, pathToFileURL } from "node:url";

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "../..");
globalThis.window = { pako: { inflate: (b) => new Uint8Array(zlib.gunzipSync(b)) } };
globalThis.fetch = async (u) => ({ ok: fs.existsSync(u), status: fs.existsSync(u) ? 200 : 404, arrayBuffer: async () => fs.readFileSync(u), text: async () => fs.readFileSync(u, "utf8") });
const warn = console.warn; console.warn = () => {};
const { loadMap, ENT, TEAM } = await import(pathToFileURL(path.join(root, "webroot/map3d/cgz.js")).href);

const outFile = path.join(root, "config/flag_distance.json");
const out = fs.existsSync(outFile) ? JSON.parse(fs.readFileSync(outFile, "utf8")) : {};
const dirs = process.argv.slice(2);
if (!dirs.length) { console.error("usage: node tools/hof/flag_distance.mjs <folder with .cgz files> ..."); process.exit(1); }
let added = 0, failed = 0;
const seen = new Set();
for (const dir of dirs) {
  for (const f of fs.readdirSync(dir, { recursive: true }).map(String).filter((f) => f.endsWith(".cgz")).sort()) {
    const name = path.basename(f, ".cgz");
    if (seen.has(name)) continue; // the first folder given wins
    seen.add(name);
    try {
      const map = await loadMap(path.join(dir, f));
      const flag = (team) => map.ents.find((e) => e.type === ENT.CTF_FLAG && e.team === team);
      const a = flag(TEAM.CLA), b = flag(TEAM.RVSF);
      if (!a || !b) continue; // not a flag map
      if (!(name in out)) added++;
      out[name] = Math.round(Math.hypot(a.x - b.x, a.y - b.y));
    } catch (e) { failed++; warn(`${name}: ${e.message}`); }
  }
}
const sorted = Object.fromEntries(Object.keys(out).sort((x, y) => x.localeCompare(y)).map((k) => [k, out[k]]));
fs.writeFileSync(outFile, JSON.stringify(sorted, null, 1) + "\n");
console.log(`${Object.keys(sorted).length} maps in config/flag_distance.json (${added} new${failed ? `, ${failed} unreadable` : ""})`);
