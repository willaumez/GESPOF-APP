import { useEffect, useState } from "react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { CardShell, tdCls, thCls } from "@/portails/Sof/components/SofCards";
import { SofTableZoneChargement } from "@/portails/Sof/components/SofTableChargement";
import { usePeriode } from "@/portails/Sof/hooks/PeriodeContext";
import { requeteApi } from "@/shared/lib/api";

type RefEtat = { code: string; libelle: string; etat: string };

type Assistant = {
  exercice: number;
  exercice_existe: boolean;
  annee2: number;
  prefixe_ad: number;
  nb_periodes: number;
  referentiels: RefEtat[];
  pret: boolean;
  manque: string[];
  bloque_publication_janvier: boolean;
  message: string;
};

/** Lot 17 — assistant d'ouverture N+1. */
export default function AssistantOuverture() {
  const { exerciceSof } = usePeriode();
  const annee = (exerciceSof?.annee ?? 2025) + (exerciceSof?.ouvert ? 1 : 0);
  const [data, setData] = useState<Assistant | null>(null);
  const [chargement, setChargement] = useState(true);

  useEffect(() => {
    setChargement(true);
    requeteApi<Assistant>(`/api/v1/sof/referentiel/exercices/${annee}/assistant-ouverture`)
      .then(setData)
      .catch((e) =>
        toast.error(e instanceof Error ? e.message : "Assistant indisponible."),
      )
      .finally(() => setChargement(false));
  }, [annee]);

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title={`Ouverture ${annee}`}
        description="Assistant lot 17 — périodes, paramètres dérivés, référentiels propres à l’exercice."
        remplace="sof:exercice:ouvrir"
      />

      <SofTableZoneChargement chargement={chargement}>
        <div className="flex min-h-[160px] flex-col gap-[18px]">
          {data ? (
            <>
              <CardShell title="Paramètres dérivés" sub="Jamais saisis — issus de l’exercice">
                <p className="text-[13px] text-[#0f172a]">
                  @annee2 = <strong>{data.annee2}</strong> · @prefixe_ad ={" "}
                  <strong>{data.prefixe_ad}</strong> · périodes ={" "}
                  <strong>{data.nb_periodes}/12</strong>
                </p>
                <p className="mt-2 text-[12.5px] text-[#64748b]">{data.message}</p>
              </CardShell>

              <CardShell
                title="Référentiels propres à l’exercice"
                sub={data.pret ? "Socle prêt" : "Compléter avant publication de janvier"}
              >
                <table className="w-full border-collapse">
                  <thead>
                    <tr className="border-b border-[#e2e8f0] text-left">
                      <th className={thCls}>Référentiel</th>
                      <th className={thCls}>État</th>
                    </tr>
                  </thead>
                  <tbody>
                    {data.referentiels.map((r) => (
                      <tr key={r.code} className="border-b border-[#f1f5f9]">
                        <td className={tdCls}>{r.libelle}</td>
                        <td className={tdCls}>{r.etat === "a_saisir" ? "À saisir" : r.etat}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </CardShell>
            </>
          ) : null}
        </div>
      </SofTableZoneChargement>
    </div>
  );
}
