import type {
  NatureDepense,
  RubriqueDepenseNoeud,
  RubriqueDestination,
  RubriqueRecetteNoeud,
  SectionRecette,
} from "@/portails/Sof/types/referentiel.interface";

/**
 * Logique pure de la page « Nomenclature SROT » : mise à plat de l'arbre et destination d'un
 * glisser-déposer. Testée par arbre-nomenclature.test.ts.
 */

export type FamilleNomenclature = "Recettes" | "Dépenses";

export interface LigneRubrique {
  code: string;
  libelle: string;
  niveau: number;
  ordre: number;
  code_tofe: string | null;
  actif: boolean;
  parent_code: string | null;
  parent_libelle: string | null;
  section?: SectionRecette;
  nature?: NatureDepense;
  /** Regroupement sans code officiel (titre de section ou de sous-section). */
  titre: boolean;
  nb_enfants: number;
  /** Codes des ancêtres (racine → parent) : profondeur réelle et repli en vue arbre. */
  chemin_parents: string[];
  /** Famille métier : en vue SROT, les deux nomenclatures sont affichées ensemble. */
  famille: FamilleNomenclature;
}

/**
 * Identifiant d'une ligne. Les deux nomenclatures partagent des codes (AW, AX, AAA…) : en vue
 * SROT, le code seul est ambigu.
 */
export function cleLigne(famille: FamilleNomenclature, code: string): string {
  return `${famille}:${code}`;
}

/** Parcours en profondeur : parent avant ses enfants, frères dans l'ordre reçu. */
export function aplatir(
  noeuds: Array<RubriqueRecetteNoeud | RubriqueDepenseNoeud>,
  famille: FamilleNomenclature,
  cheminParents: string[] = [],
): LigneRubrique[] {
  const lignes: LigneRubrique[] = [];
  for (const n of noeuds) {
    const enfants = n.enfants ?? [];
    const ligne: LigneRubrique = {
      code: n.code,
      libelle: n.libelle,
      niveau: n.niveau,
      ordre: n.ordre,
      code_tofe: n.code_tofe,
      actif: n.actif,
      parent_code: n.parent_code,
      parent_libelle: n.parent_libelle ?? null,
      titre: !!n.code_synthetique,
      nb_enfants: enfants.length,
      chemin_parents: cheminParents,
      famille,
    };
    if ("section" in n) ligne.section = n.section;
    if ("nature" in n) ligne.nature = n.nature;
    lignes.push(ligne);
    if (enfants.length) {
      lignes.push(...aplatir(enfants, famille, [...cheminParents, n.code]));
    }
  }
  return lignes;
}

/** Où la rubrique tombe par rapport à la ligne survolée. */
export type ZoneDepot = "avant" | "dans" | "apres";

/** Quart haut de la ligne : avant · quart bas : après · milieu : dedans. */
export function zoneDepot(y: number, hauteur: number): ZoneDepot {
  if (hauteur <= 0) return "dans";
  const r = y / hauteur;
  if (r < 0.25) return "avant";
  if (r > 0.75) return "apres";
  return "dans";
}

export type ResultatDepot =
  | {
      ok: true;
      destination: RubriqueDestination;
      /** Place actuelle, pour « Annuler ». */
      origine: RubriqueDestination;
      /** Le dépôt ne change rien (même parent, même rang). */
      memePlace: boolean;
    }
  | { ok: false; motif: string | null };

function freresSans(lignes: LigneRubrique[], parent: string | null, code: string): string[] {
  return lignes
    .filter((l) => (l.parent_code ?? null) === parent && l.code !== code)
    .map((l) => l.code);
}

/** Place actuelle de `code` : son parent et son rang parmi ses frères (lui exclu). */
export function placeActuelle(
  lignes: LigneRubrique[],
  code: string,
): RubriqueDestination | null {
  const ligne = lignes.find((l) => l.code === code);
  if (!ligne) return null;
  const parent = ligne.parent_code ?? null;
  const avecLui = lignes
    .filter((l) => (l.parent_code ?? null) === parent)
    .map((l) => l.code);
  return { parent_code: parent, position: avecLui.indexOf(code) };
}

/**
 * Destination du dépôt de `code` sur `cibleCode`, dans une seule nomenclature (`lignes` dans
 * l'ordre de l'arbre).
 * - avant / après : même parent que la cible, juste avant ou juste après elle ;
 * - après une cible dépliée qui a des enfants : premier enfant (c'est ce que montre le trait) ;
 * - dans : dernier enfant de la cible.
 */
export function destinationDepot(
  lignes: LigneRubrique[],
  code: string,
  cibleCode: string,
  zone: ZoneDepot,
  estDeplie: (code: string) => boolean,
): ResultatDepot {
  const source = lignes.find((l) => l.code === code);
  const cible = lignes.find((l) => l.code === cibleCode);
  if (!source || !cible) return { ok: false, motif: "Rubrique introuvable." };
  if (cible.code === code) return { ok: false, motif: null };
  if (cible.chemin_parents.includes(code)) {
    return {
      ok: false,
      motif: `Impossible de placer « ${code} » sous l'une de ses propres sous-rubriques.`,
    };
  }

  let destination: RubriqueDestination;
  if (zone === "dans") {
    destination = {
      parent_code: cible.code,
      position: freresSans(lignes, cible.code, code).length,
    };
  } else if (zone === "apres" && cible.nb_enfants > 0 && estDeplie(cible.code)) {
    destination = { parent_code: cible.code, position: 0 };
  } else {
    const parent = cible.parent_code ?? null;
    const rang = freresSans(lignes, parent, code).indexOf(cible.code);
    destination = { parent_code: parent, position: zone === "avant" ? rang : rang + 1 };
  }

  const origine = placeActuelle(lignes, code) ?? { parent_code: null, position: 0 };
  return {
    ok: true,
    destination,
    origine,
    memePlace:
      destination.parent_code === origine.parent_code &&
      destination.position === origine.position,
  };
}

/** Codes de la rubrique et de toutes ses sous-rubriques (ce qui bouge avec elle). */
export function sousArbre(lignes: LigneRubrique[], code: string): Set<string> {
  const codes = new Set<string>([code]);
  for (const l of lignes) {
    if (l.chemin_parents.includes(code)) codes.add(l.code);
  }
  return codes;
}
