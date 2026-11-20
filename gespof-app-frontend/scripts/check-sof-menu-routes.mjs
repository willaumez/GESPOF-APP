/**
 * Contrôle : chaque path feuille de MENU_SOF a une route dans router.tsx
 * (préfixe /sof/ retiré). Les path de group() sont des expanders, hors périmètre.
 */
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const menuSrc = fs.readFileSync(path.join(root, "src/portails/Sof/menu.ts"), "utf8");
const routerSrc = fs.readFileSync(path.join(root, "src/app/router.tsx"), "utf8");

const fromLeaf = [...menuSrc.matchAll(/\bleaf\(\s*"[^"]*"\s*,\s*"[^"]*"\s*,\s*"(\/sof[^"]*)"/g)].map(
  (m) => m[1],
);
const fromGroup = [
  ...menuSrc.matchAll(/\bgroup\(\s*"[^"]*"\s*,\s*"[^"]*"\s*,\s*"(\/sof[^"]*)"/g),
].map((m) => m[1]);
const fromProp = [...menuSrc.matchAll(/path:\s*"(\/sof[^"]*)"/g)].map((m) => m[1]);

const groupSet = new Set(fromGroup);
/** Feuilles : leaf() + path: objet qui n'est pas un path de group(). */
const leafPaths = [...new Set([...fromLeaf, ...fromProp.filter((p) => !groupSet.has(p))])];

const routePaths = [...routerSrc.matchAll(/path=["']([^"']+)["']/g)].map((m) => m[1]);
const relativeRouteSet = new Set(routePaths.filter((p) => !p.startsWith("/")));

const orphans = [];
for (const p of leafPaths) {
  if (p === "/sof") continue;
  const rel = p.replace(/^\/sof\//, "");
  if (!relativeRouteSet.has(rel)) {
    orphans.push({ menuPath: p, expectedRoute: rel });
  }
}

console.log(`Feuilles MENU_SOF (hors /sof) : ${leafPaths.filter((p) => p !== "/sof").length}`);
console.log(`Groupes (expanders, non contrôlés) : ${fromGroup.length}`);
console.log(`Routes relatives router.tsx : ${relativeRouteSet.size}`);
if (orphans.length === 0) {
  console.log("Orphelins (feuilles) : 0 — OK");
  process.exit(0);
}
console.log("Orphelins (feuilles) :");
for (const o of orphans) {
  console.log(`  ${o.menuPath}  (attendu path="${o.expectedRoute}")`);
}
process.exit(1);
