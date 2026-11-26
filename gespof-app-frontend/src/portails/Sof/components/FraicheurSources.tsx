import { RefreshCw } from "lucide-react";
import { useCallback, useEffect, useState } from "react";
import { toast } from "sonner";
import type { ProgressionAssurerLot } from "@/portails/Sof/api/extractions-assurer";
import { rechargerExtractions } from "@/portails/Sof/api/extractions-sync";
import { obtenirStatutsExtractions } from "@/portails/Sof/api/extractions";
import { OracleChargement } from "@/portails/Sof/components/OracleChargement";
import { usePeriode } from "@/portails/Sof/hooks/PeriodeContext";
import { ErreurApi } from "@/shared/lib/api";
import { cn } from "@/shared/lib/utils";

const SOF_VERT = "#2a7f62";
const MONO = '"IBM Plex Mono", ui-monospace, monospace';

/** Presets Oracle à rafraîchir depuis une page de synthèse. */
export const PRESETS_ORACLE_SYNTHESE = [
  "ig-douanes",
  "ig-rusid",
  "ig-beac",
  "ig-petrole-1812-201",
  "ig-petrole-comptes",
  "ig-recettes-fiscales",
  "ig-tva",
  "dc-xrgm-tva",
  "dc-xram-tva",
  "dc-xrgv",
  "ig-cdel-4742",
  "dc-cdel",
  "ig-avances-etat",
  "ig-avances-postes",
  "ig-rcdd",
  "dc-xrav",
  "dc-xlop",
  "ig-mvm-fe",
] as const;

interface LigneFraicheur {
  code: string;
  statut: string;
  plage: string;
  extrait_le: string | null;
}

interface FraicheurSourcesProps {
  presets?: string[];
  onApresMiseAJour?: () => void | Promise<void>;
  className?: string;
  autoCharger?: boolean;
}

/**
 * Pages de synthèse : pas d'extraction à l'ouverture ;
 * panneau de fraîcheur + bouton « Recharger les données ».
 */
export function FraicheurSources({
  presets,
  onApresMiseAJour,
  className,
  autoCharger = true,
}: FraicheurSourcesProps) {
  const { periodeSof, dateFinIso } = usePeriode();
  const codes = presets?.length ? presets : [...PRESETS_ORACLE_SYNTHESE];
  const [lignes, setLignes] = useState<LigneFraicheur[]>([]);
  const [enCours, setEnCours] = useState(false);
  const [progression, setProgression] = useState<ProgressionAssurerLot | null>(
    null,
  );

  const chargerStatuts = useCallback(async () => {
    try {
      const res = await obtenirStatutsExtractions(
        periodeSof?.id ?? null,
        dateFinIso,
      );
      const wanted = new Set(codes);
      const out: LigneFraicheur[] = [];
      for (const p of res.presets ?? []) {
        if (!wanted.has(p.code)) continue;
        const debut = p.periode_calculee?.debut ?? "—";
        const fin = p.periode_calculee?.fin ?? "—";
        out.push({
          code: p.code,
          statut: p.statut,
          plage: `${debut} → ${fin}`,
          extrait_le: p.dernier_lot?.importe_le ?? null,
        });
      }
      setLignes(out);
    } catch (e) {
      if (e instanceof ErreurApi && e.status === 408) return;
      toast.error(e instanceof Error ? e.message : "Fraîcheur indisponible.");
    }
  }, [codes, periodeSof?.id, dateFinIso]);

  useEffect(() => {
    if (autoCharger) void chargerStatuts();
  }, [autoCharger, chargerStatuts]);

  async function mettreAJour() {
    setEnCours(true);
    setProgression({
      preset: codes[0] ?? "",
      libelle: "Préparation…",
      index: 0,
      total: codes.length,
      pourcentage: 1,
      message: `0 / ${codes.length}`,
    });
    try {
      await rechargerExtractions(codes, (p) => {
        setProgression(p);
      });
      await chargerStatuts();
      await onApresMiseAJour?.();
      toast.success("Données rechargées depuis Oracle.");
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Rechargement impossible.");
    } finally {
      setEnCours(false);
      setProgression(null);
    }
  }

  return (
    <section className={cn("rounded-xl border border-[#e2e8f0] bg-white", className)}>
      <div className="flex flex-wrap items-center justify-between gap-2 border-b border-[#e2e8f0] px-4 py-3">
        <div>
          <h2 className="text-[14px] font-semibold text-[#0f172a]">
            Fraîcheur des sources
          </h2>
          <p className="text-[12px] text-[#64748b]">
            Lecture des snapshots locaux — sync fond toutes les 30 min.
            Rechargement manuel source par source.
          </p>
        </div>
        <button
          type="button"
          disabled={enCours}
          onClick={() => void mettreAJour()}
          className="inline-flex h-8 items-center gap-1.5 rounded-md px-2.5 text-[12.5px] font-semibold text-white disabled:opacity-50"
          style={{ background: SOF_VERT }}
        >
          <RefreshCw className={cn("size-3.5", enCours && "animate-spin")} />
          {enCours && progression
            ? `${progression.index}/${progression.total} · ${progression.pourcentage} %`
            : "Recharger les données"}
        </button>
      </div>

      {enCours && progression ? (
        <OracleChargement
          minHeight={120}
          progression={{
            actuel: progression.pourcentage,
            total: 100,
            pourcentage: progression.pourcentage,
            compte: progression.preset || "sync",
            libelle: progression.libelle || "Rechargement des données…",
            message:
              progression.message ??
              `${progression.index} / ${progression.total}`,
          }}
        />
      ) : null}

      <div className="max-h-[280px] overflow-auto">
        <table className="w-full text-left text-[12.5px]">
          <thead className="sticky top-0 bg-[#f8fafc] text-[11px] uppercase tracking-wide text-[#64748b]">
            <tr>
              <th className="px-4 py-2 font-semibold">Preset</th>
              <th className="px-4 py-2 font-semibold">Statut</th>
              <th className="px-4 py-2 font-semibold">Plage</th>
              <th className="px-4 py-2 font-semibold">Extrait le</th>
            </tr>
          </thead>
          <tbody>
            {lignes.map((l) => (
              <tr key={l.code} className="border-t border-[#e2e8f0]">
                <td
                  className="px-4 py-2 font-medium text-[#0f172a]"
                  style={{ fontFamily: MONO }}
                >
                  {l.code}
                </td>
                <td className="px-4 py-2">{l.statut}</td>
                <td className="px-4 py-2 text-[#64748b]" style={{ fontFamily: MONO }}>
                  {l.plage}
                </td>
                <td className="px-4 py-2 text-[#64748b]">{l.extrait_le ?? "—"}</td>
              </tr>
            ))}
            {lignes.length === 0 && (
              <tr>
                <td colSpan={4} className="px-4 py-6 text-center text-[#64748b]">
                  Aucun statut chargé.
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>
    </section>
  );
}
