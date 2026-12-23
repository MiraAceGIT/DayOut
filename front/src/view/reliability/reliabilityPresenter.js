import { formatDate, pluralize } from "../../shared/format.js";

/** @typedef {import("../../model/reliability/reliability.js").ReliabilityLevel} ReliabilityLevel */
/** @typedef {import("../components/dialog/dialog.js").DialogParagraph} DialogParagraph */

/** Libelles affiches (« irregular » se lit « En progrès », « paused » se lit « Suspendu »). */
export const LEVEL_LABELS = /** @type {Record<ReliabilityLevel, string>} */ ({
  exemplary: "Exemplaire",
  reliable: "Fiable",
  newcomer: "Nouveau",
  irregular: "En progrès",
  paused: "Suspendu",
});

/** Couleur de la pastille (charte : etats toujours accompagnes d'un mot). */
export const LEVEL_TONES = /** @type {Record<ReliabilityLevel, "success" | "neutral" | "warning" | "error">} */ ({
  exemplary: "success",
  reliable: "success",
  newcomer: "neutral",
  irregular: "warning",
  paused: "error",
});

const HOUR_MS = 60 * 60 * 1000;
const DAY_MS = 24 * HOUR_MS;

/**
 * Temps restant avant la fin d'une suspension : en jours (arrondis : juste apres le debut, « 7 jours ») tant qu'il
 * reste au moins un jour, puis en heures entieres (au moins 1 : « il reste 1 heure » jusqu'a la fin).
 * @param {Date} until @param {Date} [now] @returns {{ count: number, unit: "day" | "hour" }}
 */
export function suspensionRemaining(until, now = new Date()) {
  const left = Math.max(0, until.getTime() - now.getTime());
  return left >= DAY_MS
    ? { count: Math.round(left / DAY_MS), unit: "day" }
    : { count: Math.max(1, Math.floor(left / HOUR_MS)), unit: "hour" };
}

/** « dimanche 17 janvier » (heure de Paris). @param {Date|string} date */
export function pauseEnd(date) {
  return formatDate(date, { options: { weekday: "long", day: "numeric", month: "long" } });
}

/**
 * Bulle montree sous « Mon profil » juste apres la connexion d'un membre non suspendu : son niveau et son score.
 * @param {{ level: ReliabilityLevel, score: number }} reliability
 */
export function levelBubble({ level, score }) {
  return {
    title: "Ton niveau de fiabilité",
    label: LEVEL_LABELS[level],
    tone: LEVEL_TONES[level],
    score: `${score}/100`,
    linkLabel: "Voir le détail dans mon profil",
  };
}

/**
 * Fenetre montree a chaque connexion d'un membre suspendu : « Il reste 3 jours », puis « Il reste 5 heures ».
 * @param {Date} until fin de la suspension @param {Date} [now]
 * @returns {{ title: string, message: DialogParagraph[], okLabel: string }}
 */
export function suspensionNotice(until, now = new Date()) {
  const { count, unit } = suspensionRemaining(until, now);
  return {
    title: "Inscriptions suspendues",
    message: [["Il reste ", { strong: pluralize(count, unit === "day" ? "jour" : "heure") },
      " avant de pouvoir t’inscrire à un événement gratuit."]],
    okLabel: "OK",
  };
}
