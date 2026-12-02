// CGU et mentions legales : une seule gestion, seul le type change.

/** @typedef {"cgu"|"mentions"} LegalType */

/** @type {LegalType[]} */
export const LEGAL_TYPES = ["cgu", "mentions"];

// Un seul segment, comme toutes les routes : index.html charge ses fichiers en relatif (`/admin/legal` les chercherait sous /admin/).
export const ADMIN_LEGAL_PATH = "/admin-legal";

/** Bornes de back/src/Model/Dto/Legal/LegalPageUpdateDto.php. */
export const LEGAL_LIMITS = Object.freeze({ title: 160, body_md: 100000 });

/** @param {unknown} value @returns {LegalType|null} */
export function toLegalType(value) {
  return LEGAL_TYPES.find((type) => type === value) ?? null;
}

/**
 * Memes regles que le back (texte non vide, longueur max), avant tout envoi.
 * @param {{ title: string, bodyMd: string }} values
 * @returns {Record<string, "required" | "too_long">} champ du formulaire (`title`, `body_md`) -> code
 */
export function validateLegalPage({ title, bodyMd }) {
  /** @type {Record<string, "required" | "too_long">} */
  const errors = {};
  for (const [field, value] of /** @type {const} */ ([["title", title], ["body_md", bodyMd]])) {
    if (!value.trim()) errors[field] = "required";
    // En caracteres, comme mb_strlen cote back : un emoji compte pour 1, pas pour 2 (value.length).
    else if ([...value].length > LEGAL_LIMITS[field]) errors[field] = "too_long";
  }
  return errors;
}
