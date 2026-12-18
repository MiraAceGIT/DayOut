import { formatHour } from "../../shared/format.js";

/** @typedef {import("../../model/weather/weatherMapper.js").Weather} Weather */
/** @typedef {import("../../model/weather/weatherMapper.js").WeatherDay} WeatherDay */
/** @typedef {import("../../model/weather/weatherMapper.js").WeatherHour} WeatherHour */
/** @typedef {"unavailable"|"failed"} WeatherErrorKind */

export const WEATHER_LOADING_MESSAGE = "Chargement de la météo…";

export const WEATHER_ERROR_MESSAGES = /** @type {Record<WeatherErrorKind, string>} */ ({
  unavailable: "Météo indisponible pour le moment. Le reste de la page fonctionne normalement.",
  failed: "Impossible de charger la météo.",
});

export const WEATHER_STATUS_MESSAGES = {
  too_far: "Prévisions disponibles à partir du {date}.",
  past: "Événement terminé : plus de prévisions météo.",
  no_location: "Le lieu exact n’est pas renseigné : pas de prévisions météo.",
};

export const DAY_LATER_MESSAGE = "Prévision disponible à partir du {date}.";

export const DAY_MISSING_MESSAGE = "Pas de prévision pour ce jour.";

export const OUTDOOR_LABEL = "En extérieur";

export const CREDIT_LABEL = "Données météo :";

/** Codes météo WMO (Open-Meteo) regroupés par libellé et icône Lucide. */
const LOOKS = [
  [[0], "Ciel dégagé", "sun"],
  [[1, 2], "Éclaircies", "cloud-sun"],
  [[3], "Couvert", "cloud"],
  [[45, 48], "Brouillard", "cloud-fog"],
  [[51, 53, 55, 56, 57], "Bruine", "cloud-drizzle"],
  [[61, 80], "Pluie faible", "cloud-rain"],
  [[63, 66, 81], "Pluie", "cloud-rain"],
  [[65, 67, 82], "Forte pluie", "cloud-rain"],
  [[71, 77, 85], "Neige faible", "cloud-snow"],
  [[73, 75, 86], "Neige", "cloud-snow"],
  [[95, 96, 99], "Orage", "cloud-lightning"],
];

/** @param {number|null} code @returns {{ label: string, icon: string }} */
export function weatherLook(code) {
  const found = LOOKS.find(([codes]) => /** @type {number[]} */ (codes).includes(Number(code)));
  return found ? { label: /** @type {string} */ (found[1]), icon: /** @type {string} */ (found[2]) } : { label: "Météo variable", icon: "cloud" };
}

/** Une date AAAA-MM-JJ est déjà en heure de Paris : on la lit à midi UTC pour ne jamais changer de jour. */
/** @param {string} date @param {Intl.DateTimeFormatOptions} options */
function formatCalendarDay(date, options) {
  const text = new Date(`${date}T12:00:00Z`).toLocaleDateString("fr-FR", { ...options, timeZone: "UTC" });
  return text.charAt(0).toUpperCase() + text.slice(1);
}

/** « Sam. 19 » */
export const shortDay = (/** @type {string} */ date) => formatCalendarDay(date, { weekday: "short", day: "numeric" });

/** « Samedi 19 décembre » */
export const longDay = (/** @type {string} */ date) => formatCalendarDay(date, { weekday: "long", day: "numeric", month: "long" });

/** « 26 décembre » */
const dayOfMonth = (/** @type {string} */ date) => formatCalendarDay(date, { day: "numeric", month: "long" });

/** @param {number|null} value */
const degrees = (value) => (value === null ? "–" : `${value}°`);

/** Message à la place des prévisions ; null quand il y en a. @param {Weather} weather @returns {string|null} */
export function weatherStatusMessage(weather) {
  if (weather.status === "forecast") return weather.days.length > 0 ? null : WEATHER_ERROR_MESSAGES.failed;
  if (weather.status === "too_far") {
    return weather.availableFrom ? WEATHER_STATUS_MESSAGES.too_far.replace("{date}", dayOfMonth(weather.availableFrom))
      : WEATHER_STATUS_MESSAGES.too_far.replace(" à partir du {date}", " plus près de la date");
  }
  return WEATHER_STATUS_MESSAGES[weather.status];
}

/** Bouton d'un jour, quand l'événement en a plusieurs. @param {WeatherDay} day */
export function presentDayButton(day) {
  return {
    label: shortDay(day.date),
    icon: day.available ? weatherLook(day.weatherCode).icon : null,
    temperature: day.available ? degrees(day.temperatureMax) : "–",
  };
}

/** Résumé du jour choisi. @param {WeatherDay} day */
export function presentDay(day) {
  if (!day.available) {
    return { available: false, title: longDay(day.date),
      message: day.availableFrom ? DAY_LATER_MESSAGE.replace("{date}", dayOfMonth(day.availableFrom)) : DAY_MISSING_MESSAGE };
  }
  const look = weatherLook(day.weatherCode);
  return {
    available: true,
    title: longDay(day.date),
    icon: look.icon,
    label: look.label,
    temperatures: `${degrees(day.temperatureMin)} / ${degrees(day.temperatureMax)}`,
    rain: day.rainProbability === null ? null : `${day.rainProbability} %`,
    wind: day.windSpeed === null ? null : `${day.windSpeed} km/h`,
  };
}

/** Un créneau horaire. @param {WeatherHour} hour */
export function presentHour(hour) {
  const look = weatherLook(hour.weatherCode);
  return { time: formatHour(hour.time), icon: look.icon, label: look.label, temperature: degrees(hour.temperature), rain: `${hour.rainProbability} %` };
}

/** @param {string[]} names */
function joinNames(names) {
  return names.length <= 1 ? names.join("") : `${names.slice(0, -1).join(", ")} et ${names.at(-1)}`;
}

/** Seulement en extérieur : la pluie atteint 60 % pendant l'événement. @param {Weather} weather @returns {string|null} */
export function rainAlert(weather) {
  if (!weather.isOutdoor || weather.status !== "forecast") return null;
  const rainy = weather.days.filter((day) => day.available && day.rainLikely);
  if (rainy.length === 0) return null;
  const when = weather.days.length === 1 ? "pendant l’événement" : joinNames(rainy.map((day) => longDay(day.date).toLowerCase()));
  return `Forte probabilité de pluie ${when} : prévois de quoi te couvrir.`;
}
