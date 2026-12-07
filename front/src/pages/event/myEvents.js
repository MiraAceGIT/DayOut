import { MyEventsController } from "../../controller/event/MyEventsController.js";
import { MyEventsView } from "../../view/event/MyEventsView.js";

/** @param {import("../../app/router.js").PageContext} page */
export function mountMyEvents({ root, signal }) {
  return new MyEventsController({ view: new MyEventsView(root) }).start({ signal });
}
