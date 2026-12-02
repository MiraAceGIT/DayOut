import assert from "node:assert/strict";
import { describe, it } from "node:test";

globalThis.window = /** @type {Window & typeof globalThis} */ ({});
const { EventRegistrationsController } = await import("../../src/controller/event/EventRegistrationsController.js");
const { fetchEventRegistrations } = await import("../../src/model/services/eventRegistrationsService.js");
const { toEventRegistrations } = await import("../../src/model/mappers/event/eventRegistrationsMapper.js");
const { PRESENCE_LABELS, presenceLabel, registrationsCsvName, registrationsCsvRows, showsPresence } = await import("../../src/model/domain/event/eventRegistrations.js");
const messages = await import("../../src/view/event/registrations/eventRegistrationsMessages.js");
const { CSV_BOM, toCsv } = await import("../../src/shared/csv.js");
const { ApiError } = await import("../../src/core/api.js");
delete globalThis.window;

/** @type {import("../../src/model/dto/eventRegistrationsDto.js").EventRegistrationsDto} */
const dto = {
  event_id: 8, title: "Soirée Halloween EPITA", status: "archived", start_at: "2026-10-10T19:00:00+00:00", end_at: "2026-10-11T00:00:00+00:00",
  ended: true, is_paid: false, registered_count: 2, capacity: 150, ticket_clicks: null, estimated_participants: null,
  registrations: [
    { last_name: "Martin", first_name: "Léo", school: "ISEP", registered_at: "2026-09-28T13:00:00+00:00", presence: "absent" },
    { last_name: "Rousseau", first_name: "Inès", school: null, registered_at: "2026-09-25T08:00:00+00:00", presence: "present" },
  ],
};
const page = toEventRegistrations(dto);
/** @param {Partial<typeof page>} changes */
const pageWith = (changes) => ({ ...page, ...changes });

describe("Suivi des inscrits : modèle", () => {
  it("convertit la réponse de l'API", () => {
    assert.deepEqual(page, {
      eventId: 8, title: "Soirée Halloween EPITA", status: "archived", startAt: "2026-10-10T19:00:00+00:00", endAt: "2026-10-11T00:00:00+00:00",
      ended: true, isPaid: false, registeredCount: 2, capacity: 150, ticketClicks: null, estimatedParticipants: null,
      registrations: [
        { lastName: "Martin", firstName: "Léo", school: "ISEP", registeredAt: "2026-09-28T13:00:00+00:00", presence: "absent" },
        { lastName: "Rousseau", firstName: "Inès", school: null, registeredAt: "2026-09-25T08:00:00+00:00", presence: "present" },
      ],
    });
  });

  it("remplace un champ facultatif absent par null et une liste absente par une liste vide", () => {
    const sparse = toEventRegistrations(/** @type {any} */ ({ ...dto, capacity: undefined, ticket_clicks: undefined,
      estimated_participants: undefined, registrations: undefined }));
    assert.deepEqual([sparse.capacity, sparse.ticketClicks, sparse.estimatedParticipants, sparse.registrations], [null, null, null, []]);
    const row = toEventRegistrations(/** @type {any} */ ({ ...dto, registrations: [{ last_name: "A", first_name: "B", registered_at: "x" }] }));
    assert.deepEqual([row.registrations[0].school, row.registrations[0].presence], [null, null]);
  });

  it("n'affiche la présence que pour un événement gratuit terminé et non annulé", () => {
    assert.equal(showsPresence(page), true);
    assert.equal(showsPresence(pageWith({ ended: false })), false);
    assert.equal(showsPresence(pageWith({ isPaid: true })), false);
    assert.equal(showsPresence(pageWith({ status: "cancelled" })), false);
    assert.deepEqual(PRESENCE_LABELS, { present: "Présent", absent: "Absent" });
    assert.deepEqual([presenceLabel("present"), presenceLabel("absent"), presenceLabel(null)], ["Présent", "Absent", "—"]);
  });
});

describe("Suivi des inscrits : export CSV", () => {
  it("écrit un CSV pour Excel : point-virgule, CRLF, guillemets doublés", () => {
    assert.equal(toCsv([["a", "b"], ["c;d", 'il dit "oui"'], ["ligne\ncoupée", null], [undefined, 3]]),
      'a;b\r\n"c;d";"il dit ""oui"""\r\n"ligne\ncoupée";\r\n;3\r\n');
    assert.equal(CSV_BOM, "﻿");
  });

  it("neutralise une cellule qui serait lue comme une formule", () => {
    for (const value of ["=HYPERLINK(\"http://x\")", "+33", "-1", "@SUM(A1)", "\tx", "\rx"]) {
      const cell = toCsv([[value]]).replace(/\r\n$/, "").replace(/^"|"$/g, "");
      assert.ok(cell.startsWith("'"), JSON.stringify(value));
    }
    assert.equal(toCsv([["Martin"]]), "Martin\r\n");
  });

  it("reprend les colonnes du tableau, présence comprise après l'événement", () => {
    assert.deepEqual(registrationsCsvRows(page), [
      ["Nom", "Prénom", "École", "Date d'inscription", "Présence"],
      ["Martin", "Léo", "ISEP", "28/09/2026 15:00", "Absent"],
      ["Rousseau", "Inès", "", "25/09/2026 10:00", "Présent"],
    ]);
    assert.deepEqual(registrationsCsvRows(pageWith({ ended: false })).map((row) => row.length), [4, 4, 4], "sans colonne présence avant la fin");
    assert.deepEqual(registrationsCsvRows(pageWith({ status: "cancelled" })).map((row) => row.length), [4, 4, 4], "ni pour un événement annulé");
    const missing = pageWith({ registrations: [{ ...page.registrations[0], presence: null }] });
    assert.deepEqual(registrationsCsvRows(missing)[1], ["Martin", "Léo", "ISEP", "28/09/2026 15:00", "—"], "une cellule par ligne : colonnes alignées");
    assert.deepEqual(registrationsCsvRows(pageWith({ isPaid: true, registrations: [] })), [["Nom", "Prénom", "École", "Date d'inscription"]]);
  });

  it("nomme le fichier d'après l'événement, sans accents ni caractères spéciaux", () => {
    assert.equal(registrationsCsvName(page), "inscrits-8-soiree-halloween-epita.csv");
    assert.equal(registrationsCsvName(pageWith({ title: "!!!" })), "inscrits-8.csv");
    assert.equal(registrationsCsvName(pageWith({ title: "a".repeat(100) })).length, "inscrits-8-.csv".length + 60);
  });
});

describe("Suivi des inscrits : messages", () => {
  it("affiche « X inscrits / Y places », au singulier comme au pluriel, ou des places illimitées", () => {
    assert.equal(messages.registrationsCounter(page), "2 inscrits / 150 places");
    assert.equal(messages.registrationsCounter(pageWith({ registeredCount: 1, capacity: 1 })), "1 inscrit / 1 place");
    assert.equal(messages.registrationsCounter(pageWith({ registeredCount: 0, capacity: null })), "0 inscrit · places illimitées");
  });

  it("résume la billetterie d'un événement payant", () => {
    assert.equal(messages.ticketSummary(page), "");
    assert.equal(messages.ticketSummary(pageWith({ isPaid: true, ticketClicks: 3, estimatedParticipants: 2 })),
      "3 clics vers la billetterie · environ 2 participants estimés (1 clic = 0,5 participant)");
    assert.equal(messages.ticketSummary(pageWith({ isPaid: true, ticketClicks: 1, estimatedParticipants: 1 })),
      "1 clic vers la billetterie · environ 1 participant estimé (1 clic = 0,5 participant)");
    assert.equal(messages.ticketSummary(pageWith({ isPaid: true, ticketClicks: 0, estimatedParticipants: null })),
      "0 clic vers la billetterie · environ 0 participant estimé (1 clic = 0,5 participant)");
  });

  it("explique d'où vient la présence selon le cas", () => {
    assert.match(messages.registrationsStatus(pageWith({ status: "cancelled", isPaid: true })), /^Événement annulé/);
    assert.match(messages.registrationsStatus(pageWith({ isPaid: true })), /^Événement payant/);
    assert.match(messages.registrationsStatus(page), /^Événement terminé/);
    assert.match(messages.registrationsStatus(pageWith({ ended: false })), /une fois l'événement terminé/);
    assert.equal(messages.registeredAtLabel("2026-09-28T13:00:00+00:00"), "28/09/2026 15:00");
    for (const text of [messages.EMPTY_REGISTRATIONS, messages.NO_SCHOOL, messages.FORBIDDEN_MESSAGE, messages.NOT_FOUND_MESSAGE]) assert.ok(text);
  });
});

describe("Suivi des inscrits : API", () => {
  it("lit les inscrits de l'événement sur sa route", async (t) => {
    t.mock.method(globalThis, "fetch", async (url, options) => {
      assert.equal(new URL(url).pathname, "/events/8/registrations");
      assert.equal(options.method, "GET");
      return Response.json({ data: dto });
    });
    assert.deepEqual(await fetchEventRegistrations(8), page);
  });

  it("encode l'identifiant : impossible de viser une autre route", async (t) => {
    t.mock.method(globalThis, "fetch", async (url) => {
      assert.equal(new URL(url).pathname, "/events/..%2Ffaq/registrations");
      return Response.json({ data: dto });
    });
    await fetchEventRegistrations("../faq");
  });
});

function viewStub() {
  return {
    isReady: true, page: null, forbidden: false, notFound: false, error: "", loading: 0, files: /** @type {Array<[string, string]>} */ ([]),
    retry: () => {}, export: () => {},
    bind({ onRetry, onExport }) { this.retry = onRetry; this.export = onExport; },
    showLoading() { this.loading++; }, endLoading() {},
    showError(message) { this.error = message; },
    showRegistrations(value) { this.page = value; },
    showForbidden() { this.forbidden = true; },
    showNotFound() { this.notFound = true; },
    download(name, content) { this.files.push([name, content]); },
  };
}

describe("Suivi des inscrits : page", () => {
  it("charge les inscrits de l'événement demandé", async () => {
    const view = viewStub();
    /** @type {unknown[]} */
    const ids = [];
    await new EventRegistrationsController({ view, loadRegistrations: async (id) => { ids.push(id); return page; } }).start({ id: "8" });
    assert.deepEqual(ids, ["8"]);
    assert.deepEqual(view.page, page);
  });

  it("explique un refus (403) et un événement introuvable (404) sans message d'erreur générique", async () => {
    for (const [status, flag] of /** @type {const} */ ([[403, "forbidden"], [404, "notFound"]])) {
      const view = viewStub();
      await new EventRegistrationsController({ view, loadRegistrations: async () => { throw new ApiError("x", { status }); } }).start({ id: "8" });
      assert.equal(view[flag], true, String(status));
      assert.equal(view.error, "", String(status));
      assert.equal(view.page, null, String(status));
    }
  });

  it("sur un 401, laisse la redirection vers la connexion se faire sans écran d'erreur", async () => {
    const view = viewStub();
    await new EventRegistrationsController({ view, loadRegistrations: async () => { throw new ApiError("x", { status: 401 }); } }).start({ id: "8" });
    assert.deepEqual([view.error, view.forbidden, view.notFound, view.page], ["", false, false, null]);
  });

  it("affiche une erreur générique pour une autre panne, et Réessayer recharge", async (t) => {
    t.mock.method(console, "error", () => {});
    const view = viewStub();
    let calls = 0;
    const controller = new EventRegistrationsController({ view, loadRegistrations: async () => {
      calls++;
      if (calls === 1) throw new ApiError("x", { status: 500 });
      return page;
    } });
    await controller.start({ id: "8" });
    assert.ok(view.error);
    await view.retry();
    assert.deepEqual(view.page, page);

    const other = viewStub();
    await new EventRegistrationsController({ view: other, loadRegistrations: async () => { throw new TypeError("Failed to fetch"); } }).start({ id: "8" });
    assert.ok(other.error, "erreur hors API");
  });

  it("exporte le tableau affiché en CSV, avec BOM, et rien avant le chargement", async () => {
    const view = viewStub();
    const controller = new EventRegistrationsController({ view, loadRegistrations: async () => page });
    controller.exportCsv();
    assert.deepEqual(view.files, [], "rien à exporter avant le chargement");
    await controller.start({ id: "8" });
    view.export();
    assert.equal(view.files.length, 1);
    assert.equal(view.files[0][0], "inscrits-8-soiree-halloween-epita.csv");
    assert.equal(view.files[0][1], CSV_BOM + toCsv(registrationsCsvRows(page)));
  });

  it("sans identifiant valide, annonce un événement introuvable sans appeler l'API", async () => {
    for (const id of [null, ""]) {
      const view = viewStub();
      let calls = 0;
      const controller = new EventRegistrationsController({ view, loadRegistrations: async () => { calls++; return page; } });
      await controller.start({ id });
      await controller.load();
      assert.equal(view.notFound, true);
      assert.equal(calls, 0);
    }
    const view = viewStub();
    await new EventRegistrationsController({ view, loadRegistrations: async () => page }).start();
    assert.equal(view.notFound, true, "sans paramètre du tout");
  });

  it("ne démarre pas sans le HTML de la page, une seconde fois, ni après abandon de la navigation", async () => {
    let calls = 0;
    const loadRegistrations = async () => { calls++; return page; };
    await new EventRegistrationsController({ view: { ...viewStub(), isReady: false }, loadRegistrations }).start({ id: "8" });
    const aborted = new AbortController();
    aborted.abort();
    await new EventRegistrationsController({ view: viewStub(), loadRegistrations }).start({ id: "8", signal: aborted.signal });
    assert.equal(calls, 0);
    const controller = new EventRegistrationsController({ view: viewStub(), loadRegistrations });
    await controller.start({ id: "8" });
    await controller.start({ id: "9" });
    assert.equal(calls, 1);
  });
});
