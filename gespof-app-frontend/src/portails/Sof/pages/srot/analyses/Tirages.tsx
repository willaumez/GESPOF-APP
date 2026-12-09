import { SofEtatTablePage } from "@/portails/Sof/components/SofEtatTablePage";
import { useAnalysePage } from "./useAnalysePage";

export default function Page() {
  const { lignes, sousTitre, chargement } = useAnalysePage("tirages");

  return (
    <SofEtatTablePage
      config={{
        chargement,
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
