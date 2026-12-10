import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { FileSpreadsheet, Upload, X } from "lucide-react";
import { toast } from "sonner";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
  DialogDescription,
  DialogFooter,
} from "@/shared/components/ui/dialog";
import { GespofLoaderOverlay } from "@/shared/components/GespofLoader";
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
type FiltreApercu = "tous" | "creer" | "modifier" | "erreur";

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
  /**
   * Import définitif.
   * Appeler `progression(faits, total)` pour afficher le % dans le bouton
   * (sinon estimation pendant l'attente).
   */
  onValider: (
    lignes: LigneImport[],
    progression: (faits: number, total: number) => void,
  ) => Promise<void>;
};

const LIBELLE_ACTION: Record<string, string> = {
  creer: "À créer",
  créer: "À créer",
  create: "À créer",
  modifier: "À modifier",
  update: "À modifier",
  erreur: "Erreur",
  error: "Erreur",
  ignore: "Ignoré",
  ignoree: "Ignoré",
  ignoré: "Ignoré",
};

const LIBELLE_COLONNE_DEFAUT: Record<string, string> = {
  action: "Action",
  famille: "Famille",
  compte: "Compte",
  nature: "Nature",
  libelle: "Libellé",
  type: "Type",
  code_srot: "Code SROT",
  bancaire_seulement: "Bancaire seul",
  actif: "Actif",
  ordre: "Ordre",
  motif: "Motif",
  matricule: "Matricule",
  nom: "Nom",
  code: "Code",
  nomenclature: "Nomenclature",
  categorie: "Catégorie",
};

function normaliserAction(brut: unknown): string {
  return String(brut ?? "")
    .trim()
    .toLowerCase()
    .normalize("NFD")
    .replace(/\p{M}/gu, "");
}

function styleAction(action: string): { bg: string; color: string; border: string } {
  const a = normaliserAction(action);
  if (a === "creer" || a === "create") {
    return { bg: "#ecfdf5", color: "#047857", border: "#a7f3d0" };
  }
  if (a === "modifier" || a === "update") {
    return { bg: "#eff6ff", color: "#1d4ed8", border: "#bfdbfe" };
  }
  if (a === "erreur" || a === "error") {
    return { bg: "#fef2f2", color: "#b91c1c", border: "#fecaca" };
  }
  return { bg: "#f8fafc", color: "#475569", border: "#e2e8f0" };
}

function libelleAction(action: string): string {
  const a = normaliserAction(action);
  return LIBELLE_ACTION[a] ?? (action || "—");
}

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
  const [filtre, setFiltre] = useState<FiltreApercu>("tous");
  const [glisse, setGlisse] = useState(false);
  const [chargement, setChargement] = useState(false);
  const [validation, setValidation] = useState(false);
  const [progression, setProgression] = useState<{
    faits: number;
    total: number;
  } | null>(null);
  const progressionManuelleRef = useRef(false);

  const reinitialiser = useCallback(() => {
    setEtape("depot");
    setFichierNom(null);
    setLignes([]);
    setResume(null);
    setApercuServeur(null);
    setFiltre("tous");
    setGlisse(false);
    setChargement(false);
    setValidation(false);
    setProgression(null);
    progressionManuelleRef.current = false;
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
      let resumeLocal: string | null = `${lues.length} élément(s) lu(s)`;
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
      setFiltre("tous");
      setEtape("apercu");
    } catch (e) {
      toast.error(
        e instanceof Error ? e.message : "Lecture du fichier impossible.",
      );
    } finally {
      setChargement(false);
    }
  };

  const lignesApercu = useMemo(() => {
    if (apercuServeur?.apercu && apercuServeur.apercu.length > 0) {
      return apercuServeur.apercu;
    }
    return lignes as Array<Record<string, unknown>>;
  }, [apercuServeur, lignes]);

  const stats = useMemo(() => {
    const depuisLignes = { creer: 0, modifier: 0, erreur: 0 };
    for (const l of lignesApercu) {
      const a = normaliserAction(l.action);
      if (a === "creer" || a === "create") depuisLignes.creer += 1;
      else if (a === "modifier" || a === "update") depuisLignes.modifier += 1;
      else if (a === "erreur" || a === "error") depuisLignes.erreur += 1;
    }
    return {
      total: lignesApercu.length,
      crees: apercuServeur?.crees ?? depuisLignes.creer,
      modifies: apercuServeur?.modifies ?? depuisLignes.modifier,
      ignores: apercuServeur?.ignores ?? depuisLignes.erreur,
      erreurs: depuisLignes.erreur,
    };
  }, [lignesApercu, apercuServeur]);

  const pourcentImport =
    progression != null && progression.total > 0
      ? Math.min(
          100,
          Math.round((progression.faits / progression.total) * 100),
        )
      : null;

  const valider = async () => {
    if (lignes.length === 0) return;
    const totalEstime = Math.max(
      1,
      stats.crees + stats.modifies > 0
        ? stats.crees + stats.modifies
        : lignes.length,
    );
    progressionManuelleRef.current = false;
    setProgression({ faits: 0, total: totalEstime });
    setValidation(true);

    const demarre = Date.now();
    const dureeEstimeeMs = Math.min(
      Math.max(totalEstime * 35, 900),
      25_000,
    );
    const ticker = window.setInterval(() => {
      if (progressionManuelleRef.current) return;
      const t = Math.min(1, (Date.now() - demarre) / dureeEstimeeMs);
      const faits = Math.min(
        totalEstime - 1,
        Math.floor(t * totalEstime * 0.92),
      );
      setProgression({ faits, total: totalEstime });
    }, 80);

    try {
      await onValider(lignes, (faits, total) => {
        progressionManuelleRef.current = true;
        setProgression({
          faits: Math.max(0, faits),
          total: Math.max(1, total),
        });
      });
      setProgression((p) =>
        p ? { faits: p.total, total: p.total } : { faits: 1, total: 1 },
      );
      onFermer();
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Import impossible.");
    } finally {
      window.clearInterval(ticker);
      setValidation(false);
      setProgression(null);
      progressionManuelleRef.current = false;
    }
  };

  const colonnesApercu = useMemo(() => {
    const libelles = new Map(colonnes.map((c) => [c.cle, c.libelle]));
    const preferes = [
      "action",
      ...colonnes.map((c) => c.cle),
      "motif",
    ];
    const vus = new Set<string>();
    const ordonnees: string[] = [];
    for (const cle of preferes) {
      if (vus.has(cle)) continue;
      const presente = lignesApercu.some(
        (l) =>
          Object.prototype.hasOwnProperty.call(l, cle) &&
          l[cle] !== undefined &&
          l[cle] !== null &&
          String(l[cle]) !== "",
      );
      // Toujours montrer action + colonnes déclarées même si vides sur certaines lignes.
      if (
        cle === "action" ||
        colonnes.some((c) => c.cle === cle) ||
        presente
      ) {
        if (cle === "action" && !lignesApercu.some((l) => l.action != null && String(l.action) !== "")) {
          continue;
        }
        if (cle === "motif" && !presente) continue;
        vus.add(cle);
        ordonnees.push(cle);
      }
    }
    // Clés supplémentaires présentes dans les lignes (hors id technique).
    for (const l of lignesApercu.slice(0, 50)) {
      for (const cle of Object.keys(l)) {
        if (vus.has(cle) || cle === "id") continue;
        vus.add(cle);
        ordonnees.push(cle);
      }
    }
    return ordonnees.map((cle) => ({
      cle,
      libelle: libelles.get(cle) ?? LIBELLE_COLONNE_DEFAUT[cle] ?? cle,
    }));
  }, [colonnes, lignesApercu]);

  const lignesFiltrees = useMemo(() => {
    if (filtre === "tous") return lignesApercu;
    return lignesApercu.filter((l) => {
      const a = normaliserAction(l.action);
      if (filtre === "creer") return a === "creer" || a === "create";
      if (filtre === "modifier") return a === "modifier" || a === "update";
      return a === "erreur" || a === "error";
    });
  }, [lignesApercu, filtre]);

  const nbAffiche = Math.min(lignesFiltrees.length, 300);

  return (
    <Dialog
      open={ouvert}
      onOpenChange={(o) => {
        if (!o && !chargement && !validation) onFermer();
      }}
    >
      <DialogContent className="flex max-h-[calc(100dvh-2rem)] w-full max-w-[calc(100%-2rem)] flex-col gap-0 overflow-hidden p-0 sm:max-w-[min(1180px,calc(100vw-3rem))]">
        <div className="relative flex max-h-[min(92dvh,860px)] min-h-0 flex-1 flex-col overflow-hidden">
        {(chargement || validation) && (
          <GespofLoaderOverlay
            mode="absolu"
            fond="clair"
            taille="md"
            message={
              validation ? "Import en cours…" : "Lecture du fichier…"
            }
            pourcentage={validation ? pourcentImport : null}
            className="z-[60] rounded-[inherit]"
          />
        )}
        <DialogHeader className="shrink-0 border-b border-[#e2e8f0] px-5 py-4 text-left">
          <DialogTitle className="text-[17px] font-semibold text-[#0f172a]">
            {titre}
          </DialogTitle>
          {etape === "apercu" ? (
            <div className="flex flex-wrap items-center justify-between gap-2 pt-1">
              <div className="flex min-w-0 flex-col gap-0.5">
                <div className="flex min-w-0 items-center gap-2 text-[13px] text-[#334155]">
                  <FileSpreadsheet
                    className="size-4 shrink-0 text-[#2a7f62]"
                    strokeWidth={1.8}
                  />
                  <span className="truncate font-semibold text-[#0f172a]">
                    {fichierNom}
                  </span>
                </div>
                <DialogDescription className="m-0 text-[12.5px] text-[#64748b]">
                  {resume ??
                    `${stats.total} élément(s) à importer — vérifiez la liste ci-dessous.`}
                </DialogDescription>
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
          ) : description ? (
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
                <Upload className="size-8 text-[#64748b]" strokeWidth={1.6} />
                <span className="text-[14px] font-semibold text-[#0f172a]">
                  Glissez-déposez le fichier ici
                </span>
                <span className="text-[12.5px] text-[#64748b]">
                  ou cliquez pour parcourir · .xlsx / .csv
                </span>
              </button>
            </div>
          ) : (
            <div className="flex flex-col gap-3.5">
              <div className="overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-[#e2e8f0] bg-[#f8fafc] px-3 py-2">
                  <p className="m-0 shrink-0 text-[12.5px] font-semibold text-[#0f172a]">
                    Éléments du fichier
                  </p>
                  <div className="flex flex-wrap items-center gap-1.5">
                    {(
                      [
                        {
                          cle: "tous" as const,
                          label: "Éléments",
                          valeur: stats.total,
                          color: "#0f172a",
                          bg: "#fff",
                          border: "#e2e8f0",
                        },
                        {
                          cle: "creer" as const,
                          label: "À créer",
                          valeur: stats.crees,
                          color: "#047857",
                          bg: "#ecfdf5",
                          border: "#a7f3d0",
                        },
                        {
                          cle: "modifier" as const,
                          label: "À modifier",
                          valeur: stats.modifies,
                          color: "#1d4ed8",
                          bg: "#eff6ff",
                          border: "#bfdbfe",
                        },
                        {
                          cle: "erreur" as const,
                          label: "Erreurs",
                          valeur: Math.max(stats.ignores, stats.erreurs),
                          color: "#b91c1c",
                          bg: "#fef2f2",
                          border: "#fecaca",
                        },
                      ] as const
                    ).map((c) => (
                      <button
                        key={c.cle}
                        type="button"
                        onClick={() => setFiltre(c.cle)}
                        className={cn(
                          "inline-flex h-7 items-center gap-1.5 rounded-full border px-2.5 text-[11.5px] font-semibold transition-shadow",
                          filtre === c.cle
                            ? "ring-2 ring-[#2a7f62]/25 shadow-sm"
                            : "hover:brightness-[0.98]",
                        )}
                        style={{
                          background: c.bg,
                          borderColor: c.border,
                          color: c.color,
                        }}
                        title={`Filtrer : ${c.label}`}
                      >
                        <span className="opacity-80">{c.label}</span>
                        <span
                          className="tabular-nums"
                          style={{
                            fontFamily:
                              '"IBM Plex Mono", ui-monospace, monospace',
                          }}
                        >
                          {c.valeur}
                        </span>
                      </button>
                    ))}
                  </div>
                </div>
                <div className="max-h-[min(46vh,440px)] overflow-auto">
                  <table className="w-max min-w-full border-collapse text-left text-[12.5px]">
                    <thead className="sticky top-0 z-[1] bg-[#e3f1ea] text-[#1e6650]">
                      <tr className="border-b border-[#9ecfba]">
                        <th className="sticky left-0 z-[1] bg-[#e3f1ea] px-2.5 py-2 text-center text-[10.5px] font-semibold uppercase tracking-[0.03em]">
                          #
                        </th>
                        {colonnesApercu.map((c) => (
                          <th
                            key={c.cle}
                            className="whitespace-nowrap px-3 py-2 text-[10.5px] font-semibold uppercase tracking-[0.03em]"
                          >
                            {c.libelle}
                          </th>
                        ))}
                      </tr>
                    </thead>
                    <tbody>
                      {lignesFiltrees.length === 0 ? (
                        <tr>
                          <td
                            colSpan={colonnesApercu.length + 1}
                            className="px-4 py-8 text-center text-[13px] text-[#64748b]"
                          >
                            Aucun élément pour ce filtre.
                          </td>
                        </tr>
                      ) : (
                        lignesFiltrees.slice(0, nbAffiche).map((ligne, i) => {
                          const action = String(ligne.action ?? "");
                          const style = styleAction(action);
                          return (
                            <tr
                              key={i}
                              className="border-b border-[#f1f5f9] odd:bg-white even:bg-[#fafbfc]"
                            >
                              <td className="sticky left-0 z-[1] bg-inherit px-2.5 py-1.5 text-center text-[11px] tabular-nums text-[#94a3b8]">
                                {i + 1}
                              </td>
                              {colonnesApercu.map((c) => {
                                const brut = ligne[c.cle];
                                const texte =
                                  brut === null || brut === undefined
                                    ? ""
                                    : String(brut);
                                if (c.cle === "action") {
                                  return (
                                    <td key={c.cle} className="px-3 py-1.5">
                                      <span
                                        className="inline-flex h-[22px] items-center rounded-full border px-2 text-[11px] font-semibold"
                                        style={{
                                          background: style.bg,
                                          color: style.color,
                                          borderColor: style.border,
                                        }}
                                      >
                                        {libelleAction(action)}
                                      </span>
                                    </td>
                                  );
                                }
                                return (
                                  <td
                                    key={c.cle}
                                    className={cn(
                                      "max-w-[280px] truncate whitespace-nowrap px-3 py-1.5",
                                      c.cle === "motif"
                                        ? "text-[#b91c1c]"
                                        : "text-[#0f172a]",
                                      c.cle === "compte" || c.cle === "ordre"
                                        ? "tabular-nums"
                                        : null,
                                    )}
                                    style={
                                      c.cle === "compte"
                                        ? {
                                            fontFamily:
                                              '"IBM Plex Mono", ui-monospace, monospace',
                                          }
                                        : undefined
                                    }
                                    title={texte}
                                  >
                                    {texte || (
                                      <span className="text-[#cbd5e1]">—</span>
                                    )}
                                  </td>
                                );
                              })}
                            </tr>
                          );
                        })
                      )}
                    </tbody>
                  </table>
                </div>
                {lignesFiltrees.length > nbAffiche ? (
                  <p className="m-0 border-t border-[#e2e8f0] bg-[#fafafa] px-3 py-2 text-[12px] text-[#94a3b8]">
                    Aperçu limité aux {nbAffiche} premières lignes (
                    {lignesFiltrees.length.toLocaleString("fr-FR")} au total).
                  </p>
                ) : null}
              </div>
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
              disabled={
                validation ||
                lignes.length === 0 ||
                (stats.crees === 0 &&
                  stats.modifies === 0 &&
                  stats.erreurs === stats.total &&
                  stats.total > 0)
              }
              onClick={() => void valider()}
              className="relative inline-flex h-10 min-w-[168px] items-center justify-center gap-2 overflow-hidden rounded-[10px] px-4 text-[13.5px] font-semibold text-white disabled:opacity-50"
              style={{ background: SOF_VERT }}
              title={
                validation && progression
                  ? `${progression.faits} / ${progression.total} élément(s)`
                  : stats.crees === 0 && stats.modifies === 0
                    ? "Aucun élément valide à importer"
                    : undefined
              }
            >
              {validation && pourcentImport != null ? (
                <span
                  aria-hidden
                  className="pointer-events-none absolute inset-y-0 left-0 bg-white/20 transition-[width] duration-100 ease-linear"
                  style={{ width: `${pourcentImport}%` }}
                />
              ) : null}
              <span className="relative z-[1] inline-flex items-center gap-2">
                {validation ? (
                  <>Import… {pourcentImport ?? 0}&nbsp;%</>
                ) : (
                  <>
                    Valider l&apos;import
                    {stats.crees + stats.modifies > 0
                      ? ` (${stats.crees + stats.modifies})`
                      : ""}
                  </>
                )}
              </span>
            </button>
          ) : null}
        </DialogFooter>
        </div>
      </DialogContent>
    </Dialog>
  );
}
