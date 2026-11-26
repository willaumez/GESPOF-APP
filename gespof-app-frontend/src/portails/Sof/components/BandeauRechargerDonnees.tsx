import { Loader2, RefreshCw } from "lucide-react";
import { cn } from "@/shared/lib/utils";

const SOF_VERT = "#2a7f62";

interface BandeauRechargerDonneesProps {
  onRecharger: () => void;
  disabled?: boolean;
  enCours?: boolean;
  /** Reprise async (non bloquante) après inactivité. */
  synchroEnCours?: boolean;
  extraitLe?: string | null;
  message?: string | null;
  className?: string;
  /** Variante bouton seul (actions header). */
  compact?: boolean;
}

function formaterExtraitLe(iso: string | null | undefined): string | null {
  if (!iso) return null;
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return iso;
  return d.toLocaleString("fr-FR", {
    day: "2-digit",
    month: "2-digit",
    year: "numeric",
    hour: "2-digit",
    minute: "2-digit",
  });
}

/**
 * Bouton « Recharger les données » (+ mention dernière sync / reprise) pour pages Oracle.
 */
export function BandeauRechargerDonnees({
  onRecharger,
  disabled,
  enCours,
  synchroEnCours,
  extraitLe,
  message,
  className,
  compact = false,
}: BandeauRechargerDonneesProps) {
  const libelleDate = formaterExtraitLe(extraitLe);
  const texteReprise =
    message ??
    (synchroEnCours && libelleDate
      ? `Données du ${libelleDate} — mise à jour en cours…`
      : synchroEnCours
        ? "Mise à jour des données en cours…"
        : null);

  if (compact) {
    return (
      <button
        type="button"
        onClick={onRecharger}
        disabled={disabled || enCours}
        className={cn(
          "inline-flex h-[38px] items-center gap-2 rounded-md border border-[#cbd5e1] bg-white px-3.5 text-[13.5px] font-semibold text-[#0f172a] hover:brightness-95 disabled:opacity-50",
          className,
        )}
        title={
          texteReprise ??
          (libelleDate ? `Dernière mise à jour : ${libelleDate}` : undefined)
        }
      >
        {enCours || synchroEnCours ? (
          <Loader2 size={16} className="animate-spin" />
        ) : (
          <RefreshCw size={16} />
        )}
        Recharger les données
      </button>
    );
  }

  return (
    <div
      className={cn(
        "flex flex-wrap items-center justify-between gap-2 rounded-lg border border-[#e2e8f0] bg-white px-3.5 py-2.5",
        className,
      )}
    >
      <p className="text-[12.5px] text-[#64748b]">
        {texteReprise
          ? texteReprise
          : libelleDate
            ? `Dernière mise à jour : ${libelleDate}`
            : "Aucune extraction locale pour cette plage — la sync fond ou un rechargement alimentera la page."}
      </p>
      <button
        type="button"
        onClick={onRecharger}
        disabled={disabled || enCours}
        className="inline-flex h-8 items-center gap-1.5 rounded-md px-2.5 text-[12.5px] font-semibold text-white disabled:opacity-50"
        style={{ background: SOF_VERT }}
      >
        {enCours ? (
          <Loader2 className="size-3.5 animate-spin" />
        ) : (
          <RefreshCw className="size-3.5" />
        )}
        Recharger les données
      </button>
    </div>
  );
}
