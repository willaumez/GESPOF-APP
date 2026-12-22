import type { NatureDouane, ResumeCompteDouaneApi } from "@/portails/Sof/api/recettes/traitement-douane";
import type { CompteDouaneRef } from "@/portails/Sof/api/referentiels/referentielDouane";

/** Un compte de l'onglet Opérations : montant DOMF et nombre de lignes (0 si rien sur la période). */
export interface CompteDouaneResume {
  compte: string;
  libelle: string;
  type_libelle: string;
  nature: NatureDouane;
  nombre: number;
  montant: number;
}

/** Les comptes d'un type et leur total. */
export interface GroupeComptesDouane {
  type: string;
  libelle: string;
  libelle_total: string;
  comptes: CompteDouaneResume[];
  nombre: number;
  montant: number;
}

/**
 * Regroupe les totaux par compte sous leur type, dans l'ordre du référentiel (RUSID compris).
 *
 * @param resume      comptes qui portent des lignes (agrégation du back)
 * @param referentiel comptes actifs, déjà triés par type puis par ordre
 * @param completer   ajoute les comptes actifs sans ligne, à zéro (vue sans recherche ni filtre de ligne)
 * @param typeFiltre  ne garde que ce type
 */
export function grouperComptesDouane(
  resume: ResumeCompteDouaneApi[],
  referentiel: CompteDouaneRef[],
  { completer, typeFiltre }: { completer: boolean; typeFiltre?: string },
): GroupeComptesDouane[] {
  const restants = new Map(resume.filter((c) => !typeFiltre || c.type === typeFiltre).map((c) => [c.compte, c]));
  const groupes = new Map<string, GroupeComptesDouane>();

  const ajouter = (type: string, libelle: string, libelleTotal: string | undefined, compte: CompteDouaneResume) => {
    let groupe = groupes.get(type);
    if (!groupe) {
      groupe = { type, libelle, libelle_total: libelleTotal || `Total ${libelle}`, comptes: [], nombre: 0, montant: 0 };
      groupes.set(type, groupe);
    }
    groupe.comptes.push(compte);
    groupe.nombre += compte.nombre;
    groupe.montant += compte.montant;
  };

  for (const ref of referentiel) {
    if (!ref.type || (typeFiltre && ref.type.code !== typeFiltre)) continue;
    const c = restants.get(ref.compte);
    if (!c && (!completer || !ref.type.actif)) continue;
    restants.delete(ref.compte);
    ajouter(ref.type.code, ref.type.libelle, ref.type.libelle_total, {
      compte: ref.compte,
      libelle: ref.libelle,
      type_libelle: ref.type.libelle,
      nature: ref.nature?.code ?? "HORS_RUSID",
      nombre: c?.nombre ?? 0,
      montant: Number(c?.montant ?? 0) || 0,
    });
  }

  // Comptes désactivés ou sans type qui portent des lignes : jamais perdus.
  for (const c of restants.values()) {
    ajouter(c.type, c.type_libelle, undefined, {
      compte: c.compte,
      libelle: c.libelle,
      type_libelle: c.type_libelle,
      nature: c.type === "RUSID" ? "RUSID" : "HORS_RUSID",
      nombre: c.nombre,
      montant: Number(c.montant) || 0,
    });
  }

  return [...groupes.values()];
}
