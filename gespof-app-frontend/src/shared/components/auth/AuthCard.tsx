import type { ReactNode } from "react";
import {
  AuthEntranceContext,
  useEstPremierChargementAuth,
} from "./AuthEntranceContext";
import "./auth-maquette.css";

const LOGO_GESPOF = "/GESPOF-logo.png";
const LOGO_TRESOR = "/logo-tresor.webp";
const HERO = "/tresor-public.jpeg";

/** Coque auth — split DIGICGE-like : héros à gauche, formulaire à droite. */
export function AuthCard({ children }: { children: ReactNode }) {
  const estPremierChargement = useEstPremierChargementAuth();

  return (
    <div className="auth-maquette am-split">
      <div
        className="am-split-bg"
        style={{ backgroundImage: `url(${HERO})` }}
        aria-hidden
      />
      <div className="am-split-veil" aria-hidden />

      <aside
        className={
          estPremierChargement
            ? "am-hero [animation:fadeIn_1s_ease_both]"
            : "am-hero"
        }
      >
        <div className="am-hero-content">
          <div className="am-hero-crest">
            <img src={LOGO_TRESOR} alt="" width={88} height={88} />
          </div>
          <h1 className="am-hero-title">DGCPT</h1>
          <p className="am-hero-sub">
            Direction Générale de la Comptabilité Publique et du Trésor
          </p>
        </div>
      </aside>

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
              width={72}
              height={72}
            />
            <span className="am-panel-tag">
              Gestion des Prévisions et des Opérations Financières
            </span>
            <div className="am-panel-bars" aria-hidden>
              <span style={{ background: "#2a7f62" }} />
              <span style={{ background: "#c9960a" }} />
              <span style={{ background: "#1e4d8c" }} />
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
    </div>
  );
}
