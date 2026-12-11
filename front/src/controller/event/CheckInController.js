import { isApiError, messageFor } from "../../core/errors.js";
import { isCheckInOpen } from "../../model/checkIn/checkInWindow.js";
import { checkInParticipant } from "../../model/checkIn/checkInService.js";
import { fetchMyEvent } from "../../model/event/eventWriteService.js";
import { PageLoader } from "../PageLoader.js";

/** @typedef {import("../../model/event/event.js").Event} Event */
/** @typedef {import("../../model/checkIn/checkIn.js").CheckInResult} CheckInResult */
/** @typedef {import("../../view/components/qrScanner/QrScanner.js").CameraStart} CameraStart */

// La camera relit le meme QR code plusieurs fois par seconde tant qu'il reste devant : une seule validation.
const SAME_CODE_PAUSE_MS = 3000;

/**
 * @typedef {object} CheckInViewPort
 * @property {boolean} isReady
 * @property {() => void} showLoading
 * @property {() => void} endLoading
 * @property {(message: string) => void} showError
 * @property {(message: string) => void} showUnavailable
 * @property {(event: Event, handlers: { onToggleCamera: () => void, onManualCode: (code: string) => void }) => void} showScanner
 * @property {(onCode: (text: string) => void) => Promise<CameraStart>} startCamera
 * @property {() => void} stopCamera
 * @property {(status: CameraStart | "stopped") => void} showCameraState
 * @property {() => void} showChecking
 * @property {(result: CheckInResult) => void} showResult
 */

/** Page « Scanner les entrees » : le createur valide les QR codes des participants, le jour J. */
export class CheckInController {
  /**
   * @param {{ view: CheckInViewPort, eventId: string | null,
   *   api?: { fetchEvent: typeof fetchMyEvent, checkIn: typeof checkInParticipant },
   *   now?: () => Date, clock?: () => number }} options
   */
  constructor({ view, eventId, api = { fetchEvent: fetchMyEvent, checkIn: checkInParticipant }, now = () => new Date(), clock = () => Date.now() }) {
    this.view = view;
    this.eventId = eventId;
    this.api = api;
    this.now = now;
    this.clock = clock;
    this.busy = false;
    this.cameraOn = false;
    /** @type {AbortSignal | undefined} */
    this.signal = undefined;
    /** @type {{ code: string, at: number } | null} */
    this.lastScan = null;
  }

  /** @param {{ signal?: AbortSignal }} [options] */
  async start({ signal } = {}) {
    if (!this.view.isReady) return;
    this.signal = signal;
    signal?.addEventListener("abort", () => this.view.stopCamera(), { once: true });
    const eventId = this.eventId;
    if (!eventId) {
      this.view.showUnavailable("Aucun événement choisi : ouvre cette page depuis « Mes événements ».");
      return;
    }
    await new PageLoader(this.view, { signal }).run((s) => this.api.fetchEvent(eventId, { signal: s }), {
      onSuccess: (event) => this.showEvent(event),
    });
  }

  /** @param {Event} event */
  showEvent(event) {
    if (event.isPaid) {
      this.view.showUnavailable("Événement payant : l’entrée se contrôle avec la billetterie externe, pas de QR code DayOut.");
    } else if (!isCheckInOpen(event, this.now())) {
      this.view.showUnavailable("Le contrôle des entrées n’est ouvert que le jour de l’événement, jusqu’à sa fin.");
    } else {
      this.view.showScanner(event, {
        onToggleCamera: () => this.toggleCamera(),
        onManualCode: (code) => this.submit(code),
      });
    }
  }

  async toggleCamera() {
    if (this.cameraOn) {
      this.view.stopCamera();
      this.cameraOn = false;
      this.view.showCameraState("stopped");
      return;
    }
    const status = await this.view.startCamera((text) => this.onCameraCode(text));
    if (this.signal?.aborted) {
      this.view.stopCamera();
      return;
    }
    this.cameraOn = status === "started";
    this.view.showCameraState(status);
  }

  /** @param {string} text */
  onCameraCode(text) {
    const at = this.clock();
    if (this.lastScan?.code === text && at - this.lastScan.at < SAME_CODE_PAUSE_MS) return;
    this.lastScan = { code: text, at };
    this.submit(text);
  }

  /** Un scan a la fois : le suivant attend la reponse du precedent. @param {string} code */
  async submit(code) {
    if (this.busy || !this.eventId) return;
    this.busy = true;
    this.view.showChecking();
    try {
      const result = await this.api.checkIn(this.eventId, code);
      if (!this.signal?.aborted) this.view.showResult(result);
    } catch (error) {
      if (!this.signal?.aborted) {
        if (!isApiError(error)) console.error(error);
        this.view.showError(messageFor(error));
      }
    } finally {
      this.busy = false;
    }
  }
}
