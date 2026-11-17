/**
 * Lecture des en-têtes Excel/CSV et comparaison au modèle attendu (imports SOF).
 */

export type StatutColonneModele = "ok" | "ko" | "neu";

export type ColonneModeleImport = {
  attendu: string;
  /** En-tête trouvé dans le fichier (si reconnu). */
  trouve: string | null;
  statut: StatutColonneModele;
};

export type ResumeModeleImport = {
  ok: number;
  ko: number;
  total: number;
  conforme: boolean;
};

export function normaliserEntete(valeur: string): string {
  return valeur
    .normalize("NFD")
    .replace(/[\u0300-\u036f]/g, "")
    .toUpperCase()
    .replace(/[^A-Z0-9]+/g, "_")
    .replace(/^_|_$/g, "");
}

/**
 * Lit la première ligne non vide du premier onglet (ou d'un onglet nommé).
 */
export async function lireEntetesFichier(
  fichier: File,
  options?: { feuille?: string | number },
): Promise<string[]> {
  const XLSX = await import("xlsx");
  const buffer = await fichier.arrayBuffer();
  const wb = XLSX.read(buffer, { type: "array", sheetRows: 30 });
  const nom =
    typeof options?.feuille === "string"
      ? options.feuille
      : typeof options?.feuille === "number"
        ? wb.SheetNames[options.feuille]
        : wb.SheetNames[0];
  if (!nom) return [];
  const sheet = wb.Sheets[nom];
  if (!sheet) return [];
  const rows = XLSX.utils.sheet_to_json<(string | number | null | undefined)[]>(
    sheet,
    { header: 1, defval: "", raw: false },
  ) as unknown as Array<Array<string | number | null | undefined>>;

  for (const row of rows) {
    if (!Array.isArray(row)) continue;
    const cells = row.map((c) => String(c ?? "").trim());
    if (cells.every((c) => c === "")) continue;
    return cells.filter((c) => c !== "");
  }

  return [];
}

/**
 * Compare les en-têtes attendus aux en-têtes trouvés dans le fichier.
 * Si `trouves` est null, statut « neu » (non vérifiable).
 */
export function comparerEntetesModele(
  attendus: readonly string[],
  trouves: readonly string[] | null,
): ColonneModeleImport[] {
  if (trouves == null) {
    return attendus.map((attendu) => ({
      attendu,
      trouve: null,
      statut: "neu" as const,
    }));
  }

  const index = new Map<string, string>();
  for (const t of trouves) {
    const n = normaliserEntete(t);
    if (n && !index.has(n)) index.set(n, t);
  }

  return attendus.map((attendu) => {
    const n = normaliserEntete(attendu);
    const trouve = index.get(n) ?? null;
    return {
      attendu,
      trouve,
      statut: trouve ? ("ok" as const) : ("ko" as const),
    };
  });
}

export function resumeModeleImport(
  colonnes: readonly ColonneModeleImport[],
): ResumeModeleImport {
  const ok = colonnes.filter((c) => c.statut === "ok").length;
  const ko = colonnes.filter((c) => c.statut === "ko").length;
  const total = colonnes.length;
  return {
    ok,
    ko,
    total,
    conforme: total > 0 && ko === 0 && colonnes.every((c) => c.statut !== "neu"),
  };
}
