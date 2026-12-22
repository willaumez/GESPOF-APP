import { envoyerFichier, requeteApi, type OptionsLecture } from "@/shared/lib/api";
import { ENDPOINTS_REFERENTIELS } from "./endpoints";
import type {
  CodeTofeSof,
  CompteSuiviSaisie,
  CompteSuiviSof,
  ExclusionRapSaisie,
  ExclusionRapSof,
  ExerciceSof,
  ExerciceSofSaisie,
  PeriodeSof,
  RubriqueDepenseNoeud,
  RubriqueDestination,
  RubriqueRecetteNoeud,
  RubriqueSofCreation,
  RubriqueSofSaisie,
  PosteComptableSaisie,
  PosteComptableSof,
  SocietePetroliereSaisie,
  SocietePetroliereSof,
  StatutPeriodeSof,
  TypeExclusionRap,
} from "@/portails/Sof/types/referentiel.interface";

export function listerRubriquesRecettes(): Promise<{ rubriques: RubriqueRecetteNoeud[] }> {
  return requeteApi(ENDPOINTS_REFERENTIELS.RUBRIQUES_RECETTES);
}

export function listerRubriquesDepenses(): Promise<{ rubriques: RubriqueDepenseNoeud[] }> {
  return requeteApi(ENDPOINTS_REFERENTIELS.RUBRIQUES_DEPENSES);
}

export function creerRubriqueRecette(
  donnees: RubriqueSofCreation,
): Promise<{ rubrique: RubriqueRecetteNoeud }> {
  return requeteApi(ENDPOINTS_REFERENTIELS.RUBRIQUES_RECETTES, {
    method: "POST",
    body: JSON.stringify(donnees),
  });
}

export function creerRubriqueDepense(
  donnees: RubriqueSofCreation,
): Promise<{ rubrique: RubriqueDepenseNoeud }> {
  return requeteApi(ENDPOINTS_REFERENTIELS.RUBRIQUES_DEPENSES, {
    method: "POST",
    body: JSON.stringify(donnees),
  });
}

export function enregistrerRubriqueRecette(
  code: string,
  donnees: RubriqueSofSaisie,
): Promise<{ rubrique: RubriqueRecetteNoeud }> {
  return requeteApi(
    `${ENDPOINTS_REFERENTIELS.RUBRIQUES_RECETTES}/${encodeURIComponent(code)}`,
    { method: "PUT", body: JSON.stringify(donnees) },
  );
}

export function enregistrerRubriqueDepense(
  code: string,
  donnees: RubriqueSofSaisie,
): Promise<{ rubrique: RubriqueDepenseNoeud }> {
  return requeteApi(
    `${ENDPOINTS_REFERENTIELS.RUBRIQUES_DEPENSES}/${encodeURIComponent(code)}`,
    { method: "PUT", body: JSON.stringify(donnees) },
  );
}

export function reordonnerRubriquesRecettes(
  parentCode: string | null,
  codes: string[],
): Promise<{ rubriques: RubriqueRecetteNoeud[] }> {
  return requeteApi(`${ENDPOINTS_REFERENTIELS.RUBRIQUES_RECETTES}/reordonner`, {
    method: "PUT",
    body: JSON.stringify({ parent_code: parentCode, codes }),
  });
}

export function reordonnerRubriquesDepenses(
  parentCode: string | null,
  codes: string[],
): Promise<{ rubriques: RubriqueDepenseNoeud[] }> {
  return requeteApi(`${ENDPOINTS_REFERENTIELS.RUBRIQUES_DEPENSES}/reordonner`, {
    method: "PUT",
    body: JSON.stringify({ parent_code: parentCode, codes }),
  });
}

/**
 * Déplace une rubrique (avec ses sous-rubriques) sous `parent_code` (null = racine), au rang
 * `position` parmi ses nouveaux frères (0 = en premier). Sert au glisser-déposer de la
 * nomenclature et au changement de parent dans la fiche.
 */
export function deplacerRubriqueRecette(
  code: string,
  destination: RubriqueDestination,
): Promise<{ rubrique: RubriqueRecetteNoeud }> {
  return requeteApi(
    `${ENDPOINTS_REFERENTIELS.RUBRIQUES_RECETTES}/${encodeURIComponent(code)}/deplacer`,
    { method: "PUT", body: JSON.stringify(destination) },
  );
}

export function deplacerRubriqueDepense(
  code: string,
  destination: RubriqueDestination,
): Promise<{ rubrique: RubriqueDepenseNoeud }> {
  return requeteApi(
    `${ENDPOINTS_REFERENTIELS.RUBRIQUES_DEPENSES}/${encodeURIComponent(code)}/deplacer`,
    { method: "PUT", body: JSON.stringify(destination) },
  );
}

export function supprimerRubriqueRecette(code: string): Promise<void> {
  return requeteApi(
    `${ENDPOINTS_REFERENTIELS.RUBRIQUES_RECETTES}/${encodeURIComponent(code)}`,
    { method: "DELETE" },
  );
}

export function supprimerRubriqueDepense(code: string): Promise<void> {
  return requeteApi(
    `${ENDPOINTS_REFERENTIELS.RUBRIQUES_DEPENSES}/${encodeURIComponent(code)}`,
    { method: "DELETE" },
  );
}

export function listerCodesTofe(): Promise<{ codes: CodeTofeSof[] }> {
  return requeteApi(ENDPOINTS_REFERENTIELS.CODES_TOFE);
}

export function creerCodeTofe(donnees: {
  code: string;
  libelle: string;
}): Promise<{ code_tofe: CodeTofeSof }> {
  return requeteApi(ENDPOINTS_REFERENTIELS.CODES_TOFE, {
    method: "POST",
    body: JSON.stringify(donnees),
  });
}

export function enregistrerCodeTofe(
  code: string,
  donnees: { libelle: string },
): Promise<{ code_tofe: CodeTofeSof }> {
  return requeteApi(
    `${ENDPOINTS_REFERENTIELS.CODES_TOFE}/${encodeURIComponent(code)}`,
    { method: "PUT", body: JSON.stringify(donnees) },
  );
}

export function supprimerCodeTofe(code: string): Promise<void> {
  return requeteApi(
    `${ENDPOINTS_REFERENTIELS.CODES_TOFE}/${encodeURIComponent(code)}`,
    { method: "DELETE" },
  );
}

export function listerComptesSuivi(): Promise<{ comptes: CompteSuiviSof[] }> {
  return requeteApi(ENDPOINTS_REFERENTIELS.COMPTES_SUIVI);
}

export function creerCompteSuivi(
  donnees: CompteSuiviSaisie,
): Promise<{ compte: CompteSuiviSof }> {
  return requeteApi(ENDPOINTS_REFERENTIELS.COMPTES_SUIVI, {
    method: "POST",
    body: JSON.stringify(donnees),
  });
}

export function enregistrerCompteSuivi(
  compte: string,
  nature: string,
  donnees: Partial<Omit<CompteSuiviSaisie, "compte" | "nature">>,
): Promise<{ compte: CompteSuiviSof }> {
  return requeteApi(
    `${ENDPOINTS_REFERENTIELS.COMPTES_SUIVI}/${encodeURIComponent(compte)}/${encodeURIComponent(nature)}`,
    { method: "PUT", body: JSON.stringify(donnees) },
  );
}

export function supprimerCompteSuivi(
  compte: string,
  nature: string,
): Promise<void> {
  return requeteApi(
    `${ENDPOINTS_REFERENTIELS.COMPTES_SUIVI}/${encodeURIComponent(compte)}/${encodeURIComponent(nature)}`,
    { method: "DELETE" },
  );
}

export function listerSocietesPetrolieres(): Promise<{
  societes: SocietePetroliereSof[];
}> {
  return requeteApi(ENDPOINTS_REFERENTIELS.SOCIETES_PETROLIERES);
}

/** Page Recette-pétrole : comptes PETROLE + sociétés + alerte NIF. */
export function chargerRecettePetrole(options?: {
  actifs?: "oui" | "tous" | "non";
  q?: string;
}): Promise<{
  comptes: Array<Record<string, unknown>>;
  societes: SocietePetroliereSof[];
  alerte_nif: { present: boolean; nif: string } | null;
}> {
  const params = new URLSearchParams();
  if (options?.actifs) params.set("actifs", options.actifs);
  if (options?.q?.trim()) params.set("q", options.q.trim());
  const qs = params.toString();
  return requeteApi(
    `${ENDPOINTS_REFERENTIELS.RECETTE_PETROLE}${qs ? `?${qs}` : ""}`,
  );
}

export function creerSocietePetroliere(
  donnees: SocietePetroliereSaisie,
): Promise<{ societe: SocietePetroliereSof }> {
  return requeteApi(ENDPOINTS_REFERENTIELS.SOCIETES_PETROLIERES, {
    method: "POST",
    body: JSON.stringify(donnees),
  });
}

export function enregistrerSocietePetroliere(
  matricule: string,
  donnees: Partial<Omit<SocietePetroliereSaisie, "matricule">>,
): Promise<{ societe: SocietePetroliereSof }> {
  return requeteApi(
    `${ENDPOINTS_REFERENTIELS.SOCIETES_PETROLIERES}/${encodeURIComponent(matricule)}`,
    { method: "PUT", body: JSON.stringify(donnees) },
  );
}

export function supprimerSocietePetroliere(matricule: string): Promise<void> {
  return requeteApi(
    `${ENDPOINTS_REFERENTIELS.SOCIETES_PETROLIERES}/${encodeURIComponent(matricule)}`,
    { method: "DELETE" },
  );
}

export function listerPostesComptables(): Promise<{ postes: PosteComptableSof[] }> {
  return requeteApi(ENDPOINTS_REFERENTIELS.POSTES_COMPTABLES);
}

export function creerPosteComptable(
  donnees: PosteComptableSaisie,
): Promise<{ poste: PosteComptableSof }> {
  return requeteApi(ENDPOINTS_REFERENTIELS.POSTES_COMPTABLES, {
    method: "POST",
    body: JSON.stringify(donnees),
  });
}

export function enregistrerPosteComptable(
  code: string,
  donnees: Partial<Omit<PosteComptableSaisie, "code">>,
): Promise<{ poste: PosteComptableSof }> {
  return requeteApi(
    `${ENDPOINTS_REFERENTIELS.POSTES_COMPTABLES}/${encodeURIComponent(code)}`,
    { method: "PUT", body: JSON.stringify(donnees) },
  );
}

export function supprimerPosteComptable(code: string): Promise<void> {
  return requeteApi(
    `${ENDPOINTS_REFERENTIELS.POSTES_COMPTABLES}/${encodeURIComponent(code)}`,
    { method: "DELETE" },
  );
}

export function listerPeriodes(
  exerciceAnnee?: number,
  options?: OptionsLecture,
): Promise<{ periodes: PeriodeSof[] }> {
  const q =
    exerciceAnnee != null
      ? `?exercice=${encodeURIComponent(String(exerciceAnnee))}`
      : "";
  return requeteApi(`${ENDPOINTS_REFERENTIELS.PERIODES}${q}`, options);
}

/** Ouvre un mois (chef SOF) ; le mois précédent doit déjà être ouvert, sauf pour janvier. */
export function ouvrirPeriode(
  exerciceAnnee: number,
  mois: number,
): Promise<{ periode: PeriodeSof }> {
  return requeteApi(ENDPOINTS_REFERENTIELS.PERIODES, {
    method: "POST",
    body: JSON.stringify({ exercice_annee: exerciceAnnee, mois }),
  });
}

export function enregistrerPeriode(
  id: number,
  donnees: { statut?: StatutPeriodeSof; date_situation?: string | null },
): Promise<{ periode: PeriodeSof }> {
  return requeteApi(`${ENDPOINTS_REFERENTIELS.PERIODES}/${id}`, {
    method: "PUT",
    body: JSON.stringify(donnees),
  });
}

export function listerExercices(options?: OptionsLecture): Promise<{ exercices: ExerciceSof[] }> {
  return requeteApi(ENDPOINTS_REFERENTIELS.EXERCICES, options);
}

export function obtenirExerciceCourant(): Promise<{ exercice: ExerciceSof | null }> {
  return requeteApi(`${ENDPOINTS_REFERENTIELS.EXERCICES}/courant`);
}

export function obtenirExercice(annee: number): Promise<{ exercice: ExerciceSof }> {
  return requeteApi(`${ENDPOINTS_REFERENTIELS.EXERCICES}/${annee}`);
}

export function enregistrerExercice(
  annee: number,
  donnees: ExerciceSofSaisie,
): Promise<{ exercice: ExerciceSof }> {
  return requeteApi(`${ENDPOINTS_REFERENTIELS.EXERCICES}/${annee}`, {
    method: "PUT",
    body: JSON.stringify(donnees),
  });
}

export function ouvrirNouvelExercice(
  anneeSource?: number,
): Promise<{ exercice: ExerciceSof }> {
  return requeteApi(ENDPOINTS_REFERENTIELS.EXERCICES, {
    method: "POST",
    body: JSON.stringify(anneeSource != null ? { annee_source: anneeSource } : {}),
  });
}

/**
 * « Définir l'exercice » (barre du haut) : crée l'exercice d'une année absente et ouvre un seul
 * mois (le mois en cours, sinon janvier), sans clôturer d'exercice (POST existant, champ « annee »).
 */
export function creerExercice(annee: number): Promise<{ exercice: ExerciceSof }> {
  return requeteApi(ENDPOINTS_REFERENTIELS.EXERCICES, {
    method: "POST",
    body: JSON.stringify({ annee }),
  });
}

/** Ce qu'une suppression d'exercice ou de mois emporterait (aucune donnée supprimée). */
export type ApercuSuppression = {
  cible: string;
  /** Texte à retaper pour confirmer : « 2024 » (exercice) ou « 2024-03 » (mois). */
  confirmation_attendue: string;
  impact: Array<{ table: string; libelle: string; nombre: number }>;
  total: number;
};

export type ResultatSuppression = {
  cible: string;
  supprime: Array<{ table: string; libelle: string; nombre: number }>;
  total: number;
};

/** Aperçu de la suppression d'un exercice (administrateur) : rien n'est supprimé. */
export function apercuSuppressionExercice(annee: number): Promise<ApercuSuppression> {
  return requeteApi(`${ENDPOINTS_REFERENTIELS.EXERCICES}/${annee}?apercu=1`, { method: "DELETE" });
}

/** Supprime l'exercice, ses mois et toutes leurs données (irréversible, administrateur). */
export function supprimerExercice(annee: number, confirmation: string): Promise<ResultatSuppression> {
  const q = new URLSearchParams({ confirmation });
  return requeteApi(`${ENDPOINTS_REFERENTIELS.EXERCICES}/${annee}?${q.toString()}`, { method: "DELETE" });
}

/** Aperçu de la suppression d'un mois (administrateur) : rien n'est supprimé. */
export function apercuSuppressionPeriode(periodeId: number): Promise<ApercuSuppression> {
  return requeteApi(`${ENDPOINTS_REFERENTIELS.PERIODES}/${periodeId}?apercu=1`, { method: "DELETE" });
}

/** Supprime un mois et toutes ses données (irréversible, administrateur). */
export function supprimerPeriode(periodeId: number, confirmation: string): Promise<ResultatSuppression> {
  const q = new URLSearchParams({ confirmation });
  return requeteApi(`${ENDPOINTS_REFERENTIELS.PERIODES}/${periodeId}?${q.toString()}`, { method: "DELETE" });
}

export function cloturerExercice(annee: number): Promise<{ exercice: ExerciceSof }> {
  return requeteApi(`${ENDPOINTS_REFERENTIELS.EXERCICES}/${annee}/cloturer`, {
    method: "POST",
    body: JSON.stringify({}),
  });
}

export function listerExclusionsRap(
  type?: TypeExclusionRap,
): Promise<{
  exclusions: ExclusionRapSof[];
  regles_fixes?: import("@/portails/Sof/types/referentiel.interface").RegleFixeRap[];
  natures?: ExclusionRapSof[];
}> {
  const q = type ? `?type=${encodeURIComponent(type)}` : "";
  return requeteApi(`${ENDPOINTS_REFERENTIELS.EXCLUSIONS_RAP}${q}`);
}

export function creerExclusionRap(
  donnees: ExclusionRapSaisie,
): Promise<{ exclusion: ExclusionRapSof }> {
  return requeteApi(ENDPOINTS_REFERENTIELS.EXCLUSIONS_RAP, {
    method: "POST",
    body: JSON.stringify(donnees),
  });
}

export function supprimerExclusionRap(
  id: number,
  motif?: string,
): Promise<void> {
  return requeteApi(`${ENDPOINTS_REFERENTIELS.EXCLUSIONS_RAP}/${id}`, {
    method: "DELETE",
    body: JSON.stringify(motif ? { motif } : {}),
  });
}

export type RapportImportComptesExtraction = {
  crees: number;
  modifies: number;
  ignores: number;
  apercu: Array<Record<string, unknown>>;
};

export function apercuImportComptesExtraction(
  fichier: File,
): Promise<RapportImportComptesExtraction> {
  return envoyerFichier(
    `${ENDPOINTS_REFERENTIELS.COMPTES_EXTRACTION}/import/apercu`,
    fichier,
  );
}

export function validerImportComptesExtraction(
  fichier: File,
): Promise<RapportImportComptesExtraction> {
  return envoyerFichier(
    `${ENDPOINTS_REFERENTIELS.COMPTES_EXTRACTION}/import`,
    fichier,
  );
}

export type CompletudeReferentielItem = {
  id: string;
  libelle: string;
  nombre: number;
  manquant: boolean;
};

export type CompletudeReferentiels = {
  manquants: string[];
  items: CompletudeReferentielItem[];
};

/** Statut vide/plein des référentiels du menu Configuration › Référentiels. */
export function lireCompletudeReferentiels(
  options?: OptionsLecture,
): Promise<CompletudeReferentiels> {
  return requeteApi(ENDPOINTS_REFERENTIELS.COMPLETUDE, options);
}
