import {
  Fragment,
  useCallback,
  useEffect,
  useMemo,
  useRef,
  useState,
} from "react";
import { Link, useNavigate, useSearchParams } from "react-router-dom";
import {
  Check,
  ChevronRight,
  Circle,
  ClipboardList,
  History,
  List,
  Loader2,
  Minus,
  Play,
  RefreshCw,
  XCircle,
} from "lucide-react";
import { toast } from "sonner";
import { SofDateInput } from "@/portails/Sof/components/SofDateInput";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { usePeriode } from "@/portails/Sof/hooks/PeriodeContext";
import { useAuth } from "@/shared/hooks/use-auth";
import { formatMontant } from "@/shared/lib/format";
import { formaterDateIsoFr } from "@/shared/lib/format-date-heure";
import { cn } from "@/shared/lib/utils";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/shared/components/ui/dialog";
import {
  annulerLancement,
  avancerLancement,
  executerExtractions,
  obtenirDefinitionsExtractions,
  obtenirLancement,
  obtenirStatutsExtractions,
  type CategorieExtraction,
  type ElementLancement,
  type LancementExtraction,
  type PresetDefinition,
  type ResumeCategorie,
  type StatutPreset,
  type SurchargePreset,
} from "@/portails/Sof/api/extractions";
import {
  obtenirLignesLot,
  type ApercuLignesLot,
  type SyntheseCompteLot,
} from "@/portails/Sof/api/imports";
import {
  listerGrilleDouanes,
  obtenirCompteDouane,
  type LigneGrilleDouane,
  type RusidSynthese,
} from "@/portails/Sof/api/ig-operations-douanes";
import { listerComptesDouane } from "@/portails/Sof/api/recettes-douanieres";
import type { GroupeCompteDouane } from "@/portails/Sof/types/recettes-douanieres.interface";
import {
  COLS_VIDR,
  celluleVidr,
  type LigneIgOperationVidr,
} from "@/portails/Sof/components/imports/ig-vidr";

/** Miroir ComptesPetroleReferentiel::FEUILLES (hors BEAC). */
const COMPTES_PETROLE_EXTRACTION: Array<{
  extraction: string;
  compte: string;
  nature: string | null;
  libelle: string;
}> = [
  {
    extraction: "Transferts pétroliers (1812-201)",
    compte: "1812-201",
    nature: null,
    libelle: "Transferts pétroliers",
  },
  {
    extraction: "Recettes pétrolières par compte (14 couples)",
    compte: "1812-219",
    nature: "1",
    libelle: "IS Transferts",
  },
  {
    extraction: "Recettes pétrolières par compte (14 couples)",
    compte: "4781-11",
    nature: "4",
    libelle: "IS Régularisé",
  },
  {
    extraction: "Recettes pétrolières par compte (14 couples)",
    compte: "4781-12",
    nature: "4",
    libelle: "IS Contentieux",
  },
  {
    extraction: "Recettes pétrolières par compte (14 couples)",
    compte: "4783-1",
    nature: "23",
    libelle: "Dividendes",
  },
  {
    extraction: "Recettes pétrolières par compte (14 couples)",
    compte: "4783-2",
    nature: "23",
    libelle: "Dividendes Contentieux",
  },
  {
    extraction: "Recettes pétrolières par compte (14 couples)",
    compte: "4783-1",
    nature: "1",
    libelle: "RMP",
  },
  {
    extraction: "Recettes pétrolières par compte (14 couples)",
    compte: "4751-101",
    nature: "4",
    libelle: "RMP Gaz",
  },
  {
    extraction: "Recettes pétrolières par compte (14 couples)",
    compte: "4783-2",
    nature: "1",
    libelle: "RMP Contentieux",
  },
  {
    extraction: "Recettes pétrolières par compte (14 couples)",
    compte: "4783-1",
    nature: "6",
    libelle: "Redevance Superficiaire",
  },
  {
    extraction: "Recettes pétrolières par compte (14 couples)",
    compte: "4783-2",
    nature: "6",
    libelle: "Redevance Superficiaire Contentieux",
  },
  {
    extraction: "Recettes pétrolières par compte (14 couples)",
    compte: "4751-101",
    nature: "2",
    libelle: "Profit Oil",
  },
  {
    extraction: "Recettes pétrolières par compte (14 couples)",
    compte: "4751-101",
    nature: "3",
    libelle: "Discount et Boni",
  },
  {
    extraction: "Recettes pétrolières par compte (14 couples)",
    compte: "4751-101",
    nature: "7",
    libelle: "Discount et Boni",
  },
  {
    extraction: "Recettes pétrolières par compte (14 couples)",
    compte: "4751-227",
    nature: "27",
    libelle: "Autres recettes pétrolières",
  },
];

/** Préfixes IG recettes fiscales (RecettesImpotsFiltres). */
const COMPTES_FISCALES_DGI: Array<{
  type: string;
  compte: string;
  nature: string | null;
  libelle: string;
}> = [
  {
    type: "TRANSFERTS",
    compte: "1812%",
    nature: null,
    libelle: "Comptes de transfert (préfixe 1812)",
  },
  {
    type: "PRISES EN CHARGE",
    compte: "4781%",
    nature: null,
    libelle: "Prises en charge (préfixe 4781)",
  },
  {
    type: "PRISES EN CHARGE",
    compte: "4783%",
    nature: null,
    libelle: "Prises en charge (préfixe 4783)",
  },
  {
    type: "PRÉCOMPTE TVA",
    compte: "1812-211",
    nature: null,
    libelle: "Précompte TVA",
  },
];

/** Compte TVA IG (4781-31 · nature 81). */
const COMPTES_TVA: Array<{
  type: string;
  compte: string;
  nature: string | null;
  libelle: string;
}> = [
  {
    type: "RÈGLEMENTS TVA IG",
    compte: "4781-31",
    nature: "81",
    libelle: "Règlements TVA (nature 81)",
  },
];

type DialogComptesId = "douanes" | "petrole" | "fiscales-dgi" | "tva";

const ORDRE_TYPES_DOUANE = [
  "DOUANE A CRÉDIT",
  "DOUANE AU COMPTANT",
  "DOUANE MANUELLE",
  "RUSID",
  "COMPTE DE TRANSFERT",
] as const;

function normaliserTypeDouane(typeLibelle: string, compte: string): string {
  const t = typeLibelle.trim().toUpperCase();
  if (t.includes("CRÉDIT") || t.includes("CREDIT") || compte.startsWith("4784-1"))
    return "DOUANE A CRÉDIT";
  if (t.includes("COMPTANT") || compte.startsWith("4784-2"))
    return "DOUANE AU COMPTANT";
  if (t.includes("MANUELLE") || compte.startsWith("4784-3"))
    return "DOUANE MANUELLE";
  if (t.includes("RUSID") || compte === "4663-218") return "RUSID";
  if (t.includes("TRANSFERT") || compte.startsWith("1812"))
    return "COMPTE DE TRANSFERT";
  return typeLibelle || "AUTRE";
}

function libelleTotalTypeDouane(type: string): string {
  switch (type) {
    case "DOUANE A CRÉDIT":
      return "Total Douane à Crédit";
    case "DOUANE AU COMPTANT":
      return "Total Douane au Comptant";
    case "DOUANE MANUELLE":
      return "Total Douane Manuelle";
    case "RUSID":
      return "Total RUSID";
    case "COMPTE DE TRANSFERT":
      return "Total Compte de Transfert";
    default:
      return `Total ${type}`;
  }
}

const ACCENT = "#1e6650";
const MONO = '"IBM Plex Mono", ui-monospace, monospace';

const ONGLET_VERS_CATEGORIE: Record<string, string> = {
  "ig-operations": "recettes",
  "ig-recaps": "recettes",
  "dc-reglements": "depenses",
  "dc-rap": "depenses",
  "dc-ordonnances": "depenses",
};

function fmtPeriode(p: { debut: string | null; fin: string | null }): string {
  if (!p.debut && !p.fin) return "—";
  return `${formaterDateIsoFr(p.debut)} → ${formaterDateIsoFr(p.fin)}`;
}

function fmtDuree(s: number): string {
  const m = Math.floor(s / 60);
  const r = s % 60;
  if (m <= 0) return `${r} s`;
  return `${m} min ${r.toString().padStart(2, "0")} s`;
}

function libellePortee(p: string): string {
  switch (p) {
    case "MOIS":
      return "Mois";
    case "CUMUL":
      return "Cumul";
    case "DEPUIS_2014":
      return "Depuis 2014";
    case "UNE_FOIS":
      return "Une fois";
    default:
      return p;
  }
}

function libelleStatutLigne(s: string): string {
  switch (s) {
    case "a_jour":
      return "À jour";
    case "a_extraire":
      return "À extraire";
    case "a_deposer":
      return "À déposer";
    case "indisponible":
    case "excel":
      return "Non disponible";
    default:
      return s;
  }
}

function couleurStatut(s: string): { bg: string; color: string } {
  switch (s) {
    case "a_jour":
      return { bg: "#ecfdf5", color: "#047857" };
    case "a_extraire":
      return { bg: "#fff7ed", color: "#c2410c" };
    case "a_deposer":
      return { bg: "#eff6ff", color: "#1d4ed8" };
    case "indisponible":
    case "excel":
      return { bg: "#f1f5f9", color: "#475569" };
    default:
      return { bg: "#f1f5f9", color: "#475569" };
  }
}

function couleurSource(s: string): { bg: string; color: string; label: string } {
  if (s === "IG") return { bg: "#e0f2fe", color: "#0369a1", label: "Oracle IG" };
  if (s === "DC") return { bg: "#fef3c7", color: "#b45309", label: "Oracle DC" };
  return { bg: "#f1f5f9", color: "#475569", label: "Fichier" };
}

function SymboleStatut({ statut }: { statut: string }) {
  if (statut === "TERMINE")
    return <Check className="h-3.5 w-3.5 text-emerald-600" strokeWidth={2.5} />;
  if (statut === "EN_COURS")
    return <Loader2 className="h-3.5 w-3.5 animate-spin text-[#1e6650]" />;
  if (statut === "ERREUR")
    return <XCircle className="h-3.5 w-3.5 text-rose-600" />;
  if (statut === "IGNORE" || statut === "ANNULE")
    return <Minus className="h-3.5 w-3.5 text-slate-400" />;
  return <Circle className="h-3 w-3 text-slate-300" />;
}

function resoudreSlugCategorie(
  searchParams: URLSearchParams,
  categories: CategorieExtraction[],
): string {
  const cat = searchParams.get("categorie");
  if (cat && ["recettes", "depenses", "autres"].includes(cat.toLowerCase())) {
    return cat.toLowerCase();
  }
  const onglet = searchParams.get("onglet");
  if (onglet && ONGLET_VERS_CATEGORIE[onglet]) {
    return ONGLET_VERS_CATEGORIE[onglet];
  }
  return categories[0]?.slug ?? "recettes";
}

export default function ExtractionsPage() {
  const { hasAnyRole } = useAuth();
  const estChef = hasAnyRole(["CHEF_SOF"]);
  const { periodeSof } = usePeriode();
  const navigate = useNavigate();
  const [searchParams, setSearchParams] = useSearchParams();

  const presetUrl = searchParams.get("preset");

  const [categories, setCategories] = useState<CategorieExtraction[]>([]);
  const [presets, setPresets] = useState<PresetDefinition[]>([]);
  const [statuts, setStatuts] = useState<StatutPreset[]>([]);
  const [resume, setResume] = useState<ResumeCategorie[]>([]);
  const [dateDebut, setDateDebut] = useState("");
  const [dateSituation, setDateSituation] = useState("");
  const [exercice, setExercice] = useState<number>(new Date().getFullYear());
  const [filtreSource, setFiltreSource] = useState<
    "TOUTES" | "IG" | "DC" | "FICHIER"
  >("TOUTES");
  const [filtreStatut, setFiltreStatut] = useState<
    "TOUS" | "a_extraire" | "a_deposer" | "a_jour" | "indisponible"
  >("TOUS");
  const [selection, setSelection] = useState<Record<string, boolean>>({});
  const [presetActif, setPresetActif] = useState<string | null>(presetUrl);
  const [chargement, setChargement] = useState(true);
  const [lancement, setLancement] = useState<LancementExtraction | null>(null);
  const [loaderOuvert, setLoaderOuvert] = useState(false);
  const [dialogResultatOuvert, setDialogResultatOuvert] = useState(false);
  const [lotApercuId, setLotApercuId] = useState<number | null>(null);
  const [apercuLignes, setApercuLignes] = useState<ApercuLignesLot | null>(null);
  const [chargementApercu, setChargementApercu] = useState(false);
  const [compteDetail, setCompteDetail] = useState<SyntheseCompteLot | null>(
    null,
  );
  const [opsDetail, setOpsDetail] = useState<LigneIgOperationVidr[]>([]);
  const [opsDetailPage, setOpsDetailPage] = useState(1);
  const [opsDetailPages, setOpsDetailPages] = useState(0);
  const [opsDetailNombre, setOpsDetailNombre] = useState(0);
  const [chargementOpsDetail, setChargementOpsDetail] = useState(false);
  const [grilleDouanes, setGrilleDouanes] = useState<LigneGrilleDouane[]>([]);
  const [rusidDouanes, setRusidDouanes] = useState<RusidSynthese | null>(null);
  const [enCoursLancement, setEnCoursLancement] = useState(false);
  const [dialogComptes, setDialogComptes] = useState<DialogComptesId | null>(
    null,
  );
  const [groupesComptesDouane, setGroupesComptesDouane] = useState<
    GroupeCompteDouane[]
  >([]);
  const [chargementComptes, setChargementComptes] = useState(false);
  const [surcharges, setSurcharges] = useState<Record<string, SurchargePreset>>(
    {},
  );
  const datesTouchees = useRef<Set<string>>(new Set());
  const dateSituationInit = useRef(false);
  const dateDebutTouchee = useRef(false);
  const dateDebutRef = useRef("");
  const dateSituationServeur = useRef<string>("");
  const avancerLock = useRef(false);
  const statutLancementPrec = useRef<string | null>(null);

  useEffect(() => {
    dateDebutRef.current = dateDebut;
  }, [dateDebut]);

  const periodeId = periodeSof?.id ?? null;

  const mapStatuts = useMemo(() => {
    const m = new Map<string, StatutPreset>();
    for (const s of statuts) m.set(s.code, s);
    return m;
  }, [statuts]);

  const slugCategorie = resoudreSlugCategorie(searchParams, categories);
  const categorieActive =
    categories.find((c) => c.slug === slugCategorie) ?? categories[0] ?? null;

  function appliquerPeriodesCalculees(
    lignes: StatutPreset[],
    forcer = false,
    plage?: { debut?: string; fin?: string },
  ) {
    setSurcharges((prev) => {
      const next = { ...prev };
      for (const p of lignes) {
        if (!forcer && datesTouchees.current.has(p.code)) continue;
        next[p.code] = {
          date_debut: plage?.debut || p.periode_calculee.debut || "",
          date_fin: plage?.fin || p.periode_calculee.fin || "",
        };
      }
      return next;
    });
  }

  const charger = useCallback(
    async (opts?: {
      dateSituation?: string;
      garderDate?: boolean;
      forcerDates?: boolean;
    }) => {
      setChargement(true);
      try {
        const [defs, st] = await Promise.all([
          obtenirDefinitionsExtractions(),
          obtenirStatutsExtractions(
            periodeId,
            opts?.dateSituation ?? undefined,
          ),
        ]);
        setCategories(defs.categories ?? []);
        setPresets(defs.presets);
        setStatuts(st.presets);
        setResume(st.resume ?? []);
        setExercice(st.exercice);
        const debutExercice = `${st.exercice}-01-01`;
        const finActive = opts?.dateSituation ?? st.date_situation;
        if (!opts?.garderDate || !dateSituationInit.current) {
          dateSituationServeur.current = st.date_situation;
          setDateSituation(st.date_situation);
          if (!dateDebutTouchee.current) {
            setDateDebut(debutExercice);
            dateDebutRef.current = debutExercice;
          }
          dateSituationInit.current = true;
        }
        const forcer =
          Boolean(opts?.dateSituation) || opts?.forcerDates === true;
        if (dateDebutTouchee.current && dateDebutRef.current) {
          for (const p of st.presets) datesTouchees.current.add(p.code);
          appliquerPeriodesCalculees(st.presets, true, {
            debut: dateDebutRef.current,
            fin: finActive,
          });
        } else {
          appliquerPeriodesCalculees(st.presets, forcer);
        }
        if (st.lancement_en_cours_id) {
          const lanc = await obtenirLancement(st.lancement_en_cours_id);
          setLancement(lanc);
          setLoaderOuvert(true);
        }
      } catch (e) {
        toast.error(e instanceof Error ? e.message : "Chargement impossible.");
      } finally {
        setChargement(false);
      }
    },
    [periodeId],
  );

  useEffect(() => {
    dateSituationInit.current = false;
    dateDebutTouchee.current = false;
    datesTouchees.current.clear();
    void charger();
  }, [charger]);

  useEffect(() => {
    if (presetUrl) setPresetActif(presetUrl);
  }, [presetUrl]);

  // Migrer ?onglet= vers ?categorie=
  useEffect(() => {
    const onglet = searchParams.get("onglet");
    if (!onglet || !ONGLET_VERS_CATEGORIE[onglet]) return;
    const next = new URLSearchParams(searchParams);
    next.delete("onglet");
    next.set("categorie", ONGLET_VERS_CATEGORIE[onglet]);
    setSearchParams(next, { replace: true });
  }, [searchParams, setSearchParams]);

  useEffect(() => {
    if (!dateSituationInit.current || !dateSituation) return;
    if (dateSituation === dateSituationServeur.current) return;
    const t = window.setTimeout(() => {
      if (!dateDebutTouchee.current) {
        datesTouchees.current.clear();
      }
      dateSituationServeur.current = dateSituation;
      void charger({
        dateSituation,
        garderDate: true,
        forcerDates: true,
      });
    }, 400);
    return () => window.clearTimeout(t);
  }, [dateSituation, charger]);

  function appliquerDateDebutGlobale(iso: string) {
    dateDebutTouchee.current = true;
    dateDebutRef.current = iso;
    setDateDebut(iso);
    setSurcharges((prev) => {
      const next = { ...prev };
      const codes = new Set([
        ...Object.keys(prev),
        ...presets.map((p) => p.code),
      ]);
      for (const code of codes) {
        datesTouchees.current.add(code);
        next[code] = {
          date_debut: iso,
          date_fin: prev[code]?.date_fin || dateSituation || "",
        };
      }
      return next;
    });
  }

  function appliquerDateFinGlobale(iso: string) {
    setDateSituation(iso);
    setSurcharges((prev) => {
      const next = { ...prev };
      const codes = new Set([
        ...Object.keys(prev),
        ...presets.map((p) => p.code),
      ]);
      for (const code of codes) {
        datesTouchees.current.add(code);
        next[code] = {
          date_debut: prev[code]?.date_debut || dateDebut || "",
          date_fin: iso,
        };
      }
      return next;
    });
  }

  const pastillesPeriodes = useMemo(() => {
    if (!dateSituation) {
      return { mois: "—", cumul: "—" };
    }
    const sit = new Date(`${dateSituation}T12:00:00`);
    const moisDebut = new Date(sit.getFullYear(), sit.getMonth(), 1);
    const fmt = (d: Date) =>
      `${String(d.getDate()).padStart(2, "0")}/${String(d.getMonth() + 1).padStart(2, "0")}/${d.getFullYear()}`;
    return {
      mois: `${fmt(moisDebut)} → ${fmt(sit)}`,
      cumul: `01/01/${sit.getFullYear()} → ${fmt(sit)}`,
    };
  }, [dateSituation]);

  const presetsFiltres = useMemo(() => {
    return presets.filter((p) => {
      if (filtreSource !== "TOUTES" && p.source !== filtreSource) return false;
      const st = mapStatuts.get(p.code)?.statut ?? "a_extraire";
      if (filtreStatut === "TOUS") return true;
      if (filtreStatut === "indisponible") {
        return st === "indisponible" || st === "excel";
      }
      return st === filtreStatut;
    });
  }, [presets, filtreSource, filtreStatut, mapStatuts]);

  const presetsCategorie = useMemo(() => {
    if (!categorieActive) return [];
    return presetsFiltres.filter((p) => p.categorie === categorieActive.id);
  }, [presetsFiltres, categorieActive]);

  const groupesCategorie = useMemo(() => {
    if (!categorieActive) return [];
    return [...categorieActive.groupes].sort((a, b) => a.ordre - b.ordre);
  }, [categorieActive]);

  function changerCategorie(slug: string) {
    const next = new URLSearchParams(searchParams);
    next.set("categorie", slug);
    next.delete("onglet");
    if (presetActif) {
      const encore = presets.find(
        (p) =>
          p.code === presetActif &&
          categories.find((c) => c.id === p.categorie)?.slug === slug,
      );
      if (!encore) next.delete("preset");
    }
    setSearchParams(next, { replace: true });
  }

  function selectionnerPreset(code: string) {
    setPresetActif(code);
    const next = new URLSearchParams(searchParams);
    next.set("categorie", slugCategorie);
    next.set("preset", code);
    setSearchParams(next, { replace: true });
  }

  function fermerPreset() {
    setPresetActif(null);
    const next = new URLSearchParams(searchParams);
    next.delete("preset");
    setSearchParams(next, { replace: true });
  }

  const codesSelectionnes = useMemo(
    () =>
      Object.keys(selection).filter(
        (c) =>
          selection[c] &&
          presetsCategorie.some((p) => p.code === c),
      ),
    [selection, presetsCategorie],
  );

  function periodeEffective(code: string): {
    debut: string | null;
    fin: string | null;
  } {
    const s = surcharges[code];
    if (s?.date_debut || s?.date_fin) {
      return { debut: s.date_debut || null, fin: s.date_fin || null };
    }
    return (
      mapStatuts.get(code)?.periode_calculee ?? { debut: null, fin: null }
    );
  }

  function majDatesPreset(
    code: string,
    champ: "date_debut" | "date_fin",
    valeur: string,
  ) {
    datesTouchees.current.add(code);
    setSurcharges((prev) => ({
      ...prev,
      [code]: { ...prev[code], [champ]: valeur },
    }));
  }

  async function lancer(codes: string[], categorie?: string): Promise<boolean> {
    if (!periodeId) {
      toast.error("Sélectionnez une période SROT dans la barre du haut.");
      return false;
    }
    if ((!codes || codes.length === 0) && !categorie) {
      toast.error("Aucune extraction à lancer.");
      return false;
    }
    const aLancer =
      codes.length > 0
        ? codes
        : presets
            .filter(
              (p) =>
                p.categorie === categorieActive?.id &&
                p.disponible &&
                !p.depot_excel_uniquement &&
                p.source !== "FICHIER",
            )
            .map((p) => p.code);
    const sansDates = aLancer.filter((c) => {
      const p = periodeEffective(c);
      return !p.debut || !p.fin;
    });
    if (sansDates.length > 0) {
      toast.error(
        `Dates début/fin manquantes pour : ${sansDates.slice(0, 3).join(", ")}${sansDates.length > 3 ? "…" : ""}`,
      );
      return false;
    }
    const payloadSurcharges: Record<string, SurchargePreset> = {};
    for (const c of aLancer) {
      const p = periodeEffective(c);
      payloadSurcharges[c] = {
        date_debut: p.debut ?? undefined,
        date_fin: p.fin ?? undefined,
      };
    }
    setEnCoursLancement(true);
    try {
      const lanc = await executerExtractions({
        periodeId,
        codes: aLancer,
        categorie: categorie || undefined,
        date_situation: dateSituation || undefined,
        surcharges: payloadSurcharges,
      });
      statutLancementPrec.current = lanc.statut;
      setDialogResultatOuvert(false);
      setLancement(lanc);
      setLoaderOuvert(true);
      return true;
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Lancement impossible.");
      return false;
    } finally {
      setEnCoursLancement(false);
    }
  }

  useEffect(() => {
    if (!lancement || lancement.statut !== "EN_COURS") return;
    let stop = false;

    async function tick() {
      if (stop || avancerLock.current || !lancement) return;
      avancerLock.current = true;
      try {
        const next = await avancerLancement(lancement.id);
        if (!stop) setLancement(next);
        if (next.statut !== "EN_COURS") {
          void charger();
        }
      } catch (e) {
        if (!stop) {
          toast.error(
            e instanceof Error ? e.message : "Avancement interrompu.",
          );
        }
      } finally {
        avancerLock.current = false;
      }
    }

    void tick();
    const id = window.setInterval(() => {
      void tick();
    }, 1200);
    return () => {
      stop = true;
      window.clearInterval(id);
    };
  }, [lancement?.id, lancement?.statut, charger]);

  // Ouvre automatiquement le dialog résultat à la fin de l'extraction.
  useEffect(() => {
    if (!lancement) {
      statutLancementPrec.current = null;
      return;
    }
    const prec = statutLancementPrec.current;
    const actuel = lancement.statut;
    if (
      prec === "EN_COURS" &&
      actuel !== "EN_COURS" &&
      (actuel === "TERMINE" || actuel === "ANNULE")
    ) {
      setDialogResultatOuvert(true);
    }
    statutLancementPrec.current = actuel;
  }, [lancement?.id, lancement?.statut]);

  async function onAnnuler() {
    if (!lancement) return;
    try {
      const next = await annulerLancement(lancement.id);
      setLancement(next);
      void charger();
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Annulation impossible.");
    }
  }

  const presetSelectionne = presets.find((p) => p.code === presetActif) ?? null;

  const elementsTop = useMemo(() => {
    if (!lancement) return [];
    return lancement.elements.filter((e) => e.parent_id == null);
  }, [lancement]);

  const extractionActive = Boolean(
    lancement && (loaderOuvert || lancement.statut === "EN_COURS"),
  );
  const nbTermines = elementsTop.filter((e) =>
    ["TERMINE", "ERREUR", "IGNORE", "ANNULE"].includes(e.statut),
  ).length;
  const nbOk = elementsTop.filter((e) => e.statut === "TERMINE").length;
  const nbErreur = elementsTop.filter((e) => e.statut === "ERREUR").length;
  const nbIgnore = elementsTop.filter((e) =>
    ["IGNORE", "ANNULE"].includes(e.statut),
  ).length;

  const elementsDonnees = useMemo(
    () =>
      elementsTop.filter(
        (e) =>
          e.code_preset != null ||
          e.lot != null ||
          e.statut === "ERREUR" ||
          e.statut === "IGNORE",
      ),
    [elementsTop],
  );

  const totauxResultat = useMemo(() => {
    let lignes = 0;
    let montant = 0;
    let lots = 0;
    for (const el of elementsDonnees) {
      if (el.lot) {
        ++lots;
        // Multi-comptes (douanes) : lignes_traitees = total SQL agrégé
        lignes +=
          el.lignes_traitees != null && el.lignes_traitees > el.lot.nb_lignes
            ? el.lignes_traitees
            : el.lot.nb_lignes;
        montant += Number(el.lot.montant_total || 0);
      } else if (el.lignes_traitees != null && el.statut === "TERMINE") {
        lignes += el.lignes_traitees;
      }
    }
    return { lignes, montant, lots };
  }, [elementsDonnees]);

  const lotsRecuperes = useMemo(() => {
    return elementsDonnees
      .filter((e) => e.lot != null && e.statut === "TERMINE")
      .map((e) => ({
        elementId: e.id,
        titre: e.titre,
        code: e.code_preset,
        lot: e.lot!,
        nbLignes:
          e.lignes_traitees != null && e.lignes_traitees > 0
            ? e.lignes_traitees
            : e.lot!.nb_lignes,
      }));
  }, [elementsDonnees]);

  const estResultatDouanes = useMemo(
    () =>
      lotsRecuperes.some(
        (l) =>
          l.code === "ig-douanes" ||
          l.code === "ig-rusid" ||
          (l.lot.source ?? "").includes("ig-douanes"),
      ),
    [lotsRecuperes],
  );

  // Recharge le lancement à l'ouverture du dialog pour avoir les lots à jour.
  useEffect(() => {
    if (!dialogResultatOuvert || !lancement?.id) return;
    let stop = false;
    void obtenirLancement(lancement.id)
      .then((lanc) => {
        if (!stop) setLancement(lanc);
      })
      .catch(() => {
        /* ignore : on garde le snapshot local */
      });
    return () => {
      stop = true;
    };
  }, [dialogResultatOuvert, lancement?.id]);

  // Sélectionne le premier lot (hors mode douanes unifié).
  useEffect(() => {
    if (!dialogResultatOuvert) {
      setLotApercuId(null);
      setApercuLignes(null);
      setGrilleDouanes([]);
      setRusidDouanes(null);
      setCompteDetail(null);
      setOpsDetail([]);
      return;
    }
    if (estResultatDouanes) {
      setLotApercuId(null);
      return;
    }
    if (lotsRecuperes.length === 0) {
      setLotApercuId(null);
      return;
    }
    setLotApercuId((prev) => {
      if (prev != null && lotsRecuperes.some((l) => l.lot.id === prev)) {
        return prev;
      }
      return lotsRecuperes[0].lot.id;
    });
  }, [dialogResultatOuvert, lotsRecuperes, estResultatDouanes]);

  // Douanes : une seule grille unifiée (34 comptes + RUSID).
  useEffect(() => {
    if (!dialogResultatOuvert || !estResultatDouanes || !lancement) {
      return;
    }
    let stop = false;
    setChargementApercu(true);
    setCompteDetail(null);
    setOpsDetail([]);
    void listerGrilleDouanes(lancement.periode_id)
      .then((res) => {
        if (stop) return;
        setGrilleDouanes(res.lignes ?? []);
        setRusidDouanes(res.rusid);
      })
      .catch((e) => {
        if (!stop) {
          setGrilleDouanes([]);
          setRusidDouanes(null);
          toast.error(
            e instanceof Error
              ? e.message
              : "Impossible de charger la grille douanes.",
          );
        }
      })
      .finally(() => {
        if (!stop) setChargementApercu(false);
      });
    return () => {
      stop = true;
    };
  }, [dialogResultatOuvert, estResultatDouanes, lancement?.periode_id]);

  // Autres extractions : aperçu lignes du lot sélectionné.
  useEffect(() => {
    if (!dialogResultatOuvert || estResultatDouanes || lotApercuId == null) {
      if (!estResultatDouanes) setApercuLignes(null);
      return;
    }
    let stop = false;
    setChargementApercu(true);
    setCompteDetail(null);
    setOpsDetail([]);
    void obtenirLignesLot(lotApercuId, 200)
      .then((data) => {
        if (!stop) setApercuLignes(data);
      })
      .catch((e) => {
        if (!stop) {
          setApercuLignes(null);
          toast.error(
            e instanceof Error
              ? e.message
              : "Impossible de charger les lignes du lot.",
          );
        }
      })
      .finally(() => {
        if (!stop) setChargementApercu(false);
      });
    return () => {
      stop = true;
    };
  }, [dialogResultatOuvert, estResultatDouanes, lotApercuId]);

  async function chargerOpsDetailCompte(
    s: SyntheseCompteLot,
    pageCible = 1,
  ) {
    if (!lancement) return;
    setChargementOpsDetail(true);
    try {
      if (s.compte === "4663-218") {
        setOpsDetail([]);
        setOpsDetailPage(1);
        setOpsDetailPages(0);
        setOpsDetailNombre(0);
        return;
      }
      const res = await obtenirCompteDouane({
        compte: s.compte,
        periode_id: lancement.periode_id,
        page: pageCible,
        page_size: 100,
      });
      setOpsDetail((res.lignes ?? []) as LigneIgOperationVidr[]);
      setOpsDetailPage(res.page || pageCible);
      setOpsDetailPages(res.pages ?? 0);
      setOpsDetailNombre(res.nombre ?? 0);
    } catch (e) {
      toast.error(
        e instanceof Error
          ? e.message
          : "Impossible de charger le détail du compte.",
      );
    } finally {
      setChargementOpsDetail(false);
    }
  }

  async function ouvrirDetailCompte(s: SyntheseCompteLot) {
    if (!lancement) return;
    setCompteDetail(s);
    setOpsDetail([]);
    setOpsDetailPage(1);
    setOpsDetailPages(0);
    setOpsDetailNombre(0);
    await chargerOpsDetailCompte(s, 1);
  }

  async function ouvrirDialogComptes(groupeId: DialogComptesId) {
    setDialogComptes(groupeId);
    if (groupeId !== "douanes") return;
    setChargementComptes(true);
    try {
      const res = await listerComptesDouane();
      setGroupesComptesDouane(res.comptes ?? []);
    } catch (e) {
      toast.error(
        e instanceof Error ? e.message : "Impossible de charger les comptes douane.",
      );
      setGroupesComptesDouane([]);
    } finally {
      setChargementComptes(false);
    }
  }

  const groupesPetroleDialog = useMemo(() => {
    const map = new Map<
      string,
      Array<{ compte: string; nature: string | null; libelle: string }>
    >();
    for (const c of COMPTES_PETROLE_EXTRACTION) {
      const list = map.get(c.extraction) ?? [];
      list.push({
        compte: c.compte,
        nature: c.nature,
        libelle: c.libelle,
      });
      map.set(c.extraction, list);
    }
    return [...map.entries()].map(([extraction, comptes]) => ({
      type: extraction,
      comptes,
    }));
  }, []);

  const groupesFiscalesDialog = useMemo(() => {
    const map = new Map<
      string,
      Array<{ compte: string; nature: string | null; libelle: string }>
    >();
    for (const c of COMPTES_FISCALES_DGI) {
      const list = map.get(c.type) ?? [];
      list.push({
        compte: c.compte,
        nature: c.nature,
        libelle: c.libelle,
      });
      map.set(c.type, list);
    }
    return [...map.entries()].map(([type, comptes]) => ({ type, comptes }));
  }, []);

  const groupesTvaDialog = useMemo(() => {
    const map = new Map<
      string,
      Array<{ compte: string; nature: string | null; libelle: string }>
    >();
    for (const c of COMPTES_TVA) {
      const list = map.get(c.type) ?? [];
      list.push({
        compte: c.compte,
        nature: c.nature,
        libelle: c.libelle,
      });
      map.set(c.type, list);
    }
    return [...map.entries()].map(([type, comptes]) => ({ type, comptes }));
  }, []);

  function titresDialogComptes(id: DialogComptesId): {
    titre: string;
    description: string;
  } {
    switch (id) {
      case "douanes":
        return {
          titre: "Comptes douane",
          description:
            "Référentiel des comptes inclus dans les extractions Douanes.",
        };
      case "petrole":
        return {
          titre: "Comptes pétrole",
          description:
            "Comptes des extractions Transferts (1812-201) et Recettes par compte (14 couples).",
        };
      case "fiscales-dgi":
        return {
          titre: "Comptes fiscales (DGI)",
          description:
            "Préfixes IG des recettes fiscales (1812, 4781, 4783) et précompte TVA.",
        };
      case "tva":
        return {
          titre: "Comptes TVA",
          description: "Compte IG des règlements TVA (4781-31 · nature 81).",
        };
    }
  }

  function aBoutonComptes(groupeId: string): groupeId is DialogComptesId {
    return (
      groupeId === "douanes" ||
      groupeId === "petrole" ||
      groupeId === "fiscales-dgi" ||
      groupeId === "tva"
    );
  }

  const syntheseDouanes = useMemo((): SyntheseCompteLot[] => {
    if (!estResultatDouanes) return [];
    const rows: SyntheseCompteLot[] = grilleDouanes.map((g) => ({
      compte: g.compte,
      libelle: g.libelle,
      type: normaliserTypeDouane(g.type_libelle || g.type, g.compte),
      nb_lignes: g.nb_lignes,
      montant_domf: g.montant,
      lot_id: g.lot?.id ?? 0,
    }));
    if (rusidDouanes) {
      rows.push({
        compte: rusidDouanes.compte,
        libelle: rusidDouanes.libelle || "RUSID",
        type: "RUSID",
        nb_lignes: 0,
        montant_domf: rusidDouanes.montant,
        lot_id: 0,
      });
    }
    return rows;
  }, [estResultatDouanes, grilleDouanes, rusidDouanes]);

  const groupesDouanes = useMemo(() => {
    const map = new Map<string, SyntheseCompteLot[]>();
    for (const s of syntheseDouanes) {
      const list = map.get(s.type) ?? [];
      list.push(s);
      map.set(s.type, list);
    }
    const ordered: Array<{ type: string; comptes: SyntheseCompteLot[] }> = [];
    for (const t of ORDRE_TYPES_DOUANE) {
      const comptes = map.get(t);
      if (comptes?.length) ordered.push({ type: t, comptes });
      map.delete(t);
    }
    for (const [type, comptes] of map) {
      ordered.push({ type, comptes });
    }
    return ordered;
  }, [syntheseDouanes]);

  const vueTotauxComptes = estResultatDouanes && syntheseDouanes.length > 0;
  const totalDomfSynthese = useMemo(() => {
    let t = 0;
    for (const s of syntheseDouanes) t += Number(s.montant_domf || 0);
    return t;
  }, [syntheseDouanes]);
  const totalLignesDouanes = useMemo(
    () => syntheseDouanes.reduce((n, s) => n + s.nb_lignes, 0),
    [syntheseDouanes],
  );

  function resumePour(catId: string): ResumeCategorie {
    return (
      resume.find((r) => r.categorie === catId) ?? {
        categorie: catId,
        total: 0,
        a_jour: 0,
        a_faire: 0,
        indisponible: 0,
      }
    );
  }

  function estOracleExtractable(p: PresetDefinition): boolean {
    if (p.oracle_disponible !== undefined) {
      return p.disponible && p.oracle_disponible;
    }
    return (
      p.source !== "FICHIER" && p.disponible && !p.depot_excel_uniquement
    );
  }

  function peutDeposerExcel(p: PresetDefinition): boolean {
    return p.disponible && (p.page_depot != null || p.depot_excel_uniquement);
  }

  return (
    <div className="flex flex-col gap-5">
      <SofPageHeader
        title="Extractions et dépôts"
        description={
          extractionActive
            ? "Suivi de l’extraction en cours. Les catégories sont masquées jusqu’à la fermeture du panneau."
            : "Toutes les données du mois au même endroit, rangées par métier. Extractions Oracle et fichiers des autres services."
        }
        actions={
          estChef && !extractionActive ? (
            <div className="flex flex-wrap items-center gap-2">
              <button
                type="button"
                disabled={enCoursLancement || lancement?.statut === "EN_COURS"}
                onClick={() => void lancer(codesSelectionnes)}
                className="inline-flex h-10 items-center gap-2 rounded-[10px] px-4 text-[13.5px] font-semibold text-white disabled:opacity-50"
                style={{
                  background: `linear-gradient(180deg, ${ACCENT} 0%, #0f172a 100%)`,
                }}
              >
                {enCoursLancement ? (
                  <Loader2 className="h-4 w-4 animate-spin" />
                ) : (
                  <Play className="h-4 w-4" />
                )}
                Extraire la sélection ({codesSelectionnes.length})
              </button>
              <button
                type="button"
                disabled={enCoursLancement || lancement?.statut === "EN_COURS"}
                onClick={() =>
                  void lancer([], categorieActive?.id)
                }
                className="inline-flex h-10 items-center gap-2 rounded-[10px] border border-[#e2e8f0] bg-white px-4 text-[13.5px] font-semibold text-[#0f172a] disabled:opacity-50"
              >
                Extraire toute la catégorie
              </button>
            </div>
          ) : null
        }
      />

      <div
        className="rounded-[12px] border border-[#e2e8f0] bg-white p-4"
        style={{ boxShadow: "0 1px 2px rgba(15,23,42,.04)" }}
      >
        <div className="flex flex-wrap items-end gap-4">
          <label className="flex flex-col gap-1 text-[12px] font-medium text-[#64748b]">
            Exercice
            <input
              readOnly
              value={exercice}
              className="h-[42px] w-[100px] rounded-[10px] border border-[#e2e8f0] bg-[#f8fafc] px-3 text-[14px] text-[#0f172a]"
            />
          </label>
          <label className="flex flex-col gap-1 text-[12px] font-medium text-[#64748b]">
            Date début
            <SofDateInput
              value={dateDebut}
              onChange={appliquerDateDebutGlobale}
              aria-label="Date début"
            />
          </label>
          <label className="flex flex-col gap-1 text-[12px] font-medium text-[#64748b]">
            Date fin
            <SofDateInput
              value={dateSituation}
              onChange={appliquerDateFinGlobale}
              aria-label="Date fin"
            />
          </label>
          <div className="flex flex-col gap-1 text-[12px] font-medium text-[#64748b]">
            Périodes calculées
            <div className="flex flex-wrap gap-2">
              <span className="inline-flex h-[42px] items-center rounded-[10px] border border-[#d8eee4] bg-[#f4faf7] px-3 text-[12.5px] font-medium text-[#1e6650]">
                Mois : {pastillesPeriodes.mois}
              </span>
              <span className="inline-flex h-[42px] items-center rounded-[10px] border border-[#d8eee4] bg-[#f4faf7] px-3 text-[12.5px] font-medium text-[#1e6650]">
                Cumul : {pastillesPeriodes.cumul}
              </span>
            </div>
          </div>
          <label className="flex flex-col gap-1 text-[12px] font-medium text-[#64748b]">
            Source
            <select
              value={filtreSource}
              onChange={(e) =>
                setFiltreSource(e.target.value as typeof filtreSource)
              }
              className="h-[42px] rounded-[10px] border border-[#e2e8f0] px-3 text-[14px]"
            >
              <option value="TOUTES">Toutes</option>
              <option value="IG">Oracle IG</option>
              <option value="DC">Oracle DC</option>
              <option value="FICHIER">Fichier</option>
            </select>
          </label>
          <label className="flex flex-col gap-1 text-[12px] font-medium text-[#64748b]">
            Statut
            <select
              value={filtreStatut}
              onChange={(e) =>
                setFiltreStatut(e.target.value as typeof filtreStatut)
              }
              className="h-[42px] rounded-[10px] border border-[#e2e8f0] px-3 text-[14px]"
            >
              <option value="TOUS">Tous</option>
              <option value="a_extraire">À extraire</option>
              <option value="a_deposer">À déposer</option>
              <option value="a_jour">À jour</option>
              <option value="indisponible">Non disponible</option>
            </select>
          </label>
          <button
            type="button"
            onClick={() => void charger()}
            className="ml-auto inline-flex h-[42px] items-center gap-2 rounded-[10px] border border-[#e2e8f0] px-3 text-[13px] font-medium text-[#475569]"
          >
            <RefreshCw className="h-3.5 w-3.5" />
            Actualiser
          </button>
        </div>
      </div>

      {extractionActive && lancement ? (
        <div className="overflow-hidden rounded-[14px] border border-[#b7dccb] bg-white shadow-[0_1px_3px_rgba(15,23,42,.06)]">
          <div
            className="flex flex-col gap-3 border-b border-[#d8eee4] px-5 py-4"
            style={{ background: "linear-gradient(180deg, #f4faf7 0%, #fff 100%)" }}
          >
            <div className="flex flex-wrap items-start justify-between gap-4">
              <div className="min-w-0 flex-1">
                <div className="flex flex-wrap items-center gap-3">
                  <div
                    className="text-[18px] font-semibold tracking-[-0.01em] text-[#0f172a]"
                    style={{ fontFamily: '"IBM Plex Serif", "IBM Plex Sans", serif' }}
                  >
                    Extraction{" "}
                    {lancement.statut === "EN_COURS"
                      ? "en cours"
                      : lancement.statut === "ANNULE"
                        ? "annulée"
                        : "terminée"}
                  </div>
                  {lancement.statut === "EN_COURS" ? (
                    <span
                      className="inline-flex h-8 items-center gap-2 rounded-full border border-[#b7dccb] bg-white px-3 text-[12.5px] font-semibold text-[#1e6650]"
                      aria-live="polite"
                      aria-busy="true"
                    >
                      <Loader2 className="h-3.5 w-3.5 animate-spin" />
                      Lecture Oracle…
                    </span>
                  ) : null}
                </div>
                <div className="mt-1 text-[13.5px] text-[#475569]">
                  Situation au {formaterDateIsoFr(lancement.date_situation)} · exercice{" "}
                  {lancement.exercice}
                </div>
                <div className="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-[13px] text-[#334155]">
                  <span
                    className="font-semibold text-[#1e6650]"
                    style={{ fontFamily: MONO }}
                  >
                    {lancement.pourcentage} %
                  </span>
                  <span>
                    {nbTermines} / {elementsTop.length} éléments
                  </span>
                  <span>{fmtDuree(lancement.temps_ecoule_s)}</span>
                </div>
              </div>
              <div className="flex shrink-0 items-center gap-2">
                {lancement.statut === "EN_COURS" ? (
                  <div
                    className="flex h-10 w-10 items-center justify-center rounded-[10px] border border-[#b7dccb] bg-white"
                    title="Extraction en cours"
                    aria-hidden
                  >
                    <Loader2 className="h-5 w-5 animate-spin text-[#1e6650]" />
                  </div>
                ) : null}
                {lancement.statut === "EN_COURS" && estChef ? (
                  <button
                    type="button"
                    onClick={() => void onAnnuler()}
                    className="inline-flex h-10 items-center gap-1.5 rounded-[10px] border border-[#fecaca] bg-white px-4 text-[13px] font-semibold text-rose-700"
                  >
                    Annuler
                  </button>
                ) : null}
                {lancement.statut !== "EN_COURS" ? (
                  <div className="flex flex-wrap items-center gap-2">
                    <button
                      type="button"
                      onClick={() => setDialogResultatOuvert(true)}
                      className="inline-flex h-10 items-center gap-1.5 rounded-[10px] border border-[#cce3d8] bg-white px-4 text-[13px] font-semibold text-[#1e6650]"
                    >
                      <ClipboardList className="h-3.5 w-3.5" />
                      Voir le résultat
                    </button>
                    <Link
                      to="/sof/imports/historique-lots"
                      className="inline-flex h-10 items-center gap-1.5 rounded-[10px] border border-[#cce3d8] bg-white px-4 text-[13px] font-semibold text-[#1e6650]"
                    >
                      <History className="h-3.5 w-3.5" />
                      Voir les lots
                    </Link>
                    <button
                      type="button"
                      onClick={() => {
                        setDialogResultatOuvert(false);
                        setLoaderOuvert(false);
                        void charger({
                          garderDate: true,
                          dateSituation: dateSituation || undefined,
                        });
                      }}
                      className="inline-flex h-10 items-center gap-1.5 rounded-[10px] px-4 text-[13px] font-semibold text-white"
                      style={{ background: ACCENT }}
                    >
                      Revenir aux catégories
                    </button>
                  </div>
                ) : null}
              </div>
            </div>
            <div className="h-2.5 w-full overflow-hidden rounded-full bg-[#dceee5]">
              <div
                className="h-full rounded-full transition-all duration-500"
                style={{
                  width: `${lancement.pourcentage}%`,
                  background: ACCENT,
                }}
              />
            </div>
          </div>
          <ul className="flex flex-col divide-y divide-[#eef2f0] px-2 py-1">
            {elementsTop.map((el) => (
              <ElementLigne key={el.id} el={el} />
            ))}
          </ul>
          {lancement.statut !== "EN_COURS" ? (
            <div className="border-t border-[#d8eee4] bg-[#f4faf7] px-5 py-4 text-[13.5px] text-[#334155]">
                <span className="font-semibold text-[#0f172a]">Résumé · </span>
                {nbOk} terminé{nbOk > 1 ? "s" : ""}
                {nbErreur > 0 ? `, ${nbErreur} en erreur` : ""}
                {nbIgnore > 0
                  ? `, ${nbIgnore} ignoré${nbIgnore > 1 ? "s" : ""}`
                  : ""}
                {" · "}
                {fmtDuree(lancement.temps_ecoule_s)}
            </div>
          ) : null}
        </div>
      ) : (
        <>
          <div
            role="tablist"
            aria-label="Catégories d'extraction"
            className="grid gap-3 md:grid-cols-3"
          >
            {categories.map((cat) => {
              const r = resumePour(cat.id);
              const actif = cat.slug === slugCategorie;
          return (
            <button
                  key={cat.id}
              type="button"
                  role="tab"
                  aria-selected={actif}
                  onClick={() => changerCategorie(cat.slug)}
              className={cn(
                    "rounded-[12px] border bg-white p-4 text-left transition-shadow",
                actif
                      ? "border-[#2a7f62] shadow-[0_0_0_1px_#2a7f62]"
                      : "border-[#e2e8f0] hover:border-[#cbd5e1]",
                  )}
                >
                  <div className="flex items-baseline justify-between gap-2">
                    <span className="text-[15px] font-semibold text-[#0f172a]">
                      {cat.libelle}
                </span>
                    <span className="text-[12px] text-[#64748b]">
                      {r.total} élément{r.total > 1 ? "s" : ""}
                    </span>
                  </div>
                  <div className="mt-2 truncate text-[11.5px] text-[#94a3b8]">
                    {cat.groupes.map((g) => g.libelle).join(" · ")}
                  </div>
                  <div className="mt-3 flex flex-wrap gap-1.5">
                    <span className="rounded-full bg-[#ecfdf5] px-2 py-0.5 text-[11px] font-semibold text-[#047857]">
                      {r.a_jour} à jour
                    </span>
                    <span className="rounded-full bg-[#fff7ed] px-2 py-0.5 text-[11px] font-semibold text-[#c2410c]">
                      {r.a_faire} à faire
                    </span>
                    <span className="rounded-full bg-[#f1f5f9] px-2 py-0.5 text-[11px] font-semibold text-[#475569]">
                      {r.indisponible} non disponible
                    </span>
                  </div>
            </button>
          );
        })}
      </div>

          <p className="text-[12.5px] leading-relaxed text-[#64748b]">
            Une extraction « Cumul » couvre l&apos;exercice jusqu&apos;à la date
            de situation et remplace le lot précédent de l&apos;exercice. Une
            extraction « Mois » ne couvre que le mois et remplace le lot du même
            mois.
          </p>

        {chargement ? (
          <div className="flex items-center justify-center gap-2 py-16 text-[#64748b]">
            <Loader2 className="h-4 w-4 animate-spin" />
            Chargement…
          </div>
          ) : (
            <div className="flex flex-col gap-5">
              {groupesCategorie.map((groupe) => {
                const lignes = presetsCategorie.filter(
                  (p) => p.groupe === groupe.id,
                );
                if (lignes.length === 0) return null;
                const nOracle = lignes.filter((p) => p.source !== "FICHIER").length;
                const nFichier = lignes.filter((p) => p.source === "FICHIER").length;
                const codesGroupe = lignes
                  .filter((p) => estOracleExtractable(p))
                  .map((p) => p.code);
                const motifFiscales =
                  lignes.find((p) => p.code === "ig-recettes-fiscales")
                    ?.motif_indisponible ?? "Preset non disponible.";
                const montrerExtractionGroupeeFiscales =
                  estChef && groupe.id === "fiscales-dgi";
                return (
                  <div
                    key={groupe.id}
                    className="overflow-hidden rounded-[12px] border border-[#e2e8f0] bg-white"
                  >
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-[#e2e8f0] bg-[#f8fafc] px-4 py-3">
                      <div className="min-w-0 flex flex-wrap items-baseline gap-x-3 gap-y-1">
                        <h3 className="text-[14px] font-semibold text-[#0f172a]">
                          {groupe.libelle}
                        </h3>
                        <span className="text-[12px] text-[#64748b]">
                          {nOracle > 0
                            ? `${nOracle} extraction${nOracle > 1 ? "s" : ""} Oracle`
                            : null}
                          {nOracle > 0 && nFichier > 0 ? " · " : null}
                          {nFichier > 0
                            ? `${nFichier} fichier${nFichier > 1 ? "s" : ""}`
                            : null}
                        </span>
          </div>
                      <div className="flex shrink-0 flex-wrap items-center gap-2">
                        {aBoutonComptes(groupe.id) ? (
                          <button
                            type="button"
                            onClick={() =>
                              void ouvrirDialogComptes(groupe.id as DialogComptesId)
                            }
                            className="inline-flex h-8 items-center gap-1.5 rounded-[8px] border border-[#cbd5e1] bg-white px-3 text-[12px] font-semibold text-[#334155] hover:bg-[#f8fafc]"
                            title={titresDialogComptes(groupe.id as DialogComptesId).description}
                          >
                            <List className="h-3.5 w-3.5 text-[#64748b]" />
                            Comptes
                          </button>
                        ) : null}
                        {montrerExtractionGroupeeFiscales ? (
                          <button
                            type="button"
                            disabled={
                              codesGroupe.length === 0 ||
                              enCoursLancement ||
                              lancement?.statut === "EN_COURS"
                            }
                            onClick={() => {
                              if (codesGroupe.length === 0) {
                                toast.error(motifFiscales);
                                return;
                              }
                              void lancer(codesGroupe);
                            }}
                            className="inline-flex h-8 items-center gap-1.5 rounded-[8px] px-3 text-[12px] font-semibold text-white disabled:opacity-50"
                            style={{ background: ACCENT }}
                            title={
                              codesGroupe.length > 0
                                ? `Lancer l’extraction groupée Oracle de « ${groupe.libelle} »`
                                : motifFiscales
                            }
                          >
                            {enCoursLancement ? (
                              <Loader2 className="h-3.5 w-3.5 animate-spin" />
                            ) : (
                              <Play className="h-3.5 w-3.5" />
                            )}
                            Extraction groupée
                          </button>
                        ) : estChef && codesGroupe.length > 0 ? (
                          <button
                            type="button"
                            disabled={
                              enCoursLancement ||
                              lancement?.statut === "EN_COURS"
                            }
                            onClick={() => void lancer(codesGroupe)}
                            className="inline-flex h-8 items-center gap-1.5 rounded-[8px] px-3 text-[12px] font-semibold text-white disabled:opacity-50"
                            style={{ background: ACCENT }}
                            title={`Extraire les ${codesGroupe.length} extraction${codesGroupe.length > 1 ? "s" : ""} Oracle disponibles de « ${groupe.libelle} »`}
                          >
                            {enCoursLancement ? (
                              <Loader2 className="h-3.5 w-3.5 animate-spin" />
                            ) : (
                              <Play className="h-3.5 w-3.5" />
                            )}
                            Extraire le groupe ({codesGroupe.length})
                          </button>
                        ) : null}
                      </div>
                    </div>
                    <div className="overflow-x-auto">
                      <table className="w-full min-w-[920px] border-collapse text-left text-[13px]">
                        <thead>
                          <tr className="border-b border-[#e2e8f0] text-[11px] font-semibold uppercase tracking-[0.04em] text-[#64748b]">
                            <th className="w-10 px-3 py-2.5" />
                            <th className="px-3 py-2.5">Élément</th>
                            <th className="px-3 py-2.5">Période</th>
                            <th className="px-3 py-2.5">Dernier lot</th>
                            <th className="px-3 py-2.5 text-right">Lignes</th>
                            <th className="px-3 py-2.5">Statut</th>
                            <th className="px-3 py-2.5">Alimente</th>
                            <th className="px-3 py-2.5">Action</th>
                          </tr>
                        </thead>
                        <tbody>
                          {lignes.map((p) => {
            const st = mapStatuts.get(p.code);
            const statut = st?.statut ?? "a_extraire";
            const couleurs = couleurStatut(statut);
                            const src = couleurSource(p.source);
                            const muted =
                              statut === "indisponible" || statut === "excel";
                            const extractable = estOracleExtractable(p);
            return (
                              <tr
                key={p.code}
                className={cn(
                                  "border-b border-[#f1f5f9] last:border-b-0",
                                  muted && "text-[#94a3b8]",
                                  presetActif === p.code && "bg-[#f0fdf6]",
                                )}
                              >
                                <td className="px-3 py-2.5 align-middle">
                                  {extractable ? (
                  <input
                    type="checkbox"
                                      disabled={!estChef}
                    checked={!!selection[p.code]}
                    onChange={(e) =>
                      setSelection((prev) => ({
                        ...prev,
                        [p.code]: e.target.checked,
                      }))
                    }
                    className="h-3.5 w-3.5 accent-[#1e6650]"
                  />
                                  ) : null}
                                </td>
                                <td className="px-3 py-2.5 align-middle">
                                  <button
                                    type="button"
                                    onClick={() => selectionnerPreset(p.code)}
                                    className="text-left"
                                  >
                                    <span
                                      className={cn(
                                        "block font-medium",
                                        muted ? "text-[#94a3b8]" : "text-[#0f172a]",
                                      )}
                                    >
                    {p.libelle}
                  </span>
                                    <span className="mt-1 inline-flex flex-wrap items-center gap-1.5">
                <span
                                        className="rounded px-1.5 py-0.5 text-[10.5px] font-semibold"
                  style={{
                                          background: src.bg,
                                          color: src.color,
                                        }}
                                      >
                                        {src.label}
                </span>
                <span
                                        className="text-[11px] text-[#94a3b8]"
                                        style={{ fontFamily: MONO }}
                                      >
                                        {p.ecran} · {p.format}
                                      </span>
                                    </span>
                                  </button>
                                </td>
                                <td className="px-3 py-2.5 align-middle">
                                  <div className="text-[12.5px] font-medium text-[#334155]">
                                    {libellePortee(p.portee)}
                                  </div>
                                  <div
                                    className="text-[11.5px] text-[#64748b]"
                                    style={{ fontFamily: MONO }}
                                  >
                                    {fmtPeriode(periodeEffective(p.code))}
                                  </div>
                                </td>
                                <td className="px-3 py-2.5 align-middle text-[12.5px] text-[#475569]">
                  {st?.dernier_lot
                                    ? formaterDateIsoFr(
                                        st.dernier_lot.importe_le.slice(0, 10),
                                      )
                    : "—"}
                                </td>
                                <td
                                  className="px-3 py-2.5 text-right align-middle text-[12.5px] text-[#0f172a]"
                                  style={{ fontFamily: MONO }}
                >
                  {st?.dernier_lot
                                    ? st.dernier_lot.nb_lignes.toLocaleString(
                                        "fr-FR",
                                      )
                    : "—"}
                                </td>
                                <td className="px-3 py-2.5 align-middle">
                  <span
                    className="inline-flex h-[22px] items-center rounded-full px-2 text-[11px] font-semibold"
                    style={{
                      background: couleurs.bg,
                      color: couleurs.color,
                    }}
                  >
                    {libelleStatutLigne(statut)}
                  </span>
                                  {muted && p.motif_indisponible ? (
                                    <div className="mt-1 max-w-[180px] text-[11px] leading-snug text-[#94a3b8]">
                                      {p.motif_indisponible}
                                    </div>
                                  ) : null}
                                </td>
                                <td className="px-3 py-2.5 align-middle">
                                  {p.alimente ? (
                                    <Link
                                      to={p.alimente.route}
                                      className="text-[12.5px] font-medium text-[#1e6650] underline-offset-2 hover:underline"
                                    >
                                      {p.alimente.libelle}
                                    </Link>
                                  ) : (
                                    "—"
                                  )}
                                </td>
                                <td className="px-3 py-2.5 align-middle">
                                  <div className="flex flex-wrap items-center gap-1.5">
                                    {extractable && estChef ? (
                                      <button
                                        type="button"
                                        disabled={enCoursLancement}
                                        onClick={() => void lancer([p.code])}
                                        className="inline-flex h-8 items-center rounded-[8px] px-2.5 text-[12px] font-semibold text-white disabled:opacity-50"
                                        style={{ background: ACCENT }}
                                      >
                                        Extraire
              </button>
                                    ) : null}
                                    {peutDeposerExcel(p) &&
                                    p.page_depot &&
                                    statut !== "indisponible" ? (
                                      <button
                                        type="button"
                                        onClick={() => navigate(p.page_depot!)}
                                        className="inline-flex h-8 items-center rounded-[8px] border border-[#e2e8f0] bg-white px-2.5 text-[12px] font-semibold text-[#0f172a]"
                                      >
                                        Déposer un fichier
                                      </button>
                                    ) : null}
                                    {p.requete_a_verifier ? (
                                      <span
                                        className="rounded px-1.5 py-0.5 text-[10px] font-semibold"
                                        style={{
                                          background: "#fffbeb",
                                          color: "#b45309",
                                        }}
                                        title={p.motif_indisponible || "Requête à vérifier"}
                                      >
                                        Requête à vérifier
                                      </span>
                                    ) : null}
                                  </div>
                                </td>
                              </tr>
                            );
                          })}
                        </tbody>
                      </table>
      </div>
                  </div>
                );
              })}
            </div>
          )}

      <Dialog
        open={dialogComptes !== null}
        onOpenChange={(ouvert) => {
          if (!ouvert) setDialogComptes(null);
        }}
      >
        <DialogContent
          showCloseButton
          overlayClassName="bg-[#0f172a]/45 backdrop-blur-[2px]"
          className="gap-0 overflow-hidden bg-white p-0 text-[#0f172a] ring-[#e2e8f0] sm:max-w-[900px]"
        >
          <DialogHeader className="gap-1.5 border-b border-[#e2e8f0] px-6 py-5 text-left">
            <DialogTitle className="text-[17px] font-semibold leading-snug text-[#0f172a]">
              {dialogComptes
                ? titresDialogComptes(dialogComptes).titre
                : "Comptes"}
            </DialogTitle>
            <DialogDescription className="text-[13px] text-[#64748b]">
              {dialogComptes
                ? titresDialogComptes(dialogComptes).description
                : ""}
            </DialogDescription>
          </DialogHeader>
          <div className="max-h-[min(70vh,640px)] overflow-y-auto px-6 py-4">
            <section className="min-w-0 overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
              {dialogComptes === "douanes" && chargementComptes ? (
                <div className="flex min-h-[180px] items-center justify-center gap-2 text-[13px] text-[#64748b]">
                  <Loader2 size={16} className="animate-spin" /> Chargement…
                </div>
              ) : dialogComptes === "douanes" &&
                groupesComptesDouane.length === 0 ? (
                <div className="px-4 py-10 text-center text-[13.5px] text-[#64748b]">
                  Aucun compte douane en référentiel.
                </div>
              ) : (
                <div className="overflow-x-auto">
                  <table className="w-full min-w-[640px] border-collapse text-[13px]">
                    <thead>
                      <tr className="bg-[#1e6650] text-[11px] font-semibold uppercase tracking-[0.04em] text-white">
                        <th className="border border-[#14533f] px-2 py-2 text-left">
                          Types
                        </th>
                        <th className="border border-[#14533f] px-2 py-2 text-left">
                          Comptes
                        </th>
                        {dialogComptes === "petrole" ||
                        dialogComptes === "tva" ||
                        dialogComptes === "fiscales-dgi" ? (
                          <th className="border border-[#14533f] px-2 py-2 text-left">
                            Nature
                          </th>
                        ) : null}
                        <th className="border border-[#14533f] px-2 py-2 text-left">
                          Libellés comptes
                        </th>
                      </tr>
                    </thead>
                    <tbody>
                      {dialogComptes === "douanes"
                        ? groupesComptesDouane.map((g) => {
                            const type = (
                              g.type_libelle ||
                              g.type ||
                              ""
                            ).toUpperCase();
                            const manuelle = type.includes("MANUELLE");
                            return (
                              <Fragment key={g.type}>
                                {g.comptes.map((c, idx) => (
                                  <tr
                                    key={`${g.type}-${c.compte}`}
                                    className="border-b border-dotted border-[#b7dccb]"
                                  >
                                    {idx === 0 ? (
                                      <td
                                        rowSpan={g.comptes.length}
                                        className={
                                          manuelle
                                            ? "relative w-[52px] border-r border-[#cce3d8] bg-[#f4faf7] p-0"
                                            : "relative w-[44px] border-r border-[#cce3d8] bg-[#f4faf7] p-0"
                                        }
                                        style={{ verticalAlign: "middle" }}
                                      >
                                        <div
                                          className={
                                            g.comptes.length === 1
                                              ? "flex items-center justify-center px-0.5 py-2"
                                              : "absolute inset-0 flex items-center justify-center overflow-hidden px-0.5"
                                          }
                                        >
                                          <span
                                            className="text-[11px] font-bold tracking-wide text-[#1e6650]"
                                            style={{
                                              writingMode: "vertical-rl",
                                              transform: "rotate(180deg)",
                                              whiteSpace: manuelle
                                                ? "pre-line"
                                                : "nowrap",
                                              lineHeight: manuelle
                                                ? 1.2
                                                : undefined,
                                              textAlign: "center",
                                            }}
                                          >
                                            {manuelle
                                              ? "DOUANE\nMANUELLE"
                                              : type}
                                          </span>
                                        </div>
                                      </td>
                                    ) : null}
                                    <td
                                      className="px-2 py-1.5 whitespace-nowrap text-[#0f172a]"
                                      style={{
                                        fontFamily:
                                          '"IBM Plex Mono", ui-monospace, monospace',
                                      }}
                                    >
                                      {c.compte}
                                    </td>
                                    <td className="px-2 py-1.5 font-medium text-[#0f172a]">
                                      {c.libelle_compte}
                                    </td>
                                  </tr>
                                ))}
                              </Fragment>
                            );
                          })
                        : (
                            dialogComptes === "petrole"
                              ? groupesPetroleDialog
                              : dialogComptes === "fiscales-dgi"
                                ? groupesFiscalesDialog
                                : groupesTvaDialog
                          ).map((g) => {
                            const typeCourt =
                              dialogComptes === "petrole"
                                ? g.type.includes("1812-201")
                                  ? "TRANSFERTS\n1812-201"
                                  : "14 COUPLES"
                                : g.type.replace(/ /g, "\n");
                            return (
                              <Fragment key={g.type}>
                                {g.comptes.map((c, idx) => (
                                  <tr
                                    key={`${c.compte}|${c.nature ?? ""}|${c.libelle}`}
                                    className="border-b border-dotted border-[#b7dccb]"
                                  >
                                    {idx === 0 ? (
                                      <td
                                        rowSpan={g.comptes.length}
                                        className="relative w-[52px] border-r border-[#cce3d8] bg-[#f4faf7] p-0"
                                        style={{ verticalAlign: "middle" }}
                                      >
                                        <div
                                          className={
                                            g.comptes.length === 1
                                              ? "flex items-center justify-center px-0.5 py-2"
                                              : "absolute inset-0 flex items-center justify-center overflow-hidden px-0.5"
                                          }
                                        >
                                          <span
                                            className="text-[11px] font-bold tracking-wide text-[#1e6650]"
                                            style={{
                                              writingMode: "vertical-rl",
                                              transform: "rotate(180deg)",
                                              whiteSpace: "pre-line",
                                              lineHeight: 1.2,
                                              textAlign: "center",
                                            }}
                                          >
                                            {typeCourt}
                                          </span>
                                        </div>
                                      </td>
                                    ) : null}
                                    <td
                                      className="px-2 py-1.5 whitespace-nowrap text-[#0f172a]"
                                      style={{
                                        fontFamily:
                                          '"IBM Plex Mono", ui-monospace, monospace',
                                      }}
                                    >
                                      {c.compte}
                                    </td>
                                    <td
                                      className="px-2 py-1.5 whitespace-nowrap text-[#475569]"
                                      style={{
                                        fontFamily:
                                          '"IBM Plex Mono", ui-monospace, monospace',
                                      }}
                                    >
                                      {c.nature ?? "—"}
                                    </td>
                                    <td className="px-2 py-1.5 font-medium text-[#0f172a]">
                                      {c.libelle}
                                    </td>
                                  </tr>
                                ))}
                              </Fragment>
                            );
                          })}
                    </tbody>
                  </table>
                </div>
              )}
            </section>
      </div>
          <DialogFooter className="border-t border-[#e2e8f0] bg-[#f8fafc] px-6 py-3.5 sm:justify-end">
            <button
              type="button"
              onClick={() => setDialogComptes(null)}
              className="inline-flex h-9 items-center rounded-[8px] border border-[#cbd5e1] bg-white px-3.5 text-[13px] font-semibold text-[#0f172a] hover:bg-[#f8fafc]"
            >
              Fermer
            </button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <Dialog
        open={Boolean(presetSelectionne)}
        onOpenChange={(ouvert) => {
          if (!ouvert) fermerPreset();
        }}
      >
        <DialogContent
          showCloseButton
          className="gap-0 overflow-hidden p-0 sm:max-w-[560px]"
        >
          {presetSelectionne ? (
            <>
              <DialogHeader className="gap-1.5 border-b border-[#e2e8f0] px-6 py-5 text-left">
                    <DialogTitle className="text-[17px] font-semibold leading-snug text-[#0f172a]">
                  {presetSelectionne.libelle}
                </DialogTitle>
                    <DialogDescription className="text-[13px] text-[#64748b]">
                      {presetSelectionne.source} · {presetSelectionne.ecran} ·{" "}
                      {presetSelectionne.format}
                      {presetSelectionne.ref_manuel
                        ? ` · ${presetSelectionne.ref_manuel}`
                        : ""}
                </DialogDescription>
              </DialogHeader>
                  <div className="space-y-3 px-6 py-4">
                    <div className="grid grid-cols-2 gap-3">
                      <label className="flex flex-col gap-1 text-[12px] font-medium text-[#64748b]">
                        Date début
                        <SofDateInput
                          value={surcharges[presetSelectionne.code]?.date_debut ?? ""}
                          onChange={(iso) =>
                            majDatesPreset(
                              presetSelectionne.code,
                              "date_debut",
                              iso,
                            )
                          }
                          aria-label="Date début"
                        />
                      </label>
                      <label className="flex flex-col gap-1 text-[12px] font-medium text-[#64748b]">
                        Date fin
                        <SofDateInput
                          value={surcharges[presetSelectionne.code]?.date_fin ?? ""}
                          onChange={(iso) =>
                            majDatesPreset(
                              presetSelectionne.code,
                              "date_fin",
                              iso,
                            )
                          }
                          aria-label="Date fin"
                        />
                      </label>
                    </div>
                    {presetSelectionne.motif_indisponible ? (
                      <p className="text-[13px] text-[#64748b]">
                        {presetSelectionne.motif_indisponible}
                      </p>
                    ) : null}
                    </div>
                  <DialogFooter className="border-t border-[#e2e8f0] px-6 py-4">
                    {estOracleExtractable(presetSelectionne) && estChef ? (
                <button
                  type="button"
                        disabled={enCoursLancement}
                    onClick={() => {
                      void lancer([presetSelectionne.code]).then((ok) => {
                        if (ok) fermerPreset();
                      });
                    }}
                        className="inline-flex h-10 items-center gap-2 rounded-[10px] px-4 text-[13.5px] font-semibold text-white disabled:opacity-50"
                    style={{ background: ACCENT }}
                  >
                    {enCoursLancement ? (
                      <Loader2 className="h-3.5 w-3.5 animate-spin" />
                    ) : (
                      <Play className="h-3.5 w-3.5" />
                    )}
                    Extraire
                  </button>
                ) : null}
              </DialogFooter>
            </>
          ) : null}
        </DialogContent>
      </Dialog>
        </>
      )}

      <Dialog
        open={dialogResultatOuvert && Boolean(lancement)}
        onOpenChange={setDialogResultatOuvert}
      >
        <DialogContent
          showCloseButton
          className={cn(
            "flex max-h-[calc(100dvh-2rem)] flex-col gap-0 overflow-hidden p-0",
            estResultatDouanes
              ? "sm:max-w-[min(1320px,96vw)]"
              : "sm:max-w-[min(1280px,96vw)]",
          )}
        >
          {lancement ? (
            <>
              <DialogHeader className="shrink-0 gap-1.5 border-b border-[#e2e8f0] px-6 py-5 text-left">
                <DialogTitle className="text-[17px] font-semibold leading-snug text-[#0f172a]">
                  {estResultatDouanes
                    ? "Recettes douanières · montants DOMF"
                    : "Données récupérées"}
                </DialogTitle>
                <DialogDescription className="text-[13px] text-[#64748b]">
                  Situation au {formaterDateIsoFr(lancement.date_situation)} ·
                  exercice {lancement.exercice}
                  {lancement.statut === "TERMINE" ? " · terminée" : ""}
                  {" · "}
                  {fmtDuree(lancement.temps_ecoule_s)}
                  {estResultatDouanes
                    ? ` · ${syntheseDouanes.length} comptes · ${formatMontant(String(totalDomfSynthese))}`
                    : ` · ${totauxResultat.lots} lot${totauxResultat.lots > 1 ? "s" : ""} · ${totauxResultat.lignes.toLocaleString("fr-FR")} lignes`}
                </DialogDescription>
              </DialogHeader>

              <div className="flex min-h-0 flex-1 flex-col border-b border-[#e2e8f0]">
                {!estResultatDouanes ? (
                  <div className="shrink-0 border-b border-[#e2e8f0] bg-[#f8fafc] px-4 py-3">
                    <div className="mb-2 text-[11px] font-semibold uppercase tracking-[0.04em] text-[#64748b]">
                      Extractions
                    </div>
                    {lotsRecuperes.length === 0 ? (
                      <p className="text-[13px] text-[#64748b]">
                        Aucun lot récupéré.
                      </p>
                    ) : (
                      <div className="-mx-1 flex gap-2 overflow-x-auto pb-0.5">
                        {lotsRecuperes.map((item) => {
                          const actif = item.lot.id === lotApercuId;
                          return (
                            <button
                              key={item.lot.id}
                              type="button"
                              onClick={() => setLotApercuId(item.lot.id)}
                              className={cn(
                                "min-w-0 shrink-0 rounded-[10px] border px-3 py-2 text-left transition-colors",
                                actif
                                  ? "border-[#1e6650] bg-white shadow-[0_0_0_1px_#1e6650]"
                                  : "border-[#e2e8f0] bg-white hover:border-[#cbd5e1]",
                              )}
                            >
                              <span className="block max-w-[280px] truncate text-[13px] font-medium leading-snug text-[#0f172a]">
                                {item.titre}
                              </span>
                              <span
                                className="mt-0.5 block text-[11.5px] text-[#64748b]"
                                style={{ fontFamily: MONO }}
                              >
                                Lot #{item.lot.id} ·{" "}
                                {item.nbLignes.toLocaleString("fr-FR")} lignes
                              </span>
                            </button>
                          );
                        })}
                      </div>
                    )}
                  </div>
                ) : null}

                <div className="flex min-h-0 min-w-0 flex-1 flex-col">
                  <div className="flex shrink-0 flex-wrap items-center justify-between gap-2 border-b border-[#e2e8f0] px-4 py-2.5">
                    <div className="min-w-0">
                      <div className="truncate text-[13px] font-semibold text-[#0f172a]">
                        {compteDetail
                          ? `Détail · ${compteDetail.compte}`
                          : estResultatDouanes
                            ? "Cliquez un compte pour voir les opérations"
                            : (apercuLignes?.format_libelle ??
                              "Aperçu des données")}
                      </div>
                      {compteDetail ? (
                        <div className="text-[11.5px] text-[#64748b]">
                          {compteDetail.libelle} · DOMF{" "}
                          <span style={{ fontFamily: MONO }}>
                            {formatMontant(compteDetail.montant_domf)}
                          </span>
                        </div>
                      ) : estResultatDouanes ? (
                        <div className="text-[11.5px] text-[#64748b]">
                          RUSID (4663-218) en{" "}
                          <span className="font-semibold text-[#0f766e]">
                            vert d&apos;eau
                          </span>{" "}
                          · {totalLignesDouanes.toLocaleString("fr-FR")}{" "}
                          opérations VIDR
                        </div>
                      ) : null}
                    </div>
                    {compteDetail ? (
                      <div className="flex flex-wrap items-center gap-2">
                        {opsDetailPages > 1 ? (
                          <div className="flex items-center gap-2 text-[12.5px] text-[#475569]">
                            <button
                              type="button"
                              disabled={
                                opsDetailPage <= 1 || chargementOpsDetail
                              }
                              onClick={() =>
                                void chargerOpsDetailCompte(
                                  compteDetail,
                                  opsDetailPage - 1,
                                )
                              }
                              className="grid size-7 place-items-center rounded-md border border-[#cbd5e1] bg-white disabled:opacity-40"
                              aria-label="Page précédente"
                            >
                              <ChevronRight
                                size={14}
                                className="rotate-180"
                              />
                            </button>
                            <span>
                              {opsDetailPage}/{opsDetailPages} ·{" "}
                              {opsDetailNombre.toLocaleString("fr-FR")} ops
                            </span>
                            <button
                              type="button"
                              disabled={
                                opsDetailPage >= opsDetailPages ||
                                chargementOpsDetail
                              }
                              onClick={() =>
                                void chargerOpsDetailCompte(
                                  compteDetail,
                                  opsDetailPage + 1,
                                )
                              }
                              className="grid size-7 place-items-center rounded-md border border-[#cbd5e1] bg-white disabled:opacity-40"
                              aria-label="Page suivante"
                            >
                              <ChevronRight size={14} />
                            </button>
                          </div>
                        ) : null}
                        <button
                          type="button"
                          onClick={() => {
                            setCompteDetail(null);
                            setOpsDetail([]);
                            setOpsDetailPage(1);
                            setOpsDetailPages(0);
                            setOpsDetailNombre(0);
                          }}
                          className="inline-flex h-8 items-center rounded-[8px] border border-[#e2e8f0] bg-white px-3 text-[12.5px] font-semibold text-[#475569]"
                        >
                          ← Tableau comptes
                        </button>
                      </div>
                    ) : estResultatDouanes ? (
                      <Link
                        to="/sof/imports/historique-lots"
                        className="inline-flex h-8 items-center gap-1.5 rounded-[8px] border border-[#cce3d8] bg-white px-3 text-[12.5px] font-semibold text-[#1e6650]"
                        onClick={() => setDialogResultatOuvert(false)}
                      >
                        <History className="h-3.5 w-3.5" />
                        Historique des lots
                      </Link>
                    ) : lotApercuId != null ? (
                      <Link
                        to={`/sof/imports/historique-lots?lot=${lotApercuId}`}
                        className="inline-flex h-8 items-center gap-1.5 rounded-[8px] border border-[#cce3d8] bg-white px-3 text-[12.5px] font-semibold text-[#1e6650]"
                        onClick={() => setDialogResultatOuvert(false)}
                      >
                        <History className="h-3.5 w-3.5" />
                        Voir le lot
                      </Link>
                    ) : null}
                  </div>

                  <div className="min-h-0 flex-1 overflow-auto">
                    {chargementApercu ||
                    (compteDetail && chargementOpsDetail) ? (
                      <div className="flex items-center justify-center gap-2 py-16 text-[13px] text-[#64748b]">
                        <Loader2 className="h-4 w-4 animate-spin text-[#1e6650]" />
                        Chargement…
                      </div>
                    ) : compteDetail ? (
                      compteDetail.compte === "4663-218" ? (
                        <div className="px-4 py-14 text-center text-[13.5px] text-[#0f766e]">
                          RUSID · montant agrégé MCPT (F8), sans lignes VIDR.
                          <div
                            className="mt-3 text-[22px] font-semibold text-[#1e6650]"
                            style={{ fontFamily: MONO }}
                          >
                            {formatMontant(compteDetail.montant_domf)}
                          </div>
                        </div>
                      ) : opsDetail.length === 0 ? (
                        <div className="px-4 py-16 text-center text-[13px] text-[#64748b]">
                          Aucune opération pour ce compte.
                        </div>
                      ) : (
                        <table className="w-max min-w-full border-collapse text-left text-[12.5px]">
                          <thead className="sticky top-0 z-[1] bg-[#e3f1ea] text-[#1e6650]">
                            <tr className="border-b border-[#9ecfba] text-[10.5px] font-semibold uppercase tracking-[0.03em]">
                              {COLS_VIDR.map((col) => (
                                <th
                                  key={col}
                                  className="whitespace-nowrap px-3 py-2"
                                  style={{ fontFamily: MONO }}
                                >
                                  {col}
                                </th>
                              ))}
                            </tr>
                          </thead>
                          <tbody>
                            {opsDetail.map((ligne) => (
                              <tr
                                key={ligne.id}
                                className="border-b border-[#f1f5f9]"
                              >
                                {COLS_VIDR.map((col) => (
                                  <td
                                    key={col}
                                    className="max-w-[200px] truncate whitespace-nowrap px-3 py-1.5 text-[#0f172a]"
                                    style={{ fontFamily: MONO }}
                                  >
                                    {celluleVidr(col, ligne)}
                                  </td>
                                ))}
                              </tr>
                            ))}
                          </tbody>
                        </table>
                      )
                    ) : vueTotauxComptes ? (
                      <table className="w-full min-w-[760px] border-collapse text-[13px]">
                        <thead className="sticky top-0 z-[1]">
                          <tr className="bg-[#1e6650] text-[11px] font-semibold uppercase tracking-[0.04em] text-white">
                            <th className="border border-[#14533f] px-2 py-2.5 text-left">
                              Types
                            </th>
                            <th className="border border-[#14533f] px-2 py-2.5 text-left">
                              Comptes
                            </th>
                            <th className="border border-[#14533f] px-2 py-2.5 text-left">
                              Libellés comptes
                            </th>
                            <th className="border border-[#14533f] px-2 py-2.5 text-right">
                              Lignes
                            </th>
                            <th
                              className="border border-[#14533f] px-2 py-2.5 text-right"
                              style={{ background: "#2a7f62" }}
                            >
                              DOMF
                            </th>
                          </tr>
                        </thead>
                        <tbody>
                          {groupesDouanes.map(({ type, comptes }) => {
                            const estRusid = type === "RUSID";
                            const sousTotal = comptes.reduce(
                              (n, c) => n + Number(c.montant_domf || 0),
                              0,
                            );
                            const sousLignes = comptes.reduce(
                              (n, c) => n + c.nb_lignes,
                              0,
                            );
                            return (
                              <Fragment key={type}>
                                {comptes.map((s, idx) => (
                                  <tr
                                    key={s.compte}
                                    className={cn(
                                      "cursor-pointer border-b border-dotted border-[#b7dccb] hover:bg-[#f0fdf4]",
                                      estRusid &&
                                        "bg-[#f0fdfa] hover:bg-[#ccfbf1]",
                                    )}
                                    onClick={() => void ouvrirDetailCompte(s)}
                                  >
                                    {idx === 0 ? (
                                      <td
                                        rowSpan={comptes.length}
                                        className={cn(
                                          "relative w-[44px] border-r border-[#cce3d8] p-0",
                                          estRusid
                                            ? "bg-[#ccfbf1]"
                                            : "bg-[#f4faf7]",
                                        )}
                                      >
                                        <div className="absolute inset-0 flex items-center justify-center">
                                          <span
                                            className={cn(
                                              "text-[11px] font-bold tracking-wide",
                                              estRusid
                                                ? "text-[#0f766e]"
                                                : "text-[#1e6650]",
                                            )}
                                            style={{
                                              writingMode: "vertical-rl",
                                              transform: "rotate(180deg)",
                                              whiteSpace: "nowrap",
                                            }}
                                          >
                                            {type}
                                          </span>
                                        </div>
                                      </td>
                                    ) : null}
                                    <td
                                      className={cn(
                                        "px-2 py-1.5",
                                        estRusid
                                          ? "font-semibold text-[#0f766e]"
                                          : "text-[#0f172a]",
                                      )}
                                      style={{ fontFamily: MONO }}
                                    >
                                      {s.compte}
                                    </td>
                                    <td
                                      className={cn(
                                        "px-2 py-1.5 font-medium",
                                        estRusid
                                          ? "text-[#0f766e]"
                                          : "text-[#0f172a]",
                                      )}
                                    >
                                      {s.libelle}
                                      {estRusid ? (
                                        <span className="ml-2 rounded-full bg-[#ccfbf1] px-1.5 py-0.5 text-[10px] font-semibold text-[#0f766e]">
                                          F8 · MCPT
                                        </span>
                                      ) : null}
                                    </td>
                                    <td
                                      className="px-2 py-1.5 text-right text-[#64748b]"
                                      style={{ fontFamily: MONO }}
                                    >
                                      {estRusid
                                        ? "—"
                                        : s.nb_lignes.toLocaleString("fr-FR")}
                                    </td>
                                    <td
                                      className={cn(
                                        "px-2 py-1.5 text-right font-medium",
                                        estRusid
                                          ? "text-[#0f766e]"
                                          : "text-[#0f172a]",
                                      )}
                                      style={{ fontFamily: MONO }}
                                    >
                                      {formatMontant(s.montant_domf)}
                                    </td>
                                  </tr>
                                ))}
                                <tr
                                  className={cn(
                                    "border-y border-[#9ecfba] text-[13px] font-semibold",
                                    estRusid
                                      ? "bg-[#99f6e4] text-[#0f766e]"
                                      : "bg-[#e3f1ea] text-[#1e6650]",
                                  )}
                                >
                                  <td className="px-2 py-2" colSpan={3}>
                                    {libelleTotalTypeDouane(type)}
                                  </td>
                                  <td
                                    className="px-2 py-2 text-right"
                                    style={{ fontFamily: MONO }}
                                  >
                                    {estRusid
                                      ? "—"
                                      : sousLignes.toLocaleString("fr-FR")}
                                  </td>
                                  <td
                                    className="px-2 py-2 text-right"
                                    style={{ fontFamily: MONO }}
                                  >
                                    {formatMontant(String(sousTotal))}
                                  </td>
                                </tr>
                              </Fragment>
                            );
                          })}
                        </tbody>
                        <tfoot>
                          <tr className="bg-[#d8eee4] text-[13px] font-bold text-[#14533f]">
                            <td className="px-2 py-2.5" colSpan={3}>
                              Total général
                            </td>
                            <td
                              className="px-2 py-2.5 text-right"
                              style={{ fontFamily: MONO }}
                            >
                              {totalLignesDouanes.toLocaleString("fr-FR")}
                            </td>
                            <td
                              className="px-2 py-2.5 text-right"
                              style={{ fontFamily: MONO }}
                            >
                              {formatMontant(String(totalDomfSynthese))}
                            </td>
                          </tr>
                        </tfoot>
                      </table>
                    ) : !apercuLignes || apercuLignes.lignes.length === 0 ? (
                      <div className="px-4 py-16 text-center text-[13px] text-[#64748b]">
                        {lotsRecuperes.length === 0
                          ? "Aucune donnée récupérée."
                          : "Aucune ligne pour ce lot."}
                      </div>
                    ) : (
                      <table className="w-max min-w-full border-collapse text-left text-[12.5px]">
                        <thead className="sticky top-0 z-[1] bg-[#f8fafc]">
                          <tr className="border-b border-[#e2e8f0] text-[10.5px] font-semibold uppercase tracking-[0.03em] text-[#64748b]">
                            {apercuLignes.colonnes.map((col) => (
                              <th
                                key={col}
                                className="whitespace-nowrap px-3 py-2"
                                style={{ fontFamily: MONO }}
                              >
                                {col}
                              </th>
                            ))}
                          </tr>
                        </thead>
                        <tbody>
                          {apercuLignes.lignes.map((ligne, idx) => (
                            <tr
                              key={idx}
                              className="border-b border-[#f1f5f9] last:border-b-0"
                            >
                              {apercuLignes.colonnes.map((col) => {
                                const v = ligne[col];
                                return (
                                  <td
                                    key={col}
                                    className="max-w-[220px] truncate whitespace-nowrap px-3 py-1.5 text-[#0f172a]"
                                    style={{ fontFamily: MONO }}
                                  >
                                    {v == null || v === "" ? "—" : String(v)}
                                  </td>
                                );
                              })}
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    )}
                  </div>
                </div>
              </div>

              <DialogFooter className="shrink-0 border-t border-[#e2e8f0] px-6 py-4 sm:justify-between">
                <Link
                  to="/sof/imports/historique-lots"
                  className="inline-flex h-10 items-center gap-1.5 rounded-[10px] border border-[#cce3d8] bg-white px-4 text-[13px] font-semibold text-[#1e6650]"
                  onClick={() => setDialogResultatOuvert(false)}
                >
                  <History className="h-3.5 w-3.5" />
                  Tous les lots
                </Link>
                <button
                  type="button"
                  onClick={() => setDialogResultatOuvert(false)}
                  className="inline-flex h-10 items-center rounded-[10px] px-4 text-[13px] font-semibold text-white"
                  style={{ background: ACCENT }}
                >
                  Fermer
                </button>
              </DialogFooter>
            </>
          ) : null}
        </DialogContent>
      </Dialog>
    </div>
  );
}

function ElementLigne({ el }: { el: ElementLancement }) {
  const detail =
    el.statut === "EN_COURS"
      ? el.lignes_traitees != null && el.lignes_a_extraire != null
        ? `${el.lignes_traitees.toLocaleString("fr-FR")} / ${el.lignes_a_extraire.toLocaleString("fr-FR")}`
        : el.message
      : el.statut === "TERMINE"
        ? el.message ||
          (el.lignes_traitees != null
            ? `${el.lignes_traitees.toLocaleString("fr-FR")} lignes`
            : null)
        : el.message;

  return (
    <li
      className={cn(
        "flex items-start gap-3 px-3 py-3 text-[13.5px]",
        el.statut === "EN_COURS" && "bg-[#f0fdf6]",
        el.statut === "ERREUR" && "bg-[#fff5f5]",
      )}
    >
      <span className="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center">
        <SymboleStatut statut={el.statut} />
      </span>
      <div className="min-w-0 flex-1">
        <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
          <span
            className={cn(
              "font-medium text-[#0f172a]",
              (el.statut === "EN_ATTENTE" ||
                el.statut === "IGNORE" ||
                el.statut === "ANNULE") &&
                "text-[#64748b]",
            )}
          >
            {el.titre}
          </span>
          <span className="flex shrink-0 flex-wrap items-center gap-2 text-[12.5px] text-[#64748b]">
            {detail}
            {el.statut === "EN_COURS" && el.pourcentage > 0 ? (
              <span className="font-semibold text-[#1e6650]">
                {el.pourcentage} %
              </span>
            ) : null}
            {el.statut === "TERMINE" && el.lot_id ? (
              <span className="rounded-full bg-[#ecfdf5] px-2 py-0.5 text-[11px] font-semibold text-[#047857]">
                Lot #{el.lot_id}
              </span>
            ) : null}
          </span>
        </div>
        {el.statut === "EN_COURS" ? (
          <div className="mt-2 h-1.5 max-w-[360px] overflow-hidden rounded-full bg-[#dceee5]">
            <div
              className="h-full rounded-full transition-all"
              style={{
                width: `${Math.max(el.pourcentage, 4)}%`,
                background: ACCENT,
              }}
            />
          </div>
        ) : null}
      </div>
    </li>
  );
}
