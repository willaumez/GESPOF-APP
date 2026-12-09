import { requeteApi } from "@/shared/lib/api";
import { ENDPOINTS_PARAMETRAGE } from "./endpoints";
import type {
  ExecutionN1Sof,
  GrilleSof,
  LoiFinancesSof,
  RapAnterieurSof,
  TypeGrilleSof,
  TypeLoiFinances,
} from "@/portails/Sof/types/parametrage.interface";

export function listerLoisFinances(
  exerciceAnnee: number,
): Promise<{ lois: LoiFinancesSof[] }> {
  return requeteApi(
    `${ENDPOINTS_PARAMETRAGE.LOI_FINANCES}/${exerciceAnnee}`,
  );
}

export function obtenirLoiFinances(
  exerciceAnnee: number,
  type: TypeLoiFinances,
): Promise<{ loi: LoiFinancesSof }> {
  return requeteApi(
    `${ENDPOINTS_PARAMETRAGE.LOI_FINANCES}/${exerciceAnnee}/${type}`,
  );
}

export function enregistrerLoiFinances(
  exerciceAnnee: number,
  type: TypeLoiFinances,
  donnees: Partial<LoiFinancesSof>,
): Promise<{ loi: LoiFinancesSof }> {
  return requeteApi(
    `${ENDPOINTS_PARAMETRAGE.LOI_FINANCES}/${exerciceAnnee}/${type}`,
    { method: "PUT", body: JSON.stringify(donnees) },
  );
}

export function obtenirGrille(
  exerciceAnnee: number,
  type: TypeGrilleSof,
): Promise<{ grille: GrilleSof }> {
  return requeteApi(
    `${ENDPOINTS_PARAMETRAGE.GRILLES}/${exerciceAnnee}/${type}`,
  );
}

export function enregistrerGrille(
  exerciceAnnee: number,
  type: TypeGrilleSof,
  donnees: { unite_saisie?: string; lignes: GrilleSof["lignes"] },
): Promise<{ grille: GrilleSof }> {
  return requeteApi(
    `${ENDPOINTS_PARAMETRAGE.GRILLES}/${exerciceAnnee}/${type}`,
    { method: "PUT", body: JSON.stringify(donnees) },
  );
}

export function obtenirExecutionN1(
  exerciceCourant: number,
): Promise<ExecutionN1Sof> {
  return requeteApi(
    `${ENDPOINTS_PARAMETRAGE.EXECUTION_N1}/${exerciceCourant}`,
  );
}

export function enregistrerExecutionN1(
  exerciceCourant: number,
  donnees: { lignes: ExecutionN1Sof["lignes"] },
): Promise<ExecutionN1Sof> {
  return requeteApi(
    `${ENDPOINTS_PARAMETRAGE.EXECUTION_N1}/${exerciceCourant}`,
    { method: "PUT", body: JSON.stringify(donnees) },
  );
}

export function obtenirRapAnterieurs(
  exerciceAnnee: number,
): Promise<RapAnterieurSof> {
  return requeteApi(
    `${ENDPOINTS_PARAMETRAGE.RAP_ANTERIEURS}/${exerciceAnnee}`,
  );
}

export function importerRapAnterieurs(
  exerciceAnnee: number,
  donnees: {
    fichier?: string;
    lignes: RapAnterieurSof["lignes"];
  },
): Promise<RapAnterieurSof> {
  return requeteApi(
    `${ENDPOINTS_PARAMETRAGE.RAP_ANTERIEURS}/${exerciceAnnee}`,
    { method: "POST", body: JSON.stringify(donnees) },
  );
}

export type RapParametreItem = {
  cle: string;
  libelle: string;
  source: string;
  valeur: unknown;
  valeur_script: unknown;
  modifie: boolean;
  lien?: string;
  modifie_par?: string | null;
  modifie_le?: string | null;
};

export type RapParametresReponse = {
  exercice: number;
  parametres: RapParametreItem[];
  exclusions: {
    mdr: string[];
    ordonnances: string[];
    natures: string[];
    nb_ordonnances: number;
  };
  bandeau?: string;
};

export function obtenirRapParametres(
  exerciceAnnee: number,
): Promise<RapParametresReponse> {
  return requeteApi(
    `${ENDPOINTS_PARAMETRAGE.RAP_PARAMETRES}/${exerciceAnnee}`,
  );
}

export function enregistrerRapParametres(
  exerciceAnnee: number,
  valeurs: Record<string, unknown>,
): Promise<RapParametresReponse> {
  return requeteApi(
    `${ENDPOINTS_PARAMETRAGE.RAP_PARAMETRES}/${exerciceAnnee}`,
    { method: "PUT", body: JSON.stringify({ valeurs }) },
  );
}

export function retablirRapParametre(
  exerciceAnnee: number,
  cle: string,
): Promise<RapParametresReponse> {
  return requeteApi(
    `${ENDPOINTS_PARAMETRAGE.RAP_PARAMETRES}/${exerciceAnnee}/${cle}/retablir`,
    { method: "POST" },
  );
}
