import assert from "node:assert/strict";
import { describe, it } from "node:test";

globalThis.window = /** @type {Window & typeof globalThis} */ ({});
const { safeNext } = await import("../../src/core/routes.js");
delete globalThis.window;
const { guardedRoute } = await import("../../src/app/navigation.js");
const { accessDecision } = await import("../../src/model/session/access.js");
const { isLoginRefusal, validateLogin } = await import("../../src/model/session/login.js");
const { toLoginCreateDto, toSession, toVerificationLink } = await import("../../src/model/session/sessionMapper.js");
const { SessionStore } = await import("../../src/model/session/SessionStore.js");
const { loginFieldMessages, refusalText } = await import("../../src/view/user/loginMessages.js");

const sessionDto = {
  user: { id: "01a19467-efd0-7cb8-b5c0-682a6cd52880", firstName: "BDE", role: "creator", creatorStatus: "approved", school: null },
  csrfToken: "c".repeat(64),
  expiresAt: "2026-12-03T10:00:00+00:00",
};

describe("connexion : regles du formulaire", () => {
  it("demande l'adresse et le mot de passe, verifie seulement le format", () => {
    assert.deepEqual(validateLogin({ email: "", password: "" }), { email: "required", password: "required" });
    assert.deepEqual(validateLogin({ email: "pas-un-email", password: "x" }), { email: "invalid" });
    assert.deepEqual(validateLogin({ email: " lina@isep.fr ", password: "court" }), {}, "pas de regle de complexite a la connexion");
    assert.deepEqual(validateLogin({ email: "lina@isep.fr", password: "é".repeat(37) }), { password: "too_long" }, "74 octets");
  });

  it("envoie l'adresse normalisee et le mot de passe tel quel", () => {
    assert.deepEqual(toLoginCreateDto({ email: "  Lina@ISEP.fr ", password: " Mot de passe " }),
      { email: "lina@isep.fr", password: " Mot de passe " });
  });

  it("a un message pour chaque code, generique pour des identifiants faux", () => {
    assert.deepEqual(loginFieldMessages({ email: "invalid", password: "required" }), {
      email: "Cette adresse e-mail n'est pas valide (exemple : prenom.nom@ecole.fr).",
      password: "Indique ton mot de passe.",
    });
    assert.equal(refusalText("INVALID_CREDENTIALS"), "Adresse e-mail ou mot de passe incorrect.");
    assert.match(refusalText("EMAIL_NOT_VERIFIED"), /pas encore confirmée/);
    assert.equal(isLoginRefusal("ACCOUNT_SUSPENDED"), true);
    assert.equal(isLoginRefusal("toString"), false, "pas de cle heritee");
  });
});

describe("connexion : session", () => {
  it("lit la session de l'API, null pour un visiteur", () => {
    assert.deepEqual(toSession(sessionDto), {
      user: { id: "01a19467-efd0-7cb8-b5c0-682a6cd52880", firstName: "BDE", role: "creator", creatorStatus: "approved", school: null },
      csrfToken: "c".repeat(64),
      expiresAt: "2026-12-03T10:00:00+00:00",
    });
    assert.equal(toSession(null), null);
    assert.equal(toSession({ ...sessionDto, user: { ...sessionDto.user, role: "root" } })?.user.role, "participant", "role inconnu : le moins de droits");
    assert.deepEqual(toVerificationLink({ demoConfirmationUrl: null }), { demoConfirmationUrl: null });
  });

  it("garde la session courante et previent les abonnes", () => {
    const store = new SessionStore();
    /** @type {Array<string|null>} */
    const seen = [];
    store.subscribe((user) => seen.push(user?.firstName ?? null));
    assert.equal(store.csrfToken, null);
    store.set(toSession(sessionDto));
    assert.equal(store.csrfToken, "c".repeat(64));
    store.clear();
    store.clear();
    assert.deepEqual(seen, ["BDE", null], "vider une session deja vide ne previent personne");
  });
});

describe("connexion : garde des pages et retour apres connexion", () => {
  it("visiteur -> connexion, role insuffisant -> 403 ; l'admin n'a que l'administration", () => {
    assert.equal(accessDecision(undefined, null), "allow", "page publique");
    assert.equal(accessDecision("user", null), "login");
    assert.equal(accessDecision("user", { role: "participant" }), "allow");
    assert.equal(accessDecision("creator", { role: "participant" }), "forbidden");
    assert.equal(accessDecision("creator", { role: "creator" }), "allow");
    assert.equal(accessDecision("admin", { role: "creator" }), "forbidden");
    assert.equal(accessDecision("admin", { role: "admin" }), "allow");
    assert.equal(accessDecision("member", { role: "participant" }), "allow");
    assert.equal(accessDecision("member", { role: "creator" }), "allow");
    assert.equal(accessDecision("member", { role: "admin" }), "forbidden");
    assert.equal(accessDecision("creator", { role: "admin" }), "forbidden");
    assert.equal(accessDecision("user", { role: "admin" }), "allow");
  });

  it("le routeur montre la page, la page 403, ou part vers la connexion", () => {
    const page = { file: "pages/profile.html" };
    const forbidden = { file: "pages/forbidden.html" };
    assert.equal(guardedRoute(page, "allow", forbidden), page);
    assert.equal(guardedRoute(page, "forbidden", forbidden), forbidden);
    assert.equal(guardedRoute(page, "login", forbidden), null);
  });

  it("ne renvoie que vers une page de l'app (pas de redirection ouverte)", () => {
    const origin = "https://dayout.example";
    const home = "https://dayout.example/";
    assert.equal(safeNext("/events?id=1#top", origin, home), "https://dayout.example/events?id=1#top");
    for (const next of [null, "", "events", "//evil.fr/x", "/\\evil.fr", "https://evil.fr", "javascript:alert(1)", " /events"]) {
      assert.equal(safeNext(next, origin, home), home, String(next));
    }
  });
});
