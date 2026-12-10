import { Fragment, useCallback, useEffect, useMemo, useRef, useState } from "react";
import { useQueryClient } from "@tanstack/react-query";
import { Loader2, Plus, Search, Upload, X } from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofChargement } from "@/portails/Sof/components/SofTableChargement";
import { DialogImportReferentiel } from "@/portails/Sof/components/DialogImportReferentiel";
import { ENDPOINTS_REFERENTIELS } from "@/portails/Sof/api/referentiels/endpoints";
import { invaliderCompletudeReferentiels } from "@/portails/Sof/api/referentiels/queries";
import {
  apercuImportComptesExtraction,
  validerImportComptesExtraction,
} from "@/portails/Sof/api/referentiels/referentiel";
import {
  lignesVersCsv,
  type LigneImport,
} from "@/portails/Sof/lib/import-referentiel-fichier";
import { requeteApi } from "@/shared/lib/api";
import { useAuth } from "@/shared/hooks/use-auth";
import { cn } from "@/shared/lib/utils";

const COLS_IMPORT_COMPTES = [
  "id",
  "famille",
  "compte",
  "nature",
  "libelle",
  "type",
  "code_srot",
  "bancaire_seulement",
  "regroupement",
  "actif",
  "ordre",
  "valide_du",
  "valide_au",
  "fichier",
  "feuille",
] as const;

type Famille =
  | "DOUANE"
  | "PETROLE"
  | "TVA"
  | "AVANCES"
  | "CREDITS_DELEGUES"
  | "RECETTES_FISCALES"
  | "MOUVEMENTS_FONDS"
  | "FICHES_COMPTES"
  | "DEVERSEMENTS"
  | "CODES_BEAC";

type CompteExtraction = {
  id: number;
  famille: string;
  famille_libelle?: string;
  compte: string;
  nature: string | null;
  libelle: string;
  type: string | null;
  code_srot: string | null;
  bancaire_seulement: boolean;
  regroupement: string | null;
  actif: boolean;
  ordre: number;
  valide_du?: string | null;
  valide_au?: string | null;
  fichier?: string | null;
  feuille?: string | null;
  cree_le?: string | null;
  modifie_le?: string | null;
  nb_lots?: number;
};

type CodeBeac = { code: string; type: string; libelle: string | null };

type GroupeComptes = {
  type: string;
  comptes: CompteExtraction[];
};

type FormCompte = {
  famille: string;
  compte: string;
  nature: string;
  libelle: string;
  type: string;
  code_srot: string;
  bancaire_seulement: boolean;
  regroupement: string;
  actif: boolean;
  ordre: string;
  valide_du: string;
  valide_au: string;
  fichier: string;
  feuille: string;
};

const SOF_VERT = "#2a7f62";
const MONO = '"IBM Plex Mono", ui-monospace, monospace';

const champCls =
  "h-[34px] rounded-md border border-[#cbd5e1] bg-white px-2.5 text-[13px] text-[#0f172a] outline-none";

const ONGLET: Array<{ id: Famille; label: string }> = [
  { id: "DOUANE", label: "Douanes" },
  { id: "PETROLE", label: "Pétrole" },
  { id: "TVA", label: "TVA" },
  { id: "AVANCES", label: "Avances" },
  { id: "CREDITS_DELEGUES", label: "Crédits délégués" },
  { id: "RECETTES_FISCALES", label: "Recettes fiscales" },
  { id: "MOUVEMENTS_FONDS", label: "Mouvements de fonds" },
  { id: "FICHES_COMPTES", label: "Fiches de comptes" },
  { id: "DEVERSEMENTS", label: "Déversements" },
  { id: "CODES_BEAC", label: "Codes BEAC" },
];

const FAMILLES_EDITABLES = ONGLET.filter((o) => o.id !== "CODES_BEAC");

const ORDRE_TYPES_DOUANE = [
  "DOUANE A CRÉDIT",
  "DOUANE AU COMPTANT",
  "DOUANE MANUELLE",
  "RUSID",
  "COMPTE DE TRANSFERT",
] as const;

const TYPES_PETROLE = [
  "IS",
  "Dividendes",
  "RMP",
  "Redevance Superficiaire",
  "Profit Oil",
  "Discount et Boni",
  "PIPES",
  "Transferts",
] as const;

const TYPE_NOUVEAU = "__nouveau__";

function typesConnusPourFamille(famille: string): readonly string[] {
  if (famille === "DOUANE") return ORDRE_TYPES_DOUANE;
  if (famille === "PETROLE") return TYPES_PETROLE;
  return [];
}

function typeDepuisCompteDouane(
  compte: string,
  typeBrut: string | null,
): string {
  if (compte.startsWith("4784-1")) return "DOUANE A CRÉDIT";
  if (compte.startsWith("4784-2")) return "DOUANE AU COMPTANT";
  if (compte.startsWith("4784-3")) return "DOUANE MANUELLE";
  if (compte === "4663-218") return "RUSID";
  if (compte.startsWith("1812")) return "COMPTE DE TRANSFERT";
  const t = (typeBrut ?? "").trim().toUpperCase();
  if (t.includes("CREDIT") || t.includes("CRÉDIT")) return "DOUANE A CRÉDIT";
  if (t.includes("COMPTANT")) return "DOUANE AU COMPTANT";
  if (t.includes("MANUELLE")) return "DOUANE MANUELLE";
  if (t.includes("RUSID")) return "RUSID";
  if (t.includes("TRANSFERT")) return "COMPTE DE TRANSFERT";
  return t || "AUTRES";
}

/** Libellé de séparateur de section (pas un total calculé). */
function libelleSeparateurGroupe(type: string): string {
  switch (type) {
    case "DOUANE A CRÉDIT":
      return "Douane à Crédit";
    case "DOUANE AU COMPTANT":
      return "Douane au Comptant";
    case "DOUANE MANUELLE":
      return "Douane Manuelle";
    case "RUSID":
      return "RUSID";
    case "COMPTE DE TRANSFERT":
      return "Compte de Transfert";
    default:
      return type;
  }
}

/** Affichage vertical complet (comme DOUANE MANUELLE) : coupe sur espace / underscore. */
function libelleTypeVertical(type: string): string {
  return type.trim().replace(/[_\s]+/g, "\n");
}

function grouperDouanes(comptes: CompteExtraction[]): GroupeComptes[] {
  const map = new Map<string, CompteExtraction[]>();
  for (const c of comptes) {
    const type = typeDepuisCompteDouane(c.compte, c.type);
    const liste = map.get(type) ?? [];
    liste.push(c);
    map.set(type, liste);
  }
  const groupes: GroupeComptes[] = [];
  for (const type of ORDRE_TYPES_DOUANE) {
    const liste = map.get(type);
    if (liste && liste.length > 0) {
      groupes.push({
        type,
        comptes: [...liste].sort(
          (a, b) => a.ordre - b.ordre || a.compte.localeCompare(b.compte),
        ),
      });
      map.delete(type);
    }
  }
  for (const [type, liste] of map) {
    groupes.push({
      type,
      comptes: [...liste].sort(
        (a, b) => a.ordre - b.ordre || a.compte.localeCompare(b.compte),
      ),
    });
  }
  return groupes;
}

function grouperParType(comptes: CompteExtraction[]): GroupeComptes[] {
  const map = new Map<string, CompteExtraction[]>();
  for (const c of comptes) {
    const type = (c.type ?? "").trim() || "Sans type";
    const liste = map.get(type) ?? [];
    liste.push(c);
    map.set(type, liste);
  }
  return [...map.entries()].map(([type, liste]) => ({
    type,
    comptes: [...liste].sort(
      (a, b) => a.ordre - b.ordre || a.compte.localeCompare(b.compte),
    ),
  }));
}

function formDepuisCompte(c: CompteExtraction): FormCompte {
  return {
    famille: c.famille,
    compte: c.compte,
    nature: c.nature ?? "",
    libelle: c.libelle,
    type: c.type ?? "",
    code_srot: c.code_srot ?? "",
    bancaire_seulement: c.bancaire_seulement,
    regroupement: c.regroupement ?? "",
    actif: c.actif,
    ordre: String(c.ordre ?? 0),
    valide_du: c.valide_du ?? "",
    valide_au: c.valide_au ?? "",
    fichier: c.fichier ?? "",
    feuille: c.feuille ?? "",
  };
}

function formNouveau(famille: string): FormCompte {
  return {
    famille,
    compte: "",
    nature: "",
    libelle: "",
    type: "",
    code_srot: "",
    bancaire_seulement: false,
    regroupement: "",
    actif: true,
    ordre: "0",
    valide_du: "",
    valide_au: "",
    fichier: "",
    feuille: "",
  };
}

function formaterDateIso(iso: string | null | undefined): string {
  if (!iso) return "—";
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return iso;
  return d.toLocaleString("fr-FR", {
    day: "2-digit",
    month: "2-digit",
    year: "numeric",
    hour: "2-digit",
    minute: "2-digit",
  });
}

function ChampLecture({
  label,
  value,
  mono,
}: {
  label: string;
  value: string;
  mono?: boolean;
}) {
  return (
    <div className="flex flex-col gap-1">
      <span className="text-[11px] font-semibold tracking-[0.06em] text-[#64748b] uppercase">
        {label}
      </span>
      <span
        className="min-h-[34px] rounded-md border border-[#e2e8f0] bg-[#f8fafc] px-2.5 py-2 text-[13px] text-[#0f172a]"
        style={mono ? { fontFamily: MONO } : undefined}
      >
        {value || "—"}
      </span>
    </div>
  );
}

export default function ComptesExtraction() {
  const { hasRole } = useAuth();
  const queryClient = useQueryClient();
  const estChef = hasRole("CHEF_SOF");
  const [onglet, setOnglet] = useState<Famille>("DOUANE");
  const [q, setQ] = useState("");
  const [actifsSeulement, setActifsSeulement] = useState(true);
  const [comptes, setComptes] = useState<CompteExtraction[]>([]);
  const [codesBeac, setCodesBeac] = useState<CodeBeac[]>([]);
  const [chargement, setChargement] = useState(false);

  const [detail, setDetail] = useState<CompteExtraction | null>(null);
  const [modeCreation, setModeCreation] = useState(false);
  const [form, setForm] = useState<FormCompte | null>(null);
  const [typeNouveau, setTypeNouveau] = useState(false);
  /** Types ajoutés manuellement (par famille), retirables s’ils ne sont plus utilisés. */
  const [typesAjoutes, setTypesAjoutes] = useState<Record<string, string[]>>({});
  const [enCours, setEnCours] = useState(false);
  const [codeBeacDetail, setCodeBeacDetail] = useState<CodeBeac | null>(null);
  const [dialogImport, setDialogImport] = useState(false);
  const csvImportRef = useRef<File | null>(null);

  const charger = useCallback(async () => {
    setChargement(true);
    try {
      if (onglet === "CODES_BEAC") {
        const data = await requeteApi<{ codes: CodeBeac[] }>(
          ENDPOINTS_REFERENTIELS.CODES_BEAC,
        );
        setCodesBeac(data.codes ?? []);
      } else {
        const params = new URLSearchParams({
          famille: onglet,
          actifs: actifsSeulement ? "oui" : "tous",
        });
        if (q.trim()) params.set("q", q.trim());
        const data = await requeteApi<{ comptes: CompteExtraction[] }>(
          `${ENDPOINTS_REFERENTIELS.COMPTES_EXTRACTION}?${params}`,
        );
        setComptes(data.comptes ?? []);
      }
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Chargement impossible.");
    } finally {
      setChargement(false);
    }
  }, [onglet, actifsSeulement, q]);

  useEffect(() => {
    void charger();
  }, [charger]);

  const titre = useMemo(
    () => ONGLET.find((o) => o.id === onglet)?.label ?? "Comptes",
    [onglet],
  );

  const groupes = useMemo(() => {
    if (onglet === "DOUANE") return grouperDouanes(comptes);
    if (onglet === "PETROLE") return grouperParType(comptes);
    return [{ type: titre, comptes }];
  }, [onglet, comptes, titre]);

  const estTableauGroupe = onglet === "DOUANE" || onglet === "PETROLE";

  const typesProposes = useMemo(() => {
    const famille = form?.famille ?? onglet;
    const connus = [...typesConnusPourFamille(famille)];
    const vus = new Set<string>(connus);
    for (const t of typesAjoutes[famille] ?? []) {
      if (t && !vus.has(t)) {
        vus.add(t);
        connus.push(t);
      }
    }
    for (const c of comptes) {
      const t = (c.type ?? "").trim();
      if (t && !vus.has(t)) {
        vus.add(t);
        connus.push(t);
      }
    }
    const courant = (form?.type ?? "").trim();
    if (courant && !vus.has(courant) && !typeNouveau) {
      connus.push(courant);
    }
    return connus;
  }, [comptes, form?.famille, form?.type, onglet, typeNouveau, typesAjoutes]);

  function ouvrirDetail(c: CompteExtraction) {
    setModeCreation(false);
    setDetail(c);
    setForm(formDepuisCompte(c));
    setTypeNouveau(false);
  }

  function ouvrirCreation() {
    setModeCreation(true);
    setDetail(null);
    const famille = onglet === "CODES_BEAC" ? "DOUANE" : onglet;
    const types = typesConnusPourFamille(famille);
    const ajoutes = typesAjoutes[famille] ?? [];
    setForm({
      ...formNouveau(famille),
      type: types[0] ?? ajoutes[0] ?? "",
    });
    setTypeNouveau(false);
  }

  function fermerDetail() {
    setDetail(null);
    setModeCreation(false);
    setForm(null);
    setTypeNouveau(false);
  }

  function changerTypeSelection(valeur: string) {
    if (valeur === TYPE_NOUVEAU) {
      setTypeNouveau(true);
      majForm("type", "");
      return;
    }
    setTypeNouveau(false);
    majForm("type", valeur);
  }

  function validerNouveauType() {
    if (!form) return;
    const libelle = form.type.trim();
    if (!libelle) {
      toast.error("Indiquez le libellé du nouveau type.");
      return;
    }
    const famille = form.famille;
    setTypesAjoutes((prev) => {
      const deja = prev[famille] ?? [];
      if (deja.includes(libelle) || typesConnusPourFamille(famille).includes(libelle)) {
        return prev;
      }
      return { ...prev, [famille]: [...deja, libelle] };
    });
    setTypeNouveau(false);
    majForm("type", libelle);
  }

  function retirerTypeSelectionne() {
    if (!form) return;
    const type = form.type.trim();
    if (!type) return;
    const famille = form.famille;
    if (typesConnusPourFamille(famille).includes(type)) {
      toast.error("Ce type métier ne peut pas être retiré de la liste.");
      return;
    }
    const encoreUtilise = comptes.some(
      (c) => c.type === type && !(detail && c.id === detail.id),
    );
    if (encoreUtilise) {
      toast.error("Ce type est encore utilisé par d’autres comptes.");
      return;
    }
    setTypesAjoutes((prev) => ({
      ...prev,
      [famille]: (prev[famille] ?? []).filter((t) => t !== type),
    }));
    const reste = typesProposes.filter((t) => t !== type);
    majForm("type", reste[0] ?? "");
    toast.success(`Type « ${type} » retiré de la liste.`);
  }

  function majForm<K extends keyof FormCompte>(cle: K, valeur: FormCompte[K]) {
    setForm((f) => (f ? { ...f, [cle]: valeur } : f));
  }

  async function enregistrer(confirmer = false) {
    if (!form || !estChef) return;
    if (!form.compte.trim() || !form.libelle.trim()) {
      toast.error("Compte et libellé sont obligatoires.");
      return;
    }
    if (typeNouveau) {
      toast.error("Validez ou annulez le nouveau type avant d’enregistrer.");
      return;
    }
    if (!form.type.trim()) {
      toast.error("Le type est obligatoire.");
      return;
    }
    setEnCours(true);
    try {
      const payload = {
        famille: form.famille,
        compte: form.compte.trim(),
        nature: form.nature.trim() || null,
        libelle: form.libelle.trim(),
        type: form.type.trim() || null,
        code_srot: form.code_srot.trim() || null,
        bancaire_seulement: form.bancaire_seulement,
        regroupement: form.regroupement.trim() || null,
        actif: form.actif,
        ordre: Number(form.ordre) || 0,
        valide_du: form.valide_du || null,
        valide_au: form.valide_au || null,
        fichier: form.fichier.trim() || null,
        feuille: form.feuille.trim() || null,
        confirmer,
      };

      if (modeCreation) {
        const res = await requeteApi<{ compte: CompteExtraction }>(
          ENDPOINTS_REFERENTIELS.COMPTES_EXTRACTION,
          { method: "POST", body: JSON.stringify(payload) },
        );
        toast.success("Compte créé.");
        fermerDetail();
        if (res.compte?.famille) setOnglet(res.compte.famille as Famille);
        await charger();
      } else if (detail) {
        try {
          const res = await requeteApi<{ compte: CompteExtraction }>(
            `${ENDPOINTS_REFERENTIELS.COMPTES_EXTRACTION}/${detail.id}`,
            { method: "PUT", body: JSON.stringify(payload) },
          );
          toast.success("Compte enregistré.");
          setDetail(res.compte);
          setForm(formDepuisCompte(res.compte));
          await charger();
        } catch (e) {
          const msg =
            e instanceof Error ? e.message : "Enregistrement impossible.";
          if (!confirmer && msg.toLowerCase().includes("confirmez")) {
            if (window.confirm(`${msg}\n\nConfirmer la modification ?`)) {
              await enregistrer(true);
              return;
            }
          }
          throw e;
        }
      }
    } catch (e) {
      toast.error(
        e instanceof Error ? e.message : "Enregistrement impossible.",
      );
    } finally {
      setEnCours(false);
    }
  }

  async function desactiverOuSupprimer() {
    if (!detail || !estChef) return;
    const nb = detail.nb_lots ?? 0;
    const ok = window.confirm(
      nb > 0
        ? `Ce compte figure dans ${nb} lot(s). Il sera désactivé (pas de suppression). Continuer ?`
        : "Supprimer définitivement ce compte ?",
    );
    if (!ok) return;
    setEnCours(true);
    try {
      const res = await requeteApi<{ message?: string }>(
        `${ENDPOINTS_REFERENTIELS.COMPTES_EXTRACTION}/${detail.id}`,
        { method: "DELETE" },
      );
      toast.success(res.message ?? "Compte retiré.");
      fermerDetail();
      await charger();
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Suppression impossible.");
    } finally {
      setEnCours(false);
    }
  }

  const dialogOuvert = form !== null;

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Comptes d'extraction"
        description="Référentiel unique lu par les extractions Oracle et les imports Excel (Douanes, Pétrole, TVA…)."
        actions={
          estChef && onglet !== "CODES_BEAC" ? (
            <div className="flex shrink-0 flex-wrap items-center gap-2">
              <button
                type="button"
                onClick={() => setDialogImport(true)}
                className="inline-flex h-[38px] items-center gap-2 rounded-md border border-[#cbd5e1] bg-white px-3.5 text-[13.5px] font-semibold text-[#0f172a] hover:brightness-95"
              >
                <Upload size={16} strokeWidth={2.2} />
                Importer
              </button>
              <button
                type="button"
                onClick={ouvrirCreation}
                className="inline-flex h-[38px] items-center gap-2 rounded-md px-3.5 text-[13.5px] font-semibold text-white hover:brightness-95"
                style={{
                  background: SOF_VERT,
                  border: `1px solid ${SOF_VERT}`,
                }}
              >
                <Plus size={16} />
                Ajouter
              </button>
            </div>
          ) : null
        }
      />

      <div
        className="flex flex-wrap items-end gap-x-3.5 gap-y-3 rounded-lg border border-[#e2e8f0] bg-white"
        style={{ padding: "12px 14px" }}
      >
        <label className="flex flex-col gap-1 text-[11px] font-semibold tracking-[0.06em] text-[#64748b] uppercase">
          Famille
          <select
            value={onglet}
            onChange={(e) => setOnglet(e.target.value as Famille)}
            className={cn(champCls, "min-w-[200px]")}
          >
            {ONGLET.map((o) => (
              <option key={o.id} value={o.id}>
                {o.label}
              </option>
            ))}
          </select>
        </label>

        {onglet !== "CODES_BEAC" ? (
          <>
            <label className="flex min-w-[240px] flex-1 flex-col gap-1 text-[11px] font-semibold tracking-[0.06em] text-[#64748b] uppercase">
              Recherche
              <div className="relative">
                <Search className="pointer-events-none absolute left-2.5 top-1/2 size-3.5 -translate-y-1/2 text-[#94a3b8]" />
                <input
                  value={q}
                  onChange={(e) => setQ(e.target.value)}
                  placeholder="Compte ou libellé…"
                  className={cn(champCls, "w-full pl-8")}
                />
              </div>
            </label>
            <label className="mb-1 flex items-center gap-2 text-[13px] text-[#334155]">
              <input
                type="checkbox"
                checked={actifsSeulement}
                onChange={(e) => setActifsSeulement(e.target.checked)}
                className="size-3.5 accent-[#1e6650]"
              />
              Actifs seulement
            </label>
          </>
        ) : null}
      </div>

      <div className="flex flex-wrap gap-1.5">
        {ONGLET.map((o) => (
          <button
            key={o.id}
            type="button"
            onClick={() => setOnglet(o.id)}
            className={cn(
              "h-[34px] rounded-md px-3 text-[12.5px] font-semibold",
              onglet === o.id
                ? "bg-[#1e6650] text-white"
                : "border border-[#cbd5e1] bg-white text-[#334155] hover:bg-[#f8fafc]",
            )}
          >
            {o.label}
          </button>
        ))}
      </div>

      <section className="min-w-0 overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
        <div
          className="border-b border-[#e2e8f0]"
          style={{ padding: "12px 16px" }}
        >
          <span className="text-[15px] font-semibold text-[#0f172a]">
            {titre}
          </span>
          <p className="text-[12.5px] text-[#64748b]">
            {onglet === "DOUANE"
              ? "Comptes du RD Model › Douanes · cliquez une ligne pour le détail"
              : onglet === "PETROLE"
                ? "Couples compte × nature · cliquez une ligne pour le détail"
                : onglet === "CODES_BEAC"
                  ? "Codes BEAC · cliquez une ligne pour le détail"
                  : `Référentiel ${titre.toLowerCase()} · cliquez une ligne pour le détail`}
            {onglet !== "CODES_BEAC" && comptes.length > 0
              ? ` · ${comptes.length} compte${comptes.length > 1 ? "s" : ""}`
              : ""}
          </p>
        </div>

        {chargement ? (
          <SofChargement minHeight={200} />
        ) : onglet === "CODES_BEAC" ? (
          <div className="overflow-x-auto">
            <table className="w-full min-w-[560px] border-collapse text-[13px]">
              <thead>
                <tr className="bg-[#1e6650] text-[11px] font-semibold uppercase tracking-[0.04em] text-white">
                  <th className="border border-[#14533f] px-2 py-2 text-left">
                    Code
                  </th>
                  <th className="border border-[#14533f] px-2 py-2 text-left">
                    Type
                  </th>
                  <th className="border border-[#14533f] px-2 py-2 text-left">
                    Libellé
                  </th>
                </tr>
              </thead>
              <tbody>
                {codesBeac.length === 0 ? (
                  <tr>
                    <td
                      colSpan={3}
                      className="px-4 py-10 text-center text-[#64748b]"
                    >
                      Aucun code BEAC (migration / seed à jouer).
                    </td>
                  </tr>
                ) : (
                  codesBeac.map((c) => (
                    <tr
                      key={c.code}
                      className="cursor-pointer border-b border-dotted border-[#b7dccb] hover:bg-[#f0fdf4]"
                      onClick={() => setCodeBeacDetail(c)}
                    >
                      <td
                        className="px-2 py-1.5 text-[#0f172a]"
                        style={{ fontFamily: MONO }}
                      >
                        {c.code}
                      </td>
                      <td className="px-2 py-1.5 font-medium text-[#0f172a]">
                        {c.type}
                      </td>
                      <td className="px-2 py-1.5 text-[#64748b]">
                        {c.libelle ?? "—"}
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
        ) : estTableauGroupe ? (
          <div className="overflow-x-auto">
            <table className="w-full min-w-[720px] border-collapse text-[13px]">
              <thead>
                <tr className="bg-[#1e6650] text-[11px] font-semibold uppercase tracking-[0.04em] text-white">
                  <th className="border border-[#14533f] px-2 py-2 text-left">
                    Types
                  </th>
                  <th className="border border-[#14533f] px-2 py-2 text-left">
                    Comptes
                  </th>
                  {onglet === "PETROLE" ? (
                    <th className="border border-[#14533f] px-2 py-2 text-left">
                      Nature
                    </th>
                  ) : null}
                  <th className="border border-[#14533f] px-2 py-2 text-left">
                    Libellés comptes
                  </th>
                  <th className="border border-[#14533f] px-2 py-2 text-left">
                    Code SROT
                  </th>
                  {onglet === "DOUANE" ? (
                    <th className="border border-[#14533f] px-2 py-2 text-center">
                      Bancaire
                    </th>
                  ) : null}
                  <th className="border border-[#14533f] px-2 py-2 text-center">
                    Actif
                  </th>
                </tr>
              </thead>
              <tbody>
                {groupes.length === 0 || comptes.length === 0 ? (
                  <tr>
                    <td
                      colSpan={onglet === "DOUANE" || onglet === "PETROLE" ? 6 : 5}
                      className="px-4 py-10 text-center text-[#64748b]"
                    >
                      Aucun compte « {titre} » — jouez la reprise / seed.
                    </td>
                  </tr>
                ) : (
                  groupes.map((g) => (
                    <Fragment key={g.type}>
                      {g.comptes.map((c, idx) => (
                        <tr
                          key={c.id}
                          className="cursor-pointer border-b border-dotted border-[#b7dccb] hover:bg-[#f0fdf4]"
                          onClick={() => ouvrirDetail(c)}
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
                                  {libelleTypeVertical(g.type)}
                                </span>
                              </div>
                            </td>
                          ) : null}
                          <td
                            className="px-2 py-1.5 text-[#0f172a]"
                            style={{ fontFamily: MONO }}
                          >
                            {c.compte}
                          </td>
                          {onglet === "PETROLE" ? (
                            <td
                              className="px-2 py-1.5 text-[#0f172a]"
                              style={{ fontFamily: MONO }}
                            >
                              {c.nature ?? "—"}
                            </td>
                          ) : null}
                          <td className="px-2 py-1.5 font-medium text-[#0f172a]">
                            {c.libelle}
                          </td>
                          <td
                            className="px-2 py-1.5 text-[#0f172a]"
                            style={{ fontFamily: MONO }}
                          >
                            {c.code_srot ?? "—"}
                          </td>
                          {onglet === "DOUANE" ? (
                            <td className="px-2 py-1.5 text-center text-[#334155]">
                              {c.bancaire_seulement ? "Oui" : "—"}
                            </td>
                          ) : null}
                          <td className="px-2 py-1.5 text-center">
                            <span
                              className={cn(
                                "inline-block rounded px-1.5 py-0.5 text-[11px] font-semibold",
                                c.actif
                                  ? "bg-[#dcfce7] text-[#166534]"
                                  : "bg-[#f1f5f9] text-[#64748b]",
                              )}
                            >
                              {c.actif ? "Oui" : "Non"}
                            </span>
                          </td>
                        </tr>
                      ))}
                      {onglet === "DOUANE" ? (
                        <tr className="border-y border-[#9ecfba] bg-[#e3f1ea] text-[13px] font-semibold text-[#1e6650]">
                          <td className="px-2 py-2 text-center" colSpan={6}>
                            {libelleSeparateurGroupe(g.type)}
                          </td>
                        </tr>
                      ) : (
                        <tr className="border-y border-[#9ecfba] bg-[#e3f1ea] text-[13px] font-semibold text-[#1e6650]">
                          <td
                            className="px-2 py-2"
                            colSpan={onglet === "PETROLE" ? 5 : 4}
                          >
                            Total {g.type}
                          </td>
                          <td
                            className="px-2 py-2 text-right"
                            style={{ fontFamily: MONO }}
                          >
                            {g.comptes.length}
                          </td>
                        </tr>
                      )}
                    </Fragment>
                  ))
                )}
              </tbody>
              {onglet === "DOUANE" && comptes.length > 0 ? (
                <tfoot>
                  <tr className="bg-[#d8eee4] text-[13px] font-bold text-[#14533f]">
                    <td className="px-2 py-2.5" colSpan={5}>
                      Total général
                    </td>
                    <td
                      className="px-2 py-2.5 text-right"
                      style={{ fontFamily: MONO }}
                    >
                      {comptes.length}
                    </td>
                  </tr>
                </tfoot>
              ) : null}
            </table>
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full min-w-[720px] border-collapse text-[13px]">
              <thead>
                <tr className="bg-[#1e6650] text-[11px] font-semibold uppercase tracking-[0.04em] text-white">
                  <th className="border border-[#14533f] px-2 py-2 text-left">
                    Compte
                  </th>
                  <th className="border border-[#14533f] px-2 py-2 text-left">
                    Nature
                  </th>
                  <th className="border border-[#14533f] px-2 py-2 text-left">
                    Libellé
                  </th>
                  <th className="border border-[#14533f] px-2 py-2 text-left">
                    Type
                  </th>
                  <th className="border border-[#14533f] px-2 py-2 text-left">
                    Code SROT
                  </th>
                  <th className="border border-[#14533f] px-2 py-2 text-center">
                    Actif
                  </th>
                </tr>
              </thead>
              <tbody>
                {comptes.length === 0 ? (
                  <tr>
                    <td
                      colSpan={6}
                      className="px-4 py-10 text-center text-[#64748b]"
                    >
                      Aucun compte « {titre} » — jouez la reprise / seed.
                    </td>
                  </tr>
                ) : (
                  comptes.map((c) => (
                    <tr
                      key={c.id}
                      className="cursor-pointer border-b border-dotted border-[#b7dccb] hover:bg-[#f0fdf4]"
                      onClick={() => ouvrirDetail(c)}
                    >
                      <td
                        className="px-2 py-1.5 text-[#0f172a]"
                        style={{ fontFamily: MONO }}
                      >
                        {c.compte}
                      </td>
                      <td
                        className="px-2 py-1.5 text-[#0f172a]"
                        style={{ fontFamily: MONO }}
                      >
                        {c.nature ?? "—"}
                      </td>
                      <td className="px-2 py-1.5 font-medium text-[#0f172a]">
                        {c.libelle}
                      </td>
                      <td className="px-2 py-1.5 text-[#64748b]">
                        {c.type ?? "—"}
                      </td>
                      <td
                        className="px-2 py-1.5 text-[#0f172a]"
                        style={{ fontFamily: MONO }}
                      >
                        {c.code_srot ?? "—"}
                      </td>
                      <td className="px-2 py-1.5 text-center">
                        <span
                          className={cn(
                            "inline-block rounded px-1.5 py-0.5 text-[11px] font-semibold",
                            c.actif
                              ? "bg-[#dcfce7] text-[#166534]"
                              : "bg-[#f1f5f9] text-[#64748b]",
                          )}
                        >
                          {c.actif ? "Oui" : "Non"}
                        </span>
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
        )}
      </section>

      {/* Détail / édition compte */}
      {dialogOuvert && form ? (
        <div
          className="fixed inset-0 z-[60] flex items-center justify-center p-5"
          style={{ background: "rgba(15,23,42,.45)" }}
          role="dialog"
          aria-modal
          onClick={fermerDetail}
        >
          <div
            className="flex max-h-[min(92vh,860px)] w-full max-w-[720px] flex-col overflow-hidden bg-white"
            style={{
              borderRadius: 10,
              boxShadow: "0 24px 48px -12px rgba(15,23,42,.35)",
            }}
            onClick={(e) => e.stopPropagation()}
          >
            <div className="flex items-start justify-between gap-3 border-b border-[#e2e8f0] px-5 py-4">
              <div className="min-w-0">
                <h2
                  className="m-0 text-[18px] font-semibold text-[#0f172a]"
                  style={{ fontFamily: '"IBM Plex Serif", serif' }}
                >
                  {modeCreation
                    ? "Nouveau compte d'extraction"
                    : `Détail · ${detail?.compte ?? form.compte}`}
                </h2>
                <p className="mt-1 text-[13px] text-[#64748b]">
                  {modeCreation
                    ? "Saisie d'un compte lu par les extractions Oracle / Excel."
                    : `${detail?.famille_libelle ?? form.famille}${
                        detail?.nb_lots ? ` · ${detail.nb_lots} lot(s)` : ""
                      }`}
                </p>
              </div>
              <button
                type="button"
                onClick={fermerDetail}
                className="inline-flex size-9 items-center justify-center rounded-md border border-[#e2e8f0] text-[#64748b]"
                aria-label="Fermer"
              >
                <X size={16} />
              </button>
            </div>

            <div className="min-h-0 flex-1 overflow-auto px-5 py-4">
              <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <label className="flex flex-col gap-1 text-[11px] font-semibold tracking-[0.06em] text-[#64748b] uppercase">
                  Famille
                  {estChef ? (
                    <select
                      value={form.famille}
                      onChange={(e) => {
                        const famille = e.target.value;
                        const types = typesConnusPourFamille(famille);
                        setTypeNouveau(false);
                        setForm((f) =>
                          f
                            ? { ...f, famille, type: types[0] ?? "" }
                            : f,
                        );
                      }}
                      className={champCls}
                      disabled={!modeCreation}
                    >
                      {FAMILLES_EDITABLES.map((o) => (
                        <option key={o.id} value={o.id}>
                          {o.label}
                        </option>
                      ))}
                    </select>
                  ) : (
                    <ChampLecture
                      label=""
                      value={
                        FAMILLES_EDITABLES.find((o) => o.id === form.famille)
                          ?.label ?? form.famille
                      }
                    />
                  )}
                </label>

                <label className="flex flex-col gap-1 text-[11px] font-semibold tracking-[0.06em] text-[#64748b] uppercase">
                  Compte
                  {estChef ? (
                    <input
                      value={form.compte}
                      onChange={(e) => majForm("compte", e.target.value)}
                      className={champCls}
                      style={{ fontFamily: MONO }}
                      disabled={!modeCreation}
                    />
                  ) : (
                    <ChampLecture label="" value={form.compte} mono />
                  )}
                </label>

                <label className="flex flex-col gap-1 text-[11px] font-semibold tracking-[0.06em] text-[#64748b] uppercase">
                  Nature
                  {estChef ? (
                    <input
                      value={form.nature}
                      onChange={(e) => majForm("nature", e.target.value)}
                      className={champCls}
                      style={{ fontFamily: MONO }}
                      disabled={!modeCreation}
                    />
                  ) : (
                    <ChampLecture label="" value={form.nature || "—"} mono />
                  )}
                </label>

                <label className="flex flex-col gap-1 text-[11px] font-semibold tracking-[0.06em] text-[#64748b] uppercase sm:col-span-2">
                  Libellé
                  {estChef ? (
                    <input
                      value={form.libelle}
                      onChange={(e) => majForm("libelle", e.target.value)}
                      className={champCls}
                    />
                  ) : (
                    <ChampLecture label="" value={form.libelle} />
                  )}
                </label>

                <label className="flex flex-col gap-1 text-[11px] font-semibold tracking-[0.06em] text-[#64748b] uppercase sm:col-span-2">
                  Type
                  {estChef ? (
                    <div className="flex flex-col gap-1.5">
                      <div className="flex flex-wrap items-center gap-2">
                        <select
                          value={typeNouveau ? TYPE_NOUVEAU : form.type || ""}
                          onChange={(e) => changerTypeSelection(e.target.value)}
                          className={cn(champCls, "min-w-0 flex-1")}
                        >
                          <option value="" disabled>
                            Choisir un type…
                          </option>
                          {typesProposes.map((t) => (
                            <option key={t} value={t}>
                              {t}
                            </option>
                          ))}
                          <option value={TYPE_NOUVEAU}>+ Nouveau type…</option>
                        </select>
                        {!typeNouveau &&
                        form.type &&
                        !typesConnusPourFamille(form.famille).includes(form.type) ? (
                          <button
                            type="button"
                            title="Retirer ce type de la liste"
                            onClick={retirerTypeSelectionne}
                            className="inline-flex h-[34px] shrink-0 items-center rounded-md border border-[#fecaca] bg-[#fef2f2] px-2.5 text-[12.5px] font-semibold text-[#b91c1c]"
                          >
                            Retirer
                          </button>
                        ) : null}
                      </div>
                      {typeNouveau ? (
                        <div className="flex flex-wrap items-center gap-2">
                          <input
                            value={form.type}
                            onChange={(e) => majForm("type", e.target.value)}
                            onKeyDown={(e) => {
                              if (e.key === "Enter") {
                                e.preventDefault();
                                validerNouveauType();
                              }
                            }}
                            placeholder={
                              form.famille === "PETROLE"
                                ? "ex. Bonus signature"
                                : form.famille === "DOUANE"
                                  ? "ex. DOUANE SPÉCIAL"
                                  : "Libellé du type"
                            }
                            className={cn(champCls, "min-w-0 flex-1")}
                            autoFocus
                          />
                          <button
                            type="button"
                            onClick={validerNouveauType}
                            className="inline-flex h-[34px] shrink-0 items-center rounded-md border px-2.5 text-[12.5px] font-semibold text-white"
                            style={{ background: SOF_VERT, borderColor: SOF_VERT }}
                          >
                            Ajouter
                          </button>
                          <button
                            type="button"
                            onClick={() => {
                              setTypeNouveau(false);
                              majForm(
                                "type",
                                typesProposes[0] ?? "",
                              );
                            }}
                            className="inline-flex h-[34px] shrink-0 items-center rounded-md border border-[#cbd5e1] bg-white px-2.5 text-[12.5px] font-semibold text-[#334155]"
                          >
                            Annuler
                          </button>
                        </div>
                      ) : null}
                    </div>
                  ) : (
                    <ChampLecture label="" value={form.type || "—"} />
                  )}
                </label>

                <label className="flex flex-col gap-1 text-[11px] font-semibold tracking-[0.06em] text-[#64748b] uppercase">
                  Code SROT
                  {estChef ? (
                    <input
                      value={form.code_srot}
                      onChange={(e) => majForm("code_srot", e.target.value)}
                      className={champCls}
                      style={{ fontFamily: MONO }}
                    />
                  ) : (
                    <ChampLecture label="" value={form.code_srot || "—"} mono />
                  )}
                </label>

                <label className="flex flex-col gap-1 text-[11px] font-semibold tracking-[0.06em] text-[#64748b] uppercase">
                  Regroupement
                  {estChef ? (
                    <input
                      value={form.regroupement}
                      onChange={(e) => majForm("regroupement", e.target.value)}
                      className={champCls}
                    />
                  ) : (
                    <ChampLecture label="" value={form.regroupement || "—"} />
                  )}
                </label>

                <label className="flex flex-col gap-1 text-[11px] font-semibold tracking-[0.06em] text-[#64748b] uppercase">
                  Ordre
                  {estChef ? (
                    <input
                      type="number"
                      value={form.ordre}
                      onChange={(e) => majForm("ordre", e.target.value)}
                      className={champCls}
                    />
                  ) : (
                    <ChampLecture label="" value={form.ordre} mono />
                  )}
                </label>

                <label className="flex flex-col gap-1 text-[11px] font-semibold tracking-[0.06em] text-[#64748b] uppercase">
                  Fichier source
                  {estChef ? (
                    <input
                      value={form.fichier}
                      onChange={(e) => majForm("fichier", e.target.value)}
                      className={champCls}
                    />
                  ) : (
                    <ChampLecture label="" value={form.fichier || "—"} />
                  )}
                </label>

                <label className="flex flex-col gap-1 text-[11px] font-semibold tracking-[0.06em] text-[#64748b] uppercase">
                  Feuille
                  {estChef ? (
                    <input
                      value={form.feuille}
                      onChange={(e) => majForm("feuille", e.target.value)}
                      className={champCls}
                    />
                  ) : (
                    <ChampLecture label="" value={form.feuille || "—"} />
                  )}
                </label>

                <label className="flex items-center gap-2 pt-5 text-[13px] font-medium text-[#334155]">
                  <input
                    type="checkbox"
                    checked={form.bancaire_seulement}
                    disabled={!estChef}
                    onChange={(e) =>
                      majForm("bancaire_seulement", e.target.checked)
                    }
                    className="size-3.5 accent-[#1e6650]"
                  />
                  Bancaire seulement
                </label>

                <label className="flex items-center gap-2 pt-5 text-[13px] font-medium text-[#334155]">
                  <input
                    type="checkbox"
                    checked={form.actif}
                    disabled={!estChef}
                    onChange={(e) => majForm("actif", e.target.checked)}
                    className="size-3.5 accent-[#1e6650]"
                  />
                  Actif
                </label>
              </div>

              {!modeCreation && detail ? (
                <div className="mt-4 grid grid-cols-1 gap-2 rounded-md border border-[#e2e8f0] bg-[#f8fafc] px-3 py-3 text-[12.5px] text-[#64748b] sm:grid-cols-2">
                  <div>
                    Créé le{" "}
                    <span className="text-[#0f172a]">
                      {formaterDateIso(detail.cree_le)}
                    </span>
                  </div>
                  <div>
                    Modifié le{" "}
                    <span className="text-[#0f172a]">
                      {formaterDateIso(detail.modifie_le)}
                    </span>
                  </div>
                  <div>
                    Lots liés :{" "}
                    <span
                      style={{ fontFamily: MONO }}
                      className="text-[#0f172a]"
                    >
                      {detail.nb_lots ?? 0}
                    </span>
                  </div>
                </div>
              ) : null}
            </div>

            <div
              className="flex flex-wrap items-center justify-between gap-2 border-t border-[#e2e8f0] bg-[#f8fafc]"
              style={{ padding: "14px 20px" }}
            >
              <div>
                {estChef && !modeCreation && detail ? (
                  <button
                    type="button"
                    disabled={enCours}
                    onClick={() => void desactiverOuSupprimer()}
                    className="h-[38px] rounded-md border border-[#fecaca] bg-white px-3.5 text-[13px] font-semibold text-[#b91c1c] hover:bg-[#fef2f2] disabled:opacity-50"
                  >
                    {(detail.nb_lots ?? 0) > 0 ? "Désactiver" : "Supprimer"}
                  </button>
                ) : null}
              </div>
              <div className="flex gap-2">
                <button
                  type="button"
                  onClick={fermerDetail}
                  className="h-[38px] rounded-md border border-[#cbd5e1] bg-white px-4 text-[13.5px] font-semibold text-[#334155]"
                >
                  Fermer
                </button>
                {estChef ? (
                  <button
                    type="button"
                    disabled={enCours}
                    onClick={() => void enregistrer(false)}
                    className="inline-flex h-[38px] items-center gap-2 rounded-md px-4 text-[13.5px] font-semibold text-white disabled:opacity-50"
                    style={{ background: SOF_VERT }}
                  >
                    {enCours ? (
                      <Loader2 size={16} className="animate-spin" />
                    ) : null}
                    {modeCreation ? "Créer" : "Enregistrer"}
                  </button>
                ) : null}
              </div>
            </div>
          </div>
        </div>
      ) : null}

      {/* Détail code BEAC */}
      {codeBeacDetail ? (
        <div
          className="fixed inset-0 z-[60] flex items-center justify-center p-5"
          style={{ background: "rgba(15,23,42,.45)" }}
          role="dialog"
          aria-modal
          onClick={() => setCodeBeacDetail(null)}
        >
          <div
            className="flex w-full max-w-[480px] flex-col bg-white"
            style={{
              borderRadius: 10,
              boxShadow: "0 24px 48px -12px rgba(15,23,42,.35)",
            }}
            onClick={(e) => e.stopPropagation()}
          >
            <div className="flex items-start justify-between gap-3 border-b border-[#e2e8f0] px-5 py-4">
              <div>
                <h2
                  className="m-0 text-[18px] font-semibold text-[#0f172a]"
                  style={{ fontFamily: '"IBM Plex Serif", serif' }}
                >
                  Code BEAC · {codeBeacDetail.code}
                </h2>
                <p className="mt-1 text-[13px] text-[#64748b]">
                  Qualification des transferts 1812-201
                </p>
              </div>
              <button
                type="button"
                onClick={() => setCodeBeacDetail(null)}
                className="inline-flex size-9 items-center justify-center rounded-md border border-[#e2e8f0] text-[#64748b]"
                aria-label="Fermer"
              >
                <X size={16} />
              </button>
            </div>
            <div className="grid gap-3 px-5 py-4">
              <ChampLecture label="Code" value={codeBeacDetail.code} mono />
              <ChampLecture label="Type" value={codeBeacDetail.type} />
              <ChampLecture
                label="Libellé"
                value={codeBeacDetail.libelle ?? "—"}
              />
            </div>
            <div
              className="flex justify-end border-t border-[#e2e8f0] bg-[#f8fafc]"
              style={{ padding: "14px 20px" }}
            >
              <button
                type="button"
                onClick={() => setCodeBeacDetail(null)}
                className="h-[38px] rounded-md border border-[#cbd5e1] bg-white px-4 text-[13.5px] font-semibold text-[#334155]"
              >
                Fermer
              </button>
            </div>
          </div>
        </div>
      ) : null}

      <DialogImportReferentiel
        ouvert={dialogImport}
        onFermer={() => {
          setDialogImport(false);
          csvImportRef.current = null;
        }}
        titre="Importer · Comptes d'extraction"
        description="Même format que l'export CSV. Les lignes existantes (id) sont mises à jour."
        exempleNomFichier="comptes-extraction.xlsx"
        colonnes={[
          {
            cle: "famille",
            libelle: "DOUANE, PETROLE, TVA…",
            obligatoire: true,
            exemple: "DOUANE",
          },
          {
            cle: "compte",
            libelle: "Numéro de compte",
            obligatoire: true,
            exemple: "4784-101",
          },
          { cle: "nature", libelle: "Nature (pétrole)", exemple: "" },
          {
            cle: "libelle",
            libelle: "Libellé",
            obligatoire: true,
            exemple: "REC DOUANE A CRD OWENDO",
          },
          { cle: "type", libelle: "Type métier", exemple: "DOUANE_A_CREDIT" },
          { cle: "code_srot", libelle: "Code SROT", exemple: "300" },
          { cle: "bancaire_seulement", libelle: "oui / non", exemple: "oui" },
          { cle: "actif", libelle: "oui / non", exemple: "oui" },
          { cle: "ordre", libelle: "Ordre d'affichage", exemple: "1" },
        ]}
        preparerApercu={async (lignes: LigneImport[]) => {
          const csv = lignesVersCsv(lignes, [...COLS_IMPORT_COMPTES]);
          const fichier = new File([csv], "import-comptes.csv", {
            type: "text/csv",
          });
          csvImportRef.current = fichier;
          const rapport = await apercuImportComptesExtraction(fichier);
          return {
            lignes,
            resume: `${lignes.length} élément(s) · ${rapport.crees} à créer · ${rapport.modifies} à modifier · ${rapport.ignores} erreur(s)/ignoré(s)`,
            apercuServeur: rapport,
          };
        }}
        onValider={async () => {
          const fichier = csvImportRef.current;
          if (!fichier) throw new Error("Fichier d'import manquant.");
          // Import bulk serveur : le % du bouton suit l'estimation du dialog.
          const rapport = await validerImportComptesExtraction(fichier);
          await charger();
          invaliderCompletudeReferentiels(queryClient);
          toast.success(
            `Import terminé · ${rapport.crees} créé(s), ${rapport.modifies} modifié(s).`,
          );
          csvImportRef.current = null;
        }}
      />
    </div>
  );
}
