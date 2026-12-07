import { mountHome } from "../pages/home.js";
import { mountEvents } from "../pages/event/events.js";
import { mountEvent } from "../pages/event/event.js";
import { mountFaq } from "../pages/faq.js";
import { mountRegister } from "../pages/user/register.js";
import { mountConfirmEmail } from "../pages/user/confirmEmail.js";
import { mountLogin } from "../pages/user/login.js";
import { mountLegal } from "../pages/legal.js";

// `access` (facultatif) : "user" (connecte), "creator" (createur ou admin), "admin". Visiteur -> /login?next=,
// role insuffisant -> page 403. A poser sur chaque page protegee (profil, back-office, creation d'evenement...).
export const ROUTES = [
  { path: "/faq",           file: "pages/faq.html",                mount: mountFaq },
  { path: "/",              file: "pages/home.html",               mount: mountHome },
  { path: "/events",        file: "pages/event/events.html",       mount: mountEvents },
  { path: "/event",         file: "pages/event/event.html",        mount: mountEvent },
  { path: "/register",      file: "pages/user/register.html",      mount: mountRegister },
  { path: "/confirm-email", file: "pages/user/confirm-email.html", mount: mountConfirmEmail },
  { path: "/login",         file: "pages/user/login.html",         mount: mountLogin },
  { path: "/cgu",           file: "pages/legal.html",              mount: (ctx) => mountLegal(ctx, "cgu") },
  { path: "/legal-notice",  file: "pages/legal.html",              mount: (ctx) => mountLegal(ctx, "mentions-legales") },
];

export const NOT_FOUND = { file: "pages/not-found.html" };

export const FORBIDDEN = { file: "pages/forbidden.html" };
