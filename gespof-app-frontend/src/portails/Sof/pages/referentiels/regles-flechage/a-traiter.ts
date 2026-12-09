import type {
  CouvertureFlechageVue,
  DomaineFlechageCode,
  GroupeNonFleche,
  SaisieRegleFlechage,
  SensFlechage,
} from "@/portails/Sof/types/regles-flechage.interface";
import { TYPE_PAR_DOMAINE, TYPES } from "./libelles";

export type GroupeATraiter = GroupeNonFleche & { domaine: DomaineFlechageCode; type_libelle: string };

/** Opérations de la période qu'aucune règle ne range, pour le sens affiché. */
export function groupesATraiter(couverture: CouvertureFlechageVue | undefined, sens: SensFlechage): GroupeATraiter[] {
  if (!couverture) return [];
  const out: GroupeATraiter[] = [];
  for (const d of couverture.domaines) {
    const type = TYPE_PAR_DOMAINE[d.domaine];
    if (!type || TYPES[type].sens !== sens) continue;
    for (const g of d.par_valeur ?? []) {
      if (g.a_traiter) out.push({ ...g, domaine: d.domaine, type_libelle: TYPES[type].libelle });
    }
  }
  return out;
}

function titreValide(titre: string | undefined): number | undefined {
  const t = Number(titre);
  return Number.isInteger(t) && t >= 1 && t <= 6 ? t : undefined;
}

/**
 * Saisie de l'éditeur déjà remplie avec la valeur d'un groupe à traiter ; null quand on ne peut
 * pas ajouter de règle (crédits délégués).
 */
export function saisieDepuisGroupe(groupe: GroupeATraiter): Partial<SaisieRegleFlechage> | null {
  const v = groupe.valeurs;
  const exercice = v.exercice === "anterieur" ? "anterieur" : "exercice";
  switch (groupe.domaine) {
    case "corresp_depense":
      return { type: "CORR_DEPENSES", categorie: v.categorie ?? "" };
    case "corresp_recette":
      return { type: "CORR_RECETTES", categorie: v.categorie ?? "" };
    case "avance": {
      const nature = (v.nature_ig ?? "").trim();
      if (nature.length > 0 && nature.length <= 2) {
        return { type: "ABCD", exercice, natures_ig: nature };
      }
      return {
        type: "REGLEMENTS",
        exercice,
        titre: titreValide(v.titre),
        natures: { mode: nature ? "exactes" : "toutes", valeurs: nature },
      };
    }
    case "reglement": {
      const nature = (v.nature ?? "").trim();
      return {
        type: "REGLEMENTS",
        exercice,
        titre: titreValide(v.titre),
        natures: { mode: /^\d{6}$/.test(nature) ? "exactes" : "toutes", valeurs: /^\d{6}$/.test(nature) ? nature : "" },
      };
    }
    default:
      return null;
  }
}
