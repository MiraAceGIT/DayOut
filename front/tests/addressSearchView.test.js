// Vue du champ "Point choisi" : clavier, suggestions perimees, saisie protegee pendant la frappe.
import assert from "node:assert/strict";
import { beforeEach, describe, it } from "node:test";

class FakeNode {}
class FakeElement extends FakeNode {
  constructor(tag = "div") {
    super();
    this.tagName = tag.toUpperCase();
    this.attributes = {};
    this.children = [];
    this.dataset = {};
    this.className = "";
    this.hidden = false;
    this.value = "";
    this.textContent = "";
    this.id = "";
    /** @type {Record<string, (event: any) => void>} */
    this.listeners = {};
  }
  setAttribute(name, value) {
    this.attributes[name] = String(value);
    if (name === "id") this.id = String(value);
  }
  getAttribute(name) { return this.attributes[name] ?? null; }
  removeAttribute(name) { delete this.attributes[name]; }
  append(...nodes) { this.children.push(...nodes); }
  replaceChildren(...nodes) { this.children = nodes; }
  addEventListener(type, fn) { this.listeners[type] = fn; }
  select() {}
  scrollIntoView() {}
  fire(type, event = {}) {
    this.listeners[type]?.({ preventDefault() {}, target: this, ...event });
  }
}
globalThis.Node = /** @type {any} */ (FakeNode);
/** @type {any} */
const fakeDocument = {
  baseURI: "https://dayout.example/",
  activeElement: null,
  createElement: (tag) => new FakeElement(tag),
};
globalThis.document = fakeDocument;

const { AddressSearch } = await import("../src/view/home/pointCard/AddressSearch.js");

const HAUSSMANN = { label: "40 Boulevard Haussmann 75009 Paris", lat: 48.8732, lng: 2.3324 };
const LAZARE = { label: "Gare Saint-Lazare, 75008 Paris", lat: 48.8775, lng: 2.3248 };

function setup() {
  const els = {
    formEl: new FakeElement("form"),
    inputEl: new FakeElement("input"),
    listEl: new FakeElement("ul"),
    statusEl: new FakeElement("p"),
  };
  els.listEl.id = "home-address-list";
  els.inputEl.value = "ISEP";
  const search = new AddressSearch(els);
  const events = { inputs: /** @type {string[]} */ ([]), chosen: /** @type {any[]} */ ([]), cancels: 0 };
  search.bind({
    onInput: (text) => events.inputs.push(text),
    onChoose: (item) => events.chosen.push(item),
    onCancel: () => { events.cancels += 1; },
  });
  return { search, els, events };
}

function type(els, text) {
  fakeDocument.activeElement = els.inputEl;
  els.inputEl.value = text;
  els.inputEl.fire("input");
}

beforeEach(() => { fakeDocument.activeElement = null; });

describe("AddressSearch (vue)", () => {
  it("fleches puis Entree choisissent l'option active", () => {
    const { search, els, events } = setup();
    type(els, "gare");
    search.showSuggestions([HAUSSMANN, LAZARE], "gare");
    els.inputEl.fire("keydown", { key: "ArrowDown" });
    els.inputEl.fire("keydown", { key: "ArrowDown" });
    assert.equal(els.inputEl.getAttribute("aria-activedescendant"), "home-address-list-1");
    els.formEl.fire("submit");
    assert.deepEqual(events.chosen, [LAZARE]);
    assert.equal(els.inputEl.value, LAZARE.label);
    assert.equal(els.listEl.hidden, true);
  });

  it("Entree ne choisit pas une suggestion de l'ancien texte", () => {
    const { search, els, events } = setup();
    type(els, "haussmann");
    search.showSuggestions([HAUSSMANN], "haussmann");
    type(els, "gare saint lazare"); // nouvelle frappe, resultats pas encore arrives
    els.formEl.fire("submit");
    assert.deepEqual(events.chosen, []);
  });

  it("n'ecrase pas la saisie en cours, puis reprend le point a la sortie du champ", () => {
    const { search, els, events } = setup();
    type(els, "40 bd hau");
    search.setValue("77 Rue de Provence 75009 Paris"); // geolocalisation arrivee pendant la frappe
    assert.equal(els.inputEl.value, "40 bd hau");
    fakeDocument.activeElement = null;
    els.inputEl.fire("blur");
    assert.equal(els.inputEl.value, "77 Rue de Provence 75009 Paris");
    assert.equal(events.cancels, 1);
  });

  it("Echap ferme la liste, puis remet le point actuel", () => {
    const { search, els } = setup();
    type(els, "hauss");
    search.showSuggestions([HAUSSMANN], "hauss");
    els.inputEl.fire("keydown", { key: "Escape" });
    assert.equal(els.listEl.hidden, true);
    assert.equal(els.inputEl.value, "hauss");
    els.inputEl.fire("keydown", { key: "Escape" });
    assert.equal(els.inputEl.value, "ISEP");
  });
});
