import { useCallback, useEffect, useState } from "react";
import { toast } from "sonner";
import { FraicheurSources } from "@/portails/Sof/components/FraicheurSources";
import { SofEtatTablePage } from "@/portails/Sof/components/SofEtatTablePage";
import { obtenirResumeSrot } from "@/portails/Sof/api/srot/srot";
import { usePeriode } from "@/portails/Sof/hooks/PeriodeContext";

export default function Page() {
  const { periodeSof } = usePeriode();
  const [lignes, setLignes] = useState<
    Array<Record<string, string | number | null>>
  >([]);
  const [sousTitre, setSousTitre] = useState<string | undefined>();
  const [chargement, setChargement] = useState(true);

  const recharger = useCallback(() => {
    if (periodeSof?.id == null) {
      setLignes([]);
      setSousTitre(undefined);
      setChargement(false);
      return;
    }
    setChargement(true);
    obtenirResumeSrot(periodeSof.id)
      .then((data) => {
        setLignes(
          data.lignes.map((l) => ({
            code: l.id,
            libelle: l.libelle,
            cumul_precedent: Number(l.cumul_precedent) || 0,
            mois: Number(l.mois) || 0,
            cumul: Number(l.cumul) || 0,
            _niveau: l.niveau,
            _fw: l.niveau === 0 || l.section ? 1 : 0,
          })),
        );
        const p = data.periode;
        setSousTitre(
          p
            ? `Exercice ${p.exercice_annee} · mois ${p.mois} · FCFA · ${data.lignes.length} lignes`
            : undefined,
        );
      })
      .catch((e) => {
        toast.error(e instanceof Error ? e.message : "Chargement impossible.");
        setLignes([]);
      })
      .finally(() => setChargement(false));
  }, [periodeSof?.id]);

  useEffect(() => {
    recharger();
  }, [recharger]);

  return (
    <div className="flex flex-col gap-4">
      <FraicheurSources onApresMiseAJour={recharger} />
      <SofEtatTablePage
        config={{
          chargement,
          titre: "Résumé SROT",
          description:
            "A, B, C.1, solde budgétaire, C.2, D, E, financement, disponible (SPEC §8.3).",
          remplace: "RD Synthèse Analyse · Résumé SROT · CSV 55",
          colonnes: [
            { key: "code", label: "Code", mono: true, width: "100px" },
            { key: "libelle", label: "Rubrique" },
            {
              key: "cumul_precedent",
              label: "Cumul fin mois préc.",
              align: "r",
              montant: true,
            },
            { key: "mois", label: "Mois", align: "r", montant: true },
            { key: "cumul", label: "Cumul à date", align: "r", montant: true },
          ],
          lignes,
          sousTitre,
        }}
      />
    </div>
  );
}
