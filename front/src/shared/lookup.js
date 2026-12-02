// Object.hasOwn : avec une cle externe, "constructor" ou "__proto__" renverraient le prototype.

/**
 * @template T
 * @param {Readonly<Record<string, T>>} table
 * @param {unknown} key
 * @returns {T | undefined}
 */
export function ownValue(table, key) {
  return typeof key === "string" && Object.hasOwn(table, key) ? table[key] : undefined;
}
