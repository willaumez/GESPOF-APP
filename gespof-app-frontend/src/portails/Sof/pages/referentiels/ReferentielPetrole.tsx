import { useEffect, useMemo, useRef, useState } from "react";
import { useSearchParams } from "react-router-dom";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Download, FileSpreadsheet, Plus, Upload } from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { CompteurOnglet, type TotalListe } from "@/portails/Sof/components/referentiel/CompteurOnglet";
import {
  BadgeStatut,
  MONO,
  TableReferentielPagine,
  parametresSansListe,
  type ConfigOnglet,
  type FiltreConfig,
  type OptionListe,
} from "@/portails/Sof/components/referentiel/TableReferentielPagine";
import {
  apiReferentielPetrole,
  clesReferentielPetrole,
  type ComptePetroleRef,
  type LigneParRessource,
  type LigneSrotRef,
  type OptionsReferentielPetrole,
  type RessourcePetrole,
  type SocietePetroleRef,
  type SocieteTypePetroleRef,
  type TypeRecettePetroliereRef,
} from "@/portails/Sof/api/referentiels/referentielPetrole";
import {
  lireFeuillesReferentiel,
  normaliserCle,
} from "@/portails/Sof/lib/import-referentiel-fichier";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/shared/components/ui/dialog";
import {
  ZoneDepotFichier,
  type ZoneDepotFichierHandle,
} from "@/portails/Sof/components/ZoneDepotFichier";
import { useAuth } from "@/shared/hooks/use-auth";
import { cn } from "@/shared/lib/utils";

/** Noms de feuilles du modèle `referentiel/recettes-petrolieres.xlsx`. */
const FEUILLE_PAR_RESSOURCE: Record<RessourcePetrole, string> = {
  types: "Types",
  comptes: "Comptes",
  societes: "Sociétés",
  "societes-types": "Sociétés par type",
};

const BOUTON_HEADER =
  "inline-flex h-[38px] items-center gap-2 rounded-md border border-[#cbd5e1] bg-white px-3.5 text-[13.5px] font-semibold text-[#0f172a] hover:brightness-95 disabled:opacity-50";
const SOF_VERT = "#2a7f62";

/** Onglets dans l'ordre de configuration : d'abord les types, puis ce qui s'y rattache. */
const ONGLETS: Array<{ id: RessourcePetrole; libelle: string }> = [
  { id: "types", libelle: "Types de recettes" },
  { id: "comptes", libelle: "Comptes" },
  { id: "societes", libelle: "Sociétés" },
  { id: "societes-types", libelle: "Sociétés par type" },
];

/** Paramètres de filtre de tous les onglets (retirés de l'URL au changement d'onglet). */
const FILTRES_URL = ["type", "statut", "liste_tva", "societe"];

const STATUTS: OptionListe[] = [
  { valeur: "actifs", libelle: "Actifs" },
  { valeur: "inactifs", libelle: "Inactifs" },
  { valeur: "tous", libelle: "Tous" },
];
const FILTRE_STATUT: FiltreConfig = {
  cle: "statut",
  libelle: "Statut",
  genre: "liste",
  options: STATUTS,
  defaut: "actifs",
};

function Mono({
  children,
  className,
}: {
  children: React.ReactNode;
  className?: string;
}) {
  return (
    <span
      className={cn("text-[#0f172a]", className)}
      style={{ fontFamily: MONO }}
    >
      {children}
    </span>
  );
}

/** NIF affiché = matricule concaténé à la clé_NIF (sans doublon si la clé contient déjà le matricule). */
function nifDepuisSociete(matricule: string, cleNif: string | null | undefined): string {
  const cle = (cleNif ?? "").trim();
  if (cle === "") return matricule;
  if (cle.toUpperCase().startsWith(matricule.toUpperCase())) return cle;
  return `${matricule}${cle}`;
}

function LigneSrot({ ligne }: { ligne: LigneSrotRef | null }) {
  if (!ligne) return <span className="text-[#94a3b8]">À confirmer</span>;
  return (
    <span className="inline-flex items-baseline gap-3.5">
      <Mono className="font-semibold text-[#1e6650]">{ligne.code}</Mono>
      <span className="text-[12px] text-[#475569]">{ligne.libelle}</span>
    </span>
  );
}

function ChipsCodes({ codes }: { codes: string[] }) {
  if (codes.length === 0) return <span className="text-[#94a3b8]">—</span>;
  return (
    <span className="flex flex-wrap gap-1">
      {codes.map((c) => (
        <span
          key={c}
          className="rounded border border-[#bfdccf] bg-[#f0f8f4] px-1.5 py-0.5 text-[11.5px] text-[#1e6650]"
          style={{ fontFamily: MONO }}
        >
          {c}
        </span>
      ))}
    </span>
  );
}

/** Type TRANSFERT = comptes de transfert (ex. 1812-201) ; les autres types = comptes de recettes. */
function estTypeTransfert(code: string | null | undefined): boolean {
  return code === "TRANSFERT";
}

function BadgeCompteTransfert({ compact = false }: { compact?: boolean }) {
  return (
    <span className="rounded border border-[#d4a017] bg-[#fff8e6] px-1.5 py-0.5 text-[10px] font-semibold tracking-wide text-[#8a6d1a] uppercase">
      {compact ? "Transfert" : "Compte de transfert"}
    </span>
  );
}

function BandeauType({
  type,
}: {
  type: { code: string; libelle: string } | null;
}) {
  if (!type) return <span>Sans type de recette (à rattacher)</span>;
  if (estTypeTransfert(type.code)) {
    return (
      <span className="inline-flex flex-wrap items-baseline gap-2 text-[#92400e]">
        <span style={{ fontFamily: MONO }}>{type.code}</span>
        <span>{type.libelle}</span>
        <BadgeCompteTransfert />
      </span>
    );
  }
  return (
    <span className="inline-flex items-baseline gap-2">
      <span style={{ fontFamily: MONO }}>{type.code}</span>
      <span>{type.libelle}</span>
    </span>
  );
}

function optionsTypes(
  options: OptionsReferentielPetrole | undefined,
  actifsSeulement = false,
): OptionListe[] {
  return (options?.types ?? [])
    .filter((t) => !actifsSeulement || t.actif)
    .map((t) => ({ valeur: t.code, libelle: `${t.code} · ${t.libelle}` }));
}

function configurations(options: OptionsReferentielPetrole | undefined) {
  const types = optionsTypes(options, true);
  const lignesSrot = (options?.lignes_srot ?? []).map((l) => ({
    valeur: l.code,
    libelle: `${l.code} · ${l.libelle}`,
  }));
  const societes = (options?.societes ?? []).map((s) => ({
    valeur: s.matricule,
    libelle: `${s.matricule} · ${s.nom}`,
  }));
  const filtreType: FiltreConfig = {
    cle: "type",
    libelle: "Type",
    genre: "liste",
    options: types,
    libelleTous: "Tous les types",
  };

  const configTypes: ConfigOnglet<"types"> = {
    ressource: "types",
    titre: "Types de recettes",
    unite: { singulier: "type", pluriel: "types" },
    messageVide: "Aucun type ne correspond à la recherche.",
    placeholderRecherche: "Code, libellé, ligne SROT, code OP BEAC…",
    colonnes: [
      {
        cle: "code",
        titre: "Code",
        tri: "code",
        rendu: (t) =>
          estTypeTransfert(t.code) ? (
            <span className="inline-flex flex-wrap items-center gap-1.5">
              <Mono className="font-semibold text-[#92400e]">{t.code}</Mono>
              <BadgeCompteTransfert compact />
            </span>
          ) : (
            <Mono className="font-semibold">{t.code}</Mono>
          ),
      },
      {
        cle: "libelle",
        titre: "Libellé du bloc",
        tri: "libelle",
        rendu: (t) =>
          estTypeTransfert(t.code) ? (
            <span className="font-medium text-[#92400e]">
              {t.libelle}
              <span className="mt-0.5 block text-[11px] font-normal text-[#a16207]">
                Comptes de transfert · chaque opération est qualifiée
              </span>
            </span>
          ) : (
            <span className="font-medium">{t.libelle}</span>
          ),
      },
      {
        cle: "ligne_srot",
        titre: "Ligne SROT",
        tri: "ligne_srot",
        rendu: (t) => <LigneSrot ligne={t.ligne_srot} />,
      },
      {
        cle: "codes_beac",
        titre: "Codes OP BEAC",
        rendu: (t) => <ChipsCodes codes={t.codes_beac} />,
      },
      {
        cle: "nb_comptes",
        titre: "Nb comptes",
        tri: "nb_comptes",
        aligne: "droite",
        rendu: (t) => <Mono>{t.nb_comptes}</Mono>,
      },
      {
        cle: "nb_societes",
        titre: "Nb sociétés",
        tri: "nb_societes",
        aligne: "droite",
        rendu: (t) => <Mono>{t.nb_societes}</Mono>,
      },
      {
        cle: "ordre",
        titre: "Ordre",
        tri: "ordre",
        aligne: "droite",
        rendu: (t) => <Mono>{t.ordre}</Mono>,
      },
      {
        cle: "statut",
        titre: "Statut",
        tri: "statut",
        aligne: "centre",
        rendu: (t) => <BadgeStatut actif={t.actif} />,
      },
    ],
    filtres: [FILTRE_STATUT],
    champs: [
      {
        cle: "code",
        libelle: "Code",
        genre: "texte",
        requis: true,
        mono: true,
        majuscules: true,
        verrouilleEnModification: true,
        placeholder: "ex. RS",
        aide: "Majuscules, sans espace. Ne se modifie plus après création.",
      },
      {
        cle: "ordre",
        libelle: "Ordre dans le RD Model",
        genre: "nombre",
        aide: "Vide = à la suite.",
      },
      {
        cle: "libelle",
        libelle: "Libellé du bloc",
        genre: "texte",
        requis: true,
        pleineLargeur: true,
        placeholder: "ex. REDEVANCE superficiaire",
      },
      {
        cle: "ligne_srot",
        libelle: "Ligne SROT",
        genre: "recherche",
        options: lignesSrot,
        placeholder: "À confirmer",
        pleineLargeur: true,
        aide: "Vide pour le type TRANSFERT (comptes de transfert à qualifier). Sinon : code ou libellé de la ligne SROT.",
      },
      {
        cle: "codes_beac",
        libelle: "Codes OP BEAC",
        genre: "codes",
        mono: true,
        majuscules: true,
        pleineLargeur: true,
        placeholder: "ex. RSU",
        aide: "Séparés par une virgule ou un espace.",
      },
      { cle: "actif", libelle: "Actif", genre: "booleen" },
    ],
    titreFormulaire: {
      creation: "Nouveau type de recette",
      modification: "Type de recette",
    },
    cle: (t) => t.code,
    libelleLigne: (t) => `${t.code} · ${t.libelle}`,
    estActif: (t) => t.actif,
    versFormulaire: (t) => ({
      code: t?.code ?? "",
      libelle: t?.libelle ?? "",
      ligne_srot: t?.ligne_srot?.code ?? "",
      codes_beac: (t?.codes_beac ?? []).join(", "),
      ordre: t ? String(t.ordre) : "",
      actif: t && !t.actif ? "non" : "oui",
    }),
    versDonnees: (v) => ({
      ...v,
      codes_beac: (v.codes_beac ?? "").split(/[\s,;]+/).filter(Boolean),
      actif: v.actif === "oui",
    }),
    desactivation: "statut",
    classeLigne: (t) =>
      estTypeTransfert(t.code)
        ? "bg-[#fffbeb] hover:bg-[#fef3c7] border-b border-[#f0d78c]"
        : undefined,
    colonnesImport: [
      {
        cle: "Code",
        libelle: "Code du type",
        obligatoire: true,
        exemple: "RS",
      },
      {
        cle: "Libellé du bloc",
        libelle: "Libellé du type",
        obligatoire: true,
        exemple: "REDEVANCE superficiaire",
      },
      { cle: "Ligne SROT", libelle: "Code de la ligne SROT", exemple: "263" },
      { cle: "Ordre", libelle: "Ordre d'affichage", exemple: "3" },
      { cle: "Actif", libelle: "Oui / Non", exemple: "Oui" },
    ],
    nomFichierImport: "recettes-petrolieres.xlsx",
  };

  const configComptes: ConfigOnglet<"comptes"> = {
    ressource: "comptes",
    titre: "Comptes",
    unite: { singulier: "compte", pluriel: "comptes" },
    messageVide: "Aucun compte ne correspond à la recherche.",
    placeholderRecherche: "Compte, nature, fichier, libellé ou type…",
    colonnes: [
      {
        cle: "compte",
        titre: "Compte",
        tri: "compte",
        rendu: (c) =>
          estTypeTransfert(c.type?.code) ? (
            <span className="inline-flex flex-wrap items-center gap-1.5">
              <Mono className="font-semibold text-[#92400e]">{c.compte}</Mono>
              <BadgeCompteTransfert compact />
            </span>
          ) : (
            <Mono>{c.compte}</Mono>
          ),
      },
      {
        cle: "nature",
        titre: "Nature",
        tri: "nature",
        rendu: (c) =>
          c.nature ? (
            <Mono>{c.nature}</Mono>
          ) : (
            <span className="text-[#64748b]">Toutes</span>
          ),
      },
      {
        cle: "fichier",
        titre: "Fichier",
        tri: "fichier",
        rendu: (c) =>
          c.fichier ? (
            <Mono>{c.fichier}</Mono>
          ) : (
            <span className="text-[#94a3b8]">—</span>
          ),
      },
      {
        cle: "libelle",
        titre: "Libellé",
        tri: "libelle",
        rendu: (c) => <span className="font-medium">{c.libelle}</span>,
      },
      {
        cle: "type",
        titre: "Type",
        tri: "type",
        rendu: (c) =>
          c.type ? (
            <span className={estTypeTransfert(c.type.code) ? "font-medium text-[#92400e]" : "font-medium text-[#1e6650]"}>
              {c.type.libelle}
            </span>
          ) : (
            <span className="text-[#b45309]">À rattacher</span>
          ),
      },
      {
        cle: "ligne_srot",
        titre: "Ligne SROT",
        tri: "ligne_srot",
        rendu: (c) => <LigneSrot ligne={c.ligne_srot} />,
      },
      {
        cle: "statut",
        titre: "Statut",
        tri: "statut",
        aligne: "centre",
        rendu: (c) => <BadgeStatut actif={c.actif} />,
      },
    ],
    filtres: [
      {
        cle: "role",
        libelle: "Rôle",
        genre: "liste",
        options: [
          { valeur: "transfert", libelle: "Compte transfert" },
          { valeur: "recette", libelle: "Autre compte" },
        ],
        libelleTous: "Tous les rôles",
      },
      filtreType,
      { ...FILTRE_STATUT, defaut: "actifs" },
    ],
    champs: [
      {
        cle: "compte",
        libelle: "Compte",
        genre: "texte",
        requis: true,
        mono: true,
        placeholder: "9999-999",
      },
      {
        cle: "nature",
        libelle: "Nature",
        genre: "texte",
        mono: true,
        placeholder: "Toutes",
        aide: "Vide = toutes les natures.",
      },
      {
        cle: "fichier",
        libelle: "Fichier",
        genre: "texte",
        mono: true,
        placeholder: "compte-nature",
        aide: "Vide = compte[-nature] calculé automatiquement.",
      },
      {
        cle: "role",
        libelle: "Type de compte",
        genre: "liste",
        requis: true,
        options: [
          { valeur: "recette", libelle: "Autre compte" },
          { valeur: "transfert", libelle: "Compte transfert" },
        ],
        aide: "Compte transfert = à qualifier. Autre compte = type SROT.",
        auChangement: (role, avant): Record<string, string> => {
          if (role === "transfert") return { type: "TRANSFERT" };
          if (estTypeTransfert(avant.type)) return { type: "" };
          return {};
        },
      },
      {
        cle: "libelle",
        libelle: "Libellé",
        genre: "texte",
        requis: true,
        pleineLargeur: true,
      },
      {
        cle: "type",
        libelle: "Type de recette",
        genre: "liste",
        requis: true,
        pleineLargeur: true,
        visibleSi: (v) => v.role === "recette",
        optionsDepuis: () => types.filter((t) => t.valeur !== "TRANSFERT"),
        aide: "Le type donne la ligne SROT du compte.",
      },
    ],
    titreFormulaire: { creation: "Nouveau compte", modification: "Compte" },
    cle: (c) => String(c.id),
    libelleLigne: (c) =>
      `${c.compte} · ${c.nature ? `nature ${c.nature}` : "toutes natures"}`,
    estActif: (c) => c.actif,
    versFormulaire: (c) => ({
      role: c ? (estTypeTransfert(c.type?.code) ? "transfert" : "recette") : "recette",
      compte: c?.compte ?? "",
      nature: c?.nature ?? "",
      fichier: c?.fichier ?? "",
      libelle: c?.libelle ?? "",
      type: c?.type?.code ?? "",
    }),
    versDonnees: (v) => ({
      compte: v.compte,
      nature: v.nature,
      fichier: v.fichier,
      libelle: v.libelle,
      type: v.role === "transfert" ? "TRANSFERT" : v.type,
    }),
    desactivation: "statut",
    classeLigne: (c) =>
      estTypeTransfert(c.type?.code)
        ? "bg-[#fffbeb] hover:bg-[#fef3c7] border-b border-[#f0d78c]"
        : undefined,
    colonnesImport: [
      {
        cle: "Compte",
        libelle: "Format 9999-999",
        obligatoire: true,
        exemple: "4783-1",
      },
      { cle: "Nature", libelle: "Vide ou « Toutes » = toutes", exemple: "6" },
      {
        cle: "Fichier",
        libelle: "Clé fichier (vide = compte-nature)",
        exemple: "4783-1-6",
      },
      {
        cle: "Libellé",
        libelle: "Libellé du compte",
        obligatoire: true,
        exemple: "Redevance Superficiaire",
      },
      {
        cle: "Type",
        libelle: "Code du type",
        obligatoire: true,
        exemple: "RS",
      },
      { cle: "Actif", libelle: "Oui / Non", exemple: "Oui" },
    ],
    nomFichierImport: "recettes-petrolieres.xlsx",
  };

  const configSocietes: ConfigOnglet<"societes"> = {
    ressource: "societes",
    titre: "Sociétés",
    unite: { singulier: "société", pluriel: "sociétés" },
    messageVide: "Aucune société ne correspond à la recherche.",
    placeholderRecherche: "Matricule, clé_NIF ou nom…",
    colonnes: [
      {
        cle: "matricule",
        titre: "Matricule",
        tri: "matricule",
        rendu: (s) => <Mono className="font-semibold">{s.matricule}</Mono>,
      },
      {
        cle: "nif",
        titre: "clé_NIF",
        tri: "nif",
        rendu: (s) =>
          s.nif ? (
            <Mono>{s.nif}</Mono>
          ) : (
            <span className="text-[#94a3b8]">—</span>
          ),
      },
      {
        cle: "nom",
        titre: "Nom",
        tri: "nom",
        rendu: (s) => <span className="font-medium">{s.nom}</span>,
      },
      {
        cle: "principale",
        titre: "Rattachée à",
        tri: "principale",
        rendu: (s) =>
          s.societe_principale ? (
            <span className="inline-flex items-baseline gap-2.5">
              <Mono>{s.societe_principale.matricule}</Mono>
              <span className="text-[#475569]">{s.societe_principale.nom}</span>
            </span>
          ) : (
            <span className="text-[#94a3b8]">—</span>
          ),
      },
      {
        cle: "types_payes",
        titre: "Types payés",
        tri: "nb_types",
        aligne: "centre",
        rendu: (s) => (
          <span
            className="cursor-help rounded bg-[#e3f1ea] px-1.5 py-0.5 text-[12px] font-semibold text-[#1e6650]"
            style={{ fontFamily: MONO }}
            title={
              s.types_payes.length > 0
                ? s.types_payes
                    .map((t) => `${t.code} · ${t.libelle}`)
                    .join("\n")
                : "Aucun type"
            }
          >
            {s.nb_types}
          </span>
        ),
      },
      {
        cle: "liste_tva",
        titre: "Liste TVA",
        tri: "liste_tva",
        aligne: "centre",
        rendu: (s) => (s.liste_tva ? "Oui" : "Non"),
      },
      {
        cle: "statut",
        titre: "Statut",
        tri: "statut",
        aligne: "centre",
        rendu: (s) => <BadgeStatut actif={s.actif} />,
      },
    ],
    filtres: [
      FILTRE_STATUT,
      {
        cle: "liste_tva",
        libelle: "Liste TVA",
        genre: "liste",
        libelleTous: "Toutes",
        options: [
          { valeur: "oui", libelle: "Oui" },
          { valeur: "non", libelle: "Non" },
        ],
      },
      {
        cle: "type",
        libelle: "Type payé",
        genre: "liste",
        options: types,
        libelleTous: "Tous les types",
      },
    ],
    champs: [
      {
        cle: "matricule",
        libelle: "Matricule",
        genre: "texte",
        requis: true,
        mono: true,
        verrouilleEnModification: true,
      },
      {
        cle: "nif",
        libelle: "clé_NIF",
        genre: "texte",
        mono: true,
        majuscules: true,
        placeholder: "ex. 790335E",
      },
      {
        cle: "nom",
        libelle: "Nom",
        genre: "texte",
        requis: true,
        pleineLargeur: true,
      },
      {
        cle: "societe_principale",
        libelle: "Rattachée à (société principale)",
        genre: "liste",
        options: societes,
        placeholder: "Aucune",
        pleineLargeur: true,
        aide: "Ex. second matricule d'une même société.",
      },
      { cle: "liste_tva", libelle: "Liste TVA", genre: "booleen" },
      { cle: "actif", libelle: "Active", genre: "booleen" },
    ],
    titreFormulaire: { creation: "Nouvelle société", modification: "Société" },
    cle: (s) => s.matricule,
    libelleLigne: (s) => `${s.matricule} · ${s.nom}`,
    estActif: (s) => s.actif,
    versFormulaire: (s) => ({
      nif: s?.nif ?? "",
      matricule: s?.matricule ?? "",
      nom: s?.nom ?? "",
      societe_principale: s?.societe_principale?.matricule ?? "",
      liste_tva: s?.liste_tva ? "oui" : "non",
      actif: s && !s.actif ? "non" : "oui",
    }),
    versDonnees: (v) => ({
      ...v,
      liste_tva: v.liste_tva === "oui",
      actif: v.actif === "oui",
    }),
    desactivation: "statut",
    colonnesImport: [
      { cle: "Matricule", libelle: "Matricule", obligatoire: true, exemple: "790335" },
      { cle: "Clé NIF", libelle: "Suffixe / clé NIF", exemple: "E" },
      { cle: "NIF", libelle: "NIF complet (optionnel)", exemple: "790335E" },
      {
        cle: "Nom",
        libelle: "Nom de la société",
        obligatoire: true,
        exemple: "TOTAL GABON",
      },
      {
        cle: "Société principale",
        libelle: "Matricule de la société principale",
        exemple: "",
      },
      { cle: "Liste TVA", libelle: "Oui / Non", exemple: "Oui" },
      { cle: "Actif", libelle: "Oui / Non", exemple: "Oui" },
    ],
    nomFichierImport: "recettes-petrolieres.xlsx",
  };

  const configSocietesTypes: ConfigOnglet<"societes-types"> = {
    ressource: "societes-types",
    titre: "Sociétés par type",
    unite: { singulier: "ligne", pluriel: "lignes" },
    messageVide: "Aucune ligne ne correspond à la recherche.",
    placeholderRecherche: "NIF, matricule, nom ou libellé…",
    colonnes: [
      {
        cle: "nif",
        titre: "NIF",
        tri: "nif",
        rendu: (l) => (
          <Mono className="font-semibold">
            {nifDepuisSociete(l.societe.matricule, l.societe.nif)}
          </Mono>
        ),
      },
      {
        cle: "societe",
        titre: "Société",
        tri: "societe",
        rendu: (l) => <span className="font-medium">{l.societe.nom}</span>,
      },
      {
        cle: "ordre",
        titre: "Ordre",
        tri: "ordre",
        aligne: "droite",
        rendu: (l) => <Mono>{l.ordre}</Mono>,
      },
      {
        cle: "statut",
        titre: "Statut",
        tri: "statut",
        aligne: "centre",
        rendu: (l) => <BadgeStatut actif={l.actif} />,
      },
    ],
    filtres: [
      filtreType,
      {
        cle: "societe",
        libelle: "Société",
        genre: "liste",
        options: societes,
        libelleTous: "Toutes",
      },
      FILTRE_STATUT,
    ],
    champs: [
      {
        cle: "type",
        libelle: "Type de recette",
        genre: "liste",
        requis: true,
        options: types,
        pleineLargeur: true,
      },
      {
        cle: "societe",
        libelle: "Société",
        genre: "recherche",
        requis: true,
        mono: true,
        options: societes,
        pleineLargeur: true,
        placeholder: "Matricule ou nom",
        aide: "Tapez un matricule ou un nom puis choisissez dans la liste.",
      },
      {
        cle: "ordre",
        libelle: "Ordre dans le bloc",
        genre: "nombre",
        aide: "Vide = à la suite.",
      },
    ],
    titreFormulaire: {
      creation: "Nouvelle ligne de bloc",
      modification: "Ligne de bloc",
    },
    cle: (l) => String(l.id),
    libelleLigne: (l) => `${l.type.code} · ${l.societe.nom}`,
    estActif: (l) => l.actif,
    versFormulaire: (l) => ({
      type: l?.type.code ?? "",
      societe: l?.societe.matricule ?? "",
      ordre: l ? String(l.ordre) : "",
    }),
    desactivation: "statut",
    regroupement: {
      cle: (l) => l.type.code,
      rendu: (l) => <BandeauType type={l.type} />,
      tris: [null, "type"],
    },
    colonnesImport: [
      {
        cle: "Type",
        libelle: "Code du type",
        obligatoire: true,
        exemple: "RS",
      },
      { cle: "Ordre", libelle: "Ordre dans le type", exemple: "5" },
      {
        cle: "Matricule",
        libelle: "Matricule de la société",
        obligatoire: true,
        exemple: "774715",
      },
      { cle: "Actif", libelle: "Oui / Non", exemple: "Oui" },
    ],
    nomFichierImport: "recettes-petrolieres.xlsx",
  };

  return {
    types: configTypes,
    comptes: configComptes,
    societes: configSocietes,
    "societes-types": configSocietesTypes,
  } as const;
}

function telechargerBlob(blob: Blob, nom: string) {
  const url = URL.createObjectURL(blob);
  const a = document.createElement("a");
  a.href = url;
  a.download = nom;
  a.click();
  URL.revokeObjectURL(url);
}

/** Cellules d'aperçu export (mêmes en-têtes que le modèle d'import). */
function cellulesApercuExport(
  ressource: RessourcePetrole,
  ligne: LigneParRessource[RessourcePetrole],
): Record<string, string> {
  const ouiNon = (v: boolean) => (v ? "Oui" : "Non");
  switch (ressource) {
    case "types": {
      const t = ligne as TypeRecettePetroliereRef;
      return {
        Code: t.code,
        "Libellé du bloc": t.libelle,
        "Ligne SROT": t.ligne_srot?.code ?? "",
        Ordre: String(t.ordre),
        Actif: ouiNon(t.actif),
      };
    }
    case "comptes": {
      const c = ligne as ComptePetroleRef;
      return {
        Type: c.type?.code ?? "",
        Compte: c.compte,
        Nature: c.nature ?? "Toutes",
        Libellé: c.libelle,
        Actif: ouiNon(c.actif),
      };
    }
    case "societes": {
      const s = ligne as SocietePetroleRef;
      return {
        Matricule: s.matricule,
        "Clé NIF": s.nif ?? "",
        NIF: s.nif ? nifDepuisSociete(s.matricule, s.nif) : "",
        Nom: s.nom,
        "Société principale": s.societe_principale?.matricule ?? "",
        "Liste TVA": ouiNon(s.liste_tva),
        Actif: ouiNon(s.actif),
      };
    }
    case "societes-types": {
      const l = ligne as SocieteTypePetroleRef;
      return {
        Type: l.type.code,
        Ordre: String(l.ordre),
        Matricule: l.societe.matricule,
        Actif: ouiNon(l.actif),
      };
    }
  }
}

/**
 * Configuration › Référentiels › Recettes pétrolières : les types de recettes (blocs du RD Model),
 * les comptes qui les alimentent, les sociétés et les sociétés de chaque bloc.
 */
export default function ReferentielPetrole() {
  const { hasAnyRole } = useAuth();
  const peutModifier = hasAnyRole(["CHEF_SOF"]);
  const queryClient = useQueryClient();
  const [parametres, setParametres] = useSearchParams();
  const ongletUrl = parametres.get("onglet");
  const onglet: RessourcePetrole = ONGLETS.some((o) => o.id === ongletUrl)
    ? (ongletUrl as RessourcePetrole)
    : "types";

  const options = useQuery({
    queryKey: clesReferentielPetrole.options(),
    queryFn: ({ signal }) => apiReferentielPetrole.options(signal),
  });
  const configs = useMemo(() => configurations(options.data), [options.data]);

  const [selectionExport, setSelectionExport] = useState<RessourcePetrole[] | null>(null);
  const [selectionImport, setSelectionImport] = useState<RessourcePetrole[] | null>(null);
  const [exportEnCours, setExportEnCours] = useState(false);
  /** Nombre de lignes de la liste affichée, montré dans l'onglet actif. */
  const [compteur, setCompteur] = useState<TotalListe<RessourcePetrole> | null>(null);
  const [importEnCours, setImportEnCours] = useState(false);
  const [demandeCreation, setDemandeCreation] = useState<{
    ressource: RessourcePetrole;
    tick: number;
  } | null>(null);
  const tickCreation = (ressource: RessourcePetrole) =>
    demandeCreation?.ressource === ressource ? demandeCreation.tick : 0;

  const changerOnglet = (id: RessourcePetrole) => {
    if (id === onglet) return;
    const suivant = parametresSansListe(parametres, FILTRES_URL);
    suivant.set("onglet", id);
    setParametres(suivant);
  };

  const exporterSelection = async (choisis: RessourcePetrole[]) => {
    if (choisis.length === 0) return;
    setExportEnCours(true);
    setSelectionExport(null);
    try {
      const XLSX = await import("xlsx");
      const classeur = XLSX.utils.book_new();
      for (const ressource of choisis) {
        const blob = await apiReferentielPetrole.exporter(ressource, { statut: "tous" });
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
        "recettes-petrolieres.xlsx",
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

  const importerFichier = async (fichier: File, choisis: RessourcePetrole[]) => {
    setImportEnCours(true);
    try {
      const feuilles = await lireFeuillesReferentiel(fichier);
      let crees = 0;
      let modifies = 0;
      let ignores = 0;
      const manquantes: string[] = [];
      for (const ressource of choisis) {
        const cleFeuille = normaliserCle(FEUILLE_PAR_RESSOURCE[ressource]);
        const lignes =
          feuilles[cleFeuille] ??
          // Repli : une seule feuille CSV / classeur mono-feuille pour une seule ressource.
          (choisis.length === 1 ? Object.values(feuilles)[0] : undefined);
        if (!lignes || lignes.length === 0) {
          manquantes.push(FEUILLE_PAR_RESSOURCE[ressource]);
          continue;
        }
        const resultat = await apiReferentielPetrole.importer(ressource, lignes);
        crees += resultat.crees;
        modifies += resultat.modifies;
        ignores += resultat.ignores;
      }
      await queryClient.invalidateQueries({ queryKey: clesReferentielPetrole.racine });
      const message = `${crees} créé(s), ${modifies} modifié(s)`;
      if (ignores > 0 || manquantes.length > 0) {
        toast.warning(
          [
            message,
            ignores > 0 ? `${ignores} ligne(s) ignorée(s)` : null,
            manquantes.length > 0
              ? `feuille(s) absente(s) : ${manquantes.join(", ")}`
              : null,
          ]
            .filter(Boolean)
            .join(" — "),
        );
      } else {
        toast.success(`Import terminé : ${message}.`);
      }
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Import impossible.");
    } finally {
      setImportEnCours(false);
    }
  };

  const barreOnglets = (
    <div
      className="flex flex-wrap gap-1.5 rounded-lg border border-[#e2e8f0] bg-white p-1.5"
      role="tablist"
      aria-label="Recettes pétrolières"
    >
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
              actif
                ? "bg-[#1e6650] text-white"
                : "text-[#334155] hover:bg-[#e3f1ea] hover:text-[#1e6650]",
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
            disabled={importEnCours}
            onClick={() => setSelectionImport([...ONGLETS.map((o) => o.id)])}
          >
            <Upload size={16} />
            Importer
          </button>
          <button
            type="button"
            className="inline-flex h-[38px] items-center gap-2 rounded-md px-3.5 text-[13.5px] font-semibold text-white hover:brightness-95"
            style={{ background: SOF_VERT, border: `1px solid ${SOF_VERT}` }}
            onClick={() => setDemandeCreation({ ressource: onglet, tick: Date.now() })}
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
        title="Recettes pétrolières"
        description="Types, comptes, sociétés et rattachements. Compte × nature → type → ligne SROT."
        actions={actions}
        onglets={barreOnglets}
      />
      <div role="tabpanel">
        {onglet === "types" ? (
          <TableReferentielPagine
            key="types"
            config={configs.types}
            peutModifier={peutModifier}
            masquerActionsGlobales
            onTotal={setCompteur}
            demandeCreation={tickCreation("types")}
          />
        ) : onglet === "comptes" ? (
          <TableReferentielPagine
            key="comptes"
            config={configs.comptes}
            peutModifier={peutModifier}
            masquerActionsGlobales
            onTotal={setCompteur}
            demandeCreation={tickCreation("comptes")}
          />
        ) : onglet === "societes" ? (
          <TableReferentielPagine
            key="societes"
            config={configs.societes}
            peutModifier={peutModifier}
            masquerActionsGlobales
            onTotal={setCompteur}
            demandeCreation={tickCreation("societes")}
          />
        ) : (
          <TableReferentielPagine
            key="societes-types"
            config={configs["societes-types"]}
            peutModifier={peutModifier}
            masquerActionsGlobales
            onTotal={setCompteur}
            demandeCreation={tickCreation("societes-types")}
          />
        )}
      </div>

      <DialogSelectionRessources
        mode="export"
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

      <DialogSelectionRessources
        mode="import"
        ouvert={selectionImport !== null}
        configs={configs}
        selection={selectionImport ?? []}
        onChange={setSelectionImport}
        onFermer={() => setSelectionImport(null)}
        enCours={importEnCours}
        onConfirmer={() => undefined}
        onFichier={(fichier) => {
          const choisis = selectionImport;
          setSelectionImport(null);
          if (fichier && choisis && choisis.length > 0) {
            void importerFichier(fichier, choisis);
          }
        }}
      />
    </div>
  );
}

function DialogSelectionRessources({
  mode,
  ouvert,
  configs,
  selection,
  onChange,
  onFermer,
  enCours,
  onConfirmer,
  onFichier,
}: {
  mode: "import" | "export";
  ouvert: boolean;
  configs: ReturnType<typeof configurations>;
  selection: RessourcePetrole[];
  onChange: (s: RessourcePetrole[] | null) => void;
  onFermer: () => void;
  enCours: boolean;
  onConfirmer: () => void;
  /** Import : fichier déposé ou choisi (ferme le dialogue côté parent). */
  onFichier?: (fichier: File) => void;
}) {
  const tous = ONGLETS.map((o) => o.id);
  const toutCoche = selection.length === tous.length;
  const estImport = mode === "import";
  const depotRef = useRef<ZoneDepotFichierHandle>(null);
  const feuillesChoisies = useMemo(
    () => ONGLETS.filter((o) => selection.includes(o.id)),
    [selection],
  );
  const [feuilleActive, setFeuilleActive] = useState<RessourcePetrole | null>(null);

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

  const basculer = (id: RessourcePetrole) => {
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
    queryKey: [...clesReferentielPetrole.ressource(ressourceApercu ?? "types"), "apercu-export", 4],
    queryFn: ({ signal }) =>
      apiReferentielPetrole.lister(ressourceApercu!, { statut: "tous", page: 1, par_page: 4 }, signal),
    enabled: ouvert && !estImport && ressourceApercu !== undefined,
  });

  const lignesApercu = useMemo(() => {
    if (estImport || !ressourceApercu) {
      // Import : une ligne d'exemple, puis 3 lignes vides (total 4 lignes de données sous les en-têtes).
      return [
        Object.fromEntries(colonnes.map((c) => [c.cle, c.exemple ?? ""])),
        {},
        {},
        {},
      ];
    }
    const items = apercuExport.data?.items ?? [];
    const remplies = items.map((ligne) => cellulesApercuExport(ressourceApercu, ligne));
    while (remplies.length < 4) remplies.push({});
    return remplies.slice(0, 4);
  }, [estImport, ressourceApercu, colonnes, apercuExport.data?.items]);

  return (
    <Dialog open={ouvert} onOpenChange={(o) => (!o ? onFermer() : undefined)}>
      <DialogContent className="flex max-h-[calc(100dvh-2rem)] w-auto min-w-[min(560px,calc(100vw-2rem))] max-w-[calc(100vw-2rem)] flex-col gap-0 overflow-hidden p-0 sm:max-w-[calc(100vw-2rem)]">
        <DialogHeader className="shrink-0 gap-1 space-y-0 border-b border-[#e2e8f0] px-5 py-4 text-left">
          <DialogTitle>{estImport ? "Importer" : "Exporter"} · Recettes pétrolières</DialogTitle>
          <DialogDescription className="text-[12.5px]">
            {estImport
              ? "Un seul fichier Excel : chaque case cochée est une feuille du classeur (nom exact ci-dessous)."
              : "Un seul fichier Excel : une feuille par case cochée. Aperçu des 4 premières lignes."}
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
                <span className="text-[12px] text-[#475569]">recettes-petrolieres.xlsx</span>
                <span className="text-[11px] text-[#94a3b8]">
                  {estImport
                    ? "· ligne 1 = en-têtes · ligne 2 = exemple"
                    : "· ligne 1 = en-têtes · lignes 2–5 = 4 premiers éléments"}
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

              {/* Onglets de feuilles façon Excel */}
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

          {estImport && selection.length > 0 && onFichier ? (
            <ZoneDepotFichier
              ref={depotRef}
              disabled={enCours}
              ariaLabel="Déposer le fichier recettes pétrolières"
              onFichier={onFichier}
            />
          ) : null}
        </div>

        <DialogFooter className="shrink-0 gap-2 rounded-none border-t border-[#e2e8f0] bg-transparent px-5 py-3.5 sm:justify-end">
          <button type="button" className={BOUTON_HEADER} onClick={onFermer} disabled={enCours}>
            Annuler
          </button>
          <button
            type="button"
            disabled={enCours || selection.length === 0}
            onClick={() => {
              if (estImport) depotRef.current?.ouvrir();
              else onConfirmer();
            }}
            className="inline-flex h-[38px] items-center gap-2 rounded-md px-3.5 text-[13.5px] font-semibold text-white hover:brightness-95 disabled:opacity-50"
            style={{ background: SOF_VERT, border: `1px solid ${SOF_VERT}` }}
          >
            {estImport ? "Choisir un fichier…" : "Exporter"}
          </button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
