import { SofGrilleMensuellePage } from "@/portails/Sof/components/SofGrilleMensuellePage";
import { useDepensesManuellesPage } from "./useDepensesManuellesPage";

export default function Page() {
  const { lignes, lectureSeule, chargement, enCours, onEnregistrer } =
    useDepensesManuellesPage("RECAP_BTA_OTA");

  return (
    <SofGrilleMensuellePage
      config={{
        titre: "BTA / OTA",
        description:
          "Récap BTA/OTA en FCFA (C3–C12) — formules Imputations (intérêts, tirages, émissions).",
        remplace: "« Récap BTA OTA »",
        importLabel: "Importer",
        lignes,
        editable: !lectureSeule,
        chargement,
        enCours,
        onEnregistrer,
      }}
    />
  );
}
