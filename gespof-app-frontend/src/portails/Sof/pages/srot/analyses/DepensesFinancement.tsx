import { SofEtatTablePage } from "@/portails/Sof/components/SofEtatTablePage";
import { useAnalysePage } from "./useAnalysePage";

export default function Page() {
  const { lignes, sousTitre, chargement } = useAnalysePage("titrisation-charges");

  return (
    <SofEtatTablePage
      config={{
        chargement,
        titre: "Titrisation · charges",
        description: "BTA / OTA — 0 + « source manquante » tant que grilles / SMC absents.",
        remplace: "RD Synthèse Analyse · titrisation-charges",
        sousTitre,
        colonnes: [
          { key: "code", label: "Code", mono: true, width: "120px" },
          { key: "libelle", label: "Libellé" },
          { key: "cumul", label: "Montant", align: "r", montant: true },
          { key: "source_manquante", label: "Src?", mono: true, width: "50px" },
        ],
        lignes,
      }}
    />
  );
}
