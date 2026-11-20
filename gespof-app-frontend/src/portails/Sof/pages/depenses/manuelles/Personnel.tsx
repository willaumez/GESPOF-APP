import { useNavigate } from "react-router-dom";
import { SofGrilleMensuellePage } from "@/portails/Sof/components/SofGrilleMensuellePage";
import { BandeauSourceDonnees } from "@/portails/Sof/components/BandeauSourceDonnees";
import { ExtractionProgress } from "@/portails/Sof/components/recettes-douanieres/ExtractionProgress";
import { SOF_VERT } from "@/portails/Sof/components/SofCards";
import { useDonneesOracle } from "@/portails/Sof/hooks/useDonneesOracle";
import { useDepensesManuellesPage } from "./useDepensesManuellesPage";

const PRESETS_RCDD = ["ig-rcdd"];

export default function Page() {
  const navigate = useNavigate();
  const { lignes, lectureSeule, chargement, enCours, onEnregistrer, recharger } =
    useDepensesManuellesPage("PERSONNEL");

  const oracle = useDonneesOracle(PRESETS_RCDD, recharger);

  return (
    <div className="flex flex-col gap-[18px]">
      <BandeauSourceDonnees
        presets={oracle.presets}
        statutGlobal={oracle.statutGlobal}
        mode={oracle.mode}
        message={oracle.message}
        onRafraichir={oracle.rafraichir}
        onRemplacerParOracle={oracle.remplacerParOracle}
        onImporter={() =>
          navigate("/sof/imports/extractions?onglet=ig-recaps&preset=ig-rcdd")
        }
      />
      {oracle.etat === "chargement" && oracle.progression ? (
        <ExtractionProgress progression={oracle.progression} accent={SOF_VERT} />
      ) : null}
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
    </div>
  );
}