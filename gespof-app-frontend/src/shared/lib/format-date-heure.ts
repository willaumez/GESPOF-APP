/** JJ / MM / AAAA - HH : mm */
export function formaterDateHeureMatinale(date: Date): string {
  const jj = String(date.getDate()).padStart(2, "0");
  const mm = String(date.getMonth() + 1).padStart(2, "0");
  const aaaa = String(date.getFullYear());
  const hh = String(date.getHours()).padStart(2, "0");
  const min = String(date.getMinutes()).padStart(2, "0");
  return `${jj} / ${mm} / ${aaaa} - ${hh} : ${min}`;
}

/** JJ/MM/AAAA (sans heure) */
export function formaterDateSeuleMatinale(date: Date): string {
  const jj = String(date.getDate()).padStart(2, "0");
  const mm = String(date.getMonth() + 1).padStart(2, "0");
  const aaaa = String(date.getFullYear());
  return `${jj}/${mm}/${aaaa}`;
}

/**
 * Affiche une date ISO (YYYY-MM-DD ou datetime) en JJ/MM/AAAA.
 * Accepte aussi déjà JJ/MM/AAAA.
 */
export function formaterDateIsoFr(iso: string | null | undefined): string {
  if (!iso) return "—";
  const trim = iso.trim();
  const isoMatch = trim.match(/^(\d{4})-(\d{2})-(\d{2})/);
  if (isoMatch) {
    return `${isoMatch[3]}/${isoMatch[2]}/${isoMatch[1]}`;
  }
  const frMatch = trim.match(/^(\d{2})[/.](\d{2})[/.](\d{4})/);
  if (frMatch) {
    return `${frMatch[1]}/${frMatch[2]}/${frMatch[3]}`;
  }
  return trim;
}

/** Parse JJ/MM/AAAA ou YYYY-MM-DD → YYYY-MM-DD, ou null si invalide. */
export function parserDateFrVersIso(valeur: string): string | null {
  const trim = valeur.trim();
  const iso = trim.match(/^(\d{4})-(\d{2})-(\d{2})$/);
  if (iso) {
    return estDateValide(+iso[1], +iso[2], +iso[3])
      ? `${iso[1]}-${iso[2]}-${iso[3]}`
      : null;
  }
  const fr = trim.match(/^(\d{1,2})[/.](\d{1,2})[/.](\d{4})$/);
  if (fr) {
    const jj = fr[1].padStart(2, "0");
    const mm = fr[2].padStart(2, "0");
    const aaaa = fr[3];
    return estDateValide(+aaaa, +mm, +jj) ? `${aaaa}-${mm}-${jj}` : null;
  }
  return null;
}

function estDateValide(annee: number, mois: number, jour: number): boolean {
  if (mois < 1 || mois > 12 || jour < 1 || jour > 31) return false;
  const d = new Date(annee, mois - 1, jour);
  return (
    d.getFullYear() === annee &&
    d.getMonth() === mois - 1 &&
    d.getDate() === jour
  );
}

const JOURS_FR = [
  "dimanche", "lundi", "mardi", "mercredi", "jeudi", "vendredi", "samedi",
] as const;

const MOIS_FR = [
  "janvier", "février", "mars", "avril", "mai", "juin",
  "juillet", "août", "septembre", "octobre", "novembre", "décembre",
] as const;

function capitaliser(texte: string): string {
  return texte.charAt(0).toUpperCase() + texte.slice(1);
}

/** Lundi, 07 Septembre, 2026 */
export function formaterDateLongueFr(date: Date = new Date()): string {
  const jourSemaine = capitaliser(JOURS_FR[date.getDay()]);
  const jour = String(date.getDate()).padStart(2, "0");
  const mois = capitaliser(MOIS_FR[date.getMonth()]);
  const annee = date.getFullYear();
  return `${jourSemaine}, ${jour} ${mois}, ${annee}`;
}
