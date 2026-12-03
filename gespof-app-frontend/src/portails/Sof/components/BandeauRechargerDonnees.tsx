import { useEffect, useState } from "react";
import { Loader2, RefreshCw } from "lucide-react";
import { cn } from "@/shared/lib/utils";

const SOF_VERT = "#2a7f62";

interface BandeauRechargerDonneesProps {
  onRecharger: () => void;
  disabled?: boolean;
  enCours?: boolean;
  synchroEnCours?: boolean;
  extraitLe?: string | null;
  message?: string | null;
  className?: string;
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

function formaterHeureCourte(iso: string | null | undefined): string | null {
  if (!iso) return null;
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return null;
  const sameDay = new Date().toDateString() === d.toDateString();
  if (sameDay) {
    return d.toLocaleTimeString("fr-FR", {
      hour: "2-digit",
      minute: "2-digit",
    });
  }
  return d.toLocaleString("fr-FR", {
    day: "2-digit",
    month: "2-digit",
    hour: "2-digit",
    minute: "2-digit",
  });
}

/** Couleurs selon l’âge de la dernière mise à jour. */
function styleFraicheur(extraitLe: string | null | undefined, now: number) {
  if (!extraitLe) {
    return {
      className:
        "border-[#cbd5e1] bg-white text-[#64748b] hover:brightness-95",
      title: "Aucune mise à jour enregistrée",
    };
  }
  const t = new Date(extraitLe).getTime();
  if (Number.isNaN(t)) {
    return {
      className:
        "border-[#cbd5e1] bg-white text-[#0f172a] hover:brightness-95",
      title: `Dernière mise à jour : ${extraitLe}`,
    };
  }
  const ageMin = (now - t) / 60_000;
  const libelle = formaterExtraitLe(extraitLe);
  if (ageMin < 30) {
    return {
      className:
        "border-[#86efac] bg-[#f0fdf4] text-[#166534] hover:brightness-95",
      title: `À jour · ${libelle}`,
    };
  }
  if (ageMin < 120) {
    return {
      className:
        "border-[#fde68a] bg-[#fffbeb] text-[#92400e] hover:brightness-95",
      title: `Données de ${libelle} (< 2 h)`,
    };
  }
  if (ageMin < 24 * 60) {
    return {
      className:
        "border-[#fdba74] bg-[#fff7ed] text-[#c2410c] hover:brightness-95",
      title: `Données de ${libelle} (vieilles de plusieurs heures)`,
    };
  }
  return {
    className:
      "border-[#fca5a5] bg-[#fef2f2] text-[#b91c1c] hover:brightness-95",
    title: `Données anciennes · ${libelle} — actualisation recommandée`,
  };
}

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
  const [now, setNow] = useState(() => Date.now());
  useEffect(() => {
    const id = window.setInterval(() => setNow(Date.now()), 60_000);
    return () => window.clearInterval(id);
  }, []);

  const libelleDate = formaterExtraitLe(extraitLe);
  const heureCourte = formaterHeureCourte(extraitLe);
  const fraicheur = styleFraicheur(extraitLe, now);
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
          "inline-flex h-[38px] items-center gap-2 rounded-md border px-3.5 text-[13.5px] font-semibold disabled:opacity-50",
          fraicheur.className,
          className,
        )}
        title={texteReprise ?? fraicheur.title}
      >
        {enCours || synchroEnCours ? (
          <Loader2 size={16} className="animate-spin" />
        ) : (
          <RefreshCw size={16} />
        )}
        <span>Actualiser</span>
        {heureCourte ? (
          <span
            className="tabular-nums text-[12px] font-medium opacity-80"
            style={{
              fontFamily: '"IBM Plex Mono", ui-monospace, monospace',
            }}
          >
            {heureCourte}
          </span>
        ) : (
          <span className="text-[12px] font-medium opacity-70">—</span>
        )}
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
            : "Aucun snapshot local pour cette plage."}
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
        Actualiser
        {heureCourte ? (
          <span className="tabular-nums opacity-90">{heureCourte}</span>
        ) : null}
      </button>
    </div>
  );
}
