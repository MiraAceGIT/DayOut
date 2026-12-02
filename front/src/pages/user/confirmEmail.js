import { ConfirmEmailController } from "../../controller/user/ConfirmEmailController.js";
import { ConfirmEmailView } from "../../view/user/ConfirmEmailView.js";

// Le lien du mail porte le jeton dans le fragment (#token=...) : un fragment n'est jamais envoye au serveur
// (pas de jeton dans les logs d'acces de l'hebergeur du front). L'ancien format ?token= reste lu pour les
// liens deja envoyes (valables 24 h).
/** @param {import("../../app/router.js").PageContext} page */
export function mountConfirmEmail({ root, signal, params, setParam }) {
  const fragment = new URLSearchParams(location.hash.slice(1));
  const fromFragment = fragment.has("token");
  const tokens = fromFragment ? fragment.getAll("token") : params.getAll("token");
  // Le jeton quitte aussi le fragment des l'arrivee (historique, copie de l'URL).
  if (fromFragment) history.replaceState(history.state, "", location.pathname + location.search);
  return new ConfirmEmailController({ view: new ConfirmEmailView(root) })
    .start({ token: tokens.length === 1 ? tokens[0] : null, signal, setParam });
}
