import { SofGrilleMensuellePage } from "@/portails/Sof/components/SofGrilleMensuellePage";
import { useDepensesManuellesPage } from "./useDepensesManuellesPage";

export default function Page() {
  const { lignes, chargement } = useDepensesManuellesPage("IMPUTATIONS");

  return (
    <SofGrilleMensuellePage
      config={{
        titre: "Imputations",
        description:
          "Calculées depuis les grilles manuelles (Dette → Retenues) · codes SROT §6.5.",
        remplace: "« Imputations Dépenses »",
        lignes,
        editable: false,
        chargement,
      }}
    />
  );
}
