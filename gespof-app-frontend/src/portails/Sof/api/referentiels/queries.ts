import {
  queryOptions,
  useMutation,
  useQueryClient,
  type QueryClient,
} from "@tanstack/react-query";
import { enTetesSof, type ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import type {
  DomaineFlechageCode,
  SaisieRegleFlechage,
  SensFlechage,
} from "@/portails/Sof/types/regles-flechage.interface";
import { clesFlechage, clesReferentiels } from "./keys";
import { creerExercice, listerExercices, listerPeriodes, ouvrirPeriode } from "./referentiel";

/** Rafraîchit les points rouges du menu Référentiels après un import / CRUD. */
export function invaliderCompletudeReferentiels(queryClient: QueryClient): void {
  void queryClient.invalidateQueries({ queryKey: clesReferentiels.completude() });
}
import {
  ajouterRegleBrouillon,
  annulerBrouillonFlechage,
  enregistrerPrefixeAd,
  lireArbreFlechage,
  lireBrouillonFlechage,
  lireCouvertureFlechage,
  lireImpactFlechage,
  lireParTypeFlechage,
  lirePhrasesTable,
  lireValeursFlechage,
  modifierRegleBrouillon,
  publierBrouillonFlechage,
  retirerRegleBrouillon,
  type ReferenceFlechage,
} from "./regles-flechage";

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

/** « Définir l'exercice » : crée l'année et ouvre un mois, puis rafraîchit la liste. */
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

/** Ouvre un mois de l'exercice, puis rafraîchit ses mois. */
export function useOuvrirPeriodeMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ annee, mois }: { annee: number; mois: number }) => ouvrirPeriode(annee, mois),
    onSuccess: (_res, { annee }) => queryClient.invalidateQueries({ queryKey: clesReferentiels.periodes(annee) }),
  });
}

/* --- Règles de fléchage (page simple) ---------------------------------------------------- */

function referenceDe(contexte: ContexteRequetesSof): ReferenceFlechage {
  return { periodeId: contexte.periodeId, date: contexte.fin };
}

export function optionsArbreFlechage(contexte: ContexteRequetesSof, sens: SensFlechage, brouillon: boolean) {
  return queryOptions({
    queryKey: clesFlechage.arbre(contexte, sens, brouillon),
    queryFn: ({ signal }) =>
      lireArbreFlechage({ ...referenceDe(contexte), sens, brouillon }, { signal, contexteSof: enTetesSof(contexte) }),
  });
}

export function optionsParTypeFlechage(contexte: ContexteRequetesSof, sens: SensFlechage, brouillon: boolean) {
  return queryOptions({
    queryKey: clesFlechage.parType(contexte, sens, brouillon),
    queryFn: ({ signal }) =>
      lireParTypeFlechage({ ...referenceDe(contexte), sens, brouillon }, { signal, contexteSof: enTetesSof(contexte) }),
  });
}

/** Brouillon en phrases : Chef SOF seulement (enabled). */
export function optionsBrouillonFlechage(contexte: ContexteRequetesSof, enabled: boolean) {
  return queryOptions({
    queryKey: clesFlechage.brouillon(contexte),
    queryFn: ({ signal }) => lireBrouillonFlechage(referenceDe(contexte), { signal, contexteSof: enTetesSof(contexte) }),
    enabled,
  });
}

/** Opérations non fléchées de la période (traitement différé côté serveur). */
export function optionsCouvertureFlechage(contexte: ContexteRequetesSof) {
  return queryOptions({
    queryKey: clesFlechage.couverture(contexte),
    queryFn: ({ signal }) => lireCouvertureFlechage(contexte.periodeId ?? undefined, { signal }),
    enabled: contexte.periodeId != null,
    staleTime: 5 * 60_000,
  });
}

export function optionsImpactFlechage() {
  return queryOptions({
    queryKey: clesFlechage.impact(),
    queryFn: ({ signal }) => lireImpactFlechage(undefined, { signal }),
  });
}

export function optionsValeursFlechage(contexte: ContexteRequetesSof, colonne: string, domaine: DomaineFlechageCode) {
  return queryOptions({
    queryKey: clesFlechage.valeurs(contexte, colonne, domaine),
    queryFn: ({ signal }) =>
      lireValeursFlechage(colonne, domaine, contexte.fin ?? undefined, { signal, contexteSof: enTetesSof(contexte) }),
    staleTime: 5 * 60_000,
  });
}

export function optionsPhrasesTable(table: string, version: number | null) {
  return queryOptions({
    queryKey: clesFlechage.phrases(table, version),
    queryFn: ({ signal }) => lirePhrasesTable(table, version, { signal }),
  });
}

/** Mutations du brouillon : chacune rafraîchit toute la page (préfixe `flechage`). */
export function useMutationsBrouillonFlechage(contexte: ContexteRequetesSof) {
  const queryClient = useQueryClient();
  const ref = referenceDe(contexte);
  const rafraichir = () => queryClient.invalidateQueries({ queryKey: clesFlechage.racine });

  return {
    ajouter: useMutation({
      mutationFn: (saisie: SaisieRegleFlechage) => ajouterRegleBrouillon(saisie, ref),
      onSuccess: rafraichir,
    }),
    modifier: useMutation({
      mutationFn: (v: { table: string; cle: string; code?: string; titre?: number; note?: string }) =>
        modifierRegleBrouillon(v.table, v.cle, { code: v.code, titre: v.titre, note: v.note }, ref),
      onSuccess: rafraichir,
    }),
    retirer: useMutation({
      mutationFn: (v: { table: string; cle: string }) => retirerRegleBrouillon(v.table, v.cle, ref),
      onSuccess: rafraichir,
    }),
    annuler: useMutation({ mutationFn: annulerBrouillonFlechage, onSuccess: rafraichir }),
    publier: useMutation({
      mutationFn: publierBrouillonFlechage,
      onSuccess: () => {
        void rafraichir();
        // Les pages Dépenses relisent leurs règles (invalidation côté serveur à la publication).
        void queryClient.invalidateQueries({ queryKey: clesReferentiels.racine });
      },
    }),
    prefixeAd: useMutation({
      mutationFn: (v: { annee: number; prefixe: number }) => enregistrerPrefixeAd(v.annee, v.prefixe),
      onSuccess: rafraichir,
    }),
  };
}
