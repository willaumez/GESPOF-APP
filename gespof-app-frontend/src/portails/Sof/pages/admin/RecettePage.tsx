import { useCallback, useEffect, useState } from "react";
import { Loader2, Play, RefreshCw } from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { CardShell, MONO, tdCls, thCls } from "@/portails/Sof/components/SofCards";
import { requeteApi } from "@/shared/lib/api";

type EcartRow = {
  etat: string;
  ligne: string;
  colonne: string;
  attendu: string;
  obtenu: string;
  ecart: string;
  accepte: string;
  motif: string;
};

type RapportPayload = {
  existe: boolean;
  rapport_md?: string;
  ecarts?: EcartRow[];
  meta?: { exercice: number; jusqu_a: number };
};

/**
 * Lot 16 — page admin Recette (dernier rapport + écarts).
 */
export default function RecettePage() {
  const [data, setData] = useState<RapportPayload | null>(null);
  const [chargement, setChargement] = useState(true);
  const [enCours, setEnCours] = useState(false);

  const charger = useCallback(async () => {
    setChargement(true);
    try {
      const res = await requeteApi<RapportPayload>(
        "/api/v1/sof/recette?exercice=2025&jusqu_a=11",
      );
      setData(res);
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Chargement impossible.");
    } finally {
      setChargement(false);
    }
  }, []);

  useEffect(() => {
    void charger();
  }, [charger]);

  async function relancer() {
    setEnCours(true);
    try {
      await requeteApi("/api/v1/sof/recette/rejouer", {
        method: "POST",
        body: JSON.stringify({
          exercice: 2025,
          jusqu_a: 11,
          mode: "criteres",
        }),
      });
      toast.success("Recette relancée.");
      await charger();
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Échec de la recette.");
    } finally {
      setEnCours(false);
    }
  }

  const ecarts = data?.ecarts ?? [];
  const nonAcceptes = ecarts.filter((e) => e.accepte === "non");

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Recette 2025"
        description="Harnais de comparaison GESPOF ↔ classeur (lot 16). Réservé Chef SOF."
        remplace="sof:recette:rejouer"
        actions={
          <div className="flex flex-wrap gap-2">
            <button
              type="button"
              onClick={() => void charger()}
              disabled={chargement}
              className="inline-flex h-[38px] items-center gap-2 rounded-md border border-[#cbd5e1] bg-white px-3.5 text-[13.5px] font-semibold text-[#0f172a]"
            >
              {chargement ? <Loader2 size={16} className="animate-spin" /> : <RefreshCw size={16} />}
              Rafraîchir
            </button>
            <button
              type="button"
              onClick={() => void relancer()}
              disabled={enCours}
              className="inline-flex h-[38px] items-center gap-2 rounded-md px-3.5 text-[13.5px] font-semibold text-white"
              style={{ background: "#2a7f62" }}
            >
              {enCours ? <Loader2 size={16} className="animate-spin" /> : <Play size={16} />}
              Relancer (critères)
            </button>
          </div>
        }
      />

      {!data?.existe ? (
        <CardShell title="Aucun rapport" sub="Lancer sof:recette:rejouer ou le bouton Relancer.">
          <p className="text-[13px] text-[#64748b]">
            Ventilation DGI hors périmètre tant que le Suivi xlsm n’est pas fourni.
          </p>
        </CardShell>
      ) : (
        <>
          <CardShell
            title="Dernier rapport"
            sub={`Exercice ${data.meta?.exercice ?? 2025} · jusqu’à ${data.meta?.jusqu_a ?? 11}`}
          >
            <pre
              className="max-h-[320px] overflow-auto whitespace-pre-wrap rounded-md border border-[#e2e8f0] bg-[#f8fafc] p-3 text-[12.5px] text-[#0f172a]"
              style={{ fontFamily: MONO }}
            >
              {data.rapport_md}
            </pre>
          </CardShell>

          <CardShell
            title="Écarts"
            sub={
              nonAcceptes.length === 0
                ? `${ecarts.length} ligne(s) · aucun écart bloquant`
                : `${nonAcceptes.length} écart(s) non accepté(s)`
            }
          >
            <div className="overflow-x-auto">
              <table className="w-full min-w-[720px] border-collapse">
                <thead>
                  <tr className="border-b border-[#e2e8f0] text-left">
                    <th className={thCls}>État</th>
                    <th className={thCls}>Ligne</th>
                    <th className={thCls}>Attendu</th>
                    <th className={thCls}>Obtenu</th>
                    <th className={thCls}>Écart</th>
                    <th className={thCls}>Accepté</th>
                    <th className={thCls}>Motif</th>
                  </tr>
                </thead>
                <tbody>
                  {ecarts.map((e, i) => (
                    <tr
                      key={`${e.etat}-${e.ligne}-${i}`}
                      className="border-b border-[#f1f5f9]"
                      style={
                        e.accepte === "non"
                          ? { background: "rgba(220,38,38,0.06)" }
                          : undefined
                      }
                    >
                      <td className={tdCls}>{e.etat}</td>
                      <td className={tdCls}>{e.ligne}</td>
                      <td className={tdCls} style={{ fontFamily: MONO, textAlign: "right" }}>
                        {e.attendu}
                      </td>
                      <td className={tdCls} style={{ fontFamily: MONO, textAlign: "right" }}>
                        {e.obtenu}
                      </td>
                      <td className={tdCls} style={{ fontFamily: MONO, textAlign: "right" }}>
                        {e.ecart}
                      </td>
                      <td className={tdCls}>{e.accepte}</td>
                      <td className={tdCls}>{e.motif}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </CardShell>
        </>
      )}
    </div>
  );
}
