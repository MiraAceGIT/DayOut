import { h } from "../../shared/dom.js";
import { icon } from "../components/icon/icon.js";

export const PROFILE_SECTIONS = [
  { id: "account",  label: "Mon compte",          panel: "profile-summary",       icon: "user" },
  { id: "info",     label: "Mes informations",    panel: "profile-info-form",     icon: "pencil" },
  { id: "photo",    label: "Photo de profil",     panel: "profile-avatar-form",   icon: "camera" },
  { id: "email",    label: "E-mail et école",     panel: "profile-email-form",    icon: "mail" },
  { id: "password", label: "Mot de passe",        panel: "profile-password-form", icon: "key-round" },
  { id: "creator",  label: "Statut créateur",     panel: "profile-creator-form",  icon: "star" },
  { id: "delete",   label: "Supprimer le compte", panel: "profile-delete-form",   icon: "trash-2" },
];

/** @param {string | null} id */
export function sectionOf(id) {
  return PROFILE_SECTIONS.some((section) => section.id === id) ? /** @type {string} */ (id) : PROFILE_SECTIONS[0].id;
}

/**
 * Menu d'onglets du profil : une seule section affichee a la fois.
 * @param {ParentNode} root
 * @param {{ initial: string | null, onChange?: (id: string) => void }} options
 * @param {AbortSignal} [signal]
 */
export function renderProfileSections(root, { initial, onChange }, signal) {
  const list = /** @type {HTMLElement | null} */ (root.querySelector("#profile-sections"));
  if (!list) return;
  const entries = PROFILE_SECTIONS.flatMap((section) => {
    const panel = /** @type {HTMLElement | null} */ (root.querySelector(`#${section.panel}`));
    if (!panel) return [];
    const tab = /** @type {HTMLButtonElement} */ (h("button", {
      type: "button", role: "tab", id: `profile-tab-${section.id}`, "aria-controls": section.panel,
      class: `profile-sections__tab${section.id === "delete" ? " profile-sections__tab--danger" : ""}`,
    }, icon(section.icon), h("span", {}, section.label)));
    panel.setAttribute("role", "tabpanel");
    panel.setAttribute("aria-labelledby", tab.id);
    return [{ id: section.id, tab, panel }];
  });
  list.replaceChildren(...entries.map(({ tab }) => tab));

  /** @param {string} id */
  const select = (id) => {
    for (const entry of entries) {
      const active = entry.id === id;
      entry.tab.setAttribute("aria-selected", String(active));
      entry.tab.tabIndex = active ? 0 : -1;
      entry.panel.classList.toggle("is-active", active);
    }
  };
  /** @param {string} id */
  const choose = (id) => {
    select(id);
    entries.find((entry) => entry.id === id)?.tab.scrollIntoView({ block: "nearest", inline: "nearest" });
    onChange?.(id);
  };
  const visible = () => entries.filter(({ panel }) => !panel.hidden);

  select(sectionOf(initial));
  list.addEventListener("click", (e) => {
    const tab = e.target instanceof Element ? e.target.closest('[role="tab"]') : null;
    const entry = entries.find((item) => item.tab === tab);
    if (entry) choose(entry.id);
  }, { signal });
  list.addEventListener("keydown", (e) => {
    const shown = visible();
    const index = shown.findIndex(({ tab }) => tab === document.activeElement);
    if (index < 0) return;
    /** @type {Record<string, number>} */
    const moves = { ArrowDown: index + 1, ArrowRight: index + 1, ArrowUp: index - 1, ArrowLeft: index - 1, Home: 0, End: shown.length - 1 };
    const next = moves[e.key];
    if (next === undefined) return;
    e.preventDefault();
    const target = shown[(next + shown.length) % shown.length];
    choose(target.id);
    target.tab.focus();
  }, { signal });
}
