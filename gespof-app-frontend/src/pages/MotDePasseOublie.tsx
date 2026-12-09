import { useState } from "react";
import type { FormEvent } from "react";
import { useNavigate } from "react-router-dom";
import { Mail, MailCheck } from "lucide-react";
import { AuthCard } from "@/shared/components/auth/AuthCard";
import { BoutonSoumission } from "@/shared/components/auth/SubmitButton";
import { GespofLoaderOverlay } from "@/shared/components/GespofLoader";

type Etape = "saisie" | "envoye";

export default function MotDePasseOublie() {
  const [etape, setEtape] = useState<Etape>("saisie");
  const [email, setEmail] = useState("");
  const [submitting, setSubmitting] = useState(false);
  const navigate = useNavigate();

  const handleSubmit = (e: FormEvent) => {
    e.preventDefault();
    setSubmitting(true);
    setTimeout(() => {
      setSubmitting(false);
      setEtape("envoye");
    }, 900);
  };

  return (
    <>
      {submitting ? (
        <GespofLoaderOverlay
          mode="fixe"
          fond="sombre"
          taille="md"
          message="Envoi en cours…"
        />
      ) : null}
      <AuthCard>
        <div
          key={etape}
          className="am-panel-card [animation:stepIn_.45s_cubic-bezier(.16,1,.3,1)_both]"
        >
          {etape === "saisie" ? (
            <>
              <div className="mb-[1.375rem] text-center">
                <div className="mb-4 flex justify-center">
                  <div className="flex h-14 w-14 items-center justify-center rounded-full bg-[#e8eff9]">
                    <Mail size={24} strokeWidth={1.7} color="#1e4d8c" />
                  </div>
                </div>
                <h2 className="am-title-form" style={{ textAlign: "center" }}>
                  Mot de passe oublié
                </h2>
                <p className="am-subtitle-form" style={{ textAlign: "center", marginBottom: 0 }}>
                  Indiquez votre adresse e-mail professionnelle. Nous vous
                  enverrons un lien pour réinitialiser votre mot de passe.
                </p>
              </div>

              <form onSubmit={handleSubmit} noValidate autoComplete="off">
                <div style={{ marginBottom: 22 }}>
                  <label htmlFor="email-oublie" className="am-label">
                    Adresse e-mail professionnelle
                    <span className="req">*</span>
                  </label>
                  <div className="am-field">
                    <svg
                      width="17"
                      height="17"
                      viewBox="0 0 24 24"
                      fill="none"
                      stroke="currentColor"
                      strokeWidth="1.7"
                      strokeLinecap="round"
                      strokeLinejoin="round"
                      aria-hidden
                    >
                      <rect x="2" y="4" width="20" height="16" rx="2" />
                      <path d="m22 6-10 7L2 6" />
                    </svg>
                    <input
                      id="email-oublie"
                      name="gespof-email-oublie"
                      type="email"
                      placeholder="prenom.nom@gespof.local"
                      value={email}
                      onChange={(e) => setEmail(e.target.value)}
                      required
                      autoComplete="off"
                      readOnly
                      onFocus={(e) =>
                        e.currentTarget.removeAttribute("readonly")
                      }
                      className="am-input"
                    />
                  </div>
                </div>

                <BoutonSoumission
                  loading={submitting}
                  label="Envoyer le lien"
                />

                <button
                  type="button"
                  onClick={() => navigate("/")}
                  className="am-first"
                  style={{
                    width: "100%",
                    border: 0,
                    background: "transparent",
                    cursor: "pointer",
                    padding: 0,
                  }}
                >
                  ← Retour à la connexion
                </button>
              </form>
            </>
          ) : (
            <div className="text-center">
              <div className="mb-4 flex justify-center">
                <div className="flex h-14 w-14 items-center justify-center rounded-full bg-[#e8f7ee]">
                  <MailCheck size={24} strokeWidth={1.7} color="#2a7f62" />
                </div>
              </div>
              <h2 className="am-title-form" style={{ textAlign: "center" }}>
                E-mail envoyé
              </h2>
              <p className="am-subtitle-form" style={{ textAlign: "center" }}>
                Si un compte est associé à{" "}
                <span style={{ fontWeight: 600, color: "#334155" }}>
                  {email || "cette adresse"}
                </span>
                , un lien de réinitialisation vient de lui être envoyé.
              </p>

              <button
                type="button"
                onClick={() => navigate("/")}
                className="am-submit"
              >
                Retour à la connexion
              </button>

              <button
                type="button"
                onClick={() => setEtape("saisie")}
                className="am-first"
                style={{
                  width: "100%",
                  border: 0,
                  background: "transparent",
                  cursor: "pointer",
                  padding: 0,
                }}
              >
                Vous n&apos;avez rien reçu&nbsp;? Réessayer
              </button>
            </div>
          )}
        </div>
      </AuthCard>
    </>
  );
}
