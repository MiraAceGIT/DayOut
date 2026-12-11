import { loadVendorScript } from "../../../core/vendorScript.js";

const JSQR = {
  path: "jsqr/jsQR.js",
  integrity: "sha256-vEDIoVGWI2sjFNsIVvcsoLSZgM1UE7jIUqc0n1/uCFk=",
  global: "jsQR",
};
const SCAN_INTERVAL_MS = 200;
// Image reduite avant decodage logiciel : un QR code d'ecran reste lisible et le telephone ne chauffe pas.
const MAX_FRAME_WIDTH = 640;

/** @typedef {"started" | "denied" | "unavailable" | "unsupported"} CameraStart */
/** @typedef {(video: HTMLVideoElement) => Promise<string | null>} FrameDecoder */

/** @returns {Promise<FrameDecoder | null>} BarcodeDetector natif (Chrome Android), sinon jsQR (iOS, Firefox) */
async function createDecoder() {
  if ("BarcodeDetector" in window) {
    const formats = await window.BarcodeDetector.getSupportedFormats().catch(() => /** @type {string[]} */ ([]));
    if (formats.includes("qr_code")) {
      const detector = new window.BarcodeDetector({ formats: ["qr_code"] });
      return async (video) => (await detector.detect(video))[0]?.rawValue ?? null;
    }
  }
  const jsQR = await loadVendorScript(JSQR);
  if (!jsQR) return null;
  const canvas = document.createElement("canvas");
  const context = canvas.getContext("2d", { willReadFrequently: true });
  if (!context) return null;
  return async (video) => {
    const scale = Math.min(1, MAX_FRAME_WIDTH / video.videoWidth);
    canvas.width = Math.round(video.videoWidth * scale);
    canvas.height = Math.round(video.videoHeight * scale);
    context.drawImage(video, 0, 0, canvas.width, canvas.height);
    const frame = context.getImageData(0, 0, canvas.width, canvas.height);
    return jsQR(frame.data, frame.width, frame.height, { inversionAttempts: "dontInvert" })?.data ?? null;
  };
}

/** @param {unknown} error @returns {CameraStart} */
function failureOf(error) {
  const name = error instanceof DOMException ? error.name : "";
  if (name === "NotAllowedError" || name === "SecurityError") return "denied";
  return "unavailable";
}

/** Camera arriere + lecture de QR code en continu. `onCode` recoit chaque contenu lu (doublons compris). */
export class QrScanner {
  /** @param {HTMLVideoElement} video @param {{ onCode: (text: string) => void }} options */
  constructor(video, { onCode }) {
    this.video = video;
    this.onCode = onCode;
    /** @type {MediaStream | null} */
    this.stream = null;
    /** @type {ReturnType<typeof setTimeout> | null} */
    this.timer = null;
  }

  get isRunning() {
    return this.stream !== null;
  }

  /** @returns {Promise<CameraStart>} */
  async start() {
    if (this.isRunning) return "started";
    // getUserMedia n'existe qu'en HTTPS (ou sur localhost).
    if (!navigator.mediaDevices?.getUserMedia) return "unsupported";
    const decode = await createDecoder();
    if (!decode) return "unsupported";
    try {
      this.stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: "environment" } }, audio: false });
    } catch (error) {
      return failureOf(error);
    }
    this.video.srcObject = this.stream;
    await this.video.play().catch(() => {});
    this.scheduleScan(decode);
    return "started";
  }

  stop() {
    if (this.timer !== null) clearTimeout(this.timer);
    this.timer = null;
    this.stream?.getTracks().forEach((track) => track.stop());
    this.stream = null;
    this.video.srcObject = null;
  }

  /** @param {FrameDecoder} decode */
  scheduleScan(decode) {
    this.timer = setTimeout(async () => {
      if (!this.isRunning) return;
      if (this.video.readyState >= HTMLMediaElement.HAVE_CURRENT_DATA && this.video.videoWidth > 0) {
        const text = await decode(this.video).catch(() => null);
        if (text && this.isRunning) this.onCode(text);
      }
      if (this.isRunning) this.scheduleScan(decode);
    }, SCAN_INTERVAL_MS);
  }
}
