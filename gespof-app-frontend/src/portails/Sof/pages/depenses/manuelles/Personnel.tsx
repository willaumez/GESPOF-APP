import { SofGrilleMensuellePage } from "@/portails/Sof/components/SofGrilleMensuellePage";
import { useDepensesManuellesPage } from "./useDepensesManuellesPage";

export default function Page() {
  const { lignes, lectureSeule, chargement, enCours, onEnregistrer } =
    useDepensesManuellesPage("PERSONNEL");

  return (
    <SofGrilleMensuellePage
      config={{
        titre: "Solde, MONP et pensions",
        description: "États liquidatifs — codes N, P, O, AF.",
        remplace: "États liquidatifs",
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
