import { SofEtatTablePage } from "@/portails/Sof/components/SofEtatTablePage";
import { useAnalysePage } from "./useAnalysePage";

export default function Page() {
  const { lignes, sousTitre, chargement } = useAnalysePage("comparaison-n1");

  return (
    <SofEtatTablePage
      config={{
        chargement,
        titre: "Recettes budgétaires (% PLFR)",
        description: "Comparaison N / N-1 au même mois (ExecutionN1).",
        remplace: "RD Synthèse Analyse · % PLFR",
        sousTitre,
        colonnes: [
          { key: "code", label: "Code", mono: true, width: "70px" },
          { key: "libelle", label: "Libellé" },
          { key: "lfi", label: "LFI N", align: "r", montant: true },
          { key: "n1", label: "N-1", align: "r", montant: true },
          { key: "n", label: "N", align: "r", montant: true },
          { key: "ecart", label: "Écart", align: "r", montant: true },
          { key: "taux_lfi", label: "% LFI", align: "r", mono: true, width: "70px" },
          { key: "evolution", label: "Évol. %", align: "r", mono: true, width: "70px" },
        ],
        lignes,
      }}
    />
  );
}
