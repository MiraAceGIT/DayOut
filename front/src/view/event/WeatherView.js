import { h } from "../../shared/dom.js";
import { icon } from "../components/icon/icon.js";
import { CREDIT_LABEL, presentDay, presentDayButton, presentHour, rainAlert, WEATHER_ERROR_MESSAGES, WEATHER_LOADING_MESSAGE,
  weatherStatusMessage } from "./weatherPresenter.js";

/** @typedef {import("../../model/weather/weatherMapper.js").Weather} Weather */
/** @typedef {import("../../model/weather/weatherMapper.js").WeatherDay} WeatherDay */
/** @typedef {import("./weatherPresenter.js").WeatherErrorKind} WeatherErrorKind */

/** Section « Météo prévue » de la page d'un événement. Les jours sont des boutons (aria-pressed), comme les modes de « Y aller ». */
export class WeatherView {
  /** @param {HTMLElement} root */
  constructor(root) {
    this.statusEl = /** @type {HTMLElement|null} */ (root.querySelector("#event-weather-status"));
    this.outdoorEl = /** @type {HTMLElement|null} */ (root.querySelector("#event-weather-outdoor"));
    this.daysEl = /** @type {HTMLElement|null} */ (root.querySelector("#event-weather-days"));
    this.detailEl = /** @type {HTMLElement|null} */ (root.querySelector("#event-weather-detail"));
    this.outdoorEl?.prepend(icon("trees", { size: 14 }));
  }

  /** @param {{ onDayChange: (date: string) => void }} handlers @param {AbortSignal} [signal] */
  bind({ onDayChange }, signal) {
    this.daysEl?.addEventListener("click", (e) => {
      const date = /** @type {HTMLElement} */ (e.target).closest("[data-day]")?.getAttribute("data-day");
      if (date) onDayChange(date);
    }, { signal });
  }

  showLoading() {
    this.showMessage(WEATHER_LOADING_MESSAGE);
  }

  /** @param {WeatherErrorKind} kind */
  showError(kind) {
    this.showMessage(WEATHER_ERROR_MESSAGES[kind]);
  }

  /** @param {string} message */
  showMessage(message) {
    if (this.statusEl) {
      this.statusEl.textContent = message;
      this.statusEl.hidden = false;
    }
    if (this.daysEl) this.daysEl.hidden = true;
    if (this.detailEl) this.detailEl.hidden = true;
  }

  /** @param {Weather} weather @param {string|null} selected date du jour choisi */
  showWeather(weather, selected) {
    if (this.outdoorEl) this.outdoorEl.hidden = !weather.isOutdoor;
    const message = weatherStatusMessage(weather);
    const day = weather.days.find((d) => d.date === selected) ?? weather.days[0];
    if (message !== null || !day) return this.showMessage(message ?? WEATHER_ERROR_MESSAGES.failed);
    if (this.statusEl) this.statusEl.hidden = true;

    if (this.daysEl) {
      this.daysEl.hidden = weather.days.length < 2;
      this.daysEl.replaceChildren(...weather.days.map((d) => {
        const button = presentDayButton(d);
        return h("button", { type: "button", class: "weather-days__option", dataset: { day: d.date },
          "aria-pressed": String(d.date === day.date) },
        h("span", { class: "weather-days__label" }, button.label),
        button.icon ? icon(button.icon, { size: 18 }) : null,
        h("span", { class: "weather-days__temp" }, button.temperature));
      }));
    }

    const alert = rainAlert(weather);
    const parts = [this.renderDay(day)];
    if (alert) parts.push(h("p", { class: "event-weather__alert" }, icon("triangle-alert", { size: 18 }), h("span", {}, alert)));
    parts.push(h("p", { class: "event-note event-weather__credit" }, `${CREDIT_LABEL} `,
      h("a", { href: weather.source.url, target: "_blank", rel: "noopener noreferrer" }, "Open-Meteo.com")));
    this.detailEl?.replaceChildren(...parts);
    if (this.detailEl) this.detailEl.hidden = false;
  }

  /** @param {WeatherDay} day */
  renderDay(day) {
    const summary = presentDay(day);
    if (!summary.available) {
      return h("div", { class: "event-weather__day" },
        h("h3", { class: "event-weather__title" }, summary.title),
        h("p", { class: "event-note" }, summary.message));
    }
    return h("div", { class: "event-weather__day" },
      h("h3", { class: "event-weather__title" }, summary.title),
      h("div", { class: "event-weather__summary" },
        h("span", { class: "event-weather__icon" }, icon(/** @type {string} */ (summary.icon), { size: 32 })),
        h("strong", {}, summary.temperatures),
        h("span", {}, summary.label),
        summary.rain ? h("span", {}, icon("umbrella", { size: 16 }), ` ${summary.rain}`, h("span", { class: "visually-hidden" }, " de risque de pluie")) : null,
        summary.wind ? h("span", {}, icon("wind", { size: 16 }), ` ${summary.wind}`, h("span", { class: "visually-hidden" }, " de vent")) : null),
      day.hours.length > 0
        ? h("ul", { class: "event-hours", "aria-label": "Prévisions pendant l’événement" }, ...day.hours.map((hour) => {
          const slot = presentHour(hour);
          return h("li", {},
            h("strong", {}, slot.time),
            icon(slot.icon, { size: 20 }),
            h("span", { class: "visually-hidden" }, slot.label),
            h("span", {}, slot.temperature),
            h("span", {}, slot.rain, h("span", { class: "visually-hidden" }, " de risque de pluie")));
        }))
        : null);
  }
}
