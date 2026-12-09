import type {
  ColonneTableVue,
  EtapeFlechageVue,
  EtapeTraceFlechage,
  LigneRegleVue,
  TableDecisionVue,
} from "@/portails/Sof/types/regles-flechage.interface";

/**
 * Logique pure de la page « Règles de fléchage » : lecture des cellules de condition, colonnes
 * générées depuis les métadonnées des tables, recherche. Testée par format.test.ts.
 */

const OPERATEURS: Record<string, string> = { ">=": "≥", "<=": "≤", ">": ">", "<": "<" };

/** Cellule de condition (ENTREE / DERIVEE) en clair : « !REG|TPG » → « hors REG, TPG ». */
export function formaterCondition(cellule: unknown): string {
  const brut = cellule === null || cellule === undefined ? "" : String(cellule).trim();
  if (brut === "" || brut === "*") return "toute valeur";
  const negation = brut.startsWith("!");
  const c = negation ? brut.slice(1).trim() : brut;

  let texte: string;
  const comparaison = /^(<=|>=|<|>)\s*(-?\d+(?:[.,]\d+)?)$/.exec(c);
  const intervalle = /^(-?\d+)\.\.(-?\d+)$/.exec(c);
  if (comparaison) {
    texte = `${OPERATEURS[comparaison[1]]} ${comparaison[2]}`;
  } else if (intervalle) {
    texte = `de ${intervalle[1]} à ${intervalle[2]}`;
  } else {
    texte = c
      .split("|")
      .map((p) => p.trim())
      .filter(Boolean)
      .join(", ");
  }

  return negation ? `hors ${texte}` : texte;
}

/** Cellule de sortie : « (vide) » → « non retenue », « =COL » → « valeur de COL ». */
export function formaterSortie(cellule: unknown): string {
  const brut = cellule === null || cellule === undefined ? "" : String(cellule).trim();
  if (brut === "(vide)") return "non retenue";
  if (brut === "") return "—";
  if (brut.startsWith("=")) return `valeur de ${brut.slice(1)}`;
  return brut;
}

/** Colonnes d'une table, dans l'ordre d'affichage : conditions (ENTREE, DERIVEE) puis sorties. */
export function colonnesAffichees(table: TableDecisionVue): {
  conditions: ColonneTableVue[];
  sorties: ColonneTableVue[];
} {
  const triees = [...table.colonnes].sort((a, b) => a.ordre - b.ordre);
  return {
    conditions: triees.filter((c) => c.role === "ENTREE" || c.role === "DERIVEE"),
    sorties: triees.filter((c) => c.role === "SORTIE"),
  };
}

/** « 2 · ABCD si C_NAT < 100 → CODE ». */
export function libelleEtape(etape: EtapeFlechageVue): string {
  const condition = etape.condition ? ` si ${etape.condition}` : "";
  const avant = etape.avant_chaine ? " (avant la chaîne)" : "";
  return `${etape.etape} · ${etape.table}${condition} → ${etape.sortie}${avant}`;
}

/** Recherche sur toutes les cellules (brutes et lues), le motif et le libellé des codes SROT. */
export function ligneCorrespond(
  ligne: LigneRegleVue,
  recherche: string,
  libelleCode: (code: string) => string | undefined,
): boolean {
  const r = recherche.trim().toLowerCase();
  if (r === "") return true;
  const morceaux: string[] = [String(ligne.priorite ?? ""), ligne.variante, ligne.motif ?? ""];
  for (const v of Object.values(ligne.valeurs)) {
    const s = v === null || v === undefined ? "" : String(v);
    morceaux.push(s, formaterCondition(s), formaterSortie(s));
    const libelle = libelleCode(s);
    if (libelle) morceaux.push(libelle);
  }
  return morceaux.some((m) => m.toLowerCase().includes(r));
}

/** AAAA-MM-JJ → JJ/MM/AAAA. */
export function formaterDate(iso: string | null | undefined): string {
  if (!iso) return "—";
  const [a, m, j] = iso.slice(0, 10).split("-");
  return a && m && j ? `${j}/${m}/${a}` : iso;
}

/** Avance : exercice déduit du compte (C_IT finissant par l'année sur 2 chiffres → EX). */
export function exerciceDeduitAvance(compte: string, dateIso: string): "EX" | "ANT" | null {
  const c = compte.trim();
  const annee = Number(dateIso.slice(0, 4));
  if (c.length < 2 || !Number.isFinite(annee)) return null;
  return c.slice(-2) === String(annee % 100).padStart(2, "0") ? "EX" : "ANT";
}

/** Règles retenues par un test, « TABLE|priorité », pour les surligner dans les tables. */
export function reglesRetenues(trace: EtapeTraceFlechage[]): Set<string> {
  const out = new Set<string>();
  for (const e of trace) {
    if (!e.ignoree && e.priorite !== null && e.priorite !== undefined) {
      out.add(`${e.table}|${e.priorite}`);
    }
  }
  return out;
}

/** Page Dépenses d'un domaine (lien de la couverture et de l'impact). */
export function cheminPageDepenses(page: string | null | undefined): string | null {
  switch (page) {
    case "ordonnances":
      return "/sof/depenses/reglements";
    case "avances":
      return "/sof/depenses/avances";
    case "credits-delegues":
      return "/sof/depenses/credits-delegues";
    case "correspondants":
      return "/sof/depenses/correspondants";
    default:
      return null;
  }
}

/** Montant FCFA lisible (« 1 187 153 025 »). */
export function formaterMontant(montant: string | number): string {
  const n = Number(montant);
  if (!Number.isFinite(n)) return String(montant);
  return new Intl.NumberFormat("fr-FR", { maximumFractionDigits: 0 }).format(n);
}
