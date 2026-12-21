import { h } from "../../shared/dom.js";
import { formatDate } from "../../shared/format.js";
import { LEVEL_LABELS, LEVEL_TONES, pauseEnd } from "../reliability/reliabilityPresenter.js";
import { adminErrorMessage } from "./adminMessages.js";

/** @typedef {import("../../model/admin/adminService.js").AdminUser} AdminUser */
/** @typedef {import("../../model/reliability/reliability.js").AdminReliability} AdminReliability */
/** @typedef {import("../../model/reliability/reliability.js").Absence} Absence */

/** Motif d'une correction : memes bornes que l'API (AbsenceCorrectionDto). */
export const REASON_MIN = 3;
export const REASON_MAX = 255;

/** « -15 points », « 0 point (joker) ». @param {number} points */
export function absencePoints(points) {
  if (points === 0) return "0 point (joker)";
  return `${points} point${Math.abs(points) > 1 ? "s" : ""}`;
}

/** « Score 45 · En progrès », « Score 20 · Suspendu jusqu’au vendredi 25 décembre ». @param {AdminReliability} sheet */
export function reliabilitySummary(sheet) {
  const summary = `Score ${sheet.score} · ${LEVEL_LABELS[sheet.level]}`;
  return sheet.pausedUntil ? `${summary} jusqu’au ${pauseEnd(sheet.pausedUntil)}` : summary;
}

let count = 0;

/**
 * Fenetre « Absences » du back-office (D14) : score, niveau, pause et absences relevees ; « Corriger » demande un motif
 * court (aucun justificatif n'est envoye ni stocke). Tout le texte passe par textContent (h).
 * @param {{ user: AdminUser, sheet: AdminReliability, onCorrect: (absence: Absence, reason: string) => Promise<AdminReliability> }} options
 * @returns {Promise<boolean>} true si au moins une absence a ete corrigee : la liste des utilisateurs est a relire
 */
export function openAbsencesDialog({ user, sheet, onCorrect }) {
  const id = `absences-${++count}`;
  let current = sheet;
  let changed = false;
  const summary = h("p", { class: "absences-dialog__summary" });
  const status = h("p", { class: "status-message", role: "status" });
  const error = h("p", { class: "alert alert--error", role: "alert" });
  const list = h("ul", { class: "absences-dialog__list", "aria-labelledby": `${id}-title` });
  const dialog = /** @type {HTMLDialogElement} */ (h("dialog", { class: "dialog absences-dialog", "aria-labelledby": `${id}-title` },
    h("h2", { id: `${id}-title`, class: "dialog__title" }, `Absences de ${user.firstName} ${user.lastName}`),
    summary, status, error, list,
    h("div", { class: "dialog__actions" },
      h("button", { type: "button", class: "button button--secondary", onClick: () => dialog.close() }, "Fermer"))));

  const render = () => {
    summary.textContent = reliabilitySummary(current);
    list.replaceChildren(...(current.absences.length === 0
      ? [h("li", {}, "Aucune absence relevée.")]
      : current.absences.map(item)));
  };

  /** @param {Absence} absence */
  const item = (absence) => {
    const label = `${absence.eventTitle}, ${formatDate(absence.eventStartAt, { options: { dateStyle: "medium" } })}`;
    const li = h("li", { class: "absences-dialog__item" },
      h("p", { class: "absences-dialog__event" }, label),
      h("p", { class: "absences-dialog__points" }, absencePoints(absence.points)));
    if (absence.corrected) {
      li.append(h("p", {}, h("span", { class: `pill pill--${LEVEL_TONES.exemplary}` }, "Corrigée"), " ", absence.correctionReason ?? ""));
      return li;
    }
    const open = h("button", { type: "button", class: "button button--secondary button--small" }, "Corriger");
    open.addEventListener("click", () => {
      open.replaceWith(form(absence, label));
      li.querySelector("input")?.focus();
    });
    li.append(open);
    return li;
  };

  /** @param {Absence} absence @param {string} label */
  const form = (absence, label) => {
    const inputId = `${id}-reason-${absence.registrationId}`;
    const input = /** @type {HTMLInputElement} */ (h("input", { id: inputId, class: "input", name: "reason", type: "text", required: true,
      minlength: String(REASON_MIN), maxlength: String(REASON_MAX), autocomplete: "off" }));
    const submit = /** @type {HTMLButtonElement} */ (h("button", { type: "submit", class: "button button--primary button--small" }, "Valider la correction"));
    const element = /** @type {HTMLFormElement} */ (h("form", { class: "absences-dialog__form" },
      h("label", { for: inputId }, `Motif (sans justificatif) pour « ${label} »`), input,
      h("div", { class: "absences-dialog__form-actions" }, submit,
        h("button", { type: "button", class: "button button--secondary button--small", onClick: () => render() }, "Annuler"))));
    element.addEventListener("submit", async (submitEvent) => {
      submitEvent.preventDefault();
      const reason = input.value.trim();
      if (reason.length < REASON_MIN) {
        error.textContent = `Le motif doit faire au moins ${REASON_MIN} caractères.`;
        input.focus();
        return;
      }
      submit.disabled = true;
      error.textContent = "";
      try {
        const before = current.score;
        current = await onCorrect(absence, reason);
        changed = true;
        render();
        status.textContent = `Absence corrigée : ${current.score - before >= 0 ? "+" : ""}${current.score - before} points.`;
      } catch (failure) {
        submit.disabled = false;
        error.textContent = adminErrorMessage(failure);
      }
    });
    return element;
  };

  render();
  document.body.append(dialog);
  return new Promise((resolve) => {
    dialog.addEventListener("close", () => {
      dialog.remove();
      resolve(changed);
    }, { once: true });
    dialog.showModal();
  });
}
