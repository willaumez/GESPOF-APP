import { cn } from "@/shared/lib/utils";
import type { Cellule } from "@/portails/Sof/lib/export-recettes";

/** Début d'une feuille présenté comme dans Excel : lettres de colonnes, numéros de lignes, en-têtes grisés. */
export function GrilleExcel({ lignes, entetes = 1 }: { lignes: Cellule[][]; entetes?: number }) {
  const colonnes = Array.from({ length: Math.max(...lignes.map((l) => l.length)) }, (_, i) => i);
  const numero =
    "sticky left-0 z-[1] w-9 border border-[#d4d4d4] bg-[#f3f3f3] px-1 py-1 text-center text-[10px] font-normal text-[#757575]";
  return (
    <div className="overflow-x-auto bg-white">
      <table className="w-max min-w-full border-collapse text-left font-[Calibri,Arial,Helvetica,sans-serif] text-[12px]">
        <thead>
          <tr className="bg-[#f3f3f3]">
            <th className={numero} />
            {colonnes.map((c) => (
              <th key={c} className="min-w-[96px] border border-[#d4d4d4] px-2 py-0.5 text-center text-[10px] font-normal text-[#757575]">
                {String.fromCharCode(65 + c)}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {lignes.map((ligne, i) => (
            <tr key={i} className={i < entetes ? "bg-[#f3f3f3] font-semibold" : undefined}>
              <td className={numero}>{i + 1}</td>
              {colonnes.map((c) => {
                const cellule = ligne[c] ?? "";
                return (
                  <td
                    key={c}
                    className={cn(
                      "h-[25px] max-w-[320px] truncate border border-[#d4d4d4] px-2 py-1 whitespace-nowrap text-[#0f172a]",
                      typeof cellule === "number" && "text-right tabular-nums",
                    )}
                  >
                    {typeof cellule === "number" ? cellule.toLocaleString("fr-FR", { maximumFractionDigits: 2 }) : cellule}
                  </td>
                );
              })}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
