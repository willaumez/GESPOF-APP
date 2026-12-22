import { parseMontant } from "@/portails/Sof/lib/unite-montant";

export type LigneImportSrpDrap = { cle: string; montant: string };
export type FeuilleSrpDrap = "SRP" | "DRAP";

export const FEUILLES_SRP_DRAP: FeuilleSrpDrap[] = ["SRP", "DRAP"];

const ENTETES_CLE = ["cle", "code", "type", "type_code", "code_type"];
const ENTETES_MONTANT = ["montant", "montant_externe", "srp", "drap", "montant_srp", "montant_drap", "valeur"];

function normaliserEntete(v: unknown): string {
  return String(v ?? "")
    .trim()
    .toLowerCase()
    .normalize("NFD")
    .replace(/\p{M}/gu, "")
    .replace(/[^a-z0-9_]+/g, "_")
    .replace(/^_|_$/g, "");
}

function normaliserNomFeuille(nom: string): string {
  return nom
    .trim()
    .toUpperCase()
    .normalize("NFD")
    .replace(/\p{M}/gu, "")
    .replace(/[^A-Z0-9]+/g, "");
}

function trouverColonne(entetes: string[], candidats: string[]): number {
  for (let i = 0; i < entetes.length; i++) {
    if (candidats.includes(entetes[i]!)) return i;
  }
  return -1;
}

function lireFeuille(
  lignes: (string | number | null | undefined)[][],
): LigneImportSrpDrap[] {
  if (lignes.length === 0) return [];

  const premiere = (lignes[0] ?? []).map(normaliserEntete);
  let idxCle = trouverColonne(premiere, ENTETES_CLE);
  let idxMontant = trouverColonne(premiere, ENTETES_MONTANT);
  let debut = 0;
  if (idxCle >= 0 && idxMontant >= 0) {
    debut = 1;
  } else {
    idxCle = 0;
    idxMontant = 1;
  }

  const out: LigneImportSrpDrap[] = [];
  for (let i = debut; i < lignes.length; i++) {
    const row = lignes[i] ?? [];
    const cle = String(row[idxCle] ?? "")
      .trim()
      .toUpperCase();
    if (!cle || cle === "TOTAL" || cle === "CODE" || cle === "TYPE") continue;
    const brut = row[idxMontant];
    const n = parseMontant(brut == null ? "" : String(brut));
    if (!Number.isFinite(n)) continue;
    out.push({ cle, montant: n.toFixed(2) });
  }
  return out;
}

/**
 * Lit un fichier .xlsx / .csv de montants SRP/DRAP.
 * - Excel : feuilles cochées (noms SRP / DRAP) ; si une seule feuille dans le classeur, elle est lue.
 * - CSV : une seule feuille (toutes les cases cochées partagent ce contenu).
 * Colonnes : code/type (IS, RMP…) et montant (FCFA).
 */
export async function lireMontantsSrpDrap(
  fichier: File,
  feuilles: FeuilleSrpDrap[] = [...FEUILLES_SRP_DRAP],
): Promise<LigneImportSrpDrap[]> {
  if (feuilles.length === 0) return [];

  const XLSX = await import("xlsx");
  const buffer = await fichier.arrayBuffer();
  const classeur = XLSX.read(buffer, { type: "array" });
  const noms = classeur.SheetNames;
  if (noms.length === 0) return [];

  const lots: LigneImportSrpDrap[][] = [];

  if (noms.length === 1 || fichier.name.toLowerCase().endsWith(".csv")) {
    const feuille = classeur.Sheets[noms[0]!];
    if (!feuille) return [];
    const lignes = XLSX.utils.sheet_to_json<(string | number | null | undefined)[]>(feuille, {
      header: 1,
      defval: "",
      raw: false,
    });
    // Un CSV / classeur à 1 feuille : on applique une fois (pas de double comptage SRP+DRAP).
    return lireFeuille(lignes);
  }

  for (const cible of feuilles) {
    const nom = noms.find((n) => normaliserNomFeuille(n) === cible);
    if (!nom) continue;
    const feuille = classeur.Sheets[nom];
    if (!feuille) continue;
    const lignes = XLSX.utils.sheet_to_json<(string | number | null | undefined)[]>(feuille, {
      header: 1,
      defval: "",
      raw: false,
    });
    lots.push(lireFeuille(lignes));
  }

  if (lots.length === 0) {
    // Aucune feuille nommée SRP/DRAP : première feuille en secours.
    const feuille = classeur.Sheets[noms[0]!];
    if (!feuille) return [];
    const lignes = XLSX.utils.sheet_to_json<(string | number | null | undefined)[]>(feuille, {
      header: 1,
      defval: "",
      raw: false,
    });
    return lireFeuille(lignes);
  }

  return [...fusionnerMontantsSrpDrap(lots).entries()].map(([cle, montant]) => ({ cle, montant }));
}

/** Fusionne plusieurs lots (SRP + DRAP) : somme par code type. */
export function fusionnerMontantsSrpDrap(lots: LigneImportSrpDrap[][]): Map<string, string> {
  const totaux = new Map<string, string>();
  for (const lot of lots) {
    for (const l of lot) {
      const actuel = totaux.get(l.cle) ?? "0.00";
      const somme = (parseMontant(actuel) + parseMontant(l.montant)).toFixed(2);
      totaux.set(l.cle, somme);
    }
  }
  return totaux;
}
