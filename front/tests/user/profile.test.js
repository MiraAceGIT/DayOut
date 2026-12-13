import assert from "node:assert/strict";
import { describe, it } from "node:test";

globalThis.window = /** @type {Window & typeof globalThis} */ ({});
globalThis.location = /** @type {any} */ (new URL("https://dayout.example/profile"));
const { ProfileController } = await import("../../src/controller/profile/ProfileController.js");
const { ApiError } = await import("../../src/core/api.js");
const {
  canRequestCreator, validateAvatar, validateCreatorRequest, validateEmailChange, validatePasswordChange, validateProfile,
} = await import("../../src/model/profile/profile.js");
const { toCreatorRequestCreateDto, toEmailChangeCreateDto, toProfile, toProfileUpdateDto } = await import("../../src/model/profile/profileMapper.js");
const { fieldMessages } = await import("../../src/view/profile/profileMessages.js");
delete globalThis.window;

const schools = [{ id: "s1", name: "ISEP", shortName: "ISEP", emailDomain: "isep.fr", city: null, position: null },
  { id: "s2", name: "EFREI", shortName: "EFREI", emailDomain: "efrei.net", city: null, position: null }];

/** @type {import("../../src/model/profile/profileMapper.js").Profile} */
const profile = {
  id: "u6", firstName: "Yovanne", lastName: "Durand", email: "yovanne@isep.fr", avatarUrl: null, pendingEmail: null, role: "participant",
  creatorStatus: "none", school: { id: "s1", name: "ISEP" }, interests: ["concert"], searchRadiusKm: 3,
};

describe("profil : regles du formulaire", () => {
  it("exige nom, prenom, un centre d'interet et un rayon de 1 a 20 km", () => {
    assert.deepEqual(validateProfile({ firstName: " ", lastName: "x".repeat(81), interests: [], searchRadiusKm: 21 }),
      { firstName: "required", lastName: "too_long", interests: "required", searchRadiusKm: "out_of_range" });
    assert.deepEqual(validateProfile({ firstName: "Yo", lastName: "D", interests: ["sport"], searchRadiusKm: 20 }), {});
  });

  it("exige l'ancien mot de passe et un nouveau valable, different et confirme", () => {
    assert.deepEqual(validatePasswordChange({ currentPassword: "", newPassword: "court", newPasswordConfirm: "autre" }),
      { currentPassword: "required", newPassword: "too_short", newPasswordConfirm: "mismatch" });
    assert.deepEqual(validatePasswordChange({ currentPassword: "Password!2026", newPassword: "Password!2026", newPasswordConfirm: "Password!2026" }),
      { newPassword: "same" });
    assert.deepEqual(validatePasswordChange({ currentPassword: "Password!2026", newPassword: "NouveauMotDePasse1", newPasswordConfirm: "NouveauMotDePasse1" }), {});
  });

  it("n'accepte qu'une autre adresse d'une ecole partenaire", () => {
    assert.deepEqual(validateEmailChange({ email: "", currentPassword: "Password!2026" }, schools, profile.email), { email: "required" });
    assert.deepEqual(validateEmailChange({ email: "pas-une-adresse", currentPassword: "Password!2026" }, schools, profile.email), { email: "invalid" });
    assert.deepEqual(validateEmailChange({ email: " Yovanne@ISEP.fr ", currentPassword: "Password!2026" }, schools, profile.email), { email: "same" });
    assert.deepEqual(validateEmailChange({ email: "yovanne@gmail.com", currentPassword: "Password!2026" }, schools, profile.email), { email: "domain_not_allowed" });
    assert.deepEqual(validateEmailChange({ email: "yovanne@efrei.net", currentPassword: "Password!2026" }, schools, profile.email), {});
    assert.deepEqual(validateEmailChange({ email: "yovanne@efrei.net", currentPassword: "" }, schools, profile.email),
      { currentPassword: "required" }, "le mot de passe actuel est exige");
    assert.deepEqual(toEmailChangeCreateDto({ email: " Yovanne@EFREI.net ", currentPassword: "Password!2026" }),
      { email: "yovanne@efrei.net", currentPassword: "Password!2026" });
  });

  it("demande createur : une organisation ou a titre individuel, pour un participant seulement", () => {
    assert.deepEqual(validateCreatorRequest({ organizationName: " ", individual: false }), { organizationName: "required" });
    assert.deepEqual(validateCreatorRequest({ organizationName: "", individual: true }), {});
    assert.deepEqual(toCreatorRequestCreateDto({ organizationName: "x", individual: true }), { individual: true });
    assert.deepEqual(toCreatorRequestCreateDto({ organizationName: " Club ", individual: false }), { organizationName: "Club" });
    assert.equal(canRequestCreator(profile), true);
    assert.equal(canRequestCreator({ ...profile, creatorStatus: "rejected" }), true);
    assert.equal(canRequestCreator({ ...profile, creatorStatus: "pending" }), false);
    assert.equal(canRequestCreator({ ...profile, role: "creator", creatorStatus: "approved" }), false);
  });

  it("n'accepte qu'une image JPEG, PNG ou WebP de 2 Mo au plus", () => {
    const image = (/** @type {string} */ type, /** @type {number} */ size) => /** @type {File} */ (/** @type {unknown} */ ({ type, size }));
    assert.deepEqual(validateAvatar(null), { avatar: "required" });
    assert.deepEqual(validateAvatar(image("image/gif", 10)), { avatar: "invalid_type" });
    assert.deepEqual(validateAvatar(image("image/png", 2 * 1024 * 1024 + 1)), { avatar: "too_large" });
    assert.deepEqual(validateAvatar(image("image/webp", 2 * 1024 * 1024)), {});
  });

  it("mappe la reponse de l'API et le corps de la modification", () => {
    const mapped = toProfile({ ...profile, school: { id: "s1", name: "ISEP", shortName: "ISEP" }, interests: ["a", "b"] });
    assert.deepEqual(mapped.school, { id: "s1", name: "ISEP" });
    assert.equal(mapped.avatarUrl, null);
    assert.equal(toProfile({ ...profile, school: null, avatarUrl: "/uploads/avatars/a.webp" }).avatarUrl, "/uploads/avatars/a.webp");
    assert.deepEqual(toProfileUpdateDto({ firstName: " Yo ", lastName: " D ", interests: ["a", "a", "b"], searchRadiusKm: 4 }),
      { firstName: "Yo", lastName: "D", interests: ["a", "b"], searchRadiusKm: 4 });
  });

  it("a un message pour chaque code, et un message par defaut", () => {
    assert.match(fieldMessages({ currentPassword: "wrong" }).currentPassword, /pas le bon/);
    assert.match(fieldMessages({ email: "same" }).email, /déjà ton adresse/);
    assert.equal(fieldMessages({ inconnu: "x" }).inconnu, "Vérifie ce champ.");
  });
});

function profileView({ info = { firstName: "Yo", lastName: "D", interests: ["concert"], searchRadiusKm: 5 }, confirm = true, avatar = /** @type {File|null} */ (null) } = {}) {
  return {
    isReady: true, handlers: null, shown: null, summary: null, errors: {}, saved: [], refusal: null, rateLimited: undefined,
    pending: null, loadError: "", busy: false, creator: null, avatarRemoved: false,
    password: { currentPassword: "Password!2026", newPassword: "NouveauMotDePasse1", newPasswordConfirm: "NouveauMotDePasse1" },
    bind(handlers) { this.handlers = handlers; },
    showLoading() {}, endLoading() {},
    showError(message) { this.loadError = message; },
    showProfile(p) { this.shown = p; this.summary = p; },
    showSummary(p) { this.summary = p; },
    showCreator(status) { this.creator = status; },
    readInfo() { return info; },
    readAvatar() { return avatar; },
    showAvatarRemoved() { this.avatarRemoved = true; },
    readEmail() { return { email: "yovanne@efrei.net", currentPassword: "Password!2026" }; },
    readPassword() { return this.password; },
    readCreator() { return { organizationName: "", individual: true }; },
    readDeletePassword() { return "Password!2026"; },
    confirmDeletion() { return confirm; },
    showFieldErrors(form, errors) { this.errors = errors; },
    showBusy(form, busy) { this.busy = busy; },
    showSaved(form) { this.saved.push(form); },
    showEmailPending(email, demoUrl) { this.pending = { email, demoUrl }; },
    showRefusal(form, code) { this.refusal = code; },
    showRateLimited(form, seconds) { this.rateLimited = seconds; },
  };
}

/** @param {object} [overrides] */
async function started(overrides = {}) {
  const view = overrides.view ?? profileView();
  const cleared = [];
  /** @type {string[]} */
  const visited = [];
  const controller = new ProfileController({
    view,
    load: async () => profile,
    loadCategories: async () => [{ slug: "concert", label: "Concert" }],
    loadSchools: async () => schools,
    session: { clear: () => cleared.push(true) },
    go: (href) => visited.push(href),
    ...overrides,
  });
  await controller.start();
  return { view, cleared, visited };
}

describe("profil : controleur", () => {
  it("affiche le profil puis enregistre les modifications", async () => {
    /** @type {unknown[]} */
    const sent = [];
    const { view } = await started({ update: async (values) => { sent.push(values); return { ...profile, firstName: "Yo" }; } });
    assert.equal(view.shown?.firstName, "Yovanne");
    await view.handlers.onSubmit("info");
    assert.equal(sent.length, 1);
    assert.equal(view.summary?.firstName, "Yo");
    assert.deepEqual(view.saved, ["info"]);
    assert.equal(view.busy, false);
  });

  it("bloque un formulaire invalide sans appeler l'API", async () => {
    let calls = 0;
    const view = profileView({ info: { firstName: "", lastName: "D", interests: [], searchRadiusKm: 5 } });
    await (await started({ view, update: async () => { calls++; return profile; } })).view.handlers.onSubmit("info");
    assert.equal(calls, 0);
    assert.deepEqual(view.errors, { firstName: "required", interests: "required" });
  });

  it("signale un ancien mot de passe faux sur son champ", async () => {
    const { view, visited } = await started({ updatePassword: async () => {
      throw new ApiError("Invalid input", { status: 422, code: "VALIDATION_ERROR", details: { currentPassword: "Incorrect password" } });
    } });
    await view.handlers.onSubmit("password");
    assert.deepEqual(view.errors, { currentPassword: "wrong" });
    assert.deepEqual(visited, []);
  });

  it("apres un changement de mot de passe, oublie la session et renvoie a la connexion", async () => {
    const { view, cleared, visited } = await started({ updatePassword: async () => undefined });
    await view.handlers.onSubmit("password");
    assert.equal(cleared.length, 1);
    assert.equal(visited.length, 1);
    assert.match(visited[0], /\/login\?next=/);
  });

  it("montre l'adresse en attente, et un refus du serveur sur son champ", async () => {
    const ok = await started({ changeEmail: async () => ({ pendingEmail: "yovanne@efrei.net", demoConfirmationUrl: null }) });
    await ok.view.handlers.onSubmit("email");
    assert.deepEqual(ok.view.pending, { email: "yovanne@efrei.net", demoUrl: null });
    assert.equal(ok.view.summary?.pendingEmail, "yovanne@efrei.net");

    const rejected = await started({ update: async () => {
      throw new ApiError("Invalid", { status: 422, code: "VALIDATION_ERROR", details: { "interests.0": "Unknown category" } });
    } });
    await rejected.view.handlers.onSubmit("info");
    assert.deepEqual(rejected.view.errors, { interests: "rejected" });
  });

  it("supprime le compte seulement apres confirmation, et montre un refus metier", async () => {
    let calls = 0;
    const kept = await started({ view: profileView({ confirm: false }), remove: async () => { calls++; } });
    await kept.view.handlers.onSubmit("delete");
    assert.equal(calls, 0);

    const refused = await started({ remove: async () => { throw new ApiError("Events", { status: 409, code: "ACCOUNT_HAS_EVENTS" }); } });
    await refused.view.handlers.onSubmit("delete");
    assert.equal(refused.view.refusal, "ACCOUNT_HAS_EVENTS");

    const deleted = await started({ remove: async () => undefined });
    await deleted.view.handlers.onSubmit("delete");
    assert.equal(deleted.cleared.length, 1);
    assert.equal(deleted.visited.length, 1);
  });

  it("envoie la photo choisie, et la retire", async () => {
    const photo = /** @type {File} */ (/** @type {unknown} */ ({ type: "image/png", size: 10 }));
    /** @type {unknown[]} */
    const sent = [];
    const url = "/uploads/avatars/a.webp";
    const { view } = await started({
      view: profileView({ avatar: photo }),
      uploadPhoto: async (file) => { sent.push(file); return { ...profile, avatarUrl: url }; },
      removePhoto: async () => ({ ...profile, avatarUrl: null }),
    });
    await view.handlers.onSubmit("avatar");
    assert.deepEqual(sent, [photo]);
    assert.equal(view.summary?.avatarUrl, url);
    assert.deepEqual(view.saved, ["avatar"]);

    await view.handlers.onRemoveAvatar();
    assert.equal(view.summary?.avatarUrl, null);
    assert.equal(view.avatarRemoved, true);
  });

  it("demande une image avant tout envoi", async () => {
    let calls = 0;
    const { view } = await started({ uploadPhoto: async () => { calls++; return profile; } });
    await view.handlers.onSubmit("avatar");
    assert.equal(calls, 0);
    assert.deepEqual(view.errors, { avatar: "required" });
  });

  it("met a jour le statut createur apres la demande", async () => {
    const { view } = await started({ askCreator: async () => ({ ...profile, creatorStatus: "pending" }) });
    await view.handlers.onSubmit("creator");
    assert.equal(view.creator, "pending");
    assert.deepEqual(view.saved, ["creator"]);
  });
});
