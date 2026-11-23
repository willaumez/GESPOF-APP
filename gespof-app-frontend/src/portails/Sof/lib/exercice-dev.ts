import type { DateRange } from "react-day-picker";
import type { ExerciceSof } from "@/portails/Sof/types/referentiel.interface";

/** Clé localStorage — période Dev topbar (début → fin). */
export const CLE_EXERCICE_DEV_PERIODE = "sof-exercice-dev-periode";

/**
 * Période Dev par défaut pour toute la phase de développement.
 * Modifiable via la topbar ; la valeur choisie est mémorisée dans localStorage.
 */
export const PERIODE_DEV_PAR_DEFAUT = {
  debut: "2022-01-01",
  fin: "2022-02-20",
} as const;

export type PeriodeDev = { debut: string; fin: string };

export function isoValide(v: string): boolean {
  return /^\d{4}-\d{2}-\d{2}$/.test(v);
}

export function parseIsoLocal(iso: string): Date {
  const [y, m, d] = iso.split("-").map(Number);
  return new Date(y, m - 1, d);
}

export function lirePeriodeDevStockee(): PeriodeDev | null {
  try {
    const raw = localStorage.getItem(CLE_EXERCICE_DEV_PERIODE);
    if (!raw) return null;
    const p = JSON.parse(raw) as PeriodeDev;
    if (isoValide(p.debut) && isoValide(p.fin) && p.debut <= p.fin) return p;
    return null;
  } catch {
    return null;
  }
}

export function ecrirePeriodeDevStockee(p: PeriodeDev): void {
  try {
    localStorage.setItem(CLE_EXERCICE_DEV_PERIODE, JSON.stringify(p));
  } catch {
    /* private mode */
  }
}

/** Période Dev effective : localStorage sinon défaut 2022. */
export function resoudrePeriodeDev(): PeriodeDev {
  return lirePeriodeDevStockee() ?? { ...PERIODE_DEV_PAR_DEFAUT };
}

export function periodeDevVersDateRange(p: PeriodeDev): DateRange {
  return { from: parseIsoLocal(p.debut), to: parseIsoLocal(p.fin) };
}

/** Construit un exercice de travail local (phase de développement). */
export function exerciceDepuisPeriodeDev(debut: string, fin: string): ExerciceSof {
  const annee = Number(fin.slice(0, 4));
  return {
    annee,
    balance_initiale: "0",
    loi_en_vigueur: null,
    loi_en_vigueur_libelle: null,
    prefixe_ad: annee % 100,
    delai_arriere_jours: 90,
    statut: "ouvert",
    statut_libelle: "Dev",
    date_ouverture: debut,
    date_cloture: null,
    ouvert: true,
    date_situation: fin,
  };
}
