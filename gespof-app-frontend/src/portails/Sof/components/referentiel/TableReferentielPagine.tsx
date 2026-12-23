import {
  Fragment,
  useEffect,
  useMemo,
  useRef,
  useState,
  type CSSProperties,
  type ReactNode,
} from "react";
import { useSearchParams } from "react-router-dom";
import { keepPreviousData, useQuery, useQueryClient } from "@tanstack/react-query";
import {
  ArrowDown,
  ArrowUp,
  ArrowUpDown,
  Ban,
  Check,
  ChevronDown,
  ChevronLeft,
  ChevronRight,
  ChevronsLeft,
  ChevronsRight,
  Download,
  Pencil,
  Plus,
  RotateCcw,
  Search,
  Trash2,
  Upload,
  X,
} from "lucide-react";
import { toast } from "sonner";
import {
  apiReferentielPetrole,
  clesReferentielPetrole,
  type ApercuImportPetrole,
  type CriteresListe,
  type LigneParRessource,
  type ListePaginee,
  type ResultatImportPetrole,
} from "@/portails/Sof/api/referentiels/referentielPetrole";
import { invaliderCompletudeReferentiels } from "@/portails/Sof/api/referentiels/queries";
import {
  DialogImportReferentiel,
  type ColonneImportReferentiel,
} from "@/portails/Sof/components/DialogImportReferentiel";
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
  Command,
  CommandEmpty,
  CommandGroup,
  CommandInput,
  CommandItem,
  CommandList,
} from "@/shared/components/ui/command";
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
import { Skeleton } from "@/shared/components/ui/skeleton";
import { ErreurApi } from "@/shared/lib/api";
import { CADRE_MENU, COULEURS_MENU, ELEMENT_SURVOLE, VARIABLES_MENU } from "@/portails/Sof/components/traitement-recettes/couleurs-menu";
import { cn } from "@/shared/lib/utils";

/* -------------------------------------------------------------------------- */
/* Configuration d'un onglet                                                  */
/* -------------------------------------------------------------------------- */

export type OptionListe = { valeur: string; libelle: string };

export type FiltreConfig = {
  /** Nom du paramètre de liste (type, statut, valide_au, liste_tva, societe). */
  cle: string;
  libelle: string;
  genre: "liste" | "date";
  options?: OptionListe[];
  /** Valeur appliquée quand l'URL n'en porte pas (ex. statut « actifs »). */
  defaut?: string;
  /** Libellé de l'entrée « sans filtre » d'une liste. */
  libelleTous?: string;
};

export type ColonneConfig<T> = {
  cle: string;
  titre: string;
  /** Clé de tri côté serveur ; absente = colonne non triable. */
  tri?: string;
  rendu: (ligne: T) => ReactNode;
  aligne?: "gauche" | "centre" | "droite";
  className?: string;
};

export type ChampConfig = {
  cle: string;
  libelle: string;
  /** « lecture » : valeur affichée, non saisie (calculée par `valeurDepuis`). */
  genre: "texte" | "nombre" | "date" | "liste" | "booleen" | "codes" | "recherche" | "lecture";
  /** Champ « lecture » : texte affiché selon les autres valeurs (ex. nature du type choisi). */
  valeurDepuis?: (valeurs: Record<string, string>) => string;
  requis?: boolean;
  mono?: boolean;
  majuscules?: boolean;
  /** Non modifiable après création (code, matricule). */
  verrouilleEnModification?: boolean;
  options?: OptionListe[];
  /** Options calculées selon les autres valeurs (ex. types filtrés par rôle). */
  optionsDepuis?: (valeurs: Record<string, string>) => OptionListe[];
  /** Masque le champ si la condition est fausse. */
  visibleSi?: (valeurs: Record<string, string>) => boolean;
  aide?: string;
  placeholder?: string;
  pleineLargeur?: boolean;
  /** Bouton sous le champ : remplace sa valeur par le résultat (ex. libellé lu dans Oracle). */
  action?: { libelle: string; executer: (valeurs: Record<string, string>) => Promise<string> };
  /** Met à jour d'autres champs quand celui-ci change (ex. NIF → matricule proposé). */
  auChangement?: (
    valeur: string,
    avant: Record<string, string>,
    enModification: boolean,
  ) => Record<string, string>;
};

/**
 * Ce qu'appelle le tableau : chaque référentiel (pétrole, douanes) fournit ses fonctions d'API
 * et ses clés TanStack. `M` associe chaque ressource (onglet) au type de ses lignes.
 */
export type ApiReferentiel<M extends Record<string, unknown>> = {
  /** Clé TanStack invalidée après une écriture. */
  racine: readonly unknown[];
  cleListe: (ressource: keyof M & string, criteres: CriteresListe) => readonly unknown[];
  lister: <R extends keyof M & string>(
    ressource: R,
    criteres: CriteresListe,
    signal?: AbortSignal,
  ) => Promise<ListePaginee<M[R]>>;
  creer: (ressource: keyof M & string, donnees: Record<string, unknown>) => Promise<unknown>;
  modifier: (ressource: keyof M & string, cle: string, donnees: Record<string, unknown>) => Promise<unknown>;
  desactiver: (ressource: keyof M & string, cle: string, valideAu?: string) => Promise<unknown>;
  reactiver: (ressource: keyof M & string, cle: string) => Promise<unknown>;
  /** Suppression d'une ligne jamais utilisée (mode de désactivation « suppression »). */
  supprimer?: (ressource: keyof M & string, cle: string) => Promise<unknown>;
  exporter: (ressource: keyof M & string, criteres: CriteresListe) => Promise<Blob>;
  apercuImport: (ressource: keyof M & string, lignes: Array<Record<string, string>>) => Promise<ApercuImportPetrole>;
  importer: (ressource: keyof M & string, lignes: Array<Record<string, string>>) => Promise<ResultatImportPetrole>;
  /** Début du nom du fichier exporté (ex. recettes-petrolieres). */
  prefixeFichier: string;
};

/** Référentiel des recettes pétrolières : API par défaut du tableau. */
const API_PETROLE: ApiReferentiel<LigneParRessource> = {
  racine: clesReferentielPetrole.racine,
  cleListe: (ressource, criteres) => clesReferentielPetrole.liste(ressource, criteres),
  lister: apiReferentielPetrole.lister,
  creer: apiReferentielPetrole.creer,
  modifier: apiReferentielPetrole.modifier,
  desactiver: apiReferentielPetrole.desactiver,
  reactiver: apiReferentielPetrole.reactiver,
  exporter: apiReferentielPetrole.exporter,
  apercuImport: apiReferentielPetrole.apercuImport,
  importer: apiReferentielPetrole.importer,
  prefixeFichier: "recettes-petrolieres",
};

export type ConfigOnglet<
  R extends keyof M & string,
  M extends Record<string, unknown> = LigneParRessource,
> = {
  ressource: R;
  /** Titre du tableau et compteur : « 31 comptes ». */
  titre: string;
  unite: { singulier: string; pluriel: string };
  /** Texte de l'état vide quand une recherche ou un filtre est actif. */
  messageVide: string;
  placeholderRecherche: string;
  colonnes: ColonneConfig<M[R]>[];
  filtres: FiltreConfig[];
  champs: ChampConfig[];
  titreFormulaire: { creation: string; modification: string };
  cle: (ligne: M[R]) => string;
  libelleLigne: (ligne: M[R]) => string;
  estActif: (ligne: M[R]) => boolean;
  /** Valeurs du formulaire (texte) depuis une ligne, ou valeurs initiales d'une création. */
  versFormulaire: (ligne: M[R] | null) => Record<string, string>;
  /** Corps envoyé à l'API (ex. listes de codes). Par défaut : les valeurs du formulaire. */
  versDonnees?: (valeurs: Record<string, string>) => Record<string, unknown>;
  /**
   * « statut » : passe inactif ; « date » : fin de validité (dernier jour inclus) ;
   * « suppression » : supprime une ligne jamais utilisée, sinon propose de la désactiver.
   */
  desactivation: "statut" | "date" | "suppression";
  /** Conséquence d'une désactivation, affichée dans la confirmation (mode « suppression »). */
  messageDesactivation?: string;
  /** Regroupement des lignes de la page affichée (bandeau ou colonne Types façon Excel). */
  regroupement?: {
    cle: (ligne: M[R]) => string;
    rendu: (ligne: M[R]) => ReactNode;
    /** Tris qui gardent les groupes contigus (sinon pas de regroupement). */
    tris: Array<string | null>;
    /** Classes CSS du bandeau (ex. type TRANSFERT). Ignoré si colonneVerticale. */
    classeBandeau?: (ligne: M[R]) => string | undefined;
    /**
     * Colonne « Types » à gauche, texte vertical, rowspan sur le groupe
     * (présentation RD Model / Excel, sans bandeau coloré).
     */
    colonneVerticale?: {
      titre: string;
      /** Classes de la cellule Types (fond neutre par défaut). */
      classeCellule?: string;
    };
    /** Ligne de total après chaque groupe (ex. « Total Douane à Crédit »). */
    ligneTotal?: (ligne: M[R]) => ReactNode | null;
  };
  /** Classes CSS additionnelles sur une ligne (ex. type TRANSFERT). */
  classeLigne?: (ligne: M[R]) => string | undefined;
  colonnesImport: ColonneImportReferentiel[];
  nomFichierImport: string;
};

/* -------------------------------------------------------------------------- */
/* État de la liste dans l'URL                                                */
/* -------------------------------------------------------------------------- */

export const TAILLES_PAGE = [10, 25, 50, 100] as const;
export const TAILLE_PAGE_DEFAUT = 25;
const DELAI_RECHERCHE_MS = 300;

/** Paramètres d'URL propres à la liste (l'onglet et les autres paramètres sont conservés). */
const PARAMETRES_LISTE = ["q", "page", "par_page", "tri", "ordre"];

/**
 * Liste paginée d'une ressource : critères lus dans l'URL (lien partageable, « Retour »),
 * recherche différée de 300 ms, requête précédente annulée au changement de critères.
 */
export function useListePaginee<M extends Record<string, unknown>, R extends keyof M & string>(
  ressource: R,
  filtres: FiltreConfig[],
  api: ApiReferentiel<M>,
) {
  const [parametres, setParametres] = useSearchParams();
  const qUrl = parametres.get("q") ?? "";
  const [recherche, setRechercheLocale] = useState(qUrl);
  const derniereRechercheEnvoyee = useRef(qUrl);

  // Retour arrière / lien ouvert : la recherche suit l'URL.
  useEffect(() => {
    if (qUrl !== derniereRechercheEnvoyee.current) {
      derniereRechercheEnvoyee.current = qUrl;
      setRechercheLocale(qUrl);
    }
  }, [qUrl]);

  useEffect(() => {
    if (recherche === derniereRechercheEnvoyee.current) return undefined;
    const minuterie = window.setTimeout(() => {
      derniereRechercheEnvoyee.current = recherche;
      setParametres(
        (p) => {
          const suivant = new URLSearchParams(p);
          if (recherche.trim() === "") suivant.delete("q");
          else suivant.set("q", recherche);
          suivant.delete("page");
          return suivant;
        },
        { replace: true },
      );
    }, DELAI_RECHERCHE_MS);
    return () => window.clearTimeout(minuterie);
  }, [recherche, setParametres]);

  const parPageUrl = Number(parametres.get("par_page"));
  const parPage = (TAILLES_PAGE as readonly number[]).includes(parPageUrl) ? parPageUrl : TAILLE_PAGE_DEFAUT;
  const page = Math.max(1, Number(parametres.get("page")) || 1);
  const tri = parametres.get("tri");
  const ordre = parametres.get("ordre") === "desc" ? "desc" : "asc";

  const valeursFiltres = useMemo(() => {
    const out: Record<string, string> = {};
    for (const f of filtres) {
      out[f.cle] = parametres.get(f.cle) ?? f.defaut ?? "";
    }
    return out;
  }, [filtres, parametres]);

  const criteres: CriteresListe = useMemo(
    () => ({
      q: qUrl.trim() || undefined,
      page,
      par_page: parPage,
      tri: tri ?? undefined,
      ordre: tri ? ordre : undefined,
      ...valeursFiltres,
    }),
    [qUrl, page, parPage, tri, ordre, valeursFiltres],
  );

  const requete = useQuery({
    queryKey: api.cleListe(ressource, criteres),
    queryFn: ({ signal }) => api.lister(ressource, criteres, signal),
    placeholderData: keepPreviousData,
  });

  /** Met à jour des paramètres (nouvelle entrée d'historique) ; `null` retire le paramètre. */
  const definir = (valeurs: Record<string, string | number | null>, retourPage1 = true) => {
    setParametres((p) => {
      const suivant = new URLSearchParams(p);
      for (const [cle, valeur] of Object.entries(valeurs)) {
        if (valeur === null || String(valeur) === "") suivant.delete(cle);
        else suivant.set(cle, String(valeur));
      }
      if (retourPage1 && !("page" in valeurs)) suivant.delete("page");
      return suivant;
    });
  };

  const filtresActifs =
    qUrl.trim() !== "" ||
    filtres.some((f) => (parametres.get(f.cle) ?? f.defaut ?? "") !== (f.defaut ?? ""));

  const effacerFiltres = () => {
    derniereRechercheEnvoyee.current = "";
    setRechercheLocale("");
    setParametres((p) => {
      const suivant = new URLSearchParams(p);
      for (const cle of ["q", "page", ...filtres.map((f) => f.cle)]) suivant.delete(cle);
      return suivant;
    });
  };

  const trier = (cleTri: string) => {
    if (tri === cleTri) {
      definir({ ordre: ordre === "asc" ? "desc" : "asc" }, false);
    } else {
      definir({ tri: cleTri, ordre: "asc" }, false);
    }
  };

  return {
    criteres,
    recherche,
    setRecherche: setRechercheLocale,
    page,
    parPage,
    tri,
    ordre,
    valeursFiltres,
    filtresActifs,
    requete,
    definir,
    trier,
    effacerFiltres,
  };
}

/** Retire de l'URL les paramètres de liste (changement d'onglet). */
export function parametresSansListe(parametres: URLSearchParams, filtres: string[]): URLSearchParams {
  const suivant = new URLSearchParams(parametres);
  for (const cle of [...PARAMETRES_LISTE, ...filtres]) suivant.delete(cle);
  return suivant;
}

/* -------------------------------------------------------------------------- */
/* Composant                                                                  */
/* -------------------------------------------------------------------------- */

const SOF_VERT = "#2a7f62";
export const MONO = '"IBM Plex Mono", ui-monospace, monospace';
const champCls =
  "h-[34px] rounded-md border border-[#cbd5e1] bg-white px-2.5 text-[13px] text-[#0f172a] outline-none focus-visible:border-[#1e6650] focus-visible:ring-2 focus-visible:ring-[rgba(30,102,80,.18)] disabled:bg-[#f8fafc] disabled:text-[#64748b]";
const etiquetteCls =
  "flex flex-col gap-1 text-[11px] font-semibold tracking-[0.06em] text-[#64748b] uppercase";
const boutonCls =
  "inline-flex h-[38px] items-center gap-2 rounded-md border border-[#cbd5e1] bg-white px-3.5 text-[13.5px] font-semibold text-[#0f172a] hover:brightness-95 disabled:opacity-50";
const boutonEnteteCls =
  "inline-flex h-[34px] shrink-0 items-center gap-2 rounded-md border border-[#cbd5e1] bg-white px-3 text-[13px] font-semibold text-[#0f172a] hover:bg-[#f8fafc] disabled:cursor-not-allowed disabled:opacity-50";
const boutonPagerCls =
  "grid size-8 place-items-center rounded-md border border-[#cbd5e1] bg-white text-[#334155] hover:bg-[#f0fdf4] disabled:opacity-40 disabled:hover:bg-white";

function aujourdhuiIso(): string {
  const d = new Date();
  const mm = String(d.getMonth() + 1).padStart(2, "0");
  const jj = String(d.getDate()).padStart(2, "0");
  return `${d.getFullYear()}-${mm}-${jj}`;
}

/** AAAA-MM-JJ → JJ/MM/AAAA (vide → « — »). */
export function dateFr(iso: string | null | undefined): string {
  if (!iso) return "—";
  const [a, m, j] = iso.slice(0, 10).split("-");
  return a && m && j ? `${j}/${m}/${a}` : iso;
}

export function BadgeStatut({ actif }: { actif: boolean }) {
  return (
    <span
      className={cn(
        "inline-block rounded px-1.5 py-0.5 text-[11px] font-semibold",
        actif ? "bg-[#dcfce7] text-[#166534]" : "bg-[#f1f5f9] text-[#64748b]",
      )}
    >
      {actif ? "Actif" : "Inactif"}
    </span>
  );
}

function erreursDeChamps(e: unknown): Record<string, string> {
  if (e instanceof ErreurApi && e.corps && typeof e.corps.erreurs === "object" && e.corps.erreurs !== null) {
    return e.corps.erreurs as Record<string, string>;
  }
  return {};
}

function telecharger(blob: Blob, nom: string) {
  const url = URL.createObjectURL(blob);
  const lien = document.createElement("a");
  lien.href = url;
  lien.download = nom;
  document.body.appendChild(lien);
  lien.click();
  lien.remove();
  URL.revokeObjectURL(url);
}

type Props<R extends keyof M & string, M extends Record<string, unknown>> = {
  config: ConfigOnglet<R, M>;
  /** API du référentiel ; par défaut celle des recettes pétrolières. */
  api?: ApiReferentiel<M>;
  /** Chef SOF : ajout, modification, désactivation, import. */
  peutModifier: boolean;
  /** Masque Exporter / Importer / Ajouter (actions remontées dans l'en-tête de page). */
  masquerActionsGlobales?: boolean;
  /** Incrémenter pour ouvrir le formulaire de création depuis l'extérieur. */
  demandeCreation?: number;
  /** Incrémenter pour ouvrir le dialogue d'import depuis l'extérieur. */
  demandeImport?: number;
  /** Incrémenter pour lancer l'export depuis l'extérieur. */
  demandeExport?: number;
  /**
   * Reçoit le nombre de lignes de la liste filtrée (`null` pendant le premier chargement), pour
   * l'afficher ailleurs (ex. dans l'onglet). Le compteur de la barre de filtres est alors masqué.
   * Fonction stable attendue (ex. un `setState`).
   */
  onTotal?: (compteur: { ressource: R; total: number | null }) => void;
};

export function TableReferentielPagine<
  R extends keyof M & string,
  M extends Record<string, unknown> = LigneParRessource,
>({
  config,
  api = API_PETROLE as unknown as ApiReferentiel<M>,
  peutModifier,
  masquerActionsGlobales = false,
  demandeCreation = 0,
  demandeImport = 0,
  demandeExport = 0,
  onTotal,
}: Props<R, M>) {
  const queryClient = useQueryClient();
  const liste = useListePaginee(config.ressource, config.filtres, api);
  const { requete } = liste;
  const donnees = requete.data;
  const lignes = donnees?.items ?? [];
  const total = donnees?.total ?? 0;
  const pages = donnees?.pages ?? 1;
  const pageAffichee = donnees?.page ?? liste.page;

  const enAttente = requete.isPending;
  useEffect(() => {
    onTotal?.({ ressource: config.ressource, total: enAttente ? null : total });
  }, [onTotal, config.ressource, enAttente, total]);

  const [formulaire, setFormulaire] = useState<{
    ligne: M[R] | null;
    valeurs: Record<string, string>;
  } | null>(null);
  const [erreurs, setErreurs] = useState<Record<string, string>>({});
  const [erreurGenerale, setErreurGenerale] = useState<string | null>(null);
  const [enregistrement, setEnregistrement] = useState(false);
  const [aDesactiver, setADesactiver] = useState<M[R] | null>(null);
  /** Mode « suppression » : ligne à supprimer, puis motif du refus (on propose alors de désactiver). */
  const [aSupprimer, setASupprimer] = useState<M[R] | null>(null);
  const [refusSuppression, setRefusSuppression] = useState<string | null>(null);
  const [dateFin, setDateFin] = useState(aujourdhuiIso());
  const [importOuvert, setImportOuvert] = useState(false);
  const [exportEnCours, setExportEnCours] = useState(false);

  const colonneVerticale = config.regroupement?.colonneVerticale;
  const nbColonnes =
    config.colonnes.length + (peutModifier ? 1 : 0) + (colonneVerticale ? 1 : 0);
  const groupesVisibles =
    config.regroupement !== undefined && config.regroupement.tris.includes(liste.tri);

  const rafraichir = async () => {
    await queryClient.invalidateQueries({ queryKey: api.racine });
    invaliderCompletudeReferentiels(queryClient);
  };

  const ouvrirFormulaire = (ligne: M[R] | null) => {
    setErreurs({});
    setErreurGenerale(null);
    setFormulaire({ ligne, valeurs: config.versFormulaire(ligne) });
  };

  const changerChamp = (champ: ChampConfig, valeur: string) => {
    setFormulaire((f) => {
      if (!f) return f;
      const enModification = f.ligne !== null;
      const lies = champ.auChangement ? champ.auChangement(valeur, f.valeurs, enModification) : {};
      return { ...f, valeurs: { ...f.valeurs, [champ.cle]: valeur, ...lies } };
    });
    setErreurs((e) => {
      if (!(champ.cle in e)) return e;
      const suite = { ...e };
      delete suite[champ.cle];
      return suite;
    });
  };

  const enregistrer = async () => {
    if (!formulaire) return;
    const manquants: Record<string, string> = {};
    for (const champ of config.champs) {
      if (champ.visibleSi && !champ.visibleSi(formulaire.valeurs)) continue;
      if (champ.requis && (formulaire.valeurs[champ.cle] ?? "").trim() === "") {
        manquants[champ.cle] = `${champ.libelle} : champ obligatoire.`;
      }
    }
    if (Object.keys(manquants).length > 0) {
      setErreurs(manquants);
      return;
    }
    const corps = config.versDonnees ? config.versDonnees(formulaire.valeurs) : formulaire.valeurs;
    setEnregistrement(true);
    setErreurGenerale(null);
    try {
      if (formulaire.ligne) {
        await api.modifier(config.ressource, config.cle(formulaire.ligne), corps);
        toast.success("Modification enregistrée.");
      } else {
        await api.creer(config.ressource, corps);
        toast.success(`${config.unite.singulier.charAt(0).toUpperCase()}${config.unite.singulier.slice(1)} ajouté(e).`);
      }
      setFormulaire(null);
      await rafraichir();
    } catch (e) {
      const parChamp = erreursDeChamps(e);
      const connus = Object.fromEntries(
        Object.entries(parChamp).filter(([cle]) => config.champs.some((c) => c.cle === cle)),
      );
      setErreurs(connus);
      if (Object.keys(connus).length === 0) {
        setErreurGenerale(e instanceof Error ? e.message : "Enregistrement impossible.");
      }
    } finally {
      setEnregistrement(false);
    }
  };

  useEffect(() => {
    if (demandeCreation > 0 && peutModifier) {
      ouvrirFormulaire(null);
    }
    // Intentionnel : ne réagir qu'au tick externe.
    // eslint-disable-next-line react-hooks/exhaustive-deps -- demandeCreation
  }, [demandeCreation]);

  useEffect(() => {
    if (demandeImport > 0 && peutModifier) {
      setImportOuvert(true);
    }
  }, [demandeImport, peutModifier]);

  useEffect(() => {
    if (demandeExport > 0) {
      void exporter();
    }
    // Intentionnel : ne réagir qu'au tick externe.
    // eslint-disable-next-line react-hooks/exhaustive-deps -- demandeExport
  }, [demandeExport]);

  const desactiver = async () => {
    if (!aDesactiver) return;
    try {
      await api.desactiver(
        config.ressource,
        config.cle(aDesactiver),
        config.desactivation === "date" ? dateFin : undefined,
      );
      toast.success(
        config.desactivation === "date"
          ? `Fin de validité enregistrée au ${dateFr(dateFin)}.`
          : "Désactivation enregistrée.",
      );
      setADesactiver(null);
      await rafraichir();
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Désactivation impossible.");
    }
  };

  /** Mode « suppression » : supprime ; un refus (409) affiche son motif et propose de désactiver. */
  const supprimer = async () => {
    if (!aSupprimer || !api.supprimer) return;
    try {
      await api.supprimer(config.ressource, config.cle(aSupprimer));
      toast.success("Suppression enregistrée.");
      setASupprimer(null);
      await rafraichir();
    } catch (e) {
      if (e instanceof ErreurApi && e.status === 409) {
        setRefusSuppression(e.message);
        return;
      }
      toast.error(e instanceof Error ? e.message : "Suppression impossible.");
    }
  };

  const desactiverApresRefus = async () => {
    if (!aSupprimer) return;
    try {
      await api.desactiver(config.ressource, config.cle(aSupprimer));
      toast.success("Désactivation enregistrée.");
      setASupprimer(null);
      await rafraichir();
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Désactivation impossible.");
    }
  };

  const reactiver = async (ligne: M[R]) => {
    try {
      await api.reactiver(config.ressource, config.cle(ligne));
      toast.success("Réactivation enregistrée.");
      await rafraichir();
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Réactivation impossible.");
    }
  };

  const exporter = async () => {
    setExportEnCours(true);
    try {
      const blob = await api.exporter(config.ressource, liste.criteres);
      telecharger(blob, `${api.prefixeFichier}-${config.ressource}.xlsx`);
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Export impossible.");
    } finally {
      setExportEnCours(false);
    }
  };

  const premier = total === 0 ? 0 : (pageAffichee - 1) * liste.parPage + 1;
  const dernier = Math.min(total, pageAffichee * liste.parPage);

  return (
    <div className="flex flex-col gap-[14px]">
      {/* Titre + filtres + tableau — une seule carte */}
      <section className="min-w-0 overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
        <div className="flex flex-wrap items-end gap-x-4 gap-y-3 border-b border-[#e2e8f0] bg-white px-4 py-3">
          {onTotal ? null : (
            <label className={cn(etiquetteCls, "shrink-0 text-center")}>
              {config.titre}
              <span
                className={cn(champCls, "inline-flex min-w-[72px] items-center justify-center text-center font-semibold tabular-nums")}
                data-testid="compteur"
              >
                {enAttente ? "…" : total}
              </span>
            </label>
          )}

          <div className="flex min-w-0 flex-1 flex-wrap items-end justify-end gap-x-3.5 gap-y-3">
            <label className={cn(etiquetteCls, "min-w-[180px] flex-1 basis-[200px]")}>
              Recherche
              <div className="relative">
                <Search className="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-[#94a3b8]" />
                <input
                  value={liste.recherche}
                  onChange={(e) => liste.setRecherche(e.target.value)}
                  placeholder={config.placeholderRecherche}
                  className={cn(champCls, "w-full pl-8 normal-case tracking-normal")}
                  aria-label="Recherche"
                />
              </div>
            </label>
            {config.filtres.map((f) => (
              <label key={f.cle} className={cn(etiquetteCls, "shrink-0")}>
                {f.libelle}
                {f.genre === "date" ? (
                  <input
                    type="date"
                    value={liste.valeursFiltres[f.cle] ?? ""}
                    onChange={(e) => liste.definir({ [f.cle]: e.target.value || null })}
                    className={cn(champCls, "w-[150px] normal-case tracking-normal")}
                    aria-label={f.libelle}
                  />
                ) : (
                  <select
                    value={liste.valeursFiltres[f.cle] ?? ""}
                    onChange={(e) =>
                      liste.definir({
                        [f.cle]: e.target.value === (f.defaut ?? "") ? null : e.target.value,
                      })
                    }
                    className={cn(champCls, "w-[160px] max-w-[160px] normal-case tracking-normal")}
                    aria-label={f.libelle}
                    title={
                      (f.options ?? []).find(
                        (o) => o.valeur === (liste.valeursFiltres[f.cle] ?? f.defaut ?? ""),
                      )?.libelle
                    }
                  >
                    {f.defaut === undefined ? (
                      <option value="">{f.libelleTous ?? "Tous"}</option>
                    ) : null}
                    {(f.options ?? []).map((o) => (
                      <option key={o.valeur} value={o.valeur}>
                        {o.libelle}
                      </option>
                    ))}
                  </select>
                )}
              </label>
            ))}
            {liste.filtresActifs ? (
              <button
                type="button"
                onClick={liste.effacerFiltres}
                className="mb-0.5 inline-flex h-[34px] shrink-0 items-center gap-1.5 rounded-md px-2.5 text-[13px] font-medium text-[#1e6650] hover:bg-[#e3f1ea]"
              >
                <X size={14} />
                Effacer les filtres
              </button>
            ) : null}
            {!masquerActionsGlobales ? (
              <div className="mb-0.5 flex flex-wrap items-center gap-2">
                <button type="button" onClick={exporter} disabled={exportEnCours || total === 0} className={boutonEnteteCls}>
                  <Download size={16} />
                  Exporter
                </button>
                {peutModifier ? (
                  <>
                    <button type="button" onClick={() => setImportOuvert(true)} className={boutonEnteteCls}>
                      <Upload size={16} />
                      Importer
                    </button>
                    <button type="button" onClick={() => ouvrirFormulaire(null)} className={boutonEnteteCls}>
                      <Plus size={16} />
                      Ajouter
                    </button>
                  </>
                ) : null}
              </div>
            ) : null}
          </div>
        </div>

        <div className={cn("overflow-x-auto transition-opacity", requete.isPlaceholderData && "opacity-60")}>
          {/* Style unifié : en-tête colonnes = vert sidebar #1e6650, bordures #cbd5e1, hover #f8fafc */}
          <table
            className="w-full min-w-[760px] border-separate text-[13px] text-[#0f172a]"
            style={{ borderSpacing: 0 }}
          >
            <thead>
              <tr className="bg-[#1e6650] text-[11px] font-semibold tracking-[0.04em] text-white uppercase">
                {colonneVerticale && groupesVisibles ? (
                  <th className="w-16 min-w-[64px] border border-[#14533f] bg-[#1e6650] px-1 py-2 text-center text-[11px] font-semibold tracking-[0.04em] text-white">
                    {colonneVerticale.titre}
                  </th>
                ) : null}
                {config.colonnes.map((c) => {
                  const triee = c.tri !== undefined && liste.tri === c.tri;
                  return (
                    <th
                      key={c.cle}
                      className={cn(
                        "border border-[#14533f] bg-[#1e6650] px-2 py-2 text-white",
                        c.aligne === "droite" ? "text-right" : c.aligne === "centre" ? "text-center" : "text-left",
                      )}
                      aria-sort={triee ? (liste.ordre === "asc" ? "ascending" : "descending") : undefined}
                    >
                      {c.tri ? (
                        <button
                          type="button"
                          onClick={() => liste.trier(c.tri as string)}
                          className="inline-flex items-center gap-1 uppercase hover:underline"
                          title="Trier"
                        >
                          {c.titre}
                          {triee ? (
                            liste.ordre === "asc" ? <ArrowUp size={12} /> : <ArrowDown size={12} />
                          ) : (
                            <ArrowUpDown size={12} className="opacity-50" />
                          )}
                        </button>
                      ) : (
                        c.titre
                      )}
                    </th>
                  );
                })}
                {peutModifier ? (
                  <th className="w-[76px] border border-[#14533f] bg-[#1e6650] px-2 py-2 text-center text-white">
                    Actions
                  </th>
                ) : null}
              </tr>
            </thead>
            <tbody>
              {requete.isPending ? (
                Array.from({ length: 6 }, (_, i) => (
                  <tr key={i} data-testid="squelette">
                    {Array.from({ length: nbColonnes }, (_, j) => (
                      <td key={j} className="border border-[#cbd5e1] px-2 py-2">
                        <Skeleton className="h-3.5 w-full bg-[#e2e8f0]" />
                      </td>
                    ))}
                  </tr>
                ))
              ) : requete.isError ? (
                <tr>
                  <td colSpan={nbColonnes} className="border border-[#cbd5e1] px-4 py-10 text-center text-[#b91c1c]">
                    <p className="m-0 mb-3">
                      {requete.error instanceof Error ? requete.error.message : "Chargement impossible."}
                    </p>
                    <button type="button" onClick={() => void requete.refetch()} className={boutonCls}>
                      <RotateCcw size={15} />
                      Réessayer
                    </button>
                  </td>
                </tr>
              ) : lignes.length === 0 ? (
                <tr>
                  <td colSpan={nbColonnes} className="border border-[#cbd5e1] px-4 py-10 text-center text-[#64748b]">
                    {liste.filtresActifs
                      ? config.messageVide
                      : `Aucun(e) ${config.unite.singulier} pour le moment.`}
                  </td>
                </tr>
              ) : (
                lignes.map((ligne, index) => {
                  const groupe = groupesVisibles ? config.regroupement?.cle(ligne) : undefined;
                  const nouveauGroupe =
                    groupesVisibles && (index === 0 || config.regroupement?.cle(lignes[index - 1]) !== groupe);
                  const finGroupe =
                    groupesVisibles &&
                    (index === lignes.length - 1 || config.regroupement?.cle(lignes[index + 1]!) !== groupe);
                  let tailleGroupe = 1;
                  if (nouveauGroupe && groupesVisibles && config.regroupement) {
                    while (
                      index + tailleGroupe < lignes.length &&
                      config.regroupement.cle(lignes[index + tailleGroupe]!) === groupe
                    ) {
                      tailleGroupe += 1;
                    }
                  }
                  const totalNoeud =
                    finGroupe && config.regroupement?.ligneTotal
                      ? config.regroupement.ligneTotal(ligne)
                      : null;
                  const rowspanType =
                    nouveauGroupe && colonneVerticale && groupesVisibles
                      ? tailleGroupe + (totalNoeud ? 1 : 0)
                      : 0;
                  const avecColonneType = Boolean(colonneVerticale && groupesVisibles);
                  /** Séparation nette entre blocs de type (sans ligne « Total … »). */
                  const separateurBloc =
                    finGroupe && avecColonneType && !totalNoeud && index < lignes.length - 1;

                  return (
                    <Fragment key={config.cle(ligne)}>
                      {nouveauGroupe && config.regroupement && !colonneVerticale ? (
                        <tr className="text-[12.5px] font-semibold text-[#1e6650]">
                          <td
                            colSpan={nbColonnes}
                            className={cn(
                              "border border-[#cbd5e1] bg-[#e3f1ea] px-3 py-1.5",
                              config.regroupement.classeBandeau?.(ligne),
                            )}
                          >
                            {config.regroupement.rendu(ligne)}
                          </td>
                        </tr>
                      ) : null}
                      <tr
                        className={cn(
                          "[&>td:not(.rd-type)]:bg-[var(--rd-fond)] hover:[&>td:not(.rd-type)]:bg-[var(--rd-hover)] [&>td:not(.rd-type)]:transition-colors",
                          separateurBloc && "[&>td]:border-b-2 [&>td]:border-b-[#94a3b8]",
                          peutModifier && "cursor-pointer",
                          !config.estActif(ligne) && "text-[#64748b]",
                          config.classeLigne?.(ligne),
                        )}
                        style={
                          {
                            ["--rd-fond" as string]: "#ffffff",
                            ["--rd-hover" as string]: "#f8fafc",
                          } as CSSProperties
                        }
                        onClick={peutModifier ? () => ouvrirFormulaire(ligne) : undefined}
                      >
                        {avecColonneType && nouveauGroupe && config.regroupement ? (
                          <td
                            rowSpan={rowspanType}
                            className={cn(
                              "rd-type border border-[#cbd5e1] bg-[#e3f1ea] px-1.5 py-2.5 text-center align-middle",
                              rowspanType <= 3 ? "min-w-[72px] w-[72px]" : "min-w-[64px] w-16",
                              colonneVerticale?.classeCellule,
                            )}
                          >
                            {(() => {
                              const libelleType = config.regroupement.rendu(ligne);
                              const libelleStr =
                                typeof libelleType === "string" ? libelleType : undefined;
                              /** Peu de lignes : coupe aux espaces pour tenir dans la hauteur. */
                              const peuDeLignes = rowspanType <= 3;
                              const texte =
                                peuDeLignes && libelleStr
                                  ? libelleStr.trim().split(/\s+/).join("\n")
                                  : libelleType;
                              return (
                                <span
                                  className={cn(
                                    "inline-block text-[14px] font-bold leading-tight tracking-[0.06em] text-[#1e6650]",
                                    peuDeLignes ? "whitespace-pre-line" : "whitespace-nowrap",
                                  )}
                                  style={{
                                    writingMode: "vertical-rl",
                                    transform: "rotate(180deg)",
                                  }}
                                  title={libelleStr}
                                >
                                  {texte}
                                </span>
                              );
                            })()}
                          </td>
                        ) : null}
                        {config.colonnes.map((c) => (
                          <td
                            key={c.cle}
                            className={cn(
                              "border border-[#cbd5e1] px-2 py-1.5 align-middle",
                              c.aligne === "droite" ? "text-right" : c.aligne === "centre" ? "text-center" : "text-left",
                              c.className,
                            )}
                          >
                            {c.rendu(ligne)}
                          </td>
                        ))}
                        {peutModifier ? (
                          <td className="border border-[#cbd5e1] px-1 py-1 text-center whitespace-nowrap">
                            <button
                              type="button"
                              onClick={(e) => {
                                e.stopPropagation();
                                ouvrirFormulaire(ligne);
                              }}
                              className="inline-grid size-7 place-items-center rounded text-[#1e6650] hover:bg-[#e3f1ea]"
                              aria-label={`Modifier ${config.libelleLigne(ligne)}`}
                              title="Modifier"
                            >
                              <Pencil size={14} />
                            </button>
                            {config.estActif(ligne) && config.desactivation === "suppression" ? (
                              <button
                                type="button"
                                onClick={(e) => {
                                  e.stopPropagation();
                                  setRefusSuppression(null);
                                  setASupprimer(ligne);
                                }}
                                className="inline-grid size-7 place-items-center rounded text-[#b91c1c] hover:bg-[#fef2f2]"
                                aria-label={`Supprimer ${config.libelleLigne(ligne)}`}
                                title="Supprimer"
                              >
                                <Trash2 size={14} />
                              </button>
                            ) : config.estActif(ligne) ? (
                              <button
                                type="button"
                                onClick={(e) => {
                                  e.stopPropagation();
                                  setDateFin(aujourdhuiIso());
                                  setADesactiver(ligne);
                                }}
                                className="inline-grid size-7 place-items-center rounded text-[#b91c1c] hover:bg-[#fef2f2]"
                                aria-label={`Désactiver ${config.libelleLigne(ligne)}`}
                                title="Désactiver"
                              >
                                <Ban size={14} />
                              </button>
                            ) : (
                              <button
                                type="button"
                                onClick={(e) => {
                                  e.stopPropagation();
                                  void reactiver(ligne);
                                }}
                                className="inline-grid size-7 place-items-center rounded text-[#1e6650] hover:bg-[#e3f1ea]"
                                aria-label={`Réactiver ${config.libelleLigne(ligne)}`}
                                title="Réactiver"
                              >
                                <RotateCcw size={14} />
                              </button>
                            )}
                          </td>
                        ) : null}
                      </tr>
                      {totalNoeud ? (
                        <tr className="text-[12.5px] font-semibold text-[#0f172a]">
                          <td
                            colSpan={config.colonnes.length + (peutModifier ? 1 : 0)}
                            className="border border-[#cbd5e1] bg-[#f1f5f9] px-3 py-1.5"
                          >
                            {totalNoeud}
                          </td>
                        </tr>
                      ) : null}
                    </Fragment>
                  );
                })
              )}
            </tbody>
          </table>
        </div>

        {/* Pagination */}
        <div
          className="flex flex-wrap items-center justify-between gap-3 border-t border-[#e2e8f0] text-[13px] text-[#475569]"
          style={{ padding: "10px 16px" }}
        >
          <label className="flex items-center gap-2 text-[12.5px] text-[#64748b]">
            Lignes par page
            <select
              value={liste.parPage}
              onChange={(e) => liste.definir({ par_page: Number(e.target.value) === TAILLE_PAGE_DEFAUT ? null : e.target.value })}
              className={cn(champCls, "h-8 w-[72px]")}
              aria-label="Lignes par page"
            >
              {TAILLES_PAGE.map((n) => (
                <option key={n} value={n}>
                  {n}
                </option>
              ))}
            </select>
          </label>
          <div className="flex items-center gap-2">
            <span className="min-w-[110px] text-center tabular-nums" data-testid="plage">
              {premier}–{dernier} sur {total}
            </span>
            <button
              type="button"
              className={boutonPagerCls}
              disabled={pageAffichee <= 1}
              onClick={() => liste.definir({ page: null })}
              aria-label="Première page"
            >
              <ChevronsLeft size={16} />
            </button>
            <button
              type="button"
              className={boutonPagerCls}
              disabled={pageAffichee <= 1}
              onClick={() => liste.definir({ page: pageAffichee - 1 > 1 ? pageAffichee - 1 : null })}
              aria-label="Page précédente"
            >
              <ChevronLeft size={16} />
            </button>
            <button
              type="button"
              className={boutonPagerCls}
              disabled={pageAffichee >= pages}
              onClick={() => liste.definir({ page: pageAffichee + 1 })}
              aria-label="Page suivante"
            >
              <ChevronRight size={16} />
            </button>
            <button
              type="button"
              className={boutonPagerCls}
              disabled={pageAffichee >= pages}
              onClick={() => liste.definir({ page: pages })}
              aria-label="Dernière page"
            >
              <ChevronsRight size={16} />
            </button>
          </div>
        </div>
      </section>

      {/* Formulaire (création / modification) */}
      <Dialog open={formulaire !== null} onOpenChange={(o) => (!o && !enregistrement ? setFormulaire(null) : undefined)}>
        <DialogContent className="gap-1.5 p-5 sm:max-w-[620px]">
          <DialogHeader className="gap-0.5 space-y-0">
            <DialogTitle>
              {formulaire?.ligne ? config.titreFormulaire.modification : config.titreFormulaire.creation}
            </DialogTitle>
            <DialogDescription className="text-[12.5px]">
              {formulaire?.ligne ? config.libelleLigne(formulaire.ligne) : "Les champs marqués * sont obligatoires."}
            </DialogDescription>
          </DialogHeader>
          <form
            className="grid grid-cols-1 gap-x-4 gap-y-2.5 sm:grid-cols-2"
            onSubmit={(e) => {
              e.preventDefault();
              void enregistrer();
            }}
          >
            {formulaire
              ? config.champs
                  .filter((champ) => !champ.visibleSi || champ.visibleSi(formulaire.valeurs))
                  .map((champ) => (
                    <ChampFormulaire
                      key={champ.cle}
                      champ={champ}
                      valeurs={formulaire.valeurs}
                      valeur={formulaire.valeurs[champ.cle] ?? ""}
                      erreur={erreurs[champ.cle]}
                      verrouille={champ.verrouilleEnModification === true && formulaire.ligne !== null}
                      onChange={(v) => changerChamp(champ, v)}
                    />
                  ))
              : null}
            {erreurGenerale ? (
              <p className="m-0 rounded-md border border-[#fecaca] bg-[#fef2f2] px-3 py-2 text-[13px] text-[#b91c1c] sm:col-span-2">
                {erreurGenerale}
              </p>
            ) : null}
            <DialogFooter className="col-span-full mt-0 gap-2 rounded-none border-t border-[#e2e8f0] bg-transparent p-0 pt-2 sm:justify-end">
              <button type="button" className={boutonCls} onClick={() => setFormulaire(null)} disabled={enregistrement}>
                Annuler
              </button>
              <button
                type="submit"
                disabled={enregistrement}
                className="inline-flex h-[38px] items-center gap-2 rounded-md px-4 text-[13.5px] font-semibold text-white hover:brightness-95 disabled:opacity-60"
                style={{ background: SOF_VERT, border: `1px solid ${SOF_VERT}` }}
              >
                {enregistrement ? "Enregistrement…" : "Enregistrer"}
              </button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      {/* Désactivation */}
      <AlertDialog open={aDesactiver !== null} onOpenChange={(o) => (!o ? setADesactiver(null) : undefined)}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Désactiver « {aDesactiver ? config.libelleLigne(aDesactiver) : ""} » ?</AlertDialogTitle>
            <AlertDialogDescription>
              {config.desactivation === "date"
                ? "La ligne n'est pas supprimée : elle reste prise en compte jusqu'au dernier jour de validité inclus, pour que les mois passés se recalculent à l'identique."
                : "La ligne n'est pas supprimée : elle passe inactive et ne sera plus proposée."}
            </AlertDialogDescription>
          </AlertDialogHeader>
          {config.desactivation === "date" ? (
            <label className={etiquetteCls}>
              Dernier jour de validité
              <input
                type="date"
                value={dateFin}
                onChange={(e) => setDateFin(e.target.value)}
                className={cn(champCls, "normal-case tracking-normal")}
              />
            </label>
          ) : null}
          <AlertDialogFooter>
            <AlertDialogCancel>Annuler</AlertDialogCancel>
            <AlertDialogAction
              onClick={(e) => {
                e.preventDefault();
                void desactiver();
              }}
              className="bg-[#b91c1c] text-white hover:bg-[#991b1b]"
            >
              Désactiver
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>

      {/* Suppression (ligne jamais utilisée) ; refus → proposition de désactiver. */}
      <AlertDialog open={aSupprimer !== null} onOpenChange={(o) => (!o ? setASupprimer(null) : undefined)}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>
              {refusSuppression ? "Désactiver" : "Supprimer"} « {aSupprimer ? config.libelleLigne(aSupprimer) : ""} » ?
            </AlertDialogTitle>
            <AlertDialogDescription>
              {refusSuppression
                ? "La suppression est refusée : cette ligne a déjà servi."
                : "La suppression n'est possible que si la ligne n'a jamais servi. Sinon, vous pourrez la désactiver."}
            </AlertDialogDescription>
          </AlertDialogHeader>
          {refusSuppression ? (
            <div className="flex flex-col gap-2 text-[13px]">
              <p className="m-0 rounded-md border border-[#fecaca] bg-[#fef2f2] px-3 py-2 text-[#b91c1c]" role="alert">
                {refusSuppression}
              </p>
              {config.messageDesactivation ? (
                <p className="m-0 text-[#475569]">{config.messageDesactivation}</p>
              ) : null}
            </div>
          ) : null}
          <AlertDialogFooter>
            <AlertDialogCancel>Annuler</AlertDialogCancel>
            <AlertDialogAction
              onClick={(e) => {
                e.preventDefault();
                void (refusSuppression ? desactiverApresRefus() : supprimer());
              }}
              className="bg-[#b91c1c] text-white hover:bg-[#991b1b]"
            >
              {refusSuppression ? "Désactiver" : "Supprimer"}
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>

      {/* Import Excel avec aperçu (boutons en carte, ou déclenché depuis l'en-tête de page). */}
      {peutModifier ? (
        <DialogImportReferentiel
          ouvert={importOuvert}
          onFermer={() => setImportOuvert(false)}
          titre={`Importer · ${config.titre}`}
          description="Fichier Excel (.xlsx) ou CSV : 1ʳᵉ ligne = en-têtes. Une cellule vide garde la valeur actuelle."
          colonnes={config.colonnesImport}
          exempleNomFichier={config.nomFichierImport}
          preparerApercu={async (lignes) => {
            const apercu = await api.apercuImport(config.ressource, lignes);
            return {
              lignes,
              resume: `${apercu.crees} à créer, ${apercu.modifies} à modifier, ${apercu.ignores} en erreur (ignorée${apercu.ignores > 1 ? "s" : ""}).`,
              apercuServeur: apercu,
            };
          }}
          onValider={async (lignes) => {
            const resultat = await api.importer(config.ressource, lignes);
            const message = `${resultat.crees} créé(s), ${resultat.modifies} modifié(s)`;
            if (resultat.ignores > 0) {
              toast.warning(`${message}, ${resultat.ignores} ligne(s) ignorée(s) : ${resultat.erreurs
                .slice(0, 3)
                .map((e) => `ligne ${e.ligne} : ${e.motif}`)
                .join(" ; ")}`);
            } else {
              toast.success(`Import terminé : ${message}.`);
            }
            await rafraichir();
          }}
        />
      ) : null}
    </div>
  );
}

function normaliserRecherche(valeur: string): string {
  return valeur
    .normalize("NFD")
    .replace(/\p{M}/gu, "")
    .toLowerCase()
    .replace(/\s+/g, " ")
    .trim();
}

/** Liste déroulante avec champ de recherche (filtre en direct). */
function SelectAvecRecherche({
  id,
  valeur,
  options,
  placeholder,
  requis,
  disabled,
  erreur,
  mono,
  onChange,
}: {
  id: string;
  valeur: string;
  options: OptionListe[];
  placeholder?: string;
  requis?: boolean;
  disabled?: boolean;
  erreur?: boolean;
  mono?: boolean;
  onChange: (v: string) => void;
}) {
  const [ouvert, setOuvert] = useState(false);
  const [recherche, setRecherche] = useState("");

  const selection = options.find((o) => o.valeur === valeur);
  const libelleVide = placeholder ?? (requis ? "Choisir…" : "—");
  const libelleAffiche = selection?.libelle ?? (valeur ? valeur : libelleVide);

  const filtrees = useMemo(() => {
    const terme = normaliserRecherche(recherche);
    if (terme === "") return options;
    return options.filter(
      (o) =>
        normaliserRecherche(o.libelle).includes(terme) ||
        normaliserRecherche(o.valeur).includes(terme),
    );
  }, [options, recherche]);

  function fermer() {
    setOuvert(false);
    setRecherche("");
  }

  return (
    <Popover
      open={ouvert}
      onOpenChange={(o) => {
        setOuvert(o);
        if (!o) setRecherche("");
      }}
    >
      <PopoverTrigger asChild>
        <button
          type="button"
          id={id}
          disabled={disabled}
          aria-expanded={ouvert}
          className={cn(
            champCls,
            "flex w-full items-center justify-between gap-2 text-left font-normal normal-case tracking-normal",
            erreur && "border-[#dc2626]",
            !selection && !valeur && "text-[#94a3b8]",
            disabled && "cursor-not-allowed opacity-60",
          )}
          style={mono ? { fontFamily: MONO } : undefined}
        >
          <span className="min-w-0 flex-1 truncate">{libelleAffiche}</span>
          <ChevronDown size={16} className="shrink-0 text-[#64748b]" />
        </button>
      </PopoverTrigger>
      <PopoverContent
        align="start"
        className={cn("flex w-[var(--radix-popover-trigger-width)] flex-col overflow-hidden p-0 ring-0", CADRE_MENU)}
        style={VARIABLES_MENU}
      >
        <Command
          shouldFilter={false}
          className="flex max-h-[280px] flex-col overflow-hidden rounded-md bg-white"
        >
          <CommandInput
            placeholder="Rechercher…"
            value={recherche}
            onValueChange={setRecherche}
            className="text-[13px]"
          />
          <CommandList
            className="min-h-0 max-h-[220px] flex-1 overflow-y-auto overscroll-contain"
            onWheel={(e) => e.stopPropagation()}
          >
            {filtrees.length === 0 && (requis || recherche.trim() !== "") ? (
              <CommandEmpty className="py-3 text-center text-[13px] text-[#64748b]">
                Aucun résultat.
              </CommandEmpty>
            ) : null}
            <CommandGroup className="overflow-visible">
              {!requis ? (
                <CommandItem
                  value="__vide__"
                  onSelect={() => {
                    onChange("");
                    fermer();
                  }}
                  className={cn("cursor-pointer rounded-[5px] text-[13px] text-[#64748b]", ELEMENT_SURVOLE)}
                >
                  <span className="min-w-0 flex-1 truncate">{libelleVide}</span>
                  {valeur === "" ? <Check size={14} className="shrink-0" style={{ color: COULEURS_MENU.texte }} /> : null}
                </CommandItem>
              ) : null}
              {filtrees.map((o) => {
                const actif = o.valeur === valeur;
                return (
                  <CommandItem
                    key={o.valeur}
                    value={`${o.valeur} ${o.libelle}`}
                    onSelect={() => {
                      onChange(o.valeur);
                      fermer();
                    }}
                    className={cn("cursor-pointer rounded-[5px] text-[13px] text-[#0f172a]", ELEMENT_SURVOLE, actif && "font-semibold")}
                    style={{
                      ...(mono ? { fontFamily: MONO } : {}),
                      // Valeur choisie : teinte et texte du portail, comme l'entrée active du menu de compte.
                      ...(actif ? { background: COULEURS_MENU.teinte, color: COULEURS_MENU.texte } : {}),
                    }}
                  >
                    <span className="min-w-0 flex-1 truncate">{o.libelle}</span>
                    {actif ? <Check size={14} className="shrink-0" style={{ color: COULEURS_MENU.texte }} /> : null}
                  </CommandItem>
                );
              })}
            </CommandGroup>
          </CommandList>
        </Command>
      </PopoverContent>
    </Popover>
  );
}

function ChampFormulaire({
  champ,
  valeurs,
  valeur,
  erreur,
  verrouille,
  onChange,
}: {
  champ: ChampConfig;
  valeurs?: Record<string, string>;
  valeur: string;
  erreur?: string;
  verrouille: boolean;
  onChange: (v: string) => void;
}) {
  const id = `champ-${champ.cle}`;
  const [actionEnCours, setActionEnCours] = useState(false);
  const executerAction = async () => {
    if (!champ.action) return;
    setActionEnCours(true);
    try {
      onChange(await champ.action.executer(valeurs ?? {}));
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Lecture impossible.");
    } finally {
      setActionEnCours(false);
    }
  };
  const style = champ.mono ? { fontFamily: MONO } : undefined;
  const classe = cn(champCls, "w-full", erreur && "border-[#dc2626]", champ.majuscules && "uppercase");
  const optionsListe = champ.optionsDepuis && valeurs ? champ.optionsDepuis(valeurs) : (champ.options ?? []);

  let saisie: ReactNode;
  switch (champ.genre) {
    case "liste":
    case "recherche":
      saisie = (
        <SelectAvecRecherche
          id={id}
          valeur={valeur}
          options={optionsListe}
          placeholder={champ.placeholder ?? (champ.genre === "recherche" ? "Rechercher…" : undefined)}
          requis={champ.requis}
          disabled={verrouille}
          erreur={Boolean(erreur)}
          mono={champ.mono}
          onChange={onChange}
        />
      );
      break;
    case "lecture":
      saisie = (
        <output
          id={id}
          className="flex h-[34px] items-center rounded-md border border-dashed border-[#cbd5e1] bg-[#f8fafc] px-2.5 text-[13px] text-[#334155]"
          style={style}
        >
          {(champ.valeurDepuis && valeurs ? champ.valeurDepuis(valeurs) : valeur) || "—"}
        </output>
      );
      break;
    case "booleen":
      saisie = (
        <label className="flex h-[34px] items-center gap-2 text-[13px] text-[#334155]">
          <input
            id={id}
            type="checkbox"
            checked={valeur === "oui"}
            onChange={(e) => onChange(e.target.checked ? "oui" : "non")}
            className="size-4 accent-[#1e6650]"
            disabled={verrouille}
          />
          {valeur === "oui" ? "Oui" : "Non"}
        </label>
      );
      break;
    default:
      saisie = (
        <input
          id={id}
          type={champ.genre === "nombre" ? "number" : champ.genre === "date" ? "date" : "text"}
          min={champ.genre === "nombre" ? 0 : undefined}
          value={valeur}
          onChange={(e) => onChange(champ.majuscules ? e.target.value.toUpperCase() : e.target.value)}
          placeholder={champ.placeholder}
          className={classe}
          style={style}
          disabled={verrouille}
          autoComplete="off"
        />
      );
  }

  const codes =
    champ.genre === "codes"
      ? valeur
          .split(/[\s,;]+/)
          .map((c) => c.trim())
          .filter(Boolean)
      : [];

  return (
    <div className={cn("flex flex-col gap-1", champ.pleineLargeur && "sm:col-span-2")}>
      <label htmlFor={id} className="text-[12px] font-semibold text-[#334155]">
        {champ.libelle}
        {champ.requis ? <span className="text-[#b91c1c]"> *</span> : null}
      </label>
      {saisie}
      {champ.action ? (
        <button
          type="button"
          onClick={() => void executerAction()}
          disabled={actionEnCours}
          className="inline-flex w-fit items-center gap-1.5 rounded text-[12px] font-medium text-[#1e6650] hover:underline disabled:opacity-60"
        >
          <Download size={13} />
          {actionEnCours ? "Lecture d'Oracle…" : champ.action.libelle}
        </button>
      ) : null}
      {codes.length > 0 ? (
        <div className="flex flex-wrap gap-1">
          {codes.map((c) => (
            <span
              key={c}
              className="rounded border border-[#bfdccf] bg-[#f0f8f4] px-1.5 py-0.5 text-[11.5px] text-[#1e6650]"
              style={{ fontFamily: MONO }}
            >
              {c}
            </span>
          ))}
        </div>
      ) : null}
      {erreur ? (
        <p className="m-0 text-[12px] text-[#b91c1c]" role="alert">
          {erreur}
        </p>
      ) : champ.aide ? (
        <p className="m-0 text-[11.5px] text-[#64748b]">{champ.aide}</p>
      ) : null}
    </div>
  );
}
