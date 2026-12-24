import type { ReactNode } from "react";
import type { LigneReglement } from "@/portails/Sof/api/depenses/traitement-reglements";
import type { UniteMontant } from "@/portails/Sof/lib/unite-montant";
import { cn } from "@/shared/lib/utils";
import { ENTETE, LIGNE_SURVOL, MONO, TABLE, TD, TH, dateFr } from "@/portails/Sof/components/traitement-recettes/styles";
import { COULEURS_STATUT, afficher } from "./commun";

/** Résultat d'un règlement : statut, puis ligne SROT ou motif. */
export function ResultatReglement({ ligne }: { ligne: LigneReglement }) {
  return (
    <span className="inline-flex flex-wrap items-center gap-1.5">
      <span className={cn("rounded-full px-2 py-0.5 text-[11.5px] font-semibold whitespace-nowrap", COULEURS_STATUT[ligne.statut.code])}>{ligne.statut.libelle}</span>
      {ligne.code_srot ? (
        <span className="font-semibold text-[#1e6650]" style={MONO} title={ligne.libelle_srot ?? undefined}>
          {ligne.code_srot}
        </span>
      ) : null}
      {ligne.motif ? <span className="text-[12.5px] text-[#475569]">{ligne.motif}</span> : null}
      {ligne.statut.code === "A_CLASSER" && ligne.raison ? <span className="text-[12px] text-[#92400e]">{ligne.raison}</span> : null}
    </span>
  );
}

/**
 * Règlements, une ligne par règlement : date, ordonnance, n°, exercice, titre, nature, mode,
 * bénéficiaire, montant, résultat et règle appliquée. `actions` ajoute une dernière colonne.
 */
export function TableReglements({
  lignes,
  unite,
  actions,
  resultat = true,
}: {
  lignes: LigneReglement[];
  unite: UniteMontant;
  actions?: (ligne: LigneReglement) => ReactNode;
  /** Colonnes Résultat et Règle (inutiles dans le détail d'une cellule). */
  resultat?: boolean;
}) {
  return (
    <div className="overflow-x-auto">
      <table className={cn(TABLE, "min-w-[1100px]")}>
        <thead>
          <tr className={ENTETE}>
            <th className={cn(TH, "text-left")}>Date</th>
            <th className={cn(TH, "text-left")}>Ordonnance</th>
            <th className={cn(TH, "text-left")}>N° régl.</th>
            <th className={cn(TH, "text-left")}>Exercice</th>
            <th className={cn(TH, "text-left")}>Titre</th>
            <th className={cn(TH, "text-left")}>Nature</th>
            <th className={cn(TH, "text-left")}>Mode</th>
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
                {l.ordonnance ?? "—"}
              </td>
              <td className={TD} style={MONO}>
                {l.numero_reglement ?? "—"}
              </td>
              <td className={TD}>{l.exercice.code === "ANT" ? "Ant." : "Cour."}</td>
              <td className={TD}>{l.titre ?? "—"}</td>
              <td className={TD} title={l.libelle_nature ?? undefined}>
                <span style={MONO}>{l.nature ?? "—"}</span>
                {l.libelle_nature ? <span className="ml-1.5 text-[12px] text-[#64748b]">{l.libelle_nature}</span> : null}
              </td>
              <td className={TD} style={MONO}>
                {l.mode ?? "—"}
              </td>
              <td className={TD}>{l.beneficiaire ?? "—"}</td>
              <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                {afficher(l.montant, unite)}
              </td>
              {resultat ? (
                <td className={TD}>
                  <ResultatReglement ligne={l} />
                </td>
              ) : null}
              {resultat ? <td className={cn(TD, "whitespace-nowrap text-[12.5px] text-[#475569]")}>{l.decision ? "Décision" : (l.regle_ordre ?? "—")}</td> : null}
              {actions ? <td className={TD}>{actions(l)}</td> : null}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
