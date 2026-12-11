import { CheckInController } from "../../controller/event/CheckInController.js";
import { CheckInView } from "../../view/event/CheckInView.js";

/** @param {import("../../app/router.js").PageContext} page */
export function mountCheckIn({ root, signal, params }) {
  return new CheckInController({ view: new CheckInView(root), eventId: params.get("id") }).start({ signal });
}
