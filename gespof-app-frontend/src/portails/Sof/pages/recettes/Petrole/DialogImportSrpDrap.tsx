import { useEffect, useRef, useState } from "react";
import { FileSpreadsheet } from "lucide-react";
import { toast } from "sonner";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/shared/components/ui/dialog";
import {
  ZoneDepotFichier,
  type ZoneDepotFichierHandle,
} from "@/portails/Sof/components/ZoneDepotFichier";
import {
  FEUILLES_SRP_DRAP,
  fusionnerMontantsSrpDrap,
  lireMontantsSrpDrap,
  type FeuilleSrpDrap,
} from "@/portails/Sof/lib/import-srp-drap";
import { cn } from "@/shared/lib/utils";

const SOF_VERT = "#2a7f62";
const BOUTON =
  "inline-flex h-[38px] items-center gap-2 rounded-md border border-[#cbd5e1] bg-white px-3.5 text-[13.5px] font-semibold text-[#0f172a] hover:brightness-95 disabled:cursor-not-allowed disabled:opacity-50";

const COLONNES = [
  { cle: "code", libelle: "Code", obligatoire: true, exemple: "IS" },
  { cle: "montant", libelle: "Montant (FCFA)", obligatoire: true, exemple: "125000000" },
] as const;

type Props = {
  ouvert: boolean;
  enCours: boolean;
  onFermer: () => void;
  /** Codes type connus (IS, RMP…) pour filtrer / signaler les ignorés. */
  codesConnus: string[];
  onAppliquer: (montantsParCode: Map<string, string>) => void | Promise<void>;
};

export function DialogImportSrpDrap({
  ouvert,
  enCours,
  onFermer,
  codesConnus,
  onAppliquer,
}: Props) {
  const depotRef = useRef<ZoneDepotFichierHandle>(null);
  const [source, setSource] = useState<FeuilleSrpDrap>("SRP");
  const [lecture, setLecture] = useState(false);

  useEffect(() => {
    if (!ouvert) {
      setSource("SRP");
      setLecture(false);
    }
  }, [ouvert]);

  const fermer = () => {
    if (enCours || lecture) return;
    onFermer();
  };

  async function importerFichier(fichier: File) {
    setLecture(true);
    try {
      const lignes = await lireMontantsSrpDrap(fichier, [source]);
      const connus = new Set(codesConnus.map((c) => c.toUpperCase()));
      const retenus = lignes.filter((l) => connus.has(l.cle));
      const ignores = lignes.length - retenus.length;

      if (retenus.length === 0) {
        toast.error(
          lignes.length > 0
            ? `Aucun code reconnu. Attendu : ${codesConnus.join(", ") || "—"}.`
            : "Aucune ligne montant lue. Colonnes attendues : code / montant.",
        );
        return;
      }

      const map = fusionnerMontantsSrpDrap([retenus]);
      await onAppliquer(map);
      if (ignores > 0) {
        toast.message(`${ignores} code(s) hors référentiel ignoré(s).`);
      }
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Lecture du fichier impossible.");
    } finally {
      setLecture(false);
    }
  }

  const busy = enCours || lecture;
  const nomFichier = source === "SRP" ? "srp.xlsx" : "drap.xlsx";

  return (
    <Dialog
      open={ouvert}
      onOpenChange={(o) => {
        if (!o) fermer();
      }}
    >
      <DialogContent className="flex max-h-[calc(100dvh-2rem)] flex-col gap-0 overflow-hidden p-0 sm:max-w-[min(760px,calc(100vw-2rem))]">
        <DialogHeader className="shrink-0 gap-1 space-y-0 border-b border-[#e2e8f0] px-5 py-4 text-left">
          <DialogTitle>Importer · SRP / DRAP</DialogTitle>
          <DialogDescription className="text-[12.5px]">
            Un seul fichier à la fois : choisissez SRP ou DRAP, puis déposez le fichier
            correspondant (.xlsx ou .csv).
          </DialogDescription>
        </DialogHeader>

        <div className="min-h-0 flex-1 space-y-3 overflow-y-auto px-5 py-4">
          <div
            role="radiogroup"
            aria-label="Source à importer"
            className="flex flex-wrap items-center gap-x-4 gap-y-2"
          >
            {FEUILLES_SRP_DRAP.map((f) => (
              <label
                key={f}
                className="flex cursor-pointer items-center gap-1.5 text-[13px] font-semibold text-[#0f172a]"
              >
                <input
                  type="radio"
                  name="source-srp-drap"
                  className="size-3.5 accent-[#1e6650]"
                  checked={source === f}
                  onChange={() => setSource(f)}
                />
                {f}
              </label>
            ))}
          </div>

          <div className="overflow-hidden rounded border border-[#b0b0b0] bg-white">
            <div className="flex items-center gap-2 border-b border-[#d0d0d0] bg-[#f2f2f2] px-3 py-1.5">
              <FileSpreadsheet className="size-3.5 shrink-0 text-[#64748b]" strokeWidth={1.6} />
              <span className="text-[12px] text-[#475569]">{nomFichier}</span>
              <span className="text-[11px] text-[#94a3b8]">
                · ligne 1 = en-têtes · ligne 2 = exemple
              </span>
            </div>

            <div className="overflow-x-auto bg-white">
              <table className="w-max min-w-full border-collapse text-left font-[Calibri,Arial,Helvetica,sans-serif] text-[12px]">
                <thead>
                  <tr className="bg-[#f3f3f3]">
                    <th className="sticky left-0 z-[1] w-9 border border-[#d4d4d4] bg-[#f3f3f3] px-1 py-0.5 text-center text-[10px] font-normal text-[#757575]" />
                    {COLONNES.map((c, i) => (
                      <th
                        key={`lettre-${c.cle}`}
                        className="min-w-[96px] border border-[#d4d4d4] px-2 py-0.5 text-center text-[10px] font-normal text-[#757575]"
                      >
                        {String.fromCharCode(65 + i)}
                      </th>
                    ))}
                  </tr>
                  <tr className="bg-[#f3f3f3]">
                    <th className="sticky left-0 z-[1] border border-[#d4d4d4] bg-[#f3f3f3] px-1 py-1 text-center text-[10px] font-normal text-[#757575]">
                      1
                    </th>
                    {COLONNES.map((c) => (
                      <th
                        key={`entete-${c.cle}`}
                        className="border border-[#d4d4d4] bg-[#f3f3f3] px-2 py-1 text-[12px] font-semibold text-[#0f172a]"
                      >
                        {c.cle}
                        {c.obligatoire ? <span className="text-[#b91c1c]"> *</span> : null}
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  <tr>
                    <td className="sticky left-0 z-[1] border border-[#d4d4d4] bg-[#f3f3f3] px-1 py-1 text-center text-[10px] text-[#757575]">
                      2
                    </td>
                    {COLONNES.map((c) => (
                      <td
                        key={`ex-${c.cle}`}
                        className="border border-[#d4d4d4] bg-white px-2 py-1 text-[12px] text-[#0f172a]"
                      >
                        {c.exemple}
                      </td>
                    ))}
                  </tr>
                  {[3, 4, 5].map((n) => (
                    <tr key={n}>
                      <td className="sticky left-0 z-[1] border border-[#d4d4d4] bg-[#f3f3f3] px-1 py-1 text-center text-[10px] text-[#757575]">
                        {n}
                      </td>
                      {COLONNES.map((c) => (
                        <td
                          key={`vide-${n}-${c.cle}`}
                          className="border border-[#d4d4d4] bg-white px-2 py-1 text-[12px] text-[#cbd5e1]"
                        >
                          &nbsp;
                        </td>
                      ))}
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>

            <div className="flex items-end gap-0 overflow-x-auto border-t border-[#d0d0d0] bg-[#f2f2f2] px-1 pt-1">
              {FEUILLES_SRP_DRAP.map((f) => {
                const active = f === source;
                return (
                  <button
                    key={f}
                    type="button"
                    onClick={() => setSource(f)}
                    className={cn(
                      "relative -mb-px max-w-[160px] truncate rounded-t-sm border px-3 py-1 text-[12px]",
                      active
                        ? "z-[1] border-[#b0b0b0] border-b-white bg-white font-semibold text-[#0f172a]"
                        : "border-transparent bg-[#e8e8e8] text-[#475569] hover:bg-[#eeeeee]",
                    )}
                    title={f}
                  >
                    {f}
                  </button>
                );
              })}
            </div>
          </div>

          <ZoneDepotFichier
            ref={depotRef}
            disabled={busy}
            ariaLabel={`Déposer le fichier ${source}`}
            onFichier={(fichier) => void importerFichier(fichier)}
          />
        </div>

        <DialogFooter className="shrink-0 gap-2 rounded-none border-t border-[#e2e8f0] bg-transparent px-5 py-3.5 sm:justify-end">
          <button type="button" className={BOUTON} onClick={fermer} disabled={busy}>
            Annuler
          </button>
          <button
            type="button"
            disabled={busy}
            onClick={() => depotRef.current?.ouvrir()}
            className="inline-flex h-[38px] items-center gap-2 rounded-md px-3.5 text-[13.5px] font-semibold text-white hover:brightness-95 disabled:opacity-50"
            style={{ background: SOF_VERT, border: `1px solid ${SOF_VERT}` }}
          >
            Choisir un fichier…
          </button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
