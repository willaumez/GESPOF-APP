import { Fragment, useState, type CSSProperties, type ReactNode } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import {
  AlertTriangle,
  CalendarClock,
  ChevronLeft,
  ChevronRight,
  CircleCheck,
  Loader2,
  Lock,
  Play,
  RotateCcw,
  Search,
  Undo2,
  XCircle,
} from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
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
import { useAuth } from "@/shared/hooks/use-auth";
import { ErreurApi } from "@/shared/lib/api";
import { cn } from "@/shared/lib/utils";
import { formaterSelonUnite, UNITE_MONTANT_DEFAUT, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import type { ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import {
  optionsOperationsDouane,
  optionsSyntheseDouane,
  useCloturerDouaneMutation,
  useDeciderDouaneMutation,
  useExtraireDouaneMutation,
  type DecisionDouane,
  type FiltresOperationsDouane,
  type NatureDouane,
  type OperationDouane,
  type StatutOperationDouane,
  type SyntheseDouane,
} from "@/portails/Sof/api/recettes/traitement-douane";

/**
 * Recettes douanières › Traitement du mois. Période = plage de la barre du haut.
 * Extraction Oracle des comptes du référentiel « Recettes douanes » (Hors RUSID : opérations
 * IG ; RUSID : montants par mois et par poste comptable), corrections rares (date
 * d'encaissement retenue, ligne écartée), clôture et report SROT.
 */

type Onglet = "synthese" | "operations" | "rusid" | "corrections";

const ONGLETS: Array<{ id: Onglet; libelle: string }> = [
  { id: "synthese", libelle: "Synthèse" },
  { id: "operations", libelle: "Opérations Hors RUSID" },
  { id: "rusid", libelle: "RUSID" },
  { id: "corrections", libelle: "Corrections" },
];

const CHEMIN_REFERENTIEL = "/sof/referentiels/recettes-douanes";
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
const DIALOG_CONTENU =
  "flex max-h-[calc(100dvh-2rem)] w-full max-w-[calc(100%-2rem)] flex-col gap-0 overflow-hidden p-0 sm:max-w-[min(640px,calc(100vw-2rem))]";
const DIALOG_CORPS = "min-h-0 flex-1 space-y-4 overflow-y-auto p-4";
const DIALOG_PIED = "m-0 gap-2 rounded-none border-t border-[#e2e8f0] bg-transparent px-4 py-3 sm:justify-end";
/** Norme tableaux SOF (référentiels / RD Model) : en-tête sidebar, bordures, hover. */
const TABLE_CLS = "w-full min-w-[760px] border-separate text-[13px] text-[#0f172a]";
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
const ETIQUETTE =
  "flex flex-col gap-1 text-[11px] font-semibold tracking-[0.06em] text-[#64748b] uppercase";

type ResumeCompteDouane = {
  compte: string;
  libelle: string;
  type: string;
  type_libelle: string;
  nombre: number;
  montant: number;
};

const COULEURS_STATUT: Record<StatutOperationDouane, { fond: string; texte: string }> = {
  RETENUE: { fond: "#ecfdf5", texte: "#047857" },
  ECARTEE: { fond: "#f1f5f9", texte: "#475569" },
};

function dateFr(iso: string | null | undefined): string {
  if (!iso) return "—";
  const [a, m, j] = iso.slice(0, 10).split("-");
  return `${j}/${m}/${a}`;
}

function dateHeureFr(iso: string | null | undefined): string {
  if (!iso) return "—";
  const d = new Date(iso);
  return Number.isNaN(d.getTime()) ? "—" : d.toLocaleString("fr-FR", { dateStyle: "short", timeStyle: "short" });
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

export default function TraitementDouane() {
  const contexte = useContexteRequetesSof();
  const { hasAnyRole } = useAuth();
  const estChef = hasAnyRole(["CHEF_SOF"]);
  const [parametres, setParametres] = useSearchParams();
  const onglet: Onglet = ONGLETS.some((o) => o.id === parametres.get("onglet"))
    ? (parametres.get("onglet") as Onglet)
    : "synthese";
  const [unite, setUnite] = useState<UniteMontant>(UNITE_MONTANT_DEFAUT);
  const [filtresInitiaux, setFiltresInitiaux] = useState<FiltresOperationsDouane>({});
  const [progression, setProgression] = useState<string | null>(null);
  const [erreurExtraction, setErreurExtraction] = useState<string | null>(null);
  const [confirmerCloture, setConfirmerCloture] = useState(false);

  const synthese = useQuery(optionsSyntheseDouane(contexte));
  const execution = synthese.data?.execution ?? null;
  const modifiable = estChef && execution !== null && execution.statut === "OUVERTE";

  const extraire = useExtraireDouaneMutation((t) => {
    if (t.etat !== "EN_ATTENTE" && t.etat !== "EN_COURS") return;
    setProgression(`Extraction Oracle ${t.etat === "EN_ATTENTE" ? "en file d’attente" : "en cours"}…`);
  });
  const cloturer = useCloturerDouaneMutation(contexte);

  function changerOnglet(id: Onglet, filtres: FiltresOperationsDouane = {}) {
    setFiltresInitiaux(filtres);
    const p = new URLSearchParams(parametres);
    p.set("onglet", id);
    setParametres(p, { replace: true });
  }

  async function lancerExtraction() {
    setErreurExtraction(null);
    setProgression("Extraction Oracle demandée…");
    try {
      const res = await extraire.mutateAsync();
      const e = res.extraction;
      toast.success(
        e
          ? `${(e.operations ?? 0).toLocaleString("fr-FR")} opération(s) Hors RUSID et ${e.rusid ?? 0} montant(s) RUSID extraits · corrections conservées.`
          : "Extraction terminée.",
      );
    } catch (e) {
      const msg = messageErreur(e);
      setErreurExtraction(msg);
      toast.error(msg);
    } finally {
      setProgression(null);
    }
  }

  async function lancerCloture() {
    try {
      await cloturer.mutateAsync();
      toast.success("Période clôturée.");
      setConfirmerCloture(false);
    } catch (e) {
      toast.error(messageErreur(e));
    }
  }

  const actions = estChef ? (
    <div className="flex flex-wrap gap-2">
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
      <button type="button" className={BOUTON} disabled={!modifiable || extraire.isPending} onClick={() => setConfirmerCloture(true)}>
        <Lock size={16} />
        Clôturer
      </button>
    </div>
  ) : null;

  const barreOnglets = (
    <div className="flex flex-wrap items-center justify-between gap-3">
      <div className="flex flex-wrap gap-1.5 rounded-lg border border-[#e2e8f0] bg-white p-1.5" role="tablist" aria-label="Traitement des recettes douanières">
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

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Traitement du mois"
        description={
          <>
            Du {dateFr(contexte.debut)} au {dateFr(contexte.fin)} : extraction des recettes douanières (Hors RUSID et RUSID),
            <br />
            corrections, état RD Model et report dans la SROT.
          </>
        }
        actions={actions}
        onglets={barreOnglets}
      />

      <BandeauExecution synthese={synthese.data} progression={progression} erreur={erreurExtraction} />

      <div role="tabpanel">
        {synthese.isPending ? (
          <Chargement />
        ) : synthese.isError ? (
          <Vide>{messageErreur(synthese.error)}</Vide>
        ) : !execution ? (
          <Vide>
            {synthese.data.message}
            {estChef ? null : " Le chef SOF lance l’extraction."}
          </Vide>
        ) : onglet === "synthese" ? (
          <OngletSynthese synthese={synthese.data} unite={unite} onOnglet={changerOnglet} />
        ) : onglet === "operations" ? (
          <OngletLignes key="operations" nature="HORS_RUSID" contexte={contexte} unite={unite} modifiable={modifiable} filtresInitiaux={filtresInitiaux} />
        ) : onglet === "rusid" ? (
          <OngletLignes key="rusid" nature="RUSID" contexte={contexte} unite={unite} modifiable={modifiable} filtresInitiaux={filtresInitiaux} />
        ) : (
          <OngletCorrections contexte={contexte} unite={unite} modifiable={modifiable} />
        )}
      </div>

      <Dialog open={confirmerCloture} onOpenChange={setConfirmerCloture}>
        <DialogContent className={DIALOG_CONTENU}>
          <div className={DIALOG_CORPS}>
            <DialogHeader>
              <DialogTitle>Clôturer la période ?</DialogTitle>
              <DialogDescription>
                La période ne pourra plus être relancée ni corrigée. Les montants retenus sont reportés dans la SROT.
              </DialogDescription>
            </DialogHeader>
          </div>
          <DialogFooter className={DIALOG_PIED}>
            <button type="button" className={BOUTON} onClick={() => setConfirmerCloture(false)}>
              Annuler
            </button>
            <button type="button" className={BOUTON_VERT} style={{ background: SOF_VERT }} disabled={cloturer.isPending} onClick={() => void lancerCloture()}>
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
    <div className="rounded-lg border border-[#e2e8f0] bg-white px-4 py-10 text-center text-[13.5px] text-[#64748b]">{children}</div>
  );
}

function Section({ titre, sousTitre, outils, children }: { titre: string; sousTitre?: ReactNode; outils?: ReactNode; children: ReactNode }) {
  return (
    <section className="min-w-0 overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
      <div className="flex flex-wrap items-end gap-x-4 gap-y-3 border-b border-[#e2e8f0] bg-white px-4 py-3">
        <div className="flex min-w-0 shrink-0 flex-col gap-0.5 pb-0.5">
          <span className="text-[15px] font-semibold text-[#0f172a]">{titre}</span>
          {sousTitre ? <span className="text-[12.5px] text-[#64748b]">{sousTitre}</span> : null}
        </div>
        {outils ? (
          <div className="flex min-w-0 flex-1 flex-wrap items-end justify-end gap-x-3.5 gap-y-3">{outils}</div>
        ) : null}
      </div>
      {children}
    </section>
  );
}

function BadgeStatut({ l }: { l: OperationDouane }) {
  const c = COULEURS_STATUT[l.statut];
  return (
    <span className="inline-flex h-[22px] items-center whitespace-nowrap rounded-full px-2 text-[11.5px] font-semibold" style={{ background: c.fond, color: c.texte }}>
      {l.statut_libelle}
    </span>
  );
}

function BandeauExecution({
  synthese,
  progression,
  erreur,
}: {
  synthese: SyntheseDouane | undefined;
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
          L’extraction de tous les comptes du référentiel peut prendre une minute.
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
  libelleTotal = "ligne(s)",
  resume,
  classe,
}: {
  page: number;
  pages: number;
  total: number;
  parPage: number;
  chargement: boolean;
  onPage: (p: number) => void;
  onParPage: (n: number) => void;
  libelleTotal?: string;
  resume?: ReactNode;
  classe?: string;
}) {
  return (
    <div
      className={cn(
        "flex flex-wrap items-center justify-between gap-3 border-t border-[#e2e8f0] bg-[#f8fafc] px-4 py-2.5 text-[13px] text-[#475569]",
        classe,
      )}
    >
      <span>
        {total.toLocaleString("fr-FR")} {libelleTotal}
        {resume}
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

type Colonne = { titre: string; droite?: boolean; largeur: string; rendu: (l: OperationDouane) => ReactNode };

function Tableau({ colonnes, lignes, vide, onLigne }: { colonnes: Colonne[]; lignes: OperationDouane[]; vide: string; onLigne: (l: OperationDouane) => void }) {
  return (
    <div className="overflow-x-auto">
      <table className={cn(TABLE_CLS, "min-w-[980px]")} style={TABLE_STYLE}>
        <thead>
          <tr className={THEAD_TR}>
            {colonnes.map((c) => (
              <th
                key={c.titre}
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
                role="button"
                tabIndex={0}
                aria-label={`Détail ${l.compte} ${l.montant}`}
                className={cn(
                  LIGNE_HOVER_CLS,
                  "min-h-[44px] cursor-pointer focus-visible:outline-none focus-visible:[&>td]:bg-[#f8fafc]",
                  l.statut === "ECARTEE" && "text-[#94a3b8]",
                )}
                style={LIGNE_HOVER_STYLE}
                onClick={() => onLigne(l)}
                onKeyDown={(e) => {
                  if (e.key === "Enter" || e.key === " ") {
                    e.preventDefault();
                    onLigne(l);
                  }
                }}
              >
                {colonnes.map((c) => (
                  <td key={c.titre} className={cn(TD_CLS, "min-w-0", c.droite && "text-right")}>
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

function Liste({
  libelle,
  valeur,
  options,
  onChange,
  tous = "Tous",
  desactive = false,
  sansTous = false,
}: {
  libelle: string;
  valeur: string;
  options: Array<{ valeur: string; libelle: string }>;
  onChange: (v: string) => void;
  tous?: string;
  desactive?: boolean;
  /** Pas d’option « Tous » (valeur imposée). */
  sansTous?: boolean;
}) {
  return (
    <label className="flex flex-col gap-1 text-[11px] font-semibold tracking-[0.05em] text-[#64748b] uppercase">
      {libelle}
      <select
        aria-label={libelle}
        disabled={desactive}
        className={cn(CHAMP, "max-w-[240px] normal-case tracking-normal", desactive && "cursor-not-allowed bg-[#f1f5f9] text-[#475569]")}
        value={valeur}
        onChange={(e) => onChange(e.target.value)}
      >
        {sansTous ? null : <option value="">{tous}</option>}
        {options.map((o) => (
          <option key={o.valeur} value={o.valeur}>
            {o.libelle}
          </option>
        ))}
      </select>
    </label>
  );
}

function Recherche({ valeur, onChange, placeholder }: { valeur: string; onChange: (v: string) => void; placeholder: string }) {
  return (
    <label className={cn(ETIQUETTE, "min-w-[180px] flex-1 basis-[200px]")}>
      Recherche
      <div className="relative">
        <Search size={14} className="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-[#94a3b8]" />
        <input
          type="search"
          aria-label="Recherche"
          className={cn(CHAMP, "w-full min-w-[200px] pl-8 normal-case tracking-normal")}
          placeholder={placeholder}
          value={valeur}
          onChange={(e) => onChange(e.target.value)}
        />
      </div>
    </label>
  );
}

/** Date comptable, et date retenue si elle a été corrigée. */
function DateLigne({ l }: { l: OperationDouane }) {
  return (
    <span className="flex min-w-0 flex-col">
      <span style={MONO}>{dateFr(l.d_cpta)}</span>
      {l.date_encaissement ? (
        <span className="truncate text-[11.5px] font-semibold text-[#b45309]" title="Date d’encaissement retenue">
          → {dateFr(l.date_encaissement)}
        </span>
      ) : null}
    </span>
  );
}

// ------------------------------------------------------------------ Synthèse

function OngletSynthese({
  synthese,
  unite,
  onOnglet,
}: {
  synthese: SyntheseDouane;
  unite: UniteMontant;
  onOnglet: (o: Onglet, filtres?: FiltresOperationsDouane) => void;
}) {
  const c = synthese.conservation;
  const carte = (cle: string, titre: string, montant: string, detail: string, couleur: string, action?: () => void) => (
    <button
      key={cle}
      type="button"
      onClick={action}
      disabled={!action}
      className="flex flex-col gap-1 rounded-lg border border-[#e2e8f0] bg-white text-left enabled:hover:border-[#2a7f62]"
      style={{ padding: "12px 14px", borderTop: `3px solid ${couleur}` }}
    >
      <span className="text-[11.5px] font-semibold tracking-[0.04em] text-[#64748b] uppercase">{titre}</span>
      <span className="text-[19px] font-semibold text-[#0f172a]" style={MONO}>
        {formaterSelonUnite(montant, unite)}
      </span>
      <span className="text-[12.5px] text-[#64748b]">{detail}</span>
    </button>
  );
  const ecartee = synthese.statuts.find((s) => s.statut === "ECARTEE");

  return (
    <div className="flex flex-col gap-[18px]">
      <div className="grid gap-3" style={{ gridTemplateColumns: "repeat(auto-fit, minmax(min(100%, 230px), 1fr))" }}>
        {[
          carte(
            "total",
            "Total du mois",
            synthese.total.montant,
            `${synthese.total.nombre.toLocaleString("fr-FR")} opération(s) retenue(s)`,
            "#1e6650",
          ),
          ...synthese.par_nature.map((n) =>
            carte(
              n.nature,
              n.libelle,
              n.montant,
              `${n.nombre.toLocaleString("fr-FR")} ${n.nature === "RUSID" ? "ligne(s) RUSID" : "opération(s)"}`,
              n.nature === "RUSID" ? "#3730a3" : "#047857",
              () => onOnglet(n.nature === "RUSID" ? "rusid" : "operations"),
            ),
          ),
          carte(
            "ecartee",
            "Écartées",
            ecartee?.montant ?? "0.00",
            `${(ecartee?.nombre ?? 0).toLocaleString("fr-FR")} ligne(s), non comptée(s)`,
            "#475569",
            () => onOnglet("corrections"),
          ),
        ]}
      </div>

      <div className="grid items-start gap-[18px] lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)]">
        <Section titre="Total par type" sousTitre="Lignes retenues dont le mois tombe dans la période (date d’encaissement retenue, sinon comptable).">
          <div className="overflow-x-auto">
            <table className={TABLE_CLS} style={TABLE_STYLE}>
              <thead>
                <tr className={THEAD_TR}>
                  <th className={cn(TH_CLS, "px-4 text-left")}>Type</th>
                  <th className={cn(TH_CLS, "text-left")}>Nature</th>
                  <th className={cn(TH_CLS, "text-right")}>Opérations</th>
                  <th className={cn(TH_CLS, "px-4 text-right")}>Montant</th>
                </tr>
              </thead>
              <tbody>
                {synthese.par_type.map((t) => (
                  <tr key={t.type} className={LIGNE_HOVER_CLS} style={LIGNE_HOVER_STYLE}>
                    <td className={cn(TD_CLS, "px-4")}>
                      <button
                        type="button"
                        className="font-medium text-[#1e6650] hover:underline"
                        onClick={() => onOnglet(t.nature === "RUSID" ? "rusid" : "operations", { type: t.type })}
                      >
                        {t.libelle}
                      </button>
                    </td>
                    <td className={cn(TD_CLS, "text-[#475569]")}>{t.nature_libelle}</td>
                    <td className={cn(TD_CLS, "text-right")} style={MONO}>
                      {t.nombre.toLocaleString("fr-FR")}
                    </td>
                    <td className={cn(TD_CLS, "px-4 text-right")} style={MONO}>
                      {formaterSelonUnite(t.montant, unite)}
                    </td>
                  </tr>
                ))}
                <tr className="font-semibold text-[#1e6650]">
                  <td className={cn(TD_CLS, "bg-[#e3f1ea] px-4")} colSpan={2}>
                    Total douane
                  </td>
                  <td className={cn(TD_CLS, "bg-[#e3f1ea] text-right")} style={MONO}>
                    {synthese.total.nombre.toLocaleString("fr-FR")}
                  </td>
                  <td className={cn(TD_CLS, "bg-[#e3f1ea] px-4 text-right")} style={MONO}>
                    {formaterSelonUnite(synthese.total.montant, unite)}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </Section>

        <div className="flex flex-col gap-[18px]">
          <Section titre="Règle de conservation" sousTitre="Aucune ligne n’est supprimée : le total extrait se répartit entre retenues et écartées.">
            <div className="px-4 py-2 text-[13px]">
              {[
                ["", "Total extrait", c.extrait],
                ["=", "Retenues", c.retenu],
                ["+", "Écartées", c.ecarte],
              ].map(([signe, libelle, montant]) => (
                <div key={libelle} className="flex items-center justify-between gap-3 border-b border-[#eef2f4] py-2">
                  <span className="text-[#334155]">
                    <span className="mr-2 inline-block w-3 text-[#94a3b8]">{signe}</span>
                    {libelle}
                  </span>
                  <span style={MONO}>{formaterSelonUnite(montant, unite)}</span>
                </div>
              ))}
              <div className="flex items-center justify-between py-2.5 font-semibold">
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

          <Section titre="Alertes" sousTitre={synthese.alertes.length === 0 ? "Aucune alerte." : `${synthese.alertes.length} point(s) à traiter`}>
            {synthese.alertes.length === 0 ? (
              <p className="m-0 px-4 py-3 text-[13px] text-[#64748b]">Rien à traiter pour cette période.</p>
            ) : (
              <ul className="m-0 list-none divide-y divide-[#eef2f4] p-0">
                {synthese.alertes.map((a, i) => (
                  <li key={`${a.genre}-${a.compte ?? a.type ?? ""}-${i}`} className="flex flex-wrap items-start justify-between gap-3 px-4 py-3">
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
                    {a.genre === "compte_non_reference" || a.genre === "compte_sans_type" ? (
                      <Link className={PETIT_BOUTON} to={`${CHEMIN_REFERENTIEL}?onglet=comptes`}>
                        Référentiel des comptes
                      </Link>
                    ) : a.genre === "type_sans_ligne_srot" ? (
                      <Link className={PETIT_BOUTON} to={`${CHEMIN_REFERENTIEL}?onglet=types`}>
                        Types de comptes
                      </Link>
                    ) : a.genre === "date_reportee" || a.genre === "date_rattachee" ? (
                      <button type="button" className={PETIT_BOUTON} onClick={() => onOnglet("corrections")}>
                        Voir les corrections
                      </button>
                    ) : null}
                  </li>
                ))}
              </ul>
            )}
          </Section>
        </div>
      </div>
    </div>
  );
}

// ------------------------------------------------------------------ Opérations Hors RUSID et RUSID

function OngletLignes({
  nature,
  contexte,
  unite,
  modifiable,
  filtresInitiaux,
}: {
  nature: NatureDouane;
  contexte: ContexteRequetesSof;
  unite: UniteMontant;
  modifiable: boolean;
  filtresInitiaux: FiltresOperationsDouane;
}) {
  if (nature === "HORS_RUSID") {
    return (
      <OngletHorsRusidComptes
        contexte={contexte}
        unite={unite}
        modifiable={modifiable}
        filtresInitiaux={filtresInitiaux}
      />
    );
  }
  return (
    <OngletRusidLignes
      contexte={contexte}
      unite={unite}
      modifiable={modifiable}
      filtresInitiaux={filtresInitiaux}
    />
  );
}

/** Hors RUSID : synthèse par compte (Types verticaux + DOMF), détail opérations en dialogue. */
function OngletHorsRusidComptes({
  contexte,
  unite,
  modifiable,
  filtresInitiaux,
}: {
  contexte: ContexteRequetesSof;
  unite: UniteMontant;
  modifiable: boolean;
  filtresInitiaux: FiltresOperationsDouane;
}) {
  const [filtres, setFiltres] = useState<FiltresOperationsDouane>({
    ...filtresInitiaux,
    nature: "HORS_RUSID",
    resume_comptes: true,
    page: 1,
    par_page: 100,
  });
  const [compteOuvert, setCompteOuvert] = useState<ResumeCompteDouane | null>(null);
  const changer = (f: Partial<FiltresOperationsDouane>) =>
    setFiltres((a) => ({ ...a, ...f, page: 1, nature: "HORS_RUSID", resume_comptes: true, par_page: 100 }));

  const resume = useQuery(optionsOperationsDouane(contexte, filtres));

  const options = resume.data?.options;
  const typesAffiches = (options?.types ?? []).filter((t) => t.valeur !== "RUSID");
  const comptes: ResumeCompteDouane[] = (resume.data?.comptes ?? []).map((c) => ({
    compte: c.compte,
    libelle: c.libelle,
    type: c.type,
    type_libelle: c.type_libelle,
    nombre: c.nombre,
    montant: Number(c.montant) || 0,
  }));

  return (
    <>
      <section className="min-w-0 overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
        <div className="flex flex-wrap items-end gap-x-4 gap-y-3 border-b border-[#e2e8f0] bg-white px-4 py-3">
          <label className={cn(ETIQUETTE, "shrink-0 text-center")}>
            Comptes
            <span className={cn(CHAMP, "inline-flex min-w-[72px] items-center justify-center text-center font-semibold tabular-nums")}>
              {resume.isPending ? "…" : comptes.length}
            </span>
          </label>
          <div className="flex min-w-0 flex-1 flex-wrap items-end justify-end gap-x-3.5 gap-y-3">
            <Recherche
              valeur={filtres.recherche ?? ""}
              placeholder="Compte, tiers, n° règlement…"
              onChange={(v) => changer({ recherche: v || undefined })}
            />
            <Liste
              libelle="Type"
              valeur={filtres.type ?? ""}
              options={typesAffiches}
              tous="Tous les types"
              onChange={(v) => changer({ type: v || undefined })}
            />
            <Liste
              libelle="Disponibilité"
              valeur={filtres.disponibilite ?? ""}
              options={options?.disponibilites ?? []}
              tous="N et B"
              onChange={(v) => changer({ disponibilite: v || undefined })}
            />
            <Liste
              libelle="Statut"
              valeur={filtres.statut ?? ""}
              options={options?.statuts ?? []}
              onChange={(v) => changer({ statut: v || undefined })}
            />
          </div>
        </div>

        {resume.isPending ? (
          <Chargement compact />
        ) : resume.isError ? (
          <Vide>{messageErreur(resume.error)}</Vide>
        ) : (
          <TableauComptesHorsRusid comptes={comptes} unite={unite} onCompte={setCompteOuvert} />
        )}
      </section>
      {compteOuvert ? (
        <DialogOperationsCompte
          resume={compteOuvert}
          contexte={contexte}
          unite={unite}
          modifiable={modifiable}
          filtresBase={filtres}
          onFermer={() => setCompteOuvert(null)}
        />
      ) : null}
    </>
  );
}

function TableauComptesHorsRusid({
  comptes,
  unite,
  onCompte,
}: {
  comptes: ResumeCompteDouane[];
  unite: UniteMontant;
  onCompte: (c: ResumeCompteDouane) => void;
}) {
  if (comptes.length === 0) {
    return <div className="px-4 py-8 text-center text-[13.5px] text-[#64748b]">Aucun compte pour ces critères.</div>;
  }

  return (
    <div className="overflow-x-auto">
      <table className={cn(TABLE_CLS, "min-w-[640px]")} style={TABLE_STYLE}>
        <thead>
          <tr className={THEAD_TR}>
            <th className={cn(TH_CLS, "w-16 min-w-[64px] text-center")}>Types</th>
            <th className={cn(TH_CLS, "text-left")}>Compte</th>
            <th className={cn(TH_CLS, "text-left")}>Libellé</th>
            <th className={cn(TH_CLS, "text-right")}>DOMF</th>
          </tr>
        </thead>
        <tbody>
          {comptes.map((c, index) => {
            const nouveauGroupe = index === 0 || comptes[index - 1]!.type !== c.type;
            const finGroupe = index === comptes.length - 1 || comptes[index + 1]!.type !== c.type;
            let tailleGroupe = 1;
            if (nouveauGroupe) {
              while (index + tailleGroupe < comptes.length && comptes[index + tailleGroupe]!.type === c.type) {
                tailleGroupe += 1;
              }
            }
            const separateurBloc = finGroupe && index < comptes.length - 1;
            return (
              <Fragment key={c.compte}>
                <tr
                  role="button"
                  tabIndex={0}
                  aria-label={`Compte ${c.compte}`}
                  className={cn(
                    LIGNE_HOVER_CLS,
                    "cursor-pointer focus-visible:outline-none focus-visible:[&>td]:bg-[#f8fafc]",
                    separateurBloc && "[&>td]:border-b-2 [&>td]:border-b-[#94a3b8]",
                  )}
                  style={LIGNE_HOVER_STYLE}
                  onClick={() => onCompte(c)}
                  onKeyDown={(e) => {
                    if (e.key === "Enter" || e.key === " ") {
                      e.preventDefault();
                      onCompte(c);
                    }
                  }}
                >
                  {nouveauGroupe ? (
                    <td
                      rowSpan={tailleGroupe}
                      className={cn(
                        "rd-type border border-[#cbd5e1] bg-[#e3f1ea] px-1.5 py-2.5 text-center align-middle",
                        tailleGroupe <= 3 ? "min-w-[72px] w-[72px]" : "min-w-[64px] w-16",
                      )}
                    >
                      <span
                        className={cn(
                          "inline-block text-[14px] font-bold leading-tight tracking-[0.06em] text-[#1e6650]",
                          tailleGroupe <= 3 ? "whitespace-pre-line" : "whitespace-nowrap",
                        )}
                        style={{ writingMode: "vertical-rl", transform: "rotate(180deg)" }}
                        title={c.type_libelle}
                      >
                        {tailleGroupe <= 3
                          ? c.type_libelle.trim().split(/\s+/).join("\n")
                          : c.type_libelle}
                      </span>
                    </td>
                  ) : null}
                  <td className={cn(TD_CLS, "font-semibold")} style={MONO}>
                    {c.compte}
                  </td>
                  <td className={TD_CLS}>{c.libelle || "—"}</td>
                  <td className={cn(TD_CLS, "text-right font-semibold")} style={MONO}>
                    {formaterSelonUnite(c.montant.toFixed(2), unite)}
                  </td>
                </tr>
              </Fragment>
            );
          })}
        </tbody>
      </table>
    </div>
  );
}

function DialogOperationsCompte({
  resume,
  contexte,
  unite,
  modifiable,
  filtresBase,
  onFermer,
}: {
  resume: ResumeCompteDouane;
  contexte: ContexteRequetesSof;
  unite: UniteMontant;
  modifiable: boolean;
  filtresBase: FiltresOperationsDouane;
  onFermer: () => void;
}) {
  const [pageNum, setPageNum] = useState(1);
  const [parPage, setParPage] = useState(25);
  const [detail, setDetail] = useState<OperationDouane | null>(null);
  const filtres: FiltresOperationsDouane = {
    ...filtresBase,
    nature: "HORS_RUSID",
    compte: resume.compte,
    resume_comptes: undefined,
    page: pageNum,
    par_page: parPage,
  };
  const page = useQuery(optionsOperationsDouane(contexte, filtres));

  const colonnes: Colonne[] = [
    { titre: "Date", largeur: "110px", rendu: (l) => <DateLigne l={l} /> },
    { titre: "N° règlement", largeur: "120px", rendu: (l) => <span style={MONO}>{l.n_regl ?? "—"}</span> },
    { titre: "Tiers", largeur: "minmax(180px,1.4fr)", rendu: (l) => <span className="truncate">{l.libelle ?? "—"}</span> },
    { titre: "Poste", largeur: "70px", rendu: (l) => <span style={MONO}>{l.poste ?? ""}</span> },
    { titre: "Dispo.", largeur: "64px", rendu: (l) => <span title={l.disponibilite_libelle ?? undefined}>{l.disponibilite ?? ""}</span> },
    { titre: "Montant", droite: true, largeur: "140px", rendu: (l) => <span style={MONO}>{formaterSelonUnite(l.montant, unite)}</span> },
    { titre: "Statut", largeur: "110px", rendu: (l) => <BadgeStatut l={l} /> },
  ];

  return (
    <>
      <Dialog open onOpenChange={(o) => !o && onFermer()}>
        <DialogContent className={cn(DIALOG_CONTENU, "sm:max-w-[min(1100px,calc(100vw-2rem))]")}>
          <DialogHeader className="shrink-0 space-y-1 border-b border-[#e2e8f0] px-4 py-3 text-left">
            <DialogTitle className="text-[16px] font-semibold text-[#0f172a]" style={MONO}>
              {resume.compte}
            </DialogTitle>
            <DialogDescription className="text-[13px] text-[#64748b]">
              {resume.libelle || resume.type_libelle} · {resume.nombre.toLocaleString("fr-FR")} opération(s) · DOMF{" "}
              {formaterSelonUnite(resume.montant.toFixed(2), unite)}. Cliquez une ligne pour la corriger.
            </DialogDescription>
          </DialogHeader>
          <div className="min-h-0 flex-1 overflow-y-auto">
            {page.isPending ? (
              <Chargement compact />
            ) : page.isError ? (
              <Vide>{messageErreur(page.error)}</Vide>
            ) : (
              <Tableau
                colonnes={colonnes}
                lignes={page.data.lignes}
                vide="Aucune opération pour ce compte."
                onLigne={setDetail}
              />
            )}
          </div>
          <DialogFooter className="m-0 flex shrink-0 flex-col-reverse gap-3 border-t border-[#e2e8f0] bg-[#f8fafc] px-4 py-2.5 sm:flex-row sm:items-center sm:justify-between">
            {page.data ? (
              <Pagination
                page={page.data.page}
                pages={page.data.pages}
                total={page.data.total}
                parPage={page.data.par_page}
                chargement={page.isFetching}
                libelleTotal="opération(s)"
                resume={<> · {formaterSelonUnite(page.data.montant, unite)}</>}
                onPage={setPageNum}
                onParPage={(n) => {
                  setParPage(n);
                  setPageNum(1);
                }}
                classe="min-w-0 flex-1 border-0 bg-transparent p-0"
              />
            ) : (
              <span />
            )}
            <button type="button" className={cn(BOUTON, "shrink-0")} onClick={onFermer}>
              Fermer
            </button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
      {detail ? (
        <DialogLigne
          ligne={detail}
          contexte={contexte}
          unite={unite}
          modifiable={modifiable}
          onFermer={() => setDetail(null)}
        />
      ) : null}
    </>
  );
}

function OngletRusidLignes({
  contexte,
  unite,
  modifiable,
  filtresInitiaux,
}: {
  contexte: ContexteRequetesSof;
  unite: UniteMontant;
  modifiable: boolean;
  filtresInitiaux: FiltresOperationsDouane;
}) {
  const [filtres, setFiltres] = useState<FiltresOperationsDouane>({
    ...filtresInitiaux,
    nature: "RUSID",
    type: "RUSID",
    page: 1,
    par_page: 25,
  });
  const page = useQuery(optionsOperationsDouane(contexte, filtres));
  const [detail, setDetail] = useState<OperationDouane | null>(null);
  const changer = (f: Partial<FiltresOperationsDouane>) =>
    setFiltres((a) => ({ ...a, ...f, page: 1, nature: "RUSID", type: "RUSID" }));
  const options = page.data?.options;
  const comptesAffiches = (options?.comptes ?? []).filter((c) => /\brusid\b/i.test(c.libelle));
  const compteRusidUnique = comptesAffiches.length === 1 ? comptesAffiches[0]!.valeur : null;

  const colonnes: Colonne[] = [
    { titre: "Mois", largeur: "140px", rendu: (l) => <span className="font-medium">{l.mois ?? "—"}</span> },
    {
      titre: "Poste comptable",
      largeur: "minmax(220px,1.6fr)",
      rendu: (l) => (
        <span className="flex min-w-0 flex-col">
          <span className="truncate font-medium">{l.libelle ?? "—"}</span>
          <span className="text-[11.5px] text-[#64748b]" style={MONO}>
            {l.poste ?? ""}
          </span>
        </span>
      ),
    },
    { titre: "Compte", largeur: "minmax(160px,1fr)", rendu: (l) => <span style={MONO}>{l.compte}</span> },
    { titre: "Lignes", droite: true, largeur: "90px", rendu: (l) => <span style={MONO}>{l.nb_lignes}</span> },
    { titre: "Montant", droite: true, largeur: "150px", rendu: (l) => <span style={MONO}>{formaterSelonUnite(l.montant, unite)}</span> },
    { titre: "Statut", largeur: "110px", rendu: (l) => <BadgeStatut l={l} /> },
  ];

  return (
    <>
      <section className="min-w-0 overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
        <div className="flex flex-wrap items-end gap-x-4 gap-y-3 border-b border-[#e2e8f0] bg-white px-4 py-3">
          <label className={cn(ETIQUETTE, "shrink-0 text-center")}>
            RUSID
            <span className={cn(CHAMP, "inline-flex min-w-[72px] items-center justify-center text-center font-semibold tabular-nums")}>
              {page.isPending ? "…" : (page.data?.total ?? 0)}
            </span>
          </label>
          <div className="flex min-w-0 flex-1 flex-wrap items-end justify-end gap-x-3.5 gap-y-3">
            <Recherche
              valeur={filtres.recherche ?? ""}
              placeholder="Poste, compte, montant…"
              onChange={(v) => changer({ recherche: v || undefined })}
            />
            <Liste
              libelle="Type"
              valeur="RUSID"
              options={[{ valeur: "RUSID", libelle: "RUSID" }]}
              sansTous
              desactive
              onChange={() => undefined}
            />
            <Liste
              libelle="Compte"
              valeur={compteRusidUnique ?? filtres.compte ?? ""}
              options={comptesAffiches.length > 0 ? comptesAffiches : (options?.comptes ?? [])}
              tous="Tous les comptes"
              sansTous={compteRusidUnique != null}
              desactive={compteRusidUnique != null}
              onChange={(v) => changer({ compte: v || undefined })}
            />
            <Liste libelle="Statut" valeur={filtres.statut ?? ""} options={options?.statuts ?? []} onChange={(v) => changer({ statut: v || undefined })} />
          </div>
        </div>
        {page.isPending ? (
          <Chargement compact />
        ) : page.isError ? (
          <Vide>{messageErreur(page.error)}</Vide>
        ) : (
          <>
            <Tableau
              colonnes={colonnes}
              lignes={page.data.lignes}
              vide="Aucun montant RUSID pour ces critères."
              onLigne={setDetail}
            />
            <Pagination
              page={page.data.page}
              pages={page.data.pages}
              total={page.data.total}
              parPage={page.data.par_page}
              chargement={page.isFetching}
              libelleTotal="ligne(s) RUSID"
              resume={<> · {formaterSelonUnite(page.data.montant, unite)}</>}
              onPage={(p) => setFiltres((a) => ({ ...a, page: p }))}
              onParPage={(n) => setFiltres((a) => ({ ...a, par_page: n, page: 1 }))}
            />
          </>
        )}
      </section>
      {detail ? <DialogLigne ligne={detail} contexte={contexte} unite={unite} modifiable={modifiable} onFermer={() => setDetail(null)} /> : null}
    </>
  );
}

// ------------------------------------------------------------------ Corrections

function OngletCorrections({ contexte, unite, modifiable }: { contexte: ContexteRequetesSof; unite: UniteMontant; modifiable: boolean }) {
  const [filtres, setFiltres] = useState<FiltresOperationsDouane>({ corrigees: true, page: 1, par_page: 25 });
  const page = useQuery(optionsOperationsDouane(contexte, filtres));
  const [detail, setDetail] = useState<OperationDouane | null>(null);

  const colonnes: Colonne[] = [
    { titre: "Date comptable", largeur: "120px", rendu: (l) => <span style={MONO}>{dateFr(l.d_cpta)}</span> },
    {
      titre: "Correction",
      largeur: "minmax(170px,1fr)",
      rendu: (l) =>
        l.statut === "ECARTEE" ? (
          <span className="flex items-center gap-1.5 font-semibold text-[#475569]">
            <XCircle size={14} /> Écartée
          </span>
        ) : (
          <span className="flex items-center gap-1.5 font-semibold text-[#b45309]">
            <CalendarClock size={14} /> Encaissée le {dateFr(l.date_encaissement)}
          </span>
        ),
    },
    {
      titre: "Compte",
      largeur: "minmax(160px,1fr)",
      rendu: (l) => (
        <span className="flex min-w-0 flex-col">
          <span style={MONO}>{l.compte}</span>
          <span className="truncate text-[11.5px] text-[#64748b]">{l.nature === "RUSID" ? `RUSID · ${l.mois ?? ""}` : (l.libelle ?? "")}</span>
        </span>
      ),
    },
    { titre: "Montant", droite: true, largeur: "150px", rendu: (l) => <span style={MONO}>{formaterSelonUnite(l.montant, unite)}</span> },
    { titre: "Motif", largeur: "minmax(220px,1.6fr)", rendu: (l) => <span className="truncate" title={l.motif ?? undefined}>{l.motif ?? "—"}</span> },
    {
      titre: "Par",
      largeur: "minmax(140px,0.8fr)",
      rendu: (l) => (
        <span className="flex min-w-0 flex-col text-[12px]">
          <span className="truncate">{l.decide_par ?? "—"}</span>
          <span className="text-[#64748b]">{dateHeureFr(l.decide_le)}</span>
        </span>
      ),
    },
  ];

  return (
    <>
      <div className="mb-[18px] rounded-lg border border-[#e2e8f0] bg-white px-4 py-3 text-[13px] text-[#475569]">
        Deux cas, rares : une recette comptabilisée sur une autre période que son encaissement (saisir la{" "}
        <strong>date d’encaissement retenue</strong>), ou une erreur de comptabilisation signalée par la Direction des Recettes (
        <strong>écarter</strong> l’opération). Le motif est obligatoire et chaque correction est journalisée. Pour corriger une ligne,
        ouvrez-la depuis « Opérations Hors RUSID » ou « RUSID ».
      </div>
      <Section titre="Corrections de la période" sousTitre="Lignes de cette extraction dont la date ou le statut a été corrigé.">
        {page.isPending ? (
          <Chargement compact />
        ) : page.isError ? (
          <Vide>{messageErreur(page.error)}</Vide>
        ) : (
          <>
            <Tableau colonnes={colonnes} lignes={page.data.lignes} vide="Aucune correction pour cette période." onLigne={setDetail} />
            <Pagination
              page={page.data.page}
              pages={page.data.pages}
              total={page.data.total}
              parPage={page.data.par_page}
              chargement={page.isFetching}
              libelleTotal="correction(s)"
              onPage={(p) => setFiltres((a) => ({ ...a, page: p }))}
              onParPage={(n) => setFiltres((a) => ({ ...a, par_page: n, page: 1 }))}
            />
          </>
        )}
      </Section>
      {detail ? <DialogLigne ligne={detail} contexte={contexte} unite={unite} modifiable={modifiable} onFermer={() => setDetail(null)} /> : null}
    </>
  );
}

// ------------------------------------------------------------------ détail et corrections d'une ligne

function Champ({ libelle, children }: { libelle: string; children: ReactNode }) {
  return (
    <div className="flex flex-col gap-0.5">
      <span className="text-[11px] font-semibold tracking-[0.04em] text-[#64748b] uppercase">{libelle}</span>
      <span className="text-[13px] text-[#0f172a]">{children}</span>
    </div>
  );
}

function DialogLigne({
  ligne,
  contexte,
  unite,
  modifiable,
  onFermer,
}: {
  ligne: OperationDouane;
  contexte: ContexteRequetesSof;
  unite: UniteMontant;
  modifiable: boolean;
  onFermer: () => void;
}) {
  const mutation = useDeciderDouaneMutation(contexte);
  const [action, setAction] = useState<"corriger_date" | "ecarter" | null>(null);
  const [date, setDate] = useState(ligne.date_encaissement ?? ligne.d_cpta);
  const [motif, setMotif] = useState("");
  const [erreurs, setErreurs] = useState<Record<string, string>>({});
  const corrigee = ligne.statut === "ECARTEE" || ligne.date_encaissement !== null;

  async function decider(decision: DecisionDouane) {
    setErreurs({});
    try {
      const res = await mutation.mutateAsync(decision);
      toast.success(res.message);
      onFermer();
    } catch (e) {
      const champs = erreursChamps(e);
      setErreurs(champs);
      if (Object.keys(champs).length === 0) toast.error(messageErreur(e));
    }
  }

  return (
    <Dialog open onOpenChange={(o) => (o ? null : onFermer())}>
      <DialogContent className={DIALOG_CONTENU}>
        <div className={DIALOG_CORPS}>
          <DialogHeader>
            <DialogTitle>
              {ligne.nature === "RUSID" ? "Montant RUSID" : "Opération"} · {ligne.compte}
            </DialogTitle>
            <DialogDescription>
              {ligne.type_libelle ?? ligne.compte_libelle ?? ""} · {ligne.nature_libelle}
            </DialogDescription>
          </DialogHeader>
          <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
            <Champ libelle="Montant">
              <span style={MONO}>{formaterSelonUnite(ligne.montant, unite)}</span>
            </Champ>
            <Champ libelle="Date comptable">{dateFr(ligne.d_cpta)}</Champ>
            <Champ libelle="Mois compté">{ligne.mois ?? "—"}</Champ>
            {ligne.nature === "RUSID" ? (
              <>
                <Champ libelle="Poste comptable">
                  {ligne.poste} · {ligne.libelle}
                </Champ>
                <Champ libelle="Lignes Oracle">{ligne.nb_lignes}</Champ>
              </>
            ) : (
              <>
                <Champ libelle="N° règlement">{ligne.n_regl ?? "—"}</Champ>
                <Champ libelle="Tiers">{ligne.libelle ?? "—"}</Champ>
                <Champ libelle="Disponibilité">{ligne.disponibilite_libelle ?? "—"}</Champ>
                <Champ libelle="Poste comptable">{ligne.poste ?? "—"}</Champ>
                <Champ libelle="Nature de recette">{ligne.c_nat ?? "—"}</Champ>
              </>
            )}
            <Champ libelle="Statut">
              <BadgeStatut l={ligne} />
            </Champ>
          </div>
          {corrigee ? (
            <div className="rounded-md border border-[#fde68a] bg-[#fffbeb] px-3 py-2 text-[12.5px] text-[#92400e]">
              {ligne.statut === "ECARTEE" ? "Écartée" : `Date d’encaissement retenue : ${dateFr(ligne.date_encaissement)}`}
              {ligne.motif ? ` · ${ligne.motif}` : ""}
              {ligne.decide_par ? ` · ${ligne.decide_par}, ${dateHeureFr(ligne.decide_le)}` : ""}
            </div>
          ) : null}

          {modifiable && action ? (
            <div className="flex flex-col gap-3 rounded-md border border-[#e2e8f0] p-3">
              {action === "corriger_date" ? (
                <label className="flex flex-col gap-1.5 text-[13px] font-semibold text-[#334155]">
                  Date d’encaissement retenue
                  <input
                    type="date"
                    aria-label="Date d’encaissement retenue"
                    className={cn(CHAMP, "w-[180px] font-normal")}
                    value={date}
                    onChange={(e) => setDate(e.target.value)}
                  />
                  {erreurs.date_encaissement ? <span className="text-[12px] font-normal text-[#be123c]">{erreurs.date_encaissement}</span> : null}
                </label>
              ) : null}
              <label className="flex flex-col gap-1.5 text-[13px] font-semibold text-[#334155]">
                Motif (obligatoire)
                <textarea
                  aria-label="Motif"
                  className="min-h-[80px] w-full rounded-md border border-[#cbd5e1] p-2.5 text-[13px] font-normal outline-none focus:border-[#2a7f62]"
                  maxLength={500}
                  value={motif}
                  onChange={(e) => setMotif(e.target.value)}
                />
                {erreurs.motif ? <span className="text-[12px] font-normal text-[#be123c]">{erreurs.motif}</span> : null}
              </label>
            </div>
          ) : null}
        </div>
        <DialogFooter className={DIALOG_PIED}>
          <button type="button" className={BOUTON} onClick={action ? () => setAction(null) : onFermer}>
            {action ? "Retour" : "Fermer"}
          </button>
          {modifiable && !action ? (
            <>
              {corrigee ? (
                <button type="button" className={BOUTON} disabled={mutation.isPending} onClick={() => void decider({ action: "annuler", ids: [ligne.id] })}>
                  <Undo2 size={16} />
                  Annuler la correction
                </button>
              ) : null}
              <button type="button" className={BOUTON} onClick={() => setAction("corriger_date")}>
                <CalendarClock size={16} />
                Corriger la date
              </button>
              {ligne.statut !== "ECARTEE" ? (
                <button type="button" className={BOUTON} onClick={() => setAction("ecarter")}>
                  <XCircle size={16} />
                  Écarter
                </button>
              ) : null}
            </>
          ) : null}
          {modifiable && action ? (
            <button
              type="button"
              className={BOUTON_VERT}
              style={{ background: SOF_VERT }}
              disabled={mutation.isPending || motif.trim() === "" || (action === "corriger_date" && date === "")}
              onClick={() =>
                void decider(
                  action === "corriger_date"
                    ? { action, ids: [ligne.id], date_encaissement: date, motif: motif.trim() }
                    : { action, ids: [ligne.id], motif: motif.trim() },
                )
              }
            >
              {mutation.isPending ? <Loader2 size={16} className="animate-spin" /> : null}
              {action === "corriger_date" ? "Enregistrer la date" : "Écarter"}
            </button>
          ) : null}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
