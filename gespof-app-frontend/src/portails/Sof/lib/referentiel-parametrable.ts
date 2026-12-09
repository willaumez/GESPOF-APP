import type {
  ReferentielColonneParam,
  TypeColonneReferentielParam,
} from "@/portails/Sof/types/referentiel-parametrable.interface";
import { dateLocaleIso } from "@/shared/lib/notifications";

/** Aide syntaxe conditions tables de décision (spec §11). */
export const AIDE_SYNTAXE_CONDITION =
  "vide ou * (tout) · A|B (liste) · !A|B (hors liste) · >=700 · <=100 · 20..26 · vrai/faux · sortie (vide) ou =COLONNE";

/**
 * Valide une cellule de condition / sortie (même esprit que l'API).
 * Retourne null si OK, sinon un message d'erreur.
 */
export function validerSyntaxeCellule(
  brut: string,
  role: string,
): string | null {
  const v = brut.trim();
  if (v === "" || v === "*") return null;

  if (role === "SORTIE") {
    if (v === "(vide)" || /^=[A-Za-z_][A-Za-z0-9_]*$/.test(v)) return null;
    return null; // valeur libre autorisée
  }

  if (/^!?.+(\|.+)*$/.test(v) && !/[<>]/.test(v) && !v.includes("..")) {
    return null;
  }
  if (/^(>=|<=|>|<)\s*-?\d+(\.\d+)?$/.test(v)) return null;
  if (/^-?\d+(\.\d+)?\.\.-?\d+(\.\d+)?$/.test(v)) return null;
  if (/^(vrai|faux|true|false)$/i.test(v)) return null;

  return `Syntaxe non reconnue. ${AIDE_SYNTAXE_CONDITION}`;
}

export function formaterValeurAffichage(
  valeur: unknown,
  type: TypeColonneReferentielParam,
): string {
  if (valeur === null || valeur === undefined || valeur === "") return "";
  if (type === "booleen") {
    const s = String(valeur).toLowerCase();
    if (["1", "true", "vrai", "oui"].includes(s)) return "vrai";
    if (["0", "false", "faux", "non"].includes(s)) return "faux";
    return String(valeur);
  }
  if (type === "montant" || type === "decimal") {
    const n = Number(String(valeur).replace(/\s/g, "").replace(",", "."));
    if (!Number.isFinite(n)) return String(valeur);
    return new Intl.NumberFormat("fr-FR", {
      minimumFractionDigits: type === "montant" ? 2 : 0,
      maximumFractionDigits: type === "montant" ? 2 : 6,
    }).format(n);
  }
  return String(valeur);
}

/** Montant/décimal : affichage FR → texte API (point décimal, sans espaces). */
export function normaliserValeurEnvoi(
  brut: string,
  type: TypeColonneReferentielParam,
): string {
  const t = brut.trim();
  if (t === "") return "";
  if (type === "montant" || type === "decimal" || type === "entier") {
    return t.replace(/\s/g, "").replace(",", ".");
  }
  if (type === "booleen") {
    const s = t.toLowerCase();
    if (["1", "true", "vrai", "oui", "o"].includes(s)) return "vrai";
    if (["0", "false", "faux", "non", "n"].includes(s)) return "faux";
  }
  return t;
}

export function colonnesVisibles(
  colonnes: ReferentielColonneParam[],
  dateIso?: string,
): ReferentielColonneParam[] {
  const auj = dateIso ?? dateLocaleIso();
  return [...colonnes]
    .filter((c) => !c.valide_au || c.valide_au >= auj)
    .sort((a, b) => a.ordre - b.ordre || a.code.localeCompare(b.code));
}

export function messageErreurApi(e: unknown): string {
  if (e instanceof Error && e.message) return e.message;
  return "Une erreur est survenue.";
}
