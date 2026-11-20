import { useCallback, useEffect, useMemo, useState } from "react";
import { Loader2, Plus, Search } from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SERVICE_OPERATIONS_ENDPOINTS } from "@/portails/Sof/api/endpoints";
import { requeteApi } from "@/shared/lib/api";
import { useAuth } from "@/shared/hooks/use-auth";
import { cn } from "@/shared/lib/utils";

type Famille =
  | "DOUANE"
  | "PETROLE"
  | "TVA"
  | "AVANCES"
  | "CREDITS_DELEGUES"
  | "RECETTES_FISCALES"
  | "MOUVEMENTS_FONDS"
  | "FICHES_COMPTES"
  | "DEVERSEMENTS"
  | "CODES_BEAC";

type CompteExtraction = {
  id: number;
  famille: string;
  famille_libelle?: string;
  compte: string;
  nature: string | null;
  libelle: string;
  type: string | null;
  code_srot: string | null;
  bancaire_seulement: boolean;
  regroupement: string | null;
  actif: boolean;
  ordre: number;
  nb_lots?: number;
};

type CodeBeac = { code: string; type: string; libelle: string | null };

const ONGLET: Array<{ id: Famille; label: string }> = [
  { id: "DOUANE", label: "Douanes" },
  { id: "PETROLE", label: "Pétrole" },
  { id: "TVA", label: "TVA" },
  { id: "AVANCES", label: "Avances" },
  { id: "CREDITS_DELEGUES", label: "Crédits délégués" },
  { id: "RECETTES_FISCALES", label: "Recettes fiscales" },
  { id: "MOUVEMENTS_FONDS", label: "Mouvements de fonds" },
  { id: "FICHES_COMPTES", label: "Fiches de comptes" },
  { id: "DEVERSEMENTS", label: "Déversements" },
  { id: "CODES_BEAC", label: "Codes BEAC" },
];

export default function ComptesExtraction() {
  const { hasRole } = useAuth();
  const estChef = hasRole("CHEF_SOF");
  const [onglet, setOnglet] = useState<Famille>("DOUANE");
  const [q, setQ] = useState("");
  const [actifsSeulement, setActifsSeulement] = useState(true);
  const [comptes, setComptes] = useState<CompteExtraction[]>([]);
  const [codesBeac, setCodesBeac] = useState<CodeBeac[]>([]);
  const [chargement, setChargement] = useState(false);

  const charger = useCallback(async () => {
    setChargement(true);
    try {
      if (onglet === "CODES_BEAC") {
        const data = await requeteApi<{ codes: CodeBeac[] }>(
          SERVICE_OPERATIONS_ENDPOINTS.CODES_BEAC,
        );
        setCodesBeac(data.codes ?? []);
      } else {
        const params = new URLSearchParams({
          famille: onglet,
          actifs: actifsSeulement ? "oui" : "tous",
        });
        if (q.trim()) params.set("q", q.trim());
        const data = await requeteApi<{ comptes: CompteExtraction[] }>(
          `${SERVICE_OPERATIONS_ENDPOINTS.COMPTES_EXTRACTION}?${params}`,
        );
        setComptes(data.comptes ?? []);
      }
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Chargement impossible.");
    } finally {
      setChargement(false);
    }
  }, [onglet, actifsSeulement, q]);

  useEffect(() => {
    void charger();
  }, [charger]);

  const titre = useMemo(
    () => ONGLET.find((o) => o.id === onglet)?.label ?? "Comptes",
    [onglet],
  );

  return (
    <div className="flex flex-col gap-6">
      <SofPageHeader
        title="Comptes d'extraction"
        description="Référentiel unique lu par les extractions Oracle et les imports Excel (Douanes, Pétrole, TVA…)."
        remplace="Comptes douanes et pétrole"
      />

      <div className="flex flex-wrap gap-1.5 border-b border-[#e2e8f0] pb-2">
        {ONGLET.map((o) => (
          <button
            key={o.id}
            type="button"
            onClick={() => setOnglet(o.id)}
            className={cn(
              "rounded-[8px] px-3 py-1.5 text-[12.5px] font-semibold",
              onglet === o.id
                ? "bg-[#1e6650] text-white"
                : "bg-[#f8fafc] text-[#334155] hover:bg-[#f1f5f9]",
            )}
          >
            {o.label}
          </button>
        ))}
      </div>

      <div className="flex flex-wrap items-center gap-3">
        {onglet !== "CODES_BEAC" ? (
          <>
            <div className="relative min-w-[220px] flex-1">
              <Search className="pointer-events-none absolute left-2.5 top-1/2 size-4 -translate-y-1/2 text-[#94a3b8]" />
              <input
                value={q}
                onChange={(e) => setQ(e.target.value)}
                placeholder="Rechercher compte ou libellé…"
                className="h-10 w-full rounded-[10px] border border-[#e2e8f0] bg-white pl-9 pr-3 text-sm"
              />
            </div>
            <label className="flex items-center gap-2 text-[13px] text-[#334155]">
              <input
                type="checkbox"
                checked={actifsSeulement}
                onChange={(e) => setActifsSeulement(e.target.checked)}
              />
              Actifs seulement
            </label>
          </>
        ) : null}
        {estChef ? (
          <button
            type="button"
            className="inline-flex h-10 items-center gap-1.5 rounded-[10px] bg-[#1e6650] px-3.5 text-sm font-semibold text-white"
            onClick={() =>
              toast.message("Ajout : utilisez l’API POST comptes-extraction (formulaire complet à venir).")
            }
          >
            <Plus className="size-4" />
            Ajouter
          </button>
        ) : null}
      </div>

      <div className="overflow-hidden rounded-[12px] border border-[#e2e8f0] bg-white">
        {chargement ? (
          <div className="flex items-center justify-center gap-2 py-16 text-[#64748b]">
            <Loader2 className="size-5 animate-spin" />
            Chargement…
          </div>
        ) : onglet === "CODES_BEAC" ? (
          <table className="w-full text-left text-[13px]">
            <thead className="border-b border-[#e2e8f0] text-[11px] uppercase text-[#64748b]">
              <tr>
                <th className="px-3 py-2.5">Code</th>
                <th className="px-3 py-2.5">Type</th>
                <th className="px-3 py-2.5">Libellé</th>
              </tr>
            </thead>
            <tbody>
              {codesBeac.map((c) => (
                <tr key={c.code} className="border-b border-[#f1f5f9]">
                  <td className="px-3 py-2 font-mono text-[12px]">{c.code}</td>
                  <td className="px-3 py-2">{c.type}</td>
                  <td className="px-3 py-2 text-[#64748b]">{c.libelle ?? "—"}</td>
                </tr>
              ))}
              {codesBeac.length === 0 ? (
                <tr>
                  <td colSpan={3} className="px-3 py-8 text-center text-[#94a3b8]">
                    Aucun code BEAC (migration / seed à jouer).
                  </td>
                </tr>
              ) : null}
            </tbody>
          </table>
        ) : (
          <table className="w-full min-w-[880px] text-left text-[13px]">
            <thead className="border-b border-[#e2e8f0] text-[11px] uppercase text-[#64748b]">
              <tr>
                <th className="px-3 py-2.5">Compte</th>
                <th className="px-3 py-2.5">Nature</th>
                <th className="px-3 py-2.5">Libellé</th>
                <th className="px-3 py-2.5">Type</th>
                <th className="px-3 py-2.5">Code SROT</th>
                <th className="px-3 py-2.5">Actif</th>
                <th className="px-3 py-2.5 text-right">Lots</th>
              </tr>
            </thead>
            <tbody>
              {comptes.map((c) => (
                <tr key={c.id} className="border-b border-[#f1f5f9]">
                  <td className="px-3 py-2 font-mono text-[12px]">{c.compte}</td>
                  <td className="px-3 py-2 font-mono text-[12px]">{c.nature ?? "—"}</td>
                  <td className="px-3 py-2">{c.libelle}</td>
                  <td className="px-3 py-2 text-[#64748b]">{c.type ?? "—"}</td>
                  <td className="px-3 py-2 font-mono text-[12px]">{c.code_srot ?? "—"}</td>
                  <td className="px-3 py-2">{c.actif ? "Oui" : "Non"}</td>
                  <td className="px-3 py-2 text-right font-mono text-[12px]">
                    {c.nb_lots ?? 0}
                  </td>
                </tr>
              ))}
              {comptes.length === 0 ? (
                <tr>
                  <td colSpan={7} className="px-3 py-8 text-center text-[#94a3b8]">
                    Aucun compte « {titre} » — jouez la migration / seed.
                  </td>
                </tr>
              ) : null}
            </tbody>
          </table>
        )}
      </div>
    </div>
  );
}
