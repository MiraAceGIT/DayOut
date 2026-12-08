const DATE_FORMATTER = new Intl.DateTimeFormat("fr-FR", {
  day: "numeric",
  month: "long",
  year: "numeric",
  timeZone: "Europe/Paris",
});

/**
 * @param {Date} date
 * @returns {string}
 */
export function formatLastUpdated(date) {
  if (!(date instanceof Date) || Number.isNaN(date.getTime())) {
    return "Dernière mise à jour indisponible";
  }
  return `Dernière mise à jour le ${DATE_FORMATTER.format(date)}`;
}
