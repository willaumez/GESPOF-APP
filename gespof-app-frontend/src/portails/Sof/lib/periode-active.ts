/** Clé localStorage — lue par le client API hors React. */
export const CLE_PERIODE_ACTIVE_SOF = "gespof.sof.periode-active";
export const CLE_DATE_DEBUT_SOF = "gespof.sof.date-debut";
export const CLE_DATE_FIN_SOF = "gespof.sof.date-fin";
/** Presets Oracle de la page courante → header X-SOF-Sync-Presets (activité sync). */
export const CLE_SYNC_PRESETS_SOF = "gespof.sof.sync-presets";

/** Format en-tête `X-SOF-Periode` : AAAA-MM. */
export function formatPeriodeActiveHeader(
  exerciceAnnee: number,
  mois: number,
): string {
  return `${exerciceAnnee}-${String(mois).padStart(2, "0")}`;
}

export function ecrirePeriodeActiveHeader(valeur: string | null): void {
  try {
    if (valeur) localStorage.setItem(CLE_PERIODE_ACTIVE_SOF, valeur);
    else localStorage.removeItem(CLE_PERIODE_ACTIVE_SOF);
  } catch {
    /* private mode */
  }
}

export function lirePeriodeActiveHeader(): string | null {
  try {
    const v = localStorage.getItem(CLE_PERIODE_ACTIVE_SOF);
    return v && /^\d{4}-\d{1,2}$/.test(v) ? v : null;
  } catch {
    return null;
  }
}

/** Lot 18 — plage topbar (AAAA-MM-JJ). */
export function ecrirePlageActiveHeaders(
  debutIso: string | null,
  finIso: string | null,
): void {
  try {
    if (debutIso && /^\d{4}-\d{2}-\d{2}$/.test(debutIso)) {
      localStorage.setItem(CLE_DATE_DEBUT_SOF, debutIso);
    } else {
      localStorage.removeItem(CLE_DATE_DEBUT_SOF);
    }
    if (finIso && /^\d{4}-\d{2}-\d{2}$/.test(finIso)) {
      localStorage.setItem(CLE_DATE_FIN_SOF, finIso);
    } else {
      localStorage.removeItem(CLE_DATE_FIN_SOF);
    }
  } catch {
    /* private mode */
  }
}

export function lireDateDebutHeader(): string | null {
  try {
    const v = localStorage.getItem(CLE_DATE_DEBUT_SOF);
    return v && /^\d{4}-\d{2}-\d{2}$/.test(v) ? v : null;
  } catch {
    return null;
  }
}

export function lireDateFinHeader(): string | null {
  try {
    const v = localStorage.getItem(CLE_DATE_FIN_SOF);
    return v && /^\d{4}-\d{2}-\d{2}$/.test(v) ? v : null;
  } catch {
    return null;
  }
}

export function ecrireSyncPresetsHeader(presets: string[] | null): void {
  try {
    if (presets && presets.length > 0) {
      localStorage.setItem(CLE_SYNC_PRESETS_SOF, presets.join(","));
    } else {
      localStorage.removeItem(CLE_SYNC_PRESETS_SOF);
    }
  } catch {
    /* private mode */
  }
}

export function lireSyncPresetsHeader(): string | null {
  try {
    const v = localStorage.getItem(CLE_SYNC_PRESETS_SOF);
    return v && v.trim() !== "" ? v.trim() : null;
  } catch {
    return null;
  }
}
