import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { describe, it } from "node:test";

globalThis.window = /** @type {Window & typeof globalThis} */ ({});
const { ApiError } = await import("../src/core/api.js");
const { AdminContactMessageController } = await import("../src/controller/admin/AdminContactMessageController.js");
const { AdminContactMessagesController } = await import("../src/controller/admin/AdminContactMessagesController.js");
const { ContactController } = await import("../src/controller/ContactController.js");
const { CONTACT_MESSAGE_MAX_LENGTH, CONTACT_MESSAGE_MIN_LENGTH, CONTACT_NAME_MAX_LENGTH, CONTACT_SUBJECTS, validateContact } =
  await import("../src/model/contact/contact.js");
const { toContactMessageCreateDto, toContactMessagePage } = await import("../src/model/contact/contactMapper.js");
const { toContactMessagesQuery } = await import("../src/model/contact/contactRequestMapper.js");
const { excerpt, messagesRange, subjectLabel } = await import("../src/view/admin/adminContactMessages.js");
const { contactFieldMessages, contactSentText } = await import("../src/view/contact/contactMessages.js");
delete globalThis.window;

const VALID = { name: "Lina Martin", email: "lina@isep.fr", subject: "question", message: "Bonjour, une question.", website: "" };

/** @type {import("../src/model/contact/contactMapper.js").ContactMessage} */
const MESSAGE = {
  id: "01a19467-ff70-7aaa-8aaa-000000000001", name: "Lina Martin", email: "lina@isep.fr", subject: "technical",
  message: "Le planning ne charge pas.", handled: false, handledAt: null, createdAt: "2026-12-14T09:00:00+00:00",
};

describe("contact : regles du formulaire", () => {
  it("accepte une saisie complete", () => {
    assert.deepEqual(validateContact(VALID), {});
  });

  it("refuse les champs vides, invalides ou hors bornes, avec un code par champ", () => {
    assert.deepEqual(validateContact({ name: " ", email: "", subject: "", message: "", website: "" }),
      { name: "required", email: "required", subject: "required", message: "required" });
    assert.deepEqual(validateContact({ ...VALID, name: "n".repeat(101), email: "pas-une-adresse", subject: "spam", message: "  Bref  " }),
      { name: "too_long", email: "invalid", subject: "required", message: "too_short" });
    assert.deepEqual(validateContact({ ...VALID, email: `${"a".repeat(183)}@isep.fr`, message: "m".repeat(5001) }),
      { email: "too_long", message: "too_long" });
  });

  it("propose les memes sujets que l'API, le formulaire et le back-office", () => {
    const apiEnum = /ContactSubject:\s*\n\s*type: string\s*\n\s*enum: \[([^\]]*)\]/
      .exec(readFileSync(new URL("../../back/docs/openapi/contact-messages.yaml", import.meta.url), "utf8"));
    assert.ok(apiEnum, "enum ContactSubject introuvable dans l'OpenAPI");
    assert.deepEqual(CONTACT_SUBJECTS, apiEnum[1].split(",").map((s) => s.trim()));

    const html = readFileSync(new URL("../pages/contact.html", import.meta.url), "utf8");
    const options = [...html.matchAll(/<option value="([a-z]+)">([^<]+)<\/option>/g)].map(([, value, label]) => [value, label]);
    assert.deepEqual(options.map(([value]) => value), [...CONTACT_SUBJECTS]);
    for (const [value, label] of options) assert.equal(subjectLabel(value), label, value);
  });

  it("annonce les memes bornes que l'API dans le formulaire et les messages", () => {
    const api = readFileSync(new URL("../../back/docs/openapi/contact-messages.yaml", import.meta.url), "utf8");
    assert.match(api, new RegExp(`name: \\{ type: string, minLength: 1, maxLength: ${CONTACT_NAME_MAX_LENGTH} \\}`));
    assert.match(api, new RegExp(`message: \\{ type: string, minLength: ${CONTACT_MESSAGE_MIN_LENGTH}, maxLength: ${CONTACT_MESSAGE_MAX_LENGTH} \\}`));

    const html = readFileSync(new URL("../pages/contact.html", import.meta.url), "utf8");
    assert.match(html, new RegExp(`id="contact-name"[^>]*maxlength="${CONTACT_NAME_MAX_LENGTH}"`));
    assert.match(html, new RegExp(`id="contact-message"[^>]*minlength="${CONTACT_MESSAGE_MIN_LENGTH}" maxlength="${CONTACT_MESSAGE_MAX_LENGTH}"`));
    assert.match(html, new RegExp(`Entre ${CONTACT_MESSAGE_MIN_LENGTH} et ${CONTACT_MESSAGE_MAX_LENGTH} caractères`));

    const texts = contactFieldMessages({ name: "too_long" }).name + contactFieldMessages({ message: "too_short" }).message
      + contactFieldMessages({ message: "too_long" }).message;
    for (const bound of [CONTACT_NAME_MAX_LENGTH, CONTACT_MESSAGE_MIN_LENGTH, CONTACT_MESSAGE_MAX_LENGTH]) {
      assert.match(texts, new RegExp(`\\b${bound} caractères`));
    }
  });

  it("envoie la saisie nettoyee, piege a robots compris", () => {
    assert.deepEqual(toContactMessageCreateDto({ ...VALID, name: " Lina ", message: " Salut à toute l'équipe ", website: "x" }),
      { name: "Lina", email: "lina@isep.fr", subject: "question", message: "Salut à toute l'équipe", website: "x" });
  });

  it("donne un texte par code d'erreur, et un texte par defaut", () => {
    assert.deepEqual(contactFieldMessages({ message: "too_short", subject: "rejected" }), {
      message: "Ton message doit faire au moins 10 caractères.",
      subject: "Vérifie ce champ.",
    });
    assert.match(contactSentText("lina@isep.fr"), /lina@isep\.fr/);
  });
});

/** @param {Partial<{ values: typeof VALID }>} [options] */
function contactView({ values = VALID } = {}) {
  return {
    isReady: true, values, handlers: /** @type {any} */ (null), errors: /** @type {any} */ ({}), prefilled: /** @type {any} */ (null),
    sentTo: "", message: "", busy: false,
    bind(/** @type {any} */ handlers) { this.handlers = handlers; },
    prefill(/** @type {any} */ sender) { this.prefilled = sender; },
    readValues() { return this.values; },
    showFieldErrors(/** @type {any} */ errors) { this.errors = errors; },
    showLoading() { this.busy = true; },
    endLoading() { this.busy = false; },
    showSent(/** @type {string} */ email) { this.sentTo = email; },
    showError(/** @type {string} */ message) { this.message = message; },
  };
}

describe("contact : controleur du formulaire", () => {
  it("pre-remplit nom et e-mail d'un compte connecte, rien pour un visiteur", async () => {
    const profile = /** @type {any} */ ({ firstName: "Lina", lastName: "Martin", email: "lina@isep.fr" });
    const connected = contactView();
    await new ContactController({ view: connected, loadProfile: async () => profile, session: { user: {} } }).start();
    assert.deepEqual(connected.prefilled, { name: "Lina Martin", email: "lina@isep.fr" });

    const visitor = contactView();
    let asked = false;
    await new ContactController({ view: visitor, loadProfile: async () => { asked = true; return profile; }, session: { user: null } }).start();
    assert.equal(visitor.prefilled, null);
    assert.equal(asked, false, "no /users/me call (401) for a visitor");
  });

  it("n'envoie rien tant que la saisie est invalide", async () => {
    const view = contactView({ values: { ...VALID, message: "Bref" } });
    let sent = false;
    await new ContactController({ view, send: async () => { sent = true; return /** @type {any} */ ({}); }, session: { user: null } }).start();
    await view.handlers.onSubmit();
    assert.equal(sent, false);
    assert.deepEqual(view.errors, { message: "too_short" });
  });

  it("confirme l'envoi, et marque les champs refuses par le serveur", async () => {
    const view = contactView();
    await new ContactController({ view, send: async (values) => ({ name: values.name, email: values.email, subject: "question" }), session: { user: null } }).start();
    await view.handlers.onSubmit();
    assert.equal(view.sentTo, "lina@isep.fr");

    const refused = contactView();
    const error = new ApiError("Invalid input", { type: "http", status: 422, code: "VALIDATION_ERROR", details: { email: "Must be a valid email address" } });
    await new ContactController({ view: refused, send: async () => { throw error; }, session: { user: null } }).start();
    await refused.handlers.onSubmit();
    assert.deepEqual(refused.errors, { email: "rejected" });
    assert.equal(refused.sentTo, "");
  });
});

describe("contact : back-office", () => {
  it("lit une page de messages et refuse une reponse sans liste", () => {
    const page = toContactMessagePage({ items: [MESSAGE], limit: 20, offset: 0, hasMore: false, total: 1 });
    assert.deepEqual(page.items, [MESSAGE]);
    assert.throws(() => toContactMessagePage(/** @type {any} */ ({ items: null })), TypeError);
  });

  it("affiche sujet, extrait et compteur en francais", () => {
    assert.equal(subjectLabel("partnership"), "Partenariat");
    assert.equal(subjectLabel("constructor"), "constructor", "own keys only");
    assert.equal(excerpt("Un\n message   court"), "Un message court");
    assert.equal(excerpt("x".repeat(100), 10), `${"x".repeat(9)}…`);
    assert.equal(messagesRange(0, 0, 0), "Aucun message reçu.");
    assert.equal(messagesRange(20, 2, 22), "21–22 sur 22 messages");
    assert.equal(messagesRange(40, 0, 12), "Aucun message sur cette page (12 messages en tout).");
  });

  it("charge la liste a l'offset de l'adresse", async () => {
    /** @type {any} */
    let shown = null;
    /** @type {URLSearchParams|null} */
    let asked = null;
    const view = { isReady: true, showLoading() {}, endLoading() {}, showError() {}, showMessages(/** @type {any} */ page) { shown = page; } };
    const params = new URLSearchParams("offset=20");
    const page = { items: [MESSAGE], limit: 20, offset: 20, hasMore: false, total: 21 };
    await new AdminContactMessagesController({ view, params, load: async (p) => { asked = p; return page; } }).start();
    assert.equal(asked, params);
    assert.equal(shown, page);
  });

  it("traduit l'adresse en fenetre de l'API, et refuse un offset invalide", () => {
    assert.equal(toContactMessagesQuery(new URLSearchParams("offset=40"), 20).toString(), "limit=20&offset=40");
    assert.equal(toContactMessagesQuery(new URLSearchParams(), 20).toString(), "limit=20&offset=0");
    for (const offset of ["abc", "-1", "1.5"]) {
      assert.throws(() => toContactMessagesQuery(new URLSearchParams({ offset }), 20), RangeError, offset);
    }
  });

  /** @param {object} overrides */
  function detailView(overrides = {}) {
    return {
      isReady: true, handlers: /** @type {any} */ (null), shown: /** @type {any} */ (null), handled: /** @type {any} */ (null), notFound: false, error: "",
      bind(/** @type {any} */ handlers) { this.handlers = handlers; },
      showLoading() {}, endLoading() {}, showHandling() {},
      showMessage(/** @type {any} */ message) { this.shown = message; },
      showHandled(/** @type {any} */ message) { this.handled = message; },
      showNotFound() { this.notFound = true; },
      showError(/** @type {string} */ message) { this.error = message; },
      ...overrides,
    };
  }

  it("affiche un message puis le marque comme traite", async () => {
    const view = detailView();
    /** @type {string[]} */
    const marked = [];
    await new AdminContactMessageController({
      view, id: MESSAGE.id, load: async () => MESSAGE,
      markHandled: async (id) => { marked.push(id); return { ...MESSAGE, handled: true, handledAt: "2026-12-14T10:00:00+00:00" }; },
    }).start();
    assert.equal(view.shown, MESSAGE);
    await view.handlers.onHandle();
    assert.deepEqual(marked, [MESSAGE.id]);
    assert.equal(view.handled.handled, true);
  });

  it("dit qu'un message est introuvable sans id ou sur 404", async () => {
    const withoutId = detailView();
    let loaded = false;
    await new AdminContactMessageController({ view: withoutId, id: null, load: async () => { loaded = true; return MESSAGE; } }).start();
    assert.equal(withoutId.notFound, true);
    assert.equal(loaded, false);

    const missing = detailView();
    const notFound = new ApiError("Contact message not found", { type: "http", status: 404, code: "CONTACT_MESSAGE_NOT_FOUND" });
    await new AdminContactMessageController({ view: missing, id: MESSAGE.id, load: async () => { throw notFound; } }).start();
    assert.equal(missing.notFound, true);
    assert.equal(missing.error, "");
  });
});
