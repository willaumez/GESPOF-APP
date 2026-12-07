import { useCallback, useEffect, useRef, useState } from "react";
import { Download, Loader2 } from "lucide-react";
import { toast } from "sonner";
import {
  historiqueProductionExecutionDepenses,
  historiqueResumeExecution,
  lancerResumeExecution,
  obtenirProductionResumeExecution,
  telechargerResumeExecutionPdf,
  type ExecDepensesProduction,
  type ResumeExecutionProduction,
} from "@/portails/Sof/api/execution/execution";
import { historiqueRapProductions, type RapProduction } from "@/portails/Sof/api/execution/rapProduction";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofTableZoneChargement } from "@/portails/Sof/components/SofTableChargement";
import { usePeriode } from "@/portails/Sof/hooks/PeriodeContext";
import { useRechargementPendantJobs } from "@/portails/Sof/hooks/useRechargementPendantJobs";
import {
  estAnnulation,
  estProductionTerminee,
  libelleProgression,
  suivreJob,
} from "@/portails/Sof/lib/suivi-job";
import { useAuth } from "@/shared/hooks/use-auth";

/**
 * Résumé PDF §2.3 — productions figées exécution + RAP brut.
 */
export default function Page() {
  const { exerciceSof, dateFinIso } = usePeriode();
  const { hasAnyRole } = useAuth();
  const chef = hasAnyRole(["CHEF_SOF"]);
  const exercice = exerciceSof?.annee ?? new Date().getFullYear();

  const [execProds, setExecProds] = useState<ExecDepensesProduction[]>([]);
  const [rapProds, setRapProds] = useState<RapProduction[]>([]);
  const [histo, setHisto] = useState<ResumeExecutionProduction[]>([]);
  const [execId, setExecId] = useState<number | "">("");
  const [rapId, setRapId] = useState<number | "">("");
  const [inclureRecettes, setInclureRecettes] = useState(false);
  const [variante, setVariante] = useState<"standard" | "titrisation">(
    "titrisation",
  );
  const [loi, setLoi] = useState("LFI");
  const [busy, setBusy] = useState(false);
  const [chargement, setChargement] = useState(true);

  const recharger = useCallback(async () => {
    setChargement(true);
    try {
      const [e, r, h] = await Promise.all([
        historiqueProductionExecutionDepenses(exercice),
        historiqueRapProductions(exercice),
        historiqueResumeExecution(exercice),
      ]);
      const execOk = (e.productions ?? []).filter(
        (p) => p.etat_job === "OK" && p.statut === "ACTIVE",
      );
      const rapOk = (r.productions ?? []).filter(
        (p) => p.etat_job === "OK" && p.type === "BRUT",
      );
      setExecProds(execOk);
      setRapProds(rapOk);
      setHisto(h.productions ?? []);
      if (execOk[0] && execId === "") setExecId(execOk[0].id);
      if (rapOk[0] && rapId === "") setRapId(rapOk[0].id);
    } catch (err) {
      toast.error(
        err instanceof Error ? err.message : "Chargement impossible.",
      );
    } finally {
      setChargement(false);
    }
  }, [exercice, execId, rapId]);

  useEffect(() => {
    void recharger();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [exercice]);

  // Rafraîchissement léger (historique des résumés seul, sans indicateur de chargement).
  const rafraichirHisto = useCallback(async () => {
    try {
      const h = await historiqueResumeExecution(exercice);
      setHisto(h.productions ?? []);
    } catch {
      // le prochain rechargement complet affichera l'erreur
    }
  }, [exercice]);

  // Production lancée puis page quittée : au retour, l'historique se met à jour tout seul.
  useRechargementPendantJobs(histo, rafraichirHisto, !busy);

  // Le suivi s'arrête si on quitte la page ; la production continue côté serveur (worker).
  const suiviRef = useRef<AbortController | null>(null);
  useEffect(() => () => suiviRef.current?.abort(), []);

  const produireDocument = async () => {
    if (!execId || !rapId) return;
    setBusy(true);
    suiviRef.current?.abort();
    const controleur = new AbortController();
    suiviRef.current = controleur;
    let toastId: string | number | undefined;
    try {
      const cree = await lancerResumeExecution({
        exercice,
        date_valeur: dateFinIso ?? `${exercice}-12-31`,
        exec_production_id: Number(execId),
        rap_production_id: Number(rapId),
        options: {
          inclure_recettes: inclureRecettes,
          variante,
          loi,
        },
      });
      void rafraichirHisto();
      toastId = toast.loading(`Résumé : ${libelleProgression(cree)}`);
      const fin = await suivreJob({
        lire: () => obtenirProductionResumeExecution(cree.id),
        estTermine: estProductionTerminee,
        surProgression: (p) =>
          toast.loading(`Résumé : ${libelleProgression(p)}`, { id: toastId }),
        signal: controleur.signal,
      });
      toast.dismiss(toastId);
      if (fin.etat_job === "OK") {
        toast.success("Document produit.");
      } else {
        toast.error(fin.message_job || "Production en échec.");
      }
      void recharger();
    } catch (e) {
      if (toastId !== undefined) toast.dismiss(toastId);
      if (estAnnulation(e)) return; // page quittée : la production continue côté serveur
      toast.error(e instanceof Error ? e.message : "Production impossible.");
    } finally {
      setBusy(false);
    }
  };

  useEffect(() => {
    setVariante(inclureRecettes ? "standard" : "titrisation");
  }, [inclureRecettes]);

  return (
    <div className="flex flex-col gap-6">
      <SofPageHeader
        title="Résumé de l'exécution"
        description="Document PDF (manuel §2.3) à partir d’une production d’exécution et d’un RAP brut à la même date."
        onRecharger={() => void recharger()}
        rechargementEnCours={chargement}
      />

      <SofTableZoneChargement
        chargement={chargement}
        message="Chargement des données…"
      >
      <div className="rounded-xl border border-[#e2e8f0] bg-white p-5 min-h-[160px]">
        <p className="m-0 mb-3 text-[12.5px] text-[#64748b]">
          Date de valeur (topbar) :{" "}
          <strong className="text-[#0f172a]">{dateFinIso ?? "—"}</strong>
        </p>
        <div className="grid gap-4 md:grid-cols-2">
          <label className="flex flex-col gap-1 text-[13px] text-[#334155]">
            Production exécution des dépenses
            <select
              className="h-[44px] rounded-[10px] border-[1.5px] border-[#e2e8f0] px-3"
              value={execId}
              onChange={(e) =>
                setExecId(e.target.value ? Number(e.target.value) : "")
              }
            >
              <option value="">— Choisir —</option>
              {execProds.map((p) => (
                <option key={p.id} value={p.id}>
                  #{p.id} v{p.version} · {p.date_valeur}
                </option>
              ))}
            </select>
            {!chargement && execProds.length === 0 ? (
              <span className="text-[12px] leading-snug text-[#b45309]">
                Aucune production ACTIVE · OK pour {exercice}. Allez dans{" "}
                <strong>Exécution des dépenses</strong> →{" "}
                <strong>Produire la situation</strong>, puis actualisez ici.
              </span>
            ) : null}
          </label>
          <label className="flex flex-col gap-1 text-[13px] text-[#334155]">
            Production RAP brut (même date)
            <select
              className="h-[44px] rounded-[10px] border-[1.5px] border-[#e2e8f0] px-3"
              value={rapId}
              onChange={(e) =>
                setRapId(e.target.value ? Number(e.target.value) : "")
              }
            >
              <option value="">— Choisir —</option>
              {rapProds.map((p) => (
                <option key={p.id} value={p.id}>
                  #{p.id} · {p.date_fin}
                </option>
              ))}
            </select>
            {!chargement && rapProds.length === 0 ? (
              <span className="text-[12px] leading-snug text-[#b45309]">
                Aucun RAP brut OK pour {exercice}. Produisez d’abord un RAP
                brut à la même date de valeur.
              </span>
            ) : null}
          </label>
        </div>

        <div className="mt-4 flex flex-wrap gap-4 text-[13px] text-[#334155]">
          <label className="inline-flex items-center gap-2">
            <input
              type="checkbox"
              checked={inclureRecettes}
              onChange={(e) => setInclureRecettes(e.target.checked)}
            />
            Inclure les recettes budgétaires
          </label>
          <label className="inline-flex items-center gap-2">
            Variante
            <select
              className="h-[36px] rounded-md border border-[#e2e8f0] px-2"
              value={variante}
              onChange={(e) =>
                setVariante(e.target.value as "standard" | "titrisation")
              }
            >
              <option value="standard">Standard</option>
              <option value="titrisation">Titrisation</option>
            </select>
          </label>
          <label className="inline-flex items-center gap-2">
            Loi
            <select
              className="h-[36px] rounded-md border border-[#e2e8f0] px-2"
              value={loi}
              onChange={(e) => setLoi(e.target.value)}
            >
              <option value="LFI">LFI</option>
              <option value="LFR">LFR</option>
            </select>
          </label>
        </div>

        {chef ? (
          <button
            type="button"
            disabled={busy || !execId || !rapId}
            className="mt-5 inline-flex h-[44px] items-center gap-2 rounded-[10px] px-5 text-[14px] font-semibold text-white disabled:opacity-50"
            style={{
              background: "linear-gradient(180deg, #2a7f62 0%, #1e6650 100%)",
            }}
            onClick={() => void produireDocument()}
          >
            {busy ? <Loader2 className="size-4 animate-spin" /> : null}
            Produire le document
          </button>
        ) : null}
      </div>
      </SofTableZoneChargement>

      <div className="rounded-xl border border-[#e2e8f0] bg-white px-4 py-3">
        <p className="m-0 mb-2 text-[12.5px] font-semibold text-[#0f172a]">
          Historique
        </p>
        {histo.length === 0 ? (
          <p className="m-0 text-[13px] text-[#64748b]">Aucune production.</p>
        ) : (
          <ul className="m-0 list-none space-y-1.5 p-0">
            {histo.map((p) => (
              <li
                key={p.id}
                className="flex flex-wrap items-center justify-between gap-2 text-[12.5px] text-[#475569]"
              >
                <span>
                  v{p.version} · {p.date_valeur} · {p.etat_job} ·{" "}
                  {(p.options?.variante as string) ?? "—"}
                </span>
                {p.fichier_pdf && p.etat_job === "OK" ? (
                  <button
                    type="button"
                    className="inline-flex items-center gap-1 text-[#1e6650] underline"
                    onClick={() => {
                      telechargerResumeExecutionPdf(p.id).catch((e) =>
                        toast.error(
                          e instanceof Error
                            ? e.message
                            : "Téléchargement impossible.",
                        ),
                      );
                    }}
                  >
                    <Download className="size-3.5" /> PDF
                  </button>
                ) : null}
              </li>
            ))}
          </ul>
        )}
      </div>
    </div>
  );
}
