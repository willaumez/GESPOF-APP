import { useState } from "react";
import { useSearchParams } from "react-router-dom";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofUniteSeg } from "@/portails/Sof/components/SofUniteSeg";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import type { UniteMontant } from "@/portails/Sof/lib/unite-montant";
import { EtatSrotSens, ExportCorrespondants } from "@/portails/Sof/components/recettes-correspondants/EtatSrot";
import { BarreOnglets } from "@/portails/Sof/components/traitement-recettes/elements";

const ONGLETS = [
  { id: "recettes", libelle: "Recettes" },
  { id: "depenses", libelle: "Dépenses" },
] as const;

/** Recettes › Correspondants › Correspondants et SROT : lignes SROT par mois, pour les deux sens. */
export default function CorrespondantsSrot() {
  const contexte = useContexteRequetesSof();
  const [parametres, setParametres] = useSearchParams();
  const [unite, setUnite] = useState<UniteMontant>("M");
  const onglet = parametres.get("onglet") === "depenses" ? "depenses" : "recettes";

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Correspondants et SROT"
        description={`Exercice ${contexte.fin?.slice(0, 4) ?? "…"} : montants des correspondants reportés dans la SROT, et ceux qui restent en dehors.`}
        actions={<ExportCorrespondants contexte={contexte} />}
        onglets={
          <BarreOnglets
            nom="Sens"
            onglets={ONGLETS}
            actif={onglet}
            onChange={(id) => {
              const p = new URLSearchParams(parametres);
              p.set("onglet", id);
              setParametres(p, { replace: true });
            }}
            fin={<SofUniteSeg value={unite} onChange={setUnite} />}
          />
        }
      />
      <div role="tabpanel">
        <EtatSrotSens key={onglet} contexte={contexte} sens={onglet === "depenses" ? "DEPENSE" : "RECETTE"} unite={unite} />
      </div>
    </div>
  );
}
