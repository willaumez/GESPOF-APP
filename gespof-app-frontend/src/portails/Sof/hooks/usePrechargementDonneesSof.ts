import { useEffect } from "react";
import { useQueryClient } from "@tanstack/react-query";
import { optionsOngletExecution } from "@/portails/Sof/api/execution/queries";
import { optionsPageDonnees, optionsPeriodeEnCours } from "@/portails/Sof/api/commun/queries";
import { optionsSituationSrot } from "@/portails/Sof/api/srot/queries";
import { optionsSyntheseReglements } from "@/portails/Sof/api/depenses/traitement-reglements";
import { optionsSyntheseCreditsDelegues } from "@/portails/Sof/api/depenses/traitement-credits-delegues";
import { optionsSyntheseAvances } from "@/portails/Sof/api/depenses/traitement-avances";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import { PAGES_ORACLE_PAR_CHEMIN } from "@/portails/Sof/lib/pages-oracle";
import { enregistrerPrechargement } from "@/shared/lib/prechargement";

/**
 * Au survol d'une entrée du menu SOF, précharge les données de la page pour la période
 * courante (le code de la page est préchargé par le routeur). Sans effet si les données sont
 * déjà fraîches (staleTime 30 s) ou en cours de chargement.
 *
 * Pages couvertes : les pages migrées vers TanStack Query (ajouter ici chaque page migrée), et
 * les données enregistrées des pages Oracle (lib/pages-oracle.ts).
 */
export function usePrechargementDonneesSof(): void {
  const contexte = useContexteRequetesSof();
  const queryClient = useQueryClient();

  useEffect(() => {
    // Période SROT pas encore résolue : rien à précharger (les pages attendent aussi).
    if (contexte.periodeId == null) return;

    const desinscriptions = [
      enregistrerPrechargement("/sof", () =>
        queryClient.prefetchQuery(optionsPeriodeEnCours(contexte)),
      ),
      enregistrerPrechargement("/sof/srot/situation", () =>
        queryClient.prefetchQuery(optionsSituationSrot(contexte)),
      ),
      // Onglet ouvert par défaut.
      enregistrerPrechargement("/sof/execution/depenses", () =>
        queryClient.prefetchQuery(optionsOngletExecution(contexte, { onglet: "titres-natures" })),
      ),
      enregistrerPrechargement("/sof/depenses/reglements/traitement", () =>
        queryClient.prefetchQuery(optionsSyntheseReglements(contexte)),
      ),
      enregistrerPrechargement("/sof/depenses/credits-delegues/traitement", () =>
        queryClient.prefetchQuery(optionsSyntheseCreditsDelegues(contexte)),
      ),
      enregistrerPrechargement("/sof/depenses/avances/traitement", () =>
        queryClient.prefetchQuery(optionsSyntheseAvances(contexte)),
      ),
      ...Object.entries(PAGES_ORACLE_PAR_CHEMIN).map(([chemin, pageCode]) =>
        enregistrerPrechargement(chemin, () =>
          queryClient.prefetchQuery(optionsPageDonnees(contexte, pageCode)),
        ),
      ),
    ];
    return () => desinscriptions.forEach((desinscrire) => desinscrire());
  }, [contexte, queryClient]);
}
