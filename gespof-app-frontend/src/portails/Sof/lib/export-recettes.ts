import type { ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import type { LigneRapprochement } from "@/portails/Sof/api/recettes/recettes-petrolieres-pages";
import type { OperationDouane, SyntheseDouane } from "@/portails/Sof/api/recettes/traitement-douane";
import type {
  EtatImpots,
  NatureAVerifier,
  PageAppariements,
  RapprochementFiscal,
  SyntheseFiscale,
} from "@/portails/Sof/api/recettes/traitement-fiscal";
import type { OperationPetrole, SynthesePetrole } from "@/portails/Sof/api/recettes/traitement-petrole";
import { ventilationParNature } from "./feuille-impots";

/**
 * Feuilles Excel des pages Recettes › Pétrolières, Douanières et Fiscales : en-têtes en première
 * ligne, montants en FCFA (nombres), dates au format JJ/MM/AAAA.
 */
export type Cellule = string | number | null;

const PAR_PAGE_MAX = 100;
const PAGES_SIMULTANEES = 3;

const date = (iso: string | null | undefined): string | null => (iso ? iso.slice(0, 10).split("-").reverse().join("/") : null);
const nombre = (m: string | null | undefined): number | null => (m === null || m === undefined ? null : Number(m));
const somme = (montants: ReadonlyArray<string | number>): number =>
  Math.round(montants.reduce<number>((s, m) => s + Number(m), 0) * 100) / 100;

/** « Traitement-Petrole-2022-01-01_2022-01-31 ». */
export const nomFichier = (prefixe: string, contexte: ContexteRequetesSof): string => `${prefixe}-${contexte.debut}_${contexte.fin}`;

/**
 * Toutes les lignes d'une liste paginée, ou les `max` premières. Refuse un export incomplet : la
 * liste a pu changer (décision, relance de l'extraction) entre deux pages.
 */
export async function toutesLesLignes<T>(
  lire: (page: number, parPage: number) => Promise<{ lignes: T[]; total: number; pages: number }>,
  max?: number,
): Promise<T[]> {
  if (max !== undefined) return (await lire(1, 10)).lignes.slice(0, max);
  const premiere = await lire(1, PAR_PAGE_MAX);
  const lignes = [...premiere.lignes];
  for (let debut = 2; debut <= premiere.pages; debut += PAGES_SIMULTANEES) {
    const numeros = Array.from({ length: Math.min(PAGES_SIMULTANEES, premiere.pages - debut + 1) }, (_, i) => debut + i);
    for (const page of await Promise.all(numeros.map((n) => lire(n, PAR_PAGE_MAX)))) lignes.push(...page.lignes);
  }
  if (lignes.length !== premiere.total) throw new Error("La liste a changé pendant l’export. Relancez l’export.");
  return lignes;
}

// ------------------------------------------------------------------ Traitement du mois

export function feuilleStatuts(s: SynthesePetrole | SyntheseDouane | SyntheseFiscale): Cellule[][] {
  const statuts: Array<{ libelle: string; nombre: number; montant: string }> = s.statuts;
  return [
    ["Statut", "Opérations", "Montant"],
    ...statuts.map((x) => [x.libelle, x.nombre, nombre(x.montant)]),
    ["Extrait", somme(statuts.map((x) => x.nombre)), nombre(s.conservation.extrait)],
  ];
}

const ENTETES_PETROLE = [
  "Date",
  "N° règlement",
  "Compte",
  "Nature",
  "Matricule",
  "Société",
  "Tiers",
  "Type",
  "Montant",
  "Statut",
  "Motif",
  "Décidé par",
  "Décidé le",
];

const lignePetrole = (o: OperationPetrole): Cellule[] => [
  date(o.date),
  o.n_regl,
  o.compte,
  o.nature,
  o.matricule,
  o.societe,
  o.tiers,
  o.type_libelle,
  nombre(o.montant),
  o.statut_libelle,
  o.motif,
  o.decide_par,
  date(o.decide_le),
];

export const feuilleOperationsPetrole = (ops: OperationPetrole[]): Cellule[][] => [ENTETES_PETROLE, ...ops.map(lignePetrole)];

export const feuilleTransfertsPetrole = (ops: OperationPetrole[]): Cellule[][] => [
  [...ENTETES_PETROLE, "Type proposé", "Score", "Paiement OP BEAC"],
  ...ops.map((o) => [
    ...lignePetrole(o),
    o.proposition?.type_libelle ?? null,
    o.proposition?.score ?? null,
    o.proposition?.paiement?.motif ?? null,
  ]),
];

export const feuilleDoublonsPetrole = (ops: OperationPetrole[]): Cellule[][] => [
  [...ENTETES_PETROLE, "Doublon de", "N° règlement doublé", "Date doublée", "Montant doublé", "Doublon annulé"],
  ...ops.map((o) => [
    ...lignePetrole(o),
    o.doublon_de?.couple ?? null,
    o.doublon_de?.n_regl ?? null,
    date(o.doublon_de?.date),
    nombre(o.doublon_de?.montant),
    o.doublon_annule ? "Oui" : "Non",
  ]),
];

export const feuilleTypesDouane = (s: SyntheseDouane): Cellule[][] => [
  ["Type", "Nature", "Opérations", "Montant"],
  ...s.par_type.map((t) => [t.libelle, t.nature_libelle, t.nombre, nombre(t.montant)]),
  ["Total", null, s.total.nombre, nombre(s.total.montant)],
];

export const feuilleOperationsDouane = (ops: OperationDouane[]): Cellule[][] => [
  [
    "Date comptable",
    "Date d'encaissement",
    "Mois compté",
    "Compte",
    "Libellé du compte",
    "Type",
    "Nature",
    "Poste",
    "N° règlement",
    "N° OP",
    "Matricule",
    "Tiers ou poste comptable",
    "Disponibilité",
    "Montant",
    "Statut",
    "Motif",
    "Décidé par",
    "Décidé le",
  ],
  ...ops.map((o) => [
    date(o.d_cpta),
    date(o.date_encaissement),
    o.mois,
    o.compte,
    o.compte_libelle,
    o.type_libelle,
    o.nature_libelle,
    o.poste,
    o.n_regl,
    o.n_op,
    o.matricule,
    o.libelle,
    o.disponibilite_libelle,
    nombre(o.montant),
    o.statut_libelle,
    o.motif,
    o.decide_par,
    date(o.decide_le),
  ]),
];

export const feuilleLignesSrot = (s: SyntheseFiscale): Cellule[][] => [
  ["Ligne SROT", "Libellé", "Montant"],
  ...s.par_ligne.map((l) => [l.ligne_srot, l.libelle, nombre(l.montant)]),
];

export const feuilleNaturesAVerifier = (natures: NatureAVerifier[]): Cellule[][] => [
  ["Table", "Nature", "Libellé", "Code RF", "Libellé du code RF", "Situation", "Opérations", "Montant"],
  ...natures.map((n) => [
    n.table,
    n.nature,
    n.libelle,
    n.code_rf,
    n.code_rf_libelle,
    n.inconnue ? "Inconnue" : "À confirmer",
    n.nombre,
    nombre(n.montant),
  ]),
];

export const feuilleTransfertsFiscaux = (transferts: PageAppariements["lignes"]): Cellule[][] => [
  [
    "Date",
    "N° règlement",
    "Poste",
    "Matricule",
    "Contribuable",
    "Compte",
    "Libellé du compte",
    "Montant",
    "Statut",
    "Prises en charge possibles",
  ],
  ...transferts.map((o) => [
    date(o.d_cpta),
    o.n_regl,
    o.poste,
    o.matricule,
    o.tiers,
    o.compte,
    o.compte_libelle,
    nombre(o.montant),
    o.statut_libelle,
    o.candidats.length,
  ]),
];

// ------------------------------------------------------------------ Rapprochements

/** DOMF, montant externe, écart = DOMF − externe. */
const montantsRapproches = (lignes: LigneRapprochement[]): Cellule[] => {
  const domf = somme(lignes.map((l) => l.montant_domf));
  const externe = somme(lignes.map((l) => l.montant_externe));
  return [domf, externe, somme([domf, -externe])];
};

/** Montants enregistrés, sans les saisies en cours. */
export const feuilleRapprochementPetrole = (lignes: LigneRapprochement[]): Cellule[][] => [
  ["Code", "Type", "DOMF", "SRP/DRAP", "Écart", "Commentaire"],
  ...lignes.map((l) => [l.cle, l.libelle, ...montantsRapproches([l]), l.commentaire]),
  [null, "Total", ...montantsRapproches(lignes), null],
];

export const feuilleRapprochementDouane = (
  groupes: Array<{ libelle: string; libelle_total?: string | null; lignes: LigneRapprochement[] }>,
): Cellule[][] => [
  ["Type", "Compte", "Libellé", "DOMF", "DRHP", "Écart", "Commentaire"],
  ...groupes.flatMap((g): Cellule[][] => [
    ...g.lignes.map((l) => [g.libelle, l.cle, l.libelle, ...montantsRapproches([l]), l.commentaire]),
    [g.libelle, null, g.libelle_total ?? `Total ${g.libelle}`, ...montantsRapproches(g.lignes), null],
  ]),
  [null, null, "TOTAL DOUANE", ...montantsRapproches(groupes.flatMap((g) => g.lignes)), null],
];

export const feuilleModesDgi = (r: RapprochementFiscal): Cellule[][] => {
  const comparables = r.modes.filter((m) => m.comparable);
  const autres = r.modes.filter((m) => !m.comparable);
  return [
    ["Mode", "GESPOF", "DGI", "Écart", "Commentaire"],
    ...comparables.map((m) => [m.libelle, nombre(m.gespof), nombre(m.dgi), nombre(m.ecart), m.commentaire]),
    ["Total", somme(comparables.map((m) => m.gespof)), somme(comparables.map((m) => m.dgi)), somme(comparables.map((m) => m.ecart)), null],
    ...autres.map((m) => [m.libelle, nombre(m.gespof), null, null, "Absent du fichier DGI, pour information"]),
  ];
};

/** Lignes SROT ayant un montant dans l'année : mois de la période, puis année. */
export const feuilleLignesDgi = (r: RapprochementFiscal): Cellule[][] => {
  const mois = r.mois_libelle ?? "mois";
  const i = r.mois - 1;
  return [
    [
      "Ligne SROT",
      "Libellé",
      `GESPOF ${mois}`,
      `DGI ${mois}`,
      `Écart ${mois}`,
      `GESPOF ${r.annee}`,
      `DGI ${r.annee}`,
      `Écart ${r.annee}`,
    ],
    ...r.lignes
      .filter((l) => [...l.gespof, ...l.dgi].some((m) => Number(m) !== 0))
      .map((l) => [
        l.code,
        l.libelle,
        nombre(l.gespof[i]),
        nombre(l.dgi[i]),
        nombre(l.ecart[i]),
        somme(l.gespof),
        somme(l.dgi),
        somme(l.ecart),
      ]),
  ];
};

export const feuilleControleDgi = (r: RapprochementFiscal, mois: string[]): Cellule[][] => [
  ["Mois", "Montant Impôt RD", "Total DGI", "Écart"],
  ...mois.map((m, i) => [m, nombre(r.impot_rd.gespof[i]), nombre(r.impot_rd.dgi[i]), nombre(r.impot_rd.ecart[i])]),
];

export const feuilleARepartir = (r: RapprochementFiscal, mois: string[]): Cellule[][] => [
  ["Mois", "Montant DRHP", "Calculé par la chaîne", "Écart"],
  ...mois.map((m, i) => {
    const drhp = nombre(r.a_repartir.drhp[i]);
    const calcule = Number(r.a_repartir.calcule[i] ?? 0);
    return [m, drhp, calcule, drhp === null ? null : somme([drhp, -calcule])];
  }),
];

// ------------------------------------------------------------------ Feuille Impôts

/** Montants calculés par la chaîne, avant ajustement. */
export const feuilleParNature = (etat: EtatImpots): Cellule[][] => [
  ["Table", "Nature", "Libellé", "Code RF", "Ligne SROT", ...etat.mois, "Total"],
  ...ventilationParNature(etat).map((n) => [
    n.table,
    n.nature,
    n.libelle,
    n.code_rf,
    n.ligne_srot,
    ...n.montants,
    somme(n.montants),
  ]),
];

export const feuilleAjustements = (etat: EtatImpots): Cellule[][] => {
  const libelles = new Map(etat.lignes.map((l) => [l.code, l.libelle]));
  return [
    ["Mois", "Ligne SROT", "Libellé", "Type", "Montant", "Motif", "Par", "Le"],
    ...etat.saisies.map((s) => [
      etat.mois[s.mois - 1] ?? null,
      s.ligne_srot,
      libelles.get(s.ligne_srot) ?? null,
      s.genre_libelle,
      nombre(s.montant),
      s.motif,
      s.saisi_par,
      date(s.saisi_le),
    ]),
  ];
};
