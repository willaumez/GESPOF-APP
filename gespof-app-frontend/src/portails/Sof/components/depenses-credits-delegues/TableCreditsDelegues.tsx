import type { ReactNode } from "react";
import type { ReglementCreditDelegue } from "@/portails/Sof/api/depenses/traitement-credits-delegues";
import type { UniteMontant } from "@/portails/Sof/lib/unite-montant";
import { cn } from "@/shared/lib/utils";
import { ENTETE, LIGNE_SURVOL, MONO, TABLE, TD, TH, dateFr } from "@/portails/Sof/components/traitement-recettes/styles";
import { COULEURS_STATUT, afficher } from "./commun";

/** Résultat d'un règlement : statut, puis ligne SROT (ou proposition) ou motif. */
export function ResultatCreditDelegue({ ligne }: { ligne: ReglementCreditDelegue }) {
  const aConfirmer = ligne.statut.code === "A_CONFIRMER";
  return (
    <span className="inline-flex flex-wrap items-center gap-1.5">
      <span className={cn("rounded-full px-2 py-0.5 text-[11.5px] font-semibold whitespace-nowrap", COULEURS_STATUT[ligne.statut.code])}>{ligne.statut.libelle}</span>
      {ligne.code_srot ? (
        <span className="font-semibold text-[#1e6650]" style={MONO} title={ligne.libelle_srot ?? undefined}>
          {aConfirmer ? `proposition : ${ligne.code_srot}` : ligne.code_srot}
        </span>
      ) : null}
      {ligne.motif ? <span className="text-[12.5px] text-[#475569]">{ligne.motif}</span> : null}
    </span>
  );
}

/** Exercice du règlement, avec son origine quand ce n'est pas le préfixe de l'AD. */
function Exercice({ ligne }: { ligne: ReglementCreditDelegue }) {
  const origine = { EXCEPTION: "exception", DECISION: "décision", NON_CONFORME: "proposé", PREFIXE: null }[ligne.source_exercice];
  return (
    <span className="whitespace-nowrap">
      {ligne.exercice.libelle}
      {origine ? <span className="ml-1.5 rounded bg-[#eef2f6] px-1.5 py-0.5 text-[11px] text-[#475569]">{origine}</span> : null}
    </span>
  );
}

/**
 * Règlements IG 4742, une ligne par règlement : date, poste, n° de règlement, n° d'AD, exercice,
 * nature, titre, disponibilité, bénéficiaire, montant et résultat. `selection` ajoute une première
 * colonne de cases à cocher, `actions` une dernière colonne.
 */
export function TableCreditsDelegues({
  lignes,
  unite,
  actions,
  selection,
  resultat = true,
}: {
  lignes: ReglementCreditDelegue[];
  unite: UniteMontant;
  actions?: (ligne: ReglementCreditDelegue) => ReactNode;
  /** Cases à cocher sur les lignes `selectionnable`. */
  selection?: { choisies: ReadonlySet<number>; selectionnable: (l: ReglementCreditDelegue) => boolean; onBasculer: (id: number) => void };
  /** Colonne Résultat (inutile dans le détail d'une cellule). */
  resultat?: boolean;
}) {
  return (
    <div className="overflow-x-auto">
      <table className={cn(TABLE, "min-w-[1150px]")}>
        <thead>
          <tr className={ENTETE}>
            {selection ? <th className={cn(TH, "w-8")} aria-label="Sélection" /> : null}
            <th className={cn(TH, "text-left")}>Date</th>
            <th className={cn(TH, "text-left")}>Poste</th>
            <th className={cn(TH, "text-left")}>N° régl.</th>
            <th className={cn(TH, "text-left")}>N° d’AD</th>
            <th className={cn(TH, "text-left")}>Exercice</th>
            <th className={cn(TH, "text-left")}>Nature</th>
            <th className={cn(TH, "text-left")}>Titre</th>
            <th className={cn(TH, "text-left")}>Disp.</th>
            <th className={cn(TH, "text-left")}>Bénéficiaire</th>
            <th className={cn(TH, "text-right")}>Montant</th>
            {resultat ? <th className={cn(TH, "text-left")}>Résultat</th> : null}
            {actions ? <th className={cn(TH, "text-left")}>Action</th> : null}
          </tr>
        </thead>
        <tbody>
          {lignes.map((l) => (
            <tr key={l.id} className={LIGNE_SURVOL}>
              {selection ? (
                <td className={TD}>
                  {selection.selectionnable(l) ? (
                    <input
                      type="checkbox"
                      aria-label={`Choisir le règlement ${l.numero_reglement ?? l.id}`}
                      className="accent-[#1e6650]"
                      checked={selection.choisies.has(l.id)}
                      onChange={() => selection.onBasculer(l.id)}
                    />
                  ) : null}
                </td>
              ) : null}
              <td className={cn(TD, "whitespace-nowrap")}>{dateFr(l.date)}</td>
              <td className={TD} style={MONO}>
                {l.poste ?? "—"}
              </td>
              <td className={TD} style={MONO}>
                {l.numero_reglement ?? "—"}
              </td>
              <td className={cn(TD, !l.ad_conforme && "font-semibold text-[#b45309]")} style={MONO} title={l.ad_conforme ? undefined : "N° d’AD non conforme"}>
                {l.numero_ad ?? "—"}
              </td>
              <td className={TD}>
                <Exercice ligne={l} />
              </td>
              <td className={TD} style={MONO} title={l.reference ?? undefined}>
                {l.nature ?? "illisible"}
              </td>
              <td className={TD} title={l.titre.libelle}>
                {l.titre.code === 0 ? "—" : l.titre.code}
              </td>
              <td className={TD} style={MONO}>
                {l.disponibilite ?? "—"}
              </td>
              <td className={TD}>{l.beneficiaire ?? "—"}</td>
              <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                {afficher(l.montant, unite)}
              </td>
              {resultat ? (
                <td className={TD}>
                  <ResultatCreditDelegue ligne={l} />
                </td>
              ) : null}
              {actions ? <td className={TD}>{actions(l)}</td> : null}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
