import { useMemo } from "react";
import type {
  EtapeFlechageVue,
  TableDecisionVue,
} from "@/portails/Sof/types/regles-flechage.interface";
import { cn } from "@/shared/lib/utils";
import {
  colonnesAffichees,
  formaterCondition,
  formaterDate,
  formaterSortie,
  libelleEtape,
  ligneCorrespond,
} from "./format";

const MONO = '"IBM Plex Mono", ui-monospace, monospace';
const TH =
  "whitespace-nowrap border-b border-[#e2e8f0] bg-[#f8fafc] px-2.5 py-[9px] text-left text-[11px] font-semibold tracking-[0.05em] text-[#64748b] uppercase";
const TD = "border-b border-[#eef2f4] px-2.5 py-1.5 align-middle text-[13px]";

/** Colonnes de sortie qui portent un code SROT (police mono, libellé en infobulle). */
const SORTIES_CODE = new Set(["CODE"]);

const VARIANTE_CLS: Record<string, string> = {
  COMPAT: "bg-[#fef3c7] text-[#92400e]",
  CORRIGEE: "bg-[#dbeafe] text-[#1e40af]",
  TOUTES: "bg-[#f1f5f9] text-[#475569]",
};

/**
 * Une table de décision d'une étape : colonnes générées depuis les métadonnées (Priorité,
 * conditions ENTREE / DERIVEE, sorties, Variante, Motif), cellules lues en clair.
 */
export function TableRegles({
  table,
  etape,
  recherche,
  dateReference,
  libelleCode,
  retenues,
}: {
  table: TableDecisionVue;
  etape?: EtapeFlechageVue;
  recherche: string;
  dateReference: string;
  libelleCode: (code: string) => string | undefined;
  /** Règles retenues par le dernier test (« TABLE|priorité »), surlignées. */
  retenues: Set<string>;
}) {
  const { conditions, sorties } = useMemo(() => colonnesAffichees(table), [table]);
  const lignes = useMemo(
    () => table.lignes.filter((l) => ligneCorrespond(l, recherche, libelleCode)),
    [table.lignes, recherche, libelleCode],
  );

  return (
    <section
      className="overflow-hidden rounded-lg border border-[#e2e8f0] bg-white"
      aria-label={`Table ${table.code}`}
    >
      <div
        className="flex flex-wrap items-baseline justify-between gap-2 border-b border-[#e2e8f0]"
        style={{ padding: "10px 14px" }}
      >
        <div className="flex min-w-0 flex-col gap-0.5">
          <span className="text-[14px] font-semibold text-[#0f172a]" style={{ fontFamily: MONO }}>
            {etape ? libelleEtape(etape) : table.code}
          </span>
          <span className="text-[12.5px] text-[#64748b]">
            {table.libelle}
            {table.source_origine ? ` · ${table.source_origine}` : ""}
          </span>
        </div>
        <span className="text-[12px] text-[#64748b]">
          {table.version_en_vigueur
            ? `Version n° ${table.version_en_vigueur.numero} du ${formaterDate(table.version_en_vigueur.date_effet)}`
            : null}
        </span>
      </div>

      {!table.version_en_vigueur ? (
        <p className="m-0 px-4 py-5 text-center text-[13.5px] text-[#64748b]">
          Aucune version publiée en vigueur au {formaterDate(dateReference)} pour {table.code}.
        </p>
      ) : lignes.length === 0 ? (
        <p className="m-0 px-4 py-5 text-center text-[13.5px] text-[#64748b]">
          Aucune règle ne correspond à « {recherche.trim()} ».
        </p>
      ) : (
        <div className="overflow-x-auto">
          <table className="w-full border-collapse">
            <thead>
              <tr>
                <th className={TH}>Priorité</th>
                {conditions.map((c) => (
                  <th
                    key={c.code}
                    className={TH}
                    title={c.expression ? `${c.code} = ${c.expression}` : (c.libelle ?? undefined)}
                  >
                    {c.code}
                    {c.role === "DERIVEE" ? <span className="ml-1 normal-case">ƒ</span> : null}
                  </th>
                ))}
                {sorties.map((c) => (
                  <th key={c.code} className={cn(TH, "text-[#1e6650]")}>
                    → {c.code}
                  </th>
                ))}
                <th className={TH}>Variante</th>
                <th className={TH}>Motif</th>
              </tr>
            </thead>
            <tbody>
              {lignes.map((l) => {
                const retenue = retenues.has(`${table.code}|${l.priorite}`);
                return (
                  <tr
                    key={l.cle}
                    data-retenue={retenue ? "oui" : undefined}
                    className={cn(
                      retenue ? "bg-[#e3f1ea] shadow-[inset_3px_0_0_#2a7f62]" : "bg-white",
                      !l.actif && "opacity-50",
                    )}
                  >
                    <td className={cn(TD, "tabular-nums text-[#475569]")} style={{ fontFamily: MONO }}>
                      {l.priorite ?? "—"}
                    </td>
                    {conditions.map((c) => {
                      const brut = l.valeurs[c.code];
                      const lu = formaterCondition(brut);
                      return (
                        <td
                          key={c.code}
                          className={cn(TD, lu === "toute valeur" ? "text-[#94a3b8]" : "text-[#0f172a]")}
                          title={brut === undefined || brut === null || brut === "" ? undefined : String(brut)}
                        >
                          {lu}
                        </td>
                      );
                    })}
                    {sorties.map((c) => {
                      const brut = l.valeurs[c.code];
                      const lu = formaterSortie(brut);
                      const estCode = SORTIES_CODE.has(c.code) && lu !== "non retenue" && lu !== "—";
                      return (
                        <td
                          key={c.code}
                          className={cn(TD, lu === "non retenue" ? "text-[#94a3b8] italic" : "text-[#0f172a]")}
                          style={estCode ? { fontFamily: MONO, fontWeight: 600 } : undefined}
                          title={estCode ? libelleCode(lu) : undefined}
                        >
                          {lu}
                        </td>
                      );
                    })}
                    <td className={TD}>
                      <span
                        className={cn(
                          "rounded px-1.5 py-0.5 text-[10px] font-semibold tracking-wide",
                          VARIANTE_CLS[l.variante] ?? VARIANTE_CLS.TOUTES,
                        )}
                      >
                        {l.variante}
                      </span>
                    </td>
                    <td className={cn(TD, "min-w-[180px] text-[12.5px] text-[#475569]")}>
                      {l.motif ?? ""}
                      {!l.actif ? " (inactive)" : ""}
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      )}
    </section>
  );
}
