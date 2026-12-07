import { EventFormController } from "../../controller/event/EventFormController.js";
import { EventFormView } from "../../view/event/EventFormView.js";

/** @param {import("../../app/router.js").PageContext} page */
export function mountEventForm({ root, signal, params }) {
  return new EventFormController({ view: new EventFormView(root), id: params.get("id") }).start({ signal });
}
