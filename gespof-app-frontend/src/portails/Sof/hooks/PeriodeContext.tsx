import {
  createContext,
  useContext,
  useEffect,
  useMemo,
  useState,
  type ReactNode,
} from "react";
import type { DateRange } from "react-day-picker";
import { useQueryClient } from "@tanstack/react-query";
import { isoLocal } from "@/shared/components/date/PeriodDatePicker";
import { listerPeriodes } from "@/portails/Sof/api/referentiels/referentiel";
import {
  construireContexteRequetesSof,
  contexteDeCle,
  memeContexte,
  type ContexteRequetesSof,
} from "@/portails/Sof/api/commun/contexte-requetes";
import {
  ecrirePeriodeActiveHeader,
  ecrirePlageActiveHeaders,
  formatPeriodeActiveHeader,
} from "@/portails/Sof/lib/periode-active";
import {
  exerciceDepuisPeriodeDev,
  periodeDevVersDateRange,
  resoudrePeriodeDev,
} from "@/portails/Sof/lib/exercice-dev";
import type {
  ExerciceSof,
  PeriodeSof,
} from "@/portails/Sof/types/referentiel.interface";

export { isoLocal };

interface PeriodeContextValue {
  periode: DateRange | undefined;
  setPeriode: (range: DateRange | undefined) => void;
  /** Période SROT sélectionnée (API sof_periode). */
  periodeSof: PeriodeSof | null;
  setPeriodeSof: (p: PeriodeSof | null) => void;
  /** Exercice de travail (année globale du shell SOF — Dev topbar). */
  exerciceSof: ExerciceSof | null;
  setExerciceSof: (e: ExerciceSof | null) => void;
  dateDebutIso: string | null;
  dateFinIso: string | null;
  /** Contexte à placer dans les clés de requête TanStack (voir api/contexte-requetes). */
  contexteRequetes: ContexteRequetesSof;
}

const PeriodeContext = createContext<PeriodeContextValue | null>(null);

function bootstrapDev() {
  const plage = resoudrePeriodeDev();
  return {
    plage,
    periode: periodeDevVersDateRange(plage),
    exercice: exerciceDepuisPeriodeDev(plage.debut, plage.fin),
  };
}

/** Période unique du portail SOF — partagée par toutes les pages. */
export function PeriodeProvider({ children }: { children: ReactNode }) {
  const initial = useMemo(() => bootstrapDev(), []);
  const [periode, setPeriode] = useState<DateRange | undefined>(initial.periode);
  const [periodeSof, setPeriodeSof] = useState<PeriodeSof | null>(null);
  const [exerciceSof, setExerciceSof] = useState<ExerciceSof | null>(
    initial.exercice,
  );
  const dateDebutIso = periode?.from ? isoLocal(periode.from) : null;
  const dateFinIso = periode?.to ? isoLocal(periode.to) : null;
  const queryClient = useQueryClient();
  const contexteRequetes = useMemo(
    () => construireContexteRequetesSof(periodeSof, dateDebutIso, dateFinIso),
    [periodeSof, dateDebutIso, dateFinIso],
  );

  // Changement de période : annule les requêtes encore en cours pour un AUTRE contexte (elles
  // n'intéressent plus l'écran et occupent le serveur). Celles du nouveau contexte continuent.
  useEffect(() => {
    void queryClient.cancelQueries({
      predicate: (requete) => {
        const contexte = contexteDeCle(requete.queryKey);
        return contexte !== null && !memeContexte(contexte, contexteRequetes);
      },
    });
  }, [contexteRequetes, queryClient]);

  // Lot 5 : mémorise AAAA-MM pour que chaque appel API SOF envoie X-SOF-Periode.
  useEffect(() => {
    if (periodeSof?.exercice_annee && periodeSof?.mois) {
      ecrirePeriodeActiveHeader(
        formatPeriodeActiveHeader(periodeSof.exercice_annee, periodeSof.mois),
      );
    } else if (dateFinIso && /^\d{4}-\d{2}/.test(dateFinIso)) {
      // Repli : mois de la date de fin topbar (Dev).
      ecrirePeriodeActiveHeader(dateFinIso.slice(0, 7));
    } else {
      ecrirePeriodeActiveHeader(null);
    }
  }, [periodeSof, dateFinIso]);

  useEffect(() => {
    ecrirePlageActiveHeaders(dateDebutIso, dateFinIso);
  }, [dateDebutIso, dateFinIso]);

  // Aligne le mois SROT sur la date de fin topbar.
  useEffect(() => {
    if (!dateFinIso || !/^\d{4}-\d{2}-\d{2}$/.test(dateFinIso)) return;
    const annee = Number(dateFinIso.slice(0, 4));
    const mois = Number(dateFinIso.slice(5, 7));
    if (!Number.isFinite(annee) || mois < 1 || mois > 12) return;

    let actif = true;

    async function sync(essai = 0): Promise<void> {
      try {
        const res = await listerPeriodes(annee);
        if (!actif) return;
        const liste = res.periodes ?? [];
        const cible =
          liste.find((p) => p.exercice_annee === annee && p.mois === mois) ??
          liste.find((p) => p.exercice_annee === annee) ??
          null;
        if (!cible) {
          setPeriodeSof(null);
          return;
        }
        setPeriodeSof((prev) =>
          prev?.id === cible.id && prev.exercice_annee === cible.exercice_annee
            ? prev
            : cible,
        );
      } catch {
        if (!actif || essai >= 4) return;
        await new Promise((r) => setTimeout(r, 1500 * (essai + 1)));
        if (actif) await sync(essai + 1);
      }
    }

    void sync();

    return () => {
      actif = false;
    };
  }, [dateFinIso, exerciceSof?.annee]);

  const value = useMemo(
    () => ({
      periode,
      setPeriode,
      periodeSof,
      setPeriodeSof,
      exerciceSof,
      setExerciceSof,
      dateDebutIso,
      dateFinIso,
      contexteRequetes,
    }),
    [periode, periodeSof, exerciceSof, dateDebutIso, dateFinIso, contexteRequetes],
  );

  return (
    <PeriodeContext.Provider value={value}>{children}</PeriodeContext.Provider>
  );
}

export function usePeriode(): PeriodeContextValue {
  const ctx = useContext(PeriodeContext);
  if (!ctx) {
    throw new Error("usePeriode must be used within PeriodeProvider");
  }
  return ctx;
}
