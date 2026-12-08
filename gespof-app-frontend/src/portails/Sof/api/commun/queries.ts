import { queryOptions, useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import {
  basculerPointAttention,
  obtenirPeriodeEnCours,
  ouvrirPeriodeSuivante,
} from "@/portails/Sof/api/commun/periode-en-cours";
import { enTetesSof, type ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import { clesPagesDonnees, clesPeriodeEnCours } from "./keys";
import { lirePageDonnees } from "./page-donnees";

/** Options réutilisées par le hook et par le préchargement au survol du menu. */
export function optionsPeriodeEnCours(contexte: ContexteRequetesSof) {
  return queryOptions({
    queryKey: clesPeriodeEnCours.synthese(contexte),
    queryFn: ({ signal }) =>
      obtenirPeriodeEnCours(contexte.periodeId ?? undefined, {
        signal,
        contexteSof: enTetesSof(contexte),
      }),
    // Sans période SROT résolue, l'API choisirait l'exercice courant : on attend la période.
    enabled: contexte.periodeId != null,
  });
}

/**
 * Données enregistrées d'une page Oracle (instantané PostgreSQL, rafraîchi en arrière-plan
 * toutes les 30 min tant qu'un utilisateur est connecté). Réutilisées par useDonneesOracle
 * et par le préchargement au survol du menu.
 */
export function optionsPageDonnees(contexte: ContexteRequetesSof, pageCode: string) {
  return queryOptions({
    queryKey: clesPagesDonnees.page(contexte, pageCode),
    queryFn: ({ signal }) =>
      lirePageDonnees(pageCode, { signal, contexteSof: enTetesSof(contexte) }),
    // La plage de la topbar doit être connue (en-têtes X-SOF-Date-*).
    enabled: Boolean(contexte.debut && contexte.fin),
  });
}

export function usePeriodeEnCoursQuery() {
  return useQuery(optionsPeriodeEnCours(useContexteRequetesSof()));
}

/** Coche / décoche un point d'attention : la réponse remplace la synthèse en cache. */
export function useBasculerPointAttentionMutation() {
  const queryClient = useQueryClient();
  const contexte = useContexteRequetesSof();
  return useMutation({
    mutationFn: basculerPointAttention,
    onSuccess: (synthese) => {
      queryClient.setQueryData(clesPeriodeEnCours.synthese(contexte), synthese);
    },
  });
}

/**
 * Ouvre la période suivante : la synthèse renvoyée remplace celle en cache, et toutes les
 * autres données SOF sont rafraîchies (statuts de période, SROT…).
 */
export function useOuvrirPeriodeSuivanteMutation() {
  const queryClient = useQueryClient();
  const contexte = useContexteRequetesSof();
  return useMutation({
    mutationFn: ouvrirPeriodeSuivante,
    onSuccess: (resultat) => {
      const cle = clesPeriodeEnCours.synthese(contexte);
      queryClient.setQueryData(cle, resultat.synthese);
      void queryClient.invalidateQueries({
        predicate: (requete) =>
          requete.queryKey[0] === "sof" && requete.queryKey[1] !== clesPeriodeEnCours.racine[1],
      });
    },
  });
}
