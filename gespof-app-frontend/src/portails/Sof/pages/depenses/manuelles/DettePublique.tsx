import { SofGrilleMensuellePage } from "@/portails/Sof/components/SofGrilleMensuellePage";
import { useDepensesManuellesPage } from "./useDepensesManuellesPage";

export default function Page() {
  const { lignes, lectureSeule, chargement, enCours, onEnregistrer } =
    useDepensesManuellesPage("DETTE_BRUTE");

  return (
    <SofGrilleMensuellePage
      config={{
        titre: "Dette publique",
        description: "Import TDP, complété à la main — codes SROT §6.5.",
        remplace: "« Dette Brute »",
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
