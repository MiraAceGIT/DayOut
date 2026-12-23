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
  await fakeApi(page, { signedIn: true }); // accueil et evenements : reserves aux comptes connectes
  await page.goto("./");

  await expect(page.getByRole("heading", { level: 1, name: "Que faire autour de toi ?" })).toBeVisible();
  await expect(page.locator("#home-list").getByRole("button", { name: EVENT.title })).toBeVisible();
  await expect(page.locator(".leaflet-container")).toBeVisible();
  expect(errors).toEqual([]);
});

test("accueil : le panneau se replie, s'elargit et la carte suit", async ({ page }) => {
  const errors = failOnPageErrors(page);
  await fakeApi(page, { signedIn: true });
  await page.goto("./");
  const panel = page.locator("#home-panel");
  const map = page.locator("#home-map");
  const handle = page.getByRole("separator", { name: "Largeur du panneau des événements" });
  await expect(map).toHaveClass(/leaflet-container/);

  const before = await handle.getAttribute("aria-valuenow");
  await handle.focus();
  await page.keyboard.press("ArrowRight");
  await expect(handle).toHaveAttribute("aria-valuenow", String(Number(before) + 24));

  const box = /** @type {{ x: number, y: number, width: number, height: number }} */ (await handle.boundingBox());
  await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
  await page.mouse.down();
  await page.mouse.move(box.x + 120, box.y + box.height / 2, { steps: 5 });
  await page.mouse.up();
  expect(Number(await handle.getAttribute("aria-valuenow"))).toBeGreaterThan(Number(before) + 100);
  expect(Math.round((await panel.boundingBox())?.width ?? 0)).toBe(Number(await handle.getAttribute("aria-valuenow")));

  await page.getByRole("button", { name: "Replier la liste" }).click();
  await expect(panel).toBeHidden();
  const fullWidth = await page.evaluate(() => document.documentElement.clientWidth);
  await expect.poll(async () => Math.round((await map.boundingBox())?.width ?? 0)).toBe(fullWidth);

  await page.reload();
  await expect(panel).toBeHidden();
  await page.getByRole("button", { name: "Afficher la liste" }).click();
  await expect(panel).toBeVisible();
  expect(errors).toEqual([]);
});

test("detail d'un evenement depuis la liste, avec sa carte", async ({ page }) => {
  const errors = failOnPageErrors(page);
  await fakeApi(page, { signedIn: true });
  await page.goto("events");
  await page.getByRole("link", { name: EVENT.title }).first().click();

  await expect(page).toHaveURL(/\/event\?id=/);
  await expect(page.getByRole("heading", { level: 1, name: EVENT.title })).toBeVisible();
  await expect(page.locator("#event-mini-map.leaflet-container")).toBeVisible();
  expect(errors).toEqual([]);
});

test("detail d'un evenement depuis la carte de l'accueil : la mini-carte prend toute sa taille", async ({ page }) => {
  const errors = failOnPageErrors(page);
  await fakeApi(page, { signedIn: true });
  await page.goto("./");
  await page.locator("#home-list").getByRole("button", { name: EVENT.title }).click();
  await page.getByRole("link", { name: "Voir l'événement" }).click();

  await expect(page).toHaveURL(/\/event\?id=/);
  const miniMap = page.locator("#event-mini-map.leaflet-container");
  await expect(miniMap).toBeVisible();
  // Une carte creee dans un conteneur masque se croit large de 0 px : une seule tuile, le reste reste gris.
  expect(await miniMap.locator(".leaflet-tile").count()).toBeGreaterThan(1);
  expect(errors).toEqual([]);
});

test("meteo de l'evenement : un clic sur un jour montre son detail et l'alerte pluie", async ({ page }) => {
  const errors = failOnPageErrors(page);
  await fakeApi(page, { signedIn: true });
  await page.goto(`event?id=${EVENT.id}`);

  const weather = page.locator("#event-weather");
  await expect(weather.getByText("En extérieur")).toBeVisible();
  await expect(weather.getByRole("link", { name: "Open-Meteo.com" })).toBeVisible();
  await expect(weather.locator(".event-hours li")).toHaveCount(4);
  await expect(weather.getByText(/Forte probabilité de pluie/)).toBeVisible();

  const days = weather.getByRole("group", { name: "Jour de l’événement" }).getByRole("button");
  await expect(days).toHaveCount(2);
  await expect(days.first()).toHaveAttribute("aria-pressed", "true");
  await days.nth(1).click();
  await expect(days.nth(1)).toHaveAttribute("aria-pressed", "true");
  await expect(weather.locator(".event-hours li")).toHaveCount(1);
  await expect(weather.locator(".event-weather__summary").getByText("Pluie", { exact: true })).toBeVisible();
  expect(errors).toEqual([]);
});

test("connexion : un visiteur va a l'accueil public ; mauvais mot de passe, puis retour a la page demandee", async ({ page }) => {
  await fakeApi(page);
  await page.goto("planning");
  await expect(page).toHaveURL(/welcome$/);

  await page.goto("login?next=%2Fplanning");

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
