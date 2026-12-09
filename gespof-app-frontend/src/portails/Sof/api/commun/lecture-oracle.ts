/**
 * Lecture Oracle d'une page (douanes, pétrole, TVA, états de liquidation…). Par défaut le
 * serveur réutilise une lecture de moins de 30 min (préchargée en arrière-plan) ; le bouton
 * « Rafraîchir » demande `relireOracle` (?relire_oracle=1).
 */
export type OptionsLectureOracle = { relireOracle?: boolean };

/** Paramètre de requête à ajouter aux URLSearchParams de la lecture. */
export function paramRelireOracle(opts?: OptionsLectureOracle): Record<string, string> {
  return opts?.relireOracle ? { relire_oracle: "1" } : {};
}
