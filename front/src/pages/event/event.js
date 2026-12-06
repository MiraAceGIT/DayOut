import { EventDetailController } from "../../controller/event/EventDetailController.js";
import { PlanningPickerController } from "../../controller/event/PlanningPickerController.js";
import { EventDetailView } from "../../view/event/EventDetailView.js";
import { PlanningPickerView } from "../../view/event/planningPicker/PlanningPickerView.js";

/** @param {import("../../app/router.js").PageContext} page */
export function mountEvent({ root, signal, params }) {
  const ids = params.getAll("id");
  const planningPicker = new PlanningPickerController({ view: new PlanningPickerView(root) });
  return new EventDetailController({ view: new EventDetailView(root), planningPicker })
    .start({ id: ids.length === 1 ? ids[0] : null, signal });
}
