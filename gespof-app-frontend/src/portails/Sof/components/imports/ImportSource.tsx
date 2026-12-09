import { useRef, useState } from "react";
import { Check, Upload, X } from "lucide-react";
import { toast } from "sonner";
import {
  apercuImportSource,
  validerImportSource,
  type ApercuImportApi,
} from "@/portails/Sof/api/imports/imports-formats";
import { ModalModeleFichierImport } from "@/portails/Sof/components/imports/ModalModeleFichierImport";
import type { ColonneModeleImport } from "@/portails/Sof/components/imports/modele-fichier-import";
import { champCls } from "@/portails/Sof/components/SofCards";
import { cn } from "@/shared/lib/utils";

export type ImportSourceProps = {
  /** Code preset ExtractionRegistry (ex. dc-xrgv, correspondants). */
  sourceCode: string;
  periodeId?: number | null;
  label?: string;
  onValide?: () => void;
  className?: string;
};

/**
 * Import réutilisable sur les pages du cycle mensuel (lot 5) :
 * fichier → aperçu colonnes → dates valeur/extraction → validation (remplace le lot).
 */
export function ImportSource({
  sourceCode,
  periodeId,
  label = "Importer la source",
  onValide,
  className,
}: ImportSourceProps) {
  const fileRef = useRef<HTMLInputElement>(null);
  const [fichier, setFichier] = useState<string | null>(null);
  const [apercu, setApercu] = useState<ApercuImportApi | null>(null);
  const [colonnes, setColonnes] = useState<ColonneModeleImport[]>([]);
  const [modal, setModal] = useState(false);
  const [dateValeur, setDateValeur] = useState("");
  const [dateExtraction, setDateExtraction] = useState("");
  const [enCours, setEnCours] = useState(false);
  const [validation, setValidation] = useState(false);

  async function onFichier(f: File | null) {
    if (!f) return;
    setEnCours(true);
    try {
      const ap = await apercuImportSource(sourceCode, f, periodeId);
      setApercu(ap);
      setFichier(f.name);
      setColonnes(
        ap.controle.colonnes.map((c) => ({
          attendu: c.attendu,
          trouve: c.trouve ?? null,
          statut: c.statut === "ok" ? "ok" : c.statut === "ko" ? "ko" : "neu",
        })),
      );
      setModal(true);
      if (!ap.controle.valide) {
        toast.error(ap.message);
      } else {
        toast.success(
          `Aperçu « ${f.name} » · ${ap.nb_lignes.toLocaleString("fr-FR")} ligne(s).`,
        );
      }
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Lecture impossible.");
    } finally {
      setEnCours(false);
    }
  }

  function annuler() {
    setFichier(null);
    setApercu(null);
    setColonnes([]);
    setDateValeur("");
    setDateExtraction("");
    if (fileRef.current) fileRef.current.value = "";
    toast.message("Import annulé.");
  }

  async function valider() {
    if (!apercu?.jeton) return;
    setValidation(true);
    try {
      await validerImportSource(sourceCode, apercu.jeton, {
        periodeId,
        dateDebut: dateValeur || undefined,
        dateFin: dateExtraction || undefined,
      });
      toast.success("Import validé : les données précédentes sont remplacées.");
      setFichier(null);
      setApercu(null);
      setColonnes([]);
      onValide?.();
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Validation impossible.");
    } finally {
      setValidation(false);
    }
  }

  const peutValider = Boolean(
    apercu?.jeton && apercu.controle.valide && !validation,
  );

  return (
    <div
      className={cn(
        "flex flex-wrap items-end gap-3 rounded-[12px] border border-[#e2e8f0] bg-[#f8fafc] px-3.5 py-3",
        className,
      )}
    >
      <input
        ref={fileRef}
        type="file"
        accept=".xlsx,.xls,.csv"
        className="hidden"
        onChange={(e) => void onFichier(e.target.files?.[0] ?? null)}
      />
      <button
        type="button"
        disabled={enCours}
        onClick={() => fileRef.current?.click()}
        className="inline-flex h-10 items-center gap-1.5 rounded-[10px] border border-[#cbd5e1] bg-white px-3.5 text-sm font-semibold text-[#0f172a] hover:brightness-95 disabled:opacity-50"
      >
        <Upload className="size-4" />
        {enCours ? "Lecture…" : label}
      </button>
      {fichier ? (
        <>
          <span className="max-w-[220px] truncate text-[13px] text-[#334155]">
            {fichier}
          </span>
          <label className="flex flex-col gap-1 text-[10px] font-semibold tracking-[0.06em] text-[#64748b] uppercase">
            Date de valeur
            <input
              type="date"
              value={dateValeur}
              onChange={(e) => setDateValeur(e.target.value)}
              className={cn(champCls, "h-9 min-w-[140px]")}
            />
          </label>
          <label className="flex flex-col gap-1 text-[10px] font-semibold tracking-[0.06em] text-[#64748b] uppercase">
            Date d&apos;extraction
            <input
              type="date"
              value={dateExtraction}
              onChange={(e) => setDateExtraction(e.target.value)}
              className={cn(champCls, "h-9 min-w-[140px]")}
            />
          </label>
          <button
            type="button"
            onClick={annuler}
            className="inline-flex h-10 items-center gap-1 rounded-[10px] border border-[#e2e8f0] bg-white px-3 text-sm text-[#64748b]"
          >
            <X className="size-4" />
            Annuler
          </button>
          <button
            type="button"
            disabled={!peutValider}
            onClick={() => void valider()}
            className="inline-flex h-10 items-center gap-1.5 rounded-[10px] px-3.5 text-sm font-semibold text-white disabled:opacity-50"
            style={{
              background: "linear-gradient(180deg, #2a7f62 0%, #1e6650 100%)",
            }}
          >
            <Check className="size-4" />
            {validation ? "Validation…" : "Valider l'import"}
          </button>
        </>
      ) : null}
      <ModalModeleFichierImport
        open={modal}
        onOpenChange={setModal}
        titre={`Modèle · ${sourceCode}`}
        fichierNom={fichier}
        colonnes={colonnes}
        nbLignes={apercu?.nb_lignes ?? null}
        nbAnomalies={apercu?.anomalies?.length ?? null}
      />
    </div>
  );
}
