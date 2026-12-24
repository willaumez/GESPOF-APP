import { useEffect, useRef, useState, type PointerEvent, type ReactNode } from "react";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { CheckCircle2, CircleStop, DatabaseZap, Loader2, Trash2 } from "lucide-react";
import { toast } from "sonner";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/shared/components/ui/dialog";
import { ErreurApi } from "@/shared/lib/api";
import { useAuth } from "@/shared/hooks/use-auth";
import { cn } from "@/shared/lib/utils";
import { usePeriode } from "@/portails/Sof/hooks/PeriodeContext";
import {
  optionsSuiviChargements,
  useActionChargements,
  type ElementChargement,
  type EtatChargement,
  type FileChargements,
  type SuiviChargements as Suivi,
  type TypeChargement,
} from "@/portails/Sof/api/commun/suivi-chargements";
import { BOUTON, ENTETE, LIGNE_SURVOL, MONO, TABLE, TD, TH, dateFr, messageErreur } from "@/portails/Sof/components/traitement-recettes/styles";

const TAILLE = 52;
const MARGE = 8;
/** En deçà, le geste est un clic ; au-delà, un déplacement. */
const SEUIL_DEPLACEMENT = 5;
const CLE_POSITION = "sof.dev.suivi-chargements.position";

type Position = { x: number; y: number };
type Plage = { debut: string | null; fin: string | null };

/** Ordre d'affichage : ce qui tourne, ce qui pose problème, puis le reste. */
const ETATS: Array<{ id: EtatChargement; libelle: string; badge: string; point: string }> = [
  { id: "EN_COURS", libelle: "En cours", badge: "bg-[#dbeafe] text-[#1d4ed8]", point: "bg-[#1d4ed8]" },
  { id: "ERREUR", libelle: "Erreur", badge: "bg-[#fee2e2] text-[#b91c1c]", point: "bg-[#dc2626]" },
  { id: "INTERROMPU", libelle: "Interrompu", badge: "bg-[#ffedd5] text-[#9a3412]", point: "bg-[#ea580c]" },
  { id: "EN_ATTENTE", libelle: "En attente", badge: "bg-[#fef3c7] text-[#92400e]", point: "bg-[#d97706]" },
  { id: "OK", libelle: "Terminé", badge: "bg-[#dcfce7] text-[#166534]", point: "bg-[#16a34a]" },
  { id: "SAUTE", libelle: "Sauté", badge: "bg-[#f1f5f9] text-[#475569]", point: "bg-[#94a3b8]" },
];
const RANG = new Map(ETATS.map((e, i) => [e.id, i]));

const TYPES: Record<TypeChargement, string> = {
  page: "Page → PostgreSQL",
  lecture: "Lecture Oracle → cache",
  traitement: "Extraction ou import",
  actualisation: "Actualiser",
  production: "Production",
};

function borner({ x, y }: Position): Position {
  return {
    x: Math.min(Math.max(MARGE, x), Math.max(MARGE, window.innerWidth - TAILLE - MARGE)),
    y: Math.min(Math.max(MARGE, y), Math.max(MARGE, window.innerHeight - TAILLE - MARGE)),
  };
}

function positionInitiale(): Position {
  try {
    const p = JSON.parse(localStorage.getItem(CLE_POSITION) ?? "null") as Position | null;
    if (p && Number.isFinite(p.x) && Number.isFinite(p.y)) return borner(p);
  } catch {
    // Valeur illisible : position par défaut.
  }
  return borner({ x: window.innerWidth, y: window.innerHeight });
}

function heure(iso: string | null): string {
  if (!iso) return "—";
  const d = new Date(iso);
  const jour = d.toDateString() === new Date().toDateString() ? "" : `${d.toLocaleDateString("fr-FR", { day: "2-digit", month: "2-digit" })} `;
  return jour + d.toLocaleTimeString("fr-FR");
}

function duree(secondes: number | null): string {
  if (secondes === null) return "—";
  return secondes < 60 ? `${secondes} s` : `${Math.floor(secondes / 60)} min ${String(secondes % 60).padStart(2, "0")} s`;
}

/**
 * Outil de développement : icône flottante, déplaçable sur tout l'écran, qui montre l'activité des
 * chargements en arrière-plan ; un clic ouvre leur liste et leur état. Tout vient du serveur.
 */
export default function SuiviChargements() {
  const [ouvert, setOuvert] = useState(false);
  const [position, setPosition] = useState(positionInitiale);
  const geste = useRef<{ depart: Position; origine: Position; deplace: boolean } | null>(null);
  /** Un déplacement se termine par un « click » du navigateur : il ne doit pas ouvrir le dialogue. */
  const ignorerClic = useRef(false);
  const options = optionsSuiviChargements(ouvert);
  const requete = useQuery(options);
  const queryClient = useQueryClient();
  const { dateDebutIso, dateFinIso } = usePeriode();

  // Période changée : le serveur envoie ses chargements à la première requête de la page ; relire peu après.
  useEffect(() => {
    const minuterie = window.setTimeout(() => void queryClient.invalidateQueries({ queryKey: options.queryKey }), 1_500);
    return () => window.clearTimeout(minuterie);
    // eslint-disable-next-line react-hooks/exhaustive-deps -- la clé est constante
  }, [dateDebutIso, dateFinIso, queryClient]);

  useEffect(() => {
    const recadrer = () => setPosition(borner);
    window.addEventListener("resize", recadrer);
    return () => window.removeEventListener("resize", recadrer);
  }, []);

  // Serveur hors environnement « dev » : la route n'existe pas, l'icône non plus.
  if (requete.error instanceof ErreurApi && requete.error.status === 404) return null;

  const suivi = requete.data;
  const nombre = (etat: EtatChargement) => (suivi?.elements ?? []).filter((e) => e.etat === etat).length;
  const enCours = nombre("EN_COURS");
  const restants = enCours + nombre("EN_ATTENTE");
  const probleme = requete.isError || nombre("ERREUR") + nombre("INTERROMPU") > 0 || (suivi?.files ?? []).some((f) => f.worker === "absent");
  const resume = !suivi
    ? "Chargements en arrière-plan"
    : `Chargements en arrière-plan : ${enCours} en cours, ${nombre("EN_ATTENTE")} en attente, ${nombre("ERREUR")} en erreur`;

  function commencer(e: PointerEvent<HTMLButtonElement>) {
    if (e.button !== 0) return;
    ignorerClic.current = false;
    geste.current = { depart: { x: e.clientX, y: e.clientY }, origine: position, deplace: false };
    e.currentTarget.setPointerCapture?.(e.pointerId);
  }

  function deplacer(e: PointerEvent<HTMLButtonElement>) {
    const g = geste.current;
    if (!g) return;
    const dx = e.clientX - g.depart.x;
    const dy = e.clientY - g.depart.y;
    if (!g.deplace && Math.hypot(dx, dy) < SEUIL_DEPLACEMENT) return;
    g.deplace = true;
    setPosition(borner({ x: g.origine.x + dx, y: g.origine.y + dy }));
  }

  function terminer() {
    if (geste.current?.deplace) {
      ignorerClic.current = true;
      localStorage.setItem(CLE_POSITION, JSON.stringify(position));
    }
    geste.current = null;
  }

  return (
    <>
      <button
        type="button"
        aria-label={resume}
        title={`${resume}\nGlisser pour déplacer, cliquer pour le détail`}
        className="fixed z-40 flex cursor-grab touch-none items-center justify-center rounded-full bg-white shadow-[0_8px_24px_-6px_rgba(15,23,42,.35)] select-none focus-visible:ring-2 focus-visible:ring-[#2a7f62] focus-visible:outline-none active:cursor-grabbing"
        style={{ left: position.x, top: position.y, width: TAILLE, height: TAILLE }}
        onPointerDown={commencer}
        onPointerMove={deplacer}
        onPointerUp={terminer}
        onPointerCancel={terminer}
        onClick={() => {
          if (!ignorerClic.current) setOuvert(true);
          ignorerClic.current = false;
        }}
      >
        {/* Anneau : tourne pendant un chargement, bat doucement sinon ; rouge en cas de problème. */}
        <span
          aria-hidden
          className={cn(
            "absolute inset-0 rounded-full border-[3px] motion-reduce:animate-none",
            enCours > 0 ? "animate-spin [animation-duration:1.4s]" : "animate-pulse",
            probleme ? "border-[#fecaca] border-t-[#dc2626]" : "border-[#bfdccf] border-t-[#2a7f62]",
          )}
        />
        <DatabaseZap size={22} className={probleme ? "text-[#b91c1c]" : "text-[#1e6650]"} aria-hidden />
        {restants > 0 ? (
          <span
            className={cn(
              "absolute -top-1 -right-1 min-w-[20px] rounded-full px-1 text-center text-[11px] leading-5 font-bold text-white tabular-nums",
              probleme ? "bg-[#dc2626]" : "bg-[#2a7f62]",
            )}
          >
            {restants}
          </span>
        ) : null}
      </button>

      <Dialog open={ouvert} onOpenChange={setOuvert}>
        <DialogContent className="flex max-h-[calc(100dvh-2rem)] w-full max-w-[calc(100%-2rem)] flex-col gap-0 overflow-hidden bg-[#f8fafc] p-0 sm:max-w-[min(1280px,calc(100vw-2rem))]">
          <div className="shrink-0 border-b border-[#e2e8f0] bg-white">
            <div className="flex flex-wrap items-start justify-between gap-x-6 gap-y-3 py-4 pr-12 pl-5">
              <DialogHeader className="min-w-0 gap-1 text-left">
                <DialogTitle className="flex items-center gap-2.5">
                  <span className="grid size-8 shrink-0 place-items-center rounded-md bg-[#e3f1ea] text-[#1e6650]">
                    <DatabaseZap size={17} aria-hidden />
                  </span>
                  Chargements en arrière-plan
                </DialogTitle>
                <DialogDescription className="text-[12.5px]">
                  Outil de développement. État lu sur le serveur {suivi ? `à ${heure(suivi.maintenant)}` : ""}, actualisé toutes les 3 secondes. Les
                  chargements terminés restent listés 24 h au plus.
                </DialogDescription>
              </DialogHeader>
              {suivi ? <Actions suivi={suivi} /> : null}
            </div>
          </div>
          <div className="min-h-0 flex-1 space-y-4 overflow-y-auto px-5 py-4">
            {requete.isError ? (
              <p role="alert" className="m-0 rounded-md border border-[#fecaca] bg-[#fef2f2] px-3 py-2 text-[13px] text-[#b91c1c]">
                Suivi indisponible : {requete.error.message}
              </p>
            ) : null}
            {suivi ? (
              <Detail suivi={suivi} plage={{ debut: dateDebutIso, fin: dateFinIso }} />
            ) : requete.isPending ? (
              <p className="m-0 flex items-center gap-2 text-[13px] text-[#64748b]">
                <Loader2 size={15} className="animate-spin" aria-hidden />
                Lecture de l’état…
              </p>
            ) : null}
          </div>
        </DialogContent>
      </Dialog>
    </>
  );
}

/** Vider l'historique, ou tout annuler (avec confirmation). Chef SOF et administrateur. */
function Actions({ suivi }: { suivi: Suivi }) {
  const { hasAnyRole } = useAuth();
  const action = useActionChargements();
  const [aConfirmer, setAConfirmer] = useState(false);
  if (!hasAnyRole(["CHEF_SOF"])) return null;
  const actifs = suivi.elements.filter((e) => e.type !== "production" && (e.etat === "EN_COURS" || e.etat === "EN_ATTENTE")).length;

  async function lancer(nom: "vider" | "annuler") {
    try {
      await action.mutateAsync(nom);
      toast.success(nom === "vider" ? "Historique vidé." : "Chargements annulés, historique vidé.");
    } catch (e) {
      toast.error(messageErreur(e));
    } finally {
      setAConfirmer(false);
    }
  }

  const danger = "border-[#fca5a5] text-[#b91c1c] hover:bg-[#fef2f2]";
  if (aConfirmer) {
    return (
      <div
        role="alertdialog"
        aria-label="Confirmer l’annulation"
        className="w-full max-w-[560px] rounded-lg border border-[#fca5a5] bg-[#fef2f2] px-3.5 py-3 text-[12.5px] leading-[1.5] text-[#7f1d1d]"
      >
        <strong className="block text-[13px]">Annuler {actifs} chargement(s), toutes périodes et tous utilisateurs confondus ?</strong>
        Une lecture Oracle déjà partie finit, mais son résultat est jeté. Les données enregistrées et les productions ne sont pas touchées. Le cycle
        automatique reste programmé.
        <div className="mt-2.5 flex flex-wrap justify-end gap-2">
          <button type="button" className={BOUTON} disabled={action.isPending} onClick={() => setAConfirmer(false)}>
            Revenir
          </button>
          <button
            type="button"
            className={cn(BOUTON, "border-[#b91c1c] bg-[#b91c1c] text-white hover:brightness-95")}
            disabled={action.isPending}
            onClick={() => void lancer("annuler")}
          >
            {action.isPending ? <Loader2 size={16} className="animate-spin" /> : <CircleStop size={16} />}
            Oui, tout annuler
          </button>
        </div>
      </div>
    );
  }
  return (
    <div className="flex shrink-0 flex-wrap gap-2">
      <button
        type="button"
        className={BOUTON}
        disabled={action.isPending}
        title="Retire les chargements terminés ou abandonnés. Aucune donnée n’est supprimée."
        onClick={() => void lancer("vider")}
      >
        <Trash2 size={16} />
        Vider l’historique
      </button>
      <button type="button" className={cn(BOUTON, danger)} disabled={actifs === 0 || action.isPending} onClick={() => setAConfirmer(true)}>
        <CircleStop size={16} />
        Tout annuler
      </button>
    </div>
  );
}

const TITRE_BLOC = "min-w-0 text-[13px] leading-[1.35] font-semibold text-[#0f172a]";

/** Pastille d'état : point coloré et libellé. */
function Pastille({ ton, anime = false, children }: { ton: "vert" | "gris" | "rouge"; anime?: boolean; children: ReactNode }) {
  const couleurs = {
    vert: "bg-[#e3f1ea] text-[#1e6650] [--point:#2a7f62]",
    gris: "bg-[#f1f5f9] text-[#475569] [--point:#94a3b8]",
    rouge: "bg-[#fee2e2] text-[#b91c1c] [--point:#dc2626]",
  };
  return (
    <span className={cn("inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-[11.5px] font-semibold whitespace-nowrap", couleurs[ton])}>
      <span aria-hidden className={cn("size-1.5 rounded-full bg-[var(--point)]", anime && "animate-pulse motion-reduce:animate-none")} />
      {children}
    </span>
  );
}

function Compteur({ valeur, libelle, accent }: { valeur: number; libelle: string; accent?: string }) {
  return (
    <div className="flex items-baseline gap-1.5">
      <span className={cn("text-[17px] leading-none font-semibold tabular-nums", valeur > 0 ? (accent ?? "text-[#0f172a]") : "text-[#cbd5e1]")} style={MONO}>
        {valeur}
      </span>
      <span className="text-[11.5px] text-[#64748b]">{libelle}</span>
    </div>
  );
}

/** mm:ss ; au-delà de l'heure prévue, le dépassement précédé de « + ». */
function chrono(secondes: number): string {
  const s = Math.abs(secondes);
  return `${secondes < 0 ? "+" : ""}${String(Math.floor(s / 60)).padStart(2, "0")}:${String(s % 60).padStart(2, "0")}`;
}

/**
 * Cycle automatique : compte à rebours jusqu'au prochain cycle, sur la durée d'un intervalle.
 * « Dernier » est le départ du cycle automatique en cours ; un cycle lancé par une connexion ou une
 * plage choisie ne décale pas le suivant, il n'apparaît que dans la liste.
 */
function CarteCycle({ cycle }: { cycle: Suivi["cycle"] }) {
  const [maintenant, setMaintenant] = useState(() => Date.now());
  useEffect(() => {
    if (!cycle.actif) return;
    const minuterie = window.setInterval(() => setMaintenant(Date.now()), 1_000);
    return () => window.clearInterval(minuterie);
  }, [cycle.actif]);

  const intervalle = Math.max(1, cycle.intervalle_secondes);
  const prochain = cycle.actif && cycle.prochain ? Date.parse(cycle.prochain) : null;
  const restant = prochain === null ? null : Math.round((prochain - maintenant) / 1000);
  const enRetard = restant !== null && restant < 0;
  const dernier = prochain === null ? cycle.dernier : new Date(prochain - intervalle * 1000).toISOString();
  const part = restant === null ? 0 : Math.min(1, Math.max(0, restant / intervalle));

  return (
    <div className="flex flex-col gap-1.5 border-b border-[#e2e8f0] px-4 py-2.5 xl:border-r xl:border-b-0">
      <div className="flex items-center justify-between gap-2">
        <span className={TITRE_BLOC}>Cycle automatique</span>
        <Pastille ton={cycle.actif ? "vert" : "gris"} anime={cycle.actif}>
          {cycle.actif ? "Actif" : "Arrêté"}
        </Pastille>
      </div>
      {cycle.motif ? <p className="m-0 text-[12px] text-[#64748b]">{cycle.motif}</p> : null}
      {restant !== null ? (
        <div className="flex items-center gap-2.5">
          <span
            role="timer"
            aria-label={enRetard ? "Prochain cycle en retard" : "Temps avant le prochain cycle"}
            className={cn("text-[17px] leading-none font-semibold tabular-nums", enRetard ? "text-[#b91c1c]" : "text-[#0f172a]")}
            style={MONO}
          >
            {chrono(restant)}
          </span>
          <div className="h-1.5 min-w-[40px] flex-1 overflow-hidden rounded-full bg-[#e2e8f0]" aria-hidden>
            <div
              className={cn("h-full rounded-full transition-[width] duration-1000 ease-linear", enRetard ? "bg-[#dc2626]" : "bg-[#2a7f62]")}
              style={{ width: `${enRetard ? 100 : part * 100}%` }}
            />
          </div>
          <span className={cn("text-[11.5px] whitespace-nowrap", enRetard ? "font-semibold text-[#b91c1c]" : "text-[#64748b]")}>
            {enRetard ? "en retard" : `sur ${Math.round(intervalle / 60)} min`}
          </span>
        </div>
      ) : null}
      <dl className="m-0 flex flex-wrap gap-x-3 gap-y-0.5 text-[12px] leading-[1.4] [&_dd]:m-0 [&_div]:flex [&_div]:gap-1 [&_dt]:text-[#64748b]">
        <div>
          <dt>Dernier</dt>
          <dd className="text-[#0f172a]" style={MONO}>
            {heure(dernier)}
          </dd>
        </div>
        <div>
          <dt>Prochain</dt>
          <dd className={enRetard ? "font-semibold text-[#b91c1c]" : "text-[#0f172a]"} style={MONO}>
            {heure(cycle.prochain)}
          </dd>
        </div>
        <div>
          <dt>Utilisateurs SOF</dt>
          <dd className="text-[#0f172a]">{cycle.sessions}</dd>
        </div>
      </dl>
    </div>
  );
}

function Detail({ suivi, plage }: { suivi: Suivi; plage: Plage }) {
  const [filtre, setFiltre] = useState<EtatChargement | null>(null);
  const [toutes, setToutes] = useState(false);
  const { cycle, files } = suivi;
  const dePlage = suivi.elements.filter((e) => e.debut === plage.debut && e.fin === plage.fin);
  const elements = toutes ? suivi.elements : dePlage;
  const restants = dePlage.filter((e) => e.etat === "EN_COURS" || e.etat === "EN_ATTENTE").length;
  const avancement = dePlage.length === 0 ? 0 : Math.round(((dePlage.length - restants) / dePlage.length) * 100);
  const visibles = elements
    .filter((e) => filtre === null || e.etat === filtre)
    .sort((a, b) => (RANG.get(a.etat) ?? 0) - (RANG.get(b.etat) ?? 0) || (b.termine_le ?? "").localeCompare(a.termine_le ?? ""));
  const segment = (actif: boolean) =>
    cn(
      "h-8 rounded-[5px] px-3 text-[12.5px] font-semibold transition-colors",
      actif ? "bg-[#1e6650] text-white shadow-sm" : "text-[#334155] hover:bg-white",
    );
  const puce = (actif: boolean) =>
    cn(
      "inline-flex h-7 items-center gap-1.5 rounded-full border px-2.5 text-[12px] font-semibold transition-colors",
      actif ? "border-[#1e6650] bg-[#1e6650] text-white" : "border-[#e2e8f0] bg-white text-[#334155] hover:border-[#cbd5e1] hover:bg-[#f8fafc]",
    );
  const nombre = (actif: boolean) => cn("rounded-full px-1.5 text-[11px] tabular-nums", actif ? "bg-white/20" : "bg-[#f1f5f9] text-[#475569]");

  return (
    <>
      {/* Vue d'ensemble : cycle automatique, puis une colonne par file Messenger. */}
      <section
        aria-label="Vue d’ensemble"
        className="grid overflow-hidden rounded-lg border border-[#e2e8f0] bg-white md:grid-cols-2 xl:grid-flow-col xl:auto-cols-fr xl:grid-cols-none"
      >
        <CarteCycle cycle={cycle} />
        {files.map((f) => (
          <CarteFile key={f.code} file={f} />
        ))}
      </section>

      {/* Liste : période, avancement et filtres, puis le tableau — une seule carte. */}
      <section className="min-w-0 overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
        <div className="flex flex-col gap-3 border-b border-[#e2e8f0] px-4 py-3">
          <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-2.5">
            <div className="inline-flex flex-wrap gap-0.5 rounded-md border border-[#e2e8f0] bg-[#f1f5f9] p-0.5" role="group" aria-label="Périodes">
              <button type="button" aria-pressed={!toutes} className={segment(!toutes)} onClick={() => setToutes(false)}>
                Période affichée : {dateFr(plage.debut)} → {dateFr(plage.fin)}
              </button>
              <button type="button" aria-pressed={toutes} className={segment(toutes)} onClick={() => setToutes(true)}>
                Toutes les périodes
              </button>
            </div>
            {!toutes && dePlage.length > 0 ? (
              <div className="flex min-w-[240px] flex-1 items-center justify-end gap-3 text-[12.5px] text-[#475569]">
                {restants > 0 ? (
                  <>
                    <div
                      className="h-1.5 w-full max-w-[200px] overflow-hidden rounded-full bg-[#e2e8f0]"
                      role="progressbar"
                      aria-label="Avancement de la période"
                      aria-valuenow={avancement}
                      aria-valuemin={0}
                      aria-valuemax={100}
                    >
                      <div className="h-full rounded-full bg-[#2a7f62] transition-[width] duration-500" style={{ width: `${avancement}%` }} />
                    </div>
                    <span className="whitespace-nowrap tabular-nums">{`${dePlage.length - restants} sur ${dePlage.length} chargés`}</span>
                  </>
                ) : (
                  <span className="inline-flex items-center gap-1.5 text-[#1e6650]">
                    <CheckCircle2 size={15} aria-hidden />
                    Tout est traité ; les données de moins de 30 min sont réutilisées.
                  </span>
                )}
              </div>
            ) : null}
          </div>
          <div className="flex flex-wrap items-center gap-1.5" role="group" aria-label="Filtrer par état">
            <button type="button" aria-pressed={filtre === null} className={puce(filtre === null)} onClick={() => setFiltre(null)}>
              Tous <span className={nombre(filtre === null)}>{elements.length}</span>
            </button>
            {ETATS.map((e) => {
              const n = elements.filter((x) => x.etat === e.id).length;
              const actif = filtre === e.id;
              return n > 0 || actif ? (
                <button key={e.id} type="button" aria-pressed={actif} className={puce(actif)} onClick={() => setFiltre(e.id)}>
                  <span aria-hidden className={cn("size-2 rounded-full", actif ? "bg-white" : e.point)} />
                  {e.libelle} <span className={nombre(actif)}>{n}</span>
                </button>
              ) : null;
            })}
          </div>
        </div>

        {visibles.length === 0 ? (
          <p className="m-0 px-4 py-10 text-center text-[13px] text-[#64748b]">
            {toutes || filtre !== null ? "Aucun chargement à montrer." : "Aucun chargement pour cette période : il part à la première lecture d’une page SOF."}
          </p>
        ) : (
          <div className="overflow-x-auto">
            <table className={cn(TABLE, "min-w-[980px] text-[12.5px]")}>
              <thead>
                <tr className={ENTETE}>
                  {["État", "Chargement", "Type", "Période", "Depuis / terminé", "Durée", "Message"].map((t) => (
                    <th key={t} className={cn(TH, "text-left whitespace-nowrap")}>
                      {t}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {visibles.map((e) => (
                  <LigneChargement key={e.id} e={e} />
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>
    </>
  );
}

function CarteFile({ file }: { file: FileChargements }) {
  const absent = file.worker === "absent";
  return (
    <div
      className={cn(
        "flex flex-col gap-1.5 border-b border-[#e2e8f0] px-4 py-2.5 last:border-b-0 xl:border-r xl:border-b-0 xl:last:border-r-0",
        absent && "bg-[#fef2f2]",
      )}
    >
      <div className="flex items-center justify-between gap-2">
        <span className={TITRE_BLOC}>{file.libelle}</span>
        {absent ? (
          <Pastille ton="rouge">Aucun worker</Pastille>
        ) : file.worker === "actif" ? (
          <Pastille ton="vert" anime>
            Au travail
          </Pastille>
        ) : (
          <Pastille ton="gris">Au repos</Pastille>
        )}
      </div>
      <div className="flex flex-wrap gap-x-4 gap-y-1">
        <Compteur valeur={file.en_cours} libelle="en cours" accent="text-[#1d4ed8]" />
        <Compteur valeur={file.en_attente} libelle="en attente" accent="text-[#92400e]" />
        {file.differes > 0 ? <Compteur valeur={file.differes} libelle="programmé(s)" /> : null}
      </div>
      {absent ? (
        <p role="alert" className="m-0 text-[12px] leading-[1.45] text-[#b91c1c]">
          <strong>Aucun worker n’écoute cette file</strong> : attente depuis {heure(file.plus_ancien)}. Relancer{" "}
          <code className="rounded bg-white px-1 py-px text-[11.5px]" style={MONO}>
            scripts\dev.ps1
          </code>
        </p>
      ) : null}
    </div>
  );
}

function LigneChargement({ e }: { e: ElementChargement }) {
  const etat = ETATS.find((x) => x.id === e.etat);
  const enEchec = e.etat === "ERREUR" || e.etat === "INTERROMPU";
  return (
    <tr className={cn(LIGNE_SURVOL, enEchec && "[&>td:first-child]:border-l-4 [&>td:first-child]:border-l-[#dc2626]")}>
      <td className={TD}>
        <span className={cn("inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-[11px] font-semibold whitespace-nowrap", etat?.badge)}>
          {e.etat === "EN_COURS" ? (
            <Loader2 size={11} className="animate-spin motion-reduce:animate-none" aria-hidden />
          ) : (
            <span aria-hidden className={cn("size-1.5 rounded-full", etat?.point)} />
          )}
          {etat?.libelle ?? e.etat}
          {e.progression !== null ? ` ${e.progression} %` : ""}
        </span>
        {e.etat === "EN_COURS" && e.progression !== null ? (
          <span className="mt-1 block h-1 w-full overflow-hidden rounded-full bg-[#dbeafe]" aria-hidden>
            <span className="block h-full rounded-full bg-[#1d4ed8]" style={{ width: `${e.progression}%` }} />
          </span>
        ) : null}
      </td>
      <td className={cn(TD, "font-medium")}>
        {e.libelle}
        {e.libelle !== e.code ? (
          <span className="block text-[11px] font-normal text-[#64748b]" style={MONO}>
            {e.code}
          </span>
        ) : null}
      </td>
      <td className={cn(TD, "whitespace-nowrap")}>
        <span className="rounded border border-[#e2e8f0] bg-[#f8fafc] px-1.5 py-0.5 text-[11.5px] text-[#334155]">{TYPES[e.type] ?? e.type}</span>
      </td>
      <td className={cn(TD, "whitespace-nowrap")} style={MONO}>
        {e.debut ? `${dateFr(e.debut)} → ${dateFr(e.fin)}` : dateFr(e.fin)}
      </td>
      <td className={cn(TD, "whitespace-nowrap")} style={MONO}>
        {heure(e.termine_le ?? e.depuis)}
      </td>
      <td className={cn(TD, "whitespace-nowrap text-right")} style={MONO}>
        {duree(e.duree_secondes)}
      </td>
      <td className={cn(TD, "max-w-[360px] break-words", enEchec ? "text-[#b91c1c]" : "text-[#475569]")}>{e.message ?? "—"}</td>
    </tr>
  );
}
