import { Loader2 } from "lucide-react";
import { Progress } from "@/shared/components/ui/progress";

export interface ProgressionExtraction {
  actuel: number;
  total: number;
  compte: string;
  libelle: string;
  /** Pourcentage réel (0–100) renvoyé par le backend pendant l'extraction. */
  pourcentage?: number;
  message?: string | null;
}

interface ExtractionProgressProps {
  progression: ProgressionExtraction;
  accent: string;
  /** Libellé UI — « chargement » sur les pages métier, « extraction » sur Imports. */
  vocabulaire?: "chargement" | "extraction";
  className?: string;
}

export function ExtractionProgress({
  progression,
  accent,
  vocabulaire = "chargement",
  className,
}: ExtractionProgressProps) {
  const { actuel, total, compte, libelle, message } = progression;
  const pctDirect =
    progression.pourcentage != null
      ? Math.max(0, Math.min(100, Math.round(progression.pourcentage)))
      : null;
  const indetermine = pctDirect == null && actuel <= 0;
  const pourcentage =
    pctDirect ??
    (indetermine || total === 0 ? undefined : Math.round((actuel / total) * 100));
  const mot = vocabulaire === "extraction" ? "Extraction" : "Chargement";
  const titre =
    pctDirect != null
      ? `${mot} en cours`
      : indetermine
        ? `${mot} en cours`
        : `${mot} ${actuel} / ${total}`;

  return (
    <div
      className={
        className ??
        "rounded-xl border border-[#2a7f62]/15 bg-[#f0f7f4] px-5 py-6"
      }
    >
      <div className="flex items-start gap-3">
        <Loader2 className="mt-0.5 size-4 shrink-0 animate-spin" style={{ color: accent }} />
        <div className="min-w-0 flex-1 space-y-2">
          <div className="flex flex-wrap items-baseline justify-between gap-2">
            <p className="text-[13px] font-semibold text-foreground">{titre}</p>
            {pourcentage != null && (
              <p className="text-[12px] tabular-nums text-foreground/50">
                {pourcentage}&nbsp;%
              </p>
            )}
          </div>
          <p
            className="truncate text-[12.5px] text-foreground/65"
            title={`${compte} — ${libelle}${message ? ` — ${message}` : ""}`}
          >
            {compte !== "lot" && (
              <span className="font-mono font-semibold" style={{ color: accent }}>
                {compte}
              </span>
            )}
            {libelle
              ? compte !== "lot"
                ? ` — ${libelle}`
                : libelle
              : ""}
            {message ? ` · ${message}` : ""}
          </p>
          <Progress
            value={pourcentage}
            className="h-1.5 bg-[#2a7f62]/15"
            style={{ ["--primary" as string]: accent }}
          />
        </div>
      </div>
    </div>
  );
}
