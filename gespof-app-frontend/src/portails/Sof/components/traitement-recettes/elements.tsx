import { createContext, useContext, useEffect, useState, type ReactNode } from "react";
import { createPortal } from "react-dom";
import { ChevronLeft, ChevronRight, Loader2, Search } from "lucide-react";
import { SofChargement, SOF_CHARGEMENT_DONNEES } from "@/portails/Sof/components/SofTableChargement";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/shared/components/ui/dialog";
import { cn } from "@/shared/lib/utils";
import { BOUTON, BOUTON_VERT, CHAMP, DIALOG, DIALOG_CORPS, DIALOG_PIED, ETIQUETTE, erreursChamps, messageErreur } from "./styles";

/** Éléments communs aux pages Recettes › Fiscales, TVA et Correspondants. */

/** Dialogue qui n'affiche qu'une liste en `CadreListe` (mode dialogue) : pas de marge, pas de pied propre. */
export const DIALOG_LISTE =
  "flex max-h-[calc(100dvh-2rem)] w-full max-w-[calc(100%-2rem)] flex-col gap-0 overflow-hidden p-0 sm:max-w-[min(1180px,calc(100vw-2rem))]";

export function Chargement({ compact = false }: { compact?: boolean }) {
  return (
    <SofChargement
      message={SOF_CHARGEMENT_DONNEES}
      compact={compact}
      minHeight={compact ? 160 : undefined}
      className="rounded-lg border border-[#e2e8f0] bg-white"
    />
  );
}

export function Vide({ children }: { children: ReactNode }) {
  return <div className="rounded-lg border border-[#e2e8f0] bg-white px-4 py-10 text-center text-[13.5px] text-[#64748b]">{children}</div>;
}

/** Période sans extraction en base : chargement en cours, ou raison pour laquelle rien n'est chargé. */
export function SansExtraction({
  message,
  chargement,
  estChef,
  raison,
}: {
  message: string | null;
  chargement: boolean;
  estChef: boolean;
  /** Pourquoi le chargement automatique n'est pas parti (useExtractionAutomatique). */
  raison: string | null;
}) {
  if (chargement) return <Vide>Aucune donnée enregistrée pour cette période : chargement depuis Oracle en cours. Vous pouvez quitter la page.</Vide>;
  return (
    <Vide>
      {message}
      {!estChef ? " Le chef SOF lance l’extraction." : raison ? ` ${raison}` : null}
    </Vide>
  );
}

export function Section({ titre, sousTitre, outils, children }: { titre: ReactNode; sousTitre?: ReactNode; outils?: ReactNode; children: ReactNode }) {
  return (
    <section className="min-w-0 overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
      <div className="flex flex-wrap items-end gap-x-4 gap-y-3 border-b border-[#e2e8f0] px-4 py-3">
        <div className="flex min-w-0 flex-col gap-0.5 pb-0.5">
          <span className="text-[15px] font-semibold text-[#0f172a]">{titre}</span>
          {sousTitre ? <span className="text-[12.5px] text-[#64748b]">{sousTitre}</span> : null}
        </div>
        {outils ? <div className="flex min-w-0 flex-1 flex-wrap items-end justify-end gap-x-3.5 gap-y-3">{outils}</div> : null}
      </div>
      {children}
    </section>
  );
}

export function BarreOnglets<T extends string>({
  nom,
  onglets,
  actif,
  onChange,
  fin,
}: {
  nom: string;
  onglets: ReadonlyArray<{ id: T; libelle: string }>;
  actif: T;
  onChange: (id: T) => void;
  fin?: ReactNode;
}) {
  return (
    <div className="flex flex-wrap items-center justify-between gap-3">
      <div className="flex flex-wrap gap-1.5 rounded-lg border border-[#e2e8f0] bg-white p-1.5" role="tablist" aria-label={nom}>
        {onglets.map((o) => (
          <button
            key={o.id}
            type="button"
            role="tab"
            aria-selected={o.id === actif}
            onClick={() => onChange(o.id)}
            className={cn(
              "h-[34px] rounded-md px-3.5 text-[13px] font-semibold transition-colors",
              o.id === actif ? "bg-[#1e6650] text-white" : "text-[#334155] hover:bg-[#e3f1ea] hover:text-[#1e6650]",
            )}
          >
            {o.libelle}
          </button>
        ))}
      </div>
      {fin}
    </div>
  );
}

export function Liste({
  libelle,
  valeur,
  options,
  onChange,
  tous = "Tous",
}: {
  libelle: string;
  valeur: string | undefined;
  options: ReadonlyArray<{ valeur: string; libelle: string }>;
  onChange: (v: string | undefined) => void;
  tous?: string;
}) {
  return (
    <label className={ETIQUETTE}>
      {libelle}
      <select
        aria-label={libelle}
        className={cn(CHAMP, "w-[170px] normal-case tracking-normal")}
        value={valeur ?? ""}
        onChange={(e) => onChange(e.target.value || undefined)}
      >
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

/** Recherche différée de 300 ms. */
export function Recherche({ valeur, onChange, placeholder }: { valeur: string | undefined; onChange: (v: string | undefined) => void; placeholder: string }) {
  const [texte, setTexte] = useState(valeur ?? "");
  useEffect(() => {
    if (texte === (valeur ?? "")) return undefined;
    const minuterie = window.setTimeout(() => onChange(texte || undefined), 300);
    return () => window.clearTimeout(minuterie);
  }, [texte, valeur, onChange]);

  return (
    <label className={cn(ETIQUETTE, "min-w-[180px] flex-1 basis-[200px]")}>
      Recherche
      <div className="relative">
        <Search className="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-[#94a3b8]" />
        <input
          type="search"
          aria-label="Recherche"
          className={cn(CHAMP, "w-full pl-8 normal-case tracking-normal")}
          placeholder={placeholder}
          value={texte}
          onChange={(e) => setTexte(e.target.value)}
        />
      </div>
    </label>
  );
}

/** Liste ouverte seule dans un dialogue : titre du dialogue dans sa barre de filtres, pagination dans le pied avec « Fermer ». */
export type ModeDialogue = {
  titre: ReactNode;
  description?: ReactNode;
  onFermer: () => void;
  /** Affiché sous la liste, dans la zone qui défile (ex. ajustements du mois). */
  complement?: ReactNode;
};

/** Pied du dialogue où `Pagination` se place ; absent hors dialogue. */
const PiedDialogue = createContext<{ pied: HTMLElement | null } | null>(null);

/**
 * Cadre d'une liste filtrée. Hors dialogue : carte avec la barre de filtres. Avec `dialogue`, la liste
 * occupe tout le dialogue : titre et filtres sur une même barre, tableau qui défile, pagination et
 * « Fermer » dans le pied.
 */
export function CadreListe({ dialogue, filtres, children }: { dialogue?: ModeDialogue; filtres: ReactNode; children: ReactNode }) {
  const [pied, setPied] = useState<HTMLDivElement | null>(null);
  if (!dialogue) {
    return (
      <section className="min-w-0 overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
        <div className="flex flex-wrap items-end gap-x-3.5 gap-y-3 border-b border-[#e2e8f0] px-4 py-3">{filtres}</div>
        {children}
      </section>
    );
  }
  return (
    <section className="flex min-h-0 min-w-0 flex-1 flex-col bg-white">
      <div className="flex flex-wrap items-end gap-x-4 gap-y-3 border-b border-[#e2e8f0] py-3 pr-12 pl-4">
        <DialogHeader className="min-w-[260px] flex-1 gap-1 pb-0.5 text-left">
          <DialogTitle>{dialogue.titre}</DialogTitle>
          {dialogue.description ? <DialogDescription>{dialogue.description}</DialogDescription> : null}
        </DialogHeader>
        {filtres}
      </div>
      <div className="min-h-0 flex-1 overflow-y-auto">
        <PiedDialogue.Provider value={{ pied }}>{children}</PiedDialogue.Provider>
        {dialogue.complement ? <div className="space-y-4 p-4">{dialogue.complement}</div> : null}
      </div>
      <div className="flex flex-wrap items-center gap-3 border-t border-[#e2e8f0] bg-[#f8fafc] px-4 py-2.5">
        <div ref={setPied} className="flex min-w-0 flex-1" />
        <button type="button" className={BOUTON} onClick={dialogue.onFermer}>
          Fermer
        </button>
      </div>
    </section>
  );
}

const PAR_PAGE = [10, 25, 50, 100] as const;

export function Pagination({
  page,
  pages,
  total,
  parPage,
  chargement,
  onPage,
  onParPage,
  libelle,
  className,
}: {
  page: number;
  pages: number;
  total: number;
  parPage: number;
  chargement: boolean;
  onPage: (p: number) => void;
  onParPage: (n: number) => void;
  /** Après le nombre : « opération(s) · 12 300 ». */
  libelle: ReactNode;
  className?: string;
}) {
  const bouton = "grid size-8 place-items-center rounded-md border border-[#cbd5e1] bg-white disabled:opacity-40";
  const dialogue = useContext(PiedDialogue);
  const barre = (
    <div
      className={cn(
        "flex flex-wrap items-center justify-between gap-3 border-t border-[#e2e8f0] bg-[#f8fafc] px-4 py-2.5 text-[13px] text-[#475569]",
        dialogue && "min-w-0 flex-1 border-t-0 bg-transparent p-0",
        className,
      )}
    >
      <span>
        {total.toLocaleString("fr-FR")} {libelle}
      </span>
      <div className="flex items-center gap-2.5">
        <label className="flex items-center gap-1.5">
          Par page
          <select aria-label="Lignes par page" className={CHAMP} value={parPage} onChange={(e) => onParPage(Number(e.target.value))}>
            {PAR_PAGE.map((n) => (
              <option key={n} value={n}>
                {n}
              </option>
            ))}
          </select>
        </label>
        <button type="button" aria-label="Page précédente" disabled={page <= 1 || chargement} onClick={() => onPage(page - 1)} className={bouton}>
          <ChevronLeft size={16} />
        </button>
        <span className="min-w-[96px] text-center">
          Page {pages === 0 ? 0 : page} / {pages}
        </span>
        <button type="button" aria-label="Page suivante" disabled={page >= pages || chargement} onClick={() => onPage(page + 1)} className={bouton}>
          <ChevronRight size={16} />
        </button>
      </div>
    </div>
  );
  if (!dialogue) return barre;
  return dialogue.pied ? createPortal(barre, dialogue.pied) : null;
}

export function Champ({ libelle, children }: { libelle: string; children: ReactNode }) {
  return (
    <div className="flex flex-col gap-0.5">
      <span className="text-[11px] font-semibold tracking-[0.04em] text-[#64748b] uppercase">{libelle}</span>
      <span className="text-[13px] text-[#0f172a]">{children}</span>
    </div>
  );
}

export function SaisieMotif({ valeur, onChange, erreur, libelle = "Motif (obligatoire)" }: { valeur: string; onChange: (v: string) => void; erreur?: string; libelle?: string }) {
  return (
    <label className="flex flex-col gap-1.5 text-[13px] font-semibold text-[#334155]">
      {libelle}
      <textarea
        aria-label="Motif"
        className="min-h-[72px] w-full rounded-md border border-[#cbd5e1] p-2.5 text-[13px] font-normal outline-none focus:border-[#2a7f62]"
        maxLength={500}
        value={valeur}
        onChange={(e) => onChange(e.target.value)}
      />
      {erreur ? (
        <span role="alert" className="text-[12px] font-normal text-[#be123c]">
          {erreur}
        </span>
      ) : null}
    </label>
  );
}

/** Dialogue de confirmation, avec motif ou case à cocher obligatoires si demandés. Reste ouvert et affiche l'erreur en cas d'échec. */
export function DialogConfirmation({
  titre,
  description,
  bouton,
  avecMotif = false,
  engagement,
  onConfirmer,
  onFermer,
}: {
  titre: string;
  description: ReactNode;
  bouton: string;
  avecMotif?: boolean;
  /** Texte de la case à cocher sans laquelle on ne peut pas confirmer. */
  engagement?: string;
  onConfirmer: (motif: string) => Promise<unknown>;
  onFermer: () => void;
}) {
  const [motif, setMotif] = useState("");
  const [engage, setEngage] = useState(false);
  const [enCours, setEnCours] = useState(false);
  const [erreur, setErreur] = useState<string | null>(null);

  async function confirmer() {
    setEnCours(true);
    setErreur(null);
    try {
      await onConfirmer(motif.trim());
      onFermer();
    } catch (e) {
      setErreur(erreursChamps(e).motif ?? messageErreur(e));
      setEnCours(false);
    }
  }

  return (
    <Dialog open onOpenChange={(o) => (o || enCours ? undefined : onFermer())}>
      <DialogContent className={DIALOG}>
        <div className={DIALOG_CORPS}>
          <DialogHeader>
            <DialogTitle>{titre}</DialogTitle>
            <DialogDescription>{description}</DialogDescription>
          </DialogHeader>
          {avecMotif ? <SaisieMotif valeur={motif} onChange={setMotif} /> : null}
          {engagement ? (
            <label className="flex cursor-pointer items-start gap-2.5 text-[13px] font-semibold text-[#334155]">
              <input type="checkbox" className="mt-0.5 size-4 accent-[#1e6650]" checked={engage} onChange={(e) => setEngage(e.target.checked)} />
              {engagement}
            </label>
          ) : null}
          {erreur ? (
            <p role="alert" className="m-0 rounded-md border border-[#fecaca] bg-[#fef2f2] px-3 py-2 text-[13px] text-[#b91c1c]">
              {erreur}
            </p>
          ) : null}
        </div>
        <DialogFooter className={DIALOG_PIED}>
          <button type="button" className={BOUTON} disabled={enCours} onClick={onFermer}>
            Annuler
          </button>
          <button type="button" className={BOUTON_VERT} disabled={enCours || (avecMotif && motif.trim() === "") || (Boolean(engagement) && !engage)} onClick={() => void confirmer()}>
            {enCours ? <Loader2 size={16} className="animate-spin" /> : null}
            {bouton}
          </button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
