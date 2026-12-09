import { useEffect, useState } from "react";
import { toast } from "sonner";
import {
  type AnalyseId,
  obtenirAnalyse,
} from "@/portails/Sof/api/srot/analyses";
import { usePeriode } from "@/portails/Sof/hooks/PeriodeContext";

export function useAnalysePage(analyse: AnalyseId) {
  const { periodeSof } = usePeriode();
  const [lignes, setLignes] = useState<
    Array<Record<string, string | number | null>>
  >([]);
  const [sousTitre, setSousTitre] = useState<string>();
  const [chargement, setChargement] = useState(true);

  useEffect(() => {
    if (periodeSof?.exercice_annee == null || periodeSof?.mois == null) {
      setLignes([]);
      setSousTitre(undefined);
      setChargement(false);
      return;
    }
    setChargement(true);
    obtenirAnalyse(analyse, {
      exercice: periodeSof.exercice_annee,
      mois: periodeSof.mois,
      reference: true,
    })
      .then((data) => {
        setLignes(
          data.lignes.map((l) => {
            const row: Record<string, string | number | null> = {};
            for (const [k, v] of Object.entries(l)) {
              if (k === "source_manquante") continue;
              if (typeof v === "boolean") {
                row[k] = v ? 1 : 0;
              } else {
                row[k] = v as string | number | null;
              }
            }
            return row;
          }),
        );
        setSousTitre(
          `${data.exercice}/${String(data.mois).padStart(2, "0")} · ${data.nb_lignes} lignes · ${data.source} · ${data.unite}`,
        );
      })
      .catch((e) => {
        toast.error(e instanceof Error ? e.message : "Chargement impossible.");
        setLignes([]);
      })
      .finally(() => setChargement(false));
  }, [analyse, periodeSof?.exercice_annee, periodeSof?.mois]);

  return { lignes, sousTitre, chargement };
}
