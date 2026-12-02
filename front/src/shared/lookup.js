// Lecture d'une table de correspondance avec une cle venue de l'exterieur (code d'erreur, nom de champ) :
// sans Object.hasOwn, "constructor", "toString" ou "__proto__" renverraient une fonction ou le prototype.

/**
 * @template T
 * @param {Readonly<Record<string, T>>} table
 * @param {unknown} key
 * @returns {T | undefined}
 */
export function ownValue(table, key) {
  return typeof key === "string" && Object.hasOwn(table, key) ? table[key] : undefined;
}
