import { useNavigate } from "react-router-dom";
import { SofGrilleMensuellePage } from "@/portails/Sof/components/SofGrilleMensuellePage";
import { BandeauSourceDonnees } from "@/portails/Sof/components/BandeauSourceDonnees";
import { useDonneesOracle } from "@/portails/Sof/hooks/useDonneesOracle";
import { useDepensesManuellesPage } from "./useDepensesManuellesPage";

const PRESETS_RCDD = ["ig-rcdd"];

export default function Page() {
  const navigate = useNavigate();
  const { lignes, lectureSeule, chargement, enCours, onEnregistrer, recharger } =
    useDepensesManuellesPage("PERSONNEL");

  const oracle = useDonneesOracle(PRESETS_RCDD, recharger);
  const enChargementPage = chargement || oracle.etat === "chargement";

  return (
    <div className="flex flex-col gap-[18px]">
      <BandeauSourceDonnees
        presets={oracle.presets}
        statutGlobal={oracle.statutGlobal}
        mode={oracle.mode}
        message={oracle.message}
        enChargement={oracle.etat === "chargement"}
        onRafraichir={oracle.rafraichir}
        onRemplacerParOracle={oracle.remplacerParOracle}
        onImporter={() =>
          navigate("/sof/imports/extractions?onglet=ig-recaps&preset=ig-rcdd")
        }
      />
      <SofGrilleMensuellePage
        config={{
          titre: "Solde, MONP et pensions",
          description: "États liquidatifs — codes N, P, O, AF.",
          remplace: "États liquidatifs",
          importLabel: "Importer",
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