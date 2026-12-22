import { useMemo, useState, type CSSProperties, type ReactNode } from "react";
import { Link, Navigate, useSearchParams } from "react-router-dom";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import {
  AlertTriangle,
  Check,
  CheckCheck,
  ChevronLeft,
  ChevronRight,
  CircleCheck,
  Loader2,
  Lock,
  Play,
  RotateCcw,
  Search,
} from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { ExportExcel } from "@/portails/Sof/components/export/ExportExcel";
import {
  feuilleDoublonsPetrole,
  feuilleOperationsPetrole,
  feuilleStatuts,
  feuilleTransfertsPetrole,
  nomFichier,
  toutesLesLignes,
} from "@/portails/Sof/lib/export-recettes";
import {
  SofChargement,
  SOF_CHARGEMENT_DONNEES,
} from "@/portails/Sof/components/SofTableChargement";
import { SofUniteSeg } from "@/portails/Sof/components/SofUniteSeg";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/shared/components/ui/dialog";
import { GespofLoader } from "@/shared/components/GespofLoader";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import { useExtractionAutomatique, useSuiviExtraction } from "@/portails/Sof/hooks/useExtractionMois";
import { SansExtraction } from "@/portails/Sof/components/traitement-recettes/elements";
import { useAuth } from "@/shared/hooks/use-auth";
import { ErreurApi } from "@/shared/lib/api";
import { cn } from "@/shared/lib/utils";
import { formaterSelonUnite, libelleUniteCourt, UNITE_MONTANT_DEFAUT, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import type { ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import {
  clesTraitementPetrole,
  lireOperationsPetrole,
  optionsOperationsPetrole,
  optionsSynthesePetrole,
  useCloturerPetroleMutation,
  useDeciderPetroleMutation,
  useExtrairePetroleMutation,
  type AlertePetrole,
  type DecisionPetrole,
  type FiltresOperationsPetrole,
  type OperationPetrole,
  type PageOperationsPetrole,
  type PaiementOpBeac,
  type StatutOperationPetrole,
  type SynthesePetrole,
} from "@/portails/Sof/api/recettes/traitement-petrole";
import {
  apiReferentielPetrole,
  clesReferentielPetrole,
} from "@/portails/Sof/api/referentiels/referentielPetrole";

/**
 * Recettes pétrolières › Traitement du mois.
 * Réunit « Qualification des transferts (1812-201) » (onglet Transferts à qualifier) et
 * « Consolidation par type » (onglet Synthèse). Le RD Model et le contrôle OP BEAC ont leur
 * page (RdModelPetrole.tsx). Période = plage de la barre du haut.
 */

type Onglet = "synthese" | "transferts" | "operations" | "doublons";

/** RD Model et Contrôle OP BEAC ont leur propre page (anciens onglets de celle-ci). */
const CHEMIN_RD_MODEL = "/sof/recettes/petrolieres/rd-model";
const ONGLETS_DEPLACES = ["rd-model", "controle-beac"];

const ONGLETS: Array<{ id: Onglet; libelle: string }> = [
  { id: "synthese", libelle: "Synthèse" },
  { id: "transferts", libelle: "Transferts à qualifier" },
  { id: "operations", libelle: "Opérations" },
  { id: "doublons", libelle: "Doublons 18 / 47" },
];

const PAR_PAGE = [10, 25, 50, 100] as const;
const SOF_VERT = "#2a7f62";
const BOUTON =
  "inline-flex h-[38px] items-center gap-2 rounded-md border border-[#cbd5e1] bg-white px-3.5 text-[13.5px] font-semibold text-[#0f172a] hover:brightness-95 disabled:cursor-not-allowed disabled:opacity-50";
const BOUTON_VERT =
  "inline-flex h-[38px] items-center gap-2 rounded-md px-3.5 text-[13.5px] font-semibold text-white hover:brightness-95 disabled:cursor-not-allowed disabled:opacity-50";
const PETIT_BOUTON =
  "inline-flex h-7 items-center gap-1 whitespace-nowrap rounded-[5px] border border-[#cbd5e1] bg-white px-2.5 text-[12px] font-semibold text-[#334155] hover:bg-[#f1f5f9] disabled:cursor-not-allowed disabled:opacity-50";
const CHAMP =
  "h-[34px] rounded-md border border-[#cbd5e1] bg-white px-2.5 text-[13px] text-[#0f172a] outline-none focus:border-[#2a7f62]";
const MONO = { fontFamily: '"IBM Plex Mono", ui-monospace, monospace', fontVariantNumeric: "tabular-nums" } as const;
/** Contenu dialog : largeur adaptée (écrase le sm:max-w-sm du composant générique). */
const DIALOG_CONTENU =
  "flex max-h-[calc(100dvh-2rem)] w-full max-w-[calc(100%-2rem)] flex-col gap-0 overflow-hidden p-0 sm:max-w-[min(720px,calc(100vw-2rem))]";
const DIALOG_CORPS = "min-h-0 flex-1 space-y-4 overflow-y-auto p-4";
/** Pied : léger padding, sans le p-4 / fond muted du footer générique. */
const DIALOG_PIED =
  "m-0 gap-2 rounded-none border-t border-[#e2e8f0] bg-transparent px-4 py-3 sm:justify-end";
/** Norme tableaux SOF : en-tête sidebar, bordures, hover. */
const TABLE_CLS = "w-full border-separate text-[13px] text-[#0f172a]";
const TABLE_STYLE = { borderSpacing: 0 } as const;
const THEAD_TR = "bg-[#1e6650] text-[11px] font-semibold tracking-[0.04em] text-white uppercase";
const TH_CLS = "border border-[#14533f] bg-[#1e6650] px-2.5 py-2";
const TD_CLS = "border border-[#cbd5e1] px-2.5 py-1.5 align-middle";
const LIGNE_HOVER_CLS =
  "[&>td]:bg-[var(--rd-fond)] hover:[&>td]:bg-[var(--rd-hover)] [&>td]:transition-colors";
const LIGNE_HOVER_STYLE = {
  ["--rd-fond" as string]: "#ffffff",
  ["--rd-hover" as string]: "#f8fafc",
} as CSSProperties;

const COULEURS_STATUT: Record<StatutOperationPetrole, { fond: string; texte: string }> = {
  RETENUE: { fond: "#ecfdf5", texte: "#047857" },
  QUALIFIEE: { fond: "#e3f1ea", texte: "#1e6650" },
  A_QUALIFIER: { fond: "#fffbeb", texte: "#b45309" },
  HORS_COUPLE: { fond: "#fff1f2", texte: "#be123c" },
  ECARTEE_NON_PETROLIERE: { fond: "#f1f5f9", texte: "#475569" },
  ECARTEE_NON_QUALIFIEE: { fond: "#f1f5f9", texte: "#475569" },
  ECARTEE_DOUBLON: { fond: "#f1f5f9", texte: "#475569" },
  ECARTEE_MOTIF: { fond: "#f1f5f9", texte: "#475569" },
};

const FILTRES_INITIAUX: FiltresOperationsPetrole = { page: 1, par_page: 25 };

function dateFr(iso: string | null | undefined): string {
  if (!iso) return "—";
  const [a, m, j] = iso.slice(0, 10).split("-");
  return `${j}/${m}/${a}`;
}

function dateHeureFr(iso: string | null | undefined): string {
  if (!iso) return "—";
  const d = new Date(iso);
  return Number.isNaN(d.getTime())
    ? "—"
    : d.toLocaleString("fr-FR", { dateStyle: "short", timeStyle: "short" });
}

function messageErreur(e: unknown): string {
  const brut = e instanceof Error ? e.message : "Opération impossible.";
  if (/ORA-12170|TCP connect timeout|Cannot connect/i.test(brut)) {
    return "Connexion à Oracle impossible (délai dépassé). Vérifiez le réseau vers l’esclave SGP, puis relancez l’extraction.";
  }
  return brut;
}

function erreursChamps(e: unknown): Record<string, string> {
  const erreurs = e instanceof ErreurApi ? e.corps?.erreurs : undefined;
  return erreurs && typeof erreurs === "object" ? (erreurs as Record<string, string>) : {};
}

export default function TraitementPetrole() {
  const contexte = useContexteRequetesSof();
  const { hasAnyRole } = useAuth();
  const estChef = hasAnyRole(["CHEF_SOF"]);
  const [parametres, setParametres] = useSearchParams();
  const onglet: Onglet = ONGLETS.some((o) => o.id === parametres.get("onglet"))
    ? (parametres.get("onglet") as Onglet)
    : "synthese";
  const [unite, setUnite] = useState<UniteMontant>(UNITE_MONTANT_DEFAUT);
  const [filtresOperations, setFiltresOperations] = useState<FiltresOperationsPetrole>(FILTRES_INITIAUX);
  const suivi = useSuiviExtraction("petrole", contexte);
  const [confirmerCloture, setConfirmerCloture] = useState(false);

  const synthese = useQuery(optionsSynthesePetrole(contexte));
  const execution = synthese.data?.execution ?? null;
  const modifiable = estChef && execution !== null && execution.statut === "OUVERTE";

  const extraire = useExtrairePetroleMutation(contexte, suivi.surProgression);
  const cloturer = useCloturerPetroleMutation(contexte);

  function changerOnglet(id: Onglet) {
    const p = new URLSearchParams(parametres);
    p.set("onglet", id);
    setParametres(p, { replace: true });
  }

  function voirOperations(filtres: Partial<FiltresOperationsPetrole>) {
    setFiltresOperations({ ...FILTRES_INITIAUX, ...filtres });
    changerOnglet("operations");
  }

  function lancerExtraction() {
    return suivi.executer(
      () => extraire.mutateAsync(),
      (res) => {
        const e = res.extraction;
        toast.success(
          e
            ? `${e.operations.toLocaleString("fr-FR")} opération(s) extraite(s), ${e.paiements_op_beac} paiement(s) OP BEAC · décisions conservées.`
            : "Extraction terminée.",
        );
      },
    );
  }

  // Rien dans PostgreSQL pour cette période : charger depuis Oracle, sans attendre un clic.
  const raisonSansExtraction = useExtractionAutomatique({
    domaine: "petrole",
    contexte,
    aCharger: estChef && synthese.isSuccess && execution === null,
    lancer: () => void lancerExtraction(),
  });

  async function lancerCloture() {
    try {
      await cloturer.mutateAsync();
      toast.success("Période clôturée.");
      setConfirmerCloture(false);
    } catch (e) {
      toast.error(messageErreur(e));
    }
  }

  const description = (
    <>
      Du {dateFr(contexte.debut)} au {dateFr(contexte.fin)} : extraction, qualification des transferts,
      <br />
      contrôles, consolidation et report dans la SROT.
    </>
  );

  const lireExport = (filtres: Partial<FiltresOperationsPetrole>, max?: number, signal?: AbortSignal) =>
    toutesLesLignes((page, par_page) => lireOperationsPetrole(contexte, { ...filtres, page, par_page }, { signal }), max);

  /** Opérations de chaque statut, sauf « non pétrolière » (des dizaines de milliers de lignes par mois). */
  async function lireOperationsExport(max?: number, signal?: AbortSignal): Promise<OperationPetrole[]> {
    const lignes: OperationPetrole[] = [];
    for (const s of synthese.data?.statuts ?? []) {
      if (s.nombre === 0 || s.statut === "ECARTEE_NON_PETROLIERE") continue;
      lignes.push(...(await lireExport({ statut: s.statut }, max, signal)));
      if (max !== undefined && lignes.length >= max) return lignes.slice(0, max);
    }
    return lignes;
  }

  const cleExport = clesTraitementPetrole.synthese(contexte);
  const boutonExport = (
    <ExportExcel
      titre="Traitement des recettes pétrolières"
      fichier={nomFichier("Traitement-Petrole", contexte)}
      disabled={!execution || extraire.isPending}
      note="Montants en FCFA. Les opérations écartées comme non pétrolières ne figurent que dans la synthèse."
      feuilles={
        synthese.data
          ? [
              { id: "synthese", libelle: "Synthèse", lignes: () => feuilleStatuts(synthese.data) },
              {
                id: "transferts",
                libelle: "Transferts à qualifier",
                cle: cleExport,
                charger: async (max, signal) =>
                  feuilleTransfertsPetrole(await lireExport({ vue: "transferts", statut: "A_QUALIFIER" }, max, signal)),
              },
              {
                id: "operations",
                libelle: "Opérations",
                cle: cleExport,
                charger: async (max, signal) => feuilleOperationsPetrole(await lireOperationsExport(max, signal)),
              },
              {
                id: "doublons",
                libelle: "Doublons 18-47",
                cle: cleExport,
                charger: async (max, signal) => feuilleDoublonsPetrole(await lireExport({ vue: "doublons" }, max, signal)),
              },
            ]
          : []
      }
    />
  );

  const actions = estChef ? (
    <div className="flex flex-wrap gap-2">
      {boutonExport}
      <button
        type="button"
        className={BOUTON_VERT}
        style={{ background: SOF_VERT }}
        disabled={extraire.isPending || execution?.statut === "CLOTUREE" || !contexte.debut}
        onClick={() => void lancerExtraction()}
      >
        {extraire.isPending ? <Loader2 size={16} className="animate-spin" /> : execution ? <RotateCcw size={16} /> : <Play size={16} />}
        {execution ? "Relancer" : "Extraire"}
      </button>
      <button
        type="button"
        className={BOUTON}
        disabled={!modifiable || extraire.isPending}
        onClick={() => setConfirmerCloture(true)}
      >
        <Lock size={16} />
        Clôturer
      </button>
    </div>
  ) : (
    boutonExport
  );

  const barreOnglets = (
    <div className="flex flex-wrap items-center justify-between gap-3">
      <div
        className="flex flex-wrap gap-1.5 rounded-lg border border-[#e2e8f0] bg-white p-1.5"
        role="tablist"
        aria-label="Traitement des recettes pétrolières"
      >
        {ONGLETS.map((o) => (
          <button
            key={o.id}
            type="button"
            role="tab"
            aria-selected={o.id === onglet}
            onClick={() => changerOnglet(o.id)}
            className={cn(
              "h-[34px] rounded-md px-3.5 text-[13px] font-semibold transition-colors",
              o.id === onglet ? "bg-[#1e6650] text-white" : "text-[#334155] hover:bg-[#e3f1ea] hover:text-[#1e6650]",
            )}
          >
            {o.libelle}
          </button>
        ))}
      </div>
      <SofUniteSeg value={unite} onChange={setUnite} />
    </div>
  );

  const ancienOnglet = parametres.get("onglet") ?? "";

  return (
    <div className="flex flex-col gap-[18px]">
      {ONGLETS_DEPLACES.includes(ancienOnglet) ? <Navigate to={`${CHEMIN_RD_MODEL}?onglet=${ancienOnglet}`} replace /> : null}
      <SofPageHeader title="Traitement du mois" description={description} actions={actions} onglets={barreOnglets} />

      <BandeauExecution synthese={synthese.data} progression={suivi.progression} erreur={suivi.erreur} />

      <div role="tabpanel">
        {synthese.isPending ? (
          <Chargement />
        ) : synthese.isError ? (
          <Vide>{messageErreur(synthese.error)}</Vide>
        ) : !execution ? (
          <SansExtraction message={synthese.data.message} chargement={suivi.progression !== null} estChef={estChef} raison={raisonSansExtraction} />
        ) : onglet === "synthese" ? (
          <OngletSynthese
            synthese={synthese.data}
            unite={unite}
            modifiable={modifiable}
            contexte={contexte}
            onOnglet={changerOnglet}
            onOperations={voirOperations}
          />
        ) : onglet === "transferts" ? (
          <OngletTransferts contexte={contexte} unite={unite} modifiable={modifiable} />
        ) : onglet === "operations" ? (
          <OngletOperations
            contexte={contexte}
            unite={unite}
            modifiable={modifiable}
            filtres={filtresOperations}
            onFiltres={setFiltresOperations}
          />
        ) : (
          <OngletDoublons contexte={contexte} unite={unite} modifiable={modifiable} />
        )}
      </div>

      <Dialog open={confirmerCloture} onOpenChange={setConfirmerCloture}>
        <DialogContent className={DIALOG_CONTENU}>
          <div className={DIALOG_CORPS}>
            <DialogHeader>
              <DialogTitle>Clôturer la période ?</DialogTitle>
              <DialogDescription>
                Les transferts encore à qualifier seront écartés avec le motif « non qualifiée à la clôture ».
                La période ne pourra plus être relancée ni modifiée.
              </DialogDescription>
            </DialogHeader>
          </div>
          <DialogFooter className={DIALOG_PIED}>
            <button type="button" className={BOUTON} onClick={() => setConfirmerCloture(false)}>
              Annuler
            </button>
            <button
              type="button"
              className={BOUTON_VERT}
              style={{ background: SOF_VERT }}
              disabled={cloturer.isPending}
              onClick={() => void lancerCloture()}
            >
              {cloturer.isPending ? <Loader2 size={16} className="animate-spin" /> : <Lock size={16} />}
              Clôturer
            </button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}

// ------------------------------------------------------------------ éléments communs

function Chargement({ compact = false }: { compact?: boolean }) {
  return (
    <SofChargement
      message={SOF_CHARGEMENT_DONNEES}
      compact={compact}
      minHeight={compact ? 160 : undefined}
      className="rounded-lg border border-[#e2e8f0] bg-white"
    />
  );
}

function Vide({ children }: { children: ReactNode }) {
  return (
    <div className="rounded-lg border border-[#e2e8f0] bg-white px-4 py-10 text-center text-[13.5px] text-[#64748b]">
      {children}
    </div>
  );
}

function Section({ titre, sousTitre, outils, children }: { titre: string; sousTitre?: ReactNode; outils?: ReactNode; children: ReactNode }) {
  return (
    <section className="min-w-0 overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
      <div className="flex flex-wrap items-end justify-between gap-x-4 gap-y-3 border-b border-[#e2e8f0]" style={{ padding: "12px 16px" }}>
        <div className="flex min-w-0 flex-col gap-0.5">
          <span className="text-[15px] font-semibold text-[#0f172a]">{titre}</span>
          {sousTitre ? <span className="text-[12.5px] text-[#64748b]">{sousTitre}</span> : null}
        </div>
        {outils ? <div className="ml-auto flex flex-wrap items-end gap-x-3 gap-y-2">{outils}</div> : null}
      </div>
      {children}
    </section>
  );
}

function BadgeStatut({ statut, libelle }: { statut: StatutOperationPetrole; libelle: string }) {
  const c = COULEURS_STATUT[statut];
  return (
    <span
      className="inline-flex h-[22px] items-center whitespace-nowrap rounded-full px-2 text-[11.5px] font-semibold"
      style={{ background: c.fond, color: c.texte }}
    >
      {libelle}
    </span>
  );
}

function BadgeScore({ score }: { score: number | null }) {
  if (score == null) return null;
  const couleur = score >= 100 ? "#047857" : score >= 70 ? "#1e6650" : "#b45309";
  return (
    <span className="inline-flex h-[20px] items-center rounded-full px-1.5 text-[11px] font-bold" style={{ background: "#f1f5f9", color: couleur }}>
      {score}
    </span>
  );
}

function BandeauExecution({
  synthese,
  progression,
  erreur,
}: {
  synthese: SynthesePetrole | undefined;
  progression: string | null;
  erreur: string | null;
}) {
  if (progression) {
    return (
      <div
        className="flex flex-col items-center gap-2 rounded-lg border border-[#bfdccf] bg-[#f0f7f4] px-4 py-4"
        aria-busy="true"
        aria-live="polite"
      >
        <GespofLoader taille="sm" message={progression} />
        <p className="max-w-[min(100%,420px)] text-center text-[12.5px] text-[#475569]">
          L’extraction de tous les comptes du référentiel peut prendre plusieurs minutes.
        </p>
      </div>
    );
  }
  if (erreur) {
    return (
      <div role="alert" className="rounded-lg border border-[#fca5a5] bg-[#fef2f2] px-4 py-3">
        <p className="text-[13.5px] font-semibold text-[#991b1b]">Extraction impossible</p>
        <p className="mt-1 text-[12.5px] leading-relaxed text-[#b91c1c]">{erreur}</p>
      </div>
    );
  }
  const e = synthese?.execution;
  if (!e) return null;
  return (
    <div className="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-lg border border-[#e2e8f0] bg-white px-4 py-2.5 text-[12.5px] text-[#475569]">
      <span className="font-semibold text-[#0f172a]">
        {e.statut === "CLOTUREE" ? <Lock size={13} className="mr-1 inline" /> : null}
        Période {e.statut_libelle.toLowerCase()}
      </span>
      <span>
        Extraite le {dateHeureFr(e.extrait_le)}
        {e.extrait_par ? ` par ${e.extrait_par}` : ""}
      </span>
      {e.statut === "CLOTUREE" ? (
        <span>
          Clôturée le {dateHeureFr(e.cloture_le)}
          {e.cloture_par ? ` par ${e.cloture_par}` : ""}
        </span>
      ) : null}
      <span>{e.paiements_op_beac} paiement(s) OP BEAC</span>
    </div>
  );
}

function Pagination({
  page,
  pages,
  total,
  parPage,
  chargement,
  onPage,
  onParPage,
  libelleTotal = "opération(s)",
}: {
  page: number;
  pages: number;
  total: number;
  parPage: number;
  chargement: boolean;
  onPage: (p: number) => void;
  onParPage: (n: number) => void;
  libelleTotal?: string;
}) {
  return (
    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-[#e2e8f0] bg-[#f8fafc] px-4 py-2.5 text-[13px] text-[#475569]">
      <span>
        {total.toLocaleString("fr-FR")} {libelleTotal}
      </span>
      <div className="flex items-center gap-2.5">
        <label className="flex items-center gap-1.5">
          Par page
          <select aria-label={`${libelleTotal} par page`} className={CHAMP} value={parPage} onChange={(e) => onParPage(Number(e.target.value))}>
            {PAR_PAGE.map((n) => (
              <option key={n} value={n}>
                {n}
              </option>
            ))}
          </select>
        </label>
        <button type="button" aria-label="Page précédente" disabled={page <= 1 || chargement} onClick={() => onPage(page - 1)} className="grid size-8 place-items-center rounded-md border border-[#cbd5e1] bg-white disabled:opacity-40">
          <ChevronLeft size={16} />
        </button>
        <span className="min-w-[96px] text-center">
          Page {pages === 0 ? 0 : page} / {pages}
        </span>
        <button type="button" aria-label="Page suivante" disabled={page >= pages || chargement} onClick={() => onPage(page + 1)} className="grid size-8 place-items-center rounded-md border border-[#cbd5e1] bg-white disabled:opacity-40">
          <ChevronRight size={16} />
        </button>
      </div>
    </div>
  );
}

type Colonne<T> = {
  titre: string;
  droite?: boolean;
  largeur: string;
  /** Empêche le texte de la cellule d’être tronqué (retour à la ligne). */
  wrap?: boolean;
  rendu: (l: T) => ReactNode;
};

function Tableau<T extends { id: number }>({
  colonnes,
  lignes,
  vide,
  largeurMin = 960,
  onLigne,
}: {
  colonnes: Colonne<T>[];
  lignes: T[];
  vide: string;
  largeurMin?: number;
  onLigne?: (l: T) => void;
}) {
  return (
    <div className="overflow-x-auto">
      <table className={TABLE_CLS} style={{ ...TABLE_STYLE, minWidth: largeurMin }}>
        <thead>
          <tr className={THEAD_TR}>
            {colonnes.map((c, i) => (
              <th
                key={`${c.titre}-${i}`}
                className={cn(TH_CLS, c.droite ? "text-right" : "text-left")}
                style={c.largeur.includes("minmax") ? undefined : { width: c.largeur, minWidth: c.largeur }}
              >
                {c.titre}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {lignes.length === 0 ? (
            <tr>
              <td colSpan={colonnes.length} className={cn(TD_CLS, "px-4 py-8 text-center text-[13.5px] text-[#64748b]")}>
                {vide}
              </td>
            </tr>
          ) : (
            lignes.map((l) => (
              <tr
                key={l.id}
                role={onLigne ? "button" : undefined}
                tabIndex={onLigne ? 0 : undefined}
                className={cn(
                  LIGNE_HOVER_CLS,
                  "min-h-[44px]",
                  onLigne && "cursor-pointer focus-visible:outline-none focus-visible:[&>td]:bg-[#f8fafc]",
                )}
                style={LIGNE_HOVER_STYLE}
                onClick={onLigne ? () => onLigne(l) : undefined}
                onKeyDown={
                  onLigne
                    ? (e) => {
                        if (e.key === "Enter" || e.key === " ") {
                          e.preventDefault();
                          onLigne(l);
                        }
                      }
                    : undefined
                }
              >
                {colonnes.map((c, i) => (
                  <td
                    key={i}
                    className={cn(
                      TD_CLS,
                      "min-w-0",
                      c.wrap ? "whitespace-normal" : null,
                      c.droite && "text-right",
                    )}
                  >
                    {c.rendu(l)}
                  </td>
                ))}
              </tr>
            ))
          )}
        </tbody>
      </table>
    </div>
  );
}

function Recherche({ valeur, onChange, placeholder }: { valeur: string; onChange: (v: string) => void; placeholder: string }) {
  return (
    <label className="relative flex items-center">
      <Search size={14} className="pointer-events-none absolute left-2.5 text-[#94a3b8]" />
      <input
        type="search"
        aria-label="Rechercher"
        className={cn(CHAMP, "w-[240px] pl-8")}
        placeholder={placeholder}
        value={valeur}
        onChange={(e) => onChange(e.target.value)}
      />
    </label>
  );
}

function Liste({ libelle, valeur, options, onChange, tous = "Tous" }: { libelle: string; valeur: string; options: Array<{ valeur: string; libelle: string }>; onChange: (v: string) => void; tous?: string }) {
  return (
    <label className="flex flex-col gap-1 text-[11px] font-semibold tracking-[0.05em] text-[#64748b] uppercase">
      {libelle}
      <select aria-label={libelle} className={cn(CHAMP, "max-w-[220px] normal-case tracking-normal")} value={valeur} onChange={(e) => onChange(e.target.value)}>
        <option value="">{tous}</option>
        {options.map((o) => (
          <option key={o.valeur} value={o.valeur}>
            {o.libelle}
          </option>
        ))}
      </select>
    </label>
  );
}

/** Tiers et société : la société pétrolière retenue si elle existe, sinon le tiers Oracle. */
function TiersSociete({ l, entier = false }: { l: OperationPetrole; entier?: boolean }) {
  return (
    <div className={cn("flex min-w-0 flex-col", entier && "gap-0.5")}>
      <span className={cn("font-medium", entier ? "break-words whitespace-normal" : "truncate")}>
        {l.societe ?? l.tiers ?? "—"}
      </span>
      <span className={cn("text-[11.5px] text-[#64748b]", entier ? "break-words whitespace-normal" : "truncate")}>
        {l.matricule ? `Matricule ${l.matricule}` : "Sans matricule"}
        {l.societe && l.tiers && l.tiers !== l.societe ? ` · ${l.tiers}` : ""}
      </span>
    </div>
  );
}

// ------------------------------------------------------------------ dialogues

/** Création d’un couple compte × nature depuis une alerte hors couple (même formulaire que le référentiel). */
function DialogAjouterCouple({ alerte, onFermer }: { alerte: AlertePetrole; onFermer: () => void }) {
  const queryClient = useQueryClient();
  const options = useQuery({
    queryKey: clesReferentielPetrole.options(),
    queryFn: ({ signal }) => apiReferentielPetrole.options(signal),
  });
  const [role, setRole] = useState<"transfert" | "recette">("recette");
  const [compte, setCompte] = useState(alerte.compte ?? "");
  const [nature, setNature] = useState(alerte.nature ?? "");
  const [fichier, setFichier] = useState("");
  const [libelle, setLibelle] = useState("");
  const [type, setType] = useState("");
  const [enCours, setEnCours] = useState(false);
  const [erreurs, setErreurs] = useState<Record<string, string>>({});
  const [erreurGenerale, setErreurGenerale] = useState<string | null>(null);

  const typesRecettes = (options.data?.types ?? []).filter((t) => t.actif && t.code !== "TRANSFERT");

  async function enregistrer() {
    const manquants: Record<string, string> = {};
    if (compte.trim() === "") manquants.compte = "Compte : champ obligatoire.";
    if (libelle.trim() === "") manquants.libelle = "Libellé : champ obligatoire.";
    if (role === "recette" && type.trim() === "") manquants.type = "Type de recette : champ obligatoire.";
    if (Object.keys(manquants).length > 0) {
      setErreurs(manquants);
      return;
    }
    setEnCours(true);
    setErreurs({});
    setErreurGenerale(null);
    try {
      await apiReferentielPetrole.creer("comptes", {
        compte: compte.trim(),
        nature: nature.trim(),
        fichier: fichier.trim(),
        libelle: libelle.trim(),
        type: role === "transfert" ? "TRANSFERT" : type,
      });
      toast.success("Compte ajouté. Relancez le traitement pour requalifier les opérations.");
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: clesReferentielPetrole.racine }),
        queryClient.invalidateQueries({ queryKey: clesTraitementPetrole.racine }),
      ]);
      onFermer();
    } catch (e) {
      const champs = erreursChamps(e);
      setErreurs(champs);
      if (Object.keys(champs).length === 0) setErreurGenerale(messageErreur(e));
    } finally {
      setEnCours(false);
    }
  }

  const champ = (props: {
    id: string;
    libelle: string;
    requis?: boolean;
    aide?: string;
    pleineLargeur?: boolean;
    children: ReactNode;
  }) => (
    <label className={cn("flex flex-col gap-1 text-[13px] font-semibold text-[#334155]", props.pleineLargeur && "sm:col-span-2")}>
      <span>
        {props.libelle}
        {props.requis ? " *" : ""}
      </span>
      {props.children}
      {props.aide ? <span className="text-[12px] font-normal text-[#64748b]">{props.aide}</span> : null}
      {erreurs[props.id] ? <span className="text-[12px] font-normal text-[#be123c]">{erreurs[props.id]}</span> : null}
    </label>
  );

  return (
    <Dialog open onOpenChange={(o) => (o || enCours ? null : onFermer())}>
      <DialogContent className="gap-1.5 p-5 sm:max-w-[620px]">
        <DialogHeader className="gap-0.5 space-y-0">
          <DialogTitle>Nouveau compte</DialogTitle>
          <DialogDescription className="text-[12.5px]">Les champs marqués * sont obligatoires.</DialogDescription>
        </DialogHeader>
        <form
          className="grid grid-cols-1 gap-x-4 gap-y-2.5 sm:grid-cols-2"
          onSubmit={(e) => {
            e.preventDefault();
            void enregistrer();
          }}
        >
          {champ({
            id: "compte",
            libelle: "Compte",
            requis: true,
            children: (
              <input
                aria-label="Compte"
                className={cn(CHAMP, "w-full font-normal", erreurs.compte && "border-[#dc2626]")}
                style={MONO}
                placeholder="9999-999"
                value={compte}
                onChange={(e) => setCompte(e.target.value)}
              />
            ),
          })}
          {champ({
            id: "nature",
            libelle: "Nature",
            aide: "Vide = toutes les natures.",
            children: (
              <input
                aria-label="Nature"
                className={cn(CHAMP, "w-full font-normal", erreurs.nature && "border-[#dc2626]")}
                style={MONO}
                placeholder="Toutes"
                value={nature}
                onChange={(e) => setNature(e.target.value)}
              />
            ),
          })}
          {champ({
            id: "fichier",
            libelle: "Fichier",
            aide: "Vide = compte[-nature] calculé automatiquement.",
            children: (
              <input
                aria-label="Fichier"
                className={cn(CHAMP, "w-full font-normal", erreurs.fichier && "border-[#dc2626]")}
                style={MONO}
                placeholder="compte-nature"
                value={fichier}
                onChange={(e) => setFichier(e.target.value)}
              />
            ),
          })}
          {champ({
            id: "role",
            libelle: "Type de compte",
            requis: true,
            aide: "Compte transfert = à qualifier. Autre compte = type SROT.",
            children: (
              <select
                aria-label="Type de compte"
                className={cn(CHAMP, "w-full font-normal", erreurs.role && "border-[#dc2626]")}
                value={role}
                onChange={(e) => {
                  const r = e.target.value as "transfert" | "recette";
                  setRole(r);
                  if (r === "transfert") setType("TRANSFERT");
                  else if (type === "TRANSFERT") setType("");
                }}
              >
                <option value="recette">Autre compte</option>
                <option value="transfert">Compte transfert</option>
              </select>
            ),
          })}
          {champ({
            id: "libelle",
            libelle: "Libellé",
            requis: true,
            pleineLargeur: true,
            children: (
              <input
                aria-label="Libellé"
                className={cn(CHAMP, "w-full font-normal", erreurs.libelle && "border-[#dc2626]")}
                value={libelle}
                onChange={(e) => setLibelle(e.target.value)}
              />
            ),
          })}
          {role === "recette"
            ? champ({
                id: "type",
                libelle: "Type de recette",
                requis: true,
                pleineLargeur: true,
                aide: "Le type donne la ligne SROT du compte.",
                children: (
                  <select
                    aria-label="Type de recette"
                    className={cn(CHAMP, "w-full font-normal", erreurs.type && "border-[#dc2626]")}
                    value={type}
                    onChange={(e) => setType(e.target.value)}
                    disabled={options.isPending}
                  >
                    <option value="">Choisir…</option>
                    {typesRecettes.map((t) => (
                      <option key={t.code} value={t.code}>
                        {t.libelle}
                      </option>
                    ))}
                  </select>
                ),
              })
            : null}
          {erreurGenerale ? (
            <p className="m-0 rounded-md border border-[#fecaca] bg-[#fef2f2] px-3 py-2 text-[13px] text-[#b91c1c] sm:col-span-2">{erreurGenerale}</p>
          ) : null}
          <DialogFooter className="col-span-full mt-0 gap-2 rounded-none border-t border-[#e2e8f0] bg-transparent p-0 pt-2 sm:justify-end">
            <button type="button" className={BOUTON} onClick={onFermer} disabled={enCours}>
              Annuler
            </button>
            <button
              type="submit"
              disabled={enCours || options.isPending}
              className="inline-flex h-[38px] items-center gap-2 rounded-md px-4 text-[13.5px] font-semibold text-white hover:brightness-95 disabled:opacity-60"
              style={{ background: SOF_VERT, border: `1px solid ${SOF_VERT}` }}
            >
              {enCours ? <Loader2 size={16} className="animate-spin" /> : null}
              {enCours ? "Enregistrement…" : "Enregistrer"}
            </button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}

function DialogMotif({
  titre,
  description,
  ouvert,
  enCours,
  erreur,
  onFermer,
  onValider,
}: {
  titre: string;
  description: string;
  ouvert: boolean;
  enCours: boolean;
  erreur?: string;
  onFermer: () => void;
  onValider: (motif: string) => void;
}) {
  const [motif, setMotif] = useState("");
  return (
    <Dialog open={ouvert} onOpenChange={(o) => (o ? null : onFermer())}>
      <DialogContent className={DIALOG_CONTENU}>
        <div className={DIALOG_CORPS}>
          <DialogHeader>
            <DialogTitle>{titre}</DialogTitle>
            <DialogDescription>{description}</DialogDescription>
          </DialogHeader>
          <label className="flex flex-col gap-1.5 text-[13px] font-semibold text-[#334155]">
            Motif (obligatoire)
            <textarea
              aria-label="Motif"
              className="min-h-[90px] w-full rounded-md border border-[#cbd5e1] p-2.5 text-[13px] font-normal outline-none focus:border-[#2a7f62]"
              maxLength={500}
              value={motif}
              onChange={(e) => setMotif(e.target.value)}
            />
          </label>
          {erreur ? <p className="text-[12.5px] text-[#be123c]">{erreur}</p> : null}
        </div>
        <DialogFooter className={DIALOG_PIED}>
          <button type="button" className={BOUTON} onClick={onFermer}>
            Annuler
          </button>
          <button
            type="button"
            className={BOUTON_VERT}
            style={{ background: SOF_VERT }}
            disabled={enCours || motif.trim() === ""}
            onClick={() => onValider(motif.trim())}
          >
            {enCours ? <Loader2 size={16} className="animate-spin" /> : null}
            Écarter
          </button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

function DetailChamp({ libelle, children }: { libelle: string; children: ReactNode }) {
  return (
    <div className="flex flex-col gap-0.5">
      <span className="text-[11px] font-semibold tracking-[0.05em] text-[#64748b] uppercase">{libelle}</span>
      <div className="min-w-0 text-[13.5px] text-[#0f172a]">{children}</div>
    </div>
  );
}

/** Détail d’un transfert / opération (lecture seule). */
function DialogDetailOperationPetrole({
  ligne,
  unite,
  onFermer,
}: {
  ligne: OperationPetrole;
  unite: UniteMontant;
  onFermer: () => void;
}) {
  return (
    <Dialog open onOpenChange={(o) => (o ? null : onFermer())}>
      <DialogContent className={DIALOG_CONTENU}>
        <div className={DIALOG_CORPS}>
          <DialogHeader>
            <DialogTitle>Détail de l’opération</DialogTitle>
            <DialogDescription>
              {dateFr(ligne.date)} · {ligne.n_regl ?? "Sans n°"} · {formaterSelonUnite(ligne.montant, unite)} {libelleUniteCourt(unite)}
            </DialogDescription>
          </DialogHeader>
          <div className="grid grid-cols-1 gap-x-5 gap-y-3.5 sm:grid-cols-2">
            <DetailChamp libelle="Date">
              <span style={MONO}>{dateFr(ligne.date)}</span>
            </DetailChamp>
            <DetailChamp libelle="N° règlement">
              <span style={MONO}>{ligne.n_regl ?? "—"}</span>
            </DetailChamp>
            <DetailChamp libelle="Compte">
              <span style={MONO}>{ligne.compte}</span>
            </DetailChamp>
            <DetailChamp libelle="Nature">
              <span style={MONO}>{ligne.nature ?? "Toutes"}</span>
            </DetailChamp>
            <DetailChamp libelle="Couple">
              <span style={MONO}>{ligne.couple}</span>
            </DetailChamp>
            <DetailChamp libelle="Mode">{ligne.mode ?? "—"}</DetailChamp>
            <DetailChamp libelle="Société">{ligne.societe ?? "—"}</DetailChamp>
            <DetailChamp libelle="Matricule">
              <span style={MONO}>{ligne.matricule ?? "—"}</span>
            </DetailChamp>
            <DetailChamp libelle="Tiers Oracle">{ligne.tiers ?? "—"}</DetailChamp>
            <DetailChamp libelle="Montant">
              <span style={MONO}>{formaterSelonUnite(ligne.montant, unite)}</span>
            </DetailChamp>
            <DetailChamp libelle="Statut">
              <BadgeStatut statut={ligne.statut} libelle={ligne.statut_libelle} />
            </DetailChamp>
            <DetailChamp libelle="Type">{ligne.type_libelle ?? ligne.type ?? "—"}</DetailChamp>
            <DetailChamp libelle="Proposition OP BEAC">
              {ligne.proposition?.paiement ? (
                <span className="flex items-start gap-1.5">
                  <BadgeScore score={ligne.proposition.score} />
                  <span>{ligne.proposition.paiement.libelle}</span>
                </span>
              ) : (
                <span className="text-[#b45309]">Aucun paiement OP BEAC</span>
              )}
            </DetailChamp>
            <DetailChamp libelle="Type proposé">{ligne.proposition?.type_libelle ?? "—"}</DetailChamp>
            <DetailChamp libelle="Preuve">
              {ligne.preuve ? (
                <span>
                  {ligne.preuve.libelle}
                  {ligne.preuve.genre === "BGFI" && ligne.preuve.reference ? ` · ${ligne.preuve.reference}` : ""}
                  {ligne.preuve.detail ? (
                    <span className="mt-0.5 block text-[12.5px] text-[#64748b]">{ligne.preuve.detail}</span>
                  ) : null}
                </span>
              ) : (
                "—"
              )}
            </DetailChamp>
            <DetailChamp libelle="Motif">{ligne.motif ?? "—"}</DetailChamp>
            {ligne.decide_par || ligne.decide_le ? (
              <DetailChamp libelle="Décision">
                {[ligne.decision, ligne.decide_par, dateHeureFr(ligne.decide_le)].filter(Boolean).join(" · ")}
              </DetailChamp>
            ) : null}
            {ligne.exceptionnelle ? (
              <DetailChamp libelle="Exceptionnelle">
                <span className="text-[#b45309]">Oui</span>
              </DetailChamp>
            ) : null}
            {ligne.doublon_de ? (
              <DetailChamp libelle="Doublon de">
                <span style={MONO}>
                  {ligne.doublon_de.couple}
                  {ligne.doublon_de.n_regl ? ` · ${ligne.doublon_de.n_regl}` : ""}
                  {ligne.doublon_de.date ? ` · ${dateFr(ligne.doublon_de.date)}` : ""}
                </span>
              </DetailChamp>
            ) : null}
          </div>
        </div>
        <DialogFooter className={DIALOG_PIED}>
          <button type="button" className={BOUTON} onClick={onFermer}>
            Fermer
          </button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

function DialogQualifier({
  ligne,
  types,
  paiements,
  enCours,
  erreurs,
  onFermer,
  onValider,
}: {
  ligne: OperationPetrole;
  types: Array<{ valeur: string; libelle: string }>;
  paiements: PaiementOpBeac[];
  enCours: boolean;
  erreurs: Record<string, string>;
  onFermer: () => void;
  onValider: (type: string, preuve: { genre: "OP_BEAC" | "BGFI"; reference: string }) => void;
}) {
  const proposition = ligne.proposition;
  const [type, setType] = useState(ligne.type && ligne.statut === "QUALIFIEE" ? ligne.type : (proposition?.type ?? ""));
  const [genre, setGenre] = useState<"OP_BEAC" | "BGFI">(ligne.preuve?.genre ?? (proposition?.paiement ? "OP_BEAC" : "BGFI"));
  const [paiement, setPaiement] = useState(
    ligne.preuve?.genre === "OP_BEAC" ? ligne.preuve.reference : (proposition?.paiement?.cle ?? ""),
  );
  const [bgfi, setBgfi] = useState(ligne.preuve?.genre === "BGFI" ? ligne.preuve.reference : "");
  const choix = paiements.filter((p) => !p.pris || p.cle === paiement);

  return (
    <Dialog open onOpenChange={(o) => (o ? null : onFermer())}>
      <DialogContent className={DIALOG_CONTENU}>
        <div className={DIALOG_CORPS}>
          <DialogHeader>
            <DialogTitle>Qualifier le transfert {ligne.n_regl ?? ""}</DialogTitle>
            <DialogDescription>
              {dateFr(ligne.date)} · {ligne.societe ?? ligne.tiers ?? "—"} · {formaterSelonUnite(ligne.montant, "F")} FCFA
            </DialogDescription>
          </DialogHeader>
          <div className="flex flex-col gap-3.5 text-[13px]">
            <label className="flex flex-col gap-1.5 font-semibold text-[#334155]">
              Type de recette
              <select aria-label="Type de recette" className={cn(CHAMP, "w-full")} value={type} onChange={(e) => setType(e.target.value)}>
                <option value="">Choisir…</option>
                {types.map((t) => (
                  <option key={t.valeur} value={t.valeur}>
                    {t.libelle}
                  </option>
                ))}
              </select>
              {erreurs.type ? <span className="text-[12px] font-normal text-[#be123c]">{erreurs.type}</span> : null}
            </label>
            <fieldset className="flex flex-col gap-2">
              <legend className="mb-1 font-semibold text-[#334155]">Preuve (obligatoire)</legend>
              <label className="flex items-center gap-2">
                <input type="radio" name="preuve" checked={genre === "OP_BEAC"} onChange={() => setGenre("OP_BEAC")} />
                Paiement OP BEAC
              </label>
              {genre === "OP_BEAC" ? (
                <select aria-label="Paiement OP BEAC" className={cn(CHAMP, "w-full")} value={paiement} onChange={(e) => setPaiement(e.target.value)}>
                  <option value="">Choisir un paiement…</option>
                  {choix.map((p) => (
                    <option key={p.cle} value={p.cle}>
                      {p.libelle}
                      {p.type_libelle ? ` · ${p.type_libelle}` : ""}
                    </option>
                  ))}
                </select>
              ) : null}
              <label className="flex items-center gap-2">
                <input type="radio" name="preuve" checked={genre === "BGFI"} onChange={() => setGenre("BGFI")} />
                Relevé BGFI (paiement passé par une banque commerciale)
              </label>
              {genre === "BGFI" ? (
                <input
                  aria-label="Référence du relevé BGFI"
                  className={cn(CHAMP, "w-full")}
                  placeholder="Référence du relevé"
                  value={bgfi}
                  maxLength={255}
                  onChange={(e) => setBgfi(e.target.value)}
                />
              ) : null}
              {erreurs.preuve ? <span className="text-[12px] text-[#be123c]">{erreurs.preuve}</span> : null}
            </fieldset>
          </div>
        </div>
        <DialogFooter className={DIALOG_PIED}>
          <button type="button" className={BOUTON} onClick={onFermer}>
            Annuler
          </button>
          <button
            type="button"
            className={BOUTON_VERT}
            style={{ background: SOF_VERT }}
            disabled={enCours || type === "" || (genre === "OP_BEAC" ? paiement === "" : bgfi.trim() === "")}
            onClick={() => onValider(type, { genre, reference: genre === "OP_BEAC" ? paiement : bgfi.trim() })}
          >
            {enCours ? <Loader2 size={16} className="animate-spin" /> : <Check size={16} />}
            Valider
          </button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

/** Décisions de l'agent : appel, messages, erreurs par champ pour les dialogues. */
function useDecisions(contexte: ContexteRequetesSof) {
  const mutation = useDeciderPetroleMutation(contexte);
  const [erreurs, setErreurs] = useState<Record<string, string>>({});
  async function decider(decision: DecisionPetrole, message?: string): Promise<boolean> {
    setErreurs({});
    try {
      const res = await mutation.mutateAsync(decision);
      toast.success(message ?? res.message);
      return true;
    } catch (e) {
      const champs = erreursChamps(e);
      setErreurs(champs);
      if (Object.keys(champs).length === 0) toast.error(messageErreur(e));
      return false;
    }
  }
  return { decider, enCours: mutation.isPending, erreurs, effacer: () => setErreurs({}) };
}

// ------------------------------------------------------------------ Synthèse

function OngletSynthese({
  synthese,
  unite,
  modifiable,
  contexte,
  onOnglet,
  onOperations,
}: {
  synthese: SynthesePetrole;
  unite: UniteMontant;
  modifiable: boolean;
  contexte: ContexteRequetesSof;
  onOnglet: (o: Onglet) => void;
  onOperations: (f: Partial<FiltresOperationsPetrole>) => void;
}) {
  const decisions = useDecisions(contexte);
  const [groupe, setGroupe] = useState<AlertePetrole | null>(null);
  const [couple, setCouple] = useState<AlertePetrole | null>(null);
  const [pageAlertes, setPageAlertes] = useState(1);
  const [parPageAlertes, setParPageAlertes] = useState(10);
  const totalAlertes = synthese.alertes.length;
  const pagesAlertes = Math.max(1, Math.ceil(totalAlertes / parPageAlertes));
  const pageAlertesCourante = Math.min(pageAlertes, pagesAlertes);
  const alertesPage = synthese.alertes.slice(
    (pageAlertesCourante - 1) * parPageAlertes,
    pageAlertesCourante * parPageAlertes,
  );
  const c = synthese.conservation;
  const ligneConservation = (libelle: string, montant: string, signe: string, statut?: string) => (
    <div className="flex items-center justify-between gap-3 border-b border-[#eef2f4] py-2 text-[13px]">
      <span className="text-[#334155]">
        <span className="mr-2 inline-block w-3 text-[#94a3b8]">{signe}</span>
        {statut ? (
          <button type="button" className="hover:underline" onClick={() => onOperations({ statut })}>
            {libelle}
          </button>
        ) : (
          libelle
        )}
      </span>
      <span style={MONO}>{formaterSelonUnite(montant, unite)}</span>
    </div>
  );

  return (
    <div className="flex flex-col gap-[18px]">
      <div className="grid gap-3" style={{ gridTemplateColumns: "repeat(auto-fit, minmax(min(100%, 260px), 1fr))" }}>
        {synthese.statuts.map((s) => {
          const couleur = COULEURS_STATUT[s.statut];
          return (
            <button
              key={s.statut}
              type="button"
              onClick={() => onOperations({ statut: s.statut })}
              className="flex flex-col gap-1 rounded-lg border border-[#e2e8f0] bg-white text-left hover:border-[#2a7f62]"
              style={{ padding: "12px 14px", borderTop: `3px solid ${couleur.texte}` }}
            >
              <span className="text-[11.5px] font-semibold tracking-[0.04em] text-[#64748b] uppercase">{s.libelle}</span>
              <span className="text-[19px] font-semibold text-[#0f172a]" style={MONO}>
                {formaterSelonUnite(s.montant, unite)}
              </span>
              <span className="text-[12.5px] text-[#64748b]">{s.nombre.toLocaleString("fr-FR")} opération(s)</span>
            </button>
          );
        })}
      </div>

      <div className="grid items-start gap-[18px] lg:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)]">
        <Section
          titre="Règle de conservation"
          sousTitre="Aucune opération n’est supprimée : le total extrait se répartit entre les statuts."
        >
          <div className="px-4 py-2">
            {ligneConservation("Total extrait", c.extrait, "")}
            {ligneConservation("Retenues et transferts qualifiés", c.retenu, "=", "RETENUES")}
            {ligneConservation("Écartées", c.ecarte, "+", "ECARTEES")}
            {ligneConservation("Hors couple", c.hors_couple, "+", "HORS_COUPLE")}
            {ligneConservation("À qualifier", c.a_qualifier, "+", "A_QUALIFIER")}
            <div className="flex items-center justify-between py-2.5 text-[13px] font-semibold">
              {c.equilibre ? (
                <span className="flex items-center gap-1.5 text-[#047857]">
                  <CircleCheck size={16} /> Équilibrée
                </span>
              ) : (
                <span className="flex items-center gap-1.5 text-[#be123c]">
                  <AlertTriangle size={16} /> Écart
                </span>
              )}
              <span style={MONO}>{formaterSelonUnite(c.ecart, unite)}</span>
            </div>
          </div>
        </Section>

        <Section titre="Alertes" sousTitre={totalAlertes === 0 ? "Aucune alerte." : `${totalAlertes} point(s) à traiter`}>
          {totalAlertes === 0 ? (
            <p className="m-0 px-4 py-3 text-[13px] text-[#64748b]">Rien à traiter pour cette période.</p>
          ) : (
            <>
              <ul className="divide-y divide-[#eef2f4]">
                {alertesPage.map((a, i) => (
                  <li key={`${a.genre}-${a.compte ?? ""}-${a.nature ?? ""}-${(pageAlertesCourante - 1) * parPageAlertes + i}`} className="flex flex-wrap items-start justify-between gap-3 px-4 py-3">
                    <div className="flex min-w-0 items-start gap-2.5">
                      <AlertTriangle size={16} className="mt-0.5 flex-none text-[#b45309]" />
                      <div className="min-w-0">
                        <div className="text-[13.5px] font-semibold text-[#0f172a]">{a.titre}</div>
                        <div className="text-[12.5px] text-[#64748b]">
                          {a.detail}
                          {a.montant ? ` · ${formaterSelonUnite(a.montant, unite)}` : ""}
                        </div>
                      </div>
                    </div>
                    <div className="flex flex-wrap gap-1.5">
                      {a.genre === "hors_couple" ? (
                        <>
                          <button type="button" className={PETIT_BOUTON} onClick={() => onOperations({ statut: "HORS_COUPLE", compte: a.compte, nature: a.nature ?? "" })}>
                            Voir les lignes
                          </button>
                          <button type="button" className={PETIT_BOUTON} onClick={() => setCouple(a)}>
                            Ajouter le couple
                          </button>
                          {modifiable ? (
                            <button type="button" className={PETIT_BOUTON} onClick={() => setGroupe(a)}>
                              Écarter ces {a.nombre} ligne(s)
                            </button>
                          ) : null}
                        </>
                      ) : a.genre === "a_qualifier" ? (
                        <button type="button" className={PETIT_BOUTON} onClick={() => onOnglet("transferts")}>
                          Qualifier
                        </button>
                      ) : a.genre === "societe_non_prevue" ? (
                        <Link className={PETIT_BOUTON} to="/sof/referentiels/recettes-petrolieres?onglet=societes-types">
                          Sociétés par type
                        </Link>
                      ) : a.genre === "ecart_beac" ? (
                        <Link className={PETIT_BOUTON} to={`${CHEMIN_RD_MODEL}?onglet=controle-beac`}>
                          Voir le contrôle
                        </Link>
                      ) : null}
                    </div>
                  </li>
                ))}
              </ul>
              <Pagination
                page={pageAlertesCourante}
                pages={pagesAlertes}
                total={totalAlertes}
                parPage={parPageAlertes}
                chargement={false}
                libelleTotal="alerte(s)"
                onPage={setPageAlertes}
                onParPage={(n) => {
                  setParPageAlertes(n);
                  setPageAlertes(1);
                }}
              />
            </>
          )}
        </Section>
      </div>

      {groupe ? (
        <DialogMotif
          ouvert
          titre={`Écarter ${groupe.nombre} ligne(s) hors couple`}
          description={`${groupe.titre.replace("Hors couple : ", "")} : ces opérations ne seront pas comptées. Ajoutez plutôt le couple au référentiel s’il s’agit d’une recette pétrolière.`}
          enCours={decisions.enCours}
          erreur={decisions.erreurs.motif}
          onFermer={() => setGroupe(null)}
          onValider={async (motif) => {
            const ok = await decisions.decider({
              action: "ecarter_groupe",
              compte: groupe.compte ?? "",
              nature: groupe.nature ?? null,
              motif,
            });
            if (ok) setGroupe(null);
          }}
        />
      ) : null}

      {couple ? <DialogAjouterCouple alerte={couple} onFermer={() => setCouple(null)} /> : null}
    </div>
  );
}

// ------------------------------------------------------------------ Transferts à qualifier

function OngletTransferts({ contexte, unite, modifiable }: { contexte: ContexteRequetesSof; unite: UniteMontant; modifiable: boolean }) {
  const [filtres, setFiltres] = useState<FiltresOperationsPetrole>({ vue: "transferts", statut: "A_QUALIFIER", page: 1, par_page: 25 });
  const page = useQuery(optionsOperationsPetrole(contexte, filtres));
  const decisions = useDecisions(contexte);
  const [detail, setDetail] = useState<OperationPetrole | null>(null);
  const [aQualifier, setAQualifier] = useState<OperationPetrole | null>(null);
  const [aEcarter, setAEcarter] = useState<OperationPetrole | null>(null);
  const options = page.data?.options;

  const colonnes: Colonne<OperationPetrole>[] = [
    { titre: "Date", largeur: "92px", rendu: (l) => <span style={MONO}>{dateFr(l.date)}</span> },
    { titre: "N° règlement", largeur: "110px", rendu: (l) => <span style={MONO}>{l.n_regl ?? "—"}</span> },
    { titre: "Société", largeur: "minmax(170px,1.3fr)", rendu: (l) => <TiersSociete l={l} /> },
    { titre: "Montant", droite: true, largeur: "130px", rendu: (l) => <span style={MONO}>{formaterSelonUnite(l.montant, unite)}</span> },
    {
      titre: "Proposition OP BEAC",
      largeur: "minmax(210px,1.4fr)",
      rendu: (l) =>
        l.proposition?.paiement ? (
          <div className="flex min-w-0 items-center gap-1.5">
            <BadgeScore score={l.proposition.score} />
            <span className="truncate text-[12.5px]" title={l.proposition.paiement.libelle}>
              {l.proposition.paiement.libelle}
            </span>
          </div>
        ) : (
          <span className="text-[12.5px] text-[#b45309]">Aucun paiement OP BEAC : vérifier le relevé BGFI</span>
        ),
    },
    { titre: "Type proposé", largeur: "130px", rendu: (l) => l.proposition?.type_libelle ?? "—" },
    {
      titre: "Statut",
      largeur: "minmax(170px,1fr)",
      rendu: (l) => (
        <div className="flex min-w-0 flex-col gap-0.5">
          <BadgeStatut statut={l.statut} libelle={l.statut_libelle} />
          {l.statut === "QUALIFIEE" ? (
            <span className="truncate text-[11.5px] text-[#475569]" title={l.preuve?.detail ?? undefined}>
              {l.type_libelle} · {l.preuve?.libelle} {l.preuve?.genre === "BGFI" ? l.preuve.reference : ""}
            </span>
          ) : l.motif && l.statut !== "A_QUALIFIER" ? (
            <span className="truncate text-[11.5px] text-[#64748b]" title={l.motif}>
              {l.motif}
            </span>
          ) : null}
        </div>
      ),
    },
  ];
  if (modifiable) {
    colonnes.push({
      titre: "",
      largeur: "220px",
      droite: true,
      rendu: (l) => (
        <div className="flex flex-wrap justify-end gap-1.5" onClick={(e) => e.stopPropagation()} onKeyDown={(e) => e.stopPropagation()}>
          {l.statut === "A_QUALIFIER" && l.proposition?.type && l.proposition.paiement ? (
            <button
              type="button"
              className={PETIT_BOUTON}
              disabled={decisions.enCours}
              onClick={() => void decisions.decider({ action: "valider", ids: [l.id] }, "Transfert qualifié.")}
            >
              <Check size={13} /> Valider
            </button>
          ) : null}
          {l.statut === "A_QUALIFIER" || l.statut === "QUALIFIEE" ? (
            <button
              type="button"
              className={PETIT_BOUTON}
              onClick={() => {
                decisions.effacer();
                setAQualifier(l);
              }}
            >
              {l.statut === "QUALIFIEE" ? "Changer le type" : l.proposition?.type ? "Changer le type" : "Qualifier"}
            </button>
          ) : null}
          {l.statut === "A_QUALIFIER" ? (
            <button
              type="button"
              className={PETIT_BOUTON}
              onClick={() => {
                decisions.effacer();
                setAEcarter(l);
              }}
            >
              Écarter
            </button>
          ) : null}
          {l.decision ? (
            <button
              type="button"
              className={PETIT_BOUTON}
              disabled={decisions.enCours}
              onClick={() => void decisions.decider({ action: "annuler", ids: [l.id] }, "Décision annulée.")}
            >
              Annuler
            </button>
          ) : null}
        </div>
      ),
    });
  }

  return (
    <Section
      titre="Transferts à qualifier"
      sousTitre="Compte de transfert du référentiel. Un paiement OP BEAC ne justifie qu’un seul transfert."
      outils={
        <>
          <div className="flex gap-1 rounded-md border border-[#e2e8f0] p-1" role="group" aria-label="Statut des transferts">
            {[
              ["A_QUALIFIER", "À qualifier"],
              ["QUALIFIEE", "Qualifiés"],
              ["ECARTEES", "Écartés"],
              ["", "Tous"],
            ].map(([valeur, libelle]) => (
              <button
                key={valeur}
                type="button"
                aria-pressed={filtres.statut === valeur || (!filtres.statut && valeur === "")}
                className={cn(
                  "h-7 rounded px-2.5 text-[12.5px] font-semibold",
                  (filtres.statut ?? "") === valeur ? "bg-[#1e6650] text-white" : "text-[#334155] hover:bg-[#e3f1ea]",
                )}
                onClick={() => setFiltres({ ...filtres, statut: valeur || undefined, page: 1 })}
              >
                {libelle}
              </button>
            ))}
          </div>
          <Recherche valeur={filtres.recherche ?? ""} placeholder="N° règlement, société, montant…" onChange={(v) => setFiltres({ ...filtres, recherche: v, page: 1 })} />
          {modifiable ? (
            <button
              type="button"
              className={BOUTON_VERT}
              style={{ background: SOF_VERT }}
              disabled={decisions.enCours}
              onClick={() => void decisions.decider({ action: "valider_100" })}
            >
              <CheckCheck size={16} /> Valider toutes les propositions à 100
            </button>
          ) : null}
        </>
      }
    >
      {page.isPending ? (
        <Chargement compact />
      ) : (
        <>
          <Tableau
            colonnes={colonnes}
            lignes={page.data?.lignes ?? []}
            vide="Aucun transfert pour ce filtre."
            largeurMin={modifiable ? 1260 : 1040}
            onLigne={setDetail}
          />
          <Pagination
            page={page.data?.page ?? 1}
            pages={page.data?.pages ?? 0}
            total={page.data?.total ?? 0}
            parPage={filtres.par_page}
            chargement={page.isFetching}
            onPage={(p) => setFiltres({ ...filtres, page: p })}
            onParPage={(n) => setFiltres({ ...filtres, par_page: n, page: 1 })}
          />
        </>
      )}

      {detail ? <DialogDetailOperationPetrole ligne={detail} unite={unite} onFermer={() => setDetail(null)} /> : null}
      {aQualifier && options ? (
        <DialogQualifier
          ligne={aQualifier}
          types={options.types_qualification}
          paiements={options.paiements ?? []}
          enCours={decisions.enCours}
          erreurs={decisions.erreurs}
          onFermer={() => setAQualifier(null)}
          onValider={async (type, preuve) => {
            const ok = await decisions.decider({ action: "valider", ids: [aQualifier.id], type, preuve }, "Transfert qualifié.");
            if (ok) setAQualifier(null);
          }}
        />
      ) : null}
      {aEcarter ? (
        <DialogMotif
          ouvert
          titre="Écarter ce transfert ?"
          description={`Confirmez l’écartement de ${aEcarter.n_regl ?? "ce transfert"} (${dateFr(aEcarter.date)} · ${formaterSelonUnite(aEcarter.montant, unite)}${aEcarter.societe || aEcarter.tiers ? ` · ${aEcarter.societe ?? aEcarter.tiers}` : ""}). Il restera visible avec son motif et n’entrera pas dans les totaux.`}
          enCours={decisions.enCours}
          erreur={decisions.erreurs.motif}
          onFermer={() => setAEcarter(null)}
          onValider={async (motif) => {
            const ok = await decisions.decider({ action: "ecarter", ids: [aEcarter.id], motif }, "Transfert écarté.");
            if (ok) setAEcarter(null);
          }}
        />
      ) : null}
    </Section>
  );
}

// ------------------------------------------------------------------ Opérations

function OngletOperations({
  contexte,
  unite,
  modifiable,
  filtres,
  onFiltres,
}: {
  contexte: ContexteRequetesSof;
  unite: UniteMontant;
  modifiable: boolean;
  filtres: FiltresOperationsPetrole;
  onFiltres: (f: FiltresOperationsPetrole) => void;
}) {
  const page = useQuery(optionsOperationsPetrole(contexte, filtres));
  const decisions = useDecisions(contexte);
  const [selection, setSelection] = useState<number[]>([]);
  const [ecarterSelection, setEcarterSelection] = useState(false);
  const [aEcarter, setAEcarter] = useState<OperationPetrole | null>(null);
  const options = page.data?.options;
  const lignes = page.data?.lignes ?? [];
  const changer = (f: Partial<FiltresOperationsPetrole>) => {
    setSelection([]);
    onFiltres({ ...filtres, page: 1, ...f });
  };
  const optionsStatut = useMemo(
    () => [
      { valeur: "RETENUES", libelle: "Retenues et qualifiées" },
      { valeur: "ECARTEES", libelle: "Toutes les écartées" },
      ...(options?.statuts ?? []),
    ],
    [options?.statuts],
  );
  const selectionnables = lignes.filter((l) => !l.statut.startsWith("ECARTEE")).map((l) => l.id);
  const afficherSelection = modifiable && selectionnables.length > 0;
  const afficherActions =
    modifiable &&
    lignes.some(
      (l) =>
        Boolean(l.decision) ||
        l.statut === "RETENUE" ||
        l.statut === "QUALIFIEE" ||
        !l.statut.startsWith("ECARTEE"),
    );

  const colonnes: Colonne<OperationPetrole>[] = [];
  if (afficherSelection) {
    colonnes.push({
      titre: "Sél.",
      largeur: "44px",
      rendu: (l) =>
        l.statut.startsWith("ECARTEE") ? (
          <span className="text-[#cbd5e1]">—</span>
        ) : (
          <input
            type="checkbox"
            aria-label={`Sélectionner l’opération ${l.n_regl ?? l.id}`}
            checked={selection.includes(l.id)}
            onChange={(e) => setSelection(e.target.checked ? [...selection, l.id] : selection.filter((id) => id !== l.id))}
          />
        ),
    });
  }
  colonnes.push(
    { titre: "Date", largeur: "92px", rendu: (l) => <span style={MONO}>{dateFr(l.date)}</span> },
    { titre: "Compte", largeur: "120px", rendu: (l) => <span style={MONO}>{l.couple}</span> },
    {
      titre: "Société / tiers",
      largeur: "minmax(260px,2fr)",
      wrap: true,
      rendu: (l) => <TiersSociete l={l} entier />,
    },
    { titre: "N° règlement", largeur: "110px", rendu: (l) => <span style={MONO}>{l.n_regl ?? "—"}</span> },
    { titre: "Montant", droite: true, largeur: "130px", rendu: (l) => <span style={MONO}>{formaterSelonUnite(l.montant, unite)}</span> },
    { titre: "Mode", largeur: "92px", rendu: (l) => l.mode ?? "—" },
    {
      titre: "Type",
      largeur: "minmax(140px,1fr)",
      wrap: true,
      rendu: (l) => (
        <span className="break-words whitespace-normal">
          {l.type_libelle ?? "—"}
          {l.exceptionnelle ? <span className="ml-1 text-[11px] font-semibold text-[#b45309]">· exceptionnelle</span> : null}
        </span>
      ),
    },
    {
      titre: "Statut",
      largeur: "minmax(220px,1.4fr)",
      wrap: true,
      rendu: (l) => (
        <div className="flex min-w-0 flex-col gap-0.5">
          <BadgeStatut statut={l.statut} libelle={l.statut_libelle} />
          {l.motif ? <span className="break-words whitespace-normal text-[11.5px] text-[#64748b]">{l.motif}</span> : null}
        </div>
      ),
    },
  );
  if (afficherActions) {
    colonnes.push({
      titre: "Actions",
      largeur: "200px",
      droite: true,
      wrap: true,
      rendu: (l) => {
        const ecartee = l.statut.startsWith("ECARTEE");
        return (
          <div className="flex flex-wrap justify-end gap-1.5">
            {l.decision ? (
              <button type="button" className={PETIT_BOUTON} disabled={decisions.enCours} onClick={() => void decisions.decider({ action: "annuler", ids: [l.id] }, "Décision annulée.")}>
                Annuler
              </button>
            ) : null}
            {!ecartee && !l.decision ? (
              <button
                type="button"
                className={PETIT_BOUTON}
                disabled={decisions.enCours}
                onClick={() => {
                  decisions.effacer();
                  setAEcarter(l);
                }}
              >
                Écarter
              </button>
            ) : null}
            {l.statut === "RETENUE" || l.statut === "QUALIFIEE" ? (
              <button
                type="button"
                className={PETIT_BOUTON}
                disabled={decisions.enCours}
                title="Recette exceptionnelle : portée sur la ligne « Recettes exceptionnelles » de son bloc"
                onClick={() =>
                  void decisions.decider(
                    { action: "exceptionnelle", ids: [l.id], valeur: !l.exceptionnelle },
                    l.exceptionnelle ? "Recette remise dans sa société." : "Recette marquée exceptionnelle.",
                  )
                }
              >
                {l.exceptionnelle ? "Non exceptionnelle" : "Exceptionnelle"}
              </button>
            ) : null}
          </div>
        );
      },
    });
  }

  return (
    <Section
      titre="Opérations"
      sousTitre="Toutes les opérations extraites, retenues ou écartées, avec leur motif."
      outils={
        <>
          <Liste libelle="Statut" valeur={filtres.statut ?? ""} options={optionsStatut} onChange={(v) => changer({ statut: v || undefined })} />
          <Liste libelle="Type" valeur={filtres.type ?? ""} options={options?.types ?? []} onChange={(v) => changer({ type: v || undefined })} />
          <Liste libelle="Société" valeur={filtres.societe ?? ""} options={options?.societes ?? []} onChange={(v) => changer({ societe: v || undefined })} tous="Toutes" />
          <Liste
            libelle="Compte"
            valeur={filtres.compte ?? ""}
            options={(options?.comptes ?? []).map((c) => ({ valeur: c, libelle: c }))}
            onChange={(v) => changer({ compte: v || undefined, nature: undefined })}
          />
          <Recherche valeur={filtres.recherche ?? ""} placeholder="N° règlement, société, tiers…" onChange={(v) => changer({ recherche: v })} />
          {afficherSelection ? (
            <button type="button" className={BOUTON} disabled={selection.length === 0} onClick={() => { decisions.effacer(); setEcarterSelection(true); }}>
              Écarter la sélection ({selection.length})
            </button>
          ) : null}
        </>
      }
    >
      {filtres.nature !== undefined && filtres.compte ? (
        <div className="flex items-center justify-between border-b border-[#e2e8f0] bg-[#fffbeb] px-4 py-2 text-[12.5px] text-[#92400e]">
          <span>
            Filtre : compte {filtres.compte}
            {filtres.nature ? ` nature ${filtres.nature}` : " sans nature"}
          </span>
          <button type="button" className={PETIT_BOUTON} onClick={() => changer({ nature: undefined })}>
            Retirer la nature
          </button>
        </div>
      ) : null}
      {afficherSelection ? (
        <div className="border-b border-[#eef2f4] px-4 py-1.5 text-[12.5px]">
          <label className="flex items-center gap-2">
            <input
              type="checkbox"
              checked={selectionnables.every((id) => selection.includes(id))}
              onChange={(e) => setSelection(e.target.checked ? selectionnables : [])}
            />
            Sélectionner les opérations de la page
          </label>
        </div>
      ) : null}
      {page.isPending ? (
        <Chargement compact />
      ) : (
        <>
          <Tableau
            colonnes={colonnes}
            lignes={lignes}
            vide="Aucune opération pour ces filtres."
            largeurMin={afficherSelection || afficherActions ? 1480 : 1280}
          />
          <PaginationOperations page={page.data} filtres={filtres} chargement={page.isFetching} onFiltres={(f) => { setSelection([]); onFiltres(f); }} />
        </>
      )}
      {ecarterSelection ? (
        <DialogMotif
          ouvert
          titre={`Écarter ${selection.length} opération(s)`}
          description="Les opérations restent visibles avec ce motif et n’entrent pas dans les totaux."
          enCours={decisions.enCours}
          erreur={decisions.erreurs.motif}
          onFermer={() => setEcarterSelection(false)}
          onValider={async (motif) => {
            const ok = await decisions.decider({ action: "ecarter", ids: selection, motif });
            if (ok) {
              setEcarterSelection(false);
              setSelection([]);
            }
          }}
        />
      ) : null}
      {aEcarter ? (
        <DialogMotif
          ouvert
          titre="Écarter cette opération ?"
          description={`Confirmez l’écartement de ${aEcarter.n_regl ?? aEcarter.couple} (${dateFr(aEcarter.date)} · ${formaterSelonUnite(aEcarter.montant, unite)}). Elle restera visible avec son motif et n’entrera pas dans les totaux.`}
          enCours={decisions.enCours}
          erreur={decisions.erreurs.motif}
          onFermer={() => setAEcarter(null)}
          onValider={async (motif) => {
            const ok = await decisions.decider({ action: "ecarter", ids: [aEcarter.id], motif }, "Opération écartée.");
            if (ok) setAEcarter(null);
          }}
        />
      ) : null}
    </Section>
  );
}

function PaginationOperations({
  page,
  filtres,
  chargement,
  onFiltres,
}: {
  page: PageOperationsPetrole | undefined;
  filtres: FiltresOperationsPetrole;
  chargement: boolean;
  onFiltres: (f: FiltresOperationsPetrole) => void;
}) {
  return (
    <Pagination
      page={page?.page ?? 1}
      pages={page?.pages ?? 0}
      total={page?.total ?? 0}
      parPage={filtres.par_page}
      chargement={chargement}
      onPage={(p) => onFiltres({ ...filtres, page: p })}
      onParPage={(n) => onFiltres({ ...filtres, par_page: n, page: 1 })}
    />
  );
}

// ------------------------------------------------------------------ Doublons 18 / 47

function OngletDoublons({ contexte, unite, modifiable }: { contexte: ContexteRequetesSof; unite: UniteMontant; modifiable: boolean }) {
  const [filtres, setFiltres] = useState<FiltresOperationsPetrole>({ vue: "doublons", page: 1, par_page: 25 });
  const page = useQuery(optionsOperationsPetrole(contexte, filtres));
  const decisions = useDecisions(contexte);

  const colonnes: Colonne<OperationPetrole>[] = [
    { titre: "Société", largeur: "minmax(170px,1.2fr)", rendu: (l) => <TiersSociete l={l} /> },
    {
      titre: "Prise en charge (47)",
      largeur: "minmax(200px,1.2fr)",
      rendu: (l) => (
        <span style={MONO} className="text-[12.5px]">
          {l.couple} · {l.n_regl ?? "—"} · {dateFr(l.date)}
        </span>
      ),
    },
    { titre: "Montant", droite: true, largeur: "130px", rendu: (l) => <span style={MONO}>{formaterSelonUnite(l.montant, unite)}</span> },
    {
      titre: "Transfert (18)",
      largeur: "minmax(220px,1.3fr)",
      rendu: (l) =>
        l.doublon_de ? (
          <div className="flex min-w-0 flex-col">
            <span style={MONO} className="text-[12.5px]">
              {l.doublon_de.couple} · {l.doublon_de.n_regl ?? "—"} · {dateFr(l.doublon_de.date)}
            </span>
            <span className="text-[11.5px] text-[#64748b]">
              {l.doublon_de.type_libelle ?? "—"}
              {l.doublon_de.n_regl && l.doublon_de.n_regl === l.n_regl ? " · même n° de règlement" : ""}
            </span>
          </div>
        ) : (
          "—"
        ),
    },
    {
      titre: "État",
      largeur: "190px",
      rendu: (l) =>
        l.doublon_annule ? (
          <span className="text-[12.5px] font-semibold text-[#047857]">Doublon annulé : retenue</span>
        ) : (
          <BadgeStatut statut={l.statut} libelle={l.statut_libelle} />
        ),
    },
  ];
  if (modifiable) {
    colonnes.push({
      titre: "",
      largeur: "120px",
      droite: true,
      rendu: (l) => (
        <button
          type="button"
          className={PETIT_BOUTON}
          disabled={decisions.enCours}
          onClick={() =>
            void decisions.decider(
              { action: l.doublon_annule ? "retablir_doublon" : "annuler_doublon", ids: [l.id] },
              l.doublon_annule ? "Doublon rétabli." : "Doublon annulé : la ligne 47 est retenue.",
            )
          }
        >
          {l.doublon_annule ? "Rétablir" : "Annuler"}
        </button>
      ),
    });
  }

  return (
    <Section
      titre="Doublons 18 / 47"
      sousTitre="Recette transférée (compte 18) reprise en prise en charge (compte 47) : même société, même montant. La ligne 18 est gardée."
    >
      {page.isPending ? (
        <Chargement compact />
      ) : (
        <>
          <Tableau colonnes={colonnes} lignes={page.data?.lignes ?? []} vide="Aucun doublon proposé." />
          <PaginationOperations page={page.data} filtres={filtres} chargement={page.isFetching} onFiltres={setFiltres} />
        </>
      )}
    </Section>
  );
}
