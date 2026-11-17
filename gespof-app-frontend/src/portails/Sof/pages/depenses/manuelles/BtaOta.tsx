import { SofGrilleMensuellePage } from "@/portails/Sof/components/SofGrilleMensuellePage";
import { useDepensesManuellesPage } from "./useDepensesManuellesPage";

export default function Page() {
  const { lignes, lectureSeule, chargement, enCours, onEnregistrer } =
    useDepensesManuellesPage("RECAP_BTA_OTA");

  return (
    <SofGrilleMensuellePage
      config={{
        titre: "BTA / OTA",
        description: "Import SMC, complété à la main — codes AAE / AAB / U…",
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
