import { useMemo } from "react";
import { useSearchParams } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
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
  apiReferentielDouane,
  clesReferentielDouane,
  type LigneParRessourceDouane,
  type NatureDouaneRef,
  type OptionsReferentielDouane,
  type RessourceDouane,
} from "@/portails/Sof/api/referentiels/referentielDouane";
import type { LigneSrotRef } from "@/portails/Sof/api/referentiels/referentielPetrole";
import { useAuth } from "@/shared/hooks/use-auth";
import { cn } from "@/shared/lib/utils";

/** Onglets dans l'ordre de configuration : d'abord les types, puis leurs comptes. */
const ONGLETS: Array<{ id: RessourceDouane; libelle: string }> = [
  { id: "types", libelle: "Types de comptes" },
  { id: "comptes", libelle: "Comptes" },
];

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
      { cle: "compte", titre: "Compte", tri: "compte", rendu: (c) => <Mono className="font-semibold">{c.compte}</Mono> },
      { cle: "libelle", titre: "Libellé", tri: "libelle", rendu: (c) => <span className="font-medium">{c.libelle}</span> },
      {
        cle: "type",
        titre: "Type",
        tri: "type",
        rendu: (c) =>
          c.type ? (
            <span className={c.type.actif ? "font-medium text-[#1e6650]" : "text-[#94a3b8]"}>{c.type.libelle}</span>
          ) : (
            <span className="text-[#b45309]">À rattacher</span>
          ),
      },
      { cle: "nature", titre: TITRE_NATURE, tri: "nature", rendu: (c) => <BadgeNature nature={c.nature} /> },
      {
        cle: "bancaire",
        titre: "Bancaire seulement",
        tri: "bancaire",
        aligne: "centre",
        rendu: (c) => <OuiNon valeur={c.bancaire_seulement} />,
      },
      { cle: "ordre", titre: "Ordre", tri: "ordre", aligne: "droite", rendu: (c) => <Mono>{c.ordre}</Mono> },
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
      rendu: (c) => (
        <span className="inline-flex items-baseline gap-2">
          <span>{c.type?.libelle ?? "Sans type (à rattacher)"}</span>
          {c.nature ? <span className="text-[11px] font-normal text-[#64748b]">{c.nature.libelle}</span> : null}
        </span>
      ),
      tris: [null, "type"],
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
          </button>
        );
      })}
    </div>
  );

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Recettes douanes"
        description="Types de comptes et comptes douaniers. Compte → type → nature (mode de récupération) et ligne SROT."
        onglets={barreOnglets}
      />
      <div role="tabpanel">
        {onglet === "types" ? (
          <TableReferentielPagine key="types" config={configs.types} api={API_DOUANE} peutModifier={peutModifier} />
        ) : (
          <TableReferentielPagine key="comptes" config={configs.comptes} api={API_DOUANE} peutModifier={peutModifier} />
        )}
      </div>
    </div>
  );
}
