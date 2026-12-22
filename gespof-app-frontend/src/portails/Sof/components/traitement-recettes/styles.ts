import { ErreurApi } from "@/shared/lib/api";

/** Styles et petites fonctions communs aux pages Recettes › Fiscales et Recettes › TVA (norme des pages SOF). */

export const SOF_VERT = "#2a7f62";
export const BOUTON =
  "inline-flex h-[38px] items-center gap-2 rounded-md border border-[#cbd5e1] bg-white px-3.5 text-[13.5px] font-semibold text-[#0f172a] hover:brightness-95 disabled:cursor-not-allowed disabled:opacity-50";
export const BOUTON_VERT =
  "inline-flex h-[38px] items-center gap-2 rounded-md bg-[#2a7f62] px-3.5 text-[13.5px] font-semibold text-white hover:brightness-95 disabled:cursor-not-allowed disabled:opacity-50";
export const PETIT_BOUTON =
  "inline-flex h-7 items-center gap-1 whitespace-nowrap rounded-[5px] border border-[#cbd5e1] bg-white px-2.5 text-[12px] font-semibold text-[#334155] hover:bg-[#f1f5f9] disabled:cursor-not-allowed disabled:opacity-50";
export const CHAMP =
  "h-[34px] rounded-md border border-[#cbd5e1] bg-white px-2.5 text-[13px] text-[#0f172a] outline-none focus:border-[#2a7f62] disabled:bg-[#f8fafc] disabled:text-[#64748b]";
export const ETIQUETTE = "flex flex-col gap-1 text-[11px] font-semibold tracking-[0.06em] text-[#64748b] uppercase";
export const MONO = { fontFamily: '"IBM Plex Mono", ui-monospace, monospace', fontVariantNumeric: "tabular-nums" } as const;

export const TABLE = "w-full border-separate border-spacing-0 text-[13px] text-[#0f172a]";
export const ENTETE = "bg-[#1e6650] text-[11px] font-semibold tracking-[0.04em] text-white uppercase";
export const TH = "border border-[#14533f] bg-[#1e6650] px-2.5 py-2";
export const TD = "border border-[#cbd5e1] px-2.5 py-1.5 align-middle";
export const LIGNE_SURVOL = "[&>td]:bg-white hover:[&>td]:bg-[#f8fafc]";
export const LIGNE_TOTAL = "font-semibold text-[#1e6650] [&>td]:bg-[#e3f1ea]";
/** Colonne du mois de période (teinte de la Vue annuelle du RD Model). Le fond passe en style : les variantes de ligne `[&>td]:bg-*` l'emportent sur une classe. */
export const TH_MOIS_PERIODE = "bg-[#e3f1ea] text-[#1e6650]";
export const FOND_MOIS_PERIODE = { background: "#e3f1ea" } as const;

/** Mois de la période (fin de la plage), en index 0 à 11 ; null si elle n'est pas dans l'exercice affiché. */
export function indexMoisPeriode(fin: string | null, annee: number): number | null {
  if (!fin || Number(fin.slice(0, 4)) !== annee) return null;
  const mois = Number(fin.slice(5, 7));
  return mois >= 1 && mois <= 12 ? mois - 1 : null;
}

export const DIALOG =
  "flex max-h-[calc(100dvh-2rem)] w-full max-w-[calc(100%-2rem)] flex-col gap-0 overflow-hidden p-0 sm:max-w-[min(680px,calc(100vw-2rem))]";
/** Dialogues d'import et d'export : aussi larges que l'aperçu du classeur, dans la limite de l'écran. */
export const DIALOG_CLASSEUR =
  "flex max-h-[calc(100dvh-2rem)] w-auto min-w-[min(560px,calc(100vw-2rem))] max-w-[calc(100vw-2rem)] flex-col gap-0 overflow-hidden p-0 sm:max-w-[calc(100vw-2rem)]";
export const DIALOG_CORPS = "min-h-0 flex-1 space-y-4 overflow-y-auto p-4";
export const DIALOG_PIED = "m-0 gap-2 rounded-none border-t border-[#e2e8f0] bg-transparent px-4 py-3 sm:justify-end";

export function dateFr(iso: string | null | undefined): string {
  if (!iso) return "—";
  const [a, m, j] = iso.slice(0, 10).split("-");
  return `${j}/${m}/${a}`;
}

export function dateHeureFr(iso: string | null | undefined): string {
  if (!iso) return "—";
  const d = new Date(iso);
  return Number.isNaN(d.getTime()) ? "—" : d.toLocaleString("fr-FR", { dateStyle: "short", timeStyle: "short" });
}

export function messageErreur(e: unknown): string {
  const brut = e instanceof Error ? e.message : "Opération impossible.";
  if (/ORA-12170|TCP connect timeout|Cannot connect/i.test(brut)) {
    return "Connexion à Oracle impossible (délai dépassé). Vérifiez le réseau vers l’esclave SGP, puis relancez l’extraction.";
  }
  return brut;
}

/** Messages par champ d'une réponse 400. */
export function erreursChamps(e: unknown): Record<string, string> {
  const erreurs = e instanceof ErreurApi ? e.corps?.erreurs : undefined;
  return erreurs && typeof erreurs === "object" ? (erreurs as Record<string, string>) : {};
}

export const nul = (montant: string | null | undefined) => Math.abs(Number(montant ?? 0)) < 0.005;

/** « Montant DRHP saisi » → « montant DRHP saisi », dans une phrase. */
export const enPhrase = (texte: string) => texte.charAt(0).toLowerCase() + texte.slice(1);
