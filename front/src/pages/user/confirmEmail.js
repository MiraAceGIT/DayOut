import { ConfirmEmailController } from "../../controller/user/ConfirmEmailController.js";
import { ConfirmEmailView } from "../../view/user/ConfirmEmailView.js";

// Jeton lu dans le fragment, jamais envoye au serveur ; ?token= reste lu pour les liens deja envoyes.
/** @param {import("../../app/router.js").PageContext} page */
export function mountConfirmEmail({ root, signal, params, setParam }) {
  const fragment = new URLSearchParams(location.hash.slice(1));
  const fromFragment = fragment.has("token");
  const tokens = fromFragment ? fragment.getAll("token") : params.getAll("token");
  if (fromFragment) history.replaceState(history.state, "", location.pathname + location.search);
  return new ConfirmEmailController({ view: new ConfirmEmailView(root) })
    .start({ token: tokens.length === 1 ? tokens[0] : null, signal, setParam });
}
