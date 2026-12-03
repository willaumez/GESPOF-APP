import { useEffect, useState } from "react";
import { ChevronDown, Landmark } from "lucide-react";
import { toast } from "sonner";
import { usePeriode } from "@/portails/Sof/hooks/PeriodeContext";
import {
  ecrirePeriodeDevStockee,
  exerciceDepuisPeriodeDev,
  isoValide,
  parseIsoLocal,
  resoudrePeriodeDev,
} from "@/portails/Sof/lib/exercice-dev";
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

const champDateCls =
  "h-[42px] w-full rounded-md border border-[#cbd5e1] bg-white px-2.5 text-sm text-[#0f172a] outline-none focus:border-[#2a7f62] focus:ring-2 focus:ring-[rgba(42,127,98,.12)]";

/**
 * Sélecteur d’exercice SOF (phase de développement) —
 * période (deux dates) ; l’année de la date de fin devient l’exercice.
 * Mémorisé dans localStorage (défaut 01/01/2022 → 20/02/2022).
 */
export function SofExercicePicker() {
  const theme = getPortalMenu("sof").theme;
  const {
    exerciceSof,
    setExerciceSof,
    setPeriode,
    dateDebutIso,
    dateFinIso,
  } = usePeriode();
  const [ouvert, setOuvert] = useState(false);
  const init = resoudrePeriodeDev();
  const [debut, setDebut] = useState(init.debut);
  const [fin, setFin] = useState(init.fin);

  // Persiste le défaut si aucune valeur stockée (1re visite Dev).
  useEffect(() => {
    const plage = resoudrePeriodeDev();
    ecrirePeriodeDevStockee(plage);
    setExerciceSof(exerciceDepuisPeriodeDev(plage.debut, plage.fin));
    setPeriode({ from: parseIsoLocal(plage.debut), to: parseIsoLocal(plage.fin) });
    setDebut(plage.debut);
    setFin(plage.fin);
    // eslint-disable-next-line react-hooks/exhaustive-deps -- init once
  }, []);

  useEffect(() => {
    if (!ouvert) return;
    const d = dateDebutIso ?? exerciceSof?.date_ouverture?.slice(0, 10) ?? init.debut;
    const f = dateFinIso ?? exerciceSof?.date_situation?.slice(0, 10) ?? init.fin;
    setDebut(d);
    setFin(f);
  }, [ouvert, exerciceSof, dateDebutIso, dateFinIso, init.debut, init.fin]);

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
    const exo = exerciceDepuisPeriodeDev(debut, fin);
    setExerciceSof(exo);
    setPeriode({ from: parseIsoLocal(debut), to: parseIsoLocal(fin) });
    ecrirePeriodeDevStockee({ debut, fin });
    toast.success(
      `Période ${formaterDateIsoFr(debut)} → ${formaterDateIsoFr(fin)} · exercice ${exo.annee}`,
    );
    setOuvert(false);
  }

  const anneeAffichee = exerciceSof?.annee ?? Number(fin.slice(0, 4));

  const libellePlage =
    dateDebutIso && dateFinIso
      ? `${formaterDateIsoFr(dateDebutIso)} → ${formaterDateIsoFr(dateFinIso)}`
      : null;

  const titreBouton = libellePlage
    ? `Période ${libellePlage} · exercice ${anneeAffichee}`
    : `Exercice ${anneeAffichee}`;

  return (
    <>
      <Button
        type="button"
        variant="outline"
        onClick={() => setOuvert(true)}
        title={titreBouton}
        className="h-8 max-w-full min-w-0 justify-start gap-1 rounded-xl border-2 bg-card px-1.5 pr-1.5 font-normal shadow-sm hover:bg-card hover:shadow-md @md/topbar:h-9 @md/topbar:gap-1.5 @md/topbar:px-2 @md/topbar:pr-2 @3xl/topbar:h-10 @3xl/topbar:gap-2 @3xl/topbar:pr-2.5"
        style={{
          borderColor: ouvert ? theme.topColor : `${theme.topColor}33`,
          boxShadow: ouvert ? `0 0 0 3px ${theme.topColor}22` : undefined,
        }}
        aria-label="Définir la période d'exercice"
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
        <Badge className="hidden shrink-0 border-transparent bg-[#fef3c7] px-1.5 text-[10px] text-[#92400e] @5xl/topbar:inline-flex">
          Dev
        </Badge>
        <ChevronDown className="size-3.5 shrink-0 text-muted-foreground" />
      </Button>

      <Dialog open={ouvert} onOpenChange={setOuvert}>
        <DialogContent className="gap-0 overflow-hidden p-0 sm:max-w-[420px]">
          <DialogHeader className="border-b border-[#e2e8f0] px-4 py-3.5 text-left">
            <DialogTitle className="text-[16px] font-semibold text-[#0f172a]">
              Période d&apos;exercice
            </DialogTitle>
            <DialogDescription className="text-[12.5px] leading-relaxed text-[#64748b]">
              Définissez la période (début → fin). L&apos;année de la date de fin
              devient l&apos;exercice actif (mémorisé pour toute la phase de
              développement).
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
