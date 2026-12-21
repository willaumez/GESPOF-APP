import { useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { Download, FileSpreadsheet, Loader2 } from "lucide-react";
import { toast } from "sonner";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/shared/components/ui/dialog";
import { cn } from "@/shared/lib/utils";
import { BOUTON, BOUTON_VERT, messageErreur } from "@/portails/Sof/components/traitement-recettes/styles";
import type { Cellule } from "@/portails/Sof/lib/export-recettes";

/** Lignes de données montrées dans l'aperçu, sous les en-têtes. */
const LIGNES_APERCU = 4;

export type FeuilleExport = {
  id: string;
  /** Libellé de la case et nom de la feuille (31 caractères au plus, sans / ni :). */
  libelle: string;
  /** Lignes placées avant les données : 1 par défaut (les en-têtes). */
  entetes?: number;
  /** Largeurs de colonnes, en caractères ; déduites du contenu par défaut. */
  largeurs?: number[];
  /** Format des nombres (par défaut : entiers avec séparateur de milliers). */
  format?: string;
} & (
  | { lignes: () => Cellule[][] }
  /** Liste paginée : `max` lignes de données pour l'aperçu, toutes sinon. En-têtes compris. */
  | { cle: readonly unknown[]; charger: (max?: number, signal?: AbortSignal) => Promise<Cellule[][]> }
);

type Props = {
  /** « Exporter · {titre} ». */
  titre: string;
  /** Nom du fichier, sans extension. */
  fichier: string;
  feuilles: FeuilleExport[];
  /** Précision affichée sous les cases (unité, contenu absent…). */
  note?: string;
  disabled?: boolean;
};

/** Bouton « Exporter » et son dialogue : choix des feuilles, aperçu, un seul fichier Excel. */
export function ExportExcel({ disabled, ...props }: Props) {
  const [ouvert, setOuvert] = useState(false);
  return (
    <>
      <button type="button" className={BOUTON} disabled={disabled || props.feuilles.length === 0} onClick={() => setOuvert(true)}>
        <Download size={16} />
        Exporter
      </button>
      {ouvert ? <DialogExport {...props} onFermer={() => setOuvert(false)} /> : null}
    </>
  );
}

function DialogExport({ titre, fichier, feuilles, note, onFermer }: Omit<Props, "disabled"> & { onFermer: () => void }) {
  const [selection, setSelection] = useState(() => feuilles.map((f) => f.id));
  const [active, setActive] = useState<string | null>(null);
  const [enCours, setEnCours] = useState(false);
  const choisies = feuilles.filter((f) => selection.includes(f.id));
  const courante = choisies.find((f) => f.id === active) ?? choisies[0];
  const toutCoche = choisies.length === feuilles.length;

  async function exporter() {
    setEnCours(true);
    try {
      const XLSX = await import("xlsx");
      const classeur = XLSX.utils.book_new();
      for (const f of choisies) {
        const lignes = "charger" in f ? await f.charger() : f.lignes();
        const feuille = XLSX.utils.aoa_to_sheet(lignes);
        for (const adresse of Object.keys(feuille)) {
          const cellule = feuille[adresse] as { t?: string; z?: string } | undefined;
          if (!adresse.startsWith("!") && cellule?.t === "n") cellule.z = f.format ?? "#,##0";
        }
        feuille["!cols"] = (f.largeurs ?? largeursColonnes(lignes)).map((wch) => ({ wch }));
        XLSX.utils.book_append_sheet(classeur, feuille, f.libelle);
      }
      XLSX.writeFile(classeur, `${fichier}.xlsx`);
      toast.success("Export Excel téléchargé.");
      onFermer();
    } catch (e) {
      toast.error(messageErreur(e));
      setEnCours(false);
    }
  }

  const caseACocher = "size-3.5 accent-[#1e6650]";
  return (
    <Dialog open onOpenChange={(o) => (o || enCours ? undefined : onFermer())}>
      <DialogContent className="flex max-h-[calc(100dvh-2rem)] w-auto min-w-[min(560px,calc(100vw-2rem))] max-w-[calc(100vw-2rem)] flex-col gap-0 overflow-hidden p-0 sm:max-w-[calc(100vw-2rem)]">
        <DialogHeader className="shrink-0 gap-1 space-y-0 border-b border-[#e2e8f0] px-5 py-4 text-left">
          <DialogTitle>Exporter · {titre}</DialogTitle>
          <DialogDescription className="text-[12.5px]">
            Un seul fichier Excel : une feuille par case cochée. Aperçu des {LIGNES_APERCU} premières lignes.
          </DialogDescription>
        </DialogHeader>
        <div className="min-h-0 flex-1 space-y-3 overflow-y-auto px-5 py-4">
          <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
            {feuilles.length > 1 ? (
              <label className="flex cursor-pointer items-center gap-2 text-[13px] font-semibold text-[#0f172a]">
                <input
                  type="checkbox"
                  className={caseACocher}
                  checked={toutCoche}
                  onChange={() => setSelection(toutCoche ? [] : feuilles.map((f) => f.id))}
                />
                Tout sélectionner
              </label>
            ) : null}
            {feuilles.map((f) => (
              <label key={f.id} className="flex cursor-pointer items-center gap-1.5 text-[13px] text-[#334155]">
                <input
                  type="checkbox"
                  className={caseACocher}
                  checked={selection.includes(f.id)}
                  onChange={() => setSelection((s) => (s.includes(f.id) ? s.filter((id) => id !== f.id) : [...s, f.id]))}
                />
                {f.libelle}
              </label>
            ))}
          </div>
          {note ? <p className="m-0 max-w-[900px] text-[12.5px] text-[#64748b]">{note}</p> : null}
          {courante ? (
            <div className="overflow-hidden rounded border border-[#b0b0b0] bg-white">
              <div className="flex items-center gap-2 border-b border-[#d0d0d0] bg-[#f2f2f2] px-3 py-1.5 text-[12px] text-[#475569]">
                <FileSpreadsheet className="size-3.5 shrink-0 text-[#64748b]" strokeWidth={1.6} />
                {fichier}.xlsx
              </div>
              <Apercu key={courante.id} feuille={courante} />
              <div className="flex items-end overflow-x-auto border-t border-[#d0d0d0] bg-[#f2f2f2] px-1 pt-1">
                {choisies.map((f) => (
                  <button
                    key={f.id}
                    type="button"
                    aria-pressed={f.id === courante.id}
                    onClick={() => setActive(f.id)}
                    className={cn(
                      "relative -mb-px max-w-[220px] truncate rounded-t-sm border px-3 py-1 text-[12px]",
                      f.id === courante.id
                        ? "z-[1] border-[#b0b0b0] border-b-white bg-white font-semibold text-[#0f172a]"
                        : "border-transparent bg-[#e8e8e8] text-[#475569] hover:bg-[#eeeeee]",
                    )}
                  >
                    {f.libelle}
                  </button>
                ))}
              </div>
            </div>
          ) : (
            <p className="m-0 rounded border border-dashed border-[#d4d4d4] px-3 py-6 text-center text-[13px] text-[#94a3b8]">
              Cochez au moins une feuille pour prévisualiser le format.
            </p>
          )}
        </div>
        <DialogFooter className="m-0 gap-2 rounded-none border-t border-[#e2e8f0] bg-transparent px-5 py-3.5 sm:justify-end">
          <button type="button" className={BOUTON} disabled={enCours} onClick={onFermer}>
            Annuler
          </button>
          <button type="button" className={BOUTON_VERT} disabled={enCours || choisies.length === 0} onClick={() => void exporter()}>
            {enCours ? <Loader2 size={16} className="animate-spin" /> : null}
            Exporter
          </button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

function Apercu({ feuille }: { feuille: FeuilleExport }) {
  const entetes = feuille.entetes ?? 1;
  const differee = "charger" in feuille ? feuille : null;
  const requete = useQuery({
    queryKey: [...(differee?.cle ?? []), "apercu-export", feuille.id],
    queryFn: ({ signal }) => differee?.charger(LIGNES_APERCU, signal) ?? [],
    enabled: differee !== null,
  });
  const message = (texte: string) => <p className="m-0 px-3 py-6 text-center text-[13px] text-[#94a3b8]">{texte}</p>;
  if (differee && requete.isPending) return message("Chargement de l’aperçu…");
  if (differee && requete.isError) return message(messageErreur(requete.error));

  const toutes = "lignes" in feuille ? feuille.lignes() : (requete.data ?? []);
  const lignes = toutes.slice(0, entetes + LIGNES_APERCU);
  if (lignes.length <= entetes) return message("Aucun élément dans cette liste.");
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
                      "max-w-[320px] truncate border border-[#d4d4d4] px-2 py-1 whitespace-nowrap text-[#0f172a]",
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

/** Largeur de chaque colonne : son contenu le plus long, entre 10 et 50 caractères. */
function largeursColonnes(lignes: Cellule[][]): number[] {
  const out: number[] = [];
  for (const ligne of lignes) {
    ligne.forEach((cellule, i) => {
      // Un séparateur de milliers tous les trois chiffres.
      const longueur = typeof cellule === "number" ? String(Math.round(cellule)).length * 1.34 : (cellule?.length ?? 0);
      out[i] = Math.min(50, Math.max(out[i] ?? 10, Math.ceil(longueur) + 2));
    });
  }
  return out;
}
