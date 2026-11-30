import type { ReactNode } from "react";
import { Loader2 } from "lucide-react";
import { cn } from "@/shared/lib/utils";

/** Overlay sur un tableau déjà affiché (pagination / filtre / taille de page). */
export function SofTableChargementOverlay({
  actif,
  message = "Chargement de la page…",
}: {
  actif: boolean;
  message?: string;
}) {
  if (!actif) return null;

  return (
    <div
      className="absolute inset-0 z-10 flex min-h-[160px] items-center justify-center bg-white/70 backdrop-blur-[1px]"
      aria-busy="true"
      aria-live="polite"
    >
      <div className="flex items-center gap-2 rounded-lg border border-[#e2e8f0] bg-white px-3 py-2 text-[13px] text-[#334155] shadow-sm">
        <Loader2 size={16} className="animate-spin text-[#1e6650]" />
        {message}
      </div>
    </div>
  );
}

/** Conteneur relatif : assombrit le contenu et affiche l’overlay si `chargement`. */
export function SofTableZoneChargement({
  chargement,
  message,
  className,
  children,
}: {
  chargement: boolean;
  message?: string;
  className?: string;
  children: ReactNode;
}) {
  return (
    <div className={cn("relative", className)}>
      <div
        className={cn(
          "transition-opacity",
          chargement && "pointer-events-none opacity-40",
        )}
      >
        {children}
      </div>
      <SofTableChargementOverlay actif={chargement} message={message} />
    </div>
  );
}

/** Vrai quand un rechargement métier tourne alors que la page a déjà du contenu. */
export function sofChargementPagination(
  chargementMetier: boolean,
  aContenu: boolean,
  oracleEnChargement = false,
): boolean {
  return chargementMetier && aContenu && !oracleEnChargement;
}
