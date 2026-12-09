import { useRef, useState } from "react";
import { Check, Download, Upload, X } from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import {
  CardShell,
  ChipCol,
  MONO,
  SOF_VERT,
} from "@/portails/Sof/components/SofCards";
import { ModalModeleFichierImport } from "@/portails/Sof/components/imports/ModalModeleFichierImport";
import {
  comparerEntetesModele,
  lireEntetesFichier,
  type ColonneModeleImport,
} from "@/portails/Sof/components/imports/modele-fichier-import";
import {
  apercuImportSource,
  urlModeleImportFormat,
  validerImportSource,
  type ApercuImportApi,
} from "@/portails/Sof/api/imports/imports-formats";

export type ConfigImportDepot = {
  titre: string;
  description: string;
  remplace: string;
  origine: string;
  requeteOracle?: string | null;
  sqlStub?: string | null;
  filtres: Array<[string, string]>;
  colonnes: string[];
  controles: string[];
  note?: string;
  /** Code preset ExtractionRegistry (ex. dc-xrgv) — active l'API commune d'import. */
  sourceCode?: string;
  /** Code format (ex. F2) pour le lien modèle serveur si différent de la réponse aperçu. */
  formatCode?: string;
};

/**
 * Page d'import SOF (dépôt Excel) — branchée sur l'API commune si `sourceCode` est renseigné.
 */
export function SofImportDepotPage({
  config,
  sansEnTete = false,
  sourceCode: sourceCodeProp,
}: {
  config: ConfigImportDepot;
  sansEnTete?: boolean;
  sourceCode?: string;
}) {
  const sourceCode = sourceCodeProp ?? config.sourceCode ?? null;
  const fileRef = useRef<HTMLInputElement>(null);
  const fileObjRef = useRef<File | null>(null);
  const [fichier, setFichier] = useState<string | null>(null);
  const [statut, setStatut] = useState<"manquant" | "chargé" | "reçu">("manquant");
  const [modalModele, setModalModele] = useState(false);
  const [colonnesModele, setColonnesModele] = useState<ColonneModeleImport[]>(
    [],
  );
  const [lectureEnCours, setLectureEnCours] = useState(false);
  const [validationEnCours, setValidationEnCours] = useState(false);
  const [apercuApi, setApercuApi] = useState<ApercuImportApi | null>(null);
  const [formatCode, setFormatCode] = useState<string | null>(
    config.formatCode ?? null,
  );

  function colonnesDepuisApercu(ap: ApercuImportApi): ColonneModeleImport[] {
    return ap.controle.colonnes.map((c) => ({
      attendu: c.attendu,
      trouve: c.trouve ?? null,
      statut: c.statut === "ok" ? "ok" : c.statut === "ko" ? "ko" : "neu",
    }));
  }

  async function onFichier(f: File | null) {
    if (!f) return;
    setLectureEnCours(true);
    fileObjRef.current = f;
    try {
      if (sourceCode) {
        const ap = await apercuImportSource(sourceCode, f);
        setApercuApi(ap);
        setFormatCode(ap.format);
        const colonnes = colonnesDepuisApercu(ap);
        setColonnesModele(colonnes);
        setFichier(f.name);
        setStatut(ap.controle.valide && ap.jeton ? "chargé" : "chargé");
        setModalModele(true);
        if (!ap.controle.valide) {
          toast.error(ap.message);
        } else if (ap.controle.inconnues.length > 0) {
          toast.message(
            `Fichier « ${f.name} » · ${ap.controle.inconnues.length} colonne(s) ignorée(s). ${ap.nb_lignes} ligne(s) · ${ap.montant_total} FCFA.`,
          );
        } else {
          toast.success(
            `Fichier « ${f.name} » · ${ap.nb_lignes} ligne(s) · aperçu prêt.`,
          );
        }
        return;
      }

      let trouves: string[] | null = null;
      try {
        trouves = await lireEntetesFichier(f);
      } catch {
        trouves = null;
      }
      const colonnes = comparerEntetesModele(config.colonnes, trouves);
      setColonnesModele(colonnes);
      setApercuApi(null);
      setFichier(f.name);
      setStatut("chargé");
      setModalModele(true);
      const manquants = colonnes.filter((c) => c.statut === "ko").length;
      if (manquants > 0) {
        toast.message(
          `Fichier « ${f.name} » · ${manquants} en-tête(s) manquant(s) par rapport au modèle.`,
        );
      } else {
        toast.success(
          `Fichier « ${f.name} » conforme au modèle · à valider.`,
        );
      }
    } catch (e) {
      toast.error(
        e instanceof Error ? e.message : "Impossible de lire le fichier.",
      );
    } finally {
      setLectureEnCours(false);
    }
  }

  function annuler() {
    setFichier(null);
    setStatut("manquant");
    setColonnesModele([]);
    setApercuApi(null);
    fileObjRef.current = null;
    if (fileRef.current) fileRef.current.value = "";
    toast.message("Import annulé.");
  }

  async function valider() {
    if (sourceCode && apercuApi?.jeton) {
      setValidationEnCours(true);
      try {
        const res = await validerImportSource(sourceCode, apercuApi.jeton);
        setStatut("reçu");
        const msg =
          typeof res.message === "string"
            ? res.message
            : "Import validé : les données précédentes sont remplacées.";
        toast.success(msg);
      } catch (e) {
        toast.error(
          e instanceof Error ? e.message : "Validation impossible.",
        );
      } finally {
        setValidationEnCours(false);
      }
      return;
    }
    setStatut("reçu");
    toast.success("Import validé : les données précédentes sont remplacées.");
  }

  const peutValider =
    statut === "chargé" &&
    !validationEnCours &&
    (sourceCode
      ? Boolean(apercuApi?.jeton && apercuApi?.controle.valide)
      : !colonnesModele.some((c) => c.statut === "ko"));

  const stTag =
    statut === "reçu"
      ? { l: "Reçu", bg: "#ecfdf5", fg: "#047857" }
      : statut === "chargé"
        ? { l: "À valider", bg: "#fffbeb", fg: "#b45309" }
        : { l: "Manquant", bg: "#fff1f2", fg: "#be123c" };

  const chipSt =
    statut === "manquant"
      ? "neu"
      : colonnesModele.some((c) => c.statut === "ko")
        ? "ko"
        : "ok";

  const actionsDepot =
    statut === "chargé" ? (
      <div className="flex flex-wrap gap-2">
        <button
          type="button"
          onClick={annuler}
          className="inline-flex h-10 items-center gap-1.5 rounded-[10px] border border-[#e2e8f0] bg-white px-3.5 text-sm font-medium text-[#334155]"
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
            background: `linear-gradient(180deg, ${SOF_VERT} 0%, #1e6650 100%)`,
          }}
        >
          <Check className="size-4" />
          {validationEnCours ? "Validation…" : "Valider l'import"}
        </button>
      </div>
    ) : null;

  const codeModele = formatCode ?? config.formatCode;

  return (
    <div className="flex flex-col gap-6">
      {sansEnTete ? (
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div>
            <h2 className="text-[17px] font-semibold text-[#0f172a]">{config.titre}</h2>
            <p className="mt-1 max-w-2xl text-[13px] leading-relaxed text-[#64748b]">
              {config.description}
            </p>
          </div>
          {actionsDepot}
        </div>
      ) : (
        <SofPageHeader
          title={config.titre}
          description={config.description}
          remplace={config.remplace}
          actions={actionsDepot}
        />
      )}

      <div className="grid gap-4 lg:grid-cols-2">
        <CardShell title="Paramètres d'extraction" sub="Pré-remplis à partir de la période">
          <div className="grid gap-2 p-4" style={{ gridTemplateColumns: "180px 1fr" }}>
            {config.filtres.map(([l, v]) => (
              <div key={l} className="contents text-sm">
                <div className="text-[#64748b]">{l}</div>
                <div className="font-medium text-[#0f172a]" style={{ fontFamily: MONO }}>
                  {v}
                </div>
              </div>
            ))}
            <div className="contents text-sm">
              <div className="text-[#64748b]">Origine</div>
              <div className="font-medium text-[#0f172a]">{config.origine}</div>
            </div>
            {sourceCode ? (
              <div className="contents text-sm">
                <div className="text-[#64748b]">Source</div>
                <div className="font-medium text-[#0f172a]" style={{ fontFamily: MONO }}>
                  {sourceCode}
                </div>
              </div>
            ) : null}
            {config.requeteOracle ? (
              <div className="contents text-sm">
                <div className="text-[#64748b]">Requête Oracle</div>
                <div className="font-medium text-[#0f172a]">{config.requeteOracle}</div>
              </div>
            ) : null}
          </div>
          {config.sqlStub ? (
            <p className="border-t border-[#e2e8f0] px-4 py-3 text-[12.5px] leading-relaxed text-[#64748b]">
              Extraction Oracle non validée — stub{" "}
              <span style={{ fontFamily: MONO }} className="text-[#0f172a]">
                {config.sqlStub}
              </span>
              . Le dépôt Excel reste la voie de référence.
            </p>
          ) : null}
          {config.note ? (
            <p className="border-t border-[#e2e8f0] px-4 py-3 text-[12.5px] leading-relaxed text-[#64748b]">
              {config.note}
            </p>
          ) : null}
        </CardShell>

        <CardShell
          title="Contrôles appliqués"
          sub={
            apercuApi
              ? `${apercuApi.nb_lignes} ligne(s) · ${apercuApi.montant_total} FCFA`
              : `${config.colonnes.length} en-têtes attendus`
          }
        >
          <div className="space-y-3 p-4">
            <ul className="m-0 list-disc space-y-1.5 pl-4 text-sm text-[#334155]">
              {config.controles.map((c) => (
                <li key={c}>{c}</li>
              ))}
            </ul>
            <div className="flex flex-wrap gap-1.5">
              {(colonnesModele.length
                ? colonnesModele.map((c) => ({
                    label: c.attendu,
                    st: c.statut,
                  }))
                : config.colonnes.map((cl) => ({
                    label: cl,
                    st: chipSt as "ok" | "ko" | "neu",
                  }))
              ).map((c) => (
                <ChipCol key={c.label} label={c.label} st={c.st} />
              ))}
            </div>
            {apercuApi && apercuApi.anomalies.length > 0 ? (
              <p className="text-[12.5px] text-[#b45309]">
                {apercuApi.anomalies.length} anomalie(s) signalée(s) sur les lignes.
              </p>
            ) : null}
            {codeModele && sourceCode ? (
              <a
                href={urlModeleImportFormat(codeModele)}
                className="inline-flex items-center gap-1.5 text-[12.5px] font-semibold text-[#1e6650] underline-offset-2 hover:underline"
              >
                <Download className="size-3.5" />
                Télécharger le modèle serveur
              </a>
            ) : null}
            {statut !== "manquant" ? (
              <button
                type="button"
                onClick={() => setModalModele(true)}
                className="text-[12.5px] font-semibold text-[#1e6650] underline-offset-2 hover:underline"
              >
                Voir le modèle de fichier
              </button>
            ) : null}
          </div>
        </CardShell>
      </div>

      <CardShell
        title="Dépôt du fichier"
        sub={
          statut === "manquant"
            ? "En attente d'un fichier"
            : `Statut · ${stTag.l}${fichier ? ` · ${fichier}` : ""}`
        }
        headRight={
          <span
            className="rounded-full px-2.5 py-0.5 text-[11px] font-semibold"
            style={{ background: stTag.bg, color: stTag.fg }}
          >
            {stTag.l}
          </span>
        }
      >
        <div className="p-4">
          <input
            ref={fileRef}
            type="file"
            accept=".xlsx,.xls,.csv"
            className="hidden"
            onChange={(e) => {
              const f = e.target.files?.[0] ?? null;
              e.target.value = "";
              void onFichier(f);
            }}
          />
          <button
            type="button"
            disabled={lectureEnCours}
            onClick={() => fileRef.current?.click()}
            className="inline-flex h-[50px] items-center gap-2 rounded-[10px] border border-dashed border-[#cbd5e1] bg-[#f8fafc] px-5 text-sm font-medium text-[#334155] hover:border-[#2a7f62] hover:bg-[#f0f7f4] disabled:opacity-50"
          >
            <Upload className="size-4" style={{ color: SOF_VERT }} />
            {lectureEnCours ? "Lecture du fichier…" : "Choisir un fichier Excel"}
          </button>
        </div>
      </CardShell>

      <ModalModeleFichierImport
        open={modalModele}
        onOpenChange={setModalModele}
        titre={`Modèle · ${config.titre}`}
        fichierNom={fichier}
        colonnes={colonnesModele}
      />
    </div>
  );
}