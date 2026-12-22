import type { ReactNode } from "react";
import { FileUp } from "lucide-react";
import { BandeauRechargerDonnees } from "@/portails/Sof/components/BandeauRechargerDonnees";
import { getPortalMenu } from "@/shared/config/menu";

const theme = getPortalMenu("sof").theme;

/**
 * En-tête de page SOF — maquette GESPOF SOF v2
 * (fil mono · titre Serif · description · actions).
 * « Importer un fichier » est aligné sur la même ligne que les autres actions.
 */
export function SofPageHeader({
  eyebrow,
  title,
  description,
  remplace,
  actions,
  onImporter,
  importDisabled = false,
  onRecharger,
  rechargementEnCours = false,
  rechargementDisabled = false,
  synchroEnCours = false,
  extraitLe = null,
  messageSync = null,
  onglets,
}: {
  /** Fil mono ou lien de retour (optionnel — absent sur certaines pages SOF v2). */
  eyebrow?: ReactNode;
  title: string;
  description?: ReactNode;
  /** Pastille « Remplace » (maquette SOF v2). */
  remplace?: string;
  actions?: ReactNode;
  /** Bouton import — même ligne que Recalculer / Persister / Qualifier… */
  onImporter?: () => void;
  importDisabled?: boolean;
  /** Sync Oracle forcée (pages alimentées IG/GC). */
  onRecharger?: () => void;
  rechargementEnCours?: boolean;
  /** Ex. référentiel comptes vide — Actualiser désactivé. */
  rechargementDisabled?: boolean;
  synchroEnCours?: boolean;
  extraitLe?: string | null;
  messageSync?: string | null;
  /** Barre d'onglets affichée sous le titre (pages à plusieurs listes). */
  onglets?: ReactNode;
}) {
  const hasActions =
    Boolean(actions) || Boolean(onImporter) || Boolean(onRecharger);

  const blocActions = hasActions ? (
    <div className="flex shrink-0 flex-wrap items-center gap-2">
      {onRecharger ? (
        <BandeauRechargerDonnees
          compact
          onRecharger={onRecharger}
          disabled={rechargementDisabled}
          enCours={rechargementEnCours}
          synchroEnCours={synchroEnCours}
          extraitLe={extraitLe}
          message={messageSync}
        />
      ) : null}
      {actions}
      {onImporter ? (
        <button
          type="button"
          onClick={onImporter}
          disabled={importDisabled}
          className="inline-flex h-[38px] items-center gap-2 rounded-md border border-[#cbd5e1] bg-white px-3.5 text-[13.5px] font-semibold text-[#0f172a] hover:brightness-95 disabled:opacity-50"
        >
          <FileUp size={16} />
          Importer un fichier
        </button>
      ) : null}
    </div>
  ) : null;

  return (
    <div className="flex flex-col" style={{ gap: 10 }}>
      {eyebrow ? (
        <div
          className="text-xs"
          style={{
            fontFamily: '"IBM Plex Mono", ui-monospace, monospace',
            color: theme.textColor,
          }}
        >
          {eyebrow}
        </div>
      ) : null}
      <h1
        className="m-0 text-[28px] font-semibold tracking-[-0.01em] text-[#0f172a]"
        style={{
          fontFamily: '"IBM Plex Serif", "IBM Plex Sans", serif',
          lineHeight: 1.2,
        }}
      >
        {title}
      </h1>
      {description || blocActions ? (
        <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
          {description ? (
            <div className="min-w-0 max-w-[820px] text-[14.5px] leading-[1.55] text-[#475569] text-pretty">
              {description}
            </div>
          ) : (
            <span />
          )}
          {blocActions}
        </div>
      ) : null}
      {onglets ? <div className="pt-1">{onglets}</div> : null}
      {remplace ? (
        <div className="flex flex-wrap items-center gap-2 text-[12.5px] text-[#64748b]">
          <span className="text-[10.5px] font-semibold tracking-[0.08em] uppercase">
            Remplace
          </span>
          <span
            className="rounded border border-dashed border-[#cbd5e1] bg-white px-2 py-0.5 text-[#334155]"
            style={{
              fontFamily: '"IBM Plex Mono", ui-monospace, monospace',
            }}
          >
            {remplace}
          </span>
        </div>
      ) : null}
    </div>
  );
}
