import { useState } from "react";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Loader2, RefreshCw, TriangleAlert } from "lucide-react";
import { toast } from "sonner";
import { recalculerDepensesAutomatisees } from "@/portails/Sof/api/depenses/depenses-automatisees";
import { clesFlechage } from "@/portails/Sof/api/referentiels/keys";
import { optionsImpactFlechage } from "@/portails/Sof/api/referentiels/queries";

/**
 * Après une publication : périodes ouvertes fléchées avec une version antérieure des règles ;
 * « Recalculer » (Chef SOF) relance les pages Dépenses concernées.
 */
export function BandeauImpact({ estChef }: { estChef: boolean }) {
  const queryClient = useQueryClient();
  const impact = useQuery(optionsImpactFlechage());
  const [recalcul, setRecalcul] = useState(false);
  const donnees = impact.data;
  if (!donnees || donnees.nombre_periodes === 0) return null;

  async function recalculer() {
    if (!donnees) return;
    const travaux = donnees.periodes.flatMap((p) =>
      p.pages.filter((pg) => pg.page !== null).map((pg) => ({ periode: p.periode, page: pg.page! })),
    );
    const uniques = travaux.filter(
      (t, i) => travaux.findIndex((u) => u.periode.id === t.periode.id && u.page === t.page) === i,
    );
    setRecalcul(true);
    try {
      for (const t of uniques) {
        await recalculerDepensesAutomatisees(t.page, t.periode.id);
      }
      toast.success(`${uniques.length} page${uniques.length > 1 ? "s" : ""} recalculée${uniques.length > 1 ? "s" : ""}.`);
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Recalcul impossible.");
    } finally {
      setRecalcul(false);
      void queryClient.invalidateQueries({ queryKey: clesFlechage.impact() });
    }
  }

  const n = donnees.nombre_periodes;
  return (
    <div
      role="status"
      aria-label="Périodes à recalculer"
      className="flex flex-wrap items-center justify-between gap-3 rounded-lg border px-4 py-3 text-[13.5px]"
      style={{ background: "#fff7ed", borderColor: "#fed7aa", color: "#9a3412" }}
    >
      <span className="flex items-center gap-2">
        <TriangleAlert size={16} />
        {n} période{n > 1 ? "s ont" : " a"} été fléchée{n > 1 ? "s" : ""} avec des règles plus anciennes (
        {donnees.periodes.map((p) => `${String(p.periode.mois).padStart(2, "0")}/${p.periode.annee}`).join(", ")}).
      </span>
      {estChef ? (
        <button
          type="button"
          onClick={() => void recalculer()}
          disabled={recalcul}
          className="inline-flex h-8 items-center gap-1.5 rounded-md border border-[#fdba74] bg-white px-3 text-[12.5px] font-semibold text-[#9a3412] disabled:opacity-50"
        >
          {recalcul ? <Loader2 size={13} className="animate-spin" /> : <RefreshCw size={13} />}
          Recalculer
        </button>
      ) : null}
    </div>
  );
}
