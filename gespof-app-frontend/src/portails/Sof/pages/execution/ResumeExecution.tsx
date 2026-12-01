import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";

/**
 * Document résumé §2.3 — hors lot actuel (SPEC-EXECUTION-DEPENSES §7).
 */
export default function Page() {
  return (
    <div className="flex flex-col gap-6">
      <SofPageHeader
        title="Résumé de l'exécution"
        description="Document de synthèse (manuel §2.3) : garde, sommaire, équilibre, recettes, titres, missions, RAP."
      />
      <div className="rounded-xl border border-dashed border-[#cbd5e1] bg-white px-6 py-10 text-center">
        <p className="m-0 text-[15px] font-semibold text-[#0f172a]">
          Document résumé — à venir
        </p>
        <p className="mx-auto mt-2 max-w-[520px] text-[13.5px] leading-relaxed text-[#64748b]">
          Ce livrable dépend de l’Équilibre SROT et des analyses de recettes. Il
          sera produit après les trois états d’exécution des dépenses
          (SPEC-EXECUTION-DEPENSES §7).
        </p>
      </div>
    </div>
  );
}
