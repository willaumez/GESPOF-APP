import { AlertTriangle } from "lucide-react";
import type { ExecutionCorrespondants } from "@/portails/Sof/api/recettes/traitement-correspondants";

/** Montants lus dans Oracle : la DSI n'a pas encore confirmé la façon de les lire. */
export function AvisSource({ execution }: { execution: ExecutionCorrespondants | null | undefined }) {
  if (execution?.source !== "ORACLE") return null;
  return (
    <p className="m-0 flex items-start gap-2 rounded-lg border border-[#fde68a] bg-[#fffbeb] px-4 py-2.5 text-[12.5px] text-[#92400e]">
      <AlertTriangle size={15} className="mt-0.5 flex-none" />
      <span>
        <span className="font-semibold">Montants non encore confirmés par la DSI.</span> Ils viennent d’Oracle et restent à comparer avec un fichier DSI.
      </span>
    </p>
  );
}
