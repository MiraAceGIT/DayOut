/** @typedef {import("./event.js").Event} Event */
/** @typedef {(event: Event) => boolean} EventTest */
/** @typedef {"today" | "weekend" | "week" | "month"} Period */
/**
 * startDate / endDate : jours "AAAA-MM-JJ" d'une plage choisie, bornes incluses ; une periode passe avant.
 * @typedef {{ free?: boolean, available?: boolean, categories?: Set<string>, period?: Period | null,
 *   startDate?: string | null, endDate?: string | null, now?: Date }} Criteria
 */
/** @typedef {{ start: Date | null, end: Date | null }} DateRange */

/** @type {readonly Period[]} */
export const PERIODS = Object.freeze(["today", "weekend", "week", "month"]);

/** @param {unknown} value @returns {value is Period} */
export const isPeriod = (value) => PERIODS.includes(/** @type {Period} */ (value));

export function weekendRange(now = new Date()) {
  const start = new Date(now.getFullYear(), now.getMonth(), now.getDate());
  const day = start.getDay();
  const offset = day === 0 ? -1 : 6 - day;
  start.setDate(start.getDate() + offset);
  const end = new Date(start);
  end.setDate(end.getDate() + 2);
  return { start, end };
}

/** @param {Date} date @param {number} days */
function daysAfter(date, days) {
  const next = new Date(date);
  next.setDate(next.getDate() + days);
  return next;
}

/** Plage [debut, fin[ d'une periode, en jours entiers (heure locale). @param {Period} period @param {Date} [now] */
export function periodRange(period, now = new Date()) {
  if (period === "weekend") return weekendRange(now);
  const today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
  const days = { today: 1, week: 7, month: 30 }[period];
  return { start: today, end: daysAfter(today, days) };
}

const DAY = /^(\d{4})-(\d{2})-(\d{2})$/;

/** Minuit (heure locale) du jour "AAAA-MM-JJ", ou null s'il n'existe pas. @param {unknown} value */
export function parseDay(value) {
  const match = typeof value === "string" ? DAY.exec(value) : null;
  if (!match) return null;
  const [year, month, day] = match.slice(1).map(Number);
  const date = new Date(year, month - 1, day);
  return date.getFullYear() === year && date.getMonth() === month - 1 && date.getDate() === day ? date : null;
}

/** @param {Date} date */
export function toDay(date) {
  const pad = (/** @type {number} */ n) => String(n).padStart(2, "0");
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

/**
 * Plage [debut, fin[ retenue : la periode, sinon les jours choisis (le dernier inclus), sinon aucune.
 * @param {Pick<Criteria, "period" | "startDate" | "endDate">} criteria @param {Date} [now] @returns {DateRange | null}
 */
export function dateRangeOf({ period, startDate, endDate }, now = new Date()) {
  if (period) return periodRange(period, now);
  const start = parseDay(startDate);
  const last = parseDay(endDate);
  if (!start && !last) return null;
  return { start, end: last ? daysAfter(last, 1) : null };
}

export const isFree = (/** @type {Event} */ event) => event.isPaid === false;

export const hasPlacesLeft = (/** @type {Event} */ event) => event.availability !== "full";

/** @param {Set<string>} slugs @returns {EventTest} */
export const inCategories = (slugs) => (event) => event.categories.some((c) => slugs.has(c.slug));

/** Une borne absente laisse la plage ouverte de ce cote. @param {DateRange} range @returns {EventTest} */
export const startsWithin = ({ start, end }) => (event) => {
  const date = new Date(event.startAt);
  return (!start || date >= start) && (!end || date < end);
};

/** @type {((criteria: Criteria) => EventTest | null)[]} */
export const USER_FILTERS = [
  ({ free }) => (free ? isFree : null),
  ({ available }) => (available ? hasPlacesLeft : null),
  ({ categories }) => (categories && categories.size > 0 ? inCategories(categories) : null),
  ({ now = new Date(), ...criteria }) => {
    const range = dateRangeOf(criteria, now);
    return range ? startsWithin(range) : null;
  },
];

/** @param {Criteria} criteria @param {typeof USER_FILTERS} [filters] @returns {EventTest} */
export function matchesCriteria(criteria, filters = USER_FILTERS) {
  const predicates = filters.map((toPredicate) => toPredicate(criteria)).filter((test) => test !== null);
  return (event) => predicates.every((test) => test(event));
}
