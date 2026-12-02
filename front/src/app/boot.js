import { setCsrfTokenProvider, setUnauthorizedHandler } from "../core/api.js";
import { frontUrl } from "../core/config.js";
import { LOGIN_PATH, loginUrl, routeUrl } from "../core/routes.js";
import { AppSessionController } from "../controller/session/AppSessionController.js";
import { renderHeader } from "../view/layout/header/header.js";
import { renderFooter } from "../view/layout/footer/footer.js";
import { ROUTES, NOT_FOUND, FORBIDDEN } from "./appRoutes.js";
import { startRouter } from "./router.js";

const appSession = new AppSessionController();
const canAccess = (access) => appSession.accessFor(access) === "allow";

const header = renderHeader({
  onSignOut: async () => {
    try {
      await appSession.signOut();
    } catch (error) {
      console.warn("Deconnexion : l'API n'a pas repondu", error);
    }
    location.assign(routeUrl("/"));
  },
});
renderFooter();
appSession.subscribe((user) => header.setUser(user, canAccess));

// Le jeton CSRF de la session part sur chaque ecriture (X-CSRF-Token) ; le jeton de session, lui, reste dans le cookie.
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
  loginUrl,
});
