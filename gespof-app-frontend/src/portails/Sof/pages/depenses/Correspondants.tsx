import { useState } from "react";
import { Link } from "react-router-dom";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofUniteSeg } from "@/portails/Sof/components/SofUniteSeg";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import type { UniteMontant } from "@/portails/Sof/lib/unite-montant";
import { EtatSrotSens, ExportCorrespondants } from "@/portails/Sof/components/recettes-correspondants/EtatSrot";
import { TRAITEMENT } from "@/portails/Sof/components/recettes-correspondants/commun";
import { BOUTON } from "@/portails/Sof/components/traitement-recettes/styles";

/** Dépenses › Correspondants : les dépenses de « Correspondants et SROT », sans calcul propre. */
export default function CorrespondantsDepenses() {
  const contexte = useContexteRequetesSof();
  const [unite, setUnite] = useState<UniteMontant>("M");

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Correspondants"
        description={`Exercice ${contexte.fin?.slice(0, 4) ?? "…"} : dépenses des correspondants, calculées avec les recettes dans le traitement du mois.`}
        actions={
          <div className="flex flex-wrap items-end gap-3">
            <SofUniteSeg value={unite} onChange={setUnite} />
            <ExportCorrespondants contexte={contexte} sens="DEPENSE" />
            <Link className={BOUTON} to={TRAITEMENT}>
              Traitement du mois
            </Link>
          </div>
        }
      />
      <EtatSrotSens contexte={contexte} sens="DEPENSE" unite={unite} />
    </div>
  );
}
