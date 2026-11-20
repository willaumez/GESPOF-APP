import {
  createContext,
  useContext,
  useEffect,
  useMemo,
  useState,
  type ReactNode,
} from "react";
import type { DateRange } from "react-day-picker";
import { isoLocal } from "@/shared/components/date/PeriodDatePicker";
import {
  ecrirePeriodeActiveHeader,
  ecrirePlageActiveHeaders,
  formatPeriodeActiveHeader,
} from "@/portails/Sof/lib/periode-active";
import type {
  ExerciceSof,
  PeriodeSof,
} from "@/portails/Sof/types/referentiel.interface";

function debutMois(date: Date): Date {
  return new Date(date.getFullYear(), date.getMonth(), 1);
}

export { isoLocal };

function periodeParDefaut(): DateRange {
  return { from: debutMois(new Date()), to: new Date() };
}

interface PeriodeContextValue {
  periode: DateRange | undefined;
  setPeriode: (range: DateRange | undefined) => void;
  /** Période SROT sélectionnée (API sof_periode). */
  periodeSof: PeriodeSof | null;
  setPeriodeSof: (p: PeriodeSof | null) => void;
  /** Exercice de travail (année globale du shell SOF). */
  exerciceSof: ExerciceSof | null;
  setExerciceSof: (e: ExerciceSof | null) => void;
  dateDebutIso: string | null;
  dateFinIso: string | null;
}

const PeriodeContext = createContext<PeriodeContextValue | null>(null);

/** Période unique du portail SOF — partagée par toutes les pages. */
export function PeriodeProvider({ children }: { children: ReactNode }) {
  const [periode, setPeriode] = useState<DateRange | undefined>(periodeParDefaut);
  const [periodeSof, setPeriodeSof] = useState<PeriodeSof | null>(null);
  const [exerciceSof, setExerciceSof] = useState<ExerciceSof | null>(null);
  const dateDebutIso = periode?.from ? isoLocal(periode.from) : null;
  const dateFinIso = periode?.to ? isoLocal(periode.to) : null;

  // Lot 5 : mémorise AAAA-MM pour que chaque appel API SOF envoie X-SOF-Periode.
  useEffect(() => {
    if (periodeSof?.exercice_annee && periodeSof?.mois) {
      ecrirePeriodeActiveHeader(
        formatPeriodeActiveHeader(periodeSof.exercice_annee, periodeSof.mois),
      );
    } else if (dateFinIso && /^\d{4}-\d{2}/.test(dateFinIso)) {
      // Repli : mois de la date de fin topbar.
      ecrirePeriodeActiveHeader(dateFinIso.slice(0, 7));
    } else {
      ecrirePeriodeActiveHeader(null);
    }
  }, [periodeSof, dateFinIso]);

  // Lot 18 : plage topbar → X-SOF-Date-Debut / X-SOF-Date-Fin.
  useEffect(() => {
    ecrirePlageActiveHeaders(dateDebutIso, dateFinIso);
  }, [dateDebutIso, dateFinIso]);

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
    }),
    [periode, periodeSof, exerciceSof, dateDebutIso, dateFinIso],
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
