import type { CSSProperties, ReactNode } from "react";
import {
  GespofLoader,
  GespofLoaderOverlay,
} from "@/shared/components/GespofLoader";
import { cn } from "@/shared/lib/utils";

/** Premier affichage d’écran / shell. */
export const SOF_CHARGEMENT_PAGE = "Chargement de la page…";
/** Rechargement métier / Oracle / pagination sur contenu existant. */
export const SOF_CHARGEMENT_DONNEES = "Chargement des données…";

/** @deprecated Utiliser SOF_CHARGEMENT_PAGE. */
export const SOF_CHARGEMENT_MESSAGE = SOF_CHARGEMENT_PAGE;

/** Hauteur mini pour centrer le loader dans la zone main (sous topbar). */
const HAUTEUR_CENTRE_PAGE = "calc(100dvh - 220px)";

/** Compose le libellé + % éventuel (0–100). */
export function formaterMessageChargement(
  message: string,
  pourcentage?: number | null,
): string {
  const base = message.trim() || SOF_CHARGEMENT_DONNEES;
  if (pourcentage == null || !Number.isFinite(pourcentage) || pourcentage <= 0) {
    return base;
  }
  const pct = Math.min(100, Math.max(0, Math.round(pourcentage)));
  return `${base.replace(/…$/, "").replace(/\.*$/, "")}… ${pct} %`;
}

/** Pastille loader GESPOF + texte (référence visuelle unique du portail SOF). */
export function SofChargementBadge({
  message = SOF_CHARGEMENT_PAGE,
  pourcentage,
  className,
}: {
  message?: string;
  /** Affiché à droite si > 0 (progression Oracle / extraction). */
  pourcentage?: number | null;
  className?: string;
}) {
  return (
    <div
      className={cn(
        "flex max-w-[min(100%,420px)] flex-col items-center gap-2 rounded-xl border border-[#e2e8f0] bg-white px-4 py-3 shadow-sm",
        className,
      )}
    >
      <GespofLoader
        taille="sm"
        message={message}
        pourcentage={pourcentage}
      />
    </div>
  );
}

/** Overlay absolu centré sur une zone déjà affichée (pagination / filtre / refresh). */
export function SofTableChargementOverlay({
  actif,
  message = SOF_CHARGEMENT_DONNEES,
  pourcentage,
}: {
  actif: boolean;
  message?: string;
  pourcentage?: number | null;
}) {
  if (!actif) return null;

  return (
    <GespofLoaderOverlay
      mode="absolu"
      fond="clair"
      taille="sm"
      message={message}
      pourcentage={pourcentage}
      className="z-10 min-h-[160px]"
    />
  );
}

/** Alias explicite de l’overlay. */
export const SofChargementOverlay = SofTableChargementOverlay;

/**
 * Bloc centré dans la zone de contenu (pas collé en haut).
 * Passez `compact` pour une zone basse (carte / dialog).
 */
export function SofChargement({
  message = SOF_CHARGEMENT_PAGE,
  pourcentage,
  minHeight = 160,
  compact = false,
  className,
  style,
}: {
  message?: string;
  pourcentage?: number | null;
  minHeight?: number | string;
  /** Zone basse (dialog / sous-carte) — sinon centre dans le viewport. */
  compact?: boolean;
  className?: string;
  style?: CSSProperties;
}) {
  const hauteur = compact ? minHeight : HAUTEUR_CENTRE_PAGE;

  return (
    <div
      className={cn(
        "relative flex w-full flex-col items-center justify-center",
        className,
      )}
      style={{ minHeight: hauteur, ...style }}
      aria-busy="true"
      aria-live="polite"
    >
      <GespofLoader
        taille={compact ? "sm" : "md"}
        message={message}
        pourcentage={pourcentage}
      />
    </div>
  );
}

/** Conteneur relatif : assombrit le contenu et affiche l’overlay si `chargement`. */
export function SofTableZoneChargement({
  chargement,
  message = SOF_CHARGEMENT_DONNEES,
  pourcentage,
  className,
  children,
}: {
  chargement: boolean;
  message?: string;
  pourcentage?: number | null;
  className?: string;
  children: ReactNode;
}) {
  return (
    <div className={cn("relative", className)}>
      <div
        className={cn(chargement && "pointer-events-none invisible")}
        aria-hidden={chargement || undefined}
      >
        {children}
      </div>
      <SofTableChargementOverlay
        actif={chargement}
        message={message}
        pourcentage={pourcentage}
      />
    </div>
  );
}

/** Alias explicite de la zone. */
export const SofZoneChargement = SofTableZoneChargement;

/** Vrai quand un rechargement métier tourne alors que la page a déjà du contenu. */
export function sofChargementPagination(
  chargementMetier: boolean,
  aContenu: boolean,
  oracleEnChargement = false,
): boolean {
  return chargementMetier && aContenu && !oracleEnChargement;
}
