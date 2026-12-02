import { h } from "../../../shared/dom.js";
import { routeUrl } from "../../../core/routes.js";
import { icon } from "../../components/icon/icon.js";
import { renderLogo } from "../../components/logo/logo.js";
import { renderSearchBox } from "../../components/searchBox/searchBox.js";

/** @typedef {import("../../../model/session/access.js").Access} Access */
/** @typedef {{ label: string, path: string, access?: Access }} NavItem */
/** @typedef {{ firstName: string } | null} HeaderUser */

// Pages pas encore faites : "Page introuvable" en attendant. `access` : lien montre seulement a qui peut ouvrir la page.
/** @type {NavItem[]} */
export const NAV_ITEMS = [
  { label: "Carte",          path: "/" },
  { label: "Pour toi",       path: "/for-you" },
  { label: "Événements",     path: "/events" },
  { label: "Planning",       path: "/planning" },
  { label: "Administration", path: "/admin",    access: "admin" },
];

/**
 * Liens du menu pour l'utilisateur courant ; `canAccess` vient de la garde des routes (la view ne connait pas les roles).
 * @param {(access: Access | undefined) => boolean} canAccess
 * @returns {NavItem[]}
 */
export function visibleNavItems(canAccess) {
  return NAV_ITEMS.filter((item) => canAccess(item.access));
}

const MENU_ID = "site-menu";

/**
 * @param {{ onSignOut?: () => void }} [options]
 * @returns {{ setCurrent: (path: string) => void, setUser: (user: HeaderUser, canAccess: (access: Access | undefined) => boolean) => void }}
 */
export function renderHeader({ onSignOut = () => {} } = {}) {
  const host = document.querySelector("header[data-layout]");
  if (!host) return { setCurrent: () => {}, setUser: () => {} };

  let currentPath = "";
  /** @type {Array<{ item: NavItem, link: HTMLAnchorElement }>} */
  let links = [];
  const nav = h("nav", { class: "site-nav", "aria-label": "Navigation principale" });
  const account = h("div", { class: "site-header__login site-account" });

  const burger = h("button", {
    type: "button",
    class: "site-header__burger",
    "aria-label": "Menu",
    "aria-controls": MENU_ID,
    "aria-expanded": "false",
    onclick: () => burger.setAttribute("aria-expanded", String(burger.getAttribute("aria-expanded") === "false")),
  }, icon("menu", { size: 24 }));
  const menu = h("div", {
    class: "site-header__menu",
    id: MENU_ID,
    onclick: (e) => {
      if (e.target instanceof Element && e.target.closest("a")) burger.setAttribute("aria-expanded", "false");
    },
  },
    renderSearchBox(),
    nav,
  );

  host.classList.add("site-header");
  host.replaceChildren(
    h("div", { class: "site-header__inner" },
      renderLogo({ className: "site-header__logo" }),
      burger,
      menu,
      account,
    ),
  );

  const setCurrent = (/** @type {string} */ path) => {
    currentPath = path;
    for (const { item, link } of links) {
      if (item.path === path) link.setAttribute("aria-current", "page");
      else link.removeAttribute("aria-current");
    }
  };

  /** @param {HeaderUser} user @param {(access: Access | undefined) => boolean} canAccess */
  const setUser = (user, canAccess) => {
    links = visibleNavItems(canAccess).map((item) => ({
      item,
      link: /** @type {HTMLAnchorElement} */ (h("a", { class: "site-nav__link", href: routeUrl(item.path) }, item.label)),
    }));
    nav.replaceChildren(...links.map(({ link }) => link));
    account.replaceChildren(...(user
      ? [
          h("span", { class: "site-account__name" }, `Bonjour ${user.firstName}`),
          h("button", { type: "button", class: "button button--on-dark button--small", onclick: () => onSignOut() }, "Déconnexion"),
        ]
      : [h("a", { class: "button button--on-dark button--small", href: routeUrl("/login") }, "Connexion")]));
    setCurrent(currentPath);
  };

  setUser(null, (access) => access === undefined);
  return { setCurrent, setUser };
}
