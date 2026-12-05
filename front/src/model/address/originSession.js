/** @typedef {{ lat: number, lng: number, label?: string, source?: string }} OriginPoint */

/**
 * Point de départ choisi pendant la session (carte d'accueil ou page événement), partagé entre les pages.
 * En mémoire seulement : rien dans le stockage du navigateur.
 */
export const originSession = { origin: /** @type {OriginPoint|null} */ (null) };
