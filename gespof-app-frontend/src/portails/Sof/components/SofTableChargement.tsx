import type { CSSProperties, ReactNode } from "react";
import { Loader2 } from "lucide-react";
import { cn } from "@/shared/lib/utils";

/** Premier affichage d’écran / shell. */
export const SOF_CHARGEMENT_PAGE = "Chargement de la page…";
/** Rechargement métier / Oracle / pagination sur contenu existant. */
export const SOF_CHARGEMENT_DONNEES = "Chargement des données…";

/** @deprecated Utiliser SOF_CHARGEMENT_PAGE. */
export const SOF_CHARGEMENT_MESSAGE = SOF_CHARGEMENT_PAGE;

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

/** Pastille spinner + texte (référence visuelle unique du portail SOF). */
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
  const pct =
    pourcentage != null && Number.isFinite(pourcentage) && pourcentage > 0
      ? Math.min(100, Math.max(0, Math.round(pourcentage)))
      : null;
  const libelle = message.trim() || SOF_CHARGEMENT_PAGE;

  return (
    <div
      className={cn(
        "flex max-w-[min(100%,420px)] items-center gap-2 rounded-lg border border-[#e2e8f0] bg-white px-3 py-2 text-[13px] text-[#334155] shadow-sm",
        className,
      )}
    >
      <Loader2 size={16} className="shrink-0 animate-spin text-[#1e6650]" />
      <span className="min-w-0 truncate">{libelle}</span>
      {pct != null ? (
        <span
          className="shrink-0 tabular-nums text-[12px] font-medium text-[#1e6650]"
          style={{ fontFamily: '"IBM Plex Mono", ui-monospace, monospace' }}
        >
          {pct}&nbsp;%
        </span>
      ) : null}
    </div>
  );
}

/** Overlay absolu sur une zone déjà affichée (pagination / filtre / refresh). */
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
    <div
      className="absolute inset-0 z-10 flex min-h-[160px] items-center justify-center bg-[#f8fafc]"
      aria-busy="true"
      aria-live="polite"
    >
      <SofChargementBadge message={message} pourcentage={pourcentage} />
    </div>
  );
}

/** Alias explicite de l’overlay. */
export const SofChargementOverlay = SofTableChargementOverlay;

/**
 * Bloc centré quand il n’y a pas encore de contenu à assombrir
 * (premier chargement d’écran).
 */
export function SofChargement({
  message = SOF_CHARGEMENT_PAGE,
  pourcentage,
  minHeight = 160,
  className,
  style,
}: {
  message?: string;
  pourcentage?: number | null;
  minHeight?: number | string;
  className?: string;
  style?: CSSProperties;
}) {
  return (
    <div
      className={cn(
        "relative flex w-full items-center justify-center",
        className,
      )}
      style={{ minHeight, ...style }}
      aria-busy="true"
      aria-live="polite"
    >
      <SofChargementBadge message={message} pourcentage={pourcentage} />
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
        className={cn(
          chargement && "pointer-events-none invisible",
        )}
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
