import { mountHome } from "../pages/home.js";
import { mountEvents } from "../pages/event/events.js";
import { mountEvent } from "../pages/event/event.js";
import { mountFaq } from "../pages/faq.js";
import { mountRegister } from "../pages/user/register.js";
import { mountConfirmEmail } from "../pages/user/confirmEmail.js";
import { mountLogin } from "../pages/user/login.js";
import { mountProfile } from "../pages/user/profile.js";
import { mountConfirmEmailChange } from "../pages/user/confirmEmailChange.js";
import { mountPlanning } from "../pages/planning.js";
import { mountMyEvents } from "../pages/event/myEvents.js";
import { mountMyRegistrations } from "../pages/event/myRegistrations.js";
import { mountEventRegistrants } from "../pages/event/eventRegistrants.js";
import { mountEventForm } from "../pages/event/eventForm.js";
import { mountAdminContactMessage, mountAdminContactMessages, mountAdminDashboard, mountAdminFaq, mountAdminLegal, mountAdminUsers } from "../pages/admin.js";
import { mountLegal } from "../pages/legal.js";
import { mountContact } from "../pages/contact.js";
import { mountWelcome } from "../pages/welcome.js";

// `access` (facultatif) : "user" (connecte), "member" (participant ou createur), "creator", "admin" (model/session/access.js). Visiteur -> /welcome,
// role insuffisant -> page 403. A poser sur chaque page protegee (profil, back-office, creation d'evenement...).
/** @type {import("./router.js").Route[]} */
export const ROUTES = [
  { path: "/welcome",       file: "pages/welcome.html",            mount: mountWelcome },
  { path: "/faq",           file: "pages/faq.html",                mount: mountFaq },
  { path: "/",              file: "pages/home.html",               mount: mountHome,   access: "user" },
  { path: "/events",        file: "pages/event/events.html",       mount: mountEvents, access: "user" },
  { path: "/event",         file: "pages/event/event.html",        mount: mountEvent,  access: "user" },
  { path: "/register",      file: "pages/user/register.html",      mount: mountRegister },
  { path: "/confirm-email", file: "pages/user/confirm-email.html", mount: mountConfirmEmail },
  { path: "/login",         file: "pages/user/login.html",         mount: mountLogin },
  { path: "/cgu",           file: "pages/legal.html",              mount: (ctx) => mountLegal(ctx, "cgu") },
  { path: "/legal-notice",  file: "pages/legal.html",              mount: (ctx) => mountLegal(ctx, "mentions-legales") },
  { path: "/contact",       file: "pages/contact.html",            mount: mountContact },
  { path: "/confirm-email-change", file: "pages/user/confirm-email-change.html", mount: mountConfirmEmailChange },
  { path: "/profile",       file: "pages/user/profile.html",       mount: mountProfile, access: "user" },
  { path: "/planning",      file: "pages/planning.html",           mount: mountPlanning, access: "member" },
  { path: "/my-registrations", file: "pages/event/my-registrations.html", mount: mountMyRegistrations, access: "member" },
  { path: "/my-events",     file: "pages/event/my-events.html",    mount: mountMyEvents, access: "creator" },
  { path: "/event-form",    file: "pages/event/event-form.html",   mount: mountEventForm, access: "creator" },
  { path: "/event-registrants", file: "pages/event/event-registrants.html", mount: mountEventRegistrants, access: "creatorOrAdmin" },
  { path: "/admin",         file: "pages/admin/admin.html",        mount: mountAdminDashboard, access: "admin" },
  { path: "/admin/users",   file: "pages/admin/users.html",        mount: mountAdminUsers,     access: "admin" },
  { path: "/admin/faq",     file: "pages/admin/faq.html",          mount: mountAdminFaq,       access: "admin" },
  { path: "/admin/contact-messages", file: "pages/admin/contact-messages.html", mount: mountAdminContactMessages, access: "admin" },
  { path: "/admin/contact-message",  file: "pages/admin/contact-message.html",  mount: mountAdminContactMessage,  access: "admin" },
  { path: "/admin/legal",   file: "pages/admin/legal.html",        mount: mountAdminLegal,     access: "admin" },
];

export const NOT_FOUND = { file: "pages/not-found.html" };

export const FORBIDDEN = { file: "pages/forbidden.html" };
