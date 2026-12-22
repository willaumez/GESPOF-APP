import { useRef, useState } from "react";
import { useMutation, useQueryClient } from "@tanstack/react-query";
import { FileSpreadsheet, Loader2 } from "lucide-react";
import { toast } from "sonner";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/shared/components/ui/dialog";
import { cn } from "@/shared/lib/utils";
import { ZoneDepotFichier, type ZoneDepotFichierHandle } from "@/portails/Sof/components/ZoneDepotFichier";
import { GrilleExcel } from "@/portails/Sof/components/export/GrilleExcel";
import { BOUTON, BOUTON_VERT, DIALOG_CLASSEUR, messageErreur } from "@/portails/Sof/components/traitement-recettes/styles";
import { importerExcelCorrespondants } from "@/portails/Sof/api/recettes/correspondants";
import { clesCorrespondants, type SensCompte } from "@/portails/Sof/api/recettes/traitement-correspondants";
import { SENS } from "./commun";

const VIDE = Array<null>(15).fill(null);
/** Début du fichier attendu : montants en millions de FCFA. */
const MODELE = [
  ["CATÉGORIE", "C_IT", "LIBELLÉ", ...Array.from({ length: 12 }, (_, i) => `M${String(i + 1).padStart(2, "0")}`)],
  ["Collectivités Locales", "4663-101", "COMMUNE", 12.5, 8.2, ...Array<null>(10).fill(null)],
  VIDE,
  VIDE,
  VIDE,
];

/** Dépôt d'un fichier DSI, sans quitter le contrôle : format attendu, puis choix du fichier. */
export function DialogImportDsi({ periodeId, mois, onFermer }: { periodeId: number; mois: string; onFermer: () => void }) {
  const queryClient = useQueryClient();
  const depotRef = useRef<ZoneDepotFichierHandle>(null);
  const [sens, setSens] = useState<SensCompte>("RECETTE");
  const importer = useMutation({
    mutationFn: (fichier: File) => importerExcelCorrespondants({ fichier, periode_id: periodeId, sens }),
    onSuccess: async (etat) => {
      const imports = Object.entries(etat.imports ?? {});
      const lignes = imports.reduce((n, [, i]) => n + i.nb_lignes, 0);
      const feuilles = SENS.filter((s) => imports.some(([cle]) => cle === s.valeur)).map((s) => s.libelle.toLowerCase());
      toast.success(`Fichier importé : ${lignes.toLocaleString("fr-FR")} montant(s), ${feuilles.join(" et ")}.`);
      if (etat.alerte_categories) toast.warning(etat.alerte_categories);
      await queryClient.invalidateQueries({ queryKey: clesCorrespondants.racine });
      onFermer();
    },
  });

  return (
    <Dialog open onOpenChange={(o) => (o || importer.isPending ? undefined : onFermer())}>
      <DialogContent className={DIALOG_CLASSEUR}>
        <DialogHeader className="shrink-0 gap-1 space-y-0 border-b border-[#e2e8f0] px-5 py-4 text-left">
          <DialogTitle>Importer · Fichier DSI des correspondants</DialogTitle>
          <DialogDescription className="text-[12.5px]">
            Un fichier Excel avec une feuille « Recettes » et une feuille « Dépenses », montants en millions de FCFA. Il remplace le fichier du même
            sens déposé pour {mois}.
          </DialogDescription>
        </DialogHeader>

        <div className="min-h-0 flex-1 space-y-3 overflow-y-auto px-5 py-4">
          <div role="radiogroup" aria-label="Sens d’un fichier à une seule feuille" className="flex flex-wrap items-center gap-x-4 gap-y-2 text-[13px]">
            <span className="text-[#475569]">Si le fichier n’a qu’une feuille, elle contient les :</span>
            {SENS.map((s) => (
              <label key={s.valeur} className="flex cursor-pointer items-center gap-1.5 font-semibold text-[#0f172a]">
                <input
                  type="radio"
                  name="sens-fichier-dsi"
                  className="size-3.5 accent-[#1e6650]"
                  checked={sens === s.valeur}
                  disabled={importer.isPending}
                  onChange={() => setSens(s.valeur)}
                />
                {s.libelle}
              </label>
            ))}
          </div>

          <div className="overflow-hidden rounded border border-[#b0b0b0] bg-white">
            <div className="flex items-center gap-2 border-b border-[#d0d0d0] bg-[#f2f2f2] px-3 py-1.5 text-[12px] text-[#475569]">
              <FileSpreadsheet className="size-3.5 shrink-0 text-[#64748b]" strokeWidth={1.6} />
              correspondants.xlsx
              <span className="text-[11px] text-[#94a3b8]">· ligne 1 = en-têtes · ligne 2 = exemple</span>
            </div>
            <GrilleExcel lignes={MODELE} />
            <div className="flex items-end overflow-x-auto border-t border-[#d0d0d0] bg-[#f2f2f2] px-1 pt-1">
              {SENS.map((s, i) => (
                <span
                  key={s.valeur}
                  className={cn(
                    "relative -mb-px rounded-t-sm border px-3 py-1 text-[12px]",
                    i === 0 ? "z-[1] border-[#b0b0b0] border-b-white bg-white font-semibold text-[#0f172a]" : "border-transparent bg-[#e8e8e8] text-[#475569]",
                  )}
                >
                  {s.libelle}
                </span>
              ))}
            </div>
          </div>

          <ZoneDepotFichier
            ref={depotRef}
            disabled={importer.isPending}
            ariaLabel="Déposer le fichier DSI des correspondants"
            onFichier={(fichier) => importer.mutate(fichier)}
          />
          {importer.isError ? (
            <p role="alert" className="m-0 rounded-md border border-[#fecaca] bg-[#fef2f2] px-3 py-2 text-[13px] text-[#b91c1c]">
              {messageErreur(importer.error)}
            </p>
          ) : null}
        </div>

        <DialogFooter className="m-0 gap-2 rounded-none border-t border-[#e2e8f0] bg-transparent px-5 py-3.5 sm:justify-end">
          <button type="button" className={BOUTON} disabled={importer.isPending} onClick={onFermer}>
            Annuler
          </button>
          <button type="button" className={BOUTON_VERT} disabled={importer.isPending} onClick={() => depotRef.current?.ouvrir()}>
            {importer.isPending ? <Loader2 size={16} className="animate-spin" /> : null}
            {importer.isPending ? "Import en cours…" : "Choisir un fichier…"}
          </button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
