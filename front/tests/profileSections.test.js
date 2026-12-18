import { describe, it } from "node:test";
import assert from "node:assert/strict";
import { PROFILE_SECTIONS, sectionOf } from "../src/view/profile/profileSections.js";

describe("profil : sections", () => {
  it("ouvre la section demandee, ou Mon compte si elle est inconnue ou absente", () => {
    assert.equal(sectionOf("password"), "password");
    assert.equal(sectionOf("inconnue"), "account");
    assert.equal(sectionOf(null), "account");
  });

  it("donne a chaque section un panneau distinct", () => {
    const panels = PROFILE_SECTIONS.map(({ panel }) => panel);
    assert.equal(new Set(panels).size, panels.length);
  });
});
