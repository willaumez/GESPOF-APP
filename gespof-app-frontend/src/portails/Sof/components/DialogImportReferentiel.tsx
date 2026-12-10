import { useCallback, useEffect, useRef, useState } from "react";
import { FileSpreadsheet, Loader2, Upload, X } from "lucide-react";
import { toast } from "sonner";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
  DialogDescription,
  DialogFooter,
} from "@/shared/components/ui/dialog";
import { cn } from "@/shared/lib/utils";
import {
  lireFichierReferentiel,
  type LigneImport,
} from "@/portails/Sof/lib/import-referentiel-fichier";

const SOF_VERT = "#2a7f62";

export type ColonneImportReferentiel = {
  cle: string;
  libelle: string;
  obligatoire?: boolean;
  /** Exemple de valeur affichée dans la ligne modèle. */
  exemple?: string;
};

export type ApercuImportServeur = {
  crees?: number;
  modifies?: number;
  ignores?: number;
  apercu?: Array<Record<string, unknown>>;
};

type Etape = "depot" | "apercu";

type Props = {
  ouvert: boolean;
  onFermer: () => void;
  titre: string;
  description?: string;
  colonnes: ColonneImportReferentiel[];
  exempleNomFichier?: string;
  /** Après lecture locale : préparer / enrichir l'aperçu (optionnel). */
  preparerApercu?: (lignes: LigneImport[]) => Promise<{
    lignes: LigneImport[];
    resume?: string;
    apercuServeur?: ApercuImportServeur;
  }>;
  /** Import définitif. */
  onValider: (lignes: LigneImport[]) => Promise<void>;
};

export function DialogImportReferentiel({
  ouvert,
  onFermer,
  titre,
  description,
  colonnes,
  exempleNomFichier = "referentiel.xlsx",
  preparerApercu,
  onValider,
}: Props) {
  const inputRef = useRef<HTMLInputElement>(null);
  const [etape, setEtape] = useState<Etape>("depot");
  const [fichierNom, setFichierNom] = useState<string | null>(null);
  const [lignes, setLignes] = useState<LigneImport[]>([]);
  const [resume, setResume] = useState<string | null>(null);
  const [apercuServeur, setApercuServeur] =
    useState<ApercuImportServeur | null>(null);
  const [glisse, setGlisse] = useState(false);
  const [chargement, setChargement] = useState(false);
  const [validation, setValidation] = useState(false);

  const reinitialiser = useCallback(() => {
    setEtape("depot");
    setFichierNom(null);
    setLignes([]);
    setResume(null);
    setApercuServeur(null);
    setGlisse(false);
    setChargement(false);
    setValidation(false);
    if (inputRef.current) inputRef.current.value = "";
  }, []);

  useEffect(() => {
    if (!ouvert) reinitialiser();
  }, [ouvert, reinitialiser]);

  const traiterFichier = async (fichier: File) => {
    const nom = fichier.name.toLowerCase();
    if (
      !nom.endsWith(".csv") &&
      !nom.endsWith(".xlsx") &&
      !nom.endsWith(".xls") &&
      !nom.endsWith(".txt")
    ) {
      toast.error("Fichier attendu : Excel (.xlsx) ou CSV (.csv).");
      return;
    }
    setChargement(true);
    try {
      let lues = await lireFichierReferentiel(fichier);
      if (lues.length === 0) {
        toast.error("Aucune ligne de données dans le fichier.");
        return;
      }
      let resumeLocal: string | null = `${lues.length} ligne(s) lue(s)`;
      let serveur: ApercuImportServeur | null = null;
      if (preparerApercu) {
        const prep = await preparerApercu(lues);
        lues = prep.lignes;
        if (prep.resume) resumeLocal = prep.resume;
        if (prep.apercuServeur) serveur = prep.apercuServeur;
      }
      setFichierNom(fichier.name);
      setLignes(lues);
      setResume(resumeLocal);
      setApercuServeur(serveur);
      setEtape("apercu");
    } catch (e) {
      toast.error(
        e instanceof Error ? e.message : "Lecture du fichier impossible.",
      );
    } finally {
      setChargement(false);
    }
  };

  const valider = async () => {
    if (lignes.length === 0) return;
    setValidation(true);
    try {
      await onValider(lignes);
      onFermer();
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Import impossible.");
    } finally {
      setValidation(false);
    }
  };

  const colonnesApercu =
    apercuServeur?.apercu && apercuServeur.apercu.length > 0
      ? Object.keys(apercuServeur.apercu[0] ?? {})
      : colonnes.map((c) => c.cle);

  const lignesApercu =
    apercuServeur?.apercu && apercuServeur.apercu.length > 0
      ? apercuServeur.apercu
      : lignes;

  return (
    <Dialog
      open={ouvert}
      onOpenChange={(o) => {
        if (!o && !chargement && !validation) onFermer();
      }}
    >
      <DialogContent className="flex max-h-[min(92vh,820px)] w-full max-w-[calc(100%-2rem)] flex-col gap-0 overflow-hidden p-0 sm:max-w-[min(1120px,calc(100vw-3rem))]">
        <DialogHeader className="shrink-0 border-b border-[#e2e8f0] px-5 py-4 text-left">
          <DialogTitle className="text-[17px] font-semibold text-[#0f172a]">
            {titre}
          </DialogTitle>
          {description ? (
            <DialogDescription className="text-[13px] text-[#64748b]">
              {description}
            </DialogDescription>
          ) : null}
        </DialogHeader>

        <div className="min-h-0 flex-1 overflow-y-auto px-5 py-4">
          {etape === "depot" ? (
            <div className="flex flex-col gap-4">
              <div className="overflow-hidden rounded-lg border border-[#c5c5c5] bg-white shadow-[0_1px_2px_rgba(15,23,42,0.06)]">
                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-[#d0d0d0] bg-[#f3f3f3] px-3 py-2">
                  <div className="flex min-w-0 items-center gap-2">
                    <FileSpreadsheet
                      className="size-4 shrink-0 text-[#217346]"
                      strokeWidth={1.8}
                    />
                    <p className="m-0 truncate text-[12.5px] font-semibold text-[#0f172a]">
                      Format attendu · {exempleNomFichier}
                    </p>
                  </div>
                  <p className="m-0 text-[11.5px] text-[#64748b]">
                    Excel (.xlsx) ou CSV · 1ʳᵉ ligne = en-têtes
                  </p>
                </div>

                <div className="overflow-x-auto">
                  <table className="w-max min-w-full border-collapse text-left font-[Arial,Helvetica,sans-serif] text-[12px]">
                    <thead>
                      <tr className="bg-[#e7e6e6]">
                        <th className="sticky left-0 z-[1] w-10 border border-[#c5c5c5] bg-[#e7e6e6] px-1.5 py-1 text-center text-[10.5px] font-semibold text-[#64748b]">
                          {/* coin Excel */}
                        </th>
                        {colonnes.map((c, i) => (
                          <th
                            key={`lettre-${c.cle}`}
                            className="min-w-[108px] border border-[#c5c5c5] px-2 py-1 text-center text-[10.5px] font-semibold tracking-wide text-[#475569]"
                          >
                            {String.fromCharCode(65 + i)}
                          </th>
                        ))}
                      </tr>
                      <tr className="bg-[#217346] text-white">
                        <th className="sticky left-0 z-[1] border border-[#1a5c38] bg-[#1e6650] px-1.5 py-1.5 text-center text-[10.5px] font-semibold text-white/90">
                          1
                        </th>
                        {colonnes.map((c) => (
                          <th
                            key={`entete-${c.cle}`}
                            className="border border-[#1a5c38] px-2.5 py-1.5 text-[11.5px] font-semibold"
                            title={c.libelle}
                          >
                            <span className="inline-flex items-center gap-1">
                              {c.cle}
                              {c.obligatoire ? (
                                <span className="text-[#fecaca]">*</span>
                              ) : null}
                            </span>
                          </th>
                        ))}
                      </tr>
                    </thead>
                    <tbody>
                      <tr className="bg-[#fffbeb]">
                        <td className="sticky left-0 z-[1] border border-[#c5c5c5] bg-[#f8fafc] px-1.5 py-1.5 text-center text-[10.5px] font-semibold text-[#64748b]">
                          2
                        </td>
                        {colonnes.map((c) => (
                          <td
                            key={`ex-${c.cle}`}
                            className="border border-[#c5c5c5] px-2.5 py-1.5 text-[#92400e]"
                          >
                            {c.exemple ?? (
                              <span className="text-[#cbd5e1]">…</span>
                            )}
                          </td>
                        ))}
                      </tr>
                      <tr className="bg-white">
                        <td className="sticky left-0 z-[1] border border-[#c5c5c5] bg-[#f8fafc] px-1.5 py-1.5 text-center text-[10.5px] font-semibold text-[#64748b]">
                          3
                        </td>
                        {colonnes.map((c) => (
                          <td
                            key={`lib-${c.cle}`}
                            className="border border-[#c5c5c5] px-2.5 py-1.5 text-[11px] text-[#64748b]"
                          >
                            {c.libelle}
                            {c.obligatoire ? " (obligatoire)" : ""}
                          </td>
                        ))}
                      </tr>
                    </tbody>
                  </table>
                </div>
                <p className="m-0 border-t border-[#e2e8f0] bg-[#fafafa] px-3 py-2 text-[11.5px] text-[#64748b]">
                  Ligne 1 = en-têtes exacts · Ligne 2 = exemple · Ligne 3 =
                  description (ne pas importer la description)
                </p>
              </div>

              <input
                ref={inputRef}
                type="file"
                accept=".csv,.xlsx,.xls,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel"
                className="hidden"
                onChange={(e) => {
                  const f = e.target.files?.[0];
                  if (f) void traiterFichier(f);
                }}
              />

              <button
                type="button"
                disabled={chargement}
                onClick={() => inputRef.current?.click()}
                onDragEnter={(e) => {
                  e.preventDefault();
                  setGlisse(true);
                }}
                onDragOver={(e) => {
                  e.preventDefault();
                  setGlisse(true);
                }}
                onDragLeave={() => setGlisse(false)}
                onDrop={(e) => {
                  e.preventDefault();
                  setGlisse(false);
                  const f = e.dataTransfer.files?.[0];
                  if (f) void traiterFichier(f);
                }}
                className={cn(
                  "flex min-h-[160px] w-full flex-col items-center justify-center gap-2 rounded-[12px] border-2 border-dashed px-6 py-8 text-center transition-colors",
                  glisse
                    ? "border-[#2a7f62] bg-[#f0f7f4]"
                    : "border-[#cbd5e1] bg-white hover:border-[#94a3b8] hover:bg-[#f8fafc]",
                  chargement && "pointer-events-none opacity-70",
                )}
              >
                {chargement ? (
                  <Loader2
                    className="size-8 animate-spin text-[#2a7f62]"
                    strokeWidth={1.8}
                  />
                ) : (
                  <Upload className="size-8 text-[#64748b]" strokeWidth={1.6} />
                )}
                <span className="text-[14px] font-semibold text-[#0f172a]">
                  {chargement
                    ? "Lecture du fichier…"
                    : "Glissez-déposez le fichier ici"}
                </span>
                <span className="text-[12.5px] text-[#64748b]">
                  ou cliquez pour parcourir · .xlsx / .csv
                </span>
              </button>
            </div>
          ) : (
            <div className="flex flex-col gap-3">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex min-w-0 items-center gap-2 text-[13px] text-[#334155]">
                  <FileSpreadsheet
                    className="size-4 shrink-0 text-[#2a7f62]"
                    strokeWidth={1.8}
                  />
                  <span className="truncate font-medium">{fichierNom}</span>
                  {resume ? (
                    <span className="text-[#64748b]">· {resume}</span>
                  ) : null}
                </div>
                <button
                  type="button"
                  onClick={reinitialiser}
                  disabled={validation}
                  className="inline-flex h-8 items-center gap-1 rounded-md border border-[#e2e8f0] bg-white px-2.5 text-[12.5px] font-medium text-[#475569] hover:bg-[#f8fafc]"
                >
                  <X size={14} /> Changer de fichier
                </button>
              </div>

              {apercuServeur ? (
                <p className="m-0 text-[12.5px] text-[#64748b]">
                  Créés : {apercuServeur.crees ?? 0} · Modifiés :{" "}
                  {apercuServeur.modifies ?? 0} · Ignorés :{" "}
                  {apercuServeur.ignores ?? 0}
                </p>
              ) : null}

              <div className="max-h-[min(48vh,420px)] overflow-auto rounded-lg border border-[#e2e8f0]">
                <table className="w-max min-w-full border-collapse text-left text-[12.5px]">
                  <thead className="sticky top-0 z-[1] bg-[#e3f1ea] text-[#1e6650]">
                    <tr className="border-b border-[#9ecfba]">
                      {colonnesApercu.map((c) => (
                        <th
                          key={c}
                          className="whitespace-nowrap px-3 py-2 text-[10.5px] font-semibold uppercase tracking-[0.03em]"
                        >
                          {c}
                        </th>
                      ))}
                    </tr>
                  </thead>
                  <tbody>
                    {lignesApercu.slice(0, 200).map((ligne, i) => (
                      <tr
                        key={i}
                        className="border-b border-[#f1f5f9] odd:bg-white even:bg-[#fafbfc]"
                      >
                        {colonnesApercu.map((c) => (
                          <td
                            key={c}
                            className="max-w-[220px] truncate whitespace-nowrap px-3 py-1.5 text-[#0f172a]"
                            title={String(
                              (ligne as Record<string, unknown>)[c] ?? "",
                            )}
                          >
                            {String(
                              (ligne as Record<string, unknown>)[c] ?? "",
                            )}
                          </td>
                        ))}
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              {lignesApercu.length > 200 ? (
                <p className="m-0 text-[12px] text-[#94a3b8]">
                  Aperçu limité aux 200 premières lignes ({lignesApercu.length}{" "}
                  au total).
                </p>
              ) : null}
            </div>
          )}
        </div>

        <DialogFooter className="shrink-0 gap-2 border-t border-[#e2e8f0] px-5 py-3.5 sm:justify-end">
          <button
            type="button"
            disabled={chargement || validation}
            onClick={onFermer}
            className="inline-flex h-10 items-center rounded-[10px] border border-[#e2e8f0] bg-white px-4 text-[13.5px] font-medium text-[#475569] hover:bg-[#f8fafc]"
          >
            Annuler
          </button>
          {etape === "apercu" ? (
            <button
              type="button"
              disabled={validation || lignes.length === 0}
              onClick={() => void valider()}
              className="inline-flex h-10 items-center gap-2 rounded-[10px] px-4 text-[13.5px] font-semibold text-white disabled:opacity-50"
              style={{ background: SOF_VERT }}
            >
              {validation ? <Loader2 className="size-4 animate-spin" /> : null}
              Valider l&apos;import
            </button>
          ) : null}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
