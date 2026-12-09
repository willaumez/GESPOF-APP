import { SofEtatTablePage } from "@/portails/Sof/components/SofEtatTablePage";
import { useAnalysePage } from "./useAnalysePage";

export default function Page() {
  const { lignes, sousTitre, chargement } = useAnalysePage("autres-recettes");

  return (
    <SofEtatTablePage
      config={{
        chargement,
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
