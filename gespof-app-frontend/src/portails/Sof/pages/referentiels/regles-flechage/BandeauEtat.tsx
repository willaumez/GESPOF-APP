import type { EtatFlechage } from "@/portails/Sof/types/regles-flechage.interface";
import { dateFrancaise, TEXTES } from "./libelles";
import { BOUTON_PETIT, BOUTON_PRINCIPAL } from "./styles";

/**
 * Bandeau d'état : version en vigueur à la fin de la période, ou brouillon en cours (Chef SOF :
 * « Tout annuler », « Vérifier et publier »).
 */
export function BandeauEtat({
  etat,
  estChef,
  onAnnuler,
  onVerifier,
  occupe = false,
}: {
  etat: EtatFlechage;
  estChef: boolean;
  onAnnuler: () => void;
  onVerifier: () => void;
  occupe?: boolean;
}) {
  const brouillon = etat.brouillon;
  if (brouillon && brouillon.modifications > 0) {
    return (
      <div
        role="status"
        aria-label="État des règles"
        className="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-[10px] border border-[#e0b93b] bg-[#fffbea] px-3.5 py-2.5 text-[14px] text-[#0f172a]"
      >
        <span>{estChef ? TEXTES.brouillon(brouillon.modifications) : TEXTES.brouillonAgent}</span>
        {estChef ? (
          <span className="ml-auto flex flex-wrap gap-2">
            <button type="button" className={BOUTON_PETIT} onClick={onAnnuler} disabled={occupe}>
              {TEXTES.toutAnnuler}
            </button>
            <button type="button" className={`${BOUTON_PRINCIPAL} min-h-[32px] px-2.5 text-[12.5px]`} onClick={onVerifier} disabled={occupe}>
              {TEXTES.verifierPublier}
            </button>
          </span>
        ) : null}
      </div>
    );
  }

  return (
    <div
      role="status"
      aria-label="État des règles"
      className="rounded-[10px] bg-[#e7f3ee] px-3.5 py-2.5 text-[14px] text-[#1e6650]"
    >
      {etat.version
        ? TEXTES.enVigueur(dateFrancaise(etat.date), etat.version.numero, dateFrancaise(etat.version.date_effet))
        : TEXTES.aucuneVersion(dateFrancaise(etat.date))}
    </div>
  );
}
