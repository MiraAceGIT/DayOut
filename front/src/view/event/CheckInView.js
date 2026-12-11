import { h } from "../../shared/dom.js";
import { formatEventWhen, formatHour } from "../../shared/format.js";
import { QrScanner } from "../components/qrScanner/QrScanner.js";

/** @typedef {import("../../model/event/event.js").Event} Event */
/** @typedef {import("../../model/checkIn/checkIn.js").CheckIn} CheckIn */
/** @typedef {import("../../model/checkIn/checkIn.js").CheckInResult} CheckInResult */
/** @typedef {import("../components/qrScanner/QrScanner.js").CameraStart} CameraStart */

const HISTORY_SIZE = 10;

const CAMERA_STATES = {
  started: "Présente le QR code du participant devant la caméra.",
  stopped: "",
  denied: "Accès à la caméra refusé : autorise-le dans les réglages du navigateur, ou saisis le code à la main.",
  unavailable: "Aucune caméra disponible : saisis le code à la main.",
  unsupported: "Ce navigateur ne peut pas lire de QR code (il faut une connexion HTTPS) : saisis le code à la main.",
};

/** @param {CheckIn} checkIn */
function who({ participant }) {
  return [`${participant.firstName} ${participant.lastName}`, participant.school].filter(Boolean).join(" · ");
}

/**
 * Libelle, detail et tonalite de chaque resultat de scan.
 * @param {CheckInResult} result
 * @returns {{ tone: "success" | "warning" | "error", title: string, detail: string }}
 */
function describe(result) {
  switch (result.outcome) {
    case "present":
      return { tone: "success", title: "✅ Présent", detail: who(result.checkIn) };
    case "alreadyCheckedIn":
      return { tone: "warning", title: "⚠️ Déjà scanné",
        detail: `${who(result.checkIn)} — entré à ${formatHour(result.checkIn.checkedInAt)}. Vérifie que c’est bien la même personne.` };
    case "notOpen":
      return { tone: "error", title: "❌ Contrôle fermé", detail: "Les entrées ne se valident que le jour de l’événement, jusqu’à sa fin." };
    default:
      return { tone: "error", title: "❌ Code invalide", detail: "Ce code ne correspond à aucune inscription à cet événement." };
  }
}

export class CheckInView {
  /** @param {ParentNode} root */
  constructor(root) {
    this.eventLine = /** @type {HTMLElement} */ (root.querySelector("#check-in-event"));
    this.status = /** @type {HTMLElement} */ (root.querySelector("#check-in-status"));
    this.error = /** @type {HTMLElement} */ (root.querySelector("#check-in-error"));
    this.panel = /** @type {HTMLElement} */ (root.querySelector("#check-in-panel"));
    this.video = /** @type {HTMLVideoElement} */ (root.querySelector("#check-in-video"));
    this.cameraStatus = /** @type {HTMLElement} */ (root.querySelector("#check-in-camera-status"));
    this.cameraButton = /** @type {HTMLButtonElement} */ (root.querySelector("#check-in-camera"));
    this.result = /** @type {HTMLElement} */ (root.querySelector("#check-in-result"));
    this.resultTitle = /** @type {HTMLElement} */ (root.querySelector("#check-in-result-title"));
    this.resultDetail = /** @type {HTMLElement} */ (root.querySelector("#check-in-result-detail"));
    this.form = /** @type {HTMLFormElement} */ (root.querySelector("#check-in-form"));
    this.codeInput = /** @type {HTMLInputElement} */ (root.querySelector("#check-in-code"));
    this.history = /** @type {HTMLElement} */ (root.querySelector("#check-in-history"));
    this.scanner = this.video ? new QrScanner(this.video, { onCode: () => {} }) : null;
  }

  get isReady() {
    return Boolean(this.eventLine && this.status && this.error && this.panel && this.video && this.cameraStatus && this.cameraButton
      && this.result && this.resultTitle && this.resultDetail && this.form && this.codeInput && this.history);
  }

  showLoading() {
    this.status.textContent = "Chargement de l’événement…";
    this.error.textContent = "";
  }

  endLoading() {
    this.status.textContent = "";
  }

  /** @param {string} message */
  showError(message) {
    this.error.textContent = message;
  }

  /** @param {string} message */
  showUnavailable(message) {
    this.panel.hidden = true;
    this.status.textContent = message;
  }

  /**
   * @param {Event} event
   * @param {{ onToggleCamera: () => void, onManualCode: (code: string) => void }} handlers
   */
  showScanner(event, { onToggleCamera, onManualCode }) {
    this.eventLine.textContent = `${event.title} · ${formatEventWhen(event.startAt, event.endAt, { withEnd: true })}`;
    this.panel.hidden = false;
    this.cameraButton.addEventListener("click", onToggleCamera);
    this.form.addEventListener("submit", (e) => {
      e.preventDefault();
      onManualCode(this.codeInput.value);
    });
  }

  /** @param {(text: string) => void} onCode @returns {Promise<CameraStart>} */
  startCamera(onCode) {
    if (!this.scanner) return Promise.resolve("unavailable");
    this.scanner.onCode = onCode;
    this.cameraButton.disabled = true;
    return this.scanner.start().finally(() => { this.cameraButton.disabled = false; });
  }

  stopCamera() {
    this.scanner?.stop();
  }

  /** @param {CameraStart | "stopped"} state */
  showCameraState(state) {
    const on = state === "started";
    this.video.classList.toggle("check-in__video--on", on);
    this.cameraButton.textContent = on ? "Arrêter la caméra" : "Activer la caméra";
    this.cameraStatus.textContent = CAMERA_STATES[state];
    if (state !== "started" && state !== "stopped") this.codeInput.focus();
  }

  showChecking() {
    this.error.textContent = "";
    this.result.hidden = false;
    this.result.dataset.tone = "pending";
    this.resultTitle.textContent = "Vérification…";
    this.resultDetail.textContent = "";
  }

  /** @param {CheckInResult} result */
  showResult(result) {
    const { tone, title, detail } = describe(result);
    this.result.dataset.tone = tone;
    this.resultTitle.textContent = title;
    this.resultDetail.textContent = detail;
    if (result.outcome === "present") this.codeInput.value = "";
    navigator.vibrate?.(tone === "success" ? 80 : [80, 60, 80]);
    this.history.prepend(h("li", { class: `check-in__history-item check-in__history-item--${tone}` },
      h("time", {}, formatHour(new Date().toISOString())), ` ${title}`, "checkIn" in result ? ` — ${who(result.checkIn)}` : ""));
    while (this.history.children.length > HISTORY_SIZE) this.history.lastElementChild?.remove();
  }
}
