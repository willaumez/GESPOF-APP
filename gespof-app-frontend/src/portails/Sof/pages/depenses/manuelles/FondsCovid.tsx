import { SofGrilleMensuellePage } from "@/portails/Sof/components/SofGrilleMensuellePage";
import { useDepensesManuellesPage } from "./useDepensesManuellesPage";

export default function Page() {
  const { lignes, lectureSeule, chargement, enCours, onEnregistrer } =
    useDepensesManuellesPage("FONDS_COVID");

  return (
    <SofGrilleMensuellePage
      config={{
        titre: "Fonds COVID-19",
        description: "Riposte (AO2) et Solidarité (AO3).",
        remplace: "« Riposte », « Solidarité »",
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
