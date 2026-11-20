/** Clé localStorage — lue par le client API hors React. */
export const CLE_PERIODE_ACTIVE_SOF = "gespof.sof.periode-active";

/** Format en-tête `X-SOF-Periode` : AAAA-MM. */
export function formatPeriodeActiveHeader(
  exerciceAnnee: number,
  mois: number,
): string {
  return `${exerciceAnnee}-${String(mois).padStart(2, "0")}`;
}

export function ecrirePeriodeActiveHeader(valeur: string | null): void {
  try {
    if (valeur) localStorage.setItem(CLE_PERIODE_ACTIVE_SOF, valeur);
    else localStorage.removeItem(CLE_PERIODE_ACTIVE_SOF);
  } catch {
    /* private mode */
  }
}

export function lirePeriodeActiveHeader(): string | null {
  try {
    const v = localStorage.getItem(CLE_PERIODE_ACTIVE_SOF);
    return v && /^\d{4}-\d{1,2}$/.test(v) ? v : null;
  } catch {
    return null;
  }
}
