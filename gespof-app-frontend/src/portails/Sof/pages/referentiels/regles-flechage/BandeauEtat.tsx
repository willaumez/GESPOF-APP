import type { EtatFlechage } from "@/portails/Sof/types/regles-flechage.interface";
import { dateFrancaise, TEXTES } from "./libelles";

/** Bandeau d'état : version en vigueur à la fin de la période (page en consultation). */
export function BandeauEtat({ etat }: { etat: EtatFlechage }) {
  return (
    <div role="status" aria-label="État des règles" className="rounded-[10px] bg-[#e7f3ee] px-3.5 py-2.5 text-[14px] text-[#1e6650]">
      {etat.version
        ? TEXTES.enVigueur(dateFrancaise(etat.date), etat.version.numero, dateFrancaise(etat.version.date_effet))
        : TEXTES.aucuneVersion(dateFrancaise(etat.date))}
    </div>
  );
}
