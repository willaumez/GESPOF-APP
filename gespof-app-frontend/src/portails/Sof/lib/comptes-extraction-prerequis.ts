/**
 * Miroir front de ComptesExtractionPrerequis (back) :
 * famille de comptes requise par preset Oracle.
 */
const FAMILLE_PAR_PRESET: Readonly<Record<string, string>> = {
  "ig-douanes": "DOUANE",
  "ig-rusid": "DOUANE",
  "ig-petrole-comptes": "PETROLE",
  "ig-tva": "TVA",
  "ig-avances-etat": "AVANCES",
  "ig-avances-postes": "AVANCES",
  "ig-cdel-4742": "CREDITS_DELEGUES",
  "ig-recettes-fiscales": "RECETTES_FISCALES",
  "ig-mvm-fe": "MOUVEMENTS_FONDS",
};

const LIBELLE_FAMILLE: Readonly<Record<string, string>> = {
  DOUANE: "Douanes",
  PETROLE: "Pétrole",
  TVA: "TVA",
  AVANCES: "Avances",
  CREDITS_DELEGUES: "Crédits délégués",
  RECETTES_FISCALES: "Recettes fiscales",
  MOUVEMENTS_FONDS: "Mouvements de fonds",
};

export function estMessageBlocageComptes(message: string | null | undefined): boolean {
  return Boolean(message?.includes("Aucun compte d’extraction") || message?.includes("Aucun compte d'extraction"));
}

export function messageBlocageComptesPourPresets(
  presets: string[],
  famillesPresentes: ReadonlySet<string>,
): string | null {
  const manquantes = new Set<string>();
  for (const preset of presets) {
    const famille = FAMILLE_PAR_PRESET[preset];
    if (!famille) continue;
    if (!famillesPresentes.has(famille)) {
      manquantes.add(famille);
    }
  }
  if (manquantes.size === 0) return null;
  const libs = [...manquantes].map((f) => LIBELLE_FAMILLE[f] ?? f);
  return `Aucun compte d’extraction « ${libs.join(" », « ")} » en référentiel. Importez-les dans Configuration › Référentiels › Comptes d’extraction avant d’extraire.`;
}

export function famillesDepuisComptes(
  comptes: Array<{ famille?: string | null; actif?: boolean | string | null }>,
): Set<string> {
  const out = new Set<string>();
  for (const c of comptes) {
    const actif = c.actif;
    if (actif === false || actif === "non" || actif === "0") continue;
    const f = String(c.famille ?? "").trim().toUpperCase();
    if (f) out.add(f);
  }
  return out;
}
