import { EventRegistrationsController } from "../../controller/event/EventRegistrationsController.js";
import { EventRegistrationsView } from "../../view/event/registrations/EventRegistrationsView.js";

/** `/event-registrations?id=12` : inscrits de l'event, pour son createur ou un admin. @param {import("../../app/router.js").PageContext} page */
export function mountEventRegistrations({ root, signal, params }) {
  const ids = params.getAll("id");
  return new EventRegistrationsController({ view: new EventRegistrationsView(root) })
    .start({ id: ids.length === 1 ? ids[0] : null, signal });
}
