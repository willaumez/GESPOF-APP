import type { ReactNode } from "react";
import type { ReglementAvance } from "@/portails/Sof/api/depenses/traitement-avances";
import type { UniteMontant } from "@/portails/Sof/lib/unite-montant";
import { cn } from "@/shared/lib/utils";
import { ENTETE, LIGNE_SURVOL, MONO, TABLE, TD, TH, dateFr } from "@/portails/Sof/components/traitement-recettes/styles";
import { COULEURS_STATUT, afficher } from "./commun";

/** Résultat d'un règlement : statut, puis ligne SROT ou motif, et l'origine (règle, décision). */
export function ResultatAvance({ ligne }: { ligne: ReglementAvance }) {
  return (
    <span className="inline-flex flex-wrap items-center gap-1.5">
      <span className={cn("rounded-full px-2 py-0.5 text-[11.5px] font-semibold whitespace-nowrap", COULEURS_STATUT[ligne.statut.code])}>{ligne.statut.libelle}</span>
      {ligne.code_srot ? (
        <span className="font-semibold text-[#1e6650]" style={MONO} title={ligne.libelle_srot ?? undefined}>
          {ligne.code_srot}
        </span>
      ) : null}
      {ligne.motif ? <span className="text-[12.5px] text-[#475569]">{ligne.motif}</span> : null}
      {ligne.decision ? <span className="rounded bg-[#eef2f6] px-1.5 py-0.5 text-[11px] text-[#475569]">décision</span> : null}
    </span>
  );
}

/** Règle appliquée : n° de la règle des règlements, ou table / disponibilité / décision. */
function Regle({ ligne }: { ligne: ReglementAvance }) {
  if (ligne.source.code === "REGLEMENTS" && ligne.regle !== null) return <span style={MONO}>Règle {ligne.regle}</span>;
  return <span className="text-[#64748b]">{ligne.source.libelle}</span>;
}

/**
 * Règlements des lots IG 4701-5 et 4706-1, une ligne par règlement : date, poste, n° de règlement,
 * compte, exercice de l'avance, nature, titre, disponibilité, bénéficiaire, montant, résultat et règle.
 * `actions` ajoute une dernière colonne.
 */
export function TableAvances({
  lignes,
  unite,
  actions,
  resultat = true,
}: {
  lignes: ReglementAvance[];
  unite: UniteMontant;
  actions?: (ligne: ReglementAvance) => ReactNode;
  /** Colonnes Résultat et Règle (inutiles dans le détail d'une cellule). */
  resultat?: boolean;
}) {
  return (
    <div className="overflow-x-auto">
      <table className={cn(TABLE, "min-w-[1250px]")}>
        <thead>
          <tr className={ENTETE}>
            <th className={cn(TH, "text-left")}>Date</th>
            <th className={cn(TH, "text-left")}>Poste</th>
            <th className={cn(TH, "text-left")}>N° régl.</th>
            <th className={cn(TH, "text-left")}>Compte</th>
            <th className={cn(TH, "text-left")}>Exercice</th>
            <th className={cn(TH, "text-left")}>Nature</th>
            <th className={cn(TH, "text-left")}>Titre</th>
            <th className={cn(TH, "text-left")}>Disp.</th>
            <th className={cn(TH, "text-left")}>Bénéficiaire</th>
            <th className={cn(TH, "text-right")}>Montant</th>
            {resultat ? <th className={cn(TH, "text-left")}>Résultat</th> : null}
            {resultat ? <th className={cn(TH, "text-left")}>Règle</th> : null}
            {actions ? <th className={cn(TH, "text-left")}>Action</th> : null}
          </tr>
        </thead>
        <tbody>
          {lignes.map((l) => (
            <tr key={l.id} className={LIGNE_SURVOL}>
              <td className={cn(TD, "whitespace-nowrap")}>{dateFr(l.date)}</td>
              <td className={TD} style={MONO}>
                {l.poste ?? "—"}
              </td>
              <td className={TD} style={MONO}>
                {l.numero_reglement ?? "—"}
              </td>
              <td className={cn(TD, "whitespace-nowrap")} style={MONO}>
                {l.compte ?? "—"}
              </td>
              <td className={cn(TD, "whitespace-nowrap")}>{l.exercice.code === "EXERCICE" ? "Exercice" : "Antérieure"}</td>
              <td className={cn(TD, l.nature === null && "text-[#b45309]")} style={MONO}>
                {l.nature ?? "vide"}
              </td>
              <td className={TD} title={l.titre_budgetaire !== l.titre ? `Titre budgétaire ${l.titre_budgetaire}` : undefined}>
                {l.titre}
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
                  <ResultatAvance ligne={l} />
                </td>
              ) : null}
              {resultat ? (
                <td className={cn(TD, "whitespace-nowrap")}>
                  <Regle ligne={l} />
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
