import { useMemo, useState } from "react";
import { Lock, Trash2 } from "lucide-react";
import {
  champCls,
  MONO,
  tdCls,
  thCls,
} from "@/portails/Sof/components/SofCards";
import {
  AIDE_SYNTAXE_CONDITION,
  formaterValeurAffichage,
  normaliserValeurEnvoi,
  validerSyntaxeCellule,
} from "@/portails/Sof/lib/referentiel-parametrable";
import type {
  NatureReferentielParam,
  ReferentielColonneParam,
  ReferentielLigneParam,
  VarianteRegleParam,
} from "@/portails/Sof/types/referentiel-parametrable.interface";
import { cn } from "@/shared/lib/utils";

export type GrilleReferentielProps = {
  nature: NatureReferentielParam;
  colonnes: ReferentielColonneParam[];
  lignes: ReferentielLigneParam[];
  lectureSeule: boolean;
  onModifierCellule?: (
    cle: string,
    colCode: string,
    valeur: string,
  ) => Promise<void> | void;
  onModifierMeta?: (
    cle: string,
    patch: { priorite?: number; variante?: VarianteRegleParam },
  ) => Promise<void> | void;
  onSupprimerLigne?: (cle: string) => Promise<void> | void;
};

function BadgeVariante({ variante }: { variante: VarianteRegleParam }) {
  const cls =
    variante === "COMPAT"
      ? "bg-[#fef3c7] text-[#92400e]"
      : variante === "CORRIGEE"
        ? "bg-[#dbeafe] text-[#1e40af]"
        : "bg-[#f1f5f9] text-[#475569]";
  return (
    <span
      className={cn(
        "rounded px-1.5 py-0.5 text-[10px] font-semibold tracking-wide",
        cls,
      )}
    >
      {variante}
    </span>
  );
}

function CelluleChamp({
  colonne,
  valeur,
  lectureSeule,
  tableDecision,
  onCommit,
}: {
  colonne: ReferentielColonneParam;
  valeur: unknown;
  lectureSeule: boolean;
  tableDecision: boolean;
  onCommit: (v: string) => void;
}) {
  const [draft, setDraft] = useState(
    valeur === null || valeur === undefined ? "" : String(valeur),
  );
  const [err, setErr] = useState<string | null>(null);

  const affiche = formaterValeurAffichage(valeur, colonne.type);

  if (lectureSeule) {
    return (
      <span
        className={cn(
          colonne.type === "montant" || colonne.type === "decimal"
            ? "block text-right"
            : "",
        )}
        style={
          colonne.type === "montant" || colonne.type === "entier"
            ? { fontFamily: MONO }
            : undefined
        }
        title={tableDecision ? AIDE_SYNTAXE_CONDITION : undefined}
      >
        {affiche || "—"}
      </span>
    );
  }

  if (colonne.type === "booleen") {
    return (
      <select
        className={champCls}
        value={
          ["1", "true", "vrai", "oui"].includes(String(valeur).toLowerCase())
            ? "vrai"
            : ["0", "false", "faux", "non"].includes(String(valeur).toLowerCase())
              ? "faux"
              : ""
        }
        onChange={(e) => onCommit(e.target.value)}
      >
        <option value="">—</option>
        <option value="vrai">vrai</option>
        <option value="faux">faux</option>
      </select>
    );
  }

  if (colonne.type === "liste" && colonne.valeurs_autorisees?.length) {
    return (
      <select
        className={champCls}
        value={String(valeur ?? "")}
        onChange={(e) => onCommit(e.target.value)}
      >
        <option value="">—</option>
        {colonne.valeurs_autorisees.map((v) => (
          <option key={v} value={v}>
            {v}
          </option>
        ))}
      </select>
    );
  }

  return (
    <div className="min-w-[100px]">
      <input
        className={cn(champCls, "w-full", err ? "border-red-400" : "")}
        value={draft}
        title={tableDecision ? AIDE_SYNTAXE_CONDITION : undefined}
        onChange={(e) => {
          setDraft(e.target.value);
          if (tableDecision && (colonne.role === "ENTREE" || colonne.role === "SORTIE")) {
            setErr(validerSyntaxeCellule(e.target.value, colonne.role));
          } else {
            setErr(null);
          }
        }}
        onBlur={() => {
          if (tableDecision && (colonne.role === "ENTREE" || colonne.role === "SORTIE")) {
            const e = validerSyntaxeCellule(draft, colonne.role);
            setErr(e);
            if (e) return;
          }
          const normalise = normaliserValeurEnvoi(draft, colonne.type);
          if (normalise !== String(valeur ?? "")) onCommit(normalise);
        }}
      />
      {err ? (
        <div className="mt-0.5 text-[10px] text-red-600">{err}</div>
      ) : null}
    </div>
  );
}

/**
 * Grille générique LISTE / MODELE_GRILLE / TABLE_DECISION.
 * Colonnes et éditeurs pilotés uniquement par la définition API.
 */
export function GrilleReferentiel({
  nature,
  colonnes,
  lignes,
  lectureSeule,
  onModifierCellule,
  onModifierMeta,
  onSupprimerLigne,
}: GrilleReferentielProps) {
  const [filtre, setFiltre] = useState("");
  const tableDecision = nature === "TABLE_DECISION";
  const peutSupprimer = !lectureSeule && Boolean(onSupprimerLigne);

  const visibles = useMemo(() => {
    const q = filtre.trim().toLowerCase();
    if (!q) return lignes;
    return lignes.filter((l) => {
      const blob = JSON.stringify(l.valeurs).toLowerCase();
      return (
        l.cle.toLowerCase().includes(q) ||
        blob.includes(q) ||
        (l.libelle ?? "").toLowerCase().includes(q)
      );
    });
  }, [lignes, filtre]);

  const triees = useMemo(() => {
    if (!tableDecision) return visibles;
    return [...visibles].sort(
      (a, b) => (a.priorite ?? 0) - (b.priorite ?? 0) || a.cle.localeCompare(b.cle),
    );
  }, [visibles, tableDecision]);

  return (
    <div className="flex flex-col gap-3">
      <div className="flex flex-wrap items-center gap-3">
        <input
          className={`${champCls} min-w-[220px] flex-1`}
          placeholder="Filtrer / rechercher…"
          value={filtre}
          onChange={(e) => setFiltre(e.target.value)}
        />
        {tableDecision ? (
          <p className="text-[11px] text-[#64748b]">{AIDE_SYNTAXE_CONDITION}</p>
        ) : null}
        {lectureSeule ? (
          <span className="inline-flex items-center gap-1 text-[12px] text-[#64748b]">
            <Lock className="h-3.5 w-3.5" /> Lecture seule
          </span>
        ) : null}
      </div>

      <div className="overflow-x-auto rounded-md border border-[#e2e8f0]">
        <table className="w-full border-collapse text-left">
          <thead className="bg-[#f8fafc]">
            <tr>
              {tableDecision ? (
                <>
                  <th className={thCls}>Priorité</th>
                  <th className={thCls}>Variante</th>
                </>
              ) : (
                <th className={thCls}>Clé</th>
              )}
              {colonnes.map((c) => (
                <th key={c.code} className={thCls} title={c.code}>
                  {c.libelle}
                  {c.systeme ? (
                    <Lock className="ml-1 inline h-3 w-3 opacity-50" />
                  ) : null}
                </th>
              ))}
              {peutSupprimer ? <th className={thCls} /> : null}
            </tr>
          </thead>
          <tbody>
            {triees.map((ligne) => (
              <tr
                key={ligne.cle}
                className="border-t border-[#f1f5f9] hover:bg-[#fafafa]"
              >
                {tableDecision ? (
                  <>
                    <td className={tdCls}>
                      {lectureSeule ? (
                        <span style={{ fontFamily: MONO }}>
                          {ligne.priorite ?? "—"}
                        </span>
                      ) : (
                        <input
                          className={`${champCls} w-16`}
                          type="number"
                          value={ligne.priorite ?? 0}
                          onChange={(e) =>
                            onModifierMeta?.(ligne.cle, {
                              priorite: Number(e.target.value),
                            })
                          }
                        />
                      )}
                    </td>
                    <td className={tdCls}>
                      {lectureSeule ? (
                        <BadgeVariante variante={ligne.variante} />
                      ) : (
                        <select
                          className={champCls}
                          value={ligne.variante}
                          onChange={(e) =>
                            onModifierMeta?.(ligne.cle, {
                              variante: e.target.value as VarianteRegleParam,
                            })
                          }
                        >
                          <option value="TOUTES">TOUTES</option>
                          <option value="COMPAT">COMPAT</option>
                          <option value="CORRIGEE">CORRIGEE</option>
                        </select>
                      )}
                    </td>
                  </>
                ) : (
                  <td className={tdCls} style={{ fontFamily: MONO }}>
                    {ligne.cle}
                  </td>
                )}
                {colonnes.map((c) => (
                  <td key={`${ligne.cle}-${c.code}`} className={tdCls}>
                    <CelluleChamp
                      colonne={c}
                      valeur={ligne.valeurs[c.code]}
                      lectureSeule={lectureSeule}
                      tableDecision={tableDecision}
                      onCommit={(v) =>
                        onModifierCellule?.(ligne.cle, c.code, v)
                      }
                    />
                  </td>
                ))}
                {peutSupprimer ? (
                  <td className={tdCls}>
                    <button
                      type="button"
                      className="inline-flex items-center gap-1 rounded px-2 py-1 text-[12px] font-semibold text-[#b91c1c] hover:bg-[#fef2f2]"
                      title="Supprimer la ligne"
                      onClick={() => {
                        if (
                          window.confirm(
                            `Supprimer la ligne « ${ligne.cle} » ? Cette action est irréversible sur le brouillon.`,
                          )
                        ) {
                          void onSupprimerLigne?.(ligne.cle);
                        }
                      }}
                    >
                      <Trash2 className="h-3.5 w-3.5" /> Supprimer
                    </button>
                  </td>
                ) : null}
              </tr>
            ))}
            {triees.length === 0 ? (
              <tr>
                <td
                  colSpan={
                    colonnes.length +
                    (tableDecision ? 2 : 1) +
                    (peutSupprimer ? 1 : 0)
                  }
                  className="px-2.5 py-8 text-center text-[13px] text-[#64748b]"
                >
                  Aucune ligne.
                </td>
              </tr>
            ) : null}
          </tbody>
        </table>
      </div>
    </div>
  );
}
