import { queryOptions, useMutation, useQueryClient } from "@tanstack/react-query";
import { clesReferentiels } from "./keys";
import { creerExercice, listerExercices, listerPeriodes } from "./referentiel";

/** Exercices SOF, plus récents d'abord. */
export function optionsExercices() {
  return queryOptions({
    queryKey: clesReferentiels.exercices(),
    queryFn: ({ signal }) => listerExercices({ signal }),
    select: (res) => [...(res.exercices ?? [])].sort((a, b) => b.annee - a.annee),
  });
}

/** Périodes mensuelles d'un exercice, de janvier à décembre. */
export function optionsPeriodesExercice(annee: number | null) {
  return queryOptions({
    queryKey: clesReferentiels.periodes(annee ?? 0),
    queryFn: ({ signal }) => listerPeriodes(annee ?? undefined, { signal }),
    select: (res) =>
      [...(res.periodes ?? [])]
        .filter((p) => p.exercice_annee === annee)
        .sort((a, b) => a.mois - b.mois),
    enabled: annee != null,
  });
}

/** « Définir l'exercice » : crée l'année et ses 12 mois, puis rafraîchit la liste. */
export function useCreerExerciceMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: creerExercice,
    onSuccess: (_res, annee) => {
      void queryClient.invalidateQueries({ queryKey: clesReferentiels.exercices() });
      void queryClient.invalidateQueries({ queryKey: clesReferentiels.periodes(annee) });
    },
  });
}
