import type { RegleFlechageSimple } from "@/portails/Sof/types/regles-flechage.interface";
import { cn } from "@/shared/lib/utils";
import { estRegleCorrespondant, LienCorrespondants } from "./LienCorrespondants";
import { TEXTES } from "./libelles";
import { BOUTON_PETIT } from "./styles";

/** Une règle en carte : étiquette du type d'opération, phrase, note, actions (Chef SOF). */
export function CarteRegle({
  regle,
  estChef,
  onChangerLigne,
  onRetirer,
}: {
  regle: RegleFlechageSimple;
  estChef: boolean;
  onChangerLigne: (regle: RegleFlechageSimple) => void;
  onRetirer: (regle: RegleFlechageSimple) => void;
}) {
  const nouvelle = regle.etat !== "en_vigueur";
  return (
    <div
      className={cn(
        "grid grid-cols-1 items-start gap-2.5 rounded-[10px] border border-[#e2e8f0] bg-white px-3 py-2.5 sm:grid-cols-[auto_minmax(0,1fr)_auto]",
        nouvelle && "border-[#e0b93b] bg-[#fffbea]",
      )}
    >
      <span className="w-fit whitespace-nowrap rounded-md border border-[#e2e8f0] bg-[#f6f8f7] px-2 py-0.5 text-[12px] font-semibold">
        {regle.court}
      </span>
      <div>
        <p className="text-[15px] text-[#0f172a]">
          {regle.phrase}
          {nouvelle ? (
            <span className="ml-2 rounded-full bg-[#fde68a] px-2 py-px text-[11.5px] font-semibold text-[#5b4a12]">
              {regle.etat === "ajoutee" ? TEXTES.nouvelle : TEXTES.modifiee}
            </span>
          ) : null}
        </p>
        {regle.note ? <p className="mt-0.5 text-[13px] text-[#64748b]">{regle.note}</p> : null}
      </div>
      {estRegleCorrespondant(regle.table) ? (
        <LienCorrespondants>{TEXTES.correspondantsLien}</LienCorrespondants>
      ) : estChef ? (
        <div className="flex flex-wrap gap-1.5">
          <button type="button" className={BOUTON_PETIT} onClick={() => onChangerLigne(regle)}>
            {TEXTES.changerLigne}
          </button>
          {regle.etat === "ajoutee" ? (
            <button type="button" className={BOUTON_PETIT} onClick={() => onRetirer(regle)}>
              {TEXTES.retirer}
            </button>
          ) : null}
        </div>
      ) : null}
    </div>
  );
}
