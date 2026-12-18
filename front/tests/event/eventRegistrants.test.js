import assert from "node:assert/strict";
import { describe, it } from "node:test";
import { eventDto } from "../fixtures.js";

// Faux DOM minimal (comme addressSearchView.test.js) : la page des inscrits sans navigateur.
class FakeNode {}
class FakeElement extends FakeNode {
  constructor(tag = "div") {
    super();
    this.tagName = tag.toUpperCase();
    /** @type {Record<string, string>} */
    this.attributes = {};
    /** @type {any[]} */
    this.children = [];
    /** @type {Record<string, string>} */
    this.dataset = {};
    this.className = "";
    this.hidden = false;
    this.textContent = "";
    this.href = "";
    this.download = "";
    this.clicked = 0;
    this.removed = false;
    /** @type {Record<string, (event: any) => void>} */
    this.listeners = {};
  }
  setAttribute(name, value) { this.attributes[name] = String(value); }
  getAttribute(name) { return this.attributes[name] ?? null; }
  append(...nodes) { this.children.push(...nodes); }
  replaceChildren(...nodes) { this.children = nodes; }
  addEventListener(type, fn) { this.listeners[type] = fn; }
  click() { this.clicked += 1; }
  remove() { this.removed = true; }
}

globalThis.Node = /** @type {any} */ (FakeNode);
const body = new FakeElement("body");
globalThis.document = /** @type {any} */ ({ baseURI: "https://dayout.example/", body, createElement: (tag) => new FakeElement(tag) });
globalThis.window = /** @type {Window & typeof globalThis} */ ({});
const { fetchEventRegistrants } = await import("../../src/model/eventRegistration/eventRegistrationService.js");
const { EventRegistrantsController } = await import("../../src/controller/event/EventRegistrantsController.js");
const { EventRegistrantsView } = await import("../../src/view/event/EventRegistrantsView.js");
const { MyEventsView } = await import("../../src/view/event/MyEventsView.js");
const { registrantsCsv, registrantsFileName, registrantStatusLabel } = await import("../../src/view/event/registrantsPresenter.js");
const { toEvent } = await import("../../src/model/event/eventMapper.js");
const { ROUTES } = await import("../../src/app/appRoutes.js");
const { mountEventRegistrants } = await import("../../src/pages/event/eventRegistrants.js");
const { ApiError } = await import("../../src/core/api.js");
delete globalThis.window;

const ID = "d5770000-0000-0000-0000-000000000001";
const ada = { id: "r1", firstName: "Ada", lastName: "Lovelace", school: "ISEP", status: "registered", registeredAt: "2026-12-09T09:00:00+00:00" };
const alan = { id: "r2", firstName: "Alan", lastName: "Turing", school: null, status: "attended", registeredAt: "2026-12-10T10:00:00+00:00" };
const registrants = () => ({ event: toEvent(eventDto({ id: ID, slug: "soiree-jeux", capacity: 30, registeredCount: 2 })), items: [ada, alan] });

/** Texte rendu d'un noeud (chaines et enfants). @param {any} node @returns {string} */
function text(node) {
  return typeof node === "string" ? node : node.textContent + node.children.map(text).join("");
}

function setupView() {
  const ids = ["registrants-title", "registrants-when", "registrants-count", "registrants-status", "registrants-error",
    "registrants-table", "registrants-rows", "registrants-export"];
  /** @type {Record<string, any>} */
  const els = Object.fromEntries(ids.map((id) => [id, new FakeElement()]));
  const view = new EventRegistrantsView(/** @type {any} */ ({ querySelector: (/** @type {string} */ sel) => els[sel.slice(1)] ?? null }));
  return { els, view };
}

function viewStub() {
  return {
    isReady: true, shown: /** @type {any} */ (null), exported: /** @type {any} */ (null), error: "", loading: 0,
    bind(handlers) { this.handlers = handlers; },
    showLoading() { this.loading += 1; }, endLoading() {},
    showError(message) { this.error = message; },
    showRegistrants(data) { this.shown = data; },
    exportCsv(data) { this.exported = data; },
  };
}

describe("suivi des inscrits (SCRUM-77)", () => {
  it("est une page createur, ouverte depuis « Mes evenements »", () => {
    assert.equal(ROUTES.find((r) => r.path === "/event-registrants")?.access, "creator");
  });

  it("lit GET /v1/events/{id}/registrations et garde l'evenement complet", async (t) => {
    t.mock.method(globalThis, "fetch", async (/** @type {string} */ url) => {
      assert.equal(new URL(url).pathname, `/v1/events/${ID}/registrations`);
      return Response.json({ data: { event: eventDto({ id: ID, registeredCount: 2 }), items: [{ ...ada, extra: "ignore" }] } });
    });
    const result = await fetchEventRegistrants(ID);
    assert.equal(result.event.id, ID);
    assert.equal(result.event.registeredCount, 2);
    assert.deepEqual(result.items, [ada]);
  });

  it("refuse une reponse sans liste", async (t) => {
    t.mock.method(globalThis, "fetch", async () => Response.json({ data: { event: eventDto() } }));
    await assert.rejects(fetchEventRegistrants(ID), TypeError);
  });

  it("charge les inscrits de l'evenement demande et exporte la liste affichee", async () => {
    const view = viewStub();
    const calls = /** @type {string[]} */ ([]);
    const data = registrants();
    const ctrl = new EventRegistrantsController({ view, id: ID, fetchRegistrants: async (id) => { calls.push(id); return data; } });
    await ctrl.start();
    assert.deepEqual(calls, [ID]);
    assert.equal(view.shown, data);
    view.handlers.onExport();
    assert.equal(view.exported, data);
  });

  it("sans ?id= : erreur sans appel a l'API ; une liste vide ne s'exporte pas", async () => {
    const view = viewStub();
    let called = false;
    await new EventRegistrantsController({ view, id: null, fetchRegistrants: async () => { called = true; return registrants(); } }).start();
    assert.equal(view.error, "Événement introuvable.");
    assert.equal(called, false);

    const empty = viewStub();
    const ctrl = new EventRegistrantsController({ view: empty, id: ID, fetchRegistrants: async () => ({ ...registrants(), items: [] }) });
    await ctrl.start();
    empty.handlers.onExport();
    assert.equal(empty.exported, null);
  });

  it("affiche le refus de l'API (evenement d'un autre createur) comme une erreur de chargement", async () => {
    const view = viewStub();
    const forbidden = new ApiError("forbidden", { status: 403, code: "EVENT_FORBIDDEN" });
    await new EventRegistrantsController({ view, id: ID, fetchRegistrants: async () => { throw forbidden; } }).start();
    assert.equal(view.error, "Vous n'avez pas les droits nécessaires pour cette action.");
    assert.equal(view.shown, null);
  });
});

describe("page des inscrits", () => {
  it("affiche l'evenement, le compteur de places et une ligne par inscrit", () => {
    const { view, els } = setupView();
    view.showLoading();
    assert.equal(els["registrants-status"].textContent, "Chargement des inscrits…");
    view.showRegistrants(registrants());
    view.endLoading();
    assert.match(els["registrants-title"].textContent, /^Inscrits — /);
    assert.equal(els["registrants-count"].textContent, "2 inscrits / 30 places");
    const rows = els["registrants-rows"].children.map((tr) => tr.children.map(text));
    assert.deepEqual(rows.map((r) => [r[0], r[1], r[2], r[4]]), [["Lovelace", "Ada", "ISEP", "Inscrit"], ["Turing", "Alan", "—", "Présent"]]);
    assert.match(rows[0][3], /2026/);
    assert.equal(els["registrants-table"].hidden, false);
    assert.equal(els["registrants-export"].hidden, false);
    assert.equal(els["registrants-status"].textContent, "");
  });

  it("dit quand personne n'est inscrit, sans tableau ni export", () => {
    const { view, els } = setupView();
    view.showRegistrants({ ...registrants(), items: [] });
    assert.equal(els["registrants-status"].textContent, "Personne n'est encore inscrit à cet événement.");
    assert.equal(els["registrants-table"].hidden, true);
    assert.equal(els["registrants-export"].hidden, true);
  });

  it("relaie le clic sur l'export, et affiche les erreurs", () => {
    const { view, els } = setupView();
    let exported = 0;
    view.bind({ onExport: () => { exported += 1; } });
    els["registrants-export"].listeners.click();
    assert.equal(exported, 1);
    view.showError("Événement introuvable.");
    assert.equal(els["registrants-error"].textContent, "Événement introuvable.");
    assert.equal(els["registrants-export"].hidden, true);
  });

  it("telecharge le CSV par un lien temporaire, puis libere l'URL", (t) => {
    const blobs = /** @type {any[]} */ ([]);
    t.mock.method(URL, "createObjectURL", (/** @type {Blob} */ blob) => { blobs.push(blob); return "blob:inscrits"; });
    const revoke = t.mock.method(URL, "revokeObjectURL", () => {});
    const { view } = setupView();
    view.exportCsv(registrants());
    const link = body.children.at(-1);
    assert.deepEqual([link.href, link.download, link.clicked, link.removed], ["blob:inscrits", "inscrits-soiree-jeux.csv", 1, true]);
    assert.equal(blobs[0].type, "text/csv;charset=utf-8");
    assert.deepEqual(revoke.mock.calls[0].arguments, ["blob:inscrits"]);
  });
});

describe("montage de la page", () => {
  it("lit ?id= et affiche les inscrits ; une page incomplete ne fait rien", async (t) => {
    t.mock.method(globalThis, "fetch", async () => Response.json({ data: { event: eventDto({ id: ID }), items: [ada] } }));
    const { view, els } = setupView();
    const root = /** @type {any} */ ({ querySelector: (/** @type {string} */ sel) => els[sel.slice(1)] ?? null });
    await mountEventRegistrants(/** @type {any} */ ({ root, signal: new AbortController().signal, params: new URLSearchParams({ id: ID }) }));
    assert.equal(els["registrants-rows"].children.length, 1);
    assert.equal(view.isReady, true);
    assert.equal(new EventRegistrantsView(/** @type {any} */ ({ querySelector: () => null })).isReady, false);
  });
});

describe("export CSV des inscrits", () => {
  it("memes colonnes et libelles que le tableau, separateur ; et BOM pour Excel", () => {
    const csv = registrantsCsv([ada, alan]);
    assert.equal(csv.charCodeAt(0), 0xfeff);
    const lines = csv.slice(1).split("\r\n");
    assert.equal(lines[0], "Nom;Prénom;École;Inscrit le;Statut");
    assert.match(lines[1], /^Lovelace;Ada;ISEP;.*2026.*;Inscrit$/);
    assert.match(lines[2], /^Turing;Alan;;.*;Présent$/);
    assert.equal(lines[3], "");
  });

  it("protege des formules de tableur et echappe separateurs et guillemets", () => {
    const csv = registrantsCsv([{ ...ada, lastName: "=HYPERLINK(\"x\")", firstName: "Jean;Paul", school: "+33" }]);
    const line = csv.split("\r\n")[1];
    assert.ok(line.startsWith("\"'=HYPERLINK(\"\"x\"\")\";\"Jean;Paul\";'+33;"), line);
  });

  it("nomme le fichier d'apres l'evenement, et garde un statut inconnu tel quel", () => {
    assert.equal(registrantsFileName({ slug: "soiree-jeux" }), "inscrits-soiree-jeux.csv");
    assert.equal(registrantsFileName({ slug: "" }), "inscrits-evenement.csv");
    assert.equal(registrantStatusLabel("no_show"), "Absent");
    assert.equal(registrantStatusLabel("other"), "other");
  });
});

describe("lien « Voir les inscrits » dans Mes evenements", () => {
  it("present pour un evenement publie, annule ou passe, absent pour un brouillon", (t) => {
    t.mock.method(console, "warn", () => {}); // hors navigateur, routeUrl donne des liens file:// que h() refuse
    const view = new MyEventsView(/** @type {any} */ ({ querySelector: () => new FakeElement() }));
    const handlers = { onPublish() {}, onCancel() {}, onDelete() {} };
    const labels = (/** @type {string} */ status, past = false) =>
      /** @type {any} */ (view.item(toEvent(eventDto({ status })), handlers, past)).children[1].children.filter(Boolean).map(text);
    for (const status of ["published", "cancelled", "archived"]) assert.ok(labels(status).includes("Voir les inscrits"), status);
    assert.ok(labels("published", true).includes("Voir les inscrits"), "evenement passe");
    assert.ok(!labels("draft").includes("Voir les inscrits"));
  });
});
