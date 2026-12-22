import { useMemo, useState } from "react";
import type { ArbreFlechageVue, NoeudSrot, RegleFlechageSimple } from "@/portails/Sof/types/regles-flechage.interface";
import { cn } from "@/shared/lib/utils";
import { filtrerArbre, ligneParDefaut, nombreRegles, trouverLigne } from "./arbre-srot";
import { TEXTES } from "./libelles";
import { CarteRegle } from "./CarteRegle";
import { BOUTON_PRINCIPAL, CARTE, MONO } from "./styles";

/**
 * Onglet « Par ligne SROT » : l'arbre de la nomenclature à gauche (regroupements en titres,
 * lignes avec leur nombre de règles), la fiche de la ligne choisie à droite.
 */
export function VueParLigne({
  arbre,
  selection,
  onSelection,
  estChef,
  onEnvoyerIci,
  onChangerLigne,
  onRetirer,
}: {
  arbre: ArbreFlechageVue;
  selection: string | null;
  onSelection: (code: string) => void;
  estChef: boolean;
  onEnvoyerIci: (code: string) => void;
  onChangerLigne: (regle: RegleFlechageSimple) => void;
  onRetirer: (regle: RegleFlechageSimple) => void;
}) {
  const [recherche, setRecherche] = useState("");
  const noeuds = useMemo(() => filtrerArbre(arbre.noeuds, recherche), [arbre.noeuds, recherche]);
  const ligne = trouverLigne(arbre.noeuds, selection) ?? ligneParDefaut(arbre.noeuds);

  return (
    <div className="grid items-start gap-4 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">
      <nav aria-label="Nomenclature SROT" className={cn(CARTE, "max-h-[640px] overflow-auto")}>
        <div className="sticky top-0 z-[1] border-b border-[#e2e8f0] bg-white p-2.5">
          <input
            className="min-h-[38px] w-full rounded-md border border-[#cbd5e1] px-2.5 text-[14px] outline-none focus-visible:ring-2 focus-visible:ring-[#e0b93b]"
            placeholder={TEXTES.chercherLigne}
            aria-label="Chercher une ligne SROT"
            value={recherche}
            onChange={(e) => setRecherche(e.target.value)}
          />
        </div>
        <ul className="py-1">
          {noeuds.map((n) => (
            <Noeud key={n.code} noeud={n} selection={ligne?.code ?? null} onSelection={onSelection} />
          ))}
        </ul>
        {arbre.note ? <p className="px-3 pb-3 text-[13px] text-[#64748b]">{arbre.note}</p> : null}
      </nav>

      <div>
        {ligne ? (
          <FicheLigne
            ligne={ligne}
            estChef={estChef}
            // Recettes : leurs seules règles sont celles des correspondants, dans leur référentiel.
            peutEnvoyer={estChef && arbre.sens === "D"}
            onEnvoyerIci={onEnvoyerIci}
            onChangerLigne={onChangerLigne}
            onRetirer={onRetirer}
          />
        ) : null}
      </div>
    </div>
  );
}

function Noeud({
  noeud,
  selection,
  onSelection,
}: {
  noeud: NoeudSrot;
  selection: string | null;
  onSelection: (code: string) => void;
}) {
  const retrait = { paddingLeft: `${10 + (noeud.niveau - 1) * 14}px` };
  if (noeud.groupe) {
    return (
      <li>
        <div className="px-2.5 py-1.5 text-[13px] font-semibold text-[#64748b]" style={retrait}>
          {noeud.libelle}
        </div>
        <ul>
          {noeud.enfants.map((e) => (
            <Noeud key={e.code} noeud={e} selection={selection} onSelection={onSelection} />
          ))}
        </ul>
      </li>
    );
  }
  const n = nombreRegles(noeud);
  const choisie = selection === noeud.code;
  return (
    <li>
      <button
        type="button"
        aria-current={choisie ? "true" : undefined}
        onClick={() => onSelection(noeud.code)}
        className={cn(
          "grid w-full grid-cols-[minmax(0,1fr)_auto] items-center gap-2 border-l-[3px] border-transparent px-2.5 py-1.5 text-left text-[14px] hover:bg-[#f6f8f7]",
          choisie && "border-l-[#e0b93b] bg-[#fde68a]",
          noeud.detail && "text-[13px] text-[#64748b]",
        )}
        style={retrait}
      >
        <span>
          <span className="mr-2 font-semibold text-[#1e6650]" style={{ fontFamily: MONO }}>
            {noeud.provisoire ? "—" : noeud.code}
          </span>
          {noeud.libelle}
        </span>
        {noeud.detail ? null : (
          <span
            className={cn(
              "whitespace-nowrap rounded-full px-2 py-px text-[12px]",
              n > 0 ? "bg-[#e7f3ee] text-[#1e6650]" : "bg-[#f6f8f7] text-[#64748b]",
            )}
          >
            {n > 0 ? TEXTES.regles(n) : TEXTES.autreSource}
          </span>
        )}
      </button>
      {noeud.enfants.length > 0 ? (
        <ul>
          {noeud.enfants.map((e) => (
            <Noeud key={e.code} noeud={e} selection={selection} onSelection={onSelection} />
          ))}
        </ul>
      ) : null}
    </li>
  );
}

function FicheLigne({
  ligne,
  estChef,
  peutEnvoyer,
  onEnvoyerIci,
  onChangerLigne,
  onRetirer,
}: {
  ligne: NoeudSrot;
  estChef: boolean;
  peutEnvoyer: boolean;
  onEnvoyerIci: (code: string) => void;
  onChangerLigne: (regle: RegleFlechageSimple) => void;
  onRetirer: (regle: RegleFlechageSimple) => void;
}) {
  return (
    <section aria-label="Fiche de la ligne" className={cn(CARTE, "p-4")}>
      {ligne.chemin.length > 0 ? (
        <div className="mb-1.5 flex flex-wrap gap-x-1.5 text-[13px] text-[#64748b]">
          {ligne.chemin.map((c, i) => (
            <span key={`${c}-${i}`}>
              {i > 0 ? "› " : ""}
              {c}
            </span>
          ))}
        </div>
      ) : null}
      <div className="mb-3 flex items-center gap-3">
        <span
          className="rounded-[10px] bg-[#2a7f62] px-3 py-0.5 text-[26px] font-semibold text-white"
          style={{ fontFamily: MONO }}
        >
          {ligne.provisoire ? "?" : ligne.code}
        </span>
        <h2 className="text-[21px] font-semibold text-[#0f172a]">{ligne.libelle}</h2>
      </div>

      {ligne.provisoire ? (
        <p className="rounded-[10px] border border-dashed border-[#cbd5e1] p-3.5 text-[14px] text-[#64748b]">
          {TEXTES.provisoire(ligne.code)}
        </p>
      ) : ligne.detail ? (
        <p className="rounded-[10px] border border-dashed border-[#cbd5e1] p-3.5 text-[14px] text-[#64748b]">
          {TEXTES.detail}
        </p>
      ) : (
        <>
          <p className="mb-2.5 text-[14px] font-semibold text-[#0f172a]">{TEXTES.ceQuiArrive}</p>
          {ligne.regles.length > 0 ? (
            <div className="flex flex-col gap-2">
              {ligne.regles.map((r) => (
                <CarteRegle
                  key={`${r.table}-${r.cle}`}
                  regle={r}
                  estChef={estChef}
                  onChangerLigne={onChangerLigne}
                  onRetirer={onRetirer}
                />
              ))}
            </div>
          ) : (
            <p className="rounded-[10px] border border-dashed border-[#cbd5e1] p-3.5 text-[14px] text-[#64748b]">
              {TEXTES.aucuneRegle}
            </p>
          )}
          {peutEnvoyer && ligne.choisissable ? (
            <div className="mt-3">
              <button type="button" className={BOUTON_PRINCIPAL} onClick={() => onEnvoyerIci(ligne.code)}>
                {TEXTES.envoyerIci}
              </button>
            </div>
          ) : null}
        </>
      )}
    </section>
  );
}
