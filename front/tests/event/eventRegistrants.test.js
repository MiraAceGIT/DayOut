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
const { registrantsCsv, registrantsFileName, registrantsSummary, ticketingSummary } = await import("../../src/view/event/registrantsPresenter.js");
const { accessDecision } = await import("../../src/model/session/access.js");
const { toEvent } = await import("../../src/model/event/eventMapper.js");
const { ROUTES } = await import("../../src/app/appRoutes.js");
const { mountEventRegistrants } = await import("../../src/pages/event/eventRegistrants.js");
const { ApiError } = await import("../../src/core/api.js");
delete globalThis.window;

const ID = "d5770000-0000-0000-0000-000000000001";
/** @type {import("../../src/model/eventRegistration/eventRegistration.js").Registrant} */
const ada = { id: "r1", firstName: "Ada", lastName: "Lovelace", school: "ISEP", registeredAt: "2026-12-09T09:00:00+00:00", presence: null };
/** @type {import("../../src/model/eventRegistration/eventRegistration.js").Registrant} */
const alan = { id: "r2", firstName: "Alan", lastName: "Turing", school: null, registeredAt: "2026-12-10T10:00:00+00:00", presence: null };
const freeEvent = (overrides = {}) => toEvent(eventDto({ id: ID, slug: "soiree-jeux", capacity: 30, registeredCount: 2,
  price: { amount: "0.00", currency: "EUR" }, isPaid: false, externalTicketUrl: null, ...overrides }));
/** Avant l'evenement. */
const registrants = () => ({ event: freeEvent(), presenceRecorded: false, items: [ada, alan] });
/** Apres l'evenement : Ada scannee a l'entree, Alan absent. */
const ended = () => ({ event: freeEvent(), presenceRecorded: true,
  items: [{ ...ada, presence: /** @type {const} */ ("present") }, { ...alan, presence: /** @type {const} */ ("absent") }] });

/** Texte rendu d'un noeud (chaines et enfants). @param {any} node @returns {string} */
function text(node) {
  return typeof node === "string" ? node : node.textContent + node.children.map(text).join("");
}

function setupView() {
  const ids = ["registrants-title", "registrants-when", "registrants-count", "registrants-status", "registrants-error",
    "registrants-paid", "registrants-paid-stats", "registrants-table", "registrants-head", "registrants-rows", "registrants-export"];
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
  it("page reservee au createur ou a un admin, ouverte depuis « Mes evenements »", () => {
    const access = ROUTES.find((r) => r.path === "/event-registrants")?.access;
    assert.equal(access, "creatorOrAdmin");
    assert.deepEqual(["creator", "admin", "participant"].map((role) => accessDecision(access, { role })), ["allow", "allow", "forbidden"]);
    assert.equal(accessDecision(access, null), "login");
  });

  it("lit GET /v1/events/{id}/registrations : evenement complet, presence et inscrits", async (t) => {
    t.mock.method(globalThis, "fetch", async (/** @type {string} */ url) => {
      assert.equal(new URL(url).pathname, `/v1/events/${ID}/registrations`);
      return Response.json({ data: { event: eventDto({ id: ID, registeredCount: 2 }), presenceRecorded: true,
        items: [{ ...ada, presence: "present", extra: "ignore" }] } });
    });
    const result = await fetchEventRegistrants(ID);
    assert.deepEqual([result.event.id, result.event.registeredCount, result.presenceRecorded], [ID, 2, true]);
    assert.deepEqual(result.items, [{ ...ada, presence: "present" }]);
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
  it("avant l'evenement : nom, prenom, ecole, date d'inscription, sans colonne de presence", () => {
    const { view, els } = setupView();
    view.showLoading();
    assert.equal(els["registrants-status"].textContent, "Chargement des inscrits…");
    view.showRegistrants(registrants());
    view.endLoading();
    assert.match(els["registrants-title"].textContent, /^Inscrits — /);
    assert.equal(els["registrants-count"].textContent, "2 inscrits / 30 places");
    assert.deepEqual(els["registrants-head"].children.map(text), ["Nom", "Prénom", "École", "Inscrit le"]);
    const rows = els["registrants-rows"].children.map((tr) => tr.children.map(text));
    assert.deepEqual(rows.map((r) => [r[0], r[1], r[2], r.length]), [["Lovelace", "Ada", "ISEP", 4], ["Turing", "Alan", "—", 4]]);
    assert.match(rows[0][3], /2026/);
    assert.deepEqual([els["registrants-table"].hidden, els["registrants-export"].hidden, els["registrants-paid"].hidden], [false, false, true]);
  });

  it("apres l'evenement : colonne Présence et nombre de presents", () => {
    const { view, els } = setupView();
    view.showRegistrants(ended());
    assert.equal(els["registrants-count"].textContent, "2 inscrits / 30 places · 1 présent");
    assert.equal(els["registrants-head"].children.map(text).at(-1), "Présence");
    assert.deepEqual(els["registrants-rows"].children.map((tr) => text(tr.children.at(-1))), ["Présent", "Absent"]);
  });

  it("evenement payant : clics billetterie et participants estimes a la place de la liste", () => {
    const { view, els } = setupView();
    const paid = toEvent(eventDto({ id: ID, isPaid: true }));
    view.showRegistrants({ event: Object.assign(paid, { ticketClicksCount: 36, participationsEstimees: 18 }), presenceRecorded: false, items: [] });
    assert.equal(els["registrants-paid"].hidden, false);
    assert.equal(els["registrants-paid-stats"].textContent, "36 clics vers la billetterie · environ 18 participants estimés");
    assert.deepEqual([els["registrants-table"].hidden, els["registrants-export"].hidden, els["registrants-count"].textContent], [true, true, ""]);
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
    t.mock.method(globalThis, "fetch", async () => Response.json({ data: { event: eventDto({ id: ID }), presenceRecorded: false, items: [ada] } }));
    const { view, els } = setupView();
    const root = /** @type {any} */ ({ querySelector: (/** @type {string} */ sel) => els[sel.slice(1)] ?? null });
    await mountEventRegistrants(/** @type {any} */ ({ root, signal: new AbortController().signal, params: new URLSearchParams({ id: ID }) }));
    assert.equal(view.isReady, true);
    assert.equal(new EventRegistrantsView(/** @type {any} */ ({ querySelector: () => null })).isReady, false);
  });
});

describe("export CSV et textes", () => {
  it("avant l'evenement : 4 colonnes, separateur ; et BOM pour Excel", () => {
    const csv = registrantsCsv([ada, alan], false);
    assert.equal(csv.charCodeAt(0), 0xfeff);
    const lines = csv.slice(1).split("\r\n");
    assert.equal(lines[0], "Nom;Prénom;École;Inscrit le");
    assert.match(lines[1], /^Lovelace;Ada;ISEP;.*2026/);
    assert.match(lines[2], /^Turing;Alan;;/);
    assert.equal(lines[3], "");
  });

  it("apres l'evenement : colonne Présence", () => {
    const lines = registrantsCsv(ended().items, true).slice(1).split("\r\n");
    assert.equal(lines[0], "Nom;Prénom;École;Inscrit le;Présence");
    assert.deepEqual([lines[1].split(";").at(-1), lines[2].split(";").at(-1)], ["Présent", "Absent"]);
  });

  it("protege des formules de tableur et echappe separateurs et guillemets", () => {
    const csv = registrantsCsv([{ ...ada, lastName: "=HYPERLINK(\"x\")", firstName: "Jean;Paul", school: "+33" }], false);
    const line = csv.split("\r\n")[1];
    assert.ok(line.startsWith("\"'=HYPERLINK(\"\"x\"\")\";\"Jean;Paul\";'+33;"), line);
  });

  it("nomme le fichier d'apres l'evenement", () => {
    assert.equal(registrantsFileName({ slug: "soiree-jeux" }), "inscrits-soiree-jeux.csv");
    assert.equal(registrantsFileName({ slug: "" }), "inscrits-evenement.csv");
  });

  it("compteurs au singulier et capacite illimitee ; billetterie en attente de SCRUM-76", () => {
    const one = freeEvent({ capacity: null, registeredCount: 1 });
    assert.equal(registrantsSummary(one, [{ ...ada, presence: "absent" }], true), "1 inscrit · 0 présent");
    const paid = toEvent(eventDto({ isPaid: true }));
    assert.equal(ticketingSummary(paid), "Statistiques de billetterie bientôt disponibles.");
    assert.equal(ticketingSummary(Object.assign(paid, { ticketClicksCount: 1, participationsEstimees: 0.5 })),
      "1 clic vers la billetterie · environ 1 participant estimé");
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
