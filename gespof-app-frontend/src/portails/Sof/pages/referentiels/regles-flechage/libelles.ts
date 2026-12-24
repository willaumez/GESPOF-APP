/**
 * Vocabulaire de la page « Règles de fléchage » : tous les mots de l'écran, en langage métier.
 * Les phrases des règles viennent du serveur (PhraseRegleCalcul) ; ici, seulement l'interface.
 */
import type {
  DomaineFlechageCode,
  SensFlechage,
  TypeOperationCode,
} from "@/portails/Sof/types/regles-flechage.interface";

export const ONGLETS = {
  lignes: "Par ligne SROT",
  types: "Par type d'opération",
  tester: "Tester une opération",
} as const;

export type OngletSimple = keyof typeof ONGLETS;

export const SENS: Record<SensFlechage, string> = { D: "Dépenses", R: "Recettes" };

/** Types d'opération : libellé, étiquette courte, domaine du testeur, sens. */
export const TYPES: Record<
  TypeOperationCode,
  { libelle: string; court: string; domaine: DomaineFlechageCode; sens: SensFlechage }
> = {
  REGLEMENTS: { libelle: "Règlements sur ordonnances", court: "Règlement", domaine: "reglement", sens: "D" },
  CDEL_CODE: { libelle: "Crédits délégués", court: "Crédit délégué", domaine: "credit_delegue", sens: "D" },
  CORR_DEPENSES: { libelle: "Correspondants (dépenses)", court: "Correspondant", domaine: "corresp_depense", sens: "D" },
  CORR_RECETTES: { libelle: "Correspondants (recettes)", court: "Correspondant", domaine: "corresp_recette", sens: "R" },
};

/** Tables remplacées par le référentiel « Correspondants » : leurs règles s'y modifient. */
export const TABLES_CORRESPONDANTS = ["CORR_DEPENSES", "CORR_RECETTES"] as const;

export function typesDuSens(sens: SensFlechage): TypeOperationCode[] {
  return (Object.keys(TYPES) as TypeOperationCode[]).filter((t) => TYPES[t].sens === sens);
}

/** Domaine du testeur et de la couverture → type d'opération (les avances ont leur référentiel). */
export const TYPE_PAR_DOMAINE: Partial<Record<DomaineFlechageCode, TypeOperationCode>> = {
  reglement: "REGLEMENTS",
  credit_delegue: "CDEL_CODE",
  corresp_depense: "CORR_DEPENSES",
  corresp_recette: "CORR_RECETTES",
};

export const TITRES: { valeur: number; libelle: string }[] = [
  { valeur: 1, libelle: "1 · Charges financières de la dette" },
  { valeur: 2, libelle: "2 · Personnel" },
  { valeur: 3, libelle: "3 · Biens et services" },
  { valeur: 4, libelle: "4 · Transferts" },
  { valeur: 5, libelle: "5 · Investissement" },
  { valeur: 6, libelle: "6 · Autres dépenses" },
];

export const POSTES_PAYEURS = [
  { valeur: "REG", libelle: "REG" },
  { valeur: "TPG", libelle: "TPG" },
  { valeur: "AGC", libelle: "AGC (agence comptable)" },
];

export const NATURES_OPERATION = [
  { valeur: "N", libelle: "N" },
  { valeur: "B", libelle: "B" },
  { valeur: "R", libelle: "R" },
];

export const TEXTES = {
  description:
    "Quelles opérations arrivent dans chaque ligne de la SROT. Les règles se lisent en phrases et s'appliquent de la plus précise à la plus générale.",
  vueTechnique: "Vue technique",
  enVigueur: (date: string, numero: number, dateVersion: string) =>
    `Règles en vigueur au ${date} : version ${numero} du ${dateVersion}. Aucune modification en cours.`,
  aucuneVersion: (date: string) => `Aucune règle publiée en vigueur au ${date}.`,
  chercherLigne: "Chercher une ligne SROT (code ou libellé)…",
  autreSource: "autre source",
  regles: (n: number) => `${n} règle${n > 1 ? "s" : ""}`,
  ceQuiArrive: "Ce qui arrive dans cette ligne :",
  aucuneRegle:
    "Aucune règle de fléchage : cette ligne est alimentée par une autre source (dépenses manuelles, rapprochements ou ajustements).",
  provisoire: (code: string) =>
    `Cette ligne n'a pas encore de code SROT définitif (code provisoire ${code}). Elle est alimentée par les ajustements ; un code définitif est à valider par le SOF avant d'y envoyer des opérations.`,
  detail:
    "Ligne de détail (« dont ») : elle est comprise dans la ligne qui la contient. Aucune règle n'y mène.",
  jamaisComptes: "Jamais comptés dans la SROT",
  ordreAuto:
    "Pour chaque type d'opération, les règles s'appliquent dans l'ordre affiché : la plus précise d'abord. L'ordre est calculé automatiquement ; une nouvelle règle se place d'elle-même.",
  reglagesAvances: "Réglages avancés (rarement modifiés)",
  nouvelle: "nouvelle",
  modifiee: "modifiée",
  testeEnVigueur: "Teste les règles en vigueur.",
  jamaisCompte: "Jamais compté dans la SROT",
  aTraiter: "Aucune ligne : à traiter",
  regleAppliquee: "Règle appliquée :",
  correspondants: "Ces règles se modifient dans",
  correspondantsLien: "Référentiels › Correspondants",
} as const;

/** AAAA-MM-JJ → JJ/MM/AAAA, sans passer par Date (pas de décalage de fuseau). */
export function dateFrancaise(iso: string | null | undefined): string {
  if (!iso) return "—";
  const [a, m, j] = iso.slice(0, 10).split("-");
  return a && m && j ? `${j}/${m}/${a}` : iso;
}
