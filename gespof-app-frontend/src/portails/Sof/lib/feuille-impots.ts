import type { DetailRf, EtatImpots } from "@/portails/Sof/api/recettes/traitement-fiscal";
import type { OptionsReferentielFiscal } from "@/portails/Sof/api/referentiels/referentielFiscal";

type CodeRf = OptionsReferentielFiscal["codes_rf"][number];
type Cellule = string | number | null;

const enMillions = (montants: number[]): number[] => montants.map((m) => Math.round(m) / 1e6);
const ajouter = (a: number[], b: ReadonlyArray<string | number>): number[] => a.map((v, i) => v + Number(b[i] ?? 0));
const zeros = (): number[] => Array.from({ length: 12 }, () => 0);

/**
 * Feuille « Impôts » du RD Model : les lignes de la matrice RF, le code SROT, douze mois en millions.
 *
 * Le code SROT et le total de la ligne (ajustements compris) sont portés par la sous-rubrique : le
 * RD Model additionne par code, une ligne ne doit donc le porter qu'une fois. Les détails montrent
 * le montant calculé. La rubrique `codeARepartir` (paramètre du référentiel) porte la ligne des
 * recettes à répartir et celle qui la suit, le total ; les lignes SROT absentes de la matrice
 * (187, 192) sont ajoutées juste avant.
 */
export function feuilleImpots(etat: EtatImpots, codesRf: CodeRf[], codeARepartir: string): Cellule[][] {
  const lignes = new Map(etat.lignes.map((l) => [l.code, l]));
  const parRf = new Map<string, number[]>();
  for (const l of etat.lignes) {
    for (const d of l.detail) {
      if (d.code_rf) parRf.set(d.code_rf, ajouter(parRf.get(d.code_rf) ?? zeros(), d.montants));
    }
  }

  const feuille: Cellule[][] = [
    ["Recettes Fiscales"],
    ["Direction Générale des Impôts", "Code", ...etat.mois.map((m) => m.toLowerCase())],
  ];
  const placees = new Set<string>();
  let rubrique: { ligne: Cellule[]; total: number[] } | null = null;

  const ajouterFin = (libelleARepartir: string, libelleTotal: string) => {
    const aRepartir = lignes.get(etat.a_repartir.ligne_srot);
    for (const l of etat.lignes) {
      if (!placees.has(l.code) && l !== aRepartir) feuille.push([l.libelle, l.code, ...enMillions(l.total.map(Number))]);
    }
    if (aRepartir && !placees.has(aRepartir.code)) feuille.push([libelleARepartir, aRepartir.code, ...enMillions(aRepartir.total.map(Number))]);
    feuille.push([libelleTotal, null, ...enMillions(etat.total.montants.map(Number))]);
  };

  const actifs = codesRf.filter((x) => x.actif);
  const fin = actifs.findIndex((c) => c.code === codeARepartir);
  for (const c of fin >= 0 ? actifs.slice(0, fin) : actifs) {
    if (c.niveau === "RUBRIQUE") {
      const ligne: Cellule[] = [c.libelle, null];
      feuille.push(ligne);
      rubrique = { ligne, total: zeros() };
      continue;
    }
    const code = c.niveau === "SOUS_RUBRIQUE" ? c.ligne_srot?.code : undefined;
    const ligne = code && !placees.has(code) ? lignes.get(code) : undefined;
    if (!ligne) {
      feuille.push([c.libelle, null, ...(parRf.has(c.code) ? enMillions(parRf.get(c.code)!) : [])]);
      continue;
    }
    placees.add(ligne.code);
    feuille.push([c.libelle, ligne.code, ...enMillions(ligne.total.map(Number))]);
    if (rubrique) {
      rubrique.total = ajouter(rubrique.total, ligne.total);
      rubrique.ligne.splice(2, 12, ...enMillions(rubrique.total));
    }
  }

  ajouterFin(
    actifs[fin]?.libelle ?? "Recettes brutes hors pétrole à répartir",
    (fin >= 0 ? actifs[fin + 1]?.libelle : undefined) ?? "RECETTES BRUTES HORS PETROLE EN BUDGETAIRE",
  );
  return feuille;
}

export type LigneNature = {
  cle: string;
  table: string | null;
  nature: string | null;
  libelle: string;
  code_rf: string | null;
  ligne_srot: string | null;
  montants: number[];
  cumul: number;
};

/** Ventilation table × nature × mois des montants calculés par la chaîne (avant ajustement). */
export function ventilationParNature(etat: EtatImpots): LigneNature[] {
  const out: LigneNature[] = [];
  const etendre = (ligne: string | null, details: DetailRf[]) => {
    for (const d of details) {
      for (const n of d.natures) {
        const montants = n.montants.map(Number);
        out.push({
          cle: `${ligne}|${d.code_rf}|${n.table}|${n.nature}`,
          table: n.table,
          nature: n.nature,
          libelle: n.table ? n.libelle : d.libelle,
          code_rf: d.code_rf,
          ligne_srot: ligne,
          montants,
          cumul: montants.reduce((a, b) => a + b, 0),
        });
      }
    }
  };
  for (const l of etat.lignes) etendre(l.code, l.detail);
  etendre(null, etat.non_reporte.detail);
  return out.sort((a, b) => b.cumul - a.cumul);
}
