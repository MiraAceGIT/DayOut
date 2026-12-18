import assert from "node:assert/strict";
import { describe, it } from "node:test";
import { PANEL_WIDTH, clampPanelWidth } from "../src/view/home/panelResizer/PanelResizer.js";

describe("largeur du panneau de l'accueil", () => {
  it("reste entre le minimum et le maximum", () => {
    assert.equal(clampPanelWidth(120, 1600), PANEL_WIDTH.min);
    assert.equal(clampPanelWidth(450.4, 1600), 450);
    assert.equal(clampPanelWidth(5000, 1600), PANEL_WIDTH.max);
  });

  it("laisse au moins 40 % de l'ecran a la carte", () => {
    assert.equal(clampPanelWidth(700, 1000), 600);
  });

  it("garde le minimum sur un ecran etroit plutot que d'ecraser le panneau", () => {
    assert.equal(clampPanelWidth(700, 400), PANEL_WIDTH.min);
  });
});
