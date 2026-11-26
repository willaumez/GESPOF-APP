import {
  ExtractionProgress,
  type ProgressionExtraction,
} from "@/portails/Sof/components/recettes-douanieres/ExtractionProgress";

const SOF_VERT = "#2a7f62";

interface OracleChargementProps {
  /** Progression réelle (extraction / sync). Absente = barre indéterminée. */
  progression?: ProgressionExtraction | null;
  minHeight?: number;
  libelleFallback?: string;
}

/**
 * Remplace le Loader « Chargement… » : barre % si progression Oracle,
 * sinon indéterminé (évite le faux 4→90 % puis bascule brusque vers les données).
 */
export function OracleChargement({
  progression,
  minHeight = 200,
  libelleFallback = "Chargement des données…",
}: OracleChargementProps) {
  const pctOracle = progression?.pourcentage;
  const aPctReel = pctOracle != null && pctOracle > 0;

  const affichee: ProgressionExtraction = aPctReel
    ? {
        actuel: Math.min(100, Math.round(pctOracle)),
        total: 100,
        pourcentage: Math.min(100, Math.round(pctOracle)),
        compte:
          progression?.compte && progression.compte !== "lot"
            ? progression.compte
            : "lot",
        libelle: progression?.libelle || libelleFallback,
        message: progression?.message ?? null,
      }
    : {
        // ExtractionProgress : actuel <= 0 + pas de pourcentage → indéterminé
        actuel: 0,
        total: 100,
        compte: "lot",
        libelle: progression?.libelle || libelleFallback,
        message: progression?.message ?? null,
      };

  return (
    <div className="px-4 py-6" style={{ minHeight }}>
      <ExtractionProgress
        progression={affichee}
        accent={SOF_VERT}
        vocabulaire="chargement"
      />
    </div>
  );
}
