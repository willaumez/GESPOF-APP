import type { ReactNode } from "react";
import {
  AuthEntranceContext,
  useEstPremierChargementAuth,
} from "./AuthEntranceContext";
import "./auth-maquette.css";

const LOGO_GESPOF = "/GESPOF-logo.png";
const LOGO_TRESOR = "/logo-tresor.webp";
const HERO = "/tresor-public.jpeg";

/** Coque auth — split type DIGICGE : formulaire à gauche, héros à droite. */
export function AuthCard({ children }: { children: ReactNode }) {
  const estPremierChargement = useEstPremierChargementAuth();

  return (
    <div className="auth-maquette am-split">
      <section
        className={
          estPremierChargement
            ? "am-panel [animation:fadeUp_.55s_ease_.08s_both]"
            : "am-panel"
        }
      >
        <div className="am-panel-center">
          <div className="am-panel-brand">
            <img
              src={LOGO_GESPOF}
              alt="GESPOF"
              className="am-panel-logo"
              width={56}
              height={56}
            />
            <div className="am-panel-brand-text">
              <span className="am-panel-name">GESPOF</span>
              <span className="am-panel-tag">
                Gestion des Prévisions et des Opérations Financières
              </span>
            </div>
          </div>

          <div className="am-panel-body">
            <AuthEntranceContext.Provider value={estPremierChargement}>
              {children}
            </AuthEntranceContext.Provider>
          </div>

          <div className="am-panel-center-spacer" aria-hidden />
        </div>

        <footer className="am-panel-footer">
          © {new Date().getFullYear()} GESPOF — DGCPT. Tous droits réservés.
        </footer>
      </section>

      <aside
        className={
          estPremierChargement
            ? "am-hero [animation:fadeIn_1s_ease_both]"
            : "am-hero"
        }
      >
        <div
          className="am-hero-photo"
          style={{ backgroundImage: `url(${HERO})` }}
          aria-hidden
        />
        <div className="am-hero-veil" aria-hidden />
        <div className="am-hero-content">
          <div className="am-hero-crest">
            <img src={LOGO_TRESOR} alt="" width={72} height={72} />
          </div>
          <h1 className="am-hero-title">DGCPT</h1>
          <p className="am-hero-sub">
            Direction Générale de la Comptabilité Publique et du Trésor
          </p>
        </div>
      </aside>
    </div>
  );
}
