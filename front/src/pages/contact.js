import { ContactController } from "../controller/ContactController.js";
import { ContactView } from "../view/contact/ContactView.js";

/** @param {import("../app/router.js").PageContext} page */
export function mountContact({ root, signal }) {
  return new ContactController({ view: new ContactView(root) }).start({ signal });
}
