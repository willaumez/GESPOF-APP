import { useNavigate } from "react-router-dom";
import { BandeauRechargerDonnees } from "@/portails/Sof/components/BandeauRechargerDonnees";
import { SofGrilleMensuellePage } from "@/portails/Sof/components/SofGrilleMensuellePage";
import {
  sofPageEnChargement,
  useDonneesOracle,
} from "@/portails/Sof/hooks/useDonneesOracle";
import { useDepensesManuellesPage } from "./useDepensesManuellesPage";

const PRESETS_RCDD = ["ig-rcdd"];

export default function Page() {
  const navigate = useNavigate();
  const { lignes, lectureSeule, chargement, enCours, onEnregistrer, recharger } =
    useDepensesManuellesPage("PERSONNEL");

  const oracle = useDonneesOracle(PRESETS_RCDD, recharger);
  const enChargementPage = sofPageEnChargement(
    oracle.enChargement,
    chargement,
    !chargement || lignes.length > 0,
  );

  return (
    <div className="flex flex-col gap-[18px]">
      <BandeauRechargerDonnees
        onRecharger={() => oracle.recharger()}
        enCours={oracle.enChargement}
        synchroEnCours={oracle.synchroEnCours}
        extraitLe={oracle.extraitLe}
        message={oracle.message}
      />
      <SofGrilleMensuellePage
        config={{
          titre: "Solde, MONP et pensions",
          description: "États liquidatifs — codes N, P, O, AF.",
          remplace: "États liquidatifs",
          importLabel: "Importer un fichier",
          onImporter: () =>
            navigate(
              "/sof/imports/extractions?onglet=ig-recaps&preset=ig-rcdd",
            ),
          lignes,
          editable: !lectureSeule,
          chargement: enChargementPage,
          enCours,
          onEnregistrer,
        }}
      />
    </div>
  );
}
