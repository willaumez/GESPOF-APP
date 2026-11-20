import { SofGrilleMensuellePage } from "@/portails/Sof/components/SofGrilleMensuellePage";
import { useDepensesManuellesPage } from "./useDepensesManuellesPage";

export default function Page() {
  const { lignes, lectureSeule, chargement, enCours, onEnregistrer } =
    useDepensesManuellesPage("DETTE_BRUTE");

  return (
    <SofGrilleMensuellePage
      config={{
        titre: "Dette publique",
        description:
          "Feuille Dette Brute (cellules D13–D35) — alimente les lignes CALCULEE des Imputations.",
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
