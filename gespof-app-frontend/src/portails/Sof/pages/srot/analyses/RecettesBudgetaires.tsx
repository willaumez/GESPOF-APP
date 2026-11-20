import { Loader2 } from "lucide-react";
import { SofEtatTablePage } from "@/portails/Sof/components/SofEtatTablePage";
import { useAnalysePage } from "./useAnalysePage";

export default function Page() {
  const { lignes, sousTitre, chargement } = useAnalysePage("recettes-budgetaires");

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
        titre: "Recettes budgétaires",
        description: "Cumul LFI/LFR, exécution, taux et reste à réaliser (millions FCFA).",
        remplace: "RD Synthèse Analyse · recettes budgétaires",
        sousTitre,
        colonnes: [
          { key: "code", label: "Code", mono: true, width: "70px" },
          { key: "libelle", label: "Libellé" },
          { key: "loi", label: "Loi", align: "r", montant: true },
          { key: "execution", label: "Exéc. cumul", align: "r", montant: true },
          { key: "execution_ant", label: "Antérieurs", align: "r", montant: true },
          { key: "execution_mois", label: "Mois", align: "r", montant: true },
          { key: "taux", label: "Taux %", align: "r", mono: true, width: "70px" },
          { key: "reste", label: "Reste", align: "r", montant: true },
        ],
        lignes,
      }}
    />
  );
}
