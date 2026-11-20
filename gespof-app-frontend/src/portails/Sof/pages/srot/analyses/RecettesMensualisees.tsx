import { Loader2 } from "lucide-react";
import { SofEtatTablePage } from "@/portails/Sof/components/SofEtatTablePage";
import { useAnalysePage } from "./useAnalysePage";

const MOIS = ["m1", "m2", "m3", "m4", "m5", "m6", "m7", "m8", "m9", "m10", "m11", "m12"] as const;
const LABELS = ["Jan", "Fév", "Mar", "Avr", "Mai", "Juin", "Juil", "Aoû", "Sep", "Oct", "Nov", "Déc"];

export default function Page() {
  const { lignes, sousTitre, chargement } = useAnalysePage("recettes-mensualisees");

  if (chargement) {
    return (
      <div className="flex min-h-[200px] items-center justify-center gap-2 text-[13px] text-[#64748b]">
        <Loader2 size={16} className="animate-spin" /> Chargement…
      </div>
    );
  }

  return (
    <SofEtatTablePage
      config={{
        titre: "Recettes budgétaires (mensualisées)",
        description: "Une colonne par mois — montant du mois (millions FCFA).",
        remplace: "RD Synthèse Analyse · recettes (2)",
        sousTitre,
        colonnes: [
          { key: "code", label: "Code", mono: true, width: "70px" },
          { key: "libelle", label: "Libellé" },
          ...MOIS.map((k, i) => ({
            key: k,
            label: LABELS[i],
            align: "r" as const,
            montant: true,
          })),
          { key: "cumul", label: "Cumul", align: "r", montant: true },
        ],
        lignes,
      }}
    />
  );
}
