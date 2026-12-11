import { useEffect, useMemo, useState, type DragEvent, type ReactNode } from "react";
import { useQueryClient } from "@tanstack/react-query";
import { invaliderCompletudeReferentiels } from "@/portails/Sof/api/referentiels/queries";
import {
  Ban,
  Check,
  ChevronDown,
  ChevronRight,
  ChevronsDownUp,
  ChevronsUpDown,
  EllipsisVertical,
  GripVertical,
  Loader2,
  Move,
  Pencil,
  Plus,
  RotateCcw,
  Trash2,
  Upload,
  X,
} from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofChargement } from "@/portails/Sof/components/SofTableChargement";
import { DialogImportReferentiel } from "@/portails/Sof/components/DialogImportReferentiel";
import {
  creerRubriqueDepense,
  creerRubriqueRecette,
  deplacerRubriqueDepense,
  deplacerRubriqueRecette,
  enregistrerRubriqueDepense,
  enregistrerRubriqueRecette,
  listerRubriquesDepenses,
  listerRubriquesRecettes,
  supprimerRubriqueDepense,
  supprimerRubriqueRecette,
} from "@/portails/Sof/api/referentiels/referentiel";
import {
  valeurLigne,
  type LigneImport,
} from "@/portails/Sof/lib/import-referentiel-fichier";
import type {
  NatureDepense,
  RubriqueDestination,
  SectionRecette,
} from "@/portails/Sof/types/referentiel.interface";
import { useAuth } from "@/shared/hooks/use-auth";
import { cn } from "@/shared/lib/utils";
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from "@/shared/components/ui/alert-dialog";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/shared/components/ui/dialog";
import {
  Popover,
  PopoverContent,
  PopoverTrigger,
} from "@/shared/components/ui/popover";
import {
  aplatir,
  cleLigne,
  destinationDepot,
  sousArbre,
  zoneDepot,
  type FamilleNomenclature,
  type LigneRubrique,
  type ZoneDepot,
} from "./arbre-nomenclature";

/** Parents avant enfants — requis par l'API (parent_code doit déjà exister). */
function trierLignesImportParParent(lignes: LigneImport[]): LigneImport[] {
  const items = lignes
    .map((l, index) => ({
      l,
      index,
      code: valeurLigne(l, "code").toUpperCase(),
      parent: valeurLigne(l, "parent_code", "parent").toUpperCase(),
    }))
    .filter((it) => it.code !== "");
  if (items.length === 0) return lignes;

  const byCode = new Map(items.map((it) => [it.code, it]));
  const indeg = new Map<string, number>();
  const enfants = new Map<string, string[]>();
  for (const it of items) {
    indeg.set(it.code, 0);
    enfants.set(it.code, []);
  }
  for (const it of items) {
    if (it.parent && byCode.has(it.parent)) {
      enfants.get(it.parent)!.push(it.code);
      indeg.set(it.code, (indeg.get(it.code) ?? 0) + 1);
    }
  }

  const file = items
    .filter((it) => (indeg.get(it.code) ?? 0) === 0)
    .sort((a, b) => a.index - b.index)
    .map((it) => it.code);
  const ordre: string[] = [];
  while (file.length > 0) {
    const u = file.shift()!;
    ordre.push(u);
    for (const v of enfants.get(u) ?? []) {
      const d = (indeg.get(v) ?? 1) - 1;
      indeg.set(v, d);
      if (d === 0) file.push(v);
    }
  }

  const vus = new Set(ordre);
  const resultats = ordre.map((c) => byCode.get(c)!.l);
  for (const it of items) {
    if (!vus.has(it.code)) resultats.push(it.l);
  }
  return resultats;
}

function infererSectionRecette(libelle: string, code: string): SectionRecette {
  const u = libelle.toUpperCase();
  if (u.includes("PETROLE") && !u.includes("HORS")) return "petrole";
  if (u.includes("EMPRUNT")) return "emprunt";
  if (u.includes("NON BUDGET")) return "non_budgetaire";
  if (u.includes("AFFECT")) return "recettes_affectees";
  if (u.includes("NON FISCAL")) return "recettes_non_fiscales";
  if (
    u.includes("FISCAL") ||
    u.includes("DOUANE") ||
    u.includes("IMPOT") ||
    u.includes("TAXE") ||
    u.includes("TVA")
  ) {
    return "recettes_fiscales";
  }
  if (u.startsWith("TOTAL") || code.startsWith("R1")) return "non_budgetaire";
  return "non_budgetaire";
}

function infererNatureDepense(libelle: string): NatureDepense {
  const u = libelle
    .toUpperCase()
    .normalize("NFD")
    .replace(/\p{M}/gu, "");
  if (u.includes("ANTERIEUR") || u.includes("EX ANT")) return "ex_anterieur";
  if (u.includes("SANS ORDONNANCEMENT")) return "sans_ordonnancement";
  return "exercice_courant";
}

const menuActionCls =
  "flex w-full items-center gap-2 rounded-md px-2.5 py-1.5 text-left text-[13px] font-medium text-[#1e6650] outline-none hover:bg-[#e3f1ea] focus:bg-[#e3f1ea] focus-visible:bg-[#e3f1ea] disabled:cursor-not-allowed disabled:opacity-45";
const menuActionDangerCls =
  "flex w-full items-center gap-2 rounded-md px-2.5 py-1.5 text-left text-[13px] font-medium text-[#b91c1c] outline-none hover:bg-[#fef2f2] focus:bg-[#fef2f2] focus-visible:bg-[#fef2f2] disabled:cursor-not-allowed disabled:opacity-45";

type Feuille = "Recettes" | "Dépenses" | "SROT";
/** Liste = toutes les lignes, sans retrait · Arbre = libellés en retrait, parents repliables */
type ModeVue = "liste" | "arbre";

/**
 * Code | Libellé | Niveau | TOFE | Actif | Actions. Le code a sa propre colonne : les libellés
 * d'un même niveau s'alignent quelle que soit la longueur du code (REC-G04 / 300).
 */
const GRILLE =
  "minmax(112px, max-content) minmax(320px, 1fr) 70px minmax(100px, max-content) 88px 44px";

type ConfirmationLigne =
  | { type: "supprimer"; ligne: LigneRubrique }
  | { type: "desactiver"; ligne: LigneRubrique };
/** Retrait par niveau de l'arbre (px). */
const RETRAIT = 20;
const POLICE_MONO = '"IBM Plex Mono", ui-monospace, monospace';
const TAG_OK = { bg: "#e3f1ea", fg: "#1e6650" };
const TAG_NEU = { bg: "#f1f5f9", fg: "#475569" };

const SECTIONS: { valeur: SectionRecette; libelle: string }[] = [
  { valeur: "petrole", libelle: "Pétrole" },
  { valeur: "recettes_fiscales", libelle: "Recettes fiscales" },
  { valeur: "recettes_non_fiscales", libelle: "Recettes non fiscales" },
  { valeur: "recettes_affectees", libelle: "Recettes affectées" },
  { valeur: "emprunt", libelle: "Emprunt" },
  { valeur: "non_budgetaire", libelle: "Non budgétaire" },
];

const NATURES: { valeur: NatureDepense; libelle: string }[] = [
  { valeur: "exercice_courant", libelle: "Exercice courant" },
  { valeur: "ex_anterieur", libelle: "Exercice antérieur" },
  { valeur: "sans_ordonnancement", libelle: "Sans ordonnancement" },
];

const champCls =
  "h-[38px] w-full rounded-md border border-[#cbd5e1] bg-white px-2.5 text-sm text-[#0f172a] outline-none disabled:bg-[#f8fafc] disabled:text-[#64748b]";
const champRoCls =
  "flex min-h-[38px] items-center rounded-md border border-[#e2e8f0] bg-[#f8fafc] px-2.5 text-sm text-[#0f172a]";

/** Survol en cours pendant un glisser-déposer : ligne visée, zone, texte de l'indicateur. */
interface DepotSurvole {
  cle: string;
  zone: ZoneDepot;
  texte: string;
}

function texteDepot(cible: LigneRubrique, zone: ZoneDepot, deplie: boolean): string {
  if (zone === "dans") return `Dans ${cible.code}`;
  if (zone === "apres" && cible.nb_enfants > 0 && deplie) return `En tête de ${cible.code}`;
  return zone === "avant" ? `Avant ${cible.code}` : `Après ${cible.code}`;
}

function BoutonHeader({
  label,
  icon: Icon,
  onClick,
  disabled,
  title,
  actif,
}: {
  label: string;
  icon: typeof Plus;
  onClick: () => void;
  disabled?: boolean;
  title?: string;
  actif?: boolean;
}) {
  return (
    <button
      type="button"
      onClick={onClick}
      disabled={disabled}
      title={title}
      className={cn(
        "inline-flex h-[38px] items-center gap-2 rounded-md border px-3.5 text-[13.5px] font-semibold",
        disabled
          ? "cursor-not-allowed border-[#cbd5e1] bg-white text-[#0f172a] opacity-50"
          : actif
            ? "cursor-pointer border-[#2a7f62] bg-[#f0f7f4] text-[#1e6650]"
            : "cursor-pointer border-[#cbd5e1] bg-white text-[#0f172a] hover:brightness-95",
      )}
    >
      <Icon size={16} strokeWidth={2.2} />
      {label}
    </button>
  );
}

function BoutonCarte({
  label,
  icon: Icon,
  onClick,
  primary,
  disabled,
}: {
  label: string;
  icon: typeof Check;
  onClick: () => void;
  primary?: boolean;
  disabled?: boolean;
}) {
  return (
    <button
      type="button"
      onClick={onClick}
      disabled={disabled}
      className={cn(
        "inline-flex h-8 items-center gap-1.5 rounded-md border px-3 text-[13px] font-semibold",
        disabled ? "cursor-not-allowed opacity-50" : "cursor-pointer",
      )}
      style={{
        background: primary ? "#2a7f62" : "#fff",
        color: primary ? "#fff" : "#0f172a",
        borderColor: primary ? "#2a7f62" : "#cbd5e1",
      }}
    >
      <Icon size={14} strokeWidth={2.2} />
      {label}
    </button>
  );
}

function BoutonOutil({
  label,
  icon: Icon,
  onClick,
  title,
}: {
  label: string;
  icon: typeof Plus;
  onClick: () => void;
  title: string;
}) {
  return (
    <button
      type="button"
      onClick={onClick}
      title={title}
      className="inline-flex h-7 items-center gap-1.5 rounded px-2 text-[12.5px] font-semibold text-[#475569] hover:bg-[#f1f5f9]"
    >
      <Icon size={14} />
      {label}
    </button>
  );
}

function Champ({
  label,
  wide,
  children,
}: {
  label: string;
  wide?: boolean;
  children: ReactNode;
}) {
  return (
    <div
      className="flex flex-col gap-1.5"
      style={{ gridColumn: wide ? "1 / -1" : "auto" }}
    >
      <label className="text-[12.5px] font-semibold text-[#334155]">{label}</label>
      {children}
    </div>
  );
}

export default function RubriquesBudgetaires() {
  const { hasAnyRole } = useAuth();
  const queryClient = useQueryClient();
  const estChef = hasAnyRole(["CHEF_SOF"]);

  const [feuille, setFeuille] = useState<Feuille>("SROT");
  const [modeVue, setModeVue] = useState<ModeVue>("arbre");
  const [recettes, setRecettes] = useState<LigneRubrique[]>([]);
  const [depenses, setDepenses] = useState<LigneRubrique[]>([]);
  const [chargement, setChargement] = useState(true);
  /** Clé famille:code de la rubrique ouverte (un code peut exister dans les deux familles). */
  const [selection, setSelection] = useState<string | null>(null);
  /** Parents repliés, par clé famille:code. */
  const [replies, setReplies] = useState<Record<string, boolean>>({});
  const [enregistrement, setEnregistrement] = useState(false);
  const [modeDeplacement, setModeDeplacement] = useState(false);
  const [dragCle, setDragCle] = useState<string | null>(null);
  const [depot, setDepot] = useState<DepotSurvole | null>(null);
  const [dialogAjout, setDialogAjout] = useState(false);
  const [dialogImport, setDialogImport] = useState(false);
  const [dialogEdition, setDialogEdition] = useState(false);
  const [ajoutEnCours, setAjoutEnCours] = useState(false);
  const [confirmation, setConfirmation] = useState<ConfirmationLigne | null>(null);
  const [confirmationEnCours, setConfirmationEnCours] = useState(false);
  const [menuActionsCle, setMenuActionsCle] = useState<string | null>(null);

  const [libelle, setLibelle] = useState("");
  const [parentEdition, setParentEdition] = useState("");
  const [codeTofe, setCodeTofe] = useState("");
  const [actif, setActif] = useState(true);

  const [nouvCode, setNouvCode] = useState("");
  const [nouvLibelle, setNouvLibelle] = useState("");
  const [nouvFamille, setNouvFamille] = useState<FamilleNomenclature>("Recettes");
  const [nouvParent, setNouvParent] = useState("");
  const [nouvTofe, setNouvTofe] = useState("");
  const [nouvActif, setNouvActif] = useState(true);
  const [nouvSection, setNouvSection] = useState<SectionRecette>("petrole");
  const [nouvNature, setNouvNature] = useState<NatureDepense>("exercice_courant");

  async function recharger(garderCle?: string | null) {
    const [r, d] = await Promise.all([
      listerRubriquesRecettes(),
      listerRubriquesDepenses(),
    ]);
    const lr = aplatir(r.rubriques ?? [], "Recettes");
    const ld = aplatir(d.rubriques ?? [], "Dépenses");
    setRecettes(lr);
    setDepenses(ld);
    if (garderCle && [...lr, ...ld].some((x) => cleLigne(x.famille, x.code) === garderCle)) {
      setSelection(garderCle);
    }
    return { lr, ld };
  }

  useEffect(() => {
    let actifReq = true;
    setChargement(true);
    recharger()
      .catch((e) =>
        toast.error(
          e instanceof Error ? e.message : "Impossible de charger la nomenclature.",
        ),
      )
      .finally(() => {
        if (actifReq) setChargement(false);
      });
    return () => {
      actifReq = false;
    };
  }, []);

  useEffect(() => {
    setDialogEdition(false);
    setSelection(null);
    setDragCle(null);
    setDepot(null);
  }, [feuille]);

  const lignesDe = (famille: FamilleNomenclature) =>
    famille === "Recettes" ? recettes : depenses;

  const source = useMemo(() => {
    if (feuille === "Recettes") return recettes;
    if (feuille === "Dépenses") return depenses;
    return [...recettes, ...depenses];
  }, [feuille, recettes, depenses]);

  const vueSrot = feuille === "SROT";

  const estDeplie = (famille: FamilleNomenclature) => (code: string) =>
    modeVue === "liste" || !replies[cleLigne(famille, code)];

  const filtrerVisibles = (lignes: LigneRubrique[]) => {
    if (modeVue === "liste") return lignes;
    return lignes.filter(
      (l) => !l.chemin_parents.some((ancetre) => replies[cleLigne(l.famille, ancetre)]),
    );
  };

  const lignesVisibles = useMemo(
    () => filtrerVisibles(source),
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [source, replies, modeVue],
  );

  const blocsSrot = useMemo(
    () =>
      [
        { id: "Recettes" as const, lignes: filtrerVisibles(recettes) },
        { id: "Dépenses" as const, lignes: filtrerVisibles(depenses) },
      ] as const,
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [recettes, depenses, replies, modeVue],
  );

  const courante = useMemo(
    () => source.find((l) => cleLigne(l.famille, l.code) === selection) ?? null,
    [source, selection],
  );

  const ligneGlissee = useMemo(
    () => (dragCle ? (source.find((l) => cleLigne(l.famille, l.code) === dragCle) ?? null) : null),
    [source, dragCle],
  );

  /** La rubrique glissée et ses sous-rubriques (elles bougent avec elle). */
  const clesGlissees = useMemo(() => {
    if (!ligneGlissee) return new Set<string>();
    const codes = sousArbre(lignesDe(ligneGlissee.famille), ligneGlissee.code);
    return new Set([...codes].map((c) => cleLigne(ligneGlissee.famille, c)));
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [ligneGlissee, recettes, depenses]);

  /** Parents possibles dans la fiche : même famille, hors la rubrique et ses sous-rubriques. */
  const parentsPossibles = useMemo(() => {
    if (!courante) return [];
    const lignes = lignesDe(courante.famille);
    const exclus = sousArbre(lignes, courante.code);
    return lignes.filter((l) => !exclus.has(l.code));
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [courante, recettes, depenses]);

  useEffect(() => {
    if (!courante) {
      setLibelle("");
      setParentEdition("");
      setCodeTofe("");
      setActif(true);
      return;
    }
    setLibelle(courante.libelle);
    setParentEdition(courante.parent_code ?? "");
    setCodeTofe(courante.code_tofe ?? "");
    setActif(courante.actif);
  }, [courante]);

  function ouvrirEdition(cle: string) {
    setSelection(cle);
    setDialogEdition(true);
  }

  function ouvrirAjout() {
    // Nomenclature affichée ; en vue SROT, celle de la rubrique ouverte, sinon Recettes.
    const famille: FamilleNomenclature =
      feuille === "SROT" ? (courante?.famille ?? "Recettes") : feuille;
    setNouvFamille(famille);
    setNouvCode("");
    setNouvLibelle("");
    setNouvParent(courante?.famille === famille ? courante.code : "");
    setNouvTofe("");
    setNouvActif(true);
    setNouvSection(courante?.section ?? "petrole");
    setNouvNature(courante?.nature ?? "exercice_courant");
    setDialogAjout(true);
  }

  function changerFamilleAjout(famille: FamilleNomenclature) {
    setNouvFamille(famille);
    // Les parents proposés sont ceux de l'autre nomenclature.
    setNouvParent("");
  }

  async function confirmerAjout() {
    if (!estChef) return;
    const famille = nouvFamille;
    const code = nouvCode.trim().toUpperCase();
    const lib = nouvLibelle.trim();
    if (!code || !lib) {
      toast.error("Code et libellé sont obligatoires.");
      return;
    }
    setAjoutEnCours(true);
    try {
      const parent = nouvParent || null;
      if (famille === "Recettes") {
        await creerRubriqueRecette({
          code,
          libelle: lib,
          parent_code: parent,
          section: parent ? undefined : nouvSection,
          code_tofe: nouvTofe.trim() || null,
          actif: nouvActif,
        });
      } else {
        await creerRubriqueDepense({
          code,
          libelle: lib,
          parent_code: parent,
          nature: parent ? undefined : nouvNature,
          code_tofe: nouvTofe.trim() || null,
          actif: nouvActif,
        });
      }
      setDialogAjout(false);
      if (parent) {
        setReplies((s) => ({ ...s, [cleLigne(famille, parent)]: false }));
      }
      await recharger(cleLigne(famille, code));
      toast.success("Rubrique ajoutée.");
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Ajout impossible.");
    } finally {
      setAjoutEnCours(false);
    }
  }

  function deplacerVers(
    famille: FamilleNomenclature,
    code: string,
    destination: RubriqueDestination,
  ) {
    return famille === "Recettes"
      ? deplacerRubriqueRecette(code, destination)
      : deplacerRubriqueDepense(code, destination);
  }

  async function onEnregistrer() {
    if (!estChef || !courante) return;
    const lib = libelle.trim();
    if (!lib) {
      toast.error("Le libellé est obligatoire.");
      return;
    }
    const cle = cleLigne(courante.famille, courante.code);
    const nouveauParent = parentEdition || null;
    setEnregistrement(true);
    try {
      // L'ordre n'est pas envoyé : il se règle par glisser-déposer.
      const payload = {
        libelle: lib,
        code_tofe: codeTofe.trim() || null,
        actif,
      };
      if (courante.famille === "Recettes") {
        await enregistrerRubriqueRecette(courante.code, payload);
      } else {
        await enregistrerRubriqueDepense(courante.code, payload);
      }
      if (nouveauParent !== (courante.parent_code ?? null)) {
        // Nouveau parent : la rubrique se range en dernier parmi ses nouveaux frères.
        const lignes = lignesDe(courante.famille);
        const position = lignes.filter(
          (l) => (l.parent_code ?? null) === nouveauParent && l.code !== courante.code,
        ).length;
        await deplacerVers(courante.famille, courante.code, {
          parent_code: nouveauParent,
          position,
        });
        if (nouveauParent) {
          setReplies((s) => ({ ...s, [cleLigne(courante.famille, nouveauParent)]: false }));
        }
      }
      await recharger(cle);
      toast.success("Rubrique enregistrée.");
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Enregistrement impossible.");
    } finally {
      setEnregistrement(false);
    }
  }

  async function basculerActifLigne(ligne: LigneRubrique) {
    if (!estChef) return;
    const suivant = !ligne.actif;
    const payload = {
      libelle: ligne.libelle,
      code_tofe: ligne.code_tofe,
      actif: suivant,
    };
    if (ligne.famille === "Recettes") {
      await enregistrerRubriqueRecette(ligne.code, payload);
    } else {
      await enregistrerRubriqueDepense(ligne.code, payload);
    }
    if (courante && cleLigne(courante.famille, courante.code) === cleLigne(ligne.famille, ligne.code)) {
      setActif(suivant);
    }
    await recharger(cleLigne(ligne.famille, ligne.code));
    toast.success(suivant ? "Rubrique réactivée." : "Rubrique désactivée.");
  }

  async function onBasculerActif() {
    if (!estChef || !courante) return;
    setEnregistrement(true);
    try {
      await basculerActifLigne(courante);
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Action impossible.");
    } finally {
      setEnregistrement(false);
    }
  }

  async function confirmerActionLigne() {
    if (!estChef || !confirmation) return;
    setConfirmationEnCours(true);
    try {
      if (confirmation.type === "supprimer") {
        const { ligne } = confirmation;
        if (ligne.famille === "Recettes") {
          await supprimerRubriqueRecette(ligne.code);
        } else {
          await supprimerRubriqueDepense(ligne.code);
        }
        if (selection === cleLigne(ligne.famille, ligne.code)) {
          setSelection(null);
          setDialogEdition(false);
        }
        setConfirmation(null);
        await recharger();
        toast.success("Rubrique supprimée.");
      } else {
        await basculerActifLigne(confirmation.ligne);
        setConfirmation(null);
      }
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Action impossible.");
    } finally {
      setConfirmationEnCours(false);
    }
  }

  function finirGlisser() {
    setDragCle(null);
    setDepot(null);
  }

  /** Zone et destination du survol, ou null si la ligne n'accepte pas la rubrique glissée. */
  function evaluerDepot(e: DragEvent<HTMLDivElement>, cible: LigneRubrique) {
    if (!ligneGlissee || ligneGlissee.famille !== cible.famille) return null;
    const rect = e.currentTarget.getBoundingClientRect();
    const zone = zoneDepot(e.clientY - rect.top, rect.height);
    const deplie = estDeplie(cible.famille);
    const resultat = destinationDepot(
      lignesDe(cible.famille),
      ligneGlissee.code,
      cible.code,
      zone,
      deplie,
    );
    return resultat.ok
      ? { zone, resultat, texte: texteDepot(cible, zone, deplie(cible.code)) }
      : null;
  }

  async function deposer(e: DragEvent<HTMLDivElement>, cible: LigneRubrique) {
    const glissee = ligneGlissee;
    const evalue = evaluerDepot(e, cible);
    finirGlisser();
    if (!estChef || !glissee || !evalue || !evalue.resultat.ok) return;
    const { destination, origine, memePlace } = evalue.resultat;
    if (memePlace) return;

    const famille = glissee.famille;
    setEnregistrement(true);
    try {
      await deplacerVers(famille, glissee.code, destination);
      if (destination.parent_code) {
        setReplies((s) => ({ ...s, [cleLigne(famille, destination.parent_code!)]: false }));
      }
      await recharger();
      const sous = destination.parent_code ? `sous ${destination.parent_code}` : "à la racine";
      toast.success(
        destination.parent_code === origine.parent_code
          ? `« ${glissee.code} » : ordre mis à jour.`
          : `« ${glissee.code} » rangée ${sous}.`,
        {
          action: {
            label: "Annuler",
            onClick: () => void annulerDeplacement(famille, glissee.code, origine),
          },
        },
      );
    } catch (err) {
      toast.error(err instanceof Error ? err.message : "Déplacement impossible.");
    } finally {
      setEnregistrement(false);
    }
  }

  async function annulerDeplacement(
    famille: FamilleNomenclature,
    code: string,
    origine: RubriqueDestination,
  ) {
    setEnregistrement(true);
    try {
      await deplacerVers(famille, code, origine);
      await recharger();
      toast.success(`« ${code} » est revenue à sa place.`);
    } catch (err) {
      toast.error(err instanceof Error ? err.message : "Annulation impossible.");
    } finally {
      setEnregistrement(false);
    }
  }

  const parentsAvecEnfants = useMemo(() => {
    const pool =
      feuille === "Recettes"
        ? recettes
        : feuille === "Dépenses"
          ? depenses
          : [...recettes, ...depenses];
    return pool.filter((l) => l.nb_enfants > 0);
  }, [feuille, recettes, depenses]);

  const arbreToutReplie =
    parentsAvecEnfants.length > 0 &&
    parentsAvecEnfants.every((l) => !!replies[cleLigne(l.famille, l.code)]);

  function toutReplier(replier: boolean) {
    if (!replier) {
      setReplies({});
      return;
    }
    const tout: Record<string, boolean> = {};
    for (const l of parentsAvecEnfants) {
      tout[cleLigne(l.famille, l.code)] = true;
    }
    setReplies(tout);
  }

  const titreTableau =
    feuille === "SROT"
      ? "Nomenclature SROT (recettes & dépenses)"
      : `Nomenclature ${feuille.toLowerCase()}`;
  const parentAffiche = courante?.parent_code
    ? `${courante.parent_code} · ${courante.parent_libelle ?? ""}`.trim()
    : "— Racine —";
  const lectureSeule = !estChef;
  const parentRacine = !nouvParent;

  type ItemAffiche =
    | { type: "entete"; id: FamilleNomenclature }
    | { type: "ligne"; ligne: LigneRubrique };

  const itemsAffiches = useMemo((): ItemAffiche[] => {
    if (!vueSrot) {
      return lignesVisibles.map((ligne) => ({ type: "ligne" as const, ligne }));
    }
    const out: ItemAffiche[] = [];
    for (const bloc of blocsSrot) {
      out.push({ type: "entete", id: bloc.id });
      for (const ligne of bloc.lignes) {
        out.push({ type: "ligne", ligne });
      }
    }
    return out;
  }, [vueSrot, lignesVisibles, blocsSrot]);

  const aucuneLigne = vueSrot
    ? blocsSrot.every((b) => b.lignes.length === 0)
    : lignesVisibles.length === 0;

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Nomenclature SROT"
        description="Arbre de la nomenclature SROT. Cliquez une rubrique pour l'éditer."
        actions={
          <>
            <BoutonHeader
              label="Ajouter"
              icon={Plus}
              disabled={!estChef}
              title={!estChef ? "Réservé au Chef SOF" : undefined}
              onClick={ouvrirAjout}
            />
            <BoutonHeader
              label="Importer"
              icon={Upload}
              disabled={!estChef}
              title={
                !estChef
                  ? "Réservé au Chef SOF"
                  : "Importer un fichier Excel ou CSV"
              }
              onClick={() => setDialogImport(true)}
            />
            <BoutonHeader
              label="Déplacer"
              icon={Move}
              disabled={!estChef}
              actif={modeDeplacement}
              title={
                !estChef
                  ? "Réservé au Chef SOF"
                  : modeDeplacement
                    ? "Quitter le mode déplacement"
                    : "Glisser-déposer : réordonner ou changer de section"
              }
              onClick={() => {
                setModeDeplacement((v) => !v);
                finirGlisser();
              }}
            />
          </>
        }
      />

      <section className="min-w-0 overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
          <div
            className="flex flex-wrap items-center justify-between gap-2.5 border-b border-[#e2e8f0]"
            style={{ padding: "12px 16px" }}
          >
            <div className="flex min-w-0 flex-wrap items-center gap-2.5">
              <span className="text-[15px] font-semibold text-[#0f172a]">
                {titreTableau}
              </span>
              {modeDeplacement ? (
                <span className="text-[12.5px] text-[#1e6650]">
                  Mode déplacement · haut ou bas de la ligne visée : avant ou après
                  elle · milieu : dedans
                </span>
              ) : null}
            </div>
            <div className="flex flex-wrap items-center gap-2">
              {modeVue === "arbre" ? (
                <BoutonOutil
                  label={arbreToutReplie ? "Déplier" : "Replier"}
                  icon={arbreToutReplie ? ChevronsUpDown : ChevronsDownUp}
                  title={
                    arbreToutReplie
                      ? "Déplier toutes les rubriques"
                      : "Replier toutes les rubriques"
                  }
                  onClick={() => toutReplier(!arbreToutReplie)}
                />
              ) : null}
              <div className="flex rounded-md border border-[#cbd5e1] bg-[#f8fafc] p-0.5">
                {(
                  [
                    { id: "liste" as const, label: "Liste" },
                    { id: "arbre" as const, label: "Arbre" },
                  ] as const
                ).map((opt) => {
                  const on = modeVue === opt.id;
                  return (
                    <button
                      key={opt.id}
                      type="button"
                      onClick={() => setModeVue(opt.id)}
                      title={
                        opt.id === "liste"
                          ? "Toutes les rubriques, sans retrait"
                          : "Libellés en retrait selon le niveau, parents repliables"
                      }
                      className="h-7 rounded px-2.5 text-[12.5px] font-semibold"
                      style={{
                        background: on ? "#fff" : "transparent",
                        color: on ? "#1e6650" : "#475569",
                        boxShadow: on ? "0 1px 2px rgba(15,23,42,.15)" : "none",
                      }}
                    >
                      {opt.label}
                    </button>
                  );
                })}
              </div>
              <div className="flex rounded-md border border-[#cbd5e1] bg-[#f8fafc] p-0.5">
                {(["SROT", "Recettes", "Dépenses"] as const).map((opt) => {
                  const on = feuille === opt;
                  return (
                    <button
                      key={opt}
                      type="button"
                      onClick={() => setFeuille(opt)}
                      title={
                        opt === "SROT"
                          ? "Présentation combinée recettes et dépenses"
                          : undefined
                      }
                      className="h-7 rounded px-2.5 text-[12.5px] font-semibold"
                      style={{
                        background: on ? "#fff" : "transparent",
                        color: on ? "#1e6650" : "#475569",
                        boxShadow: on ? "0 1px 2px rgba(15,23,42,.15)" : "none",
                      }}
                    >
                      {opt}
                    </button>
                  );
                })}
              </div>
            </div>
          </div>

          {chargement ? (
            <SofChargement minHeight={240} />
          ) : (
            <div className="overflow-x-auto">
              <div style={{ minWidth: 820 }}>
                <div
                  className="grid border-b border-[#e2e8f0] bg-[#f8fafc]"
                  style={{ gridTemplateColumns: GRILLE }}
                >
                  {(
                    [
                      ["Code", "flex-start"],
                      ["Libellé", "flex-start"],
                      ["Niveau", "center"],
                      ["Code TOFE", "flex-start"],
                      ["Actif", "flex-start"],
                      ["", "flex-end"],
                    ] as const
                  ).map(([l, jc], i) => (
                    <div
                      key={l || `col-actions-${i}`}
                      className="whitespace-nowrap px-2.5 py-[9px] text-[11px] font-semibold tracking-[0.05em] text-[#64748b] uppercase"
                      style={{
                        display: "flex",
                        alignItems: "center",
                        justifyContent: jc,
                      }}
                    >
                      {l}
                    </div>
                  ))}
                </div>

                {aucuneLigne ? (
                  <div className="px-4 py-6 text-center text-[13.5px] text-[#64748b]">
                    Aucune ligne.
                  </div>
                ) : (
                  itemsAffiches.map((item) => {
                    if (item.type === "entete") {
                      const nb =
                        item.id === "Recettes"
                          ? blocsSrot[0].lignes.length
                          : blocsSrot[1].lignes.length;
                      return (
                        <div
                          key={`entete-${item.id}`}
                          className="flex items-center justify-between gap-2 border-b border-[#e2e8f0] bg-[#f0f7f4] px-3 py-2"
                        >
                          <span className="text-[12.5px] font-semibold tracking-[0.04em] text-[#1e6650] uppercase">
                            {item.id}
                          </span>
                          <span
                            className="text-[11.5px] tabular-nums text-[#64748b]"
                            style={{ fontFamily: POLICE_MONO }}
                          >
                            {nb} ligne{nb > 1 ? "s" : ""}
                          </span>
                        </div>
                      );
                    }

                    const ligne = item.ligne;
                    const cle = cleLigne(ligne.famille, ligne.code);
                    const sel = cle === selection;
                    const profondeur = ligne.chemin_parents.length;
                    const racine = profondeur === 0;
                    const arbre = modeVue === "arbre";
                    const retrait = arbre ? profondeur * RETRAIT : 0;
                    const replie = !!replies[cle];
                    const glissee = clesGlissees.has(cle);
                    const zone = depot?.cle === cle ? depot.zone : null;
                    const deplacable = modeDeplacement && estChef && !enregistrement;
                    return (
                      <div
                        key={cle}
                        role="button"
                        tabIndex={0}
                        draggable={deplacable}
                        onDragStart={(e) => {
                          if (!deplacable) return;
                          e.dataTransfer.effectAllowed = "move";
                          e.dataTransfer.setData("text/plain", ligne.code);
                          setDragCle(cle);
                        }}
                        onDragEnd={finirGlisser}
                        onDragOver={(e) => {
                          const evalue = evaluerDepot(e, ligne);
                          if (!evalue) {
                            if (depot?.cle === cle) setDepot(null);
                            return;
                          }
                          e.preventDefault();
                          e.dataTransfer.dropEffect = "move";
                          if (depot?.cle !== cle || depot.zone !== evalue.zone) {
                            setDepot({ cle, zone: evalue.zone, texte: evalue.texte });
                          }
                        }}
                        onDragLeave={(e) => {
                          if (e.currentTarget.contains(e.relatedTarget as Node | null)) return;
                          setDepot((d) => (d?.cle === cle ? null : d));
                        }}
                        onDrop={(e) => {
                          e.preventDefault();
                          void deposer(e, ligne);
                        }}
                        onClick={() => {
                          if (!modeDeplacement) ouvrirEdition(cle);
                        }}
                        onKeyDown={(e) => {
                          if (e.key === "Enter" || e.key === " ") {
                            e.preventDefault();
                            if (!modeDeplacement) ouvrirEdition(cle);
                          }
                        }}
                        className={cn(
                          "relative grid min-h-[40px] border-b text-[13px]",
                          racine ? "border-[#dfe7e3]" : "border-[#eef2f4]",
                          modeDeplacement
                            ? "cursor-grab active:cursor-grabbing"
                            : "cursor-pointer",
                          sel || zone === "dans"
                            ? "bg-[#e3f1ea]"
                            : racine
                              ? "bg-[#f3f7f5] hover:bg-[#eaf2ee]"
                              : ligne.titre
                                ? "bg-[#fafbfc] hover:bg-[#f4f8f6]"
                                : "bg-white hover:bg-[#f4f8f6]",
                          zone === "dans" && "ring-2 ring-inset ring-[#2a7f62]/50",
                          glissee && "opacity-40",
                        )}
                        style={{ gridTemplateColumns: GRILLE }}
                      >
                        {zone === "avant" || zone === "apres" ? (
                          <span
                            aria-hidden
                            className="pointer-events-none absolute inset-x-0 z-10 h-[3px] bg-[#2a7f62]"
                            style={zone === "avant" ? { top: -2 } : { bottom: -2 }}
                          />
                        ) : null}
                        {zone ? (
                          <span
                            className="pointer-events-none absolute right-2 z-20 rounded bg-[#2a7f62] px-1.5 py-px text-[11px] font-semibold text-white"
                            style={
                              zone === "avant"
                                ? { top: -9 }
                                : zone === "apres"
                                  ? { bottom: -9 }
                                  : { top: "50%", transform: "translateY(-50%)" }
                            }
                          >
                            {depot?.texte}
                          </span>
                        ) : null}

                        <div
                          className="flex min-w-0 items-center gap-1.5 px-2.5 py-1.5"
                          style={{ fontFamily: POLICE_MONO }}
                        >
                          {modeDeplacement ? (
                            <span className="shrink-0 text-[#94a3b8]" aria-hidden>
                              <GripVertical size={14} />
                            </span>
                          ) : null}
                          <span
                            className={cn(
                              "whitespace-nowrap",
                              ligne.titre
                                ? "text-[12px] text-[#94a3b8]"
                                : racine
                                  ? "font-semibold text-[#0f172a]"
                                  : "text-[#0f172a]",
                            )}
                            title={
                              ligne.titre
                                ? "Code de regroupement (sans code officiel dans la nomenclature source)"
                                : undefined
                            }
                          >
                            {ligne.code}
                          </span>
                        </div>

                        <div
                          className="relative flex min-w-0 items-center gap-1.5 py-1.5 pr-2.5"
                          style={{ paddingLeft: 10 + retrait }}
                        >
                          {arbre
                            ? ligne.chemin_parents.map((ancetre, i) => (
                                <span
                                  key={ancetre}
                                  aria-hidden
                                  className="pointer-events-none absolute top-0 bottom-0 w-px bg-[#e2e8f0]"
                                  style={{ left: 10 + i * RETRAIT + 7 }}
                                />
                              ))
                            : null}
                          {arbre && ligne.nb_enfants > 0 ? (
                            <button
                              type="button"
                              className="flex shrink-0 rounded text-[#64748b] hover:bg-[#e2e8f0]"
                              onClick={(e) => {
                                e.stopPropagation();
                                setReplies((s) => ({ ...s, [cle]: !s[cle] }));
                              }}
                              aria-label={replie ? "Déplier" : "Replier"}
                              aria-expanded={!replie}
                            >
                              {replie ? <ChevronRight size={14} /> : <ChevronDown size={14} />}
                            </button>
                          ) : arbre ? (
                            <span className="inline-block w-[14px] shrink-0" aria-hidden />
                          ) : null}
                          <span
                            className={cn(
                              "min-w-0 truncate",
                              racine
                                ? "font-semibold tracking-[0.01em] text-[#0f3d2e]"
                                : ligne.titre
                                  ? "font-semibold text-[#1e293b]"
                                  : "text-[#334155]",
                            )}
                            title={ligne.libelle}
                          >
                            {ligne.libelle}
                          </span>
                          {arbre && replie ? (
                            <span
                              className="shrink-0 rounded bg-[#eef2f4] px-1.5 text-[11px] tabular-nums text-[#64748b]"
                              title={`${ligne.nb_enfants} sous-rubrique${ligne.nb_enfants > 1 ? "s" : ""} repliée${ligne.nb_enfants > 1 ? "s" : ""}`}
                            >
                              {ligne.nb_enfants}
                            </span>
                          ) : null}
                        </div>
                        <div className="flex items-center justify-center px-2.5 py-1.5 tabular-nums text-[#475569]">
                          {ligne.niveau}
                        </div>
                        <div
                          className="flex items-center whitespace-nowrap px-2.5 py-1.5 text-[#475569]"
                          style={{ fontFamily: POLICE_MONO }}
                        >
                          {ligne.code_tofe || "—"}
                        </div>
                        <div className="flex items-center px-2.5 py-1.5">
                          <span
                            className="whitespace-nowrap rounded px-2 py-0.5 text-[11.5px] font-semibold"
                            style={{
                              background: ligne.actif ? TAG_OK.bg : TAG_NEU.bg,
                              color: ligne.actif ? TAG_OK.fg : TAG_NEU.fg,
                              fontFamily: '"IBM Plex Sans", sans-serif',
                            }}
                          >
                            {ligne.actif ? "Actif" : "Inactif"}
                          </span>
                        </div>
                        <div
                          className="flex items-center justify-end px-1.5 py-1.5"
                          onClick={(e) => e.stopPropagation()}
                          onKeyDown={(e) => e.stopPropagation()}
                        >
                          <Popover
                            open={menuActionsCle === cle}
                            onOpenChange={(open) => setMenuActionsCle(open ? cle : null)}
                          >
                            <PopoverTrigger asChild>
                              <button
                                type="button"
                                title="Actions"
                                aria-label={`Actions · ${ligne.code}`}
                                className="inline-flex size-7 items-center justify-center rounded-md border border-transparent text-[#1e6650] hover:border-[#bfdccf] hover:bg-[#f0f7f4] data-[state=open]:border-[#bfdccf] data-[state=open]:bg-[#e3f1ea]"
                              >
                                <EllipsisVertical size={16} strokeWidth={2.2} color="#1e6650" />
                              </button>
                            </PopoverTrigger>
                            <PopoverContent
                              align="end"
                              sideOffset={4}
                              className="w-[168px] gap-0.5 border border-[#bfdccf] bg-[#f0f7f4] p-1 shadow-md ring-0"
                            >
                              <button
                                type="button"
                                className={menuActionCls}
                                onClick={() => {
                                  setMenuActionsCle(null);
                                  ouvrirEdition(cle);
                                }}
                              >
                                <Pencil size={14} strokeWidth={2.2} color="#1e6650" />
                                Modifier
                              </button>
                              <button
                                type="button"
                                className={menuActionCls}
                                disabled={!estChef || enregistrement || confirmationEnCours}
                                onClick={() => {
                                  setMenuActionsCle(null);
                                  setConfirmation({ type: "desactiver", ligne });
                                }}
                              >
                                {ligne.actif ? (
                                  <Ban size={14} strokeWidth={2.2} color="#1e6650" />
                                ) : (
                                  <RotateCcw size={14} strokeWidth={2.2} color="#1e6650" />
                                )}
                                {ligne.actif ? "Désactiver" : "Réactiver"}
                              </button>
                              <button
                                type="button"
                                className={menuActionDangerCls}
                                disabled={
                                  !estChef ||
                                  enregistrement ||
                                  confirmationEnCours ||
                                  ligne.nb_enfants > 0
                                }
                                title={
                                  ligne.nb_enfants > 0
                                    ? "Retirez d’abord les sous-rubriques"
                                    : undefined
                                }
                                onClick={() => {
                                  setMenuActionsCle(null);
                                  setConfirmation({ type: "supprimer", ligne });
                                }}
                              >
                                <Trash2 size={14} strokeWidth={2.2} color="#b91c1c" />
                                Supprimer
                              </button>
                            </PopoverContent>
                          </Popover>
                        </div>
                      </div>
                    );
                  })
                )}
              </div>
            </div>
          )}
      </section>

      <Dialog
        open={dialogEdition && !!courante}
        onOpenChange={(open) => {
          setDialogEdition(open);
          if (!open) setSelection(null);
        }}
      >
        <DialogContent className="gap-0 overflow-hidden p-0 sm:max-w-[520px]">
          <DialogHeader className="gap-1 border-b border-[#e2e8f0] px-6 py-5 text-left">
            <DialogTitle
              className="text-[19px] font-semibold leading-snug"
              style={{ fontFamily: '"IBM Plex Serif", serif' }}
            >
              Rubrique {courante?.code ?? "—"}
            </DialogTitle>
            <DialogDescription className="text-[13.5px] leading-relaxed text-[#64748b]">
              {courante?.famille ? `${courante.famille} · ` : null}
              Modifier le libellé, le parent, le code TOFE ou l&apos;état
              d&apos;activité.
            </DialogDescription>
          </DialogHeader>

          {courante ? (
            <div
              className="grid gap-x-4 gap-y-3.5 px-6 py-[18px]"
              style={{
                gridTemplateColumns:
                  "repeat(auto-fill, minmax(min(100%, 160px), 1fr))",
              }}
            >
              <Champ label="Code">
                <span className={champRoCls} style={{ fontFamily: POLICE_MONO }}>
                  {courante.code}
                </span>
              </Champ>
              <Champ label="Libellé" wide>
                <input
                  value={libelle}
                  onChange={(e) => setLibelle(e.target.value)}
                  disabled={lectureSeule}
                  className={champCls}
                />
              </Champ>
              <Champ label="Parent" wide>
                {lectureSeule ? (
                  <span className={champRoCls}>{parentAffiche}</span>
                ) : (
                  <select
                    value={parentEdition}
                    onChange={(e) => setParentEdition(e.target.value)}
                    aria-label="Parent"
                    className={champCls}
                    title="La rubrique et ses sous-rubriques se rangent en dernier sous le parent choisi."
                  >
                    <option value="">— Racine —</option>
                    {parentsPossibles.map((l) => (
                      <option key={l.code} value={l.code}>
                        {"\u00A0".repeat(l.chemin_parents.length * 3)}
                        {l.code} · {l.libelle}
                      </option>
                    ))}
                  </select>
                )}
              </Champ>
              <Champ label="Niveau">
                <span className={champRoCls}>{courante.niveau}</span>
              </Champ>
              <Champ label="Ordre d'affichage">
                <span
                  className={champRoCls}
                  title="Se règle avec Déplacer (glisser-déposer)."
                >
                  {courante.ordre}
                </span>
              </Champ>
              <Champ label="Code TOFE">
                <input
                  value={codeTofe}
                  onChange={(e) => setCodeTofe(e.target.value)}
                  disabled={lectureSeule}
                  className={champCls}
                  style={{ fontFamily: POLICE_MONO }}
                />
              </Champ>
              <Champ label="Actif">
                <select
                  value={actif ? "Oui" : "Non"}
                  onChange={(e) => setActif(e.target.value === "Oui")}
                  disabled={lectureSeule}
                  className={champCls}
                >
                  <option value="Oui">Oui</option>
                  <option value="Non">Non</option>
                </select>
              </Champ>
            </div>
          ) : null}

          <DialogFooter className="gap-2 border-t border-[#e2e8f0] bg-[#f8fafc] px-6 py-3.5 sm:justify-end">
            <button
              type="button"
              onClick={() => {
                setDialogEdition(false);
                setSelection(null);
              }}
              disabled={enregistrement}
              className="inline-flex h-8 items-center rounded-md border border-[#cbd5e1] bg-white px-3 text-[13px] font-semibold text-[#0f172a]"
            >
              Fermer
            </button>
            {estChef && courante ? (
              <>
                <BoutonCarte
                  label={courante.actif ? "Désactiver" : "Réactiver"}
                  icon={X}
                  onClick={() => void onBasculerActif()}
                  disabled={enregistrement}
                />
                <BoutonCarte
                  label={enregistrement ? "…" : "Enregistrer"}
                  icon={Check}
                  primary
                  onClick={() => void onEnregistrer()}
                  disabled={enregistrement}
                />
              </>
            ) : null}
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <Dialog open={dialogAjout} onOpenChange={setDialogAjout}>
        <DialogContent className="gap-0 overflow-hidden p-0 sm:max-w-[520px]">
          <DialogHeader className="gap-1 border-b border-[#e2e8f0] px-6 py-5 text-left">
            <DialogTitle
              className="text-[19px] font-semibold leading-snug"
              style={{ fontFamily: '"IBM Plex Serif", serif' }}
            >
              Ajouter une rubrique
            </DialogTitle>
            <DialogDescription className="text-[13.5px] leading-relaxed text-[#64748b]">
              Nouvelle entrée dans la nomenclature {nouvFamille.toLowerCase()}.
            </DialogDescription>
          </DialogHeader>

          <div
            className="grid gap-x-4 gap-y-3.5 px-6 py-[18px]"
            style={{ gridTemplateColumns: "1fr 1fr" }}
          >
            <Champ label="Nomenclature">
              <select
                value={nouvFamille}
                onChange={(e) =>
                  changerFamilleAjout(e.target.value as FamilleNomenclature)
                }
                aria-label="Nomenclature"
                className={champCls}
              >
                <option value="Recettes">Recettes</option>
                <option value="Dépenses">Dépenses</option>
              </select>
            </Champ>
            <Champ label="Code">
              <input
                value={nouvCode}
                onChange={(e) =>
                  setNouvCode(e.target.value.toUpperCase().replace(/[^A-Z0-9_]/g, ""))
                }
                maxLength={10}
                placeholder="ex. R15"
                className={champCls}
                style={{ fontFamily: '"IBM Plex Mono", ui-monospace, monospace' }}
              />
            </Champ>
            <Champ label="Libellé" wide>
              <input
                value={nouvLibelle}
                onChange={(e) => setNouvLibelle(e.target.value)}
                placeholder="Libellé de la rubrique"
                className={champCls}
              />
            </Champ>
            <Champ label="Parent" wide={!parentRacine}>
              <select
                value={nouvParent}
                onChange={(e) => setNouvParent(e.target.value)}
                aria-label="Parent"
                className={champCls}
              >
                <option value="">— Racine —</option>
                {lignesDe(nouvFamille).map((l) => (
                  <option key={l.code} value={l.code}>
                    {"\u00A0".repeat(l.chemin_parents.length * 3)}
                    {l.code} · {l.libelle}
                  </option>
                ))}
              </select>
            </Champ>
            {parentRacine && nouvFamille === "Recettes" ? (
              <Champ label="Section">
                <select
                  value={nouvSection}
                  onChange={(e) =>
                    setNouvSection(e.target.value as SectionRecette)
                  }
                  aria-label="Section"
                  className={champCls}
                >
                  {SECTIONS.map((s) => (
                    <option key={s.valeur} value={s.valeur}>
                      {s.libelle}
                    </option>
                  ))}
                </select>
              </Champ>
            ) : null}
            {parentRacine && nouvFamille === "Dépenses" ? (
              <Champ label="Nature">
                <select
                  value={nouvNature}
                  onChange={(e) =>
                    setNouvNature(e.target.value as NatureDepense)
                  }
                  aria-label="Nature"
                  className={champCls}
                >
                  {NATURES.map((n) => (
                    <option key={n.valeur} value={n.valeur}>
                      {n.libelle}
                    </option>
                  ))}
                </select>
              </Champ>
            ) : null}
            <Champ label="Code TOFE">
              <input
                value={nouvTofe}
                onChange={(e) => setNouvTofe(e.target.value)}
                placeholder="Facultatif"
                className={champCls}
                style={{ fontFamily: '"IBM Plex Mono", ui-monospace, monospace' }}
              />
            </Champ>
            <Champ label="Actif">
              <select
                value={nouvActif ? "Oui" : "Non"}
                onChange={(e) => setNouvActif(e.target.value === "Oui")}
                className={champCls}
              >
                <option value="Oui">Oui</option>
                <option value="Non">Non</option>
              </select>
            </Champ>
          </div>

          <DialogFooter className="gap-2 border-t border-[#e2e8f0] bg-[#f8fafc] px-6 py-3.5 sm:justify-end">
            <button
              type="button"
              onClick={() => setDialogAjout(false)}
              disabled={ajoutEnCours}
              className="h-[38px] rounded-md border border-[#cbd5e1] bg-white px-4 text-[13.5px] font-semibold text-[#334155]"
            >
              Annuler
            </button>
            <button
              type="button"
              onClick={() => void confirmerAjout()}
              disabled={ajoutEnCours}
              className="inline-flex h-[38px] items-center gap-2 rounded-md px-4 text-[13.5px] font-semibold text-white disabled:opacity-50"
              style={{ background: "#2a7f62" }}
            >
              {ajoutEnCours ? (
                <Loader2 size={14} className="animate-spin" />
              ) : (
                <Plus size={14} />
              )}
              Ajouter
            </button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <AlertDialog
        open={confirmation !== null}
        onOpenChange={(open) => {
          if (!open && !confirmationEnCours) setConfirmation(null);
        }}
      >
        <AlertDialogContent className="sm:max-w-[480px]">
          <AlertDialogHeader>
            <AlertDialogTitle>
              {confirmation?.type === "supprimer"
                ? `Supprimer « ${confirmation.ligne.code} » ?`
                : confirmation?.ligne.actif
                  ? `Désactiver « ${confirmation.ligne.code} » ?`
                  : `Réactiver « ${confirmation?.ligne.code ?? ""} » ?`}
            </AlertDialogTitle>
            <AlertDialogDescription className="text-sm leading-relaxed text-[#475569]">
              {confirmation?.type === "supprimer" ? (
                <>
                  Vous allez retirer définitivement « {confirmation.ligne.libelle} »
                  de la nomenclature {confirmation.ligne.famille.toLowerCase()}.
                </>
              ) : confirmation?.ligne.actif ? (
                <>
                  La rubrique « {confirmation.ligne.libelle} » passera en inactif.
                  Elle restera visible dans l’arbre.
                </>
              ) : (
                <>
                  La rubrique « {confirmation?.ligne.libelle} » redeviendra active.
                </>
              )}
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel disabled={confirmationEnCours}>Annuler</AlertDialogCancel>
            <AlertDialogAction
              variant={confirmation?.type === "supprimer" ? "destructive" : "default"}
              disabled={confirmationEnCours}
              onClick={(e) => {
                e.preventDefault();
                void confirmerActionLigne();
              }}
            >
              {confirmationEnCours
                ? "…"
                : confirmation?.type === "supprimer"
                  ? "Supprimer"
                  : confirmation?.ligne.actif
                    ? "Désactiver"
                    : "Réactiver"}
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>

      <DialogImportReferentiel
        ouvert={dialogImport}
        onFermer={() => setDialogImport(false)}
        titre="Importer · Nomenclature SROT"
        description="Importez des rubriques recettes ou dépenses depuis un fichier Excel ou CSV."
        exempleNomFichier="nomenclature-srot.xlsx"
        colonnes={[
          {
            cle: "nomenclature",
            libelle: "Recettes ou Dépenses",
            obligatoire: true,
            exemple: "Recettes",
          },
          { cle: "code", libelle: "Code rubrique", obligatoire: true, exemple: "300" },
          {
            cle: "libelle",
            libelle: "Libellé",
            obligatoire: true,
            exemple: "A. DOUANES",
          },
          {
            cle: "parent_code",
            libelle: "Code parent (optionnel)",
            exemple: "R015",
          },
          { cle: "code_tofe", libelle: "Code TOFE (recettes)", exemple: "4" },
          { cle: "actif", libelle: "oui / non (défaut oui)", exemple: "oui" },
        ]}
        onValider={async (lignes, progression) => {
          let ok = 0;
          let ko = 0;
          let premierEchec: string | null = null;
          const ordonnees = trierLignesImportParParent(lignes);
          const total = ordonnees.length;
          const existantsR = new Set(
            recettes.map((r) => r.code.toUpperCase()),
          );
          const existantsD = new Set(
            depenses.map((d) => d.code.toUpperCase()),
          );
          for (let i = 0; i < ordonnees.length; i += 1) {
            const l = ordonnees[i];
            progression(i, total);
            const code = valeurLigne(l, "code").toUpperCase();
            const libelleL = valeurLigne(l, "libelle");
            const nomenclature = valeurLigne(
              l,
              "nomenclature",
              "famille",
              "feuille",
            ).toLowerCase();
            if (!code || !libelleL) {
              ko += 1;
              if (!premierEchec) {
                premierEchec = `Ligne ${i + 1} : code ou libellé manquant.`;
              }
              continue;
            }
            const estDepense =
              nomenclature.includes("depense") ||
              nomenclature.includes("dépense") ||
              nomenclature === "d";
            const parentBrut = valeurLigne(l, "parent_code", "parent");
            const parent = parentBrut ? parentBrut.toUpperCase() : null;
            const tofe = valeurLigne(l, "code_tofe", "tofe") || null;
            const actifL =
              !["non", "0", "false", "inactif"].includes(
                valeurLigne(l, "actif", "active").toLowerCase(),
              );
            try {
              if (estDepense) {
                if (existantsD.has(code)) {
                  await enregistrerRubriqueDepense(code, {
                    libelle: libelleL,
                    code_tofe: tofe,
                    actif: actifL,
                  });
                } else {
                  // Après tri topo, le parent du fichier est déjà créé s'il y est.
                  const parentExiste =
                    parent != null && existantsD.has(parent);
                  await creerRubriqueDepense({
                    code,
                    libelle: libelleL,
                    parent_code: parentExiste ? parent : null,
                    nature: parentExiste
                      ? undefined
                      : infererNatureDepense(libelleL),
                    code_tofe: tofe,
                    actif: actifL,
                  });
                  existantsD.add(code);
                }
              } else if (existantsR.has(code)) {
                await enregistrerRubriqueRecette(code, {
                  libelle: libelleL,
                  code_tofe: tofe,
                  actif: actifL,
                });
              } else {
                const parentExiste =
                  parent != null && existantsR.has(parent);
                await creerRubriqueRecette({
                  code,
                  libelle: libelleL,
                  parent_code: parentExiste ? parent : null,
                  section: parentExiste
                    ? undefined
                    : infererSectionRecette(libelleL, code),
                  code_tofe: tofe,
                  actif: actifL,
                });
                existantsR.add(code);
              }
              ok += 1;
            } catch (e) {
              ko += 1;
              if (!premierEchec) {
                premierEchec =
                  e instanceof Error
                    ? `${code} : ${e.message}`
                    : `Échec sur ${code}.`;
              }
            }
          }
          progression(total, total);
          await recharger();
          invaliderCompletudeReferentiels(queryClient);
          if (ok > 0) toast.success(`${ok} rubrique(s) importée(s).`);
          if (ko > 0) {
            toast.error(
              premierEchec
                ? `${ko} ligne(s) en échec — ${premierEchec}`
                : `${ko} ligne(s) en échec.`,
            );
          }
          if (ok === 0 && ko === 0) toast.message("Aucune ligne à importer.");
        }}
      />
    </div>
  );
}
