import { SofGrilleMensuellePage } from "@/portails/Sof/components/SofGrilleMensuellePage";
import { useDepensesManuellesPage } from "./useDepensesManuellesPage";

export default function Page() {
  const { lignes, lectureSeule, chargement, enCours, onEnregistrer } =
    useDepensesManuellesPage("FACILITES");

  return (
    <SofGrilleMensuellePage
      config={{
        titre: "Facilités",
        description: "Tirages et remboursements (principal / intérêts) — AAE2, AAC, T.",
        remplace: "Principal facilités",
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
