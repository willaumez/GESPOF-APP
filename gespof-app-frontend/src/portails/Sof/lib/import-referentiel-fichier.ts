/** Lecture CSV / Excel pour l'import des référentiels SOF. */

export type LigneImport = Record<string, string>;

function normaliserCle(cle: string): string {
  return cle
    .trim()
    .toLowerCase()
    .normalize("NFD")
    .replace(/\p{M}/gu, "")
    .replace(/[^a-z0-9]+/g, "_")
    .replace(/^_|_$/g, "");
}

function detecterSeparateur(entete: string): ";" | "," | "\t" {
  const points = (entete.match(/;/g) ?? []).length;
  const virgules = (entete.match(/,/g) ?? []).length;
  const tabs = (entete.match(/\t/g) ?? []).length;
  if (tabs >= points && tabs >= virgules && tabs > 0) return "\t";
  if (points >= virgules) return ";";
  return ",";
}

function parserCsv(texte: string): LigneImport[] {
  const brut = texte.replace(/^\uFEFF/, "").replace(/\r\n/g, "\n").replace(/\r/g, "\n");
  const lignes = brut.split("\n").filter((l) => l.trim() !== "");
  if (lignes.length < 2) return [];
  const sep = detecterSeparateur(lignes[0] ?? "");
  const entetes = decouperLigneCsv(lignes[0] ?? "", sep).map(normaliserCle);
  const out: LigneImport[] = [];
  for (let i = 1; i < lignes.length; i++) {
    const cellules = decouperLigneCsv(lignes[i] ?? "", sep);
    if (cellules.every((c) => c.trim() === "")) continue;
    const ligne: LigneImport = {};
    entetes.forEach((cle, idx) => {
      if (!cle) return;
      ligne[cle] = (cellules[idx] ?? "").trim();
    });
    out.push(ligne);
  }
  return out;
}

/** Découpe CSV simple (guillemets doublés). */
function decouperLigneCsv(ligne: string, sep: string): string[] {
  const out: string[] = [];
  let cur = "";
  let dansGuillemets = false;
  for (let i = 0; i < ligne.length; i++) {
    const c = ligne[i];
    if (c === '"') {
      if (dansGuillemets && ligne[i + 1] === '"') {
        cur += '"';
        i++;
      } else {
        dansGuillemets = !dansGuillemets;
      }
      continue;
    }
    if (c === sep && !dansGuillemets) {
      out.push(cur);
      cur = "";
      continue;
    }
    cur += c;
  }
  out.push(cur);
  return out;
}

function feuilleExcelPreferable(
  classeur: { SheetNames: string[]; Sheets: Record<string, unknown> },
): string | null {
  const noms = classeur.SheetNames;
  if (noms.length === 0) return null;
  const parNom = noms.find((n) => {
    const c = normaliserCle(n);
    return (
      c === "nomenclature" ||
      c.includes("nomenclature") ||
      c === "donnees" ||
      c === "data" ||
      c === "import"
    );
  });
  if (parNom) return parNom;
  // Évite les feuilles d'aide (Légende, Readme…).
  const horsAide = noms.find((n) => {
    const c = normaliserCle(n);
    return !c.includes("legende") && !c.includes("readme") && !c.includes("aide");
  });
  return horsAide ?? noms[0] ?? null;
}

async function parserExcel(fichier: File): Promise<LigneImport[]> {
  const XLSX = await import("xlsx");
  const buf = await fichier.arrayBuffer();
  const classeur = XLSX.read(buf, { type: "array" });
  const feuilleNom = feuilleExcelPreferable(classeur);
  if (!feuilleNom) return [];
  const feuille = classeur.Sheets[feuilleNom];
  if (!feuille) return [];
  return feuilleVersLignes(XLSX, feuille);
}

function feuilleVersLignes(
  XLSX: typeof import("xlsx"),
  feuille: unknown,
): LigneImport[] {
  const lignesBrutes = XLSX.utils.sheet_to_json<Record<string, unknown>>(feuille as import("xlsx").WorkSheet, {
    defval: "",
    raw: false,
  });
  return lignesBrutes.map((row) => {
    const ligne: LigneImport = {};
    for (const [k, v] of Object.entries(row)) {
      const cle = normaliserCle(k);
      if (!cle) continue;
      ligne[cle] = String(v ?? "").trim();
    }
    return ligne;
  });
}

export async function lireFichierReferentiel(fichier: File): Promise<LigneImport[]> {
  const nom = fichier.name.toLowerCase();
  if (nom.endsWith(".xlsx") || nom.endsWith(".xls")) {
    return parserExcel(fichier);
  }
  if (nom.endsWith(".csv") || nom.endsWith(".txt") || fichier.type.includes("csv")) {
    return parserCsv(await fichier.text());
  }
  // Tentative CSV puis Excel
  try {
    const csv = parserCsv(await fichier.text());
    if (csv.length > 0) return csv;
  } catch {
    /* ignore */
  }
  return parserExcel(fichier);
}

/**
 * Lit toutes les feuilles d'un classeur Excel (clés = noms normalisés des feuilles).
 * Utile pour le modèle multi-onglets « Recettes pétrolières ».
 */
export async function lireFeuillesReferentiel(
  fichier: File,
): Promise<Record<string, LigneImport[]>> {
  const nom = fichier.name.toLowerCase();
  if (!nom.endsWith(".xlsx") && !nom.endsWith(".xls")) {
    const lignes = await lireFichierReferentiel(fichier);
    return { donnees: lignes };
  }
  const XLSX = await import("xlsx");
  const buf = await fichier.arrayBuffer();
  const classeur = XLSX.read(buf, { type: "array" });
  const out: Record<string, LigneImport[]> = {};
  for (const feuilleNom of classeur.SheetNames) {
    const feuille = classeur.Sheets[feuilleNom];
    if (!feuille) continue;
    const cle = normaliserCle(feuilleNom);
    if (!cle || cle.includes("legende") || cle.includes("readme") || cle.includes("aide")) {
      continue;
    }
    out[cle] = feuilleVersLignes(XLSX, feuille);
  }
  return out;
}

export { normaliserCle };

/** Reconstitue un CSV `;` pour envoi à l'API d'aperçu / import. */
export function lignesVersCsv(lignes: LigneImport[], colonnes: string[]): string {
  const esc = (v: string) => {
    if (/[;"\n]/.test(v)) return `"${v.replace(/"/g, '""')}"`;
    return v;
  };
  const entete = colonnes.join(";");
  const corps = lignes.map((l) =>
    colonnes.map((c) => esc(l[normaliserCle(c)] ?? l[c] ?? "")).join(";"),
  );
  return [entete, ...corps].join("\n");
}

export function valeurLigne(
  ligne: LigneImport,
  ...alias: string[]
): string {
  for (const a of alias) {
    const v = ligne[normaliserCle(a)];
    if (v !== undefined && v !== "") return v;
  }
  return "";
}
