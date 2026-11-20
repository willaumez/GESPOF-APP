import { useEffect, useState } from "react";
import { Download, Loader2 } from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import {
  CardShell,
  MONO,
  tdCls,
  thCls,
} from "@/portails/Sof/components/SofCards";
import {
  listerPublications,
  telechargerExportPeriode,
  type PublicationSrot,
} from "@/portails/Sof/api/validation";
import { usePeriode } from "@/portails/Sof/hooks/PeriodeContext";

function dateHeure(iso: string): string {
  try {
    return new Date(iso).toLocaleString("fr-FR");
  } catch {
    return iso;
  }
}

export default function Publications() {
  const { periodeSof, exerciceSof } = usePeriode();
  const [pubs, setPubs] = useState<PublicationSrot[]>([]);
  const [chargement, setChargement] = useState(true);

  useEffect(() => {
    setChargement(true);
    listerPublications({
      exercice: exerciceSof?.annee,
      periodeId: periodeSof?.id,
    })
      .then((r) => setPubs(r.publications ?? []))
      .catch((e) => {
        toast.error(e instanceof Error ? e.message : "Chargement impossible.");
        setPubs([]);
      })
      .finally(() => setChargement(false));
  }, [exerciceSof?.annee, periodeSof?.id]);

  async function telecharger(p: PublicationSrot, format: "pdf" | "xlsx") {
    try {
      await telechargerExportPeriode(p.periode_id, format);
      toast.success(`Export ${format.toUpperCase()} téléchargé.`);
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Téléchargement impossible.");
    }
  }

  return (
    <div className="flex flex-col gap-6">
      <SofPageHeader
        title="Publications"
        description="Versions figées de la SROT : PDF Dompdf et export xlsx."
        remplace="SPEC §9 · lot 10"
      />

      <CardShell title="Versions publiées" sub={`${pubs.length} publication(s)`}>
        {chargement ? (
          <div className="flex min-h-[120px] items-center justify-center gap-2 text-[13px] text-[#64748b]">
            <Loader2 size={16} className="animate-spin" /> Chargement…
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full min-w-[640px] border-collapse">
              <thead>
                <tr className="border-b border-[#e2e8f0] bg-[#f8fafc]">
                  <th className={thCls} style={{ textAlign: "left" }}>
                    Libellé
                  </th>
                  <th className={thCls} style={{ textAlign: "left" }}>
                    Version
                  </th>
                  <th className={thCls} style={{ textAlign: "left" }}>
                    Publié le
                  </th>
                  <th className={thCls} style={{ textAlign: "left" }}>
                    Auteur
                  </th>
                  <th className={thCls} />
                </tr>
              </thead>
              <tbody>
                {pubs.length === 0 ? (
                  <tr>
                    <td
                      colSpan={5}
                      className={`${tdCls} text-center text-[#64748b]`}
                    >
                      Aucune publication.
                    </td>
                  </tr>
                ) : (
                  pubs.map((p) => (
                    <tr key={p.id} className="border-b border-[#f1f5f9]">
                      <td className={tdCls}>{p.libelle}</td>
                      <td className={tdCls} style={{ fontFamily: MONO }}>
                        v{p.version}
                      </td>
                      <td className={tdCls} style={{ fontFamily: MONO }}>
                        {dateHeure(p.publie_le)}
                      </td>
                      <td className={tdCls}>{p.publie_par ?? "—"}</td>
                      <td className={tdCls} style={{ textAlign: "right" }}>
                        <div className="flex justify-end gap-2">
                          <button
                            type="button"
                            onClick={() => void telecharger(p, "pdf")}
                            className="inline-flex h-8 items-center gap-1 rounded-[6px] border border-[#e2e8f0] bg-white px-2.5 text-xs font-semibold text-[#334155]"
                          >
                            <Download size={14} /> PDF
                          </button>
                          <button
                            type="button"
                            onClick={() => void telecharger(p, "xlsx")}
                            className="inline-flex h-8 items-center gap-1 rounded-[6px] border border-[#e2e8f0] bg-white px-2.5 text-xs font-semibold text-[#334155]"
                          >
                            <Download size={14} /> XLSX
                          </button>
                        </div>
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
        )}
      </CardShell>
    </div>
  );
}
