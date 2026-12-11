import assert from "node:assert/strict";
import { describe, it } from "node:test";
import { event } from "../fixtures.js";

globalThis.window = /** @type {Window & typeof globalThis} */ ({});
const { ApiError } = await import("../../src/core/api.js");
const { MyRegistrationsController } = await import("../../src/controller/event/MyRegistrationsController.js");
delete globalThis.window;

/** @param {string} id */
const registrationOf = (id) => ({ id: `r-${id}`, status: "registered", registeredAt: "2030-01-10T09:00:00+00:00",
  checkInToken: "3f9a1c0b77de0a419b2ec5f04d18e6a3", event: event({ id }) });

function viewStub({ isReady = true } = {}) {
  return {
    isReady, loading: false, shown: /** @type {string[] | null} */ (null), error: "",
    showLoading() { this.loading = true; this.error = ""; },
    endLoading() { this.loading = false; },
    showError(message) { this.error = message; },
    showRegistrations(registrations) { this.shown = registrations.map((r) => r.event.id); },
  };
}

describe("mes evenements a venir", () => {
  it("affiche mes inscriptions dans l'ordre de l'API (la plus proche d'abord) et transmet le signal", async () => {
    const view = viewStub();
    const controller = new AbortController();
    let received;
    await new MyRegistrationsController({
      view, fetchUpcoming: async ({ signal } = {}) => { received = signal; return [registrationOf("e1"), registrationOf("e2")]; },
    }).start({ signal: controller.signal });
    assert.deepEqual(view.shown, ["e1", "e2"]);
    assert.equal(received, controller.signal);
    assert.equal(view.loading, false, "chargement termine");
  });

  it("aucune inscription : liste vide (la vue affiche le message et le lien vers les evenements)", async () => {
    const view = viewStub();
    await new MyRegistrationsController({ view, fetchUpcoming: async () => [] }).start();
    assert.deepEqual(view.shown, []);
    assert.equal(view.error, "");
  });

  it("panne de l'API : message d'erreur, rien d'affiche", async () => {
    const view = viewStub();
    const failure = new ApiError("down", { status: 503, code: "SERVICE_UNAVAILABLE" });
    await new MyRegistrationsController({ view, fetchUpcoming: async () => { throw failure; } }).start();
    assert.equal(view.shown, null);
    assert.ok(view.error);
    assert.equal(view.loading, false);
  });

  it("page quittee pendant le chargement : la reponse tardive est ignoree", async () => {
    const view = viewStub();
    const controller = new AbortController();
    const loading = new MyRegistrationsController({
      view, fetchUpcoming: async () => { controller.abort(); return [registrationOf("e1")]; },
    }).start({ signal: controller.signal });
    await loading;
    assert.equal(view.shown, null);
  });

  it("page sans ses elements : n'appelle pas l'API", async () => {
    let calls = 0;
    await new MyRegistrationsController({ view: viewStub({ isReady: false }), fetchUpcoming: async () => { calls++; return []; } }).start();
    assert.equal(calls, 0);
  });
});
