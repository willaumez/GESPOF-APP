import { useCallback, useEffect, useState } from "react";
import { Loader2 } from "lucide-react";
import { toast } from "sonner";
import { FraicheurSources } from "@/portails/Sof/components/FraicheurSources";
import { SofEtatTablePage } from "@/portails/Sof/components/SofEtatTablePage";
import { obtenirSoldesSrot } from "@/portails/Sof/api/srot";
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
    obtenirSoldesSrot(periodeSof.id)
      .then((data) => {
        setLignes(
          data.lignes.map((l) => ({
            code: l.id,
            libelle: l.libelle,
            mois: Number(l.mois) || 0,
            cumul: Number(l.cumul) || 0,
            _fw: (l as { niveau?: number }).niveau === 0 || l._fw === 1 ? 1 : 0,
          })),
        );
        const p = data.periode;
        setSousTitre(
          p
            ? `Exercice ${p.exercice_annee} · mois ${p.mois} · SPEC §8.3`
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

  if (chargement) {
    return (
      <div className="flex min-h-[240px] items-center justify-center gap-2 text-[13px] text-[#64748b]">
        <Loader2 size={16} className="animate-spin" /> Chargement…
      </div>
    );
  }

  return (
    <div className="flex flex-col gap-4">
      <FraicheurSources onApresMiseAJour={recharger} />
      <SofEtatTablePage
        config={{
          titre: "Soldes de gestion",
          description:
            "Antérieurs, courant, DNT, solde global, financement, disponible (SPEC §8.3 / CSV 56).",
          remplace: "RD Synthèse Analyse · Soldes · srot-soldes",
          colonnes: [
            { key: "code", label: "Code", mono: true, width: "80px" },
            { key: "libelle", label: "Solde" },
            { key: "mois", label: "Mois", align: "r", montant: true },
            { key: "cumul", label: "Cumul", align: "r", montant: true },
          ],
          lignes,
          sousTitre,
        }}
      />
    </div>
  );
}