import assert from "node:assert/strict";
import { describe, it } from "node:test";
import { toWeather } from "../../src/model/weather/weatherMapper.js";
import { presentDay, presentDayButton, presentHour, rainAlert, weatherLook, weatherStatusMessage } from "../../src/view/event/weatherPresenter.js";
import { event } from "../fixtures.js";

globalThis.window = /** @type {Window & typeof globalThis} */ ({});
const { WeatherController, weatherErrorKind } = await import("../../src/controller/event/WeatherController.js");
const { ApiError } = await import("../../src/core/api.js");
delete globalThis.window;

/** Festival samedi-dimanche en extérieur ; pluie probable dimanche, et le jour suivant pas encore prévu. */
const weatherDto = (overrides = {}) => ({
  status: "forecast",
  isOutdoor: true,
  availableFrom: null,
  days: [
    { date: "2026-12-19", available: true, availableFrom: null, weatherCode: 3, temperatureMin: 7, temperatureMax: 11,
      precipitationProbability: 20, windSpeedMax: 28, rainLikely: false, hours: [
        { time: "2026-12-19T09:00:00+00:00", weatherCode: 3, temperature: 8, precipitationProbability: 10 },
        { time: "2026-12-19T12:00:00+00:00", weatherCode: 2, temperature: 11, precipitationProbability: 20 },
      ] },
    { date: "2026-12-20", available: true, availableFrom: null, weatherCode: 61, temperatureMin: 5, temperatureMax: 9,
      precipitationProbability: 90, windSpeedMax: 35, rainLikely: true, hours: [
        { time: "2026-12-20T09:00:00+00:00", weatherCode: 61, temperature: 6, precipitationProbability: 85 },
      ] },
    { date: "2026-12-21", available: false, availableFrom: "2026-12-06", weatherCode: null, temperatureMin: null, temperatureMax: null,
      precipitationProbability: null, windSpeedMax: null, rainLikely: false, hours: [] },
  ],
  source: { name: "Open-Meteo", url: "https://open-meteo.com/" },
  ...overrides,
});

describe("météo : lecture de la réponse", () => {
  it("garde les jours et les créneaux valides, et ne fait confiance qu'à un lien https", () => {
    const weather = toWeather(/** @type {any} */ (weatherDto({ source: { name: "Open-Meteo", url: "javascript:alert(1)" } })));

    assert.deepEqual(weather.days.map((d) => [d.date, d.available]), [["2026-12-19", true], ["2026-12-20", true], ["2026-12-21", false]]);
    assert.equal(weather.days[0].hours[0].time.toISOString(), "2026-12-19T09:00:00.000Z");
    assert.deepEqual([weather.days[0].rainProbability, weather.days[0].windSpeed], [20, 28]);
    assert.equal(weather.source.url, "https://open-meteo.com/", "lien dangereux remplacé");
    assert.throws(() => toWeather(/** @type {any} */ ({ status: "storm" })), TypeError);
  });
});

describe("météo : présentation", () => {
  it("traduit les codes météo en libellé et icône", () => {
    assert.deepEqual(weatherLook(0), { label: "Ciel dégagé", icon: "sun" });
    assert.deepEqual(weatherLook(61), { label: "Pluie faible", icon: "cloud-rain" });
    assert.deepEqual(weatherLook(95), { label: "Orage", icon: "cloud-lightning" });
    assert.deepEqual(weatherLook(42), { label: "Météo variable", icon: "cloud" });
  });

  it("présente un jour, ses créneaux en heure de Paris et le bouton de chaque jour", () => {
    const [saturday, , monday] = toWeather(/** @type {any} */ (weatherDto())).days;

    assert.deepEqual(presentDay(saturday), { available: true, title: "Samedi 19 décembre", icon: "cloud", label: "Couvert",
      temperatures: "7° / 11°", rain: "20 %", wind: "28 km/h" });
    assert.deepEqual(presentHour(saturday.hours[0]), { time: "10 h", icon: "cloud", label: "Couvert", temperature: "8°", rain: "10 %" });
    assert.deepEqual(presentDayButton(saturday), { label: "Sam. 19", icon: "cloud", temperature: "11°" });
    assert.deepEqual(presentDayButton(monday), { label: "Lun. 21", icon: null, temperature: "–" });
    assert.deepEqual(presentDay(monday), { available: false, title: "Lundi 21 décembre", message: "Prévision disponible à partir du 6 décembre." });
  });

  it("explique l'absence de prévisions", () => {
    const message = (overrides) => weatherStatusMessage(toWeather(/** @type {any} */ (weatherDto({ days: [], ...overrides }))));

    assert.equal(message({ status: "too_far", availableFrom: "2027-01-15" }), "Prévisions disponibles à partir du 15 janvier.");
    assert.equal(message({ status: "past" }), "Événement terminé : plus de prévisions météo.");
    assert.equal(message({ status: "no_location" }), "Le lieu exact n’est pas renseigné : pas de prévisions météo.");
    assert.equal(weatherStatusMessage(toWeather(/** @type {any} */ (weatherDto()))), null);
  });

  it("alerte la pluie seulement en extérieur, en nommant les jours concernés", () => {
    assert.equal(rainAlert(toWeather(/** @type {any} */ (weatherDto()))), "Forte probabilité de pluie dimanche 20 décembre : prévois de quoi te couvrir.");
    assert.equal(rainAlert(toWeather(/** @type {any} */ (weatherDto({ isOutdoor: false })))), null);

    const oneDay = weatherDto();
    oneDay.days = [oneDay.days[1]];
    assert.equal(rainAlert(toWeather(/** @type {any} */ (oneDay))), "Forte probabilité de pluie pendant l’événement : prévois de quoi te couvrir.");
  });
});

function viewStub() {
  return {
    handlers: /** @type {any} */ ({}), calls: /** @type {string[]} */ ([]), selected: /** @type {string|null} */ (null),
    bind(handlers) { this.handlers = handlers; },
    showLoading() { this.calls.push("loading"); },
    showWeather(weather, day) { this.selected = day; this.calls.push(`weather:${weather.status}`); },
    showError(kind) { this.calls.push(`error:${kind}`); },
  };
}

describe("météo : contrôleur", () => {
  it("charge la météo de l'événement, puis montre le jour cliqué", async () => {
    const view = viewStub();
    /** @type {string[]} */
    const requested = [];
    const controller = new WeatherController({ view: /** @type {any} */ (view),
      loadWeather: async (id) => { requested.push(id); return toWeather(/** @type {any} */ (weatherDto())); } });
    controller.bind();

    await controller.show(event());
    assert.deepEqual([requested, view.calls, view.selected], [["1"], ["loading", "weather:forecast"], "2026-12-19"]);

    view.handlers.onDayChange("2026-12-20");
    assert.equal(view.selected, "2026-12-20");
    view.handlers.onDayChange("2030-01-01");
    assert.equal(view.selected, "2026-12-20", "jour inconnu ignoré");
  });

  it("une panne d'Open-Meteo donne un message neutre, sans bloquer la page", async () => {
    const view = viewStub();
    const controller = new WeatherController({ view: /** @type {any} */ (view),
      loadWeather: async () => { throw new ApiError("Unavailable", { status: 503, code: "WEATHER_UNAVAILABLE" }); } });
    controller.bind();

    await controller.show(event());
    assert.deepEqual(view.calls, ["loading", "error:unavailable"]);
    assert.equal(weatherErrorKind(new ApiError("Not found", { status: 404, code: "EVENT_NOT_FOUND" })), "failed");
    assert.equal(weatherErrorKind(new ApiError("Offline", { type: "network" })), "unavailable");
  });

  it("ne dessine plus rien une fois la page quittée", async () => {
    const view = viewStub();
    const leave = new AbortController();
    /** @type {(value: any) => void} */
    let answer = () => {};
    const controller = new WeatherController({ view: /** @type {any} */ (view),
      loadWeather: () => new Promise((resolve) => { answer = resolve; }) });
    controller.bind(leave.signal);

    const shown = controller.show(event());
    leave.abort();
    answer(toWeather(/** @type {any} */ (weatherDto())));
    await shown;
    assert.deepEqual(view.calls, ["loading"]);
  });
});
