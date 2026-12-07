import { queryOptions, useQuery, type Query } from "@tanstack/react-query";
import {
  historiqueProductionExecutionDepenses,
  obtenirExecutionControles,
  obtenirExecutionMissions,
  obtenirExecutionTitres,
  obtenirExecutionTitresNatures,
  obtenirHorsOrdonnances,
  type ExecDepensesProduction,
} from "@/portails/Sof/api/execution/execution";
import {
  contexteDeCle,
  enTetesSof,
  memeContexte,
  type ContexteRequetesSof,
} from "@/portails/Sof/api/commun/contexte-requetes";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import { estProductionTerminee, INTERVALLE_SUIVI_JOB_MS } from "@/portails/Sof/lib/suivi-job";
import { clesExecution, type ParametresOngletExecution } from "./keys";

/** Réponse brute de l'API pour l'onglet demandé (la page en dérive lignes, KPI, sources…). */
export type ResultatOngletExecution =
  | { onglet: "titres"; donnees: Awaited<ReturnType<typeof obtenirExecutionTitres>> }
  | { onglet: "titres-natures"; donnees: Awaited<ReturnType<typeof obtenirExecutionTitresNatures>> }
  | { onglet: "missions"; donnees: Awaited<ReturnType<typeof obtenirExecutionMissions>> }
  | { onglet: "hors-ordonnances"; donnees: Awaited<ReturnType<typeof obtenirHorsOrdonnances>> }
  | { onglet: "controles"; donnees: Awaited<ReturnType<typeof obtenirExecutionControles>> };

async function lireOnglet(
  contexte: ContexteRequetesSof,
  parametres: ParametresOngletExecution,
  signal: AbortSignal,
): Promise<ResultatOngletExecution> {
  const options = { signal, contexteSof: enTetesSof(contexte) };
  const periodeId = contexte.periodeId;
  switch (parametres.onglet) {
    case "titres":
      return { onglet: "titres", donnees: await obtenirExecutionTitres(periodeId, false, options) };
    case "titres-natures":
      return { onglet: "titres-natures", donnees: await obtenirExecutionTitresNatures(periodeId, false, options) };
    case "missions":
      return { onglet: "missions", donnees: await obtenirExecutionMissions(periodeId, false, options) };
    case "hors-ordonnances":
      return {
        onglet: "hors-ordonnances",
        donnees: await obtenirHorsOrdonnances(
          periodeId,
          { page: parametres.page, pageSize: parametres.taille },
          options,
        ),
      };
    case "controles":
      return { onglet: "controles", donnees: await obtenirExecutionControles(periodeId, false, options) };
  }
}

/** Options réutilisées par le hook et par le préchargement au survol du menu. */
export function optionsOngletExecution(
  contexte: ContexteRequetesSof,
  parametres: ParametresOngletExecution,
) {
  return queryOptions({
    queryKey: clesExecution.onglet(contexte, parametres),
    queryFn: ({ signal }) => lireOnglet(contexte, parametres, signal),
  });
}

/**
 * Données d'un onglet de « Exécution des dépenses ». `actif` : la page n'interroge l'API
 * qu'une fois l'instantané Oracle/PostgreSQL de la page prêt (useDonneesOracle).
 *
 * Changement de page ou de taille (même onglet, même période) : la page affichée reste visible
 * pendant le chargement. Jamais entre deux onglets (colonnes différentes) ni deux périodes.
 */
export function useOngletExecutionQuery(parametres: ParametresOngletExecution, actif: boolean) {
  const contexte = useContexteRequetesSof();
  return useQuery({
    ...optionsOngletExecution(contexte, parametres),
    enabled: actif,
    placeholderData: (precedentes, requetePrecedente) => {
      if (!precedentes || !requetePrecedente) return undefined;
      const cle = requetePrecedente.queryKey;
      const contextePrecedent = contexteDeCle(cle);
      const parametresPrecedents = cle[cle.length - 1] as ParametresOngletExecution | undefined;
      const memeOnglet = parametresPrecedents?.onglet === parametres.onglet;
      return contextePrecedent && memeContexte(contextePrecedent, contexte) && memeOnglet
        ? precedentes
        : undefined;
    },
  });
}

type HistoriqueProductions = { productions: ExecDepensesProduction[] };

/**
 * Historique des productions d'exécution des dépenses. Tant qu'une production est EN_COURS
 * (worker Messenger), il est relu toutes les 2,5 s ; `suivre = false` suspend ce suivi
 * (ex. un suivi détaillé est déjà en cours).
 */
export function useHistoriqueProductionsDepensesQuery(exercice: number | null, suivre: boolean) {
  const contexte = useContexteRequetesSof();
  return useQuery({
    queryKey: clesExecution.productionsDepenses(contexte, exercice),
    queryFn: ({ signal }) =>
      historiqueProductionExecutionDepenses(exercice as number, {
        signal,
        contexteSof: enTetesSof(contexte),
      }),
    enabled: exercice != null,
    refetchInterval: (requete: Query<HistoriqueProductions>) =>
      suivre && (requete.state.data?.productions ?? []).some((p) => !estProductionTerminee(p))
        ? INTERVALLE_SUIVI_JOB_MS
        : false,
  });
}
