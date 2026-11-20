import { Loader2 } from "lucide-react";
import { SofEtatTablePage } from "@/portails/Sof/components/SofEtatTablePage";
import { useAnalysePage } from "./useAnalysePage";

export default function Page() {
  const { lignes, sousTitre, chargement } = useAnalysePage("tirages");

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
        titre: "Tirages",
        description: "Arborescence extérieure / intérieure — 0 tant que codes non branchés.",
        remplace: "RD Synthèse Analyse · tirages",
        sousTitre,
        colonnes: [
          { key: "code", label: "Code", mono: true, width: "100px" },
          { key: "libelle", label: "Libellé" },
          { key: "cumul", label: "Total", align: "r", montant: true },
        ],
        lignes,
      }}
    />
  );
}
