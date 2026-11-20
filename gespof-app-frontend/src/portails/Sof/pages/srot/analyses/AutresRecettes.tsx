import { Loader2 } from "lucide-react";
import { SofEtatTablePage } from "@/portails/Sof/components/SofEtatTablePage";
import { useAnalysePage } from "./useAnalysePage";

export default function Page() {
  const { lignes, sousTitre, chargement } = useAnalysePage("autres-recettes");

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
        titre: "Autres recettes",
        description: "Dons, cessions, autres — lignes présentes (0 si source absente).",
        remplace: "RD Synthèse Analyse · autres recettes",
        sousTitre,
        colonnes: [
          { key: "code", label: "Code", mono: true, width: "80px" },
          { key: "libelle", label: "Libellé" },
          { key: "cumul", label: "Total", align: "r", montant: true },
        ],
        lignes,
      }}
    />
  );
}
