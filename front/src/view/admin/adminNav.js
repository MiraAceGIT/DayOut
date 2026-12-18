import { routeUrl } from "../../core/routes.js";
import { h } from "../../shared/dom.js";
import { icon } from "../components/icon/icon.js";

// Une entree par page existante : chaque ticket du back-office ajoute la sienne ici (chemin en /admin/...).
export const ADMIN_NAV = [
  { label: "Tableau de bord", path: "/admin",       icon: "layout-dashboard" },
  { label: "Utilisateurs",    path: "/admin/users", icon: "users" },
  { label: "FAQ",             path: "/admin/faq",   icon: "circle-help" },
  { label: "Messages",        path: "/admin/contact-messages", icon: "mail" },
  { label: "Pages légales",   path: "/admin/legal", icon: "file-text" },
];

/** Menu lateral du back-office dans `#admin-nav`, page courante marquee. @param {ParentNode} root @param {string} current */
export function renderAdminNav(root, current) {
  const nav = root.querySelector("#admin-nav");
  nav?.replaceChildren(
    h("p", { class: "admin-nav__title" }, "Administration"),
    h("ul", { class: "admin-nav__list" }, ADMIN_NAV.map(({ label, path, icon: name }) =>
      h("li", {}, h("a", { class: "admin-nav__link", href: routeUrl(path), "aria-current": path === current ? "page" : null }, icon(name), label)))));
  // Sur mobile le menu defile a l'horizontale : la page courante reste visible.
  const currentLink = /** @type {HTMLElement | null | undefined} */ (nav?.querySelector('[aria-current="page"]'));
  const list = currentLink?.closest("ul");
  if (currentLink && list) list.scrollLeft = currentLink.offsetLeft - list.offsetLeft;
}
