import { useEffect, useState } from "react";
import { ChevronDown, Landmark } from "lucide-react";
import { toast } from "sonner";
import type { ExerciceSof } from "@/portails/Sof/types/referentiel.interface";
import { usePeriode } from "@/portails/Sof/hooks/PeriodeContext";
import { getPortalMenu } from "@/shared/config/menu";
import { formaterDateIsoFr } from "@/shared/lib/format-date-heure";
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

const STORAGE_KEY = "sof-exercice-dev-periode";

type PeriodeDev = { debut: string; fin: string };

const champDateCls =
  "h-[42px] w-full rounded-md border border-[#cbd5e1] bg-white px-2.5 text-sm text-[#0f172a] outline-none focus:border-[#2a7f62] focus:ring-2 focus:ring-[rgba(42,127,98,.12)]";

/** Construit un exercice de travail local (phase de développement). */
function exerciceDepuisPeriode(debut: string, fin: string): ExerciceSof {
  const annee = Number(fin.slice(0, 4));
  return {
    annee,
    balance_initiale: "0",
    loi_en_vigueur: null,
    loi_en_vigueur_libelle: null,
    prefixe_ad: annee % 100,
    delai_arriere_jours: 90,
    statut: "ouvert",
    statut_libelle: "Dev",
    date_ouverture: debut,
    date_cloture: null,
    ouvert: true,
    date_situation: fin,
  };
}

function dateIsoAujourdhui(): string {
  const d = new Date();
  const y = d.getFullYear();
  const m = String(d.getMonth() + 1).padStart(2, "0");
  const day = String(d.getDate()).padStart(2, "0");
  return `${y}-${m}-${day}`;
}

function debutAnneeIso(annee: number): string {
  return `${annee}-01-01`;
}

function isoValide(v: string): boolean {
  return /^\d{4}-\d{2}-\d{2}$/.test(v);
}

function parseIsoLocal(iso: string): Date {
  const [y, m, d] = iso.split("-").map(Number);
  return new Date(y, m - 1, d);
}

function lirePeriodeStockee(): PeriodeDev | null {
  try {
    const raw = localStorage.getItem(STORAGE_KEY);
    if (!raw) return null;
    const p = JSON.parse(raw) as PeriodeDev;
    if (isoValide(p.debut) && isoValide(p.fin)) return p;
    return null;
  } catch {
    return null;
  }
}

function ecrirePeriodeStockee(p: PeriodeDev) {
  try {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(p));
  } catch {
    /* ignore */
  }
}

/**
 * Sélecteur d’exercice SOF (phase de développement) —
 * période (deux dates) ; l’année de la date de fin devient l’exercice.
 */
export function SofExercicePicker() {
  const theme = getPortalMenu("sof").theme;
  const {
    exerciceSof,
    setExerciceSof,
    periodeSof,
    setPeriode,
    dateDebutIso,
    dateFinIso,
  } = usePeriode();
  const [ouvert, setOuvert] = useState(false);
  const [debut, setDebut] = useState(debutAnneeIso(new Date().getFullYear()));
  const [fin, setFin] = useState(dateIsoAujourdhui());

  useEffect(() => {
    if (exerciceSof) return;
    const stockee = lirePeriodeStockee();
    let d: string;
    let f: string;
    if (stockee) {
      d = stockee.debut;
      f = stockee.fin;
    } else if (periodeSof) {
      const annee = periodeSof.exercice_annee;
      d = debutAnneeIso(annee);
      f =
        periodeSof.date_situation?.slice(0, 10) ||
        `${annee}-${String(periodeSof.mois).padStart(2, "0")}-01`;
    } else {
      const y = new Date().getFullYear();
      d = debutAnneeIso(y);
      f = dateIsoAujourdhui();
    }
    setExerciceSof(exerciceDepuisPeriode(d, f));
    setPeriode({ from: parseIsoLocal(d), to: parseIsoLocal(f) });
    setDebut(d);
    setFin(f);
    // eslint-disable-next-line react-hooks/exhaustive-deps -- init once
  }, []);

  useEffect(() => {
    if (!ouvert) return;
    const d =
      dateDebutIso ??
      exerciceSof?.date_ouverture?.slice(0, 10) ??
      (exerciceSof ? debutAnneeIso(exerciceSof.annee) : debutAnneeIso(new Date().getFullYear()));
    const f =
      dateFinIso ??
      exerciceSof?.date_situation?.slice(0, 10) ??
      dateIsoAujourdhui();
    setDebut(d);
    setFin(f);
  }, [ouvert, exerciceSof, dateDebutIso, dateFinIso]);

  function valider() {
    if (!isoValide(debut) || !isoValide(fin)) {
      toast.error("Saisissez deux dates valides (AAAA-MM-JJ).");
      return;
    }
    if (debut > fin) {
      toast.error("La date de début doit être antérieure ou égale à la fin.");
      return;
    }
    const annee = Number(fin.slice(0, 4));
    if (annee < 1990 || annee > 2100) {
      toast.error("Année hors plage (1990–2100).");
      return;
    }
    const exo = exerciceDepuisPeriode(debut, fin);
    setExerciceSof(exo);
    setPeriode({ from: parseIsoLocal(debut), to: parseIsoLocal(fin) });
    ecrirePeriodeStockee({ debut, fin });
    toast.success(
      `Période ${formaterDateIsoFr(debut)} → ${formaterDateIsoFr(fin)} · exercice ${exo.annee}`,
    );
    setOuvert(false);
  }

  const anneeAffichee =
    exerciceSof?.annee ??
    periodeSof?.exercice_annee ??
    new Date().getFullYear();

  const libellePlage =
    dateDebutIso && dateFinIso
      ? `${formaterDateIsoFr(dateDebutIso)} → ${formaterDateIsoFr(dateFinIso)}`
      : null;

  return (
    <>
      <Button
        type="button"
        variant="outline"
        onClick={() => setOuvert(true)}
        className="h-9 w-auto min-w-0 shrink-0 justify-start gap-1.5 rounded-xl border-2 bg-card px-1.5 pr-2 font-normal shadow-sm hover:bg-card hover:shadow-md @md/topbar:h-10 @md/topbar:gap-2 @md/topbar:px-2 @md/topbar:pr-2.5"
        style={{
          borderColor: ouvert ? theme.topColor : `${theme.topColor}33`,
          boxShadow: ouvert ? `0 0 0 3px ${theme.topColor}22` : undefined,
        }}
        aria-label="Définir la période d'exercice"
      >
        <span
          className="flex size-6 shrink-0 items-center justify-center rounded-lg @md/topbar:size-7"
          style={{ background: theme.iconBg, color: theme.iconColor }}
        >
          <Landmark className="size-3.5" />
        </span>
        <span className="flex min-w-0 items-baseline gap-1.5">
          <span className="hidden text-[10px] font-semibold tracking-[0.14em] text-foreground/45 uppercase @3xl/topbar:inline">
            Exercice
          </span>
          <span className="tabular-nums text-[13px] font-semibold text-[#0f172a] @md/topbar:text-sm">
            {anneeAffichee}
          </span>
          {libellePlage ? (
            <span className="hidden max-w-[10.5rem] truncate text-[11px] text-muted-foreground @5xl/topbar:inline">
              {libellePlage}
            </span>
          ) : null}
        </span>
        <Badge className="hidden shrink-0 border-transparent bg-[#fef3c7] text-[#92400e] @4xl/topbar:inline-flex">
          Dev
        </Badge>
        <ChevronDown className="ml-0.5 size-3.5 shrink-0 text-muted-foreground" />
      </Button>

      <Dialog open={ouvert} onOpenChange={setOuvert}>
        <DialogContent className="gap-0 overflow-hidden p-0 sm:max-w-[420px]">
          <DialogHeader className="border-b border-[#e2e8f0] px-4 py-3.5 text-left">
            <DialogTitle className="text-[16px] font-semibold text-[#0f172a]">
              Période d&apos;exercice
            </DialogTitle>
            <DialogDescription className="text-[12.5px] leading-relaxed text-[#64748b]">
              Définissez la période (début → fin). L&apos;année de la date de fin
              devient l&apos;exercice actif (phase de développement).
            </DialogDescription>
          </DialogHeader>

          <div className="flex flex-col gap-3 px-4 py-4">
            <div
              className="grid gap-3"
              style={{ gridTemplateColumns: "1fr 1fr" }}
            >
              <label className="flex min-w-0 flex-col gap-1.5">
                <span className="text-[12.5px] font-semibold text-[#334155]">
                  Date de début
                </span>
                <input
                  type="date"
                  value={debut}
                  onChange={(e) => setDebut(e.target.value)}
                  className={champDateCls}
                  style={{
                    fontFamily: '"IBM Plex Mono", ui-monospace, monospace',
                  }}
                />
              </label>
              <label className="flex min-w-0 flex-col gap-1.5">
                <span className="text-[12.5px] font-semibold text-[#334155]">
                  Date de fin
                </span>
                <input
                  type="date"
                  value={fin}
                  onChange={(e) => setFin(e.target.value)}
                  className={champDateCls}
                  style={{
                    fontFamily: '"IBM Plex Mono", ui-monospace, monospace',
                  }}
                />
              </label>
            </div>
            <p className="text-[12px] text-[#64748b]">
              Exercice retenu après validation :{" "}
              <span className="font-semibold tabular-nums text-[#0f172a]">
                {isoValide(fin) ? fin.slice(0, 4) : "—"}
              </span>
            </p>
          </div>

          <DialogFooter className="border-t border-[#e2e8f0] bg-[#f8fafc] px-4 py-3 sm:justify-end">
            <Button
              type="button"
              variant="outline"
              onClick={() => setOuvert(false)}
              className="h-9"
            >
              Annuler
            </Button>
            <Button
              type="button"
              onClick={valider}
              className="h-9"
              style={{
                background: "linear-gradient(180deg, #2a7f62 0%, #1e6650 100%)",
                color: "#fff",
              }}
            >
              Valider
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </>
  );
}
