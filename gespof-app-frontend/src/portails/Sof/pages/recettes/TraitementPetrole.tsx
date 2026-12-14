import { useMemo, useState, type ReactNode } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import {
  AlertTriangle,
  Check,
  CheckCheck,
  ChevronLeft,
  ChevronRight,
  CircleCheck,
  Download,
  Loader2,
  Lock,
  Play,
  RotateCcw,
  Search,
} from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofUniteSeg } from "@/portails/Sof/components/SofUniteSeg";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/shared/components/ui/dialog";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import { useAuth } from "@/shared/hooks/use-auth";
import { ErreurApi } from "@/shared/lib/api";
import { cn } from "@/shared/lib/utils";
import { formaterSelonUnite, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import type { ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import {
  optionsOperationsPetrole,
  optionsRdModelPetrole,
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
  type RdModelPetrole,
  type StatutOperationPetrole,
  type SynthesePetrole,
} from "@/portails/Sof/api/recettes/traitement-petrole";

/**
 * Recettes pétrolières › Traitement du mois.
 * Réunit l'ancien « Récapitulatif BEAC » (onglet Contrôle OP BEAC), « Qualification des
 * transferts (1812-201) » (onglet Transferts à qualifier) et « Consolidation par type »
 * (onglets Synthèse et RD Model). Période = plage de la barre du haut.
 */

type Onglet = "synthese" | "transferts" | "operations" | "doublons" | "rd-model" | "controle-beac";

const ONGLETS: Array<{ id: Onglet; libelle: string }> = [
  { id: "synthese", libelle: "Synthèse" },
  { id: "transferts", libelle: "Transferts à qualifier" },
  { id: "operations", libelle: "Opérations" },
  { id: "doublons", libelle: "Doublons 18 / 47" },
  { id: "rd-model", libelle: "RD Model" },
  { id: "controle-beac", libelle: "Contrôle OP BEAC" },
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
  return e instanceof Error ? e.message : "Opération impossible.";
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
  const [unite, setUnite] = useState<UniteMontant>("M");
  const [filtresOperations, setFiltresOperations] = useState<FiltresOperationsPetrole>(FILTRES_INITIAUX);
  const [progression, setProgression] = useState<string | null>(null);
  const [confirmerCloture, setConfirmerCloture] = useState(false);

  const synthese = useQuery(optionsSynthesePetrole(contexte));
  const execution = synthese.data?.execution ?? null;
  const modifiable = estChef && execution !== null && execution.statut === "OUVERTE";

  const extraire = useExtrairePetroleMutation((t) => {
    const etat = t.etat === "EN_ATTENTE" ? "en file d’attente" : "en cours";
    setProgression(`Extraction Oracle ${etat}…`);
  });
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

  async function lancerExtraction() {
    setProgression("Extraction Oracle demandée…");
    try {
      const res = await extraire.mutateAsync();
      const e = res.extraction;
      toast.success(
        e
          ? `${e.operations.toLocaleString("fr-FR")} opération(s) extraite(s), ${e.paiements_op_beac} paiement(s) OP BEAC · décisions conservées.`
          : "Extraction terminée.",
      );
    } catch (e) {
      toast.error(messageErreur(e));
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

  const description = (
    <>
      Du {dateFr(contexte.debut)} au {dateFr(contexte.fin)} : extraction, qualification des transferts,
      <br />
      contrôles, consolidation et report dans la SROT.
    </>
  );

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
  ) : null;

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
      {onglet !== "rd-model" ? <SofUniteSeg value={unite} onChange={setUnite} /> : null}
    </div>
  );

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader title="Traitement du mois" description={description} actions={actions} onglets={barreOnglets} />

      <BandeauExecution synthese={synthese.data} progression={progression} />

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
        ) : onglet === "doublons" ? (
          <OngletDoublons contexte={contexte} unite={unite} modifiable={modifiable} />
        ) : onglet === "rd-model" ? (
          <OngletRdModel contexte={contexte} />
        ) : (
          <OngletControleBeac synthese={synthese.data} unite={unite} />
        )}
      </div>

      <Dialog open={confirmerCloture} onOpenChange={setConfirmerCloture}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Clôturer la période ?</DialogTitle>
            <DialogDescription>
              Les transferts encore à qualifier seront écartés avec le motif « non qualifiée à la clôture ».
              La période ne pourra plus être relancée ni modifiée.
            </DialogDescription>
          </DialogHeader>
          <DialogFooter>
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

function Chargement() {
  return (
    <div className="flex items-center justify-center gap-2 rounded-lg border border-[#e2e8f0] bg-white py-14 text-[13px] text-[#64748b]">
      <Loader2 size={16} className="animate-spin" /> Chargement…
    </div>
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

function BandeauExecution({ synthese, progression }: { synthese: SynthesePetrole | undefined; progression: string | null }) {
  if (progression) {
    return (
      <div className="flex items-center gap-2 rounded-lg border border-[#bfdccf] bg-[#f0f7f4] px-4 py-3 text-[13px] text-[#1e6650]">
        <Loader2 size={16} className="animate-spin" />
        {progression} L’extraction de tous les comptes du référentiel peut prendre plusieurs minutes.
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
}: {
  page: number;
  pages: number;
  total: number;
  parPage: number;
  chargement: boolean;
  onPage: (p: number) => void;
  onParPage: (n: number) => void;
}) {
  return (
    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-[#e2e8f0] bg-[#f8fafc] px-4 py-2.5 text-[13px] text-[#475569]">
      <span>{total.toLocaleString("fr-FR")} opération(s)</span>
      <div className="flex items-center gap-2.5">
        <label className="flex items-center gap-1.5">
          Par page
          <select aria-label="Opérations par page" className={CHAMP} value={parPage} onChange={(e) => onParPage(Number(e.target.value))}>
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

type Colonne<T> = { titre: string; droite?: boolean; largeur: string; rendu: (l: T) => ReactNode };

function Tableau<T extends { id: number }>({ colonnes, lignes, vide, largeurMin = 960 }: { colonnes: Colonne<T>[]; lignes: T[]; vide: string; largeurMin?: number }) {
  const grille = colonnes.map((c) => c.largeur).join(" ");
  return (
    <div className="overflow-x-auto">
      <div style={{ minWidth: largeurMin }}>
        <div className="grid border-b border-[#e2e8f0] bg-[#f8fafc]" style={{ gridTemplateColumns: grille }}>
          {colonnes.map((c, i) => (
            <div
              key={`${c.titre}-${i}`}
              className={cn("px-2.5 py-[9px] text-[11px] font-semibold tracking-[0.05em] text-[#64748b] uppercase", c.droite && "text-right")}
            >
              {c.titre}
            </div>
          ))}
        </div>
        {lignes.length === 0 ? (
          <div className="px-4 py-8 text-center text-[13.5px] text-[#64748b]">{vide}</div>
        ) : (
          lignes.map((l) => (
            <div key={l.id} className="grid min-h-[44px] border-b border-[#eef2f4] text-[13px]" style={{ gridTemplateColumns: grille }}>
              {colonnes.map((c, i) => (
                <div key={i} className={cn("flex min-w-0 items-center px-2.5 py-1.5", c.droite && "justify-end")}>
                  {c.rendu(l)}
                </div>
              ))}
            </div>
          ))
        )}
      </div>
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
function TiersSociete({ l }: { l: OperationPetrole }) {
  return (
    <div className="flex min-w-0 flex-col">
      <span className="truncate font-medium">{l.societe ?? l.tiers ?? "—"}</span>
      <span className="truncate text-[11.5px] text-[#64748b]">
        {l.matricule ? `Matricule ${l.matricule}` : "Sans matricule"}
        {l.societe && l.tiers && l.tiers !== l.societe ? ` · ${l.tiers}` : ""}
      </span>
    </div>
  );
}

// ------------------------------------------------------------------ dialogues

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
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{titre}</DialogTitle>
          <DialogDescription>{description}</DialogDescription>
        </DialogHeader>
        <label className="flex flex-col gap-1.5 text-[13px] font-semibold text-[#334155]">
          Motif (obligatoire)
          <textarea
            aria-label="Motif"
            className="min-h-[90px] rounded-md border border-[#cbd5e1] p-2.5 text-[13px] font-normal outline-none focus:border-[#2a7f62]"
            maxLength={500}
            value={motif}
            onChange={(e) => setMotif(e.target.value)}
          />
        </label>
        {erreur ? <p className="text-[12.5px] text-[#be123c]">{erreur}</p> : null}
        <DialogFooter>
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
      <DialogContent className="max-w-[620px]">
        <DialogHeader>
          <DialogTitle>Qualifier le transfert {ligne.n_regl ?? ""}</DialogTitle>
          <DialogDescription>
            {dateFr(ligne.date)} · {ligne.societe ?? ligne.tiers ?? "—"} · {formaterSelonUnite(ligne.montant, "F")} FCFA
          </DialogDescription>
        </DialogHeader>
        <div className="flex flex-col gap-3.5 text-[13px]">
          <label className="flex flex-col gap-1.5 font-semibold text-[#334155]">
            Type de recette
            <select aria-label="Type de recette" className={CHAMP} value={type} onChange={(e) => setType(e.target.value)}>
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
              <select aria-label="Paiement OP BEAC" className={CHAMP} value={paiement} onChange={(e) => setPaiement(e.target.value)}>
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
                className={CHAMP}
                placeholder="Référence du relevé"
                value={bgfi}
                maxLength={255}
                onChange={(e) => setBgfi(e.target.value)}
              />
            ) : null}
            {erreurs.preuve ? <span className="text-[12px] text-[#be123c]">{erreurs.preuve}</span> : null}
          </fieldset>
        </div>
        <DialogFooter>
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
      <div className="grid gap-3" style={{ gridTemplateColumns: "repeat(auto-fit, minmax(min(100%, 210px), 1fr))" }}>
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

      <div className="grid gap-[18px] lg:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)]">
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

        <Section titre="Alertes" sousTitre={synthese.alertes.length === 0 ? "Aucune alerte." : `${synthese.alertes.length} point(s) à traiter`}>
          <ul className="divide-y divide-[#eef2f4]">
            {synthese.alertes.map((a, i) => (
              <li key={`${a.genre}-${i}`} className="flex flex-wrap items-start justify-between gap-3 px-4 py-3">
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
                      <Link className={PETIT_BOUTON} to="/sof/referentiels/recettes-petrolieres?onglet=comptes">
                        Ajouter le couple
                      </Link>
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
                    <button type="button" className={PETIT_BOUTON} onClick={() => onOnglet("controle-beac")}>
                      Voir le contrôle
                    </button>
                  ) : null}
                </div>
              </li>
            ))}
          </ul>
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
    </div>
  );
}

// ------------------------------------------------------------------ Transferts à qualifier

function OngletTransferts({ contexte, unite, modifiable }: { contexte: ContexteRequetesSof; unite: UniteMontant; modifiable: boolean }) {
  const [filtres, setFiltres] = useState<FiltresOperationsPetrole>({ vue: "transferts", statut: "A_QUALIFIER", page: 1, par_page: 25 });
  const page = useQuery(optionsOperationsPetrole(contexte, filtres));
  const decisions = useDecisions(contexte);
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
        <div className="flex flex-wrap justify-end gap-1.5">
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
            <button type="button" className={PETIT_BOUTON} onClick={() => { decisions.effacer(); setAQualifier(l); }}>
              {l.statut === "QUALIFIEE" ? "Changer le type" : l.proposition?.type ? "Changer le type" : "Qualifier"}
            </button>
          ) : null}
          {l.statut === "A_QUALIFIER" ? (
            <button type="button" className={PETIT_BOUTON} onClick={() => { decisions.effacer(); setAEcarter(l); }}>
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
        <Chargement />
      ) : (
        <>
          <Tableau colonnes={colonnes} lignes={page.data?.lignes ?? []} vide="Aucun transfert pour ce filtre." largeurMin={modifiable ? 1260 : 1040} />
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
          titre={`Écarter le transfert ${aEcarter.n_regl ?? ""}`}
          description="Le transfert reste visible avec son motif et n’entre pas dans les totaux."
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

  const colonnes: Colonne<OperationPetrole>[] = [];
  if (modifiable) {
    colonnes.push({
      titre: "",
      largeur: "36px",
      rendu: (l) =>
        l.statut.startsWith("ECARTEE") ? null : (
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
    { titre: "Société / tiers", largeur: "minmax(180px,1.4fr)", rendu: (l) => <TiersSociete l={l} /> },
    { titre: "N° règlement", largeur: "110px", rendu: (l) => <span style={MONO}>{l.n_regl ?? "—"}</span> },
    { titre: "Montant", droite: true, largeur: "130px", rendu: (l) => <span style={MONO}>{formaterSelonUnite(l.montant, unite)}</span> },
    { titre: "Mode", largeur: "92px", rendu: (l) => l.mode ?? "—" },
    {
      titre: "Type",
      largeur: "140px",
      rendu: (l) => (
        <span className="truncate">
          {l.type_libelle ?? "—"}
          {l.exceptionnelle ? <span className="ml-1 text-[11px] font-semibold text-[#b45309]">· exceptionnelle</span> : null}
        </span>
      ),
    },
    {
      titre: "Statut",
      largeur: "minmax(190px,1.2fr)",
      rendu: (l) => (
        <div className="flex min-w-0 flex-col gap-0.5">
          <BadgeStatut statut={l.statut} libelle={l.statut_libelle} />
          {l.motif ? (
            <span className="truncate text-[11.5px] text-[#64748b]" title={l.motif}>
              {l.motif}
            </span>
          ) : null}
        </div>
      ),
    },
  );
  if (modifiable) {
    colonnes.push({
      titre: "",
      largeur: "170px",
      droite: true,
      rendu: (l) => (
        <div className="flex flex-wrap justify-end gap-1.5">
          {l.decision ? (
            <button type="button" className={PETIT_BOUTON} disabled={decisions.enCours} onClick={() => void decisions.decider({ action: "annuler", ids: [l.id] }, "Décision annulée.")}>
              Annuler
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
      ),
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
          {modifiable ? (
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
      {modifiable && selectionnables.length > 0 ? (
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
        <Chargement />
      ) : (
        <>
          <Tableau colonnes={colonnes} lignes={lignes} vide="Aucune opération pour ces filtres." largeurMin={modifiable ? 1300 : 1100} />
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
        <Chargement />
      ) : (
        <>
          <Tableau colonnes={colonnes} lignes={page.data?.lignes ?? []} vide="Aucun doublon proposé." />
          <PaginationOperations page={page.data} filtres={filtres} chargement={page.isFetching} onFiltres={setFiltres} />
        </>
      )}
    </Section>
  );
}

// ------------------------------------------------------------------ RD Model

function millions(v: string): number {
  return Number(v) / 1e6;
}

function fmtM(v: string): string {
  const n = millions(v);
  return n === 0 ? "—" : n.toLocaleString("fr-FR", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

/** Export Excel au format RD Model : A code (type ou NIF), B libellé, un mois par colonne, ligne vide entre blocs. */
async function exporterRdModel(rd: RdModelPetrole) {
  const XLSX = await import("xlsx");
  const lignes: Array<Array<string | number | null>> = [["Code", "Libellé", ...rd.mois, "Total"]];
  const nombres = (montants: string[], total: string) => [...montants.map(millions), millions(total)];
  for (const bloc of rd.blocs) {
    lignes.push([bloc.type, bloc.libelle, ...nombres(bloc.montants, bloc.total)]);
    for (const l of bloc.lignes) {
      lignes.push([l.code, l.libelle, ...nombres(l.montants, l.total)]);
    }
    lignes.push([]);
  }
  lignes.push(["", rd.pied.total_net.libelle, ...nombres(rd.pied.total_net.montants, rd.pied.total_net.total)]);
  const feuille = XLSX.utils.aoa_to_sheet(lignes);
  for (const cle of Object.keys(feuille)) {
    const cellule = feuille[cle] as { t?: string; z?: string } | undefined;
    if (!cle.startsWith("!") && cellule?.t === "n") cellule.z = "#,##0.00";
  }
  feuille["!cols"] = [{ wch: 14 }, { wch: 44 }, ...rd.mois.map(() => ({ wch: 12 })), { wch: 13 }];
  const classeur = XLSX.utils.book_new();
  XLSX.utils.book_append_sheet(classeur, feuille, "Pétrole");
  XLSX.writeFile(classeur, `RD-Model-Petrole-${rd.annee}.xlsx`);
}

function OngletRdModel({ contexte }: { contexte: ContexteRequetesSof }) {
  const rd = useQuery(optionsRdModelPetrole(contexte));
  const [export_, setExport] = useState(false);
  if (rd.isPending) return <Chargement />;
  if (rd.isError) return <Vide>{messageErreur(rd.error)}</Vide>;
  const d = rd.data;
  const grille = `110px minmax(240px,2fr) repeat(13, 92px)`;
  const ligne = (cle: string, code: string, libelle: ReactNode, montants: string[], total: string, classe?: string) => (
    <div key={cle} className={cn("grid min-h-[34px] border-b border-[#eef2f4] text-[12.5px]", classe)} style={{ gridTemplateColumns: grille }}>
      <div className="flex items-center px-2.5" style={MONO}>
        {code}
      </div>
      <div className="flex min-w-0 items-center px-2.5">{libelle}</div>
      {[...montants, total].map((m, i) => (
        <div key={i} className="flex items-center justify-end px-2" style={MONO}>
          {fmtM(m)}
        </div>
      ))}
    </div>
  );

  return (
    <div className="flex flex-col gap-[18px]">
      <Section
        titre={`RD Model › Pétrole ${d.annee}`}
        sousTitre="Montants en millions de FCFA, toutes les exécutions de l’exercice. Un bloc par type, dans l’ordre du référentiel."
        outils={
          <button
            type="button"
            className={BOUTON}
            disabled={export_}
            onClick={async () => {
              setExport(true);
              try {
                await exporterRdModel(d);
              } catch (e) {
                toast.error(messageErreur(e));
              } finally {
                setExport(false);
              }
            }}
          >
            {export_ ? <Loader2 size={16} className="animate-spin" /> : <Download size={16} />}
            Exporter (Excel)
          </button>
        }
      >
        <div className="overflow-x-auto">
          <div style={{ minWidth: 1560 }}>
            <div className="grid border-b border-[#e2e8f0] bg-[#f8fafc] text-[11px] font-semibold tracking-[0.05em] text-[#64748b] uppercase" style={{ gridTemplateColumns: grille }}>
              <div className="px-2.5 py-[9px]">Code</div>
              <div className="px-2.5 py-[9px]">Libellé</div>
              {[...d.mois, "Total"].map((m) => (
                <div key={m} className="px-2 py-[9px] text-right">
                  {m}
                </div>
              ))}
            </div>
            {d.blocs.map((b) => (
              <div key={b.type}>
                {ligne(
                  `${b.type}-tete`,
                  b.type,
                  <span>
                    <span className="font-semibold">{b.libelle}</span>
                    <span className="ml-1.5 text-[11.5px] text-[#64748b]">ligne SROT {b.ligne_srot}</span>
                  </span>,
                  b.montants,
                  b.total,
                  "bg-[#f0f7f4] font-semibold",
                )}
                {b.lignes.map((l, i) =>
                  ligne(
                    `${b.type}-${i}`,
                    l.code,
                    l.genre === "non_prevue" ? (
                      <span className="text-[#b45309]" title={(l.societes ?? []).map((s) => s.nom).join(", ")}>
                        {l.libelle} ({(l.societes ?? []).map((s) => s.nom).join(", ")})
                      </span>
                    ) : l.genre === "exceptionnelle" ? (
                      <span className="italic">{l.libelle}</span>
                    ) : (
                      <span className="truncate pl-3">{l.libelle}</span>
                    ),
                    l.montants,
                    l.total,
                    l.genre === "non_prevue" ? "bg-[#fffbeb]" : undefined,
                  ),
                )}
                <div className="h-3 border-b border-[#eef2f4]" />
              </div>
            ))}
            {ligne("pied", "", <span className="font-semibold">{d.pied.total_net.libelle}</span>, d.pied.total_net.montants, d.pied.total_net.total, "bg-[#f8fafc] font-semibold")}
          </div>
        </div>
      </Section>

      <Section titre="Report SROT" sousTitre="Somme de chaque bloc, par mois, sur la ligne SROT de son type (millions de FCFA).">
        <div className="overflow-x-auto">
          <div style={{ minWidth: 1560 }}>
            {d.srot.map((s) =>
              ligne(
                `srot-${s.ligne}`,
                s.ligne,
                <span>
                  {s.libelle ?? "—"} <span className="text-[11.5px] text-[#64748b]">({s.types.join(" + ")})</span>
                </span>,
                s.montants,
                s.total,
              ),
            )}
          </div>
        </div>
      </Section>

      {d.signalements.length > 0 ? (
        <div className="rounded-lg border border-[#fde68a] bg-[#fffbeb] px-4 py-3 text-[12.5px] text-[#92400e]">
          {d.signalements.map((s) => (
            <p key={s} className="m-0">
              {s}
            </p>
          ))}
        </div>
      ) : null}
    </div>
  );
}

// ------------------------------------------------------------------ Contrôle OP BEAC

function OngletControleBeac({ synthese, unite }: { synthese: SynthesePetrole; unite: UniteMontant }) {
  const c = synthese.controle_beac;
  const grille = "minmax(220px,2fr) 160px 160px 160px";
  const ecart = (v: string) => (
    <span style={{ ...MONO, color: Number(v) === 0 ? "#047857" : "#be123c" }}>{formaterSelonUnite(v, unite)}</span>
  );
  const paiements = c.non_rapproches.map((p, i) => ({ ...p, id: i }));

  return (
    <div className="flex flex-col gap-[18px]">
      <Section
        titre="Contrôle OP BEAC par type"
        sousTitre="Paiements OP BEAC (code motif rattaché au type) comparés aux montants retenus dans GESPOF."
      >
        <div className="overflow-x-auto">
          <div style={{ minWidth: 700 }}>
            <div className="grid border-b border-[#e2e8f0] bg-[#f8fafc] text-[11px] font-semibold tracking-[0.05em] text-[#64748b] uppercase" style={{ gridTemplateColumns: grille }}>
              <div className="px-2.5 py-[9px]">Type</div>
              <div className="px-2.5 py-[9px] text-right">OP BEAC</div>
              <div className="px-2.5 py-[9px] text-right">GESPOF</div>
              <div className="px-2.5 py-[9px] text-right">Écart</div>
            </div>
            {[...c.types, { type: "total", libelle: "Total", op_beac: c.total_op_beac, gespof: c.total_gespof, ecart: c.ecart }].map((t) => (
              <div
                key={t.type}
                className={cn("grid min-h-[40px] border-b border-[#eef2f4] text-[13px]", t.type === "total" && "bg-[#f8fafc] font-semibold")}
                style={{ gridTemplateColumns: grille }}
              >
                <div className="flex items-center px-2.5">{t.libelle}</div>
                <div className="flex items-center justify-end px-2.5" style={MONO}>
                  {formaterSelonUnite(t.op_beac, unite)}
                </div>
                <div className="flex items-center justify-end px-2.5" style={MONO}>
                  {formaterSelonUnite(t.gespof, unite)}
                </div>
                <div className="flex items-center justify-end px-2.5">{ecart(t.ecart)}</div>
              </div>
            ))}
          </div>
        </div>
      </Section>

      <Section
        titre={`Paiements OP BEAC non rapprochés (${c.non_rapproches.length})`}
        sousTitre="Paiements qu’aucune opération retenue ou à qualifier ne justifie."
      >
        <Tableau
          colonnes={[
            { titre: "Date", largeur: "92px", rendu: (p) => <span style={MONO}>{dateFr(p.date)}</span> },
            { titre: "N° règlement", largeur: "110px", rendu: (p) => <span style={MONO}>{p.n_regl ?? "—"}</span> },
            { titre: "Tiers", largeur: "minmax(200px,1.5fr)", rendu: (p) => <span className="truncate">{p.tiers ?? p.matricule ?? "—"}</span> },
            { titre: "Motif", largeur: "minmax(200px,1.3fr)", rendu: (p) => <span className="truncate">{p.motif}</span> },
            { titre: "Type", largeur: "150px", rendu: (p) => p.type_libelle ?? "—" },
            { titre: "Montant", droite: true, largeur: "140px", rendu: (p) => <span style={MONO}>{formaterSelonUnite(p.montant, unite)}</span> },
          ]}
          lignes={paiements}
          vide="Tous les paiements OP BEAC sont rapprochés."
        />
      </Section>
    </div>
  );
}
