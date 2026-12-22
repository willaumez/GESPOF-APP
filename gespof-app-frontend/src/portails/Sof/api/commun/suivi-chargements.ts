import { queryOptions, useMutation, useQueryClient, type Query } from "@tanstack/react-query";
import { requeteApi } from "@/shared/lib/api";
import { CLE_RACINE_SOF } from "./contexte-requetes";
import { ENDPOINTS_COMMUN } from "./endpoints";

/** Suivi des chargements en arrière-plan : outil de développement, la route n'existe qu'en « dev ». */

export type EtatChargement = "EN_ATTENTE" | "EN_COURS" | "OK" | "SAUTE" | "ERREUR" | "INTERROMPU";
export type TypeChargement = "page" | "lecture" | "traitement" | "actualisation" | "production";

export interface ElementChargement {
  id: string;
  type: TypeChargement;
  code: string;
  libelle: string;
  /** Plage de dates chargée (AAAA-MM-JJ). */
  debut: string | null;
  fin: string | null;
  etat: EtatChargement;
  depuis: string | null;
  termine_le: string | null;
  duree_secondes: number | null;
  progression: number | null;
  message: string | null;
}

export interface FileChargements {
  code: string;
  libelle: string;
  en_attente: number;
  en_cours: number;
  /** Programmés pour plus tard (prochain cycle). */
  differes: number;
  plus_ancien: string | null;
  /** « repos » : file vide, on ne sait pas si un worker l'écoute. */
  worker: "actif" | "absent" | "repos";
}

export interface SuiviChargements {
  maintenant: string;
  cycle: {
    actif: boolean;
    motif: string | null;
    /** Dernier cycle, quel qu'en soit le déclencheur (connexion, plage choisie, cycle automatique). */
    dernier: string | null;
    /** Prochain cycle automatique. */
    prochain: string | null;
    /** Durée entre deux cycles automatiques (SOF_SYNC_INTERVAL). */
    intervalle_secondes: number;
    sessions: number;
  };
  files: FileChargements[];
  elements: ElementChargement[];
}

const CLE = [...CLE_RACINE_SOF, "dev", "chargements"] as const;

/**
 * « vider » : retire de la liste les chargements terminés, sans toucher aux données.
 * « annuler » : annule en plus ceux qui attendent ou qui tournent. La réponse est la liste à jour.
 */
export function useActionChargements() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (action: "vider" | "annuler") =>
      requeteApi<SuiviChargements>(`${ENDPOINTS_COMMUN.DEV_CHARGEMENTS}/${action === "vider" ? "historique/vider" : "annuler"}`, { method: "POST" }),
    // Une lecture partie avant l'action ne doit pas remettre l'ancienne liste.
    onMutate: () => queryClient.cancelQueries({ queryKey: CLE }),
    onSuccess: (suivi) => queryClient.setQueryData(CLE, suivi),
  });
}

const enActivite = (suivi: SuiviChargements | undefined) => suivi?.elements.some((e) => e.etat === "EN_COURS" || e.etat === "EN_ATTENTE") ?? false;

/**
 * Interrogation régulière, plus rapide quand la liste est ouverte ou qu'un chargement est en
 * cours. Suspendue quand l'onglet du navigateur est masqué, et reprise dès qu'il redevient visible.
 */
export function optionsSuiviChargements(ouvert: boolean) {
  return queryOptions({
    queryKey: CLE,
    queryFn: ({ signal }) => requeteApi<SuiviChargements>(ENDPOINTS_COMMUN.DEV_CHARGEMENTS, { signal }),
    refetchInterval: (requete: Query<SuiviChargements>) => (ouvert ? 3_000 : enActivite(requete.state.data) ? 5_000 : 10_000),
    refetchOnWindowFocus: "always" as const,
    retry: false,
    staleTime: 0,
  });
}
