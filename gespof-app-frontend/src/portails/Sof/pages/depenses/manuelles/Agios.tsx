import { SofGrilleMensuellePage } from "@/portails/Sof/components/SofGrilleMensuellePage";
import { useDepensesManuellesPage } from "./useDepensesManuellesPage";

export default function Page() {
  const { lignes, lectureSeule, chargement, enCours, onEnregistrer } =
    useDepensesManuellesPage("AGIOS");

  return (
    <SofGrilleMensuellePage
      config={{
        titre: "Agios et frais bancaires",
        description: "Agios, frais et gains/pertes de change — total Dette Trésor (T).",
        remplace: "Agios",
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
