import { expect, test } from "@playwright/test";
import { EVENT, PLANNING, fakeApi } from "./fakeApi.js";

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
