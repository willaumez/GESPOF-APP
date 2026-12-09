import { useCallback, useEffect, useRef, useState } from "react";
import {
  AlertTriangle,
  ArrowLeft,
  CheckCircle2,
  Download,
  ExternalLink,
  FileSpreadsheet,
  Loader2,
  Settings2,
  Trash2,
} from "lucide-react";
import { Link } from "react-router-dom";
import { toast } from "sonner";
import {
  afficherValeurRap,
  formaterValeurRapApercu,
  ordreCleRap,
  ParametresRapDialog,
} from "@/portails/Sof/components/ParametresRapDialog";
import {
  ApercuClasseurRapDialog,
  BoutonApercuClasseur,
} from "@/portails/Sof/components/execution/ApercuClasseurRapDialog";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofChargement } from "@/portails/Sof/components/SofTableChargement";
import type { RapParametreItem } from "@/portails/Sof/api/parametrage/parametrage";
import {
  apercuMiseEnPageRap,
  historiqueRapProductions,
  lancerEtatBrutRap,
  lancerEtatFinalRap,
  obtenirEtape1RapProduction,
  obtenirRapProduction,
  supprimerRapProduction,
  telechargerRapProduction,
  type RapProduction,
} from "@/portails/Sof/api/execution/rapProduction";
import { usePeriode } from "@/portails/Sof/hooks/PeriodeContext";
import { useRechargementPendantJobs } from "@/portails/Sof/hooks/useRechargementPendantJobs";
import {
  estAnnulation,
  estProductionTerminee,
  libelleProgression,
  suivreJob,
} from "@/portails/Sof/lib/suivi-job";
import { useAuth } from "@/shared/hooks/use-auth";
import { formatMontant } from "@/shared/lib/format";
import { cn } from "@/shared/lib/utils";
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from "@/shared/components/ui/alert-dialog";

const SOF = "#2a7f62";
const ETAPES = [
  "Données et paramètres",
  "État brut",
  "Mise en page",
  "État final",
] as const;

function formaterInstant(iso: unknown): string {
  if (typeof iso !== "string" || !iso) return "—";
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return iso;
  return d.toLocaleString("fr-FR", {
    day: "2-digit",
    month: "2-digit",
    year: "numeric",
    hour: "2-digit",
    minute: "2-digit",
  });
}

export default function ProductionRap() {
  const { exerciceSof, dateDebutIso, dateFinIso } = usePeriode();
  const exerciceAnnee = exerciceSof?.annee ?? new Date().getFullYear();
  const { hasAnyRole } = useAuth();
  const chef = hasAnyRole(["CHEF_SOF"]);
  const [etape, setEtape] = useState(0);
  const [etape1, setEtape1] = useState<Record<string, unknown> | null>(null);
  const [chargementDonnees, setChargementDonnees] = useState(true);
  const [brut, setBrut] = useState<RapProduction | null>(null);
  const [finalProd, setFinalProd] = useState<RapProduction | null>(null);
  const [mep, setMep] = useState<Record<string, unknown> | null>(null);
  const [p16, setP16] = useState(true);
  const [histo, setHisto] = useState<RapProduction[]>([]);
  const [chargementHisto, setChargementHisto] = useState(true);
  const [busy, setBusy] = useState(false);
  const [dialogParams, setDialogParams] = useState(false);
  const [telechargementId, setTelechargementId] = useState<number | null>(null);
  const [apercuProd, setApercuProd] = useState<RapProduction | null>(null);
  const [suppressionProd, setSuppressionProd] = useState<RapProduction | null>(
    null,
  );
  const [suppressionEnCours, setSuppressionEnCours] = useState(false);

  const chargerEtape1 = useCallback(async () => {
    setChargementDonnees(true);
    setEtape1(null);
    try {
      const res = await obtenirEtape1RapProduction();
      setEtape1(res);
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Étape 1 impossible");
    } finally {
      setChargementDonnees(false);
    }
  }, []);

  const chargerHisto = useCallback(
    async (silencieux = false) => {
      if (!silencieux) setChargementHisto(true);
      try {
        const res = await historiqueRapProductions(exerciceAnnee);
        setHisto(res.productions ?? []);
      } catch {
        if (!silencieux) setHisto([]);
      } finally {
        if (!silencieux) setChargementHisto(false);
      }
    },
    [exerciceAnnee],
  );
  const rafraichirHistoSilencieux = useCallback(
    () => chargerHisto(true),
    [chargerHisto],
  );

  useEffect(() => {
    void chargerEtape1();
    void chargerHisto();
  }, [chargerEtape1, chargerHisto, dateDebutIso, dateFinIso]);

  // Production lancée puis page quittée : au retour, l'historique se met à jour tout seul.
  useRechargementPendantJobs(histo, rafraichirHistoSilencieux, !busy);

  // Le suivi s'arrête si on quitte la page ; la production continue côté serveur (worker).
  const suiviRef = useRef<AbortController | null>(null);
  useEffect(() => () => suiviRef.current?.abort(), []);

  const suivreProduction = async (
    id: number,
    libelle: string,
  ): Promise<RapProduction> => {
    suiviRef.current?.abort();
    const controleur = new AbortController();
    suiviRef.current = controleur;
    const toastId = toast.loading(`${libelle} : en file d’attente…`);
    try {
      return await suivreJob({
        lire: () => obtenirRapProduction(id),
        estTermine: estProductionTerminee,
        surProgression: (p) =>
          toast.loading(`${libelle} : ${libelleProgression(p)}`, { id: toastId }),
        signal: controleur.signal,
      });
    } finally {
      toast.dismiss(toastId);
    }
  };

  const onProduireBrut = async () => {
    if (!chef) return;
    setBusy(true);
    try {
      const cree = await lancerEtatBrutRap();
      const done = await suivreProduction(cree.id, "État brut");
      setBrut(done);
      if (done.etat_job === "OK") {
        toast.success(done.message_job ?? "État brut produit");
        setEtape(2);
        const a = await apercuMiseEnPageRap(done.id);
        setMep(a);
        setP16(
          Boolean(
            (a.parametres_mise_en_page as { P16?: boolean })?.P16 ?? true,
          ),
        );
      } else {
        toast.error((done.erreurs ?? [done.message_job]).join(" · "));
      }
      void chargerHisto();
    } catch (e) {
      if (estAnnulation(e)) return; // page quittée : la production continue côté serveur
      toast.error(e instanceof Error ? e.message : "Échec production brut");
    } finally {
      setBusy(false);
    }
  };

  const onTelecharger = async (p: Pick<RapProduction, "id" | "type">) => {
    setTelechargementId(p.id);
    try {
      await telechargerRapProduction(p.id, p.type);
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Téléchargement impossible");
    } finally {
      setTelechargementId(null);
    }
  };

  const onConfirmerSuppression = async () => {
    if (!suppressionProd || !chef) return;
    setSuppressionEnCours(true);
    try {
      const res = await supprimerRapProduction(suppressionProd.id);
      toast.success(
        `${res.type} v${res.version} supprimée` +
          (res.fichier_supprime ? " (fichier inclus)" : ""),
      );
      if (brut?.id === suppressionProd.id) setBrut(null);
      if (finalProd?.id === suppressionProd.id) setFinalProd(null);
      if (apercuProd?.id === suppressionProd.id) setApercuProd(null);
      setSuppressionProd(null);
      void chargerHisto();
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Suppression impossible");
    } finally {
      setSuppressionEnCours(false);
    }
  };

  const onProduireFinal = async () => {
    if (!chef || !brut) return;
    setBusy(true);
    try {
      const cree = await lancerEtatFinalRap(brut.id, { P16: p16 });
      const done = await suivreProduction(cree.id, "État final");
      setFinalProd(done);
      if (done.etat_job === "OK") {
        toast.success(done.message_job ?? "État final produit");
        setEtape(3);
      } else {
        toast.error((done.erreurs ?? [done.message_job]).join(" · "));
      }
      void chargerHisto();
    } catch (e) {
      if (estAnnulation(e)) return; // page quittée : la production continue côté serveur
      toast.error(e instanceof Error ? e.message : "Échec état final");
    } finally {
      setBusy(false);
    }
  };

  const bop = (etape1?.bop ?? {}) as Record<string, unknown>;
  const cdel = (etape1?.cdel ?? {}) as Record<string, unknown>;
  const avant = (etape1?.avant_bop ?? {}) as Record<string, unknown>;
  const params = (etape1?.parametres ?? {}) as {
    parametres?: RapParametreItem[];
  };
  const listeParams = params.parametres ?? [];
  const paramsModifies = listeParams.filter((p) => p.modifie);
  const peutContinuer = Boolean(etape1?.peut_continuer);
  const bloqueurs = (etape1?.bloqueurs as string[]) ?? [];

  return (
    <div className="flex flex-col gap-[18px]">
      <Link
        to="/sof/execution/rap"
        className="inline-flex w-fit items-center gap-1.5 text-[13px] font-medium text-[#1e6650] hover:underline"
      >
        <ArrowLeft size={14} />
        Situation des RAP
      </Link>

      <SofPageHeader
        title="Production de la situation des RAP"
        description="Quatre étapes — dates = plage topbar · lecture Oracle directe · sauvegarde versionnée."
      />

      <div className="rounded-lg border border-[#fde68a] bg-[#fffbeb] px-4 py-3 text-sm text-[#92400e]">
        Début d&apos;émission = début de la plage de la topbar
        {dateDebutIso && dateFinIso ? ` (${dateDebutIso} → ${dateFinIso})` : ""}
        .
      </div>

      <div className="flex flex-wrap gap-2">
        {ETAPES.map((label, i) => (
          <button
            key={label}
            type="button"
            disabled={i > etape}
            onClick={() => setEtape(i)}
            className={cn(
              "rounded-lg border px-3 py-2 text-[13px] font-medium",
              i === etape
                ? "border-transparent text-white"
                : i < etape
                  ? "border-[#86efac] bg-[#f0fdf4] text-[#166534]"
                  : "border-[#e2e8f0] bg-white text-[#94a3b8]",
            )}
            style={i === etape ? { background: SOF } : undefined}
          >
            {i + 1}. {label}
          </button>
        ))}
      </div>

      {etape === 0 && (
        <div className="space-y-5 rounded-[10px] border border-[#e2e8f0] bg-white p-5">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <div>
              <h3 className="text-[15px] font-semibold text-[#0f172a]">
                Données sources
              </h3>
              <p className="mt-0.5 text-[12px] text-[#64748b]">
                Lecture Oracle / dépôts pour la plage topbar — requis avant
                production.
              </p>
            </div>
            {!chargementDonnees && etape1 && (
              <button
                type="button"
                onClick={() => void chargerEtape1()}
                className="inline-flex h-9 items-center gap-1.5 rounded-md border border-[#cbd5e1] bg-white px-3 text-[12px] font-medium text-[#334155] hover:bg-[#f8fafc]"
              >
                Actualiser
              </button>
            )}
          </div>

          {chargementDonnees ? (
            <SofChargement
              minHeight={220}
              message="Chargement des données…"
            />
          ) : !etape1 ? (
            <div className="flex min-h-[180px] flex-col items-center justify-center gap-3 rounded-[10px] border border-[#fecaca] bg-[#fef2f2] px-6 py-8 text-center">
              <AlertTriangle size={22} className="text-[#dc2626]" />
              <p className="text-[14px] font-medium text-[#0f172a]">
                Impossible de charger les sources
              </p>
              <button
                type="button"
                onClick={() => void chargerEtape1()}
                className="rounded-md border border-[#cbd5e1] bg-white px-3 py-1.5 text-[12px] font-medium text-[#334155] hover:bg-[#f8fafc]"
              >
                Réessayer
              </button>
            </div>
          ) : (
            <>
              <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <CarteSource
                  index="i"
                  titre="RAP mode BOP"
                  sousTitre="Ordonnances · XRAV"
                  ok={!bop.erreur && Number(bop.nombre ?? 0) > 0}
                  erreur={bop.erreur as string | null | undefined}
                  metriques={[
                    {
                      label: "Lignes",
                      valeur: String(bop.nombre ?? "—"),
                      mono: true,
                    },
                    {
                      label: "Σ RAP",
                      valeur: formatMontant(String(bop.total_rap ?? "0")),
                      mono: true,
                    },
                    {
                      label: "Extrait",
                      valeur: formaterInstant(bop.extrait_le),
                    },
                  ]}
                />
                <CarteSource
                  index="ii"
                  titre="Crédits délégués"
                  sousTitre="Avis · CDEL"
                  ok={!cdel.erreur && Number(cdel.nombre ?? 0) > 0}
                  erreur={cdel.erreur as string | null | undefined}
                  metriques={[
                    {
                      label: "Avis",
                      valeur: String(cdel.nombre ?? "—"),
                      mono: true,
                    },
                    {
                      label: "Σ RAP",
                      valeur: formatMontant(String(cdel.total_rap ?? "0")),
                      mono: true,
                    },
                    {
                      label: "Σ M_DEL",
                      valeur: formatMontant(String(cdel.total_m_del ?? "0")),
                      mono: true,
                    },
                  ]}
                />
                <CarteSource
                  index="iii"
                  titre="RAP avant BOP"
                  sousTitre="Dépôt Excel"
                  ok={Boolean(avant.present)}
                  optionnel
                  erreur={
                    avant.present
                      ? null
                      : ((avant.avertissement as string) ?? "Absent")
                  }
                  metriques={[
                    {
                      label: "Statut",
                      valeur: avant.present ? "Lot présent" : "Non déposé",
                    },
                  ]}
                  lien={avant.lien as string | undefined}
                  lienLabel="Dépôt"
                />
                <CarteSource
                  index="iv"
                  titre="OP hors RAP"
                  sousTitre="Exclusions"
                  ok
                  optionnel
                  metriques={[
                    {
                      label: "Ordonnances",
                      valeur: String(
                        (etape1?.op_hors_rap as { nombre?: number })?.nombre ??
                          0,
                      ),
                      mono: true,
                    },
                  ]}
                  lien="/sof/referentiels/exclusions-rap"
                  lienLabel="Référentiel"
                />
              </div>

              {!peutContinuer && (
                <div className="flex items-start gap-2 rounded-lg border border-[#fecaca] bg-[#fef2f2] px-3 py-2.5 text-[13px] text-[#b91c1c]">
                  <AlertTriangle size={16} className="mt-0.5 shrink-0" />
                  <span>
                    Continuer désactivé — source manquante :{" "}
                    <strong>{bloqueurs.join(", ")}</strong>
                  </span>
                </div>
              )}

              <div className="space-y-3 border-t border-[#f1f5f9] pt-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <div className="flex min-w-0 flex-wrap items-center gap-2">
                    <h4 className="text-[13px] font-semibold text-[#334155]">
                      Paramètres RAP
                    </h4>
                    <button
                      type="button"
                      onClick={() => setDialogParams(true)}
                      className="inline-flex items-center gap-1 rounded-md border border-[#cbd5e1] bg-white px-2.5 py-1 text-[12px] font-medium text-[#1e6650] hover:bg-[#f0f7f4]"
                    >
                      <Settings2 size={13} />
                      Modifier
                    </button>
                    {paramsModifies.length === 0 ? (
                      <span className="text-[11px] text-[#64748b]">
                        Valeurs du script
                      </span>
                    ) : (
                      <span className="rounded bg-[#fff7ed] px-1.5 py-0.5 text-[11px] font-medium text-[#c2410c]">
                        {paramsModifies.length} modifié
                        {paramsModifies.length > 1 ? "s" : ""}
                      </span>
                    )}
                  </div>
                  <button
                    type="button"
                    disabled={!peutContinuer || chargementDonnees}
                    onClick={() => setEtape(1)}
                    className="rounded-[10px] px-4 py-2 text-sm font-medium text-white disabled:opacity-40"
                    style={{ background: SOF }}
                  >
                    Continuer
                  </button>
                </div>

                <div className="grid grid-cols-1 gap-1.5 sm:grid-cols-2 xl:grid-cols-3">
                  {[...listeParams]
                    .sort((a, b) => ordreCleRap(a.cle) - ordreCleRap(b.cle))
                    .map((p) => (
                      <div
                        key={p.cle}
                        title={p.libelle}
                        className={cn(
                          "flex min-w-0 items-baseline justify-between gap-2 rounded-md border px-2.5 py-1.5",
                          p.modifie
                            ? "border-[#fed7aa] bg-[#fff7ed]"
                            : "border-[#e2e8f0] bg-[#f8fafc]",
                        )}
                      >
                        <span className="shrink-0 font-mono text-[11px] font-semibold text-[#475569]">
                          {p.cle}
                        </span>
                        <span
                          className={cn(
                            "min-w-0 truncate text-right text-[12px] font-medium text-[#0f172a]",
                            p.modifie && "text-[#c2410c]",
                          )}
                          title={afficherValeurRap(p.valeur)}
                        >
                          {formaterValeurRapApercu(p.cle, p.valeur)}
                        </span>
                      </div>
                    ))}
                </div>
              </div>
            </>
          )}
        </div>
      )}

      <ParametresRapDialog
        open={dialogParams}
        onOpenChange={setDialogParams}
        exerciceAnnee={exerciceAnnee}
        onSaved={() => void chargerEtape1()}
      />

      <ApercuClasseurRapDialog
        open={apercuProd !== null}
        onOpenChange={(o) => {
          if (!o) setApercuProd(null);
        }}
        production={apercuProd}
      />

      <AlertDialog
        open={suppressionProd !== null}
        onOpenChange={(o) => {
          if (!o && !suppressionEnCours) setSuppressionProd(null);
        }}
      >
        <AlertDialogContent size="sm">
          <AlertDialogHeader>
            <AlertDialogTitle>Supprimer cette production ?</AlertDialogTitle>
            <AlertDialogDescription>
              {suppressionProd ? (
                <>
                  Vous allez supprimer{" "}
                  <strong>
                    {suppressionProd.type} v{suppressionProd.version}
                  </strong>{" "}
                  (date valeur {suppressionProd.date_fin}
                  {suppressionProd.reference ? ", version de référence" : ""}).
                  Le fichier Excel et les lignes associées seront effacés. Cette
                  action est irréversible.
                </>
              ) : (
                "Cette action est irréversible."
              )}
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel
              size="lg"
              disabled={suppressionEnCours}
              className="h-[38px] rounded-md border-[#cbd5e1] bg-white px-4 text-[14px] text-[#0f172a] hover:bg-[#f8fafc] focus-visible:border-[#94a3b8] focus-visible:ring-[#94a3b8]/25"
            >
              Annuler
            </AlertDialogCancel>
            <AlertDialogAction
              size="lg"
              disabled={suppressionEnCours}
              onClick={(e) => {
                e.preventDefault();
                void onConfirmerSuppression();
              }}
              className="h-[38px] rounded-md border-transparent bg-[#b91c1c] px-4 text-[14px] text-white hover:bg-[#991b1b] focus-visible:border-[#b91c1c]/40 focus-visible:ring-[#b91c1c]/25"
            >
              {suppressionEnCours ? (
                <span className="inline-flex items-center gap-2">
                  <Loader2 size={14} className="animate-spin" />
                  Suppression…
                </span>
              ) : (
                "Supprimer"
              )}
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>

      {etape === 1 && (
        <div className="space-y-5 rounded-[10px] border border-[#e2e8f0] bg-white p-5">
          <div className="flex flex-wrap items-start justify-between gap-3">
            <div className="min-w-0">
              <h3 className="text-[15px] font-semibold text-[#0f172a]">
                État brut
              </h3>
              <p className="mt-0.5 text-[12px] text-[#64748b]">
                Oracle XRAV / CDEL → calcul Methods.donnees_rap → classeur
                Excel versionné.
              </p>
            </div>
            <button
              type="button"
              disabled={!chef || busy}
              onClick={() => void onProduireBrut()}
              className="inline-flex h-[42px] shrink-0 items-center gap-2 rounded-[10px] px-4 text-[13.5px] font-semibold text-white disabled:opacity-40"
              style={{ background: SOF }}
            >
              {busy ? <Loader2 size={16} className="animate-spin" /> : null}
              Produire l&apos;état brut
            </button>
          </div>

          {busy ? (
            <div className="flex items-start gap-3 rounded-[10px] border border-dashed border-[#bfdccf] bg-[#f0f7f4] px-4 py-3.5">
              <Loader2
                size={18}
                className="mt-0.5 shrink-0 animate-spin text-[#1e6650]"
              />
              <div>
                <p className="text-[13px] font-medium text-[#0f172a]">
                  Production en cours…
                </p>
                <p className="mt-0.5 text-[12px] text-[#64748b]">
                  Oracle → calcul → enregistrement → Excel. Ne fermez pas la
                  page — cela peut prendre plusieurs minutes.
                </p>
              </div>
            </div>
          ) : null}

          {brut ? (
            <ResultatProduction
              production={brut}
              totaux={brut.totaux as Record<string, unknown> | null | undefined}
              telechargementId={telechargementId}
              onVoir={() => setApercuProd(brut)}
              onTelecharger={() => void onTelecharger(brut)}
              libelleTelecharger="Télécharger l'état brut"
            />
          ) : !busy ? (
            <div className="flex flex-col items-center justify-center gap-2 rounded-[10px] border border-dashed border-[#cbd5e1] bg-[#f8fafc] px-6 py-8 text-center">
              <FileSpreadsheet size={22} className="text-[#94a3b8]" />
              <p className="text-[13px] font-medium text-[#334155]">
                Aucun état brut pour cette session
              </p>
              <p className="text-[12px] text-[#64748b]">
                Lancez la production pour générer le classeur BRUT.
              </p>
            </div>
          ) : null}
        </div>
      )}

      {etape === 2 && brut && (
        <div className="space-y-5 rounded-[10px] border border-[#e2e8f0] bg-white p-5">
          <div className="flex flex-wrap items-start justify-between gap-3">
            <div className="min-w-0">
              <h3 className="text-[15px] font-semibold text-[#0f172a]">
                Mise en page
              </h3>
              <p className="mt-0.5 text-[12px] text-[#64748b]">
                Travaille sur la version BRUT v{brut.version} sauvegardée — sans
                relire Oracle.
              </p>
            </div>
            <span className="inline-flex items-center gap-1.5 rounded-md border border-[#bfdccf] bg-[#f0f7f4] px-2.5 py-1 text-[11px] font-semibold text-[#1e6650]">
              <FileSpreadsheet size={12} />
              BRUT v{brut.version}
            </span>
          </div>

          <label
            className={cn(
              "flex cursor-pointer items-start gap-3 rounded-[10px] border px-3.5 py-3 transition-colors",
              p16
                ? "border-[#bfdccf] bg-[#f0f7f4]"
                : "border-[#e2e8f0] bg-[#f8fafc] hover:bg-white",
            )}
          >
            <input
              type="checkbox"
              checked={p16}
              onChange={(e) => setP16(e.target.checked)}
              className="mt-0.5 size-4 accent-[#2a7f62]"
            />
            <span className="min-w-0">
              <span className="block text-[13px] font-semibold text-[#0f172a]">
                Inclure RAP Synthèse (2)
              </span>
              <span className="mt-0.5 block text-[12px] text-[#64748b]">
                Paramètre P16 — feuille de synthèse complémentaire dans le
                classeur final.
              </span>
            </span>
          </label>

          <div>
            <div className="mb-2 flex items-center justify-between gap-2">
              <h4 className="text-[12px] font-semibold tracking-[0.04em] text-[#64748b] uppercase">
                Feuilles du classeur final
              </h4>
              <span className="font-mono text-[11px] text-[#94a3b8]">
                {((mep?.feuilles as string[]) ?? []).length} feuille
                {((mep?.feuilles as string[]) ?? []).length > 1 ? "s" : ""}
              </span>
            </div>
            {mep ? (
              <div className="flex flex-wrap gap-1.5">
                {((mep.feuilles as string[]) ?? []).map((f) => {
                  const estP16 = /synthèse\s*\(2\)/i.test(f);
                  return (
                    <span
                      key={f}
                      className={cn(
                        "inline-flex items-center rounded-md border px-2.5 py-1 text-[12px] font-medium",
                        estP16 && p16
                          ? "border-[#bfdccf] bg-[#ecfdf5] text-[#047857]"
                          : estP16 && !p16
                            ? "border-[#e2e8f0] bg-[#f1f5f9] text-[#94a3b8] line-through"
                            : "border-[#e2e8f0] bg-white text-[#334155]",
                      )}
                    >
                      {f}
                    </span>
                  );
                })}
              </div>
            ) : (
              <p className="text-[12px] text-[#64748b]">
                Aperçu des feuilles indisponible.
              </p>
            )}
          </div>

          <div className="flex flex-wrap items-center justify-end gap-2 border-t border-[#f1f5f9] pt-4">
            <button
              type="button"
              onClick={() => setEtape(1)}
              className="inline-flex h-[42px] items-center rounded-[10px] border border-[#cbd5e1] bg-white px-4 text-[13.5px] font-medium text-[#334155] hover:bg-[#f8fafc]"
            >
              Retour
            </button>
            <button
              type="button"
              disabled={!chef}
              onClick={() => setEtape(3)}
              className="inline-flex h-[42px] items-center rounded-[10px] px-4 text-[13.5px] font-semibold text-white disabled:opacity-40"
              style={{ background: SOF }}
            >
              Continuer vers l&apos;état final
            </button>
          </div>
        </div>
      )}

      {etape === 3 && brut && (
        <div className="space-y-5 rounded-[10px] border border-[#e2e8f0] bg-white p-5">
          <div className="flex flex-wrap items-start justify-between gap-3">
            <div className="min-w-0">
              <h3 className="text-[15px] font-semibold text-[#0f172a]">
                État final
              </h3>
              <p className="mt-0.5 text-[12px] text-[#64748b]">
                Classeur publié à partir de BRUT v{brut.version}
                {p16 ? " · avec RAP Synthèse (2)" : " · sans RAP Synthèse (2)"}.
              </p>
            </div>
            <button
              type="button"
              disabled={!chef || busy}
              onClick={() => void onProduireFinal()}
              className="inline-flex h-[42px] shrink-0 items-center gap-2 rounded-[10px] px-4 text-[13.5px] font-semibold text-white disabled:opacity-40"
              style={{ background: SOF }}
            >
              {busy ? <Loader2 size={16} className="animate-spin" /> : null}
              Produire l&apos;état final
            </button>
          </div>

          {busy ? (
            <div className="flex items-start gap-3 rounded-[10px] border border-dashed border-[#bfdccf] bg-[#f0f7f4] px-4 py-3.5">
              <Loader2
                size={18}
                className="mt-0.5 shrink-0 animate-spin text-[#1e6650]"
              />
              <div>
                <p className="text-[13px] font-medium text-[#0f172a]">
                  Assemblage du classeur final…
                </p>
                <p className="mt-0.5 text-[12px] text-[#64748b]">
                  Mise en page des feuilles à partir de l&apos;état brut
                  sauvegardé.
                </p>
              </div>
            </div>
          ) : null}

          {finalProd ? (
            <ResultatProduction
              production={finalProd}
              totaux={
                finalProd.totaux as Record<string, unknown> | null | undefined
              }
              telechargementId={telechargementId}
              onVoir={() => setApercuProd(finalProd)}
              onTelecharger={() => void onTelecharger(finalProd)}
              libelleTelecharger="Télécharger l'état final"
            />
          ) : !busy ? (
            <div className="flex flex-col items-center justify-center gap-2 rounded-[10px] border border-dashed border-[#cbd5e1] bg-[#f8fafc] px-6 py-8 text-center">
              <FileSpreadsheet size={22} className="text-[#94a3b8]" />
              <p className="text-[13px] font-medium text-[#334155]">
                Aucun état final pour cette session
              </p>
              <p className="text-[12px] text-[#64748b]">
                Lancez la production pour publier le classeur FINAL.
              </p>
            </div>
          ) : null}

          <div className="flex justify-start border-t border-[#f1f5f9] pt-4">
            <button
              type="button"
              onClick={() => setEtape(2)}
              className="inline-flex h-[38px] items-center rounded-md border border-[#cbd5e1] bg-white px-3.5 text-[13px] font-medium text-[#334155] hover:bg-[#f8fafc]"
            >
              Retour à la mise en page
            </button>
          </div>
        </div>
      )}

      <div className="rounded-[10px] border border-[#e2e8f0] bg-white p-5">
        <div className="mb-4 flex flex-wrap items-end justify-between gap-2">
          <div>
            <h3 className="text-[15px] font-semibold text-[#0f172a]">
              Historique des productions
            </h3>
            <p className="mt-0.5 text-[12px] text-[#64748b]">
              Exercice {exerciceAnnee} — versions BRUT / FINAL sauvegardées.
            </p>
          </div>
          <span className="rounded-md bg-[#f1f5f9] px-2 py-1 font-mono text-[11px] text-[#475569]">
            {chargementHisto ? "…" : `${histo.length} version${histo.length > 1 ? "s" : ""}`}
          </span>
        </div>

        {chargementHisto ? (
          <SofChargement
            compact
            minHeight={100}
            message="Chargement de l'historique…"
          />
        ) : histo.length === 0 ? (
          <div className="flex flex-col items-center justify-center gap-2 rounded-[10px] border border-dashed border-[#cbd5e1] bg-[#f8fafc] px-6 py-10 text-center">
            <FileSpreadsheet size={22} className="text-[#94a3b8]" />
            <p className="text-[13px] font-medium text-[#334155]">
              Aucune production pour cet exercice
            </p>
            <p className="text-[12px] text-[#64748b]">
              Les états brut et final apparaîtront ici après production.
            </p>
          </div>
        ) : (
          <div className="overflow-x-auto rounded-[10px] border border-[#e2e8f0]">
            <table className="w-full min-w-[720px] text-left text-[13px]">
              <thead>
                <tr className="border-b border-[#e2e8f0] bg-[#f8fafc] text-[10px] uppercase tracking-wide text-[#94a3b8]">
                  <th className="px-3 py-2.5 font-medium">Type</th>
                  <th className="px-3 py-2.5 font-medium">Version</th>
                  <th className="px-3 py-2.5 font-medium">Date valeur</th>
                  <th className="px-3 py-2.5 font-medium">Statut</th>
                  <th className="px-3 py-2.5 font-medium">Job</th>
                  <th className="px-3 py-2.5 font-medium">Auteur</th>
                  <th className="px-3 py-2.5 font-medium text-right">Fichier</th>
                </tr>
              </thead>
              <tbody>
                {histo.map((p) => (
                  <tr
                    key={p.id}
                    className="border-b border-[#f1f5f9] last:border-0 hover:bg-[#fafbfc]"
                  >
                    <td className="px-3 py-2.5">
                      <span
                        className={cn(
                          "inline-flex rounded-md px-2 py-0.5 text-[11px] font-semibold",
                          p.type === "FINAL"
                            ? "bg-[#ecfdf5] text-[#047857]"
                            : "bg-[#eff6ff] text-[#1d4ed8]",
                        )}
                      >
                        {p.type}
                      </span>
                    </td>
                    <td className="px-3 py-2.5 font-mono text-[12px] text-[#334155]">
                      v{p.version}
                    </td>
                    <td className="px-3 py-2.5 font-mono text-[12px] text-[#334155]">
                      {p.date_fin}
                    </td>
                    <td className="px-3 py-2.5">
                      <div className="flex flex-wrap items-center gap-1.5">
                        <BadgeStatut statut={p.statut} />
                        {p.reference ? (
                          <span className="rounded bg-[#fef3c7] px-1.5 py-0.5 text-[10px] font-medium text-[#92400e]">
                            référence
                          </span>
                        ) : null}
                      </div>
                    </td>
                    <td className="px-3 py-2.5">
                      <BadgeJob etat={p.etat_job} />
                    </td>
                    <td
                      className="max-w-[180px] truncate px-3 py-2.5 text-[12px] text-[#64748b]"
                      title={p.auteur ?? undefined}
                    >
                      {p.auteur ?? "—"}
                    </td>
                    <td className="px-3 py-2.5 text-right">
                      <div className="inline-flex items-center justify-end gap-1.5">
                        {p.fichier_disponible ? (
                          <>
                            <BoutonApercuClasseur
                              onClick={() => setApercuProd(p)}
                            />
                            <button
                              type="button"
                              disabled={telechargementId === p.id}
                              onClick={() => void onTelecharger(p)}
                              className="inline-flex h-8 items-center gap-1.5 rounded-md border border-[#bbf7d0] bg-[#f0fdf4] px-2.5 text-[12px] font-medium text-[#166534] hover:bg-[#dcfce7] disabled:opacity-50"
                            >
                              {telechargementId === p.id ? (
                                <Loader2 size={13} className="animate-spin" />
                              ) : (
                                <Download size={13} />
                              )}
                              Télécharger
                            </button>
                          </>
                        ) : null}
                        {chef && p.etat_job !== "EN_COURS" ? (
                          <button
                            type="button"
                            title="Supprimer"
                            onClick={() => setSuppressionProd(p)}
                            className="inline-flex h-8 items-center gap-1.5 rounded-md border border-[#fecaca] bg-[#fef2f2] px-2.5 text-[12px] font-medium text-[#b91c1c] hover:bg-[#fee2e2]"
                          >
                            <Trash2 size={13} />
                            Supprimer
                          </button>
                        ) : !p.fichier_disponible ? (
                          <span className="text-[12px] text-[#94a3b8]">—</span>
                        ) : null}
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>
    </div>
  );
}

function ResultatProduction({
  production,
  totaux,
  telechargementId,
  onVoir,
  onTelecharger,
  libelleTelecharger,
}: {
  production: RapProduction;
  totaux?: Record<string, unknown> | null;
  telechargementId: number | null;
  onVoir: () => void;
  onTelecharger: () => void;
  libelleTelecharger: string;
}) {
  const ok = production.etat_job === "OK";
  const message = ok
    ? production.message_job
    : (production.erreurs ?? []).join(" · ") || production.message_job;
  const nbRap = totaux?.nb_rap as number | undefined;
  const sumRap = totaux?.sum_rap as string | undefined;
  const nbCdel = totaux?.nb_cdel as number | undefined;

  return (
    <div
      className={cn(
        "rounded-[10px] border px-4 py-3.5",
        ok
          ? "border-[#bfdccf] bg-[#f0f7f4]/60"
          : "border-[#fecaca] bg-[#fef2f2]/60",
      )}
    >
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div className="min-w-0 space-y-1.5">
          <div className="flex flex-wrap items-center gap-2">
            {ok ? (
              <CheckCircle2 size={16} className="shrink-0 text-[#16a34a]" />
            ) : (
              <AlertTriangle size={16} className="shrink-0 text-[#dc2626]" />
            )}
            <span className="text-[13px] font-semibold text-[#0f172a]">
              {production.type} v{production.version}
            </span>
            <BadgeJob etat={production.etat_job} />
            <BadgeStatut statut={production.statut} />
          </div>
          {message ? (
            <p
              className={cn(
                "text-[12.5px]",
                ok ? "text-[#334155]" : "text-[#b91c1c]",
              )}
            >
              {message}
            </p>
          ) : null}
        </div>
        <span className="shrink-0 font-mono text-[11px] text-[#64748b]">
          {production.date_fin}
        </span>
      </div>

      {(nbRap != null || sumRap != null || nbCdel != null) && (
        <div className="mt-3 flex flex-wrap gap-2">
          {nbRap != null ? (
            <KpiPuce
              label="RAP"
              valeur={`${Number(nbRap).toLocaleString("fr-FR")} l.`}
            />
          ) : null}
          {sumRap != null ? (
            <KpiPuce label="Σ RAP" valeur={formatMontant(String(sumRap))} />
          ) : null}
          {nbCdel != null ? (
            <KpiPuce
              label="CDEL"
              valeur={Number(nbCdel).toLocaleString("fr-FR")}
            />
          ) : null}
        </div>
      )}

      {production.fichier_disponible ? (
        <div className="mt-3 flex flex-wrap items-center justify-end gap-2 border-t border-[#e2e8f0]/80 pt-3">
          <BoutonApercuClasseur onClick={onVoir} />
          <button
            type="button"
            disabled={telechargementId === production.id}
            className="inline-flex h-[34px] items-center gap-1.5 rounded-md border border-[#bfdccf] bg-white px-3 text-[12.5px] font-semibold text-[#1e6650] hover:bg-[#f0f7f4] disabled:opacity-50"
            onClick={onTelecharger}
          >
            {telechargementId === production.id ? (
              <Loader2 size={14} className="animate-spin" />
            ) : (
              <Download size={14} />
            )}
            {libelleTelecharger}
          </button>
        </div>
      ) : null}
    </div>
  );
}

function KpiPuce({ label, valeur }: { label: string; valeur: string }) {
  return (
    <span className="inline-flex items-baseline gap-1.5 rounded-md border border-[#e2e8f0] bg-white px-2.5 py-1">
      <span className="text-[10px] font-medium uppercase tracking-[0.04em] text-[#94a3b8]">
        {label}
      </span>
      <span className="font-mono text-[12px] font-semibold tabular-nums text-[#0f172a]">
        {valeur}
      </span>
    </span>
  );
}

function CarteSource({
  index,
  titre,
  sousTitre,
  ok,
  optionnel,
  erreur,
  metriques,
  lien,
  lienLabel,
}: {
  index: string;
  titre: string;
  sousTitre: string;
  ok: boolean;
  optionnel?: boolean;
  erreur?: string | null;
  metriques: Array<{ label: string; valeur: string; mono?: boolean }>;
  lien?: string;
  lienLabel?: string;
}) {
  return (
    <div
      className={cn(
        "flex flex-col rounded-[10px] border bg-[#f8fafc] p-3.5",
        ok
          ? "border-[#e2e8f0]"
          : optionnel
            ? "border-[#fde68a] bg-[#fffbeb]/40"
            : "border-[#fecaca] bg-[#fef2f2]/40",
      )}
    >
      <div className="mb-3 flex items-start justify-between gap-2">
        <div className="min-w-0">
          <div className="flex items-center gap-1.5">
            <span className="font-mono text-[10px] font-semibold uppercase tracking-wide text-[#94a3b8]">
              {index}
            </span>
            <h4 className="truncate text-[13px] font-semibold text-[#0f172a]">
              {titre}
            </h4>
          </div>
          <p className="mt-0.5 text-[11px] text-[#64748b]">{sousTitre}</p>
        </div>
        {ok ? (
          <CheckCircle2 size={16} className="shrink-0 text-[#16a34a]" />
        ) : (
          <AlertTriangle
            size={16}
            className={cn(
              "shrink-0",
              optionnel ? "text-[#d97706]" : "text-[#dc2626]",
            )}
          />
        )}
      </div>

      <dl className="mt-auto space-y-1.5">
        {metriques.map((m) => (
          <div
            key={m.label}
            className="flex items-baseline justify-between gap-2"
          >
            <dt className="text-[11px] text-[#64748b]">{m.label}</dt>
            <dd
              className={cn(
                "text-right text-[12px] font-medium text-[#0f172a]",
                m.mono && "font-mono tabular-nums",
              )}
            >
              {m.valeur}
            </dd>
          </div>
        ))}
      </dl>

      {erreur && !ok ? (
        <p className="mt-2 line-clamp-2 text-[11px] text-[#b45309]" title={erreur}>
          {erreur}
        </p>
      ) : null}

      {lien ? (
        <Link
          to={lien}
          className="mt-3 inline-flex items-center gap-1 text-[12px] font-medium text-[#1e6650] hover:underline"
        >
          {lienLabel ?? "Ouvrir"}
          <ExternalLink size={12} />
        </Link>
      ) : null}
    </div>
  );
}

function BadgeStatut({ statut }: { statut: string }) {
  const style =
    statut === "ACTIVE"
      ? "bg-[#ecfdf5] text-[#047857]"
      : statut === "REMPLACEE"
        ? "bg-[#f1f5f9] text-[#64748b]"
        : "bg-[#f8fafc] text-[#475569]";
  return (
    <span className={cn("rounded-md px-1.5 py-0.5 text-[10px] font-semibold", style)}>
      {statut}
    </span>
  );
}

function BadgeJob({ etat }: { etat: string }) {
  const style =
    etat === "OK"
      ? "bg-[#ecfdf5] text-[#047857]"
      : etat === "ERREUR"
        ? "bg-[#fef2f2] text-[#b91c1c]"
        : etat === "EN_COURS"
          ? "bg-[#eff6ff] text-[#1d4ed8]"
          : "bg-[#f1f5f9] text-[#64748b]";
  return (
    <span className={cn("rounded-md px-1.5 py-0.5 text-[10px] font-semibold", style)}>
      {etat}
    </span>
  );
}
