import { isApiError } from "../../core/errors.js";
import { fetchWeather } from "../../model/weather/weatherService.js";
import { LatestTask } from "../../shared/LatestTask.js";

/** @typedef {import("../../model/event/event.js").Event} Event */
/** @typedef {import("../../model/weather/weatherMapper.js").Weather} Weather */
/** @typedef {import("../../view/event/weatherPresenter.js").WeatherErrorKind} WeatherErrorKind */
/** @typedef {Pick<import("../../view/event/WeatherView.js").WeatherView, "bind" | "showLoading" | "showWeather" | "showError">} WeatherViewPort */

/** @param {unknown} error @returns {WeatherErrorKind} */
export function weatherErrorKind(error) {
  if (!isApiError(error)) return "failed";
  if (error.status === 503 || error.status === 429 || error.type === "network" || error.type === "timeout") return "unavailable";
  return "failed";
}

/** Météo de la page d'un événement : chargée après l'événement, sans jamais bloquer la page ; un clic sur un jour montre son détail. */
export class WeatherController {
  /** @param {{ view: WeatherViewPort, loadWeather?: typeof fetchWeather }} options */
  constructor({ view, loadWeather = fetchWeather }) {
    this.view = view;
    this.loadWeather = loadWeather;
    /** @type {Weather|null} */
    this.weather = null;
    /** @type {string|null} */
    this.day = null;
    /** @type {AbortSignal|undefined} */
    this.signal = undefined;
    this.loading = new LatestTask();
  }

  /** @param {AbortSignal} [signal] */
  bind(signal) {
    this.signal = signal;
    this.view.bind({ onDayChange: (date) => this.selectDay(date) }, signal);
    signal?.addEventListener("abort", () => this.loading.cancel(), { once: true });
  }

  /** @param {Event} event */
  async show(event) {
    const task = this.loading.start();
    const signal = this.signal ? AbortSignal.any([this.signal, task.signal]) : task.signal;
    this.view.showLoading();
    try {
      const weather = await this.loadWeather(event.id, { signal });
      if (!task.isCurrent() || signal.aborted) return;
      this.weather = weather;
      this.day = weather.days[0]?.date ?? null;
      this.view.showWeather(weather, this.day);
    } catch (error) {
      if (task.isCurrent() && !signal.aborted) this.view.showError(weatherErrorKind(error));
    }
  }

  /** @param {string} date */
  selectDay(date) {
    if (!this.weather || date === this.day || !this.weather.days.some((day) => day.date === date)) return;
    this.day = date;
    this.view.showWeather(this.weather, date);
  }
}
