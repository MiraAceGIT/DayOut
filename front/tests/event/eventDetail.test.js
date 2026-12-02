import assert from "node:assert/strict";
import { describe, it } from "node:test";
import { toEvent } from "../../src/model/mappers/event/eventMapper.js";
import { eventDto } from "../fixtures.js";

const creator = { id: "0193a1b2-7c3d-7e4f-8a5b-6c7d8e9f0a1b", displayName: "Garage ISEP", description: "Club étudiant", avatarUrl: null, schoolName: "ISEP" };

describe("detail d'evenement", () => {
  it("normalise les donnees de l'evenement et le profil public du createur", () => {
    const detail = toEvent({ ...eventDto({ registeredCount: 3 }), creator });
    assert.equal(detail.id, 1);
    assert.equal(detail.registeredCount, 3);
    assert.equal(detail.remainingPlaces, 247);
    assert.deepEqual(detail.creator, { id: "0193a1b2-7c3d-7e4f-8a5b-6c7d8e9f0a1b", displayName: "Garage ISEP", description: "Club étudiant", avatarUrl: null, schoolName: "ISEP" });
  });

  it("conserve les champs optionnels absents du profil public", () => {
    const detail = toEvent({ ...eventDto(), creator: { ...creator, description: null, schoolName: null } });
    assert.equal(detail.creator.description, null);
    assert.equal(detail.creator.schoolName, null);
  });
});
