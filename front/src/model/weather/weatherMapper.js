/** @typedef {import("./weatherDto.js").WeatherDto} WeatherDto */
/** @typedef {import("./weatherDto.js").WeatherDayDto} WeatherDayDto */
/** @typedef {import("./weatherDto.js").WeatherHourDto} WeatherHourDto */
/** @typedef {WeatherDto["status"]} WeatherStatus */

/**
 * @typedef {object} WeatherHour
 * @property {Date} time
 * @property {number} weatherCode - code météo WMO
 * @property {number} temperature - °C
 * @property {number} rainProbability - %
 */

/**
 * @typedef {object} WeatherDay
 * @property {string} date - AAAA-MM-JJ, heure de Paris
 * @property {boolean} available - false : trop loin ou sans données
 * @property {string|null} availableFrom - AAAA-MM-JJ
 * @property {number|null} weatherCode
 * @property {number|null} temperatureMin
 * @property {number|null} temperatureMax
 * @property {number|null} rainProbability - % au plus fort de la journée
 * @property {number|null} windSpeed - km/h au plus fort de la journée
 * @property {boolean} rainLikely - pluie à 60 % ou plus pendant l'événement
 * @property {WeatherHour[]} hours
 */

/**
 * @typedef {object} Weather
 * @property {WeatherStatus} status
 * @property {boolean} isOutdoor
 * @property {string|null} availableFrom
 * @property {WeatherDay[]} days
 * @property {{ name: string, url: string }} source - crédit à afficher à côté des données
 */

export const WEATHER_STATUSES = /** @type {const} */ (["forecast", "too_far", "past", "no_location"]);

/** Le lien du crédit vient de l'API : seule une adresse https est gardée. */
const DEFAULT_SOURCE = { name: "Open-Meteo", url: "https://open-meteo.com/" };

/** @param {unknown} value @returns {number|null} */
const number = (value) => (value === null || value === undefined || !Number.isFinite(Number(value)) ? null : Math.round(Number(value)));

/** @param {unknown} value @returns {string|null} */
const day = (value) => (typeof value === "string" && /^\d{4}-\d{2}-\d{2}$/.test(value) ? value : null);

/** @param {WeatherHourDto} dto @returns {WeatherHour|null} */
export function toWeatherHour(dto) {
  const time = new Date(dto?.time);
  const weatherCode = number(dto?.weatherCode);
  const temperature = number(dto?.temperature);
  const rainProbability = number(dto?.precipitationProbability);
  if (Number.isNaN(time.getTime()) || weatherCode === null || temperature === null || rainProbability === null) return null;
  return { time, weatherCode, temperature, rainProbability };
}

/** @param {WeatherDayDto} dto @returns {WeatherDay|null} */
export function toWeatherDay(dto) {
  const date = day(dto?.date);
  if (date === null) return null;
  const weatherCode = number(dto.weatherCode);
  return {
    date,
    available: dto.available === true && weatherCode !== null,
    availableFrom: day(dto.availableFrom),
    weatherCode,
    temperatureMin: number(dto.temperatureMin),
    temperatureMax: number(dto.temperatureMax),
    rainProbability: number(dto.precipitationProbability),
    windSpeed: number(dto.windSpeedMax),
    rainLikely: dto.rainLikely === true,
    hours: Array.isArray(dto.hours) ? dto.hours.map(toWeatherHour).filter((hour) => hour !== null) : [],
  };
}

/** @param {WeatherDto} dto @returns {Weather} */
export function toWeather(dto) {
  if (!dto || !WEATHER_STATUSES.includes(dto.status)) throw new TypeError("Invalid weather response");
  const url = typeof dto.source?.url === "string" && dto.source.url.startsWith("https://") ? dto.source.url : DEFAULT_SOURCE.url;
  return {
    status: dto.status,
    isOutdoor: dto.isOutdoor === true,
    availableFrom: day(dto.availableFrom),
    days: Array.isArray(dto.days) ? dto.days.map(toWeatherDay).filter((d) => d !== null) : [],
    source: { name: typeof dto.source?.name === "string" ? dto.source.name : DEFAULT_SOURCE.name, url },
  };
}
