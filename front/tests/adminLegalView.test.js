import assert from "node:assert/strict";
import { describe, it } from "node:test";

// Faux DOM minimal (comme addressSearchView.test.js) : la vue du back-office et le rendu Markdown sans navigateur.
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
    this.value = "";
    this.textContent = "";
    this.id = "";
    this.focused = false;
    /** @type {Record<string, (event: any) => void>} */
    this.listeners = {};
  }
  setAttribute(name, value) { this.attributes[name] = String(value); }
  getAttribute(name) { return this.attributes[name] ?? null; }
  removeAttribute(name) { delete this.attributes[name]; }
  append(...nodes) { this.children.push(...nodes); }
  replaceChildren(...nodes) { this.children = nodes; }
  addEventListener(type, fn) { this.listeners[type] = fn; }
  closest() { return null; }
  querySelector() { return null; }
  /** @param {any} _node */
  after(_node) {}
  focus() { this.focused = true; }
  fire(type) { this.listeners[type]?.({ preventDefault() { this.prevented = true; } }); }
}

/** Formulaire : ses champs par nom, et les messages d'erreur poses apres eux par shared/forms.js. */
class FakeForm extends FakeElement {
  /** @param {Record<string, FakeElement>} fields */
  constructor(fields) {
    super("form");
    this.fields = fields;
    /** @type {FakeElement[]} */
    this.errors = [];
    this.elements = { namedItem: (/** @type {string} */ name) => this.fields[name] ?? null };
    for (const field of Object.values(fields)) {
      field.after = (/** @type {FakeElement & { remove?: () => void }} */ p) => {
        p.remove = () => { this.errors = this.errors.filter((e) => e !== p); };
        this.errors.push(p);
      };
    }
  }
  /** @param {string} selector */
  querySelectorAll(selector) {
    if (selector.startsWith("p.")) return [...this.errors];
    const controls = Object.values(this.fields);
    if (selector === "[aria-describedby]") return controls.filter((c) => c.getAttribute("aria-describedby") !== null);
    return controls.filter((c) => c.getAttribute("aria-invalid") === "true");
  }
}

globalThis.Node = /** @type {any} */ (FakeNode);
globalThis.Element = /** @type {any} */ (FakeElement);
globalThis.HTMLElement = /** @type {any} */ (FakeElement);
// createElementNS : les icones SVG du menu admin.
globalThis.document = /** @type {any} */ ({ baseURI: "https://dayout.example/", createElement: (tag) => new FakeElement(tag),
  createElementNS: (_ns, tag) => new FakeElement(tag) });
globalThis.window = /** @type {Window & typeof globalThis} */ ({});
const { AdminLegalView } = await import("../src/view/admin/AdminLegalView.js");
const { renderMarkdownBlocks } = await import("../src/view/legal/legalMarkdown.js");
const { mountAdminLegal } = await import("../src/pages/admin.js");
delete globalThis.window;

/** Texte rendu d'un noeud (chaines et enfants). @param {any} node @returns {string} */
function text(node) {
  return typeof node === "string" ? node : node.textContent + node.children.map(text).join("");
}

function setup() {
  const form = new FakeForm({ title: new FakeElement("input"), content: new FakeElement("textarea") });
  const ids = ["admin-legal-tabs", "admin-status", "admin-error", "admin-legal-retry", "admin-legal-updated", "admin-legal-submit",
    "admin-legal-public", "admin-legal-preview-section", "admin-legal-preview-heading", "admin-legal-preview", "admin-nav"];
  /** @type {Record<string, any>} */
  const els = Object.fromEntries(ids.map((id) => [id, new FakeElement()]));
  els["admin-legal-form"] = form;
  const root = /** @type {any} */ ({ querySelector: (/** @type {string} */ sel) => els[sel.slice(1)] ?? null });
  return { root, els, form, view: new AdminLegalView(root) };
}

const page = { slug: "cgu", title: "CGU", content: "# CGU\n\n## Article 1\n\n- **Point** un\n- deux\nTexte", updatedAt: new Date("2026-12-16T09:00:00Z") };

describe("rendu Markdown des pages legales (page publique et apercu)", () => {
  it("rend titres, listes, paragraphes et gras, sans HTML brut", () => {
    const blocks = renderMarkdownBlocks("# Titre\n## Sous-titre\n- **Gras** puis texte\n- deux\n\nParagraphe <b>non interprete</b>\r\n- seul");
    assert.deepEqual(blocks.map((b) => /** @type {any} */ (b).tagName), ["H1", "H2", "UL", "P", "UL"]);
    const list = /** @type {any} */ (blocks[2]);
    assert.equal(list.children.length, 2);
    assert.equal(list.children[0].children[0].tagName, "STRONG");
    assert.equal(text(list.children[0]), "Gras puis texte");
    assert.equal(text(blocks[3]), "Paragraphe <b>non interprete</b>");
  });

  it("ne rend rien pour un texte vide, et laisse les ** isoles tels quels", () => {
    assert.deepEqual(renderMarkdownBlocks(""), []);
    assert.equal(text(renderMarkdownBlocks("a **** b")[0]), "a **** b");
  });
});

describe("vue du back-office des pages legales", () => {
  it("est prete quand la page contient tous ses elements", () => {
    assert.equal(setup().view.isReady, true);
    assert.equal(new AdminLegalView(/** @type {any} */ ({ querySelector: () => null })).isReady, false);
  });

  it("affiche onglets, texte, date, lien public et apercu de la page chargee", () => {
    const { view, els, form } = setup();
    view.showTabs([{ label: "CGU", href: "https://dayout.example/admin/legal?page=cgu", current: true },
      { label: "Mentions légales", href: "https://dayout.example/admin/legal?page=mentions-legales", current: false }]);
    assert.deepEqual(els["admin-legal-tabs"].children.map((a) => [text(a), a.getAttribute("aria-current")]),
      [["CGU", "page"], ["Mentions légales", null]]);

    view.showLoading();
    assert.equal(form.hidden, true);
    assert.equal(els["admin-status"].textContent, "Chargement de la page…");
    view.showPage(page, "/cgu");
    view.endLoading();
    assert.equal(form.fields.title.value, "CGU");
    assert.equal(form.fields.content.value, page.content);
    assert.equal(els["admin-legal-updated"].textContent, "Dernière mise à jour le 16 décembre 2026");
    assert.match(els["admin-legal-public"].href, /\/cgu$/);
    assert.equal(text(els["admin-legal-preview-heading"]), "CGU");
    assert.deepEqual(els["admin-legal-preview"].children.map((b) => b.tagName), ["H1", "H2", "UL", "P"]);
    assert.equal(form.hidden || els["admin-legal-preview-section"].hidden || !els["admin-legal-retry"].hidden, false);
  });

  it("lit les valeurs saisies (titre sans espaces autour) et relaie saisie, envoi et Reessayer", () => {
    const { view, form, els } = setup();
    form.fields.title.value = "  CGU  ";
    form.fields.content.value = " # CGU ";
    assert.deepEqual(view.readValues(), { title: "CGU", content: " # CGU " });

    const calls = /** @type {string[]} */ ([]);
    view.bind({ onInput: () => calls.push("input"), onSubmit: () => calls.push("submit"), onRetry: () => calls.push("retry") });
    form.fire("input");
    form.fire("submit");
    els["admin-legal-retry"].fire("click");
    assert.deepEqual(calls, ["input", "submit", "retry"]);
  });

  it("place les erreurs sous les champs, les autres dans l'alerte, et les efface au rechargement", () => {
    const { view, form, els } = setup();
    view.showFieldErrors({ content: "Ce champ est obligatoire.", body: "Rien à modifier." }, { focus: true });
    assert.equal(form.fields.content.getAttribute("aria-invalid"), "true");
    assert.equal(form.fields.content.focused, true);
    assert.deepEqual(form.errors.map((p) => [p.id, p.textContent]), [["content-error", "Ce champ est obligatoire."]]);
    assert.equal(els["admin-error"].textContent, "Rien à modifier.");

    view.showPage(page, "/cgu");
    assert.deepEqual(form.errors, []);
    assert.equal(form.fields.content.getAttribute("aria-invalid"), null);
  });

  it("bloque le bouton pendant l'envoi puis confirme, ou previent si le texte a change entre-temps", () => {
    const { view, els, form } = setup();
    view.showSubmitting();
    assert.equal(els["admin-legal-submit"].disabled, true);
    assert.equal(form.getAttribute("aria-busy"), "true");
    view.endSubmitting();
    assert.equal(els["admin-legal-submit"].disabled, false);

    view.showSaved(page, { stale: false });
    assert.match(els["admin-status"].textContent, /^Modifications enregistrées/);
    view.showEdited();
    assert.equal(els["admin-status"].textContent, "");
    view.showSaved(page, { stale: true });
    assert.match(els["admin-status"].textContent, /^Une version précédente a été enregistrée/);
  });

  it("affiche les erreurs d'envoi et de chargement, avec Reessayer pour le chargement", () => {
    const { view, els } = setup();
    els["admin-legal-retry"].hidden = true;
    view.showSubmitError("Erreur serveur.");
    assert.equal(els["admin-error"].textContent, "Erreur serveur.");
    assert.equal(els["admin-legal-retry"].hidden, true);
    view.showError("Service indisponible.");
    assert.equal(els["admin-error"].textContent, "Service indisponible.");
    assert.equal(els["admin-legal-retry"].hidden, false);
  });

  it("se monte sur /admin/legal : menu admin marque et page demandee chargee depuis l'API", async (t) => {
    t.mock.method(console, "warn", () => {}); // hors navigateur, routeUrl donne des liens file:// que h() refuse
    const urls = /** @type {string[]} */ ([]);
    t.mock.method(globalThis, "fetch", async (/** @type {string} */ url) => {
      urls.push(new URL(url).pathname);
      return Response.json({ data: { slug: "mentions-legales", title: "Mentions", content: "Hébergeur", updatedAt: "2026-12-16T09:00:00+00:00" } });
    });
    const { root, els, form } = setup();
    await mountAdminLegal(/** @type {any} */ ({ root, signal: new AbortController().signal, params: new URLSearchParams({ page: "mentions-legales" }) }));
    assert.deepEqual(urls, ["/v1/legal/mentions-legales"]);
    const list = els["admin-nav"].children.find((/** @type {any} */ el) => el.tagName === "UL");
    const current = list.children.map((/** @type {any} */ li) => li.children[0]).find((a) => a.getAttribute("aria-current") === "page");
    assert.equal(text(current), "Pages légales");
    assert.equal(form.fields.title.value, "Mentions");
  });
});
