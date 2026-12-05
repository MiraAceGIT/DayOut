import { routeUrl } from "../../core/routes.js";
import { h } from "../../shared/dom.js";

// Sections des autres tickets : "Page introuvable" tant que leur page n'existe pas (comme le menu du header).
export const ADMIN_NAV = [
  { label: "Tableau de bord",         path: "/admin" },
  { label: "Utilisateurs",            path: "/admin/users" },
  { label: "Écoles",                  path: "/admin/schools" },
  { label: "Créateurs en attente",    path: "/admin/creators" },
  { label: "Signalements",            path: "/admin/reports" },
  { label: "FAQ",                     path: "/admin/faq" },
  { label: "CGU et mentions légales", path: "/admin-legal" },
  { label: "Messages de contact",     path: "/admin/messages" },
];

/** Menu lateral du back-office dans `#admin-nav`, page courante marquee. @param {ParentNode} root @param {string} current */
export function renderAdminNav(root, current) {
  root.querySelector("#admin-nav")?.replaceChildren(h("ul", { class: "admin-nav__list" }, ADMIN_NAV.map(({ label, path }) =>
    h("li", {}, h("a", { href: routeUrl(path), "aria-current": path === current ? "page" : null }, label)))));
}
