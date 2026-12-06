import assert from "node:assert/strict";
import { readdirSync, readFileSync } from "node:fs";
import path from "node:path";
import { describe, it } from "node:test";
import { fileURLToPath } from "node:url";

const SRC = fileURLToPath(new URL("../src/", import.meta.url));

function filesIn(dir) {
  return readdirSync(path.join(SRC, dir), { withFileTypes: true, recursive: true })
    .filter((entry) => entry.isFile() && entry.name.endsWith(".js"))
    .map((entry) => path.join(entry.parentPath, entry.name));
}

function importsOf(file) {
  const source = readFileSync(file, "utf8");
  return [...source.matchAll(/^\s*(?:import|export)\s[^;]*?from\s+["']([^"']+)["']/gm)]
    .map((match) => match[1])
    .filter((spec) => spec.startsWith("."))
    .map((spec) => path.relative(SRC, path.resolve(path.dirname(file), spec)).split(path.sep).join("/"));
}

function violations(dir, isForbidden) {
  return filesIn(dir).flatMap((file) => importsOf(file)
    .filter((target) => isForbidden(target, file))
    .map((target) => `${path.relative(SRC, file).split(path.sep).join("/")} -> ${target}`));
}

describe("architecture", () => {
  it("core/ et shared/ n'importent pas l'application", () => {
    const app = /^(app|pages|controller|view|model)\//;
    assert.deepEqual([...violations("core", (t) => app.test(t)), ...violations("shared", (t) => app.test(t))], []);
  });

  it("model/ n'importe ni la vue, ni les controleurs, ni le DOM", () => {
    assert.deepEqual(violations("model", (t) => /^(app|pages|controller|view)\//.test(t) || t === "shared/dom.js"), []);
  });

  it("model/common/ n'importe aucune feature", () => {
    assert.deepEqual(violations("model/common", (t) => t.startsWith("model/") && !t.startsWith("model/common/")), []);
  });

  it("une view n'importe ni model/, ni core/api.js, ni controleur, ni app/ ou pages/", () => {
    assert.deepEqual(violations("view", (t) => /^(model|controller|app|pages)\//.test(t) || t === "core/api.js"), []);
  });

  it("un controleur recoit sa view (pages/) : il n'importe ni view/, ni app/, ni pages/", () => {
    assert.deepEqual(violations("controller", (t) => /^(view|app|pages)\//.test(t)), []);
  });

  it("les ressources de model/ ne dependent pas les unes des autres en boucle", () => {
    const featureOf = (file) => path.relative(path.join(SRC, "model"), file).split(path.sep)[0];
    /** @type {Map<string, Set<string>>} */
    const graph = new Map();
    for (const file of filesIn("model")) {
      const from = featureOf(file);
      for (const target of importsOf(file).filter((t) => t.startsWith("model/"))) {
        const to = target.split("/")[1];
        if (to !== from) graph.set(from, (graph.get(from) ?? new Set()).add(to));
      }
    }
    const cycles = [];
    const visit = (node, trail) => {
      if (trail.includes(node)) return cycles.push([...trail.slice(trail.indexOf(node)), node].join(" -> "));
      for (const next of graph.get(node) ?? []) visit(next, [...trail, node]);
    };
    for (const node of graph.keys()) visit(node, []);
    assert.deepEqual(cycles, []);
  });
});
