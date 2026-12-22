import { useEffect, useState, type FormEvent } from "react";
import { useQuery } from "@tanstack/react-query";
import { CalendarRange, CheckCircle2, ChevronDown, Landmark, Loader2, Plus, Trash2 } from "lucide-react";
import { toast } from "sonner";
import { usePeriode } from "@/portails/Sof/hooks/PeriodeContext";
import { DialogSuppressionExercice, type CibleSuppression } from "@/portails/Sof/components/layout/DialogSuppressionExercice";
import {
  optionsExercices,
  optionsPeriodesExercice,
  useCreerExerciceMutation,
  useOuvrirPeriodeMutation,
} from "@/portails/Sof/api/referentiels/queries";
import {
  ecrirePeriodeDevStockee,
  exerciceDepuisPeriodeDev,
  isoValide,
  parseIsoLocal,
  resoudrePeriodeDev,
} from "@/portails/Sof/lib/exercice-dev";
import type { ExerciceSof, PeriodeSof, StatutPeriodeSof } from "@/portails/Sof/types/referentiel.interface";
import { useAuth } from "@/shared/hooks/use-auth";
import { getPortalMenu } from "@/shared/config/menu";
import { formaterDateIsoFr } from "@/shared/lib/format-date-heure";
import { cn } from "@/shared/lib/utils";
import { Badge } from "@/shared/components/ui/badge";
import { Button } from "@/shared/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/shared/components/ui/dialog";
import { Popover, PopoverContent, PopoverTrigger } from "@/shared/components/ui/popover";

const champDateCls =
  "h-[42px] w-full rounded-md border border-[#cbd5e1] bg-white px-2.5 text-sm text-[#0f172a] outline-none focus:border-[#2a7f62] focus:ring-2 focus:ring-[rgba(42,127,98,.12)]";

const MOIS_COURTS = ["janv.", "févr.", "mars", "avr.", "mai", "juin", "juil.", "août", "sept.", "oct.", "nov.", "déc."];

const BADGE_EXERCICE: Record<string, string> = {
  ouvert: "border-transparent bg-[#e3f1ea] text-[#1e6650]",
  cloture: "border-transparent bg-[#e2e8f0] text-[#334155]",
  cloture_provisoire: "border-transparent bg-[#fef3c7] text-[#92400e]",
};

const POINT_PERIODE: Record<StatutPeriodeSof, string> = {
  ouverte: "#2a7f62",
  en_controle: "#d97706",
  validee: "#d97706",
  publiee: "#64748b",
};

const ANNEE_MIN = 1990;
const ANNEE_MAX = 2100;

function dernierJourMoisIso(annee: number, mois: number): string {
  const d = new Date(annee, mois, 0);
  return `${annee}-${String(mois).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`;
}

/**
 * Sélecteur d'exercice SOF (barre du haut), sur le modèle du sélecteur de journée du SP :
 * liste des exercices, puis choix du mois de l'exercice ; « Définir un exercice » crée une
 * année absente et n'ouvre qu'un mois (chef SOF, administrateur) ; les suivants s'ouvrent un par
 * un dans la grille, par double-clic. « Plage personnalisée… » garde la
 * saisie libre de deux dates (l'année de la date de fin devient l'exercice). L'administrateur
 * peut supprimer un exercice ou un mois, avec toutes ses données (confirmation forte).
 */
export function SofExercicePicker() {
  const theme = getPortalMenu("sof").theme;
  const {
    exerciceSof,
    setExerciceSof,
    setPeriode,
    setPeriodeSof,
    periodeSof,
    dateDebutIso,
    dateFinIso,
  } = usePeriode();
  const { hasAnyRole } = useAuth();
  const peutCreer = hasAnyRole(["CHEF_SOF"]);
  const peutSupprimer = hasAnyRole(["ADMINISTRATEUR"]);

  const [ouvert, setOuvert] = useState(false);
  const [anneeChoisie, setAnneeChoisie] = useState<number | null>(null);
  const [saisieAnnee, setSaisieAnnee] = useState("");
  const [plagePerso, setPlagePerso] = useState(false);
  const [modeSuppressionMois, setModeSuppressionMois] = useState(false);
  const [aSupprimer, setASupprimer] = useState<CibleSuppression | null>(null);
  const init = resoudrePeriodeDev();
  const [debut, setDebut] = useState(init.debut);
  const [fin, setFin] = useState(init.fin);

  const anneeAffichee = exerciceSof?.annee ?? Number((dateFinIso ?? init.fin).slice(0, 4));
  const anneeListe = anneeChoisie ?? anneeAffichee;

  const exercices = useQuery({ ...optionsExercices(), enabled: ouvert });
  const periodes = useQuery({ ...optionsPeriodesExercice(anneeListe), enabled: ouvert });
  const creation = useCreerExerciceMutation();
  const ouverture = useOuvrirPeriodeMutation();

  const listeExercices = exercices.data ?? [];
  const anneeCourante = listeExercices.filter((e) => e.ouvert).reduce<number | null>(
    (max, e) => (max === null || e.annee > max ? e.annee : max),
    null,
  );
  const exerciceListe = listeExercices.find((e) => e.annee === anneeListe) ?? null;
  const moisOuverts = new Map((periodes.data ?? []).map((p) => [p.mois, p]));
  const peutOuvrirMois = peutCreer && exerciceListe?.ouvert === true && !modeSuppressionMois;
  /** Janvier, ou le mois qui suit un mois ouvert (règle du serveur). */
  const ouvrable = (mois: number) => peutOuvrirMois && !moisOuverts.has(mois) && (mois === 1 || moisOuverts.has(mois - 1));

  // Persiste la plage par défaut si aucune valeur stockée (1re visite).
  useEffect(() => {
    const plage = resoudrePeriodeDev();
    ecrirePeriodeDevStockee(plage);
    setExerciceSof(exerciceDepuisPeriodeDev(plage.debut, plage.fin));
    setPeriode({ from: parseIsoLocal(plage.debut), to: parseIsoLocal(plage.fin) });
    // eslint-disable-next-line react-hooks/exhaustive-deps -- init once
  }, []);

  function changerOuverture(prochain: boolean) {
    setOuvert(prochain);
    if (!prochain) {
      setAnneeChoisie(null);
      setSaisieAnnee("");
      setModeSuppressionMois(false);
    }
  }

  function demanderSuppression(cible: CibleSuppression) {
    changerOuverture(false);
    setASupprimer(cible);
  }

  /** L'exercice ou le mois affiché n'existe plus : la barre du haut n'a plus de période. */
  function apresSuppression(cible: CibleSuppression) {
    const affichee =
      cible.type === "exercice"
        ? exerciceSof?.annee === cible.annee || periodeSof?.exercice_annee === cible.annee
        : periodeSof?.id === cible.periodeId;
    if (affichee) {
      setPeriodeSof(null);
      toast.message("La période affichée a été supprimée : choisissez un autre exercice ou mois.");
    }
  }

  /** Mois choisi : plage du 1er à la date de situation (ou fin de mois), période et exercice. */
  function choisirMois(p: PeriodeSof) {
    const d = `${p.exercice_annee}-${String(p.mois).padStart(2, "0")}-01`;
    const f = p.date_situation?.slice(0, 10) ?? dernierJourMoisIso(p.exercice_annee, p.mois);
    setPeriodeSof(p);
    setPeriode({ from: parseIsoLocal(d), to: parseIsoLocal(f) });
    setExerciceSof(exerciceListe ?? exerciceDepuisPeriodeDev(d, f));
    ecrirePeriodeDevStockee({ debut: d, fin: f });
    changerOuverture(false);
  }

  async function ouvrirMois(mois: number) {
    try {
      const { periode } = await ouverture.mutateAsync({ annee: anneeListe, mois });
      choisirMois(periode);
      toast.success(`${MOIS_COURTS[mois - 1]} ${anneeListe} ouvert.`);
    } catch (err) {
      toast.error(err instanceof Error ? err.message : `Impossible d'ouvrir ${MOIS_COURTS[mois - 1]} ${anneeListe}.`);
    }
  }

  async function definirExercice(e: FormEvent) {
    e.preventDefault();
    const annee = Number(saisieAnnee);
    if (!Number.isInteger(annee) || annee < ANNEE_MIN || annee > ANNEE_MAX) {
      toast.error(`Saisissez une année entre ${ANNEE_MIN} et ${ANNEE_MAX}.`);
      return;
    }
    if (listeExercices.some((x) => x.annee === annee)) {
      setAnneeChoisie(annee);
      setSaisieAnnee("");
      toast.message(`L'exercice ${annee} existe déjà : choisissez un mois.`);
      return;
    }
    try {
      await creation.mutateAsync(annee);
      setAnneeChoisie(annee);
      setSaisieAnnee("");
      toast.success(`Exercice ${annee} créé, avec un seul mois ouvert : choisissez-le ci-dessous.`);
    } catch (err) {
      toast.error(err instanceof Error ? err.message : `Impossible de créer l'exercice ${annee}.`);
    }
  }

  function ouvrirPlagePerso() {
    setDebut(dateDebutIso ?? init.debut);
    setFin(dateFinIso ?? init.fin);
    changerOuverture(false);
    setPlagePerso(true);
  }

  function validerPlagePerso() {
    if (!isoValide(debut) || !isoValide(fin)) {
      toast.error("Saisissez deux dates valides (AAAA-MM-JJ).");
      return;
    }
    if (debut > fin) {
      toast.error("La date de début doit être antérieure ou égale à la fin.");
      return;
    }
    const annee = Number(fin.slice(0, 4));
    if (annee < ANNEE_MIN || annee > ANNEE_MAX) {
      toast.error(`Année hors plage (${ANNEE_MIN}–${ANNEE_MAX}).`);
      return;
    }
    const exo = exerciceDepuisPeriodeDev(debut, fin);
    setExerciceSof(exo);
    setPeriode({ from: parseIsoLocal(debut), to: parseIsoLocal(fin) });
    ecrirePeriodeDevStockee({ debut, fin });
    toast.success(`Période ${formaterDateIsoFr(debut)} → ${formaterDateIsoFr(fin)} · exercice ${exo.annee}`);
    setPlagePerso(false);
  }

  const libellePlage =
    dateDebutIso && dateFinIso ? `${formaterDateIsoFr(dateDebutIso)} → ${formaterDateIsoFr(dateFinIso)}` : null;
  const styleSelection = {
    background: `${theme.topColor}14`,
    borderColor: `${theme.topColor}55`,
    boxShadow: `inset 3px 0 0 ${theme.topColor}`,
  };

  return (
    <>
      <Popover open={ouvert} onOpenChange={changerOuverture}>
        <PopoverTrigger asChild>
          <Button
            type="button"
            variant="outline"
            title={libellePlage ? `Période ${libellePlage} · exercice ${anneeAffichee}` : `Exercice ${anneeAffichee}`}
            className="h-8 max-w-full min-w-0 justify-start gap-1 rounded-xl border-2 bg-card px-1.5 pr-1.5 font-normal shadow-sm hover:bg-card hover:shadow-md @md/topbar:h-9 @md/topbar:gap-1.5 @md/topbar:px-2 @md/topbar:pr-2 @3xl/topbar:h-10 @3xl/topbar:gap-2 @3xl/topbar:pr-2.5"
            style={{
              borderColor: ouvert ? theme.topColor : `${theme.topColor}33`,
              boxShadow: ouvert ? `0 0 0 3px ${theme.topColor}22` : undefined,
            }}
            aria-label="Choisir l'exercice et le mois"
          >
            <span
              className="flex size-5 shrink-0 items-center justify-center rounded-lg @md/topbar:size-6 @3xl/topbar:size-7"
              style={{ background: theme.iconBg, color: theme.iconColor }}
            >
              <Landmark className="size-3.5" />
            </span>
            <span className="flex min-w-0 items-baseline gap-1 overflow-hidden @md/topbar:gap-1.5">
              <span className="hidden text-[10px] font-semibold tracking-[0.14em] text-foreground/45 uppercase @4xl/topbar:inline">
                Exercice
              </span>
              <span className="shrink-0 tabular-nums text-[13px] font-semibold text-[#0f172a] @md/topbar:text-sm">
                {anneeAffichee}
              </span>
              {libellePlage ? (
                <span className="hidden min-w-0 truncate text-[11px] text-muted-foreground @2xl/topbar:inline @2xl/topbar:max-w-[7.5rem] @4xl/topbar:max-w-[11rem] @6xl/topbar:max-w-[16rem]">
                  {libellePlage}
                </span>
              ) : null}
            </span>
            <ChevronDown className="size-3.5 shrink-0 text-muted-foreground" />
          </Button>
        </PopoverTrigger>
        <PopoverContent
          align="end"
          sideOffset={8}
          collisionPadding={8}
          className="w-[min(30rem,calc(100vw-1rem))] gap-0 overflow-hidden p-0"
        >
          {/* Exercices : le choix affiche ses mois ci-dessous. */}
          <div className="border-b p-1.5" style={{ borderColor: `${theme.topColor}22` }}>
            <p className="px-2.5 pt-1 pb-1.5 text-[10px] font-semibold tracking-[0.14em] text-foreground/45 uppercase">
              Exercices
            </p>
            {exercices.isPending ? (
              <p className="flex items-center gap-2 px-2.5 py-2 text-[12px] text-muted-foreground">
                <Loader2 className="size-3.5 animate-spin" />
                Chargement des exercices…
              </p>
            ) : listeExercices.length === 0 ? (
              <p className="px-2.5 py-2 text-[12px] text-muted-foreground">Aucun exercice enregistré.</p>
            ) : (
              <ul className="max-h-48 overflow-y-auto" aria-label="Exercices">
                {listeExercices.map((exo: ExerciceSof) => {
                  const choisi = exo.annee === anneeListe;
                  return (
                    <li key={exo.annee} className="flex items-center gap-1">
                      <button
                        type="button"
                        onClick={() => setAnneeChoisie(exo.annee)}
                        aria-current={choisi ? "true" : undefined}
                        className="flex min-w-0 flex-1 items-center gap-3 rounded-lg border border-transparent px-2.5 py-1.5 text-left transition-colors hover:bg-muted/70 focus-visible:ring-2 focus-visible:ring-ring/50 focus-visible:outline-none"
                        style={choisi ? styleSelection : undefined}
                      >
                        <span
                          className="flex h-8 w-12 shrink-0 items-center justify-center rounded-lg text-[13px] font-bold tabular-nums"
                          style={choisi ? { background: theme.topColor, color: "#fff" } : { background: theme.iconBg, color: theme.topColor }}
                        >
                          {exo.annee}
                        </span>
                        <span className="min-w-0 flex-1 truncate text-[13px] font-semibold">Exercice {exo.annee}</span>
                        {exo.annee === anneeCourante ? (
                          <Badge className="border-transparent bg-sky-100 text-[10px] text-sky-800">Courant</Badge>
                        ) : null}
                        <Badge className={cn("text-[10px]", BADGE_EXERCICE[exo.statut] ?? BADGE_EXERCICE.cloture)}>
                          {exo.statut_libelle}
                        </Badge>
                      </button>
                      {peutSupprimer ? (
                        <button
                          type="button"
                          onClick={() => demanderSuppression({ type: "exercice", annee: exo.annee })}
                          aria-label={`Supprimer l'exercice ${exo.annee}`}
                          title={`Supprimer l'exercice ${exo.annee} et toutes ses données`}
                          className="flex size-7 shrink-0 items-center justify-center rounded-md text-[#94a3b8] transition-colors hover:bg-[#fef2f2] hover:text-[#dc2626] focus-visible:ring-2 focus-visible:ring-[#fca5a5] focus-visible:outline-none"
                        >
                          <Trash2 className="size-3.5" />
                        </button>
                      ) : null}
                    </li>
                  );
                })}
              </ul>
            )}

            {peutCreer ? (
              <form onSubmit={definirExercice} className="mt-1.5 flex items-center gap-1.5 px-1">
                <input
                  type="number"
                  inputMode="numeric"
                  min={ANNEE_MIN}
                  max={ANNEE_MAX}
                  placeholder="Définir un exercice (AAAA)"
                  aria-label="Année de l'exercice à définir"
                  value={saisieAnnee}
                  onChange={(e) => setSaisieAnnee(e.target.value)}
                  className="h-8 min-w-0 flex-1 rounded-md border border-[#cbd5e1] bg-white px-2.5 text-[13px] tabular-nums outline-none focus:border-[#2a7f62] focus:ring-2 focus:ring-[rgba(42,127,98,.12)]"
                />
                <Button
                  type="submit"
                  size="sm"
                  className="h-8 gap-1"
                  disabled={creation.isPending || saisieAnnee.trim() === ""}
                  style={{ background: "linear-gradient(180deg, #2a7f62 0%, #1e6650 100%)", color: "#fff" }}
                >
                  {creation.isPending ? <Loader2 className="size-3.5 animate-spin" /> : <Plus className="size-3.5" />}
                  Créer
                </Button>
              </form>
            ) : null}
          </div>

          {/* Mois de l'exercice choisi. */}
          <div className="p-2.5">
            <div className="flex items-center justify-between gap-2 pb-1.5">
              <p className="text-[10px] font-semibold tracking-[0.14em] text-foreground/45 uppercase">
                Mois · exercice {anneeListe}
              </p>
              {peutSupprimer && (periodes.data ?? []).length > 0 ? (
                <button
                  type="button"
                  onClick={() => setModeSuppressionMois((v) => !v)}
                  aria-pressed={modeSuppressionMois}
                  className="flex items-center gap-1 rounded-md px-1.5 py-0.5 text-[11px] font-medium text-[#94a3b8] transition-colors hover:bg-[#fef2f2] hover:text-[#dc2626] aria-pressed:bg-[#fef2f2] aria-pressed:text-[#dc2626]"
                >
                  <Trash2 className="size-3" />
                  {modeSuppressionMois ? "Terminer" : "Supprimer un mois"}
                </button>
              ) : null}
            </div>
            {modeSuppressionMois ? (
              <p className="pb-1.5 text-[11.5px] text-[#b91c1c]">Cliquez le mois à supprimer (confirmation demandée).</p>
            ) : null}
            {periodes.isPending ? (
              <p className="flex items-center gap-2 py-2 text-[12px] text-muted-foreground">
                <Loader2 className="size-3.5 animate-spin" />
                Chargement des mois…
              </p>
            ) : moisOuverts.size === 0 && !peutOuvrirMois ? (
              <p className="py-2 text-[12px] text-muted-foreground">
                {exerciceListe
                  ? `Aucun mois ouvert pour l'exercice ${anneeListe}.`
                  : `L'exercice ${anneeListe} n'existe pas${peutCreer ? " : définissez-le ci-dessus." : "."}`}
              </p>
            ) : (
              <div className="grid grid-cols-4 gap-1.5" role="group" aria-label={`Mois de l'exercice ${anneeListe}`}>
                {MOIS_COURTS.map((libelle, i) => {
                  const p = moisOuverts.get(i + 1);
                  const aOuvrir = ouvrable(i + 1);
                  const actif = p != null && periodeSof?.id === p.id;
                  return (
                    <button
                      key={libelle}
                      type="button"
                      disabled={(!p && !aOuvrir) || ouverture.isPending}
                      onClick={() => {
                        if (!p) return;
                        if (modeSuppressionMois) {
                          demanderSuppression({ type: "mois", periodeId: p.id, annee: p.exercice_annee, mois: p.mois });
                        } else {
                          choisirMois(p);
                        }
                      }}
                      onDoubleClick={() => {
                        if (aOuvrir) void ouvrirMois(i + 1);
                      }}
                      onKeyDown={(e) => {
                        // Équivalent clavier du double-clic.
                        if (aOuvrir && e.key === "Enter" && !e.repeat) void ouvrirMois(i + 1);
                      }}
                      aria-current={actif ? "true" : undefined}
                      aria-label={
                        modeSuppressionMois && p
                          ? `Supprimer ${libelle} ${anneeListe}`
                          : aOuvrir
                            ? `Ouvrir ${libelle} ${anneeListe}`
                            : undefined
                      }
                      title={p ? `${libelle} ${anneeListe} · ${p.statut_libelle}` : aOuvrir ? `Double-cliquez pour ouvrir ${libelle} ${anneeListe}` : "Mois non ouvert"}
                      className="flex h-11 flex-col items-center justify-center rounded-lg border text-[12px] font-semibold capitalize transition-colors hover:bg-muted/70 disabled:cursor-not-allowed disabled:opacity-40"
                      style={
                        modeSuppressionMois && p
                          ? { borderColor: "#fca5a5", borderStyle: "dashed", color: "#b91c1c" }
                          : actif
                            ? { background: theme.topColor, color: "#fff", borderColor: theme.topColor }
                            : aOuvrir
                              ? { borderColor: `${theme.topColor}88`, borderStyle: "dashed", color: theme.topColor }
                              : { borderColor: "#e2e8f0" }
                      }
                    >
                      <span>{libelle}</span>
                      {p ? (
                        <span
                          className="mt-0.5 size-1.5 rounded-full"
                          style={{ background: actif ? "#fff" : POINT_PERIODE[p.statut] }}
                          aria-hidden
                        />
                      ) : aOuvrir ? (
                        <Plus className="mt-0.5 size-3" aria-hidden />
                      ) : null}
                    </button>
                  );
                })}
              </div>
            )}
            {MOIS_COURTS.some((_, i) => ouvrable(i + 1)) ? (
              <p className="mt-2 text-[11px] text-[#64748b]">Double-cliquez un mois « + » pour l&apos;ouvrir.</p>
            ) : null}
            {periodeSof ? (
              <p className="mt-2 flex items-center gap-1 text-[10.5px] font-semibold" style={{ color: theme.hoverColor }}>
                <CheckCircle2 className="size-3" />
                Sélection : {MOIS_COURTS[periodeSof.mois - 1]} {periodeSof.exercice_annee}
              </p>
            ) : null}
          </div>

          <div className="flex justify-end border-t bg-[#f8fafc] px-2.5 py-2">
            <Button type="button" variant="ghost" size="sm" className="h-7 gap-1.5 text-[12px]" onClick={ouvrirPlagePerso}>
              <CalendarRange className="size-3.5" />
              Plage personnalisée…
            </Button>
          </div>
        </PopoverContent>
      </Popover>

      <DialogSuppressionExercice
        cible={aSupprimer}
        onClose={() => setASupprimer(null)}
        onSupprime={(cible) => apresSuppression(cible)}
      />

      <Dialog open={plagePerso} onOpenChange={setPlagePerso}>
        <DialogContent className="gap-0 overflow-hidden p-0 sm:max-w-[420px]">
          <DialogHeader className="border-b border-[#e2e8f0] px-4 py-3.5 text-left">
            <DialogTitle className="text-[16px] font-semibold text-[#0f172a]">Plage personnalisée</DialogTitle>
            <DialogDescription className="text-[12.5px] leading-relaxed text-[#64748b]">
              Définissez la période (début → fin). L&apos;année de la date de fin devient l&apos;exercice actif.
            </DialogDescription>
          </DialogHeader>
          <div className="flex flex-col gap-3 px-4 py-4">
            <div className="grid gap-3" style={{ gridTemplateColumns: "1fr 1fr" }}>
              <label className="flex min-w-0 flex-col gap-1.5">
                <span className="text-[12.5px] font-semibold text-[#334155]">Date de début</span>
                <input
                  type="date"
                  value={debut}
                  onChange={(e) => setDebut(e.target.value)}
                  className={champDateCls}
                  style={{ fontFamily: '"IBM Plex Mono", ui-monospace, monospace' }}
                />
              </label>
              <label className="flex min-w-0 flex-col gap-1.5">
                <span className="text-[12.5px] font-semibold text-[#334155]">Date de fin</span>
                <input
                  type="date"
                  value={fin}
                  onChange={(e) => setFin(e.target.value)}
                  className={champDateCls}
                  style={{ fontFamily: '"IBM Plex Mono", ui-monospace, monospace' }}
                />
              </label>
            </div>
            <p className="text-[12px] text-[#64748b]">
              Exercice retenu après validation :{" "}
              <span className="font-semibold tabular-nums text-[#0f172a]">{isoValide(fin) ? fin.slice(0, 4) : "—"}</span>
            </p>
          </div>
          <DialogFooter className="border-t border-[#e2e8f0] bg-[#f8fafc] px-4 py-3 sm:justify-end">
            <Button type="button" variant="outline" onClick={() => setPlagePerso(false)} className="h-9">
              Annuler
            </Button>
            <Button
              type="button"
              onClick={validerPlagePerso}
              className="h-9"
              style={{ background: "linear-gradient(180deg, #2a7f62 0%, #1e6650 100%)", color: "#fff" }}
            >
              Valider
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </>
  );
}
