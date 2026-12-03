import type { ProgressionExtraction } from "@/portails/Sof/components/recettes-douanieres/ExtractionProgress";
import {
  SofChargement,
  SOF_CHARGEMENT_DONNEES,
} from "@/portails/Sof/components/SofTableChargement";

interface OracleChargementProps {
  /** Progression réelle (extraction / sync) — utilisée pour afficher un %. */
  progression?: ProgressionExtraction | null;
  minHeight?: number;
  libelleFallback?: string;
}

function messageDepuisProgression(
  progression: ProgressionExtraction | null | undefined,
  fallback: string,
): { message: string; pourcentage: number | null } {
  const pctRaw = progression?.pourcentage;
  const pourcentage =
    pctRaw != null && Number.isFinite(pctRaw) && pctRaw > 0
      ? Math.min(100, Math.round(pctRaw))
      : null;

  const libelle = progression?.libelle?.trim();
  const detail = progression?.message?.trim();
  const compte =
    progression?.compte && progression.compte !== "lot"
      ? progression.compte.trim()
      : "";

  let message = fallback;
  if (libelle) {
    message = libelle;
  } else if (detail) {
    message = detail;
  } else if (compte) {
    message = `Chargement ${compte}…`;
  }

  // Évite « Chargement de la page » sur un flux Oracle → données.
  if (message === "Chargement de la page…" || message === "Chargement de la page") {
    message = SOF_CHARGEMENT_DONNEES;
  }

  return { message, pourcentage };
}

/**
 * Chargement page métier (Oracle / sync) — pastille SOF + % si progression.
 */
export function OracleChargement({
  progression,
  minHeight = 200,
  libelleFallback = SOF_CHARGEMENT_DONNEES,
}: OracleChargementProps) {
  const { message, pourcentage } = messageDepuisProgression(
    progression,
    libelleFallback,
  );

  return (
    <SofChargement
      message={message}
      pourcentage={pourcentage}
      minHeight={minHeight}
    />
  );
}
