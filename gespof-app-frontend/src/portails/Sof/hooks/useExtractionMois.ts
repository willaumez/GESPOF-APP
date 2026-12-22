import { useCallback, useEffect, useRef, useState } from "react";
import { useQuery } from "@tanstack/react-query";
import type { ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import { optionsPeriodesExercice } from "@/portails/Sof/api/referentiels/queries";
import { messageErreur } from "@/portails/Sof/components/traitement-recettes/styles";
import type { TraitementDiffere } from "@/portails/Sof/lib/requete-differee";

/**
 * Extraction Oracle des pages « Traitement du mois » : progression par période, et lancement
 * automatique à l'ouverture quand PostgreSQL n'a encore rien pour la période.
 *
 * Les extractions passent par la file `sof_page_active`, qui a son worker réservé : elles
 * n'attendent ni les chargements en arrière-plan, ni les productions.
 */

/** Périodes dont l'extraction a échoué : pas de nouvel essai automatique avant un rechargement de l'application. */
const echecs = new Set<string>();
/** Extraction en cours par domaine : le serveur refuse deux extractions simultanées d'un même domaine. */
const enCours = new Map<string, { cle: string; fin: Promise<unknown> }>();

const cleExtraction = (domaine: string, c: ContexteRequetesSof) => `${domaine}|${c.debut}|${c.fin}`;

/** Du 1er au dernier jour d'un même mois. */
function estMoisEntier({ debut, fin }: ContexteRequetesSof): boolean {
  if (!debut || !fin || debut.slice(0, 7) !== fin.slice(0, 7) || !debut.endsWith("-01")) return false;
  return Number(fin.slice(8, 10)) === new Date(Number(fin.slice(0, 4)), Number(fin.slice(5, 7)), 0).getDate();
}

type Suivi = { progression: string | null; erreur: string | null };
const REPOS: Suivi = { progression: null, erreur: null };

/** Progression et erreur de la période affichée : changer de mois ne montre pas celles d'un autre. */
export function useSuiviExtraction(domaine: string, contexte: ContexteRequetesSof) {
  const cle = cleExtraction(domaine, contexte);
  const [suivis, setSuivis] = useState<Record<string, Suivi>>({});
  const noter = useCallback((suivi: Partial<Suivi>) => setSuivis((s) => ({ ...s, [cle]: { ...REPOS, ...suivi } })), [cle]);

  const surProgression = useCallback(
    (t: TraitementDiffere) => {
      if (t.etat !== "EN_ATTENTE" && t.etat !== "EN_COURS") return;
      noter({ progression: `Extraction Oracle ${t.etat === "EN_ATTENTE" ? "en file d’attente" : "en cours"}…` });
    },
    [noter],
  );

  async function executer<R>(extraire: () => Promise<R>, surSucces: (resultat: R) => void): Promise<void> {
    noter({ progression: "Extraction Oracle demandée…" });
    const travail = extraire();
    const fin = travail.catch(() => undefined);
    enCours.set(domaine, { cle, fin });
    try {
      const resultat = await travail;
      echecs.delete(cle);
      noter({});
      surSucces(resultat);
    } catch (e) {
      echecs.add(cle);
      noter({ erreur: messageErreur(e) });
    } finally {
      if (enCours.get(domaine)?.fin === fin) enCours.delete(domaine);
    }
  }

  return { ...(suivis[cle] ?? REPOS), surProgression, executer };
}

/**
 * Lance l'extraction une fois si la période n'a aucune donnée. Seulement pour un mois ouvert (sinon
 * le report SROT serait impossible) et entier : deux extractions ne peuvent pas se recouper, une
 * plage partielle extraite d'office empêcherait ensuite celle du mois. Revenir sur la page pendant l'extraction reprend son suivi : le
 * serveur renvoie le traitement déjà en cours au lieu d'en créer un second.
 *
 * Renvoie la raison pour laquelle rien n'est lancé, ou null.
 */
export function useExtractionAutomatique({
  domaine,
  contexte,
  aCharger,
  lancer,
}: {
  domaine: string;
  contexte: ContexteRequetesSof;
  /** Droit d'extraire, et aucune extraction en base pour la période. */
  aCharger: boolean;
  lancer: () => void;
}): string | null {
  const cle = cleExtraction(domaine, contexte);
  const annee = contexte.fin ? Number(contexte.fin.slice(0, 4)) : null;
  const mois = contexte.fin ? Number(contexte.fin.slice(5, 7)) : 0;
  const moisEntier = estMoisEntier(contexte);
  const periodes = useQuery({ ...optionsPeriodesExercice(annee), enabled: aCharger && moisEntier });
  const moisOuvert = periodes.data ? periodes.data.some((p) => p.mois === mois && p.statut === "ouverte") : null;

  const dernierLancer = useRef(lancer);
  useEffect(() => {
    dernierLancer.current = lancer;
  });

  useEffect(() => {
    if (!aCharger || !moisEntier || !moisOuvert || echecs.has(cle)) return undefined;
    let actif = true;
    void (async () => {
      const autre = enCours.get(domaine);
      // Une autre période du même domaine est en cours d'extraction : attendre sa fin.
      if (autre && autre.cle !== cle) await autre.fin;
      else await Promise.resolve();
      if (actif) dernierLancer.current();
    })();
    return () => {
      actif = false;
    };
  }, [aCharger, moisEntier, moisOuvert, cle, domaine]);

  if (!aCharger) return null;
  if (!moisEntier) return "Chargement automatique réservé aux mois entiers : cliquez « Extraire » pour cette plage.";
  return moisOuvert === false ? "Mois non ouvert : pas de chargement automatique." : null;
}
