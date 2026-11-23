import { useEffect, useState } from "react";
import { Loader2, Save } from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { CardShell, MONO, tdCls, thCls } from "@/portails/Sof/components/SofCards";
import { requeteApi } from "@/shared/lib/api";
import { usePeriode } from "@/portails/Sof/hooks/PeriodeContext";
import { formatMontant } from "@/shared/lib/format";

const MOIS = [
  "Jan", "Fév", "Mar", "Avr", "Mai", "Juin",
  "Juil", "Aoû", "Sep", "Oct", "Nov", "Déc",
];

export default function Page() {
  const { periodeSof, exerciceSof } = usePeriode();
  const exercice = exerciceSof?.annee ?? periodeSof?.exercice_annee ?? null;
  const [mois, setMois] = useState<Array<{ mois: number; millions: string }>>([]);
  const [cumul, setCumul] = useState("0");
  const [chargement, setChargement] = useState(true);
  const [enCours, setEnCours] = useState(false);

  async function charger(annee: number) {
    setChargement(true);
    try {
      const data = await requeteApi<{
        mois: Array<{ mois: number; millions: string; fcfa: string }>;
        cumul_millions: string;
      }>(`/api/v1/sof/recettes/dgi/drhp?exercice=${annee}`);
      setMois(data.mois.map((m) => ({ mois: m.mois, millions: m.millions })));
      setCumul(data.cumul_millions);
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Chargement impossible.");
    } finally {
      setChargement(false);
    }
  }

  useEffect(() => {
    if (exercice == null) {
      setMois([]);
      setChargement(false);
      return;
    }
    void charger(exercice);
  }, [exercice]);

  async function sauver() {
    if (exercice == null) return;
    setEnCours(true);
    try {
      const data = await requeteApi<{ cumul_millions: string }>(
        "/api/v1/sof/recettes/dgi/drhp",
        {
          method: "PUT",
          body: JSON.stringify({
            exercice,
            lignes: mois.map((m) => ({
              mois: m.mois,
              montant_millions: m.millions,
            })),
          }),
        },
      );
      setCumul(data.cumul_millions);
      toast.success("DRHP enregistré → code 200.");
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Enregistrement impossible.");
    } finally {
      setEnCours(false);
    }
  }

  return (
    <div className="flex flex-col gap-6">
      <SofPageHeader
        title="Montant DRHP du mois"
        description="Rapprochement DRHP → code SROT 200 (à répartir). Ventilation natures désactivée."
        remplace="Lot 14 · E-04"
        actions={
          <button
            type="button"
            disabled={enCours}
            onClick={() => void sauver()}
            className="inline-flex h-10 items-center gap-1.5 rounded-[10px] border border-[#e2e8f0] bg-white px-3.5 text-sm font-medium disabled:opacity-50"
          >
            <Save className="size-4" /> Enregistrer
          </button>
        }
      />
      {chargement ? (
        <div className="flex min-h-[160px] items-center justify-center gap-2 text-[13px] text-[#64748b]">
          <Loader2 size={16} className="animate-spin" /> Chargement…
        </div>
      ) : (
        <CardShell
          title="Montants (millions FCFA)"
          sub={`Cumul ${formatMontant(Number(cumul) || 0)} · réf. nov. 890 221`}
        >
          <table className="w-full border-collapse">
            <thead>
              <tr className="border-b border-[#e2e8f0] bg-[#f8fafc]">
                <th className={thCls}>Mois</th>
                <th className={thCls} style={{ textAlign: "right" }}>
                  DRHP
                </th>
              </tr>
            </thead>
            <tbody>
              {mois.map((m, i) => (
                <tr key={m.mois} className="border-b border-[#f1f5f9]">
                  <td className={tdCls}>{MOIS[m.mois - 1]}</td>
                  <td className={tdCls} style={{ textAlign: "right" }}>
                    <input
                      value={m.millions}
                      onChange={(e) => {
                        const next = [...mois];
                        next[i] = { ...m, millions: e.target.value };
                        setMois(next);
                      }}
                      className="h-8 w-[140px] rounded border border-[#e2e8f0] px-2 text-right text-[13px]"
                      style={{ fontFamily: MONO }}
                    />
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </CardShell>
      )}
    </div>
  );
}
