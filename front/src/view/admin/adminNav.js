import { routeUrl } from "../../core/routes.js";
import { h } from "../../shared/dom.js";

// Une entree par page existante : chaque ticket du back-office ajoute la sienne ici (chemin en /admin/...).
export const ADMIN_NAV = [
  { label: "Tableau de bord", path: "/admin" },
  { label: "Utilisateurs",    path: "/admin/users" },
  { label: "FAQ",             path: "/admin/faq" },
  { label: "Messages",        path: "/admin/contact-messages" },
];

/** Menu lateral du back-office dans `#admin-nav`, page courante marquee. @param {ParentNode} root @param {string} current */
export function renderAdminNav(root, current) {
  root.querySelector("#admin-nav")?.replaceChildren(h("ul", { class: "admin-nav__list" }, ADMIN_NAV.map(({ label, path }) =>
    h("li", {}, h("a", { href: routeUrl(path), "aria-current": path === current ? "page" : null }, label)))));
}
