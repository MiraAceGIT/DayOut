import assert from "node:assert/strict";
import { describe, it } from "node:test";

globalThis.window = /** @type {Window & typeof globalThis} */ ({});
const { ApiError } = await import("../../src/core/api.js");
const { toAdminReliability, toMyReliability } = await import("../../src/model/reliability/reliabilityMapper.js");
const { correctAbsence, fetchMyReliability, fetchUserReliability } = await import("../../src/model/reliability/reliabilityService.js");
const { LEVEL_LABELS, levelBubble, suspensionNotice, suspensionRemaining } = await import("../../src/view/reliability/reliabilityPresenter.js");
const { LoginController } = await import("../../src/controller/user/LoginController.js");
const { rememberReliability, takeReliability } = await import("../../src/model/reliability/reliabilityNotice.js");
const { absencePoints, reliabilitySummary } = await import("../../src/view/admin/absencesDialog.js");
const { ProfileController } = await import("../../src/controller/profile/ProfileController.js");
const { AdminUsersController } = await import("../../src/controller/admin/AdminUsersController.js");
delete globalThis.window;

/** @type {import("../../src/model/reliability/reliabilityDto.js").MyReliabilityDto} */
const myDto = { level: "newcomer", score: 60, pausedUntil: null };
const absenceDto = { registrationId: "r1", eventId: "e1", eventTitle: "Soirée", eventStartAt: "2030-01-05T19:00:00+00:00",
  points: -15, corrected: false, correctionReason: null, correctedAt: null };
/** @type {import("../../src/model/reliability/reliabilityDto.js").AdminReliabilityDto} */
const sheetDto = { score: 45, level: "irregular", pausedUntil: null, absences: [absenceDto] };

describe("fiabilite : modele", () => {
  it("convertit le niveau du membre et la fin de pause en Date", () => {
    assert.deepEqual(toMyReliability(myDto), { ...myDto, pausedUntil: null });
    const paused = toMyReliability({ ...myDto, level: "paused", score: 15, pausedUntil: "2030-01-17T10:00:00+00:00" });
    assert.ok(paused.pausedUntil instanceof Date);
    assert.equal(toMyReliability({ ...myDto, score: 140 }).score, 100);
    assert.equal(toMyReliability(/** @type {any} */ ({ ...myDto, score: "x" })).score, 0);
    assert.throws(() => toMyReliability(/** @type {any} */ ({ ...myDto, level: "gold" })), TypeError);
  });

  it("convertit la fiche du back-office", () => {
    const sheet = toAdminReliability(sheetDto);
    assert.equal(sheet.score, 45);
    assert.ok(sheet.absences[0].eventStartAt instanceof Date);
    assert.equal(sheet.absences[0].corrected, false);
    assert.throws(() => toAdminReliability(/** @type {any} */ ({ score: 1, level: "reliable" })), TypeError);
  });

  it("appelle les bonnes routes, la correction envoie seulement le motif", async (t) => {
    /** @type {Array<[string, string, unknown]>} */
    const calls = [];
    t.mock.method(globalThis, "fetch", async (url, init = {}) => {
      calls.push([new URL(url).pathname, init.method ?? "GET", init.body ? JSON.parse(String(init.body)) : null]);
      return Response.json({ data: new URL(url).pathname.endsWith("/me/reliability") ? myDto : sheetDto });
    });
    assert.equal((await fetchMyReliability()).level, "newcomer");
    assert.equal((await fetchUserReliability("u 1")).score, 45);
    await correctAbsence("u1", "r1", "Certificat vu");
    assert.deepEqual(calls, [
      ["/v1/me/reliability", "GET", null],
      ["/v1/admin/users/u%201/absences", "GET", null],
      ["/v1/admin/users/u1/absences/r1/correction", "POST", { reason: "Certificat vu" }],
    ]);
  });
});

describe("fiabilite : fenetre a la connexion", () => {
  const until = new Date("2030-01-17T10:00:00Z");

  it("compte en jours tant qu'il reste au moins un jour, puis en heures", () => {
    assert.deepEqual(suspensionRemaining(until, new Date("2030-01-10T10:00:00Z")), { count: 7, unit: "day" });
    assert.deepEqual(suspensionRemaining(until, new Date("2030-01-10T10:00:05Z")), { count: 7, unit: "day" }, "just after the start");
    assert.deepEqual(suspensionRemaining(until, new Date("2030-01-14T09:00:00Z")), { count: 3, unit: "day" });
    assert.deepEqual(suspensionRemaining(until, new Date("2030-01-16T10:00:00Z")), { count: 1, unit: "day" });
    assert.deepEqual(suspensionRemaining(until, new Date("2030-01-16T10:30:00Z")), { count: 23, unit: "hour" });
    assert.deepEqual(suspensionRemaining(until, new Date("2030-01-17T09:40:00Z")), { count: 1, unit: "hour" });
  });

  it("dit en une phrase combien de temps il reste", () => {
    const days = suspensionNotice(until, new Date("2030-01-14T09:00:00Z"));
    assert.equal(days.title, "Inscriptions suspendues");
    assert.deepEqual(days.message, [["Il reste ", { strong: "3 jours" }, " avant de pouvoir t’inscrire à un événement gratuit."]]);
    assert.deepEqual(suspensionNotice(until, new Date("2030-01-17T05:30:00Z")).message[0][1], { strong: "4 heures" });
    assert.deepEqual(suspensionNotice(until, new Date("2030-01-17T09:40:00Z")).message[0][1], { strong: "1 heure" });
  });

  /** @param {{ role?: string, load?: () => Promise<any> }} [options] */
  async function signIn({ role = "participant", load = async () => toMyReliability({ ...myDto, level: "paused",
    score: 15, pausedUntil: "2030-01-17T10:00:00+00:00" }) } = {}) {
    /** @type {string[]} */
    const steps = [];
    let loads = 0;
    const view = { isReady: true, handlers: /** @type {any} */ (null), bind(h) { this.handlers = h; },
      readValues: () => ({ email: "risky@esiee.fr", password: "Password!2026" }), showFieldErrors() {}, showSubmitting() {},
      showResending() {}, endSubmitting() {}, showError() {}, showRefusal() {}, showRateLimited() {}, showLinkSent() {},
      showAlreadyVerified() {}, clearMessages() {} };
    const controller = new LoginController({
      view: /** @type {any} */ (view),
      login: async () => /** @type {any} */ ({ user: { id: "u", firstName: "Ryan", role, creatorStatus: "none", school: null }, csrfToken: "c", expiresAt: "" }),
      session: { set() {} }, go: (href) => steps.push(`go ${href}`),
      loadReliability: async () => { loads++; return load(); },
      rememberReliability: ({ level, score, pausedUntil }) => { steps.push(`noted ${level} ${score} ${pausedUntil?.toISOString() ?? "-"}`); },
    });
    controller.destination = () => "/";
    controller.start();
    await view.handlers.onSubmit();
    return { steps, loads };
  }

  it("membre suspendu : la fin de suspension est notee, puis on va sur la page d'arrivee", async () => {
    const { steps } = await signIn();
    assert.deepEqual(steps, ["noted paused 15 2030-01-17T10:00:00.000Z", "go /"]);
  });

  it("membre non suspendu : son niveau et son score sont notes pour la bulle d'arrivee", async () => {
    const { steps } = await signIn({ load: async () => toMyReliability({ ...myDto, level: "reliable", score: 62 }) });
    assert.deepEqual(steps, ["noted reliable 62 -", "go /"]);
  });

  it("bulle d'arrivee d'un membre non suspendu : niveau, couleur de pastille et score", () => {
    assert.deepEqual(levelBubble({ level: "reliable", score: 62 }), { title: "Ton niveau de fiabilité", label: "Fiable",
      tone: "success", score: "62/100", linkLabel: "Voir le détail dans mon profil" });
    const { label, tone } = levelBubble({ level: "irregular", score: 41 });
    assert.deepEqual([label, tone], ["En progrès", "warning"]);
  });

  it("la page d'arrivee lit la fiabilite notee une seule fois", () => {
    const values = new Map();
    const storage = { getItem: (k) => values.get(k) ?? null, setItem: (k, v) => values.set(k, v), removeItem: (k) => values.delete(k) };
    rememberReliability({ level: "paused", score: 15, pausedUntil: until }, storage);
    assert.deepEqual(takeReliability(storage), { level: "paused", score: 15, pausedUntil: until });
    assert.equal(takeReliability(storage), null, "shown once");
    rememberReliability({ level: "reliable", score: 62, pausedUntil: null }, storage);
    assert.deepEqual(takeReliability(storage), { level: "reliable", score: 62, pausedUntil: null });
    values.set("dayout.loginReliability", "{pas du json");
    assert.equal(takeReliability(storage), null, "valeur illisible : pas de fenetre");
    assert.equal(takeReliability({ getItem() { throw new Error("blocked"); }, removeItem() {} }), null);
  });

  it("admin ou niveau indisponible : on entre sans fenetre", async (t) => {
    const admin = await signIn({ role: "admin" });
    assert.deepEqual([admin.steps, admin.loads], [["go /"], 0]);
    t.mock.method(console, "warn", () => {});
    const down = await signIn({ load: async () => { throw new ApiError("down", { status: 503, code: "SERVICE_UNAVAILABLE" }); } });
    assert.deepEqual(down.steps, ["go /"]);
  });
});

describe("fiabilite : textes", () => {
  it("nomme les niveaux", () => {
    assert.deepEqual(Object.values(LEVEL_LABELS), ["Exemplaire", "Fiable", "Nouveau", "En progrès", "Suspendu"]);
  });

  it("back-office : points de l'absence et resume de la fiche (heure de Paris)", () => {
    assert.equal(absencePoints(-15), "-15 points");
    assert.equal(absencePoints(0), "0 point (joker)");
    assert.equal(reliabilitySummary(toAdminReliability(sheetDto)), "Score 45 · En progrès");
    assert.match(reliabilitySummary(toAdminReliability({ ...sheetDto, level: "paused", score: 15, pausedUntil: "2030-01-17T10:00:00+00:00" })),
      /^Score 15 · Suspendu jusqu’au jeudi 17 janvier$/);
  });
});

describe("fiabilite : pages", () => {
  /**
   * Profil minimal : seuls le niveau et le score de fiabilite sont observes.
   * @param {string} role @param {() => Promise<any>} loadReliability
   */
  async function profileWithLevel(role, loadReliability) {
    let calls = 0;
    const view = {
      isReady: true, level: /** @type {string|null} */ (null), shown: false, error: "",
      bind() {}, showLoading() {}, endLoading() {}, showError(message) { this.error = message; },
      score: /** @type {number|null} */ (null),
      showProfile() { this.shown = true; }, showReliability(level, score) { this.level = level; this.score = score; },
    };
    await new ProfileController({
      view: /** @type {any} */ (view),
      load: async () => /** @type {any} */ ({ role }), loadCategories: async () => [], loadSchools: async () => [],
      loadReliability: async () => { calls++; return loadReliability(); },
    }).start();
    return { view, calls };
  }

  it("profil : le niveau et le score s'affichent dans « Mon compte »", async () => {
    const { view } = await profileWithLevel("participant", async () => toMyReliability(myDto));
    assert.equal(view.shown, true);
    assert.deepEqual([view.level, view.score], ["newcomer", 60]);
  });

  it("profil : un admin n'a pas de niveau, et un niveau indisponible ne bloque pas le profil", async (t) => {
    const admin = await profileWithLevel("admin", async () => toMyReliability(myDto));
    assert.equal(admin.calls, 0);
    assert.equal(admin.view.level, null);

    t.mock.method(console, "warn", () => {});
    const down = await profileWithLevel("creator", async () => { throw new ApiError("down", { status: 503, code: "SERVICE_UNAVAILABLE" }); });
    assert.equal(down.view.shown, true);
    assert.equal(down.view.level, null);
    assert.equal(down.view.error, "");
  });

  it("back-office : la fenetre des absences corrige puis relit la liste", async () => {
    /** @type {import("../../src/model/admin/adminService.js").AdminUser} */
    const user = { id: "u1", firstName: "Léa", lastName: "Martin", email: "lea@isep.fr", schoolName: null, role: "participant",
      suspended: false, createdAt: "2026-01-03T00:00:00+00:00", reliabilityScore: 45, reliabilityLevel: "irregular" };
    let loads = 0;
    /** @type {Array<[string, string, string]>} */
    const corrections = [];
    const view = {
      isReady: true, error: "", opened: /** @type {any} */ (null),
      showFilters() {}, showSchools() {}, showLoading() {}, endLoading() {}, showUsers() { loads++; },
      showActionError(error) { this.error = String(error); }, showError() {},
      async showAbsences(_user, sheet, onCorrect) { this.opened = sheet; await onCorrect(sheet.absences[0], "Certificat vu"); return true; },
    };
    const api = {
      fetchUsers: async () => ({ items: [user], limit: 20, offset: 0, hasMore: false, total: 1 }), fetchSchools: async () => [],
      updateUser: async () => user, deleteUser: async () => {},
      fetchReliability: async () => toAdminReliability(sheetDto),
      correctAbsence: async (userId, registrationId, reason) => { corrections.push([userId, registrationId, reason]); return toAdminReliability(sheetDto); },
    };
    const controller = new AdminUsersController({ view: /** @type {any} */ (view), params: new URLSearchParams(), api, selfId: "me" });
    await controller.start();
    await controller.showAbsences(/** @type {any} */ (user));
    assert.equal(view.opened.score, 45);
    assert.deepEqual(corrections, [["u1", "r1", "Certificat vu"]]);
    assert.equal(loads, 2, "list read again after a correction");

    controller.api.fetchReliability = async () => { throw new ApiError("x", { status: 404, code: "USER_NOT_FOUND" }); };
    await controller.showAbsences(/** @type {any} */ (user));
    assert.ok(view.error, "the error is shown, the list stays");
  });
});
