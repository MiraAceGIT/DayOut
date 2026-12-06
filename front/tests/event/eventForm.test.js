import assert from "node:assert/strict";
import { describe, it } from "node:test";
import { event } from "../fixtures.js";

globalThis.window = /** @type {Window & typeof globalThis} */ ({});
const { validateEventForm, toEventBody, changedFields, bodyOfEvent, toSlug } = await import("../../src/model/event/eventForm.js");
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
    assert.match(toSlug("Soirée d'été !"), /^soiree-d-ete-[a-z0-9]+$/);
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
    showAddressSuggestions() {},
  };
}

describe("formulaire d'evenement : controleur", () => {
  it("cree un brouillon avec un slug, envoie l'image puis revient a Mes evenements", async () => {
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
    assert.deepEqual(calls, [["save", null, "slug"], ["cover", "e1"]]);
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
  it("separe a venir et passes, confirme puis agit et relit", async () => {
    const calls = [];
    const view = {
      isReady: true, lists: null, handlers: null, error: "",
      showLoading() {}, endLoading() {}, showError(m) { this.error = m; }, confirm: () => true,
      showEvents(lists, handlers) { this.lists = lists; this.handlers = handlers; },
    };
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
    assert.deepEqual(calls, [["futur", "published"], ["futur", "deleted"]]);
  });
});
