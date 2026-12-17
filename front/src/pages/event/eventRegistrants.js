import { EventRegistrantsController } from "../../controller/event/EventRegistrantsController.js";
import { EventRegistrantsView } from "../../view/event/EventRegistrantsView.js";

/** @param {import("../../app/router.js").PageContext} page */
export function mountEventRegistrants({ root, signal, params }) {
  return new EventRegistrantsController({ view: new EventRegistrantsView(root), id: params.get("id") }).start({ signal });
}
