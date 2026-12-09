/**
 * Préchargement au survol des liens du menu : code de la page (chunk `lazy`) et données
 * (TanStack Query `prefetchQuery`) sont demandés avant le clic.
 *
 * - Le routeur enregistre le chargement du code (`enregistrerPrechargement(chemin, () => import(…))`).
 * - Un composant qui connaît la période (ex. shell SOF) enregistre les données.
 * - Les liens appellent `precharger(chemin)` au survol et au focus clavier.
 * Sans effet si rien n'est enregistré pour le chemin ; une erreur de préchargement est ignorée
 * (la page refera la demande normalement).
 */
type Prechargeur = () => unknown;

const registre = new Map<string, Set<Prechargeur>>();

function normaliser(chemin: string): string {
  return chemin.length > 1 ? chemin.replace(/\/+$/, "") : chemin;
}

export function enregistrerPrechargement(chemin: string, prechargeur: Prechargeur): () => void {
  const cle = normaliser(chemin);
  const ensemble = registre.get(cle) ?? new Set<Prechargeur>();
  ensemble.add(prechargeur);
  registre.set(cle, ensemble);

  return () => {
    ensemble.delete(prechargeur);
    if (ensemble.size === 0) registre.delete(cle);
  };
}

export function precharger(chemin: string): void {
  const ensemble = registre.get(normaliser(chemin));
  if (!ensemble) return;
  for (const prechargeur of ensemble) {
    try {
      const resultat = prechargeur();
      if (resultat instanceof Promise) resultat.catch(() => {});
    } catch {
      // préchargement facultatif
    }
  }
}
