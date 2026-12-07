import { useEffect } from "react";
import {
  estProductionTerminee,
  INTERVALLE_SUIVI_JOB_MS,
  type EtatJobProduction,
} from "@/portails/Sof/lib/suivi-job";

/**
 * Recharge une liste de productions (historique) tant qu'au moins une est « EN_COURS ».
 *
 * Permet de quitter la page pendant une production puis d'y revenir : la progression reprend
 * à l'affichage. `actif = false` suspend le rechargement (ex. un suivi détaillé est déjà en
 * cours via `suivreJob`, inutile de doubler les appels).
 */
export function useRechargementPendantJobs(
  productions: ReadonlyArray<Pick<EtatJobProduction, "etat_job">>,
  recharger: () => unknown,
  actif = true,
): void {
  const enCours = actif && productions.some((p) => !estProductionTerminee(p));

  useEffect(() => {
    if (!enCours) return;
    const minuterie = window.setTimeout(() => {
      void recharger();
    }, INTERVALLE_SUIVI_JOB_MS);
    return () => window.clearTimeout(minuterie);
    // `productions` change à chaque rechargement : relance la minuterie suivante.
  }, [enCours, productions, recharger]);
}
