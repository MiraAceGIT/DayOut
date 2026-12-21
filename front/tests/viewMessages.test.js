import assert from "node:assert/strict";
import { describe, it } from "node:test";
import { toEvent } from "../src/model/event/eventMapper.js";
import { initials, presentEventDetail } from "../src/view/event/eventDetailPresenter.js";
import { cancelConfirmation, deleteConfirmation, EVENT_ACTION_DONE, publishConfirmation,
  savedConfirmation } from "../src/view/event/eventActionsPresenter.js";
import { errorStatus, paginationStatus } from "../src/view/event/eventsMessages.js";
import { presentRegistration, REGISTRATION_DISPLAYS, registrationConfirmation, registrationErrorMessage, schoolOnlyLabel,
  UNREGISTER_CONFIRMATION } from "../src/view/event/registrationPresenter.js";
import { faqStatus } from "../src/view/faq/faqMessages.js";
import { creatorDto, eventDto } from "./fixtures.js";

describe("messages de la liste des events", () => {
  it("annonce le nombre affiche, la fin de liste et la limite de consultation", () => {
    assert.equal(paginationStatus(0, { hasMore: false }), "Aucun événement à venir.");
    assert.equal(paginationStatus(2, { hasMore: true }), "2 événements à venir affichés.");
    assert.equal(paginationStatus(1, { hasMore: false }), "1 événement à venir affiché. Tous les événements ont été affichés.");
    assert.equal(paginationStatus(3, { hasMore: false, limitReached: true }), "3 événements à venir affichés. La limite de consultation est atteinte.");
    assert.equal(errorStatus(0), "");
    assert.equal(errorStatus(2), "2 événements déjà affichés.");
  });
});

describe("messages de la FAQ", () => {
  it("decrit le resultat du filtre", () => {
    assert.equal(faqStatus(0, 0, ""), "Aucune question disponible pour le moment.");
    assert.equal(faqStatus(3, 3, "  "), "");
    assert.equal(faqStatus(0, 3, "zzz"), "Aucune question ne correspond à « zzz ».");
    assert.equal(faqStatus(2, 5, " compte "), "2 questions sur 5 correspondent à « compte ».");
  });
});

describe("presenter de la page detail", () => {
  it("compose adresse, capacite, prix et createur", () => {
    const view = presentEventDetail(toEvent({
      ...eventDto({ registeredCount: 3, capacity: 10, addressLine: "10 rue X", postalCode: "75015", city: "Paris" }),
      creator: creatorDto(),
    }));
    assert.equal(view.address, "10 rue X, 75015 Paris");
    assert.deepEqual(view.capacity, { max: 10, value: 3, label: "3 / 10" });
    assert.match(view.registrations, /^3 inscrits sur 10 places$/);
    assert.equal(view.creator.initials, initials(view.creator.name));
    assert.ok(view.tags.at(-1) === "Gratuit" || view.tags.at(-1) === "Payant");
  });

  it("gere capacite illimitee, lieu inconnu et evenement complet", () => {
    const view = presentEventDetail(toEvent({
      ...eventDto({ capacity: null, venueName: null, city: null, addressLine: null, postalCode: null }),
      creator: creatorDto(),
    }));
    assert.equal(view.capacity, null);
    assert.equal(view.place, "Lieu à préciser");
    assert.equal(view.address, "Adresse à préciser");
    assert.match(view.practicalSummary, /^Capacité illimitée · /);

    const full = presentEventDetail(toEvent({ ...eventDto({ capacity: 2, registeredCount: 2 }), creator: creatorDto() }));
    assert.equal(full.places, "Complet");
    assert.equal(initials("  garage   isep club "), "GI");
  });
});

describe("messages du bloc d'inscription", () => {
  it("chaque etat a une explication et au plus une action", () => {
    for (const [state, display] of Object.entries(REGISTRATION_DISPLAYS)) {
      assert.ok(display.help, state);
      const actions = [display.register, display.unregister, display.login].filter(Boolean);
      assert.ok(actions.length <= 1, state);
    }
    assert.equal(presentRegistration("open").register, true);
    assert.equal(presentRegistration("registered").unregister, true);
    assert.equal(presentRegistration("registeredLocked").unregister, false);
    assert.equal(presentRegistration("visitor").login, true);
  });

  it("reserve a une autre ecole : bandeau avec le nom de l'ecole, aucun bouton", () => {
    const display = presentRegistration("restricted", { schoolName: "ISEP" });
    assert.deepEqual(display.banner, { text: "Réservé aux étudiants de l’ISEP.", tone: "neutral" });
    assert.equal(display.register || display.unregister || display.login, false);
    assert.equal(presentRegistration("restricted").banner?.text, "Réservé aux étudiants d’une autre école.", "sans nom");
    assert.equal(schoolOnlyLabel("EPITA"), "Réservé aux étudiants de l’EPITA");
    assert.equal(schoolOnlyLabel("CentraleSupélec"), "Réservé aux étudiants de CentraleSupélec");
  });

  it("ligne « Accès » : nom de l'ecole si l'evenement est reserve", () => {
    const reserved = presentEventDetail(toEvent({ ...eventDto({ schoolRestricted: { id: "a1", shortName: "ISEP" } }), creator: creatorDto() }));
    assert.match(reserved.practicalSummary, / · Réservé aux étudiants de l’ISEP$/);
    const open = presentEventDetail(toEvent({ ...eventDto(), creator: creatorDto() }));
    assert.match(open.practicalSummary, / · Ouvert à toutes les écoles$/);
  });

  it("complet ou clos : aucun bouton, un bandeau qui explique", () => {
    for (const state of /** @type {const} */ (["full", "closed"])) {
      const display = presentRegistration(state);
      assert.equal(display.register || display.unregister || display.login, false, state);
      assert.ok(display.banner?.text, state);
    }
    assert.equal(presentRegistration("full").banner?.tone, "error");
    assert.equal(presentRegistration("registered").banner?.tone, "success");
  });

  it("fenetres : l'inscription nomme l'evenement, la desinscription pose la question", () => {
    const { title, message } = registrationConfirmation(toEvent(eventDto({ title: "Soirée de rentrée" })));
    assert.equal(title, "Inscription confirmée");
    assert.deepEqual(message[0], ["Votre inscription à ", { strong: "Soirée de rentrée" }, " est confirmée."], "nom en gras, sans guillemets");
    assert.match(String(message[1]), /^Un e-mail récapitulatif/, "deuxieme phrase sur sa propre ligne");
    assert.match(UNREGISTER_CONFIRMATION.message, /^Veux-tu vraiment te désinscrire de cet événement \?/);
    assert.deepEqual([UNREGISTER_CONFIRMATION.cancelLabel, UNREGISTER_CONFIRMATION.confirmLabel], ["Rester inscrit", "Me désinscrire"]);
  });

  it("explique chaque refus de l'API et garde le message generique pour le reste", () => {
    assert.equal(registrationErrorMessage("EVENT_FULL", "generique"), "Plus de place : l’événement vient d’être complet.");
    assert.match(registrationErrorMessage("RELIABILITY_TOO_LOW", "generique"), /^Inscriptions gratuites suspendues/);
    assert.match(registrationErrorMessage("RELIABILITY_PAUSED", "generique"), /^Inscriptions gratuites suspendues/);
    for (const code of [null, "INTERNAL_ERROR", "constructor", "toString"]) assert.equal(registrationErrorMessage(code, "generique"), "generique");
  });
});

describe("fenetres du createur", () => {
  const soiree = toEvent(eventDto({ title: "Soirée <b>de rentrée</b>" }));

  it("nomme l'evenement en gras (texte brut), le rouge seulement pour annuler ou supprimer", () => {
    for (const options of [publishConfirmation(soiree), cancelConfirmation(soiree), deleteConfirmation(soiree)]) {
      assert.ok(options.message.flat().some((part) => typeof part === "object" && part.strong === "Soirée <b>de rentrée</b>"), options.title);
    }
    assert.equal(publishConfirmation(soiree).danger, false, "publier : bouton principal");
    assert.equal("danger" in cancelConfirmation(soiree) || "danger" in deleteConfirmation(soiree), false, "rouge par defaut");
    assert.deepEqual([deleteConfirmation(soiree).cancelLabel, deleteConfirmation(soiree).confirmLabel], ["Garder le brouillon", "Supprimer"]);
    assert.deepEqual([cancelConfirmation(soiree).cancelLabel, cancelConfirmation(soiree).confirmLabel], ["Garder l’événement", "Annuler l’événement"]);
  });

  it("apres le formulaire : cree (brouillon a publier) ou modifie, puis un message par action", () => {
    assert.equal(savedConfirmation(soiree, true).title, "Événement créé");
    assert.match(String(savedConfirmation(soiree, true).message[1]), /^Publie-le depuis « Mes événements »/);
    assert.equal(savedConfirmation(soiree, false).title, "Modifications enregistrées");
    assert.deepEqual(Object.keys(EVENT_ACTION_DONE), ["published", "cancelled", "deleted"]);
  });
});
