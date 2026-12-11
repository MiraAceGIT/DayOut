import { api } from "../../core/api.js";
import { isApiError } from "../../core/errors.js";
import { isCheckInCode, normalizeCheckInCode } from "./checkInCode.js";
import { toCheckIn, toCheckInCreateDto } from "./checkInMapper.js";

/** @typedef {import("./checkIn.js").CheckInResult} CheckInResult */
/** @typedef {import("./checkInDto.js").CheckInDto} CheckInDto */

/**
 * Valide l'entree d'un participant. Les refus attendus a l'entree (code invalide, deja scanne, hors du jour J)
 * sont des resultats ; le reste (reseau, droits, limite de scans) remonte en erreur.
 * @param {string} eventId
 * @param {string} rawCode contenu du QR code ou saisie manuelle
 * @returns {Promise<CheckInResult>}
 */
export async function checkInParticipant(eventId, rawCode) {
  const code = normalizeCheckInCode(rawCode);
  // QR code d'une autre application ou faute de frappe : inutile d'appeler l'API.
  if (!isCheckInCode(code)) return { outcome: "invalid" };
  try {
    const dto = await api.post(`/events/${encodeURIComponent(eventId)}/check-ins`, toCheckInCreateDto(code));
    return { outcome: "present", checkIn: toCheckIn(/** @type {CheckInDto} */ (dto)) };
  } catch (error) {
    if (!isApiError(error)) throw error;
    const previous = /** @type {{ checkIn?: CheckInDto } | null} */ (error.details)?.checkIn;
    if (error.code === "ALREADY_CHECKED_IN" && previous) return { outcome: "alreadyCheckedIn", checkIn: toCheckIn(previous) };
    if (error.code === "CHECK_IN_TOKEN_INVALID" || error.isValidation) return { outcome: "invalid" };
    if (error.code === "CHECK_IN_NOT_OPEN") return { outcome: "notOpen" };
    throw error;
  }
}
