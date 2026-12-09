import { useQuery } from "@tanstack/react-query";
import { Link } from "react-router-dom";
import { optionsPhrasesTable } from "@/portails/Sof/api/referentiels/queries";
import { SofChargement } from "@/portails/Sof/components/SofTableChargement";
import { cn } from "@/shared/lib/utils";

const MONO = '"IBM Plex Mono", ui-monospace, monospace';

/**
 * Onglet « En clair » d'une table de fléchage : ses règles en phrases, dans l'ordre
 * d'application, pour la version choisie.
 */
export function OngletEnClair({ code, version }: { code: string; version: number | null }) {
  const phrases = useQuery(optionsPhrasesTable(code, version));

  if (phrases.isPending) return <SofChargement minHeight={160} />;
  if (phrases.error || !phrases.data) {
    return (
      <p className="text-[14px] text-[#b4441f]">
        {phrases.error instanceof Error ? phrases.error.message : "Règles indisponibles."}
      </p>
    );
  }

  const { regles } = phrases.data;
  return (
    <div className="text-[14.5px]">
      <p className="mb-3 text-[14px] text-[#64748b]">
        Les règles s'appliquent dans l'ordre : la première qui correspond à l'opération donne le résultat. Pour les
        lire ligne SROT par ligne SROT, ouvrez{" "}
        <Link to="/sof/referentiels/regles-flechage" className="font-semibold text-[#1e6650] underline">
          Règles de fléchage
        </Link>
        .
      </p>
      <ol className="m-0 list-none p-0" aria-label="Règles en clair">
        {regles.map((r, i) => (
          <li
            key={r.cle}
            className={cn(
              "grid grid-cols-[28px_minmax(0,1fr)_auto] items-baseline gap-2 border-t border-[#e2e8f0] px-1 py-1.5",
              r.exclusion && "bg-[#fbeae3]",
            )}
          >
            <span className="text-[13px] font-semibold text-[#64748b]" style={{ fontFamily: MONO }}>
              {i + 1}
            </span>
            <span>
              {r.phrase}
              {r.note ? <span className="block text-[12.5px] text-[#64748b]">{r.note}</span> : null}
            </span>
            <span className="whitespace-nowrap font-semibold text-[#1e6650]">
              → {r.libelle_code ? <span style={{ fontFamily: MONO }}>{r.code} </span> : null}
              <span className="font-medium text-[#64748b]">{r.libelle_code ?? r.sortie}</span>
            </span>
          </li>
        ))}
      </ol>
    </div>
  );
}
