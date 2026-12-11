import { expect, test } from "@playwright/test";
import { CHECK_IN_CODE, EVENT, ONGOING, PLANNING, fakeApi } from "./fakeApi.js";

/** Les violations de CSP et les erreurs JS font echouer le test. @param {import("@playwright/test").Page} page */
function failOnPageErrors(page) {
  const errors = [];
  page.on("pageerror", (error) => errors.push(error.message));
  page.on("console", (message) => {
    if (message.type() === "error" && /Content Security Policy|integrity/i.test(message.text())) errors.push(message.text());
  });
  return errors;
}

test("accueil : la carte Leaflet se charge et liste les evenements", async ({ page }) => {
  const errors = failOnPageErrors(page);
  await fakeApi(page);
  await page.goto("./");

  await expect(page.getByRole("heading", { level: 1, name: "Que faire autour de toi ?" })).toBeVisible();
  await expect(page.locator("#home-list").getByRole("button", { name: EVENT.title })).toBeVisible();
  await expect(page.locator(".leaflet-container")).toBeVisible();
  expect(errors).toEqual([]);
});

test("detail d'un evenement depuis la liste, avec sa carte", async ({ page }) => {
  const errors = failOnPageErrors(page);
  await fakeApi(page);
  await page.goto("events");
  await page.getByRole("link", { name: EVENT.title }).first().click();

  await expect(page).toHaveURL(/\/event\?id=/);
  await expect(page.getByRole("heading", { level: 1, name: EVENT.title })).toBeVisible();
  await expect(page.locator("#event-mini-map.leaflet-container")).toBeVisible();
  expect(errors).toEqual([]);
});

test("connexion : mauvais mot de passe, puis retour a la page demandee", async ({ page }) => {
  await fakeApi(page);
  await page.goto("planning");
  await expect(page).toHaveURL(/\/login\?next=%2Fplanning/);

  await page.getByLabel("Adresse e-mail").fill("lina@isep.fr");
  await page.getByLabel("Mot de passe", { exact: true }).fill("faux");
  await page.getByRole("button", { name: "Se connecter" }).click();
  await expect(page.getByRole("alert")).toContainText("Adresse e-mail ou mot de passe incorrect.");

  await page.getByLabel("Mot de passe", { exact: true }).fill("Password!2026");
  await page.getByRole("button", { name: "Se connecter" }).click();
  await expect(page).toHaveURL(/\/planning$/);
  await expect(page.getByRole("heading", { level: 2, name: PLANNING.name })).toBeVisible();
  await expect(page.locator("#planning-map.leaflet-container")).toBeVisible();
});

test("mes evenements a venir : le QR code d'entree s'affiche avec son code de secours", async ({ page }) => {
  const errors = failOnPageErrors(page);
  await fakeApi(page, { signedIn: true });
  await page.goto("my-registrations");

  await expect(page.getByRole("img", { name: `QR code d’entrée : ${EVENT.title}` })).toBeVisible();
  await expect(page.locator(".entry-pass__code")).toHaveText("3f9a 1c0b 77de 0a41 9b2e c5f0 4d18 e6a3");
  expect(errors).toEqual([]);
});

test("scanner les entrees : le createur valide un code a la main, puis un code faux est refuse", async ({ page }) => {
  const errors = failOnPageErrors(page);
  await fakeApi(page, { signedIn: true, creator: true });
  await page.goto(`check-in?id=${ONGOING.id}`);

  await expect(page.locator("#check-in-event")).toContainText(ONGOING.title);
  await page.getByLabel(/Code d’entrée/).fill(CHECK_IN_CODE.toUpperCase().match(/.{4}/g).join(" "));
  await page.getByRole("button", { name: "Valider le code" }).click();
  await expect(page.locator("#check-in-result")).toContainText("✅ Présent");
  await expect(page.locator("#check-in-result")).toContainText("Lina Martin · ISEP");

  await page.getByLabel(/Code d’entrée/).fill("0".repeat(32));
  await page.getByRole("button", { name: "Valider le code" }).click();
  await expect(page.locator("#check-in-result")).toContainText("❌ Code invalide");
  await expect(page.locator("#check-in-history li")).toHaveCount(2);
  expect(errors).toEqual([]);
});

test("page de son evenement, le jour J : le createur passe au scan des entrees", async ({ page }) => {
  const errors = failOnPageErrors(page);
  await fakeApi(page, { signedIn: true, creator: true });
  await page.goto(`event?id=${ONGOING.id}`);

  await expect(page.getByRole("link", { name: "Gérer mes événements" })).toBeVisible();
  await page.getByRole("link", { name: "Scanner les entrées" }).click();
  await expect(page).toHaveURL((url) => url.pathname.endsWith("/check-in") && url.searchParams.get("id") === ONGOING.id);
  await expect(page.getByRole("heading", { level: 1, name: "Scanner les entrées" })).toBeVisible();
  expect(errors).toEqual([]);
});
