import { setCsrfTokenProvider, setUnauthorizedHandler } from "../core/api.js";
import { frontUrl } from "../core/config.js";
import { startErrorReporting } from "../core/errorReporting.js";
import { LOGIN_PATH, loginUrl, routeUrl, welcomeUrl } from "../core/routes.js";
import { AppSessionController } from "../controller/session/AppSessionController.js";
import { takeReliability } from "../model/reliability/reliabilityNotice.js";
import { infoDialog } from "../view/components/dialog/dialog.js";
import { renderReliabilityBubble } from "../view/reliability/reliabilityBubble.js";
import { levelBubble, suspensionNotice } from "../view/reliability/reliabilityPresenter.js";
import { renderHeader } from "../view/layout/header/header.js";
import { renderFooter } from "../view/layout/footer/footer.js";
import { ROUTES, NOT_FOUND, FORBIDDEN } from "./appRoutes.js";
import { startRouter } from "./router.js";

startErrorReporting();

const appSession = new AppSessionController();
/** @param {import("../model/session/access.js").Access | undefined} access */
const canAccess = (access) => appSession.accessFor(access) === "allow";

const header = renderHeader({
  onSignOut: async () => {
    try {
      await appSession.signOut();
    } catch (error) {
      console.warn("Deconnexion : l'API n'a pas repondu", error);
    }
    location.assign(routeUrl("/welcome"));
  },
});
renderFooter();
appSession.subscribe((user) => header.setUser(user, canAccess));

setCsrfTokenProvider(() => appSession.csrfToken);
setUnauthorizedHandler(() => {
  appSession.forget();
  if (location.pathname === frontUrl(LOGIN_PATH).pathname) return; // identifiants faux : la page de connexion s'en charge
  location.assign(loginUrl());
});

// Session chargee avant la premiere page : la garde et le header en dependent.
await appSession.load();

startRouter({
  routes: ROUTES,
  notFound: NOT_FOUND,
  forbidden: FORBIDDEN,
  root: document.getElementById("app-root"),
  onChange: header.setCurrent,
  accessFor: (route) => appSession.accessFor(route.access),
  loginUrl: welcomeUrl,
});

// Juste apres la connexion d'un membre (D14) : une bulle sous « Mon profil » avec son niveau et son score,
// ou la fenetre « Il reste 3 jours » s'il est suspendu.
const reliability = takeReliability();
if (reliability && appSession.user) {
  if (reliability.pausedUntil) void infoDialog(suspensionNotice(reliability.pausedUntil));
  else header.showAccountNote(renderReliabilityBubble({ ...levelBubble(reliability), onClose: () => header.hideAccountNote() }));
}
