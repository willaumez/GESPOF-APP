import { SofGrilleMensuellePage } from "@/portails/Sof/components/SofGrilleMensuellePage";
import { useDepensesManuellesPage } from "./useDepensesManuellesPage";

export default function Page() {
  const { lignes, lectureSeule, chargement, enCours, onEnregistrer } =
    useDepensesManuellesPage("FONDS_COVID");

  return (
    <SofGrilleMensuellePage
      config={{
        titre: "Fonds COVID-19",
        description:
          "Cellules Riposte C55/C30 et Solidarité C28/C36 → codes AO2 / AO3.",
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
