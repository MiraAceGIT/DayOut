/**
 * @typedef {object} WeatherHourDto
 * @property {string} time
 * @property {number} weatherCode
 * @property {number} temperature
 * @property {number} precipitationProbability
 */

/**
 * @typedef {object} WeatherDayDto
 * @property {string} date
 * @property {boolean} available
 * @property {string|null} availableFrom
 * @property {number|null} weatherCode
 * @property {number|null} temperatureMin
 * @property {number|null} temperatureMax
 * @property {number|null} precipitationProbability
 * @property {number|null} windSpeedMax
 * @property {boolean} rainLikely
 * @property {WeatherHourDto[]} hours
 */

/**
 * @typedef {object} WeatherDto
 * @property {"forecast"|"too_far"|"past"|"no_location"} status
 * @property {boolean} isOutdoor
 * @property {string|null} availableFrom
 * @property {WeatherDayDto[]} days
 * @property {WeatherSourceDto} source
 */

/**
 * Crédit à afficher à côté des données (licence CC BY 4.0 d'Open-Meteo).
 * @typedef {object} WeatherSourceDto
 * @property {string} name
 * @property {string} url
 */

export {};
