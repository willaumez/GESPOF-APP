import { useEffect, useMemo, useState } from "react";
import { useSearchParams } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import { Download, FileSpreadsheet, Plus, Upload } from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { CompteurOnglet, type TotalListe } from "@/portails/Sof/components/referentiel/CompteurOnglet";
import {
  BadgeStatut,
  MONO,
  TableReferentielPagine,
  parametresSansListe,
  type ApiReferentiel,
  type ConfigOnglet,
  type FiltreConfig,
  type OptionListe,
} from "@/portails/Sof/components/referentiel/TableReferentielPagine";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/shared/components/ui/dialog";
import {
  apiReferentielDouane,
  clesReferentielDouane,
  type CompteDouaneRef,
  type LigneParRessourceDouane,
  type NatureDouaneRef,
  type OptionsReferentielDouane,
  type RessourceDouane,
  type TypeCompteDouaneRef,
} from "@/portails/Sof/api/referentiels/referentielDouane";
import type { LigneSrotRef } from "@/portails/Sof/api/referentiels/referentielPetrole";
import { useAuth } from "@/shared/hooks/use-auth";
import { cn } from "@/shared/lib/utils";

const BOUTON_HEADER =
  "inline-flex h-[38px] items-center gap-2 rounded-md border border-[#cbd5e1] bg-white px-3.5 text-[13.5px] font-semibold text-[#0f172a] hover:brightness-95 disabled:opacity-50";
const SOF_VERT = "#2a7f62";

/** Onglets dans l'ordre de configuration : d'abord les types, puis leurs comptes. */
const ONGLETS: Array<{ id: RessourceDouane; libelle: string }> = [
  { id: "types", libelle: "Types de comptes" },
  { id: "comptes", libelle: "Comptes" },
];

const FEUILLE_PAR_RESSOURCE: Record<RessourceDouane, string> = {
  types: "Types",
  comptes: "Comptes",
};

/** Paramètres de filtre de tous les onglets (retirés de l'URL au changement d'onglet). */
const FILTRES_URL = ["type", "nature", "statut"];

/** Libellé à l'écran : la nature est le mode de récupération dans Oracle, pas la nature de recette. */
const TITRE_NATURE = "Nature (mode de récupération)";

const AIDE_NATURE =
  "Hors RUSID : opérations IG, une ligne par opération. RUSID : vue MCPT, montants par mois et par poste comptable.";

const FILTRE_STATUT: FiltreConfig = {
  cle: "statut",
  libelle: "Statut",
  genre: "liste",
  options: [
    { valeur: "actifs", libelle: "Actifs" },
    { valeur: "inactifs", libelle: "Inactifs" },
    { valeur: "tous", libelle: "Tous" },
  ],
  defaut: "actifs",
};

const API_DOUANE: ApiReferentiel<LigneParRessourceDouane> = {
  racine: clesReferentielDouane.racine,
  cleListe: (ressource, criteres) => clesReferentielDouane.liste(ressource, criteres),
  lister: apiReferentielDouane.lister,
  creer: apiReferentielDouane.creer,
  modifier: apiReferentielDouane.modifier,
  supprimer: apiReferentielDouane.supprimer,
  desactiver: apiReferentielDouane.desactiver,
  reactiver: apiReferentielDouane.reactiver,
  exporter: apiReferentielDouane.exporter,
  apercuImport: apiReferentielDouane.apercuImport,
  importer: apiReferentielDouane.importer,
  prefixeFichier: "recettes-douanes",
};

function Mono({ children, className }: { children: React.ReactNode; className?: string }) {
  return (
    <span className={cn("text-[#0f172a]", className)} style={{ fontFamily: MONO }}>
      {children}
    </span>
  );
}

function BadgeNature({ nature }: { nature: NatureDouaneRef | null }) {
  if (!nature) return <span className="text-[#94a3b8]">—</span>;
  const rusid = nature.code === "RUSID";
  return (
    <span
      className={cn(
        "rounded border px-1.5 py-0.5 text-[11.5px] font-semibold",
        rusid ? "border-[#c7d2fe] bg-[#eef2ff] text-[#3730a3]" : "border-[#bfdccf] bg-[#f0f8f4] text-[#1e6650]",
      )}
    >
      {nature.libelle}
    </span>
  );
}

function LigneSrot({ ligne }: { ligne: LigneSrotRef | null }) {
  if (!ligne) return <span className="text-[#94a3b8]">Non reportée</span>;
  return (
    <span className="inline-flex items-baseline gap-3.5">
      <Mono className="font-semibold text-[#1e6650]">{ligne.code}</Mono>
      <span className="text-[12px] text-[#475569]">{ligne.libelle}</span>
    </span>
  );
}

function OuiNon({ valeur }: { valeur: boolean }) {
  return valeur ? <span className="font-medium text-[#1e6650]">Oui</span> : <span className="text-[#94a3b8]">Non</span>;
}

function configurations(options: OptionsReferentielDouane | undefined) {
  const typesActifs: OptionListe[] = (options?.types ?? [])
    .filter((t) => t.actif)
    .map((t) => ({ valeur: t.code, libelle: t.libelle }));
  const tousTypes: OptionListe[] = (options?.types ?? []).map((t) => ({ valeur: t.code, libelle: t.libelle }));
  const natures: OptionListe[] = (options?.natures ?? []).map((n) => ({ valeur: n.code, libelle: n.libelle }));
  const lignesSrot: OptionListe[] = (options?.lignes_srot ?? []).map((l) => ({
    valeur: l.code,
    libelle: `${l.code} · ${l.libelle}`,
  }));
  const typeParCode = new Map((options?.types ?? []).map((t) => [t.code, t]));
  const libelleNature = (code: string | undefined) =>
    (options?.natures ?? []).find((n) => n.code === code)?.libelle ?? "";

  const filtreNature: FiltreConfig = {
    cle: "nature",
    libelle: "Nature",
    genre: "liste",
    options: natures,
    libelleTous: "Toutes les natures",
  };

  const configTypes: ConfigOnglet<"types", LigneParRessourceDouane> = {
    ressource: "types",
    titre: "Types de comptes",
    unite: { singulier: "type", pluriel: "types" },
    messageVide: "Aucun type ne correspond à la recherche.",
    placeholderRecherche: "Code, libellé ou ligne SROT…",
    colonnes: [
      { cle: "code", titre: "Code", tri: "code", rendu: (t) => <Mono className="font-semibold">{t.code}</Mono> },
      {
        cle: "libelle",
        titre: "Libellé",
        tri: "libelle",
        rendu: (t) => (
          <span className="font-medium">
            {t.libelle}
            <span className="mt-0.5 block text-[11px] font-normal text-[#64748b]">{t.libelle_total}</span>
          </span>
        ),
      },
      { cle: "nature", titre: TITRE_NATURE, tri: "nature", rendu: (t) => <BadgeNature nature={t.nature} /> },
      {
        cle: "bancaire",
        titre: "Bancaire seulement",
        tri: "bancaire",
        aligne: "centre",
        rendu: (t) => <OuiNon valeur={t.bancaire_seulement} />,
      },
      { cle: "ligne_srot", titre: "Ligne SROT", tri: "ligne_srot", rendu: (t) => <LigneSrot ligne={t.ligne_srot} /> },
      {
        cle: "nb_comptes",
        titre: "Nb comptes",
        tri: "nb_comptes",
        aligne: "droite",
        rendu: (t) => <Mono>{t.nb_comptes}</Mono>,
      },
      { cle: "ordre", titre: "Ordre", tri: "ordre", aligne: "droite", rendu: (t) => <Mono>{t.ordre}</Mono> },
      { cle: "statut", titre: "Statut", tri: "statut", aligne: "centre", rendu: (t) => <BadgeStatut actif={t.actif} /> },
    ],
    filtres: [filtreNature, FILTRE_STATUT],
    champs: [
      {
        cle: "code",
        libelle: "Code",
        genre: "texte",
        requis: true,
        mono: true,
        majuscules: true,
        verrouilleEnModification: true,
        placeholder: "ex. DOUANE_A_CREDIT",
        aide: "Majuscules, sans espace. Ne se modifie plus après création.",
      },
      { cle: "ordre", libelle: "Ordre dans le RD Model", genre: "nombre", aide: "Vide = à la suite." },
      { cle: "libelle", libelle: "Libellé", genre: "texte", requis: true, placeholder: "ex. DOUANE A CRÉDIT" },
      {
        cle: "libelle_total",
        libelle: "Libellé du total",
        genre: "texte",
        requis: true,
        placeholder: "ex. Total Douane à Crédit",
        aide: "Ligne de total du bloc dans le RD Model.",
      },
      {
        cle: "nature",
        libelle: TITRE_NATURE,
        genre: "liste",
        requis: true,
        options: natures,
        pleineLargeur: true,
        aide: AIDE_NATURE,
      },
      {
        cle: "ligne_srot",
        libelle: "Ligne SROT",
        genre: "recherche",
        options: lignesSrot,
        placeholder: "Non reportée",
        pleineLargeur: true,
        aide: "Ligne de la Nomenclature SROT recettes où le type est reporté (300 aujourd'hui).",
      },
      {
        cle: "prefixe_controle",
        libelle: "Préfixe de contrôle",
        genre: "texte",
        mono: true,
        placeholder: "ex. 4784-1",
        aide: "Un compte qui commence ainsi, a des opérations et n'est pas référencé est signalé.",
      },
      {
        cle: "bancaire_seulement",
        libelle: "Opérations bancaires seulement (par défaut)",
        genre: "booleen",
        aide: "Valeur proposée aux nouveaux comptes du type.",
      },
      { cle: "actif", libelle: "Actif", genre: "booleen" },
    ],
    titreFormulaire: { creation: "Nouveau type de compte", modification: "Type de compte" },
    cle: (t) => t.code,
    libelleLigne: (t) => `${t.code} · ${t.libelle}`,
    estActif: (t) => t.actif,
    versFormulaire: (t) => ({
      code: t?.code ?? "",
      libelle: t?.libelle ?? "",
      libelle_total: t?.libelle_total ?? "",
      nature: t?.nature?.code ?? "HORS_RUSID",
      ligne_srot: t?.ligne_srot?.code ?? "",
      prefixe_controle: t?.prefixe_controle ?? "",
      bancaire_seulement: t?.bancaire_seulement ? "oui" : "non",
      ordre: t ? String(t.ordre) : "",
      actif: t && !t.actif ? "non" : "oui",
    }),
    versDonnees: (v) => ({
      ...v,
      bancaire_seulement: v.bancaire_seulement === "oui",
      actif: v.actif === "oui",
    }),
    desactivation: "suppression",
    messageDesactivation:
      "Un type inactif n'est plus proposé et ses comptes ne sont plus extraits, sur aucune période.",
    colonnesImport: [
      { cle: "Code", libelle: "Code du type", obligatoire: true, exemple: "DOUANE_A_CREDIT" },
      { cle: "Libellé", libelle: "Libellé du type", obligatoire: true, exemple: "DOUANE A CRÉDIT" },
      { cle: "Libellé du total", libelle: "Ligne de total du RD Model", obligatoire: true, exemple: "Total Douane à Crédit" },
      { cle: "Nature", libelle: "RUSID ou Hors RUSID", obligatoire: true, exemple: "Hors RUSID" },
      { cle: "Bancaire seulement", libelle: "Oui / Non", exemple: "Oui" },
      { cle: "Ligne SROT", libelle: "Code de la ligne SROT", exemple: "300" },
      { cle: "Préfixe de contrôle", libelle: "Début des numéros de compte", exemple: "4784-1" },
      { cle: "Ordre", libelle: "Ordre d'affichage", exemple: "1" },
      { cle: "Statut", libelle: "Actif / Inactif", exemple: "Actif" },
    ],
    nomFichierImport: "recettes-douanes-types.xlsx",
  };

  const configComptes: ConfigOnglet<"comptes", LigneParRessourceDouane> = {
    ressource: "comptes",
    titre: "Comptes",
    unite: { singulier: "compte", pluriel: "comptes" },
    messageVide: "Aucun compte ne correspond à la recherche.",
    placeholderRecherche: "Compte ou libellé…",
    colonnes: [
      {
        cle: "compte",
        titre: "Compte",
        tri: "compte",
        rendu: (c) => <Mono className="font-semibold">{c.compte}</Mono>,
        className: "w-[120px] whitespace-nowrap",
      },
      {
        cle: "libelle",
        titre: "Libellé",
        tri: "libelle",
        rendu: (c) => <span className="font-medium">{c.libelle}</span>,
      },
      { cle: "nature", titre: TITRE_NATURE, tri: "nature", rendu: (c) => <BadgeNature nature={c.nature} /> },
      { cle: "statut", titre: "Statut", tri: "statut", aligne: "centre", rendu: (c) => <BadgeStatut actif={c.actif} /> },
    ],
    filtres: [
      { cle: "type", libelle: "Type", genre: "liste", options: tousTypes, libelleTous: "Tous les types" },
      filtreNature,
      FILTRE_STATUT,
    ],
    champs: [
      {
        cle: "compte",
        libelle: "Compte",
        genre: "texte",
        requis: true,
        mono: true,
        verrouilleEnModification: true,
        placeholder: "9999-999",
        aide: "Ne se modifie plus après création.",
      },
      { cle: "ordre", libelle: "Ordre dans le bloc", genre: "nombre", aide: "Vide = à la suite du type." },
      { cle: "libelle", libelle: "Libellé", genre: "texte", requis: true, pleineLargeur: true },
      {
        cle: "type",
        libelle: "Type",
        genre: "liste",
        requis: true,
        options: typesActifs,
        // Nouveau compte : « bancaire seulement » proposé depuis le type choisi.
        auChangement: (code, _avant, enModification): Record<string, string> => {
          const type = typeParCode.get(code);
          if (enModification || !type) return {};
          return { bancaire_seulement: type.bancaire_seulement ? "oui" : "non" };
        },
      },
      {
        cle: "nature",
        libelle: TITRE_NATURE,
        genre: "lecture",
        valeurDepuis: (v) => libelleNature(typeParCode.get(v.type ?? "")?.nature),
        aide: "Donnée par le type.",
      },
      { cle: "bancaire_seulement", libelle: "Opérations bancaires seulement", genre: "booleen", aide: "Disponibilité B uniquement." },
      { cle: "actif", libelle: "Actif", genre: "booleen" },
    ],
    titreFormulaire: { creation: "Nouveau compte douanier", modification: "Compte douanier" },
    cle: (c) => c.compte,
    libelleLigne: (c) => `${c.compte} · ${c.libelle}`,
    estActif: (c) => c.actif,
    versFormulaire: (c) => ({
      compte: c?.compte ?? "",
      libelle: c?.libelle ?? "",
      type: c?.type?.code ?? "",
      bancaire_seulement: c?.bancaire_seulement ? "oui" : "non",
      ordre: c ? String(c.ordre) : "",
      actif: c && !c.actif ? "non" : "oui",
    }),
    versDonnees: (v) => ({
      compte: v.compte,
      libelle: v.libelle,
      type: v.type,
      ordre: v.ordre,
      bancaire_seulement: v.bancaire_seulement === "oui",
      actif: v.actif === "oui",
    }),
    desactivation: "suppression",
    messageDesactivation:
      "Désactiver un compte l'exclut des extractions de toutes les périodes : il n'a pas de dates de validité.",
    regroupement: {
      cle: (c) => c.type?.code ?? "",
      rendu: (c) => c.type?.libelle ?? "Sans type",
      tris: [null, "type"],
      colonneVerticale: { titre: "Types" },
    },
    colonnesImport: [
      { cle: "Compte", libelle: "Format 9999-999", obligatoire: true, exemple: "4784-101" },
      { cle: "Libellé", libelle: "Libellé du compte", obligatoire: true, exemple: "REC DOUANE A CRD OWENDO" },
      { cle: "Type", libelle: "Code du type", obligatoire: true, exemple: "DOUANE_A_CREDIT" },
      { cle: "Bancaire seulement", libelle: "Oui / Non (vide = valeur du type)", exemple: "Oui" },
      { cle: "Ordre", libelle: "Ordre dans le bloc", exemple: "1" },
      { cle: "Statut", libelle: "Actif / Inactif", exemple: "Actif" },
    ],
    nomFichierImport: "recettes-douanes-comptes.xlsx",
  };

  return { types: configTypes, comptes: configComptes };
}

/**
 * Configuration › Référentiels › Recettes douanes : les types de comptes (blocs du RD Model,
 * nature = mode de récupération dans Oracle) et les comptes qui les alimentent.
 */
export default function ReferentielDouane() {
  const { hasAnyRole } = useAuth();
  const peutModifier = hasAnyRole(["CHEF_SOF"]);
  const [parametres, setParametres] = useSearchParams();
  const ongletUrl = parametres.get("onglet");
  const onglet: RessourceDouane = ONGLETS.some((o) => o.id === ongletUrl) ? (ongletUrl as RessourceDouane) : "types";
  const [demandeCreation, setDemandeCreation] = useState(0);
  const [demandeImport, setDemandeImport] = useState(0);
  const [selectionExport, setSelectionExport] = useState<RessourceDouane[] | null>(null);
  const [exportEnCours, setExportEnCours] = useState(false);
  /** Nombre de lignes de la liste affichée, montré dans l'onglet actif. */
  const [compteur, setCompteur] = useState<TotalListe<RessourceDouane> | null>(null);

  // Évite de rejouer import/création au montage de l'autre onglet.
  useEffect(() => {
    setDemandeCreation(0);
    setDemandeImport(0);
  }, [onglet]);

  const options = useQuery({
    queryKey: clesReferentielDouane.options(),
    queryFn: ({ signal }) => apiReferentielDouane.options(signal),
  });
  const configs = useMemo(() => configurations(options.data), [options.data]);

  const changerOnglet = (id: RessourceDouane) => {
    if (id === onglet) return;
    const suivant = parametresSansListe(parametres, FILTRES_URL);
    suivant.set("onglet", id);
    setParametres(suivant);
  };

  const exporterSelection = async (choisis: RessourceDouane[]) => {
    if (choisis.length === 0) return;
    setExportEnCours(true);
    setSelectionExport(null);
    try {
      const XLSX = await import("xlsx");
      const classeur = XLSX.utils.book_new();
      for (const ressource of choisis) {
        const blob = await apiReferentielDouane.exporter(ressource, { statut: "tous" });
        const buf = await blob.arrayBuffer();
        const source = XLSX.read(buf, { type: "array" });
        const premiere = source.SheetNames[0];
        if (!premiere || !source.Sheets[premiere]) continue;
        XLSX.utils.book_append_sheet(
          classeur,
          source.Sheets[premiere],
          FEUILLE_PAR_RESSOURCE[ressource].slice(0, 31),
        );
      }
      if (classeur.SheetNames.length === 0) {
        toast.error("Aucune feuille à exporter.");
        return;
      }
      const out = XLSX.write(classeur, { type: "array", bookType: "xlsx" }) as ArrayBuffer;
      telechargerBlob(
        new Blob([out], {
          type: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
        }),
        "recettes-douanes.xlsx",
      );
      toast.success(
        choisis.length === 1
          ? `Export « ${FEUILLE_PAR_RESSOURCE[choisis[0]!]} » téléchargé.`
          : `Export de ${choisis.length} feuilles téléchargé.`,
      );
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Export impossible.");
    } finally {
      setExportEnCours(false);
    }
  };

  const barreOnglets = (
    <div className="flex flex-wrap gap-1.5 rounded-lg border border-[#e2e8f0] bg-white p-1.5" role="tablist" aria-label="Recettes douanes">
      {ONGLETS.map((o) => {
        const actif = o.id === onglet;
        return (
          <button
            key={o.id}
            type="button"
            role="tab"
            aria-selected={actif}
            onClick={() => changerOnglet(o.id)}
            className={cn(
              "h-[34px] rounded-md px-3.5 text-[13px] font-semibold transition-colors",
              actif ? "bg-[#1e6650] text-white" : "text-[#334155] hover:bg-[#e3f1ea] hover:text-[#1e6650]",
            )}
          >
            {o.libelle}
            {actif ? <CompteurOnglet ressource={o.id} compteur={compteur} /> : null}
          </button>
        );
      })}
    </div>
  );

  const actions = (
    <>
      <button
        type="button"
        className={BOUTON_HEADER}
        disabled={exportEnCours}
        onClick={() => setSelectionExport([...ONGLETS.map((o) => o.id)])}
      >
        <Download size={16} />
        Exporter
      </button>
      {peutModifier ? (
        <>
          <button
            type="button"
            className={BOUTON_HEADER}
            onClick={() => setDemandeImport(Date.now())}
          >
            <Upload size={16} />
            Importer
          </button>
          <button
            type="button"
            className="inline-flex h-[38px] items-center gap-2 rounded-md px-3.5 text-[13.5px] font-semibold text-white hover:brightness-95"
            style={{ background: SOF_VERT, border: `1px solid ${SOF_VERT}` }}
            onClick={() => setDemandeCreation(Date.now())}
          >
            <Plus size={16} />
            Ajouter
          </button>
        </>
      ) : null}
    </>
  );

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Recettes douanes"
        description="Types de comptes et comptes douaniers. Compte → type → nature (mode de récupération) et ligne SROT."
        actions={actions}
        onglets={barreOnglets}
      />
      <div role="tabpanel">
        {onglet === "types" ? (
          <TableReferentielPagine
            key="types"
            config={configs.types}
            api={API_DOUANE}
            peutModifier={peutModifier}
            masquerActionsGlobales
            onTotal={setCompteur}
            demandeCreation={demandeCreation}
            demandeImport={demandeImport}
          />
        ) : (
          <TableReferentielPagine
            key="comptes"
            config={configs.comptes}
            api={API_DOUANE}
            peutModifier={peutModifier}
            masquerActionsGlobales
            onTotal={setCompteur}
            demandeCreation={demandeCreation}
            demandeImport={demandeImport}
          />
        )}
      </div>

      <DialogExportDouane
        ouvert={selectionExport !== null}
        configs={configs}
        selection={selectionExport ?? []}
        onChange={setSelectionExport}
        onFermer={() => setSelectionExport(null)}
        enCours={exportEnCours}
        onConfirmer={() => {
          if (selectionExport) void exporterSelection(selectionExport);
        }}
      />
    </div>
  );
}

function telechargerBlob(blob: Blob, nom: string) {
  const url = URL.createObjectURL(blob);
  const a = document.createElement("a");
  a.href = url;
  a.download = nom;
  a.click();
  URL.revokeObjectURL(url);
}

function cellulesApercuExport(
  ressource: RessourceDouane,
  ligne: LigneParRessourceDouane[RessourceDouane],
): Record<string, string> {
  const ouiNon = (v: boolean) => (v ? "Oui" : "Non");
  const actifInactif = (v: boolean) => (v ? "Actif" : "Inactif");
  if (ressource === "types") {
    const t = ligne as TypeCompteDouaneRef;
    return {
      Code: t.code,
      Libellé: t.libelle,
      "Libellé du total": t.libelle_total,
      Nature: t.nature?.libelle ?? "",
      "Bancaire seulement": ouiNon(t.bancaire_seulement),
      "Ligne SROT": t.ligne_srot?.code ?? "",
      "Préfixe de contrôle": t.prefixe_controle ?? "",
      Ordre: String(t.ordre),
      Statut: actifInactif(t.actif),
    };
  }
  const c = ligne as CompteDouaneRef;
  return {
    Compte: c.compte,
    Libellé: c.libelle,
    Type: c.type?.code ?? "",
    "Bancaire seulement": ouiNon(c.bancaire_seulement),
    Ordre: String(c.ordre),
    Statut: actifInactif(c.actif),
  };
}

function DialogExportDouane({
  ouvert,
  configs,
  selection,
  onChange,
  onFermer,
  enCours,
  onConfirmer,
}: {
  ouvert: boolean;
  configs: ReturnType<typeof configurations>;
  selection: RessourceDouane[];
  onChange: (s: RessourceDouane[] | null) => void;
  onFermer: () => void;
  enCours: boolean;
  onConfirmer: () => void;
}) {
  const tous = ONGLETS.map((o) => o.id);
  const toutCoche = selection.length === tous.length;
  const feuillesChoisies = useMemo(
    () => ONGLETS.filter((o) => selection.includes(o.id)),
    [selection],
  );
  const [feuilleActive, setFeuilleActive] = useState<RessourceDouane | null>(null);

  useEffect(() => {
    if (!ouvert) {
      setFeuilleActive(null);
      return;
    }
    if (feuillesChoisies.length === 0) {
      setFeuilleActive(null);
      return;
    }
    setFeuilleActive((actuelle) =>
      actuelle && selection.includes(actuelle) ? actuelle : feuillesChoisies[0]!.id,
    );
  }, [ouvert, selection, feuillesChoisies]);

  const basculer = (id: RessourceDouane) => {
    if (selection.includes(id)) {
      onChange(selection.filter((r) => r !== id));
    } else {
      onChange([...selection, id]);
    }
  };

  const feuilleCourante = feuillesChoisies.find((o) => o.id === feuilleActive) ?? feuillesChoisies[0];
  const colonnes = feuilleCourante ? configs[feuilleCourante.id].colonnesImport : [];
  const ressourceApercu = feuilleCourante?.id;

  const apercuExport = useQuery({
    queryKey: [...clesReferentielDouane.liste(ressourceApercu ?? "types", { statut: "tous" }), "apercu-export", 4],
    queryFn: ({ signal }) =>
      apiReferentielDouane.lister(ressourceApercu!, { statut: "tous", page: 1, par_page: 4 }, signal),
    enabled: ouvert && ressourceApercu !== undefined,
  });

  const lignesApercu = useMemo(() => {
    if (!ressourceApercu) return [{}, {}, {}, {}];
    const items = apercuExport.data?.items ?? [];
    const remplies = items.map((ligne) => cellulesApercuExport(ressourceApercu, ligne));
    while (remplies.length < 4) remplies.push({});
    return remplies.slice(0, 4);
  }, [ressourceApercu, apercuExport.data?.items]);

  return (
    <Dialog open={ouvert} onOpenChange={(o) => (!o ? onFermer() : undefined)}>
      <DialogContent className="flex max-h-[calc(100dvh-2rem)] w-auto min-w-[min(560px,calc(100vw-2rem))] max-w-[calc(100vw-2rem)] flex-col gap-0 overflow-hidden p-0 sm:max-w-[calc(100vw-2rem)]">
        <DialogHeader className="shrink-0 gap-1 space-y-0 border-b border-[#e2e8f0] px-5 py-4 text-left">
          <DialogTitle>Exporter · Recettes douanes</DialogTitle>
          <DialogDescription className="text-[12.5px]">
            Un seul fichier Excel : une feuille par case cochée. Aperçu des 4 premières lignes.
          </DialogDescription>
        </DialogHeader>

        <div className="min-h-0 flex-1 space-y-3 overflow-y-auto px-5 py-4">
          <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
            <label className="flex cursor-pointer items-center gap-2 text-[13px] font-semibold text-[#0f172a]">
              <input
                type="checkbox"
                className="size-3.5 accent-[#1e6650]"
                checked={toutCoche}
                onChange={() => onChange(toutCoche ? [] : [...tous])}
              />
              Tout sélectionner
            </label>
            {ONGLETS.map((o) => (
              <label
                key={o.id}
                className="flex cursor-pointer items-center gap-1.5 text-[13px] text-[#334155]"
              >
                <input
                  type="checkbox"
                  className="size-3.5 accent-[#1e6650]"
                  checked={selection.includes(o.id)}
                  onChange={() => basculer(o.id)}
                />
                {o.libelle}
              </label>
            ))}
          </div>

          {feuilleCourante ? (
            <div className="overflow-hidden rounded border border-[#b0b0b0] bg-white">
              <div className="flex items-center gap-2 border-b border-[#d0d0d0] bg-[#f2f2f2] px-3 py-1.5">
                <FileSpreadsheet className="size-3.5 shrink-0 text-[#64748b]" strokeWidth={1.6} />
                <span className="text-[12px] text-[#475569]">recettes-douanes.xlsx</span>
                <span className="text-[11px] text-[#94a3b8]">
                  · ligne 1 = en-têtes · lignes 2–5 = 4 premiers éléments
                </span>
              </div>

              <div className="overflow-x-auto bg-white">
                <table className="w-max min-w-full border-collapse text-left font-[Calibri,Arial,Helvetica,sans-serif] text-[12px]">
                  <thead>
                    <tr className="bg-[#f3f3f3]">
                      <th className="sticky left-0 z-[1] w-9 border border-[#d4d4d4] bg-[#f3f3f3] px-1 py-0.5 text-center text-[10px] font-normal text-[#757575]" />
                      {colonnes.map((c, i) => (
                        <th
                          key={`lettre-${c.cle}`}
                          className="min-w-[96px] border border-[#d4d4d4] px-2 py-0.5 text-center text-[10px] font-normal text-[#757575]"
                        >
                          {String.fromCharCode(65 + i)}
                        </th>
                      ))}
                    </tr>
                    <tr className="bg-[#f3f3f3]">
                      <th className="sticky left-0 z-[1] border border-[#d4d4d4] bg-[#f3f3f3] px-1 py-1 text-center text-[10px] font-normal text-[#757575]">
                        1
                      </th>
                      {colonnes.map((c) => (
                        <th
                          key={`entete-${c.cle}`}
                          className="border border-[#d4d4d4] bg-[#f3f3f3] px-2 py-1 text-[12px] font-semibold text-[#0f172a]"
                          title={c.libelle}
                        >
                          {c.cle}
                          {c.obligatoire ? <span className="text-[#b91c1c]"> *</span> : null}
                        </th>
                      ))}
                    </tr>
                  </thead>
                  <tbody>
                    {lignesApercu.map((ligne, i) => (
                      <tr key={`ligne-${i + 2}`}>
                        <td className="sticky left-0 z-[1] border border-[#d4d4d4] bg-[#f3f3f3] px-1 py-1 text-center text-[10px] text-[#757575]">
                          {i + 2}
                        </td>
                        {colonnes.map((c) => (
                          <td
                            key={`cell-${i}-${c.cle}`}
                            className="border border-[#d4d4d4] bg-white px-2 py-1 text-[12px] text-[#0f172a]"
                          >
                            {ligne[c.cle] || <span className="text-[#cbd5e1]">&nbsp;</span>}
                          </td>
                        ))}
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>

              <div className="flex items-end gap-0 overflow-x-auto border-t border-[#d0d0d0] bg-[#f2f2f2] px-1 pt-1">
                {feuillesChoisies.map((o) => {
                  const active = o.id === (feuilleActive ?? feuilleCourante.id);
                  return (
                    <button
                      key={o.id}
                      type="button"
                      onClick={() => setFeuilleActive(o.id)}
                      className={cn(
                        "relative -mb-px max-w-[160px] truncate rounded-t-sm border px-3 py-1 text-[12px]",
                        active
                          ? "z-[1] border-[#b0b0b0] border-b-white bg-white font-semibold text-[#0f172a]"
                          : "border-transparent bg-[#e8e8e8] text-[#475569] hover:bg-[#eeeeee]",
                      )}
                      title={FEUILLE_PAR_RESSOURCE[o.id]}
                    >
                      {FEUILLE_PAR_RESSOURCE[o.id]}
                    </button>
                  );
                })}
              </div>
            </div>
          ) : (
            <p className="m-0 rounded border border-dashed border-[#d4d4d4] px-3 py-6 text-center text-[13px] text-[#94a3b8]">
              Cochez au moins une feuille pour prévisualiser le format.
            </p>
          )}
        </div>

        <DialogFooter className="shrink-0 gap-2 rounded-none border-t border-[#e2e8f0] bg-transparent px-5 py-3.5 sm:justify-end">
          <button type="button" className={BOUTON_HEADER} onClick={onFermer} disabled={enCours}>
            Annuler
          </button>
          <button
            type="button"
            disabled={enCours || selection.length === 0}
            onClick={onConfirmer}
            className="inline-flex h-[38px] items-center gap-2 rounded-md px-3.5 text-[13.5px] font-semibold text-white hover:brightness-95 disabled:opacity-50"
            style={{ background: SOF_VERT, border: `1px solid ${SOF_VERT}` }}
          >
            Exporter
          </button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
