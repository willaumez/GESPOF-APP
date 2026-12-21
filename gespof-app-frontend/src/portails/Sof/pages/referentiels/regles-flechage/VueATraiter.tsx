import type { SaisieRegleFlechage } from "@/portails/Sof/types/regles-flechage.interface";
import { GespofLoader } from "@/shared/components/GespofLoader";
import { cn } from "@/shared/lib/utils";
import { saisieDepuisGroupe, type GroupeATraiter } from "./a-traiter";
import { estRegleCorrespondant, LienCorrespondants } from "./LienCorrespondants";
import { montantFcfa, TEXTES, TYPE_PAR_DOMAINE } from "./libelles";
import { BOUTON_PRINCIPAL, CARTE, MONO } from "./styles";

/**
 * Onglet « À traiter » : opérations de la période que les règles ne rangent nulle part,
 * groupées par type d'opération et par valeur ; « Choisir une ligne SROT » ouvre l'éditeur
 * déjà rempli.
 */
export function VueATraiter({
  groupes,
  chargement,
  erreur,
  estChef,
  onChoisir,
}: {
  groupes: GroupeATraiter[];
  chargement: boolean;
  erreur: string | null;
  estChef: boolean;
  onChoisir: (saisie: Partial<SaisieRegleFlechage>) => void;
}) {
  if (chargement) {
    return <GespofLoader taille="sm" message={TEXTES.aTraiterRecherche} />;
  }
  if (erreur) {
    return <p className="text-[14px] text-[#b4441f]">{erreur}</p>;
  }

  return (
    <div>
      <p className="mb-3 text-[14px] text-[#64748b]">{TEXTES.aTraiterIntro}</p>
      {groupes.length === 0 ? (
        <p className="rounded-[10px] border border-dashed border-[#cbd5e1] p-3.5 text-[14px] text-[#64748b]">
          {TEXTES.aTraiterVide}
        </p>
      ) : (
        <ul className="flex flex-col gap-2">
          {groupes.map((g) => {
            const saisie = saisieDepuisGroupe(g);
            return (
              <li
                key={`${g.domaine}-${g.libelle}-${g.regle ?? ""}`}
                className={cn(CARTE, "grid grid-cols-1 items-center gap-3 p-3 sm:grid-cols-[minmax(0,1fr)_auto_auto]")}
              >
                <div>
                  <strong>
                    {g.type_libelle} · {g.libelle}
                  </strong>
                  <div className="text-[14px] text-[#64748b]">
                    {g.nombre} opération{g.nombre > 1 ? "s" : ""}
                  </div>
                </div>
                <span className="whitespace-nowrap" style={{ fontFamily: MONO }}>
                  {montantFcfa(g.montant)}
                </span>
                {estChef && saisie ? (
                  <button type="button" className={cn(BOUTON_PRINCIPAL, "min-h-[34px] text-[13px]")} onClick={() => onChoisir(saisie)}>
                    {TEXTES.choisirLigne}
                  </button>
                ) : estChef && estRegleCorrespondant(TYPE_PAR_DOMAINE[g.domaine]) ? (
                  <LienCorrespondants onglet="categories">{TEXTES.correspondantsLien}</LienCorrespondants>
                ) : (
                  <span />
                )}
              </li>
            );
          })}
        </ul>
      )}
    </div>
  );
}
