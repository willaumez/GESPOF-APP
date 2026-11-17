import { SofGrilleMensuellePage } from "@/portails/Sof/components/SofGrilleMensuellePage";
import { useDepensesManuellesPage } from "./useDepensesManuellesPage";

export default function Page() {
  const { lignes, lectureSeule, chargement, enCours, onEnregistrer } =
    useDepensesManuellesPage("FACILITES_AGIOS");

  return (
    <SofGrilleMensuellePage
      config={{
        titre: "Facilités et agios",
        description: "Import SCR, complété à la main — AAE2, AAC, T.",
        remplace: "Principal facilités / Agios",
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
