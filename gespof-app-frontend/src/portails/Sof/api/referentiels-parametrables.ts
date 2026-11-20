import { requeteApi } from "@/shared/lib/api";
import { SERVICE_OPERATIONS_ENDPOINTS } from "./endpoints";
import type {
  NatureReferentielParam,
  ReferentielColonneParam,
  ReferentielLigneParam,
  ReferentielParamDetail,
  ReferentielParamResume,
  ReferentielVersionParam,
  TestTableResultatParam,
} from "@/portails/Sof/types/referentiel-parametrable.interface";

const BASE = SERVICE_OPERATIONS_ENDPOINTS.REFERENTIELS_PARAMETRABLES;

export function listerReferentielsParametrables(params?: {
  nature?: NatureReferentielParam | "";
  date?: string;
}): Promise<{ referentiels: ReferentielParamResume[] }> {
  const q = new URLSearchParams();
  if (params?.nature) q.set("nature", params.nature);
  if (params?.date) q.set("date", params.date);
  const qs = q.toString();
  return requeteApi(`${BASE}${qs ? `?${qs}` : ""}`);
}

export function detailReferentielParametrable(
  code: string,
): Promise<{ referentiel: ReferentielParamDetail }> {
  return requeteApi(`${BASE}/${encodeURIComponent(code)}`);
}

export function listerVersionsReferentiel(
  code: string,
): Promise<{ versions: ReferentielVersionParam[] }> {
  return requeteApi(`${BASE}/${encodeURIComponent(code)}/versions`);
}

export function detailVersionReferentiel(
  code: string,
  numero: number,
): Promise<{ version: ReferentielVersionParam; lignes: ReferentielLigneParam[] }> {
  return requeteApi(
    `${BASE}/${encodeURIComponent(code)}/versions/${numero}`,
  );
}

export function creerBrouillonReferentiel(
  code: string,
  donnees: { date_effet?: string; exercice?: number; depuis?: number },
): Promise<{ version: ReferentielVersionParam }> {
  return requeteApi(`${BASE}/${encodeURIComponent(code)}/versions`, {
    method: "POST",
    body: JSON.stringify(donnees),
  });
}

export function ajouterLigneReferentiel(
  code: string,
  numero: number,
  donnees: Record<string, unknown>,
): Promise<{ ligne: ReferentielLigneParam }> {
  return requeteApi(
    `${BASE}/${encodeURIComponent(code)}/versions/${numero}/lignes`,
    { method: "POST", body: JSON.stringify(donnees) },
  );
}

export function modifierLigneReferentiel(
  code: string,
  numero: number,
  cle: string,
  donnees: Record<string, unknown>,
): Promise<{ ligne: ReferentielLigneParam }> {
  return requeteApi(
    `${BASE}/${encodeURIComponent(code)}/versions/${numero}/lignes/${encodeURIComponent(cle)}`,
    { method: "PUT", body: JSON.stringify(donnees) },
  );
}

export function supprimerLigneReferentiel(
  code: string,
  numero: number,
  cle: string,
): Promise<{ ok: boolean }> {
  return requeteApi(
    `${BASE}/${encodeURIComponent(code)}/versions/${numero}/lignes/${encodeURIComponent(cle)}`,
    { method: "DELETE" },
  );
}

export function ajouterColonneReferentiel(
  code: string,
  donnees: Partial<ReferentielColonneParam> & { code: string; libelle: string; type: string; role: string },
): Promise<{ colonne: ReferentielColonneParam }> {
  return requeteApi(`${BASE}/${encodeURIComponent(code)}/colonnes`, {
    method: "POST",
    body: JSON.stringify(donnees),
  });
}

export function modifierColonneReferentiel(
  code: string,
  colonne: string,
  donnees: Record<string, unknown>,
): Promise<{ colonne: ReferentielColonneParam }> {
  return requeteApi(
    `${BASE}/${encodeURIComponent(code)}/colonnes/${encodeURIComponent(colonne)}`,
    { method: "PUT", body: JSON.stringify(donnees) },
  );
}

export function terminerColonneReferentiel(
  code: string,
  colonne: string,
  valideAu?: string,
): Promise<{ colonne: ReferentielColonneParam }> {
  return requeteApi(
    `${BASE}/${encodeURIComponent(code)}/colonnes/${encodeURIComponent(colonne)}/terminer`,
    { method: "POST", body: JSON.stringify({ valide_au: valideAu ?? "today" }) },
  );
}

export function lancerNonRegression(
  code: string,
  numero: number,
): Promise<Record<string, unknown>> {
  return requeteApi(
    `${BASE}/${encodeURIComponent(code)}/versions/${numero}/non-regression`,
    { method: "POST", body: "{}" },
  );
}

export function publierVersionReferentiel(
  code: string,
  numero: number,
  accepterEcartsMotif?: string,
): Promise<{ version: ReferentielVersionParam }> {
  return requeteApi(
    `${BASE}/${encodeURIComponent(code)}/versions/${numero}/publier`,
    {
      method: "POST",
      body: JSON.stringify(
        accepterEcartsMotif
          ? { accepter_ecarts_motif: accepterEcartsMotif }
          : {},
      ),
    },
  );
}

export function testerTableReferentiel(
  code: string,
  donnees: {
    entrees: Record<string, unknown>;
    date?: string;
    variante?: string;
    parametres?: Record<string, unknown>;
  },
): Promise<TestTableResultatParam> {
  return requeteApi(`${BASE}/${encodeURIComponent(code)}/tester`, {
    method: "POST",
    body: JSON.stringify(donnees),
  });
}

export function testerChaineReferentiel(
  chaine: string,
  donnees: {
    entrees: Record<string, unknown>;
    date?: string;
    variante?: string;
    parametres?: Record<string, unknown>;
  },
): Promise<Record<string, unknown>> {
  return requeteApi(
    `${BASE}/chaines/${encodeURIComponent(chaine)}/tester`,
    { method: "POST", body: JSON.stringify(donnees) },
  );
}
