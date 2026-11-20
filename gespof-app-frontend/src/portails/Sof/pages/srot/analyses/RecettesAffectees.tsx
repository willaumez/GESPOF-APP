import { Loader2 } from "lucide-react";
import { SofEtatTablePage } from "@/portails/Sof/components/SofEtatTablePage";
import { useAnalysePage } from "./useAnalysePage";

export default function Page() {
  const { lignes, sousTitre, chargement } = useAnalysePage("recettes-affectees");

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
        titre: "Recettes affectées",
        description: "Sous-totaux bénéficiaires · taux × recettes (CSV 41).",
        remplace: "RD Synthèse Analyse · recettes affectées",
        sousTitre,
        colonnes: [
          { key: "code", label: "Code", mono: true, width: "80px" },
          { key: "libelle", label: "Libellé" },
          { key: "m1", label: "Janvier", align: "r", montant: true },
          { key: "mois", label: "Mois", align: "r", montant: true },
          { key: "execution", label: "Cumul", align: "r", montant: true },
        ],
        lignes,
      }}
    />
  );
}
