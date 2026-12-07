import { LegalController } from "../controller/LegalController.js";
import { LegalView } from "../view/legal/LegalView.js";

/**
 * @param {import("../app/router.js").PageContext} page
 * @param {string} slug
 */
export function mountLegal({ root, signal }, slug) {
  return new LegalController({ view: new LegalView(root) }).start({ slug, signal });
}
