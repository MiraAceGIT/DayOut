import { h } from "../../../shared/dom.js";
import { routeUrl } from "../../../core/routes.js";
import { icon } from "../../components/icon/icon.js";
import { renderLogo } from "../../components/logo/logo.js";
import { renderSearchBox } from "../../components/searchBox/searchBox.js";

/** @typedef {import("../../../model/session/access.js").Access} Access */
/** @typedef {{ label: string, path: string, access?: Access }} NavItem */
/** @typedef {{ firstName: string } | null} HeaderUser */

/** @type {NavItem[]} */
export const NAV_ITEMS = [
  { label: "Carte",          path: "/",        access: "user" },
  { label: "Événements",     path: "/events",  access: "user" },
  { label: "Planning",       path: "/planning", access: "member" },
  { label: "Mes inscriptions", path: "/my-registrations", access: "member" },
  { label: "Mes événements", path: "/my-events", access: "creator" },
  { label: "Administration", path: "/admin",    access: "admin" },
];

/**
 * @param {(access: Access | undefined) => boolean} canAccess
 * @returns {NavItem[]}
 */
export function visibleNavItems(canAccess) {
  return NAV_ITEMS.filter((item) => canAccess(item.access));
}

const MENU_ID = "site-menu";

/**
 * @param {{ onSignOut?: () => void }} [options]
 * @returns {{ setCurrent: (path: string) => void, setUser: (user: HeaderUser, canAccess: (access: Access | undefined) => boolean) => void,
 *   showAccountNote: (element: HTMLElement) => void, hideAccountNote: () => void }}
 *   showAccountNote : bulle sous « Mon profil » (fiabilite apres la connexion), fermee par hideAccountNote ou Echap.
 */
export function renderHeader({ onSignOut = () => {} } = {}) {
  const host = document.querySelector("header[data-layout]");
  if (!host) return { setCurrent: () => {}, setUser: () => {}, showAccountNote: () => {}, hideAccountNote: () => {} };

  let currentPath = "";
  /** @type {Array<{ item: NavItem, link: HTMLAnchorElement }>} */
  let links = [];
  const nav = h("nav", { class: "site-nav", "aria-label": "Navigation principale" });
  const account = h("div", { class: "site-header__login site-account" });
  /** Bulle sous « Mon profil » (fiabilite apres la connexion) : gardee si le compte se redessine. @type {HTMLElement|null} */
  let note = null;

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
    onclick: (/** @type {MouseEvent} */ e) => {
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
        h("a", { class: "button button--on-dark button--small site-account__profile", href: routeUrl("/profile") },
          icon("user"), h("span", { class: "site-account__label" }, "Mon profil")),
        h("button", { type: "button", class: "button button--on-dark button--small", onclick: () => onSignOut() }, "Déconnexion"),
      ]
      : [h("a", { class: "button button--on-dark button--small", href: routeUrl("/login") }, "Connexion")]));
    if (note && user) placeNote(note);
    setCurrent(currentPath);
  };

  /** Pose la bulle sous le bouton « Mon profil ». @param {HTMLElement} element */
  const placeNote = (element) => {
    account.append(element);
    aimArrow(element);
  };
  /** Pointe de la bulle sur le bouton « Mon profil » (icone seule sur telephone). @param {HTMLElement} element */
  const aimArrow = (element) => {
    const profile = account.querySelector(".site-account__profile");
    if (!profile) return;
    const box = account.getBoundingClientRect();
    const button = profile.getBoundingClientRect();
    // 7 px : moitie de la pointe (carre de 12 px tourne) ; 12 px : distance minimale au bord de la bulle
    element.style.setProperty("--bubble-arrow-right", `${Math.max(12, box.right - (button.left + button.width / 2) - 7)}px`);
  };
  const onKey = (/** @type {KeyboardEvent} */ e) => { if (e.key === "Escape") hideAccountNote(); };
  const onResize = () => { if (note) aimArrow(note); };

  /** @param {HTMLElement} element */
  const showAccountNote = (element) => {
    hideAccountNote();
    note = element;
    placeNote(element);
    document.addEventListener("keydown", onKey);
    window.addEventListener("resize", onResize);
  };
  const hideAccountNote = () => {
    note?.remove();
    note = null;
    document.removeEventListener("keydown", onKey);
    window.removeEventListener("resize", onResize);
  };

  setUser(null, (access) => access === undefined);
  return { setCurrent, setUser, showAccountNote, hideAccountNote };
}
