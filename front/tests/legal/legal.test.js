import assert from "node:assert/strict";
import { describe, it } from "node:test";

globalThis.window = /** @type {Window & typeof globalThis} */ ({});
const { LegalEditController } = await import("../../src/controller/legal/LegalEditController.js");
const { fetchLegalPage, updateLegalPage, rejectedLegalFields } = await import("../../src/model/services/legalService.js");
const { toLegalPage, toLegalPageUpdateDto } = await import("../../src/model/mappers/legal/legalMapper.js");
const { toLegalType, validateLegalPage } = await import("../../src/model/domain/legalPage.js");
const { parseMarkdown, parseInline } = await import("../../src/shared/markdown.js");
const { ApiError } = await import("../../src/core/api.js");
const { legalAccessMessage, legalFieldMessage, legalSavedMessage, legalUpdatedLabel } = await import("../../src/view/legal/legalMessages.js");
delete globalThis.window;

/** @type {import("../../src/model/dto/legalDto.js").LegalPageDto} */
const dto = { type: "mentions", title: "Mentions légales", body_md: "## Éditeur", updated_at: "2026-12-01T14:30:00+00:00" };
/** @type {import("../../src/model/mappers/legal/legalMapper.js").LegalPage} */
const page = { type: "mentions", title: "Mentions légales", bodyMd: "## Éditeur", updatedAt: "2026-12-01T14:30:00+00:00" };

describe("Pages légales : modèle", () => {
  it("convertit le JSON de l'API et le corps de la modification", () => {
    assert.deepEqual(toLegalPage(dto), page);
    assert.deepEqual(toLegalPageUpdateDto({ title: "T", bodyMd: "B" }), { title: "T", body_md: "B" });
  });

  it("ne connaît que les deux types de page", () => {
    assert.equal(toLegalType("cgu"), "cgu");
    assert.equal(toLegalType("mentions"), "mentions");
    for (const value of ["privacy", "CGU", "", null, undefined, "__proto__"]) assert.equal(toLegalType(value), null, String(value));
  });

  it("refuse un texte vide ou trop long, comme le back", () => {
    assert.deepEqual(validateLegalPage({ title: "T", bodyMd: "B" }), {});
    assert.deepEqual(validateLegalPage({ title: "  ", bodyMd: "\n" }), { title: "required", body_md: "required" });
    assert.deepEqual(validateLegalPage({ title: "a".repeat(161), bodyMd: "a".repeat(100001) }), { title: "too_long", body_md: "too_long" });
    assert.deepEqual(validateLegalPage({ title: "a".repeat(160), bodyMd: "a".repeat(100000) }), {});
  });

  it("compte les caractères comme le back : un emoji vaut 1", () => {
    assert.deepEqual(validateLegalPage({ title: "😀".repeat(160), bodyMd: "😀".repeat(100000) }), {});
    assert.deepEqual(validateLegalPage({ title: "😀".repeat(161), bodyMd: "B" }), { title: "too_long" });
  });
});

describe("Pages légales : Markdown sans HTML", () => {
  it("lit titres, paragraphes, listes, gras, italique et liens", () => {
    assert.deepEqual(parseMarkdown("# Titre\n\n  Ligne un\n  ligne deux\n\n* **Gras** et *italique*\n- [Site](https://dayout.fr)\n\n1. Premier\n2) Second"), [
      { type: "heading", level: 2, children: [{ type: "text", text: "Titre" }] },
      { type: "paragraph", children: [{ type: "text", text: "Ligne un" }, { type: "break" }, { type: "text", text: "ligne deux" }] },
      { type: "list", ordered: false, items: [
        [{ type: "strong", children: [{ type: "text", text: "Gras" }] }, { type: "text", text: " et " },
          { type: "em", children: [{ type: "text", text: "italique" }] }],
        [{ type: "link", href: "https://dayout.fr", children: [{ type: "text", text: "Site" }] }],
      ] },
      { type: "list", ordered: true, start: 1, items: [[{ type: "text", text: "Premier" }], [{ type: "text", text: "Second" }]] },
    ]);
  });

  it("garde les retours à la ligne d'une adresse, une ligne vide sépare les paragraphes", () => {
    assert.deepEqual(parseMarkdown("DayOut SAS\n10 rue X\r\n75001 Paris\n\nHébergeur"), [
      { type: "paragraph", children: [{ type: "text", text: "DayOut SAS" }, { type: "break" }, { type: "text", text: "10 rue X" },
        { type: "break" }, { type: "text", text: "75001 Paris" }] },
      { type: "paragraph", children: [{ type: "text", text: "Hébergeur" }] },
    ]);
  });

  it("garde le numéro d'un article et rattache une ligne en retrait à son élément de liste", () => {
    assert.deepEqual(parseMarkdown("3. Responsabilité"), [{ type: "list", ordered: true, start: 3, items: [[{ type: "text", text: "Responsabilité" }]] }]);
    assert.deepEqual(parseMarkdown("1. Premier\n2. Deuxième long\n   suite\n3. Troisième"), [
      { type: "list", ordered: true, start: 1, items: [
        [{ type: "text", text: "Premier" }],
        [{ type: "text", text: "Deuxième long" }, { type: "break" }, { type: "text", text: "suite" }],
        [{ type: "text", text: "Troisième" }],
      ] },
    ]);
    assert.deepEqual(parseMarkdown("- a\nTexte").map((b) => b.type), ["list", "paragraph"], "une ligne sans retrait termine la liste");
  });

  it("décale les titres sous le h1 de la page et les borne à h4", () => {
    assert.deepEqual(parseMarkdown("## A\n### B\n###### C").map((b) => b.type === "heading" && b.level), [3, 4, 4]);
  });

  it("garde le HTML saisi comme du texte", () => {
    const text = "<script>alert(1)</script> <img src=x onerror=alert(1)>";
    assert.deepEqual(parseMarkdown(text), [{ type: "paragraph", children: [{ type: "text", text }] }]);
  });

  it("ne rend cliquables que les liens http(s) absolus", () => {
    for (const href of ["javascript:alert(1)", "JAVASCRIPT:alert(1)", "java\tscript:alert(1)", "data:text/html,x", "/admin", "//evil.fr", "https://a b"]) {
      assert.deepEqual(parseInline(`[clic](${href})`), [{ type: "text", text: "clic" }], href);
    }
    assert.deepEqual(parseInline("[ok](HTTP://isep.fr/x?y=1)"), [{ type: "link", href: "HTTP://isep.fr/x?y=1", children: [{ type: "text", text: "ok" }] }]);
  });

  it("garde un texte entre crochets avant un lien, sans les fusionner", () => {
    assert.deepEqual(parseInline("Éditeur : [à compléter], voir [site](https://dayout.fr)"), [
      { type: "text", text: "Éditeur : [à compléter], voir " },
      { type: "link", href: "https://dayout.fr", children: [{ type: "text", text: "site" }] },
    ]);
    assert.deepEqual(parseInline("[a] (b)"), [{ type: "text", text: "[a] (b)" }], "un espace entre ] et ( : pas un lien");
  });

  it("garde un lien dont le texte contient des crochets ou dont la cible contient des parenthèses", () => {
    assert.deepEqual(parseInline("[Article [L.111-1]](https://legifrance.fr/x)"), [
      { type: "link", href: "https://legifrance.fr/x", children: [{ type: "text", text: "Article [L.111-1]" }] },
    ]);
    assert.deepEqual(parseInline("[RGPD](https://fr.wikipedia.org/wiki/R(UE)_2016)"), [
      { type: "link", href: "https://fr.wikipedia.org/wiki/R(UE)_2016", children: [{ type: "text", text: "RGPD" }] },
    ]);
  });

  it("ne met en forme qu'une marque collée au texte", () => {
    for (const text of ["prix 5 * 3 et 2 * 4", "(*) note (*)", "a ** b ** c", "* puce isolée"]) {
      assert.deepEqual(parseInline(text), [{ type: "text", text }], text);
    }
    assert.deepEqual(parseInline("*a **b** c*"), [{ type: "em", children: [
      { type: "text", text: "a " }, { type: "strong", children: [{ type: "text", text: "b" }] }, { type: "text", text: " c" },
    ] }]);
    assert.deepEqual(parseInline("*a ** b*"), [{ type: "em", children: [{ type: "text", text: "a ** b" }] }], "** isolé dans l'italique");
    assert.deepEqual(parseInline("*a *b **c** d"), [
      { type: "text", text: "*a *b " }, { type: "strong", children: [{ type: "text", text: "c" }] }, { type: "text", text: " d" },
    ], "italiques non fermés autour d'un gras");
    assert.deepEqual(parseInline("**gras *et italique***"), [{ type: "strong", children: [
      { type: "text", text: "gras " }, { type: "em", children: [{ type: "text", text: "et italique" }] },
    ] }]);
  });

  it("lit un lien avant l'italique : un astérisque dans l'adresse ne coupe rien", () => {
    assert.deepEqual(parseInline("*[lien](https://a.fr/x*y)*"), [{ type: "em", children: [
      { type: "link", href: "https://a.fr/x*y", children: [{ type: "text", text: "lien" }] },
    ] }]);
  });

  it("laisse en texte une marque non fermée ou vide", () => {
    for (const text of ["**pas fermé", "*seul", "[lien sans cible]", "[](https://a.fr", "[a](https://a.fr", "[sans fin", "****"]) {
      const inlines = parseInline(text);
      assert.ok(inlines.every((node) => node.type === "text"), text);
      assert.equal(inlines.map((node) => node.type === "text" ? node.text : "").join(""), text);
    }
  });

  it("accepte un texte vide ou des fins de ligne Windows", () => {
    assert.deepEqual(parseMarkdown(""), []);
    assert.deepEqual(parseMarkdown("A\r\n\r\nB").map((b) => b.type), ["paragraph", "paragraph"]);
  });
});

describe("Pages légales : API", () => {
  it("lit une page par son type sur la route publique", async (t) => {
    t.mock.method(globalThis, "fetch", async (url, options) => {
      assert.equal(new URL(url).pathname, "/legal/mentions");
      assert.equal(options.method, "GET");
      return Response.json({ data: dto });
    });
    assert.deepEqual(await fetchLegalPage("mentions"), page);
  });

  it("envoie titre et texte en PATCH et renvoie la nouvelle date", async (t) => {
    t.mock.method(globalThis, "fetch", async (url, options) => {
      assert.equal(new URL(url).pathname, "/legal/cgu");
      assert.equal(options.method, "PATCH");
      assert.equal(options.headers["Content-Type"], "application/json");
      assert.deepEqual(JSON.parse(options.body), { title: "CGU", body_md: "Texte" });
      return Response.json({ data: { ...dto, type: "cgu", title: "CGU", body_md: "Texte", updated_at: "2026-12-02T08:00:00+00:00" } });
    });
    const saved = await updateLegalPage("cgu", { title: "CGU", bodyMd: "Texte" });
    assert.equal(saved.updatedAt, "2026-12-02T08:00:00+00:00");
  });

  it("garde seulement les champs du formulaire dans une 422", () => {
    const error = new ApiError("x", { status: 422, code: "VALIDATION_ERROR", details: { body_md: "too long", slug: "ignored" } });
    assert.deepEqual(rejectedLegalFields(error), ["body_md"]);
  });
});

function editViewStub(values = { title: "Mentions légales", bodyMd: "## Éditeur" }) {
  return {
    isReady: true, values, tabs: null, page: null, preview: null, fieldErrors: {}, focus: false, saved: null,
    submitError: "", denied: null, loadError: "", submitting: false, edits: 0, previews: 0,
    input: () => {}, submit: () => {}, retry: () => {},
    bind({ onInput, onSubmit, onRetry }) { this.input = onInput; this.submit = onSubmit; this.retry = onRetry; },
    showTabs(type) { this.tabs = type; },
    readValues() { return this.values; },
    showLoading() {}, endLoading() {},
    showError(message) { this.loadError = message; },
    showPage(value) { this.page = value; },
    showPreview(markdown) { this.preview = markdown; this.previews++; },
    showEdited() { this.edits++; this.saved = null; },
    showFieldErrors(errors, { focus = false } = {}) { this.fieldErrors = errors; this.focus = focus; },
    showSubmitting() { this.submitting = true; this.submitError = ""; },
    endSubmitting() { this.submitting = false; },
    showSubmitError(message) { this.submitError = message; },
    showAccessDenied(reason) { this.denied = reason; },
    showSaved(value) { this.saved = value; },
  };
}

describe("Pages légales : back-office", () => {
  it("ouvre le formulaire du type demandé, prérempli", async () => {
    const view = editViewStub();
    await new LegalEditController({ view, loadPage: async (type) => ({ ...page, type }) }).start({ type: "mentions" });
    assert.equal(view.tabs, "mentions");
    assert.equal(view.page.type, "mentions");
  });

  it("met à jour l'aperçu à chaque saisie, sans erreur avant le premier envoi", async () => {
    const view = editViewStub({ title: "", bodyMd: "# Nouveau" });
    await new LegalEditController({ view, loadPage: async () => page }).start({ type: "mentions" });
    view.input();
    assert.equal(view.preview, "# Nouveau");
    assert.deepEqual(view.fieldErrors, {});
  });

  it("enregistre le type et les valeurs saisies puis affiche la nouvelle date", async () => {
    const view = editViewStub({ title: "Mentions légales", bodyMd: "## Hébergeur" });
    /** @type {any[]} */
    const calls = [];
    const saved = { ...page, bodyMd: "## Hébergeur", updatedAt: "2026-12-02T08:00:00+00:00" };
    const controller = new LegalEditController({ view, loadPage: async () => page, savePage: async (...args) => { calls.push(args); return saved; } });
    await controller.start({ type: "mentions" });
    await controller.submit();
    assert.equal(calls.length, 1);
    assert.equal(calls[0][0], "mentions");
    assert.deepEqual(calls[0][1], { title: "Mentions légales", bodyMd: "## Hébergeur" });
    assert.deepEqual(view.saved, saved);
    assert.equal(view.submitting, false);
  });

  it("n'envoie rien tant qu'un champ est vide", async () => {
    const view = editViewStub({ title: "Mentions légales", bodyMd: "   " });
    let calls = 0;
    const controller = new LegalEditController({ view, loadPage: async () => page, savePage: async () => { calls++; return page; } });
    await controller.start({ type: "mentions" });
    await controller.submit();
    assert.equal(calls, 0);
    assert.deepEqual(view.fieldErrors, { body_md: "required" });
    assert.equal(view.focus, true);
  });

  it("explique un refus d'accès : connexion manquante ou compte non administrateur", async () => {
    for (const [status, reason] of /** @type {Array<[number, string]>} */ ([[401, "login"], [403, "forbidden"]])) {
      const view = editViewStub();
      const controller = new LegalEditController({ view, loadPage: async () => page,
        savePage: async () => { throw new ApiError("x", { status, code: status === 401 ? "UNAUTHORIZED" : "LEGAL_ADMIN_REQUIRED" }); } });
      await controller.start({ type: "cgu" });
      await controller.submit();
      assert.equal(view.denied, reason, String(status));
      assert.equal(view.submitError, "");
      assert.equal(view.saved, null);
    }
  });

  it("place une 422 du serveur sous le champ concerné", async () => {
    const view = editViewStub();
    const controller = new LegalEditController({ view, loadPage: async () => page,
      savePage: async () => { throw new ApiError("x", { status: 422, code: "VALIDATION_ERROR", details: { title: "Must be at most 160 characters" } }); } });
    await controller.start({ type: "cgu" });
    await controller.submit();
    assert.deepEqual(view.fieldErrors, { title: "rejected" });
  });

  it("affiche un message général pour une autre panne", async () => {
    const view = editViewStub();
    const controller = new LegalEditController({ view, loadPage: async () => page,
      savePage: async () => { throw new ApiError("x", { status: 500 }); } });
    await controller.start({ type: "cgu" });
    await controller.submit();
    assert.ok(view.submitError);
    assert.equal(view.denied, null);
  });

  it("affiche un message général pour une 422 sans champ du formulaire ou une erreur hors API", async (t) => {
    t.mock.method(console, "error", () => {});
    const failures = [
      new ApiError("x", { status: 422, code: "VALIDATION_ERROR", details: { slug: "Unknown field" } }),
      new TypeError("Failed to fetch"),
    ];
    for (const failure of failures) {
      const view = editViewStub();
      const controller = new LegalEditController({ view, loadPage: async () => page, savePage: async () => { throw failure; } });
      await controller.start({ type: "cgu" });
      await controller.submit();
      assert.ok(view.submitError, failure.message);
      assert.deepEqual(view.fieldErrors, {}, failure.message);
      assert.equal(view.saved, null, failure.message);
    }
  });

  it("vérifie les champs en direct après un premier envoi", async () => {
    const view = editViewStub({ title: "", bodyMd: "Texte" });
    const controller = new LegalEditController({ view, loadPage: async () => page, savePage: async () => page });
    await controller.start({ type: "cgu" });
    await controller.submit();
    assert.deepEqual(view.fieldErrors, { title: "required" });
    view.values = { title: "Titre", bodyMd: "Texte" };
    view.input();
    assert.deepEqual(view.fieldErrors, {});
    assert.equal(view.focus, false, "la saisie ne vole pas le focus");
  });

  it("efface « Modifications enregistrées » dès que le texte change, sans reconstruire l'aperçu pour le titre", async () => {
    const view = editViewStub({ title: "Mentions légales", bodyMd: "## Éditeur" });
    const controller = new LegalEditController({ view, loadPage: async () => page, savePage: async () => page });
    await controller.start({ type: "mentions" });
    await controller.submit();
    assert.deepEqual(view.saved, page);

    const previews = view.previews;
    view.values = { title: "Mentions légales DayOut", bodyMd: "## Éditeur" };
    view.input();
    assert.equal(view.saved, null, "la confirmation ne reste pas après une modification");
    assert.equal(view.previews, previews, "frappe dans le titre : aperçu inchangé");

    view.values = { title: "Mentions légales DayOut", bodyMd: "## Hébergeur" };
    view.input();
    assert.equal(view.previews, previews + 1);
    assert.equal(view.preview, "## Hébergeur");
  });

  it("branche le bouton Réessayer et l'envoi du formulaire sur le contrôleur", async () => {
    const view = editViewStub();
    let loads = 0;
    let saves = 0;
    await new LegalEditController({ view, loadPage: async () => { loads++; return page; }, savePage: async () => { saves++; return page; } })
      .start({ type: "mentions" });
    await view.retry();
    await view.submit();
    assert.equal(loads, 2);
    assert.equal(saves, 1);
    assert.deepEqual(view.saved, page);
  });

  it("ignore un second clic pendant l'enregistrement", async () => {
    const view = editViewStub();
    /** @type {(value: typeof page) => void} */
    let release = () => {};
    let saves = 0;
    const controller = new LegalEditController({ view, loadPage: async () => page,
      savePage: () => { saves++; return new Promise((resolve) => { release = resolve; }); } });
    await controller.start({ type: "cgu" });
    const first = controller.submit();
    await controller.submit();
    release(page);
    await first;
    assert.equal(saves, 1);
  });

  it("ne démarre pas sans le HTML de la page, une seconde fois, ni après abandon de la navigation", async () => {
    let loads = 0;
    const loadPage = async () => { loads++; return page; };

    await new LegalEditController({ view: { ...editViewStub(), isReady: false }, loadPage }).start({ type: "cgu" });
    assert.equal(loads, 0, "HTML incomplet");

    const aborted = new AbortController();
    aborted.abort();
    await new LegalEditController({ view: editViewStub(), loadPage }).start({ type: "cgu", signal: aborted.signal });
    assert.equal(loads, 0, "navigation abandonnée");

    const controller = new LegalEditController({ view: editViewStub(), loadPage });
    await controller.start({ type: "cgu" });
    await controller.start({ type: "mentions" });
    assert.equal(loads, 1, "second démarrage");
    assert.equal(controller.type, "cgu");
  });
});

describe("Pages légales : cas limites du modèle et du Markdown", () => {
  it("remplace un champ absent de la réponse par une chaîne vide", () => {
    assert.deepEqual(toLegalPage(/** @type {any} */ ({ type: "cgu" })), { type: "cgu", title: "", bodyMd: "", updatedAt: "" });
  });

  it("ne garde aucun champ d'une 422 sans détails", () => {
    assert.deepEqual(rejectedLegalFields(new ApiError("x", { status: 422, code: "VALIDATION_ERROR" })), []);
  });

  it("lit un texte absent comme vide et sépare deux listes de types différents", () => {
    assert.deepEqual(parseMarkdown(/** @type {any} */ (null)), []);
    assert.deepEqual(parseMarkdown(/** @type {any} */ (undefined)), []);
    assert.deepEqual(parseMarkdown("- a\n1. b\n- c").map((b) => b.type === "list" && b.ordered), [false, true, false]);
  });
});

describe("Pages légales : messages du back-office", () => {
  it("affiche la date de mise à jour en heure de Paris, et rien pour une date illisible", () => {
    assert.equal(legalUpdatedLabel("2026-12-01T14:30:00+00:00"), "Dernière mise à jour : 1 décembre 2026 à 15:30");
    assert.equal(legalUpdatedLabel(""), "");
    assert.equal(legalUpdatedLabel("pas une date"), "");
  });

  it("confirme l'enregistrement, avec la nouvelle date quand elle est lisible", () => {
    assert.equal(legalSavedMessage("2026-12-01T14:30:00+00:00"), "Modifications enregistrées. Dernière mise à jour : 1 décembre 2026 à 15:30.");
    assert.equal(legalSavedMessage(""), "Modifications enregistrées.");
  });

  it("explique chaque erreur de champ avec les limites du back", () => {
    assert.equal(legalFieldMessage("title", "required"), "Le titre ne peut pas être vide.");
    assert.equal(legalFieldMessage("body_md", "required"), "Le contenu ne peut pas être vide.");
    assert.equal(legalFieldMessage("title", "too_long"), "Le titre dépasse 160 caractères.");
    assert.equal(legalFieldMessage("body_md", "too_long"), `Le contenu dépasse ${(100000).toLocaleString("fr-FR")} caractères.`);
    assert.equal(legalFieldMessage("title", "rejected"), "Le titre a été refusé par le serveur. Vérifie-le puis réessaie.");
  });

  it("distingue connexion manquante et compte non administrateur", () => {
    assert.match(legalAccessMessage("login"), /^Connecte-toi avec un compte administrateur/);
    assert.equal(legalAccessMessage("forbidden"), "Seuls les administrateurs peuvent modifier les pages légales.");
  });
});
