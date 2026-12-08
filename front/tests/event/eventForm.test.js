import assert from "node:assert/strict";
import { describe, it } from "node:test";
import { event } from "../fixtures.js";

globalThis.window = /** @type {Window & typeof globalThis} */ ({});
const { validateEventForm, toEventBody, changedFields, bodyOfEvent } = await import("../../src/model/event/eventForm.js");
const { EventFormController } = await import("../../src/controller/event/EventFormController.js");
const { MyEventsController } = await import("../../src/controller/event/MyEventsController.js");
const { ApiError } = await import("../../src/core/api.js");
delete globalThis.window;

const NOW = new Date("2030-01-01T10:00:00Z");

/** @returns {import("../../src/model/event/eventForm.js").EventFormValues} */
function values(overrides = {}) {
  return {
    title: "Soirée de rentrée", description: "DJ set", categories: ["soiree"],
    startAt: "2030-05-01T20:00", endAt: "2030-05-02T02:00", addressLine: "28 rue X, 75002 Paris",
    position: { lat: 48.8689, lng: 2.341 }, capacity: "250", isOutdoor: false, schoolOnly: false,
    paid: false, price: "", externalTicketUrl: "", cover: null, ...overrides,
  };
}

describe("formulaire d'evenement : validation", () => {
  it("accepte un evenement complet", () => {
    assert.deepEqual(validateEventForm(values(), { now: NOW }), {});
  });

  it("refuse dates incoherentes, places, payant sans billetterie, image trop lourde", () => {
    const errors = validateEventForm(values({
      title: " ", categories: [], startAt: "2029-01-01T10:00", endAt: "2028-01-01T10:00", position: null, capacity: "0",
      paid: true, price: "-3", externalTicketUrl: "http://billets.fr",
      cover: /** @type {File} */ ({ type: "image/gif", size: 10 }),
    }), { now: NOW });
    assert.deepEqual(Object.keys(errors).sort(),
      ["addressLine", "capacity", "categories", "cover", "endAt", "externalTicketUrl", "price.amount", "startAt", "title"]);
  });
});

describe("formulaire d'evenement : corps envoye a l'API", () => {
  it("convertit dates en UTC, prix en chaine decimale, ecole du createur si reserve", () => {
    const body = toEventBody(values({ paid: true, price: "12,5", externalTicketUrl: "https://billets.fr", schoolOnly: true }), "school-1");
    assert.equal(body.price.amount, "12.50");
    assert.equal(body.restrictedSchoolId, "school-1");
    assert.match(String(body.startAt), /Z$/);
  });

  it("en modification, n'envoie que ce qui a change", () => {
    const original = event({ categories: [{ slug: "soiree", label: "Soirée" }] });
    const same = toEventBody(values({
      title: original.title, description: original.description, categories: ["soiree"],
      startAt: new Date(original.startAt).toISOString(), endAt: new Date(original.endAt).toISOString(),
      addressLine: original.addressLine ?? "", position: original.position, capacity: String(original.capacity),
      paid: true, price: "15", externalTicketUrl: "",
    }), null);
    same.startAt = new Date(original.startAt).toISOString();
    same.endAt = new Date(original.endAt).toISOString();
    assert.deepEqual(Object.keys(changedFields(same, bodyOfEvent(original, null))), []);
    assert.deepEqual(changedFields({ ...same, title: "Nouveau" }, bodyOfEvent(original, null)), { title: "Nouveau" });
  });
});

function formViewStub() {
  return {
    isReady: true, errors: null, error: "", shown: false,
    bind({ onSubmit }) { this.submit = onSubmit; }, async showForm() { this.shown = true; }, fill(e) { this.filled = e; },
    showLoading() {}, endLoading() {}, setBusy() {}, clearErrors() { this.errors = null; },
    showFieldErrors(errors) { this.errors = errors; }, showError(message) { this.error = message; },
    showAddressSuggestions() {}, async showSaved(e, created) { this.saved = { id: e.id, created }; },
  };
}

describe("formulaire d'evenement : controleur", () => {
  it("cree un brouillon (slug laisse au serveur), envoie l'image, affiche la fenetre puis revient a Mes evenements", async () => {
    const calls = [];
    const view = formViewStub();
    let went = "";
    const ctrl = new EventFormController({
      view, id: null, schoolId: null, go: (href) => { went = href; },
      api: {
        fetchCategories: async () => [{ slug: "soiree", label: "Soirée" }], fetchEvent: async () => null,
        save: async (id, body) => { calls.push(["save", id, body.slug ? "slug" : "no-slug"]); return event({ id: "e1" }); },
        uploadCover: async (id) => { calls.push(["cover", id]); return event(); },
        searchAddresses: async () => [],
      },
    });
    await ctrl.start();
    assert.equal(view.shown, true);
    await ctrl.submit(values({ cover: /** @type {File} */ ({ type: "image/png", size: 10 }) }));
    assert.deepEqual(calls, [["save", null, "no-slug"], ["cover", "e1"]]);
    assert.deepEqual(view.saved, { id: "e1", created: true }, "fenetre « Événement créé »");
    assert.match(went, /my-events$/);
  });

  it("modification : fenetre « Modifications enregistrées », et pas de retour tant qu'elle est ouverte", async () => {
    const view = formViewStub();
    let close = () => {};
    view.showSaved = (e, created) => { view.saved = { id: e.id, created }; return new Promise((resolve) => { close = resolve; }); };
    let went = "";
    const ctrl = new EventFormController({
      view, id: "e42", schoolId: null, go: (href) => { went = href; },
      api: { fetchCategories: async () => [], fetchEvent: async (id) => event({ id }),
        save: async (id) => event({ id }), uploadCover: async () => event(), searchAddresses: async () => [] },
    });
    await ctrl.start();
    const saving = ctrl.submit(values({ title: "Nouveau titre" }));
    await new Promise((resolve) => setTimeout(resolve, 0));
    assert.deepEqual(view.saved, { id: "e42", created: false });
    assert.equal(went, "", "reste sur le formulaire tant que la fenetre est ouverte");
    close();
    await saving;
    assert.match(went, /my-events$/);
  });

  it("modifie : lit l'evenement par son id, meme hors des 100 premiers ou s'il est a un autre (admin)", async () => {
    const view = formViewStub();
    const asked = [];
    const ctrl = new EventFormController({
      view, id: "e42", schoolId: null, go: () => {},
      api: { fetchCategories: async () => [], fetchEvent: async (id) => { asked.push(id); return event({ id }); },
        save: async () => event(), uploadCover: async () => event(), searchAddresses: async () => [] },
    });
    await ctrl.start();
    assert.deepEqual(asked, ["e42"]);
    assert.equal(view.filled.id, "e42");
  });

  it("affiche les erreurs du navigateur puis celles du serveur sous les champs", async () => {
    const view = formViewStub();
    const refused = new ApiError("invalid", { status: 422, code: "VALIDATION_ERROR", details: { restrictedSchoolId: "Must be your own school" } });
    const ctrl = new EventFormController({
      view, id: null, schoolId: "s1", go: () => {},
      api: { fetchCategories: async () => [], fetchEvent: async () => null, save: async () => { throw refused; },
        uploadCover: async () => event(), searchAddresses: async () => [] },
    });
    await ctrl.submit(values({ title: "" }));
    assert.deepEqual(Object.keys(view.errors), ["title"]);
    await ctrl.submit(values());
    assert.deepEqual(view.errors, { restrictedSchoolId: "Must be your own school" });
  });
});

describe("mes evenements", () => {
  /** @param {boolean} answer reponse de l'utilisateur a la fenetre */
  function myEventsView(answer) {
    return {
      isReady: true, lists: null, handlers: null, error: "", /** @type {string[]} */ asked: [], /** @type {string[]} */ done: [],
      showLoading() {}, endLoading() {}, showError(m) { this.error = m; },
      async confirmPublish(e) { this.asked.push(`publier ${e.id}`); return answer; },
      async confirmCancel(e) { this.asked.push(`annuler ${e.id}`); return answer; },
      async confirmDelete(e) { this.asked.push(`supprimer ${e.id}`); return answer; },
      showDone(action) { this.done.push(action); },
      showEvents(lists, handlers) { this.lists = lists; this.handlers = handlers; },
    };
  }

  it("separe a venir et passes, confirme par une fenetre puis agit, relit et l'annonce", async () => {
    const calls = [];
    const view = myEventsView(true);
    const events = [event({ id: "futur", endAt: "2030-06-01T00:00:00Z", status: "draft" }), event({ id: "passe", endAt: "2029-01-01T00:00:00Z" })];
    const ctrl = new MyEventsController({
      view, now: () => NOW,
      api: { fetchMine: async () => events, changeStatus: async (id, s) => { calls.push([id, s]); return event(); },
        remove: async (id) => { calls.push([id, "deleted"]); } },
    });
    await ctrl.start();
    assert.deepEqual(view.lists.upcoming.map((e) => e.id), ["futur"]);
    assert.deepEqual(view.lists.past.map((e) => e.id), ["passe"]);
    await view.handlers.onPublish(events[0]);
    await view.handlers.onDelete(events[0]);
    assert.deepEqual(view.asked, ["publier futur", "supprimer futur"]);
    assert.deepEqual(calls, [["futur", "published"], ["futur", "deleted"]]);
    assert.deepEqual(view.done, ["published", "deleted"]);
  });

  it("n'agit pas et ne relit pas si on garde l'evenement", async () => {
    const view = myEventsView(false);
    let reads = 0;
    const acted = [];
    const ctrl = new MyEventsController({
      view, now: () => NOW,
      api: { fetchMine: async () => { reads++; return [event({ id: "e1", status: "published" })]; },
        changeStatus: async (id, s) => { acted.push(s); return event(); }, remove: async () => { acted.push("deleted"); } },
    });
    await ctrl.start();
    await view.handlers.onCancel(event({ id: "e1" }));
    assert.deepEqual(view.asked, ["annuler e1"]);
    assert.deepEqual([acted, reads, view.done], [[], 1, []]);
  });

  it("refus de l'API : message d'erreur, pas de message de reussite", async () => {
    const view = myEventsView(true);
    const ctrl = new MyEventsController({
      view, now: () => NOW,
      api: { fetchMine: async () => [], changeStatus: async () => { throw new ApiError("non", { status: 409, code: "CONFLICT" }); },
        remove: async () => {} },
    });
    await ctrl.start();
    await view.handlers.onPublish(event({ id: "e1" }));
    assert.ok(view.error);
    assert.deepEqual(view.done, []);
  });
});
