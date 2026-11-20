import { Loader2 } from "lucide-react";
import { SofEtatTablePage } from "@/portails/Sof/components/SofEtatTablePage";
import { useAnalysePage } from "./useAnalysePage";

export default function Page() {
  const { lignes, sousTitre, chargement } = useAnalysePage("hors-exceptionnelles");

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
        titre: "Hors recettes exceptionnelles",
        description: "Exécution brute − RE saisies (RECETTES_EXCEPTIONNELLES).",
        remplace: "RD Synthèse Analyse · HRE",
        sousTitre,
        colonnes: [
          { key: "code", label: "Code", mono: true, width: "70px" },
          { key: "libelle", label: "Libellé" },
          { key: "loi", label: "Loi", align: "r", montant: true },
          { key: "execution_brute", label: "Brute", align: "r", montant: true },
          { key: "recettes_exceptionnelles", label: "RE", align: "r", montant: true },
          { key: "execution_hors_re", label: "Hors RE", align: "r", montant: true },
          { key: "taux_hors_re", label: "Taux %", align: "r", mono: true, width: "70px" },
          { key: "reste_hors_re", label: "Reste", align: "r", montant: true },
        ],
        lignes,
      }}
    />
  );
}
