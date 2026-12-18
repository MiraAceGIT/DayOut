import assert from "node:assert/strict";
import { describe, it } from "node:test";

// Faux DOM minimal : les vues ne lisent que ces proprietes (comme addressSearchView.test.js).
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
    this.disabled = false;
    this.focused = false;
    this.value = "";
    this.textContent = "";
    this.id = "";
    this.href = "";
    /** @type {any[]} */
    this.after_ = [];
    /** @type {Record<string, (event: any) => void>} */
    this.listeners = {};
  }
  setAttribute(/** @type {string} */ name, /** @type {unknown} */ value) { this.attributes[name] = String(value); }
  getAttribute(/** @type {string} */ name) { return this.attributes[name] ?? null; }
  removeAttribute(/** @type {string} */ name) { delete this.attributes[name]; }
  append(/** @type {any[]} */ ...nodes) { this.children.push(...nodes); }
  replaceChildren(/** @type {any[]} */ ...nodes) { this.children = nodes; }
  after(/** @type {any} */ node) { this.after_.push(node); }
  closest() { return null; }
  focus() { this.focused = true; }
  querySelectorAll() { return []; }
  addEventListener(/** @type {string} */ type, /** @type {(event: any) => void} */ fn) { this.listeners[type] = fn; }
  fire(/** @type {string} */ type) {
    let prevented = false;
    this.listeners[type]?.({ preventDefault() { prevented = true; }, target: this });
    return prevented;
  }
}
const g = /** @type {any} */ (globalThis);
g.Node = FakeNode;
g.Element = FakeElement;
g.HTMLElement = FakeElement;
g.document = { baseURI: "https://dayout.example/", createElement: (/** @type {string} */ tag) => new FakeElement(tag) };
g.window = {};
const { ContactView } = await import("../src/view/contact/ContactView.js");
const { AdminContactMessagesView } = await import("../src/view/admin/AdminContactMessagesView.js");
const { AdminContactMessageView } = await import("../src/view/admin/AdminContactMessageView.js");
const { mountContact } = await import("../src/pages/contact.js");
delete g.window;

/** @param {Record<string, FakeElement>} els */
const rootOf = (els) => /** @type {any} */ ({ querySelector: (/** @type {string} */ sel) => els[sel.slice(1)] ?? null });

/** @param {string[]} ids */
const elements = (ids) => Object.fromEntries(ids.map((id) => [id, new FakeElement()]));

/** @type {import("../src/model/contact/contactMapper.js").ContactMessage} */
const MESSAGE = {
  id: "01a19467-ff70-7aaa-8aaa-000000000001", name: "Lina Martin", email: "lina@isep.fr", subject: "technical",
  message: "Le planning ne charge pas.", handled: false, handledAt: null, createdAt: "2026-12-14T09:00:00+00:00",
};

/** Texte visible d'un noeud et de ses enfants. @param {any} node @returns {string} */
const text = (node) => typeof node === "string" ? node : node.textContent + node.children.map(text).join("");

describe("contact : vue du formulaire", () => {
  function setup() {
    const els = elements(["contact-form", "contact-name", "contact-email", "contact-subject", "contact-message", "contact-website",
      "contact-status", "contact-error", "contact-submit"]);
    const form = /** @type {any} */ (els["contact-form"]);
    form.elements = { namedItem: (/** @type {string} */ name) => els[`contact-${name}`] ?? null };
    return { els, view: new ContactView(rootOf(els)) };
  }

  it("n'est prete que si tous ses elements sont dans la page", () => {
    assert.equal(setup().view.isReady, true);
    assert.equal(new ContactView(rootOf({})).isReady, false);
  });

  it("envoie sans recharger la page et lit la saisie, piege a robots compris", () => {
    const { els, view } = setup();
    let submitted = 0;
    view.bind({ onSubmit: () => { submitted += 1; } });
    assert.equal(els["contact-form"].fire("submit"), true);
    els["contact-form"].fire("input");
    assert.equal(submitted, 1);

    Object.assign(els["contact-subject"], { value: "report" });
    Object.assign(els["contact-message"], { value: "Un message" });
    Object.assign(els["contact-website"], { value: "x" });
    view.prefill({ name: "Lina Martin", email: "lina@isep.fr" });
    els["contact-email"].value = "autre@isep.fr";
    view.prefill({ name: "Autre", email: "lina@isep.fr" });
    assert.deepEqual(view.readValues(),
      { name: "Lina Martin", email: "autre@isep.fr", subject: "report", message: "Un message", website: "x" });
  });

  it("marque les champs refuses et met le focus sur le premier", () => {
    const { els, view } = setup();
    view.showFieldErrors({ email: "invalid", message: "too_short" });
    assert.equal(els["contact-email"].getAttribute("aria-invalid"), "true");
    assert.equal(els["contact-email"].focused, true);
    assert.match(text(els["contact-email"].after_[0]), /adresse e-mail n'est pas valide/);
    assert.equal(els["contact-message"].getAttribute("aria-describedby"), "message-error");
  });

  it("annonce l'envoi, garde nom et e-mail apres succes, affiche une erreur", () => {
    const { els, view } = setup();
    els["contact-name"].value = "Lina";
    els["contact-subject"].value = "question";
    els["contact-message"].value = "Bonjour l'equipe";
    view.showLoading();
    assert.deepEqual([els["contact-form"].getAttribute("aria-busy"), els["contact-submit"].disabled], ["true", true]);
    assert.match(els["contact-status"].textContent, /Envoi/);
    view.endLoading();
    assert.deepEqual([els["contact-form"].getAttribute("aria-busy"), els["contact-submit"].disabled], ["false", false]);

    view.showSent("lina@isep.fr");
    assert.deepEqual([els["contact-name"].value, els["contact-subject"].value, els["contact-message"].value], ["Lina", "", ""]);
    assert.match(els["contact-status"].textContent, /lina@isep\.fr/);
    view.showError("Serveur indisponible.");
    assert.deepEqual([els["contact-status"].textContent, els["contact-error"].textContent], ["", "Serveur indisponible."]);
  });

  it("le point d'entree ne demarre rien sans formulaire dans la page", async () => {
    const lookedUp = /** @type {string[]} */ ([]);
    const root = /** @type {any} */ ({ querySelector: (/** @type {string} */ sel) => { lookedUp.push(sel); return null; } });
    assert.equal(await mountContact(/** @type {any} */ ({ root, signal: new AbortController().signal })), undefined);
    assert.ok(lookedUp.includes("#contact-form"));
  });
});

describe("contact : vues du back-office", () => {
  it("liste une page de messages avec ses liens Precedent / Suivant", () => {
    const els = elements(["admin-contact-table", "admin-contact-rows", "admin-contact-pages", "admin-status", "admin-error"]);
    const view = new AdminContactMessagesView(rootOf(els));
    assert.equal(view.isReady, true);
    view.showLoading();
    assert.equal(els["admin-contact-table"].getAttribute("aria-busy"), "true");
    view.endLoading();
    assert.equal(els["admin-contact-table"].getAttribute("aria-busy"), "false");

    view.showMessages({ items: [MESSAGE], limit: 20, offset: 20, hasMore: true, total: 41 });
    const [row] = els["admin-contact-rows"].children;
    assert.deepEqual(row.children.map(text).slice(2, 5), ["Lina Martin", "lina@isep.fr", "Problème technique"]);
    assert.equal(els["admin-status"].textContent, "21–21 sur 41 messages");
    assert.deepEqual(els["admin-contact-pages"].children[0].children.map(text), ["Précédent", "Suivant"]);

    view.showMessages({ items: [], limit: 20, offset: 0, hasMore: false, total: 0 });
    assert.deepEqual(els["admin-contact-pages"].children[0].children, []);
    view.showError("Erreur.");
    assert.deepEqual([els["admin-status"].textContent, els["admin-error"].textContent], ["", "Erreur."]);
  });

  it("affiche un message, son traitement et le cas introuvable", () => {
    const els = elements(["admin-contact-back", "admin-contact-message", "admin-contact-handled", "admin-contact-created",
      "admin-contact-name", "admin-contact-email", "admin-contact-subject", "admin-contact-body", "admin-contact-handle",
      "admin-status", "admin-error"]);
    els["admin-contact-message"].hidden = true;
    const view = new AdminContactMessageView(rootOf(els));
    assert.equal(view.isReady, true);
    let clicks = 0;
    view.bind({ onHandle: () => { clicks += 1; } });
    els["admin-contact-handle"].fire("click");
    assert.equal(clicks, 1);

    view.showLoading();
    assert.equal(els["admin-contact-message"].getAttribute("aria-busy"), "true");
    view.endLoading();
    view.showMessage(MESSAGE);
    assert.deepEqual([els["admin-contact-handled"].textContent, els["admin-contact-subject"].textContent,
      els["admin-contact-body"].textContent, els["admin-contact-handle"].hidden, els["admin-contact-message"].hidden],
    ["À traiter", "Problème technique", "Le planning ne charge pas.", false, false]);

    view.showHandling();
    assert.equal(els["admin-contact-handle"].disabled, true);
    view.showHandled({ ...MESSAGE, handled: true, handledAt: "2026-12-15T10:00:00+00:00" });
    assert.match(els["admin-contact-handled"].textContent, /^Traité le /);
    assert.deepEqual([els["admin-contact-handle"].hidden, els["admin-contact-handle"].disabled], [true, false]);
    assert.equal(els["admin-status"].textContent, "Message marqué comme traité.");

    view.showNotFound();
    assert.equal(els["admin-contact-message"].hidden, true);
    assert.equal(els["admin-error"].textContent, "Ce message n'existe pas ou plus.");
  });
});
