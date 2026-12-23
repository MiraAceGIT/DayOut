import assert from "node:assert/strict";
import { execFileSync } from "node:child_process";
import { existsSync, readFileSync } from "node:fs";
import { describe, it } from "node:test";
import { fileURLToPath } from "node:url";
import { toCategory } from "../src/model/category/categoryMapper.js";
import { toEvent, toEventDto } from "../src/model/event/eventMapper.js";
import { toEventRegistrants, toEventRegistration } from "../src/model/eventRegistration/eventRegistrationMapper.js";
import { toCreator } from "../src/model/creator/creatorMapper.js";
import { toLegalPage } from "../src/model/legal/legalMapper.js";
import { toSchool } from "../src/model/school/schoolMapper.js";
import { toEmailVerification, toRegisteredUser } from "../src/model/user/userMapper.js";
import { toUserCreateDto } from "../src/model/user/userRequestMapper.js";
import { toRoute, toRouteSection } from "../src/model/route/routeMapper.js";
import { toLoginCreateDto, toSession } from "../src/model/session/sessionMapper.js";
import { toPlanning, toPlanningCreateDto, toPlanningLeg, toPlanningSummary, toTravelTime } from "../src/model/planning/planningMapper.js";
import { toWeather, toWeatherDay, toWeatherHour } from "../src/model/weather/weatherMapper.js";
import { toAbsence, toAdminReliability, toMyReliability } from "../src/model/reliability/reliabilityMapper.js";
import { eventDto } from "./fixtures.js";

const BACK = fileURLToPath(new URL("../../back/", import.meta.url));
const MODEL_DIR = new URL("../src/model/", import.meta.url);

function loadSpec() {
  const php = [process.env.PHP, "php", "C:/xampp/php/php.exe"].filter(Boolean)
    .find((bin) => bin === "php" || existsSync(bin));
  const code = 'require "vendor/autoload.php"; echo json_encode(App\\Docs\\OpenApiSpec::load("docs/openapi"));';
  try {
    return JSON.parse(execFileSync(php, ["-r", code], { cwd: BACK, encoding: "utf8" }));
  } catch (error) {
    if (process.env.REQUIRE_CONTRACT === "1") throw error;
    return null;
  }
}

function typedefProperties(file, name) {
  const source = readFileSync(new URL(file, MODEL_DIR), "utf8");
  const block = source.match(new RegExp(`@typedef \\{object\\} ${name}\\b([\\s\\S]*?)\\*/`))?.[1] ?? "";
  return [...block.matchAll(/@property \{[^}]+\} \[?(\w+)/g)].map((m) => m[1]);
}

function sample(schema) {
  if (schema.$ref) return {};
  return { integer: 1, number: 1.5, boolean: true, array: [], object: {} }[schema.type] ?? "x";
}

function keysReadBy(fn, dto) {
  const read = new Set();
  fn(new Proxy(dto, { get: (target, key) => (read.add(String(key)), target[key]) }));
  return read;
}

const spec = loadSpec();
const schemas = spec?.components.schemas;
const skip = spec ? false : "PHP introuvable : spec OpenAPI non chargee (definir PHP=... ou REQUIRE_CONTRACT=1)";

describe("contrat avec la spec OpenAPI du back", { skip }, () => {
  it("le typedef EventDto liste exactement les champs du schema Event", () => {
    assert.deepEqual(typedefProperties("event/eventDto.js", "EventDto"), Object.keys(schemas.Event.properties));
  });

  it("le typedef EventPageDto suit le schema EventPage", () => {
    assert.deepEqual(typedefProperties("event/eventDto.js", "EventPageDto"), Object.keys(schemas.EventPage.properties));
  });

  it("le typedef CategoryDto suit le schema Category", () => {
    assert.deepEqual(typedefProperties("category/categoryDto.js", "CategoryDto"), Object.keys(schemas.Category.properties));
  });

  it("le createur de chaque event suit le schema Creator", () => {
    assert.deepEqual(typedefProperties("creator/creatorDto.js", "CreatorDto"), Object.keys(schemas.Creator.properties));
    assert.equal(schemas.Event.properties.creator.$ref, "#/components/schemas/Creator");
    const fields = Object.keys(schemas.Creator.properties);
    const read = keysReadBy(toCreator, Object.fromEntries(fields.map(field => [field, sample(schemas.Creator.properties[field])])));
    assert.deepEqual([...read], fields);
  });

  it("toEvent lit chaque champ du schema Event, et seulement ceux-la", () => {
    const fields = Object.keys(schemas.Event.properties);
    const dto = Object.fromEntries(fields.map((f) => [f, sample(schemas.Event.properties[f])]));
    const read = keysReadBy(toEvent, dto);
    assert.deepEqual(fields.filter((f) => !read.has(f)), [], "champs de l'API ignores par toEvent");
    assert.deepEqual([...read].filter((k) => !fields.includes(k)), [], "toEvent lit un champ absent de l'API");
  });

  it("toCategory lit chaque champ du schema Category", () => {
    const fields = Object.keys(schemas.Category.properties);
    const read = keysReadBy(toCategory, Object.fromEntries(fields.map((f) => [f, "x"])));
    assert.deepEqual(fields.filter((f) => !read.has(f)), []);
  });

  it("le corps de l'inscription suit le schema UserCreate", () => {
    const fields = Object.keys(schemas.UserCreate.properties);
    assert.deepEqual(typedefProperties("user/userDto.js", "UserCreateDto"), fields);
    const body = toUserCreateDto({
      profile: "creator", firstName: "A", lastName: "B", email: "a@isep.fr", schoolId: "1", password: "SoireeDayOut2026",
      passwordConfirm: "SoireeDayOut2026", termsAccepted: true, interests: ["soiree"], searchRadiusKm: 3, organizationName: "BDE", individual: false, website: "",
    });
    assert.deepEqual(Object.keys(body), fields, "ni plus ni moins de champs que l'API (la confirmation ne part pas)");
  });

  it("les reponses de l'inscription, de la confirmation et des ecoles suivent leurs schemas", () => {
    /** @type {Array<[string, string, string, (dto: any) => unknown]>} */
    const cases = [
      ["user/userDto.js", "RegisteredUserDto", "RegisteredUser", toRegisteredUser],
      ["user/userDto.js", "EmailVerificationDto", "EmailVerification", toEmailVerification],
      ["school/schoolDto.js", "SchoolDto", "School", toSchool],
    ];
    for (const [file, name, schema, mapper] of cases) {
      const fields = Object.keys(schemas[schema].properties);
      assert.deepEqual(typedefProperties(file, name), fields, name);
      const read = keysReadBy(mapper, Object.fromEntries(fields.map((f) => [f, sample(schemas[schema].properties[f])])));
      assert.deepEqual(fields.filter((f) => !read.has(f)), [], `${name} : champs ignores par le mapper`);
    }
    assert.deepEqual(typedefProperties("user/userDto.js", "EmailVerificationCreateDto"), Object.keys(schemas.EmailVerificationCreate.properties));
  });

  it("l'itineraire suit les schemas Route et RouteSection", () => {
    for (const [name, schema, mapper, overrides] of /** @type {Array<[string, string, (dto: any) => unknown, object]>} */ ([
      ["RouteDto", "Route", toRoute, { mode: "transit", sections: [] }],
      ["RouteSectionDto", "RouteSection", toRouteSection, { type: "transit" }],
    ])) {
      const fields = Object.keys(schemas[schema].properties);
      assert.deepEqual(typedefProperties("route/routeDto.js", name), fields, name);
      const dto = { ...Object.fromEntries(fields.map((f) => [f, sample(schemas[schema].properties[f])])), ...overrides };
      const read = keysReadBy(mapper, dto);
      assert.deepEqual(fields.filter((f) => !read.has(f)), [], `${name} : champs ignores par le mapper`);
    }
  });

  it("la meteo suit les schemas Weather, WeatherDay et WeatherHour", () => {
    for (const [name, schema, mapper, overrides] of /** @type {Array<[string, string, (dto: any) => unknown, object]>} */ ([
      ["WeatherDto", "Weather", toWeather, { status: "forecast", availableFrom: "2027-01-15", days: [], source: { name: "Open-Meteo", url: "https://open-meteo.com/" } }],
      ["WeatherDayDto", "WeatherDay", toWeatherDay, { date: "2027-01-16", availableFrom: "2027-01-01", hours: [] }],
      ["WeatherHourDto", "WeatherHour", toWeatherHour, { time: "2027-01-16T17:00:00+00:00" }],
    ])) {
      const fields = Object.keys(schemas[schema].properties);
      assert.deepEqual(typedefProperties("weather/weatherDto.js", name), fields, name);
      const dto = { ...Object.fromEntries(fields.map((f) => [f, sample(schemas[schema].properties[f])])), ...overrides };
      const read = keysReadBy(mapper, dto);
      assert.deepEqual(fields.filter((f) => !read.has(f)), [], `${name} : champs ignores par le mapper`);
    }
    assert.deepEqual(schemas.Weather.properties.status.enum, ["forecast", "too_far", "past", "no_location"]);
  });

  it("la fiabilite (D14) suit les schemas MyReliability, AdminReliability, Absence et AdminUser", () => {
    for (const [name, schema, mapper, overrides] of /** @type {Array<[string, string, (dto: any) => unknown, object]>} */ ([
      ["MyReliabilityDto", "MyReliability", toMyReliability, { level: "newcomer", pausedUntil: null }],
      ["AdminReliabilityDto", "AdminReliability", toAdminReliability, { level: "reliable", pausedUntil: null, absences: [] }],
      ["AbsenceDto", "Absence", toAbsence, { eventStartAt: "2030-01-05T19:00:00+00:00", correctionReason: null, correctedAt: null }],
    ])) {
      const fields = Object.keys(schemas[schema].properties);
      assert.deepEqual(typedefProperties("reliability/reliabilityDto.js", name), fields, name);
      const dto = { ...Object.fromEntries(fields.map((f) => [f, sample(schemas[schema].properties[f])])), ...overrides };
      const read = keysReadBy(mapper, dto);
      assert.deepEqual(fields.filter((f) => !read.has(f)), [], `${name} : champs ignores par le mapper`);
    }
    assert.deepEqual(typedefProperties("admin/adminService.js", "AdminUser"), Object.keys(schemas.AdminUser.properties));
    assert.deepEqual(schemas.MyReliability.properties.level.enum, ["exemplary", "reliable", "newcomer", "irregular", "paused"]);
    assert.deepEqual([schemas.MyReliability.properties.score.minimum, schemas.MyReliability.properties.score.maximum], [0, 100]);
  });

  it("la connexion et la session suivent leurs schemas", () => {
    const login = Object.keys(schemas.LoginCreate.properties);
    assert.deepEqual(typedefProperties("session/sessionDto.js", "LoginCreateDto"), login);
    assert.deepEqual(Object.keys(toLoginCreateDto({ email: "a@isep.fr", password: "x" })), login);

    assert.deepEqual(typedefProperties("session/sessionDto.js", "SessionDto"), Object.keys(schemas.Session.properties));
    assert.deepEqual(typedefProperties("session/sessionDto.js", "SessionUserDto"), Object.keys(schemas.SessionUser.properties));
    const user = Object.fromEntries(Object.keys(schemas.SessionUser.properties).map((f) => [f, sample(schemas.SessionUser.properties[f])]));
    const readUser = keysReadBy((dto) => toSession({ user: dto, csrfToken: "c", expiresAt: "" }), user);
    assert.deepEqual(Object.keys(user).filter((f) => !readUser.has(f)), [], "SessionUser : champs ignores par toSession");
    const session = Object.fromEntries(Object.keys(schemas.Session.properties).map((f) => [f, f === "user" ? user : "x"]));
    const readSession = keysReadBy(toSession, session);
    assert.deepEqual(Object.keys(session).filter((f) => !readSession.has(f)), [], "Session : champs ignores par toSession");

    assert.deepEqual(typedefProperties("session/sessionDto.js", "VerificationLinkDto"), Object.keys(schemas.VerificationLink.properties));
  });

  it("les plannings suivent leurs schemas, et les mappers lisent chaque champ", () => {
    /** @type {Array<[string, string, (dto: any) => unknown, object]>} */
    const cases = [
      ["PlanningSummaryDto", "PlanningSummary", toPlanningSummary, {}],
      ["PlanningDto", "Planning", toPlanning, { events: [], legs: [] }],
      ["PlanningLegDto", "PlanningLeg", toPlanningLeg, { travel: null, status: "ok" }],
      ["TravelTimeDto", "TravelTime", toTravelTime, { mode: "walking", source: "routing" }],
    ];
    for (const [name, schema, mapper, overrides] of cases) {
      const fields = Object.keys(schemas[schema].properties);
      assert.deepEqual(typedefProperties("planning/planningDto.js", name), fields, name);
      const dto = { ...Object.fromEntries(fields.map((f) => [f, sample(schemas[schema].properties[f])])), ...overrides };
      const read = keysReadBy(mapper, dto);
      assert.deepEqual(fields.filter((f) => !read.has(f)), [], `${name} : champs ignores par le mapper`);
    }
    assert.deepEqual(typedefProperties("planning/planningDto.js", "PlanningPageDto"), Object.keys(schemas.PlanningPage.properties));
    assert.deepEqual(typedefProperties("planning/planningDto.js", "PlanningUpdateDto"), Object.keys(schemas.PlanningUpdate.properties));
    const create = Object.keys(schemas.PlanningCreate.properties);
    assert.deepEqual(typedefProperties("planning/planningDto.js", "PlanningCreateDto"), create);
    assert.deepEqual(Object.keys(toPlanningCreateDto({ name: " Samedi ", day: "2027-01-16" })), create);
  });

  it("toEventDto renvoie exactement les champs du schema Event", () => {
    const fields = Object.keys(schemas.Event.properties);
    const dto = Object.fromEntries(fields.map((f) => [f, sample(schemas.Event.properties[f])]));
    dto.categories = [];
    assert.deepEqual(Object.keys(toEventDto(toEvent(/** @type {any} */ (dto)))), fields);
  });

  it("les pages legales suivent LegalPage, et leur modification LegalUpdate", () => {
    const fields = Object.keys(schemas.LegalPage.properties);
    assert.deepEqual(typedefProperties("legal/legalDto.js", "LegalPageDto"), fields);
    const read = keysReadBy(toLegalPage, Object.fromEntries(fields.map((f) => [f, sample(schemas.LegalPage.properties[f])])));
    assert.deepEqual(fields.filter((f) => !read.has(f)), [], "champs de l'API ignores par toLegalPage");
    assert.deepEqual(typedefProperties("legal/legalDto.js", "LegalUpdateDto"), Object.keys(schemas.LegalUpdate.properties));
  });

  it("l'inscription a un evenement suit les schemas EventRegistration et EventRegistrationList", () => {
    const fields = Object.keys(schemas.EventRegistration.properties);
    assert.deepEqual(typedefProperties("eventRegistration/eventRegistrationDto.js", "EventRegistrationDto"), fields);
    assert.deepEqual(typedefProperties("eventRegistration/eventRegistrationDto.js", "EventRegistrationListDto"),
      Object.keys(schemas.EventRegistrationList.properties));
    assert.equal(schemas.EventRegistration.properties.event.$ref, "#/components/schemas/Event");

    const dto = Object.fromEntries(fields.map((f) => [f, f === "event" ? eventDto() : sample(schemas.EventRegistration.properties[f])]));
    const read = keysReadBy(toEventRegistration, dto);
    assert.deepEqual(fields.filter((f) => !read.has(f)), [], "champs de l'API ignores par toEventRegistration");
  });

  it("le suivi des inscrits suit les schemas EventRegistrants et Registrant, et le mapper lit chaque champ", () => {
    const fields = Object.keys(schemas.Registrant.properties);
    assert.deepEqual(typedefProperties("eventRegistration/eventRegistrationDto.js", "RegistrantDto"), fields);
    assert.deepEqual(typedefProperties("eventRegistration/eventRegistrationDto.js", "EventRegistrantsDto"),
      Object.keys(schemas.EventRegistrants.properties));
    assert.equal(schemas.EventRegistrants.properties.event.$ref, "#/components/schemas/Event");

    const item = Object.fromEntries(fields.map((f) => [f, sample(schemas.Registrant.properties[f])]));
    const read = keysReadBy((dto) => toEventRegistrants({ event: eventDto(), presenceRecorded: true, items: [dto] }), item);
    assert.deepEqual(fields.filter((f) => !read.has(f)), [], "champs de l'API ignores par toEventRegistrants");
  });
});
