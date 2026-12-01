import { useCallback, useEffect, useMemo, useState } from "react";
import { Link, useParams } from "react-router-dom";
import {
  FileSpreadsheet,
  Loader2,
  Plus,
  Play,
  Upload,
} from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import {
  CardShell,
  MONO,
  SOF_VERT,
  btnPrimaire,
  btnSecondaire,
  champCls,
  dateFr,
  tdCls,
  thCls,
} from "@/portails/Sof/components/SofCards";
import {
  ajouterColonneReferentiel,
  ajouterLigneReferentiel,
  creerBrouillonReferentiel,
  detailReferentielParametrable,
  detailVersionReferentiel,
  lancerNonRegression,
  listerVersionsReferentiel,
  modifierColonneReferentiel,
  modifierLigneReferentiel,
  publierVersionReferentiel,
  supprimerLigneReferentiel,
  terminerColonneReferentiel,
  testerChaineReferentiel,
  testerTableReferentiel,
} from "@/portails/Sof/api/referentiels-parametrables";
import {
  colonnesVisibles,
  messageErreurApi,
} from "@/portails/Sof/lib/referentiel-parametrable";
import type {
  ReferentielColonneParam,
  ReferentielLigneParam,
  ReferentielParamDetail,
  ReferentielVersionParam,
  RoleColonneReferentielParam,
  TypeColonneReferentielParam,
  VarianteRegleParam,
} from "@/portails/Sof/types/referentiel-parametrable.interface";
import { useAuth } from "@/shared/hooks/use-auth";
import { cn } from "@/shared/lib/utils";
import { GrilleReferentiel } from "./GrilleReferentiel";
import {
  Dialog,
  DialogContent,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/shared/components/ui/dialog";

type Onglet = "donnees" | "structure" | "versions" | "tester";

function exporterCsv(
  colonnes: ReferentielColonneParam[],
  lignes: ReferentielLigneParam[],
  code: string,
) {
  const sep = ";";
  const entetes = ["cle", ...colonnes.map((c) => c.code)];
  const rows = lignes.map((l) =>
    [
      l.cle,
      ...colonnes.map((c) => String(l.valeurs[c.code] ?? "")),
    ]
      .map((v) => `"${v.replace(/"/g, '""')}"`)
      .join(sep),
  );
  const blob = new Blob([[entetes.join(sep), ...rows].join("\n")], {
    type: "text/csv;charset=utf-8",
  });
  const url = URL.createObjectURL(blob);
  const a = document.createElement("a");
  a.href = url;
  a.download = `${code}.csv`;
  a.click();
  URL.revokeObjectURL(url);
}

type ApercuImport = {
  reconnues: string[];
  inconnues: string[];
  manquantes: string[];
  lignes: Record<string, string>[];
};

function analyserImport(
  texte: string,
  colonnes: ReferentielColonneParam[],
): ApercuImport {
  const lignesBrut = texte.replace(/^\uFEFF/, "").split(/\r?\n/).filter((l) => l.trim());
  if (lignesBrut.length === 0) {
    return { reconnues: [], inconnues: [], manquantes: colonnes.filter((c) => c.obligatoire).map((c) => c.code), lignes: [] };
  }
  const sep = lignesBrut[0].includes(";") ? ";" : ",";
  const entetes = lignesBrut[0]
    .split(sep)
    .map((h) => h.trim().replace(/^"|"$/g, ""));
  const codes = new Set(colonnes.map((c) => c.code));
  const mapEntete = entetes.map((h) => {
    const up = h.toUpperCase();
    return codes.has(up) ? up : codes.has(h) ? h : h;
  });
  const reconnues = mapEntete.filter((h) => codes.has(h));
  const inconnues = mapEntete.filter((h) => !codes.has(h));
  const obligatoires = colonnes.filter((c) => c.obligatoire).map((c) => c.code);
  const manquantes = obligatoires.filter((c) => !mapEntete.includes(c));
  const lignes: Record<string, string>[] = [];
  for (let i = 1; i < lignesBrut.length; i++) {
    const cols = lignesBrut[i].split(sep).map((c) => c.trim().replace(/^"|"$/g, ""));
    const row: Record<string, string> = {};
    mapEntete.forEach((h, idx) => {
      if (codes.has(h)) row[h] = cols[idx] ?? "";
    });
    lignes.push(row);
  }
  return { reconnues, inconnues, manquantes, lignes };
}

export default function DetailReferentielParametrable() {
  const { code = "" } = useParams<{ code: string }>();
  const { hasAnyRole } = useAuth();
  const estChef = hasAnyRole(["CHEF_SOF"]);

  const [onglet, setOnglet] = useState<Onglet>("donnees");
  const [ref, setRef] = useState<ReferentielParamDetail | null>(null);
  const [versions, setVersions] = useState<ReferentielVersionParam[]>([]);
  const [versionNum, setVersionNum] = useState<number | null>(null);
  const [lignes, setLignes] = useState<ReferentielLigneParam[]>([]);
  const [versionCourante, setVersionCourante] = useState<ReferentielVersionParam | null>(null);
  const [chargement, setChargement] = useState(true);
  const [enCours, setEnCours] = useState(false);

  const [dialogMotif, setDialogMotif] = useState(false);
  const [motifEcarts, setMotifEcarts] = useState("");
  const [rapportNr, setRapportNr] = useState<Record<string, unknown> | null>(null);
  const [apercuImport, setApercuImport] = useState<ApercuImport | null>(null);

  const [testEntrees, setTestEntrees] = useState<Record<string, string>>({});
  const [testDate, setTestDate] = useState(() => new Date().toISOString().slice(0, 10));
  const [testVariante, setTestVariante] = useState<VarianteRegleParam>("TOUTES");
  const [testResultat, setTestResultat] = useState<Record<string, unknown> | null>(null);
  const [testChaine, setTestChaine] = useState("");

  const [nouvelleCol, setNouvelleCol] = useState<{
    code: string;
    libelle: string;
    type: TypeColonneReferentielParam;
    role: RoleColonneReferentielParam;
  }>({
    code: "",
    libelle: "",
    type: "texte",
    role: "ATTRIBUT",
  });

  const chargerMeta = useCallback(async () => {
    const [d, v] = await Promise.all([
      detailReferentielParametrable(code),
      listerVersionsReferentiel(code),
    ]);
    setRef(d.referentiel);
    setVersions(v.versions ?? []);
    const brouillon = (v.versions ?? []).find((x) => x.statut === "BROUILLON");
    const publiee = (v.versions ?? []).find((x) => x.statut === "PUBLIEE");
    const cible = brouillon ?? publiee ?? v.versions?.[0] ?? null;
    if (cible) setVersionNum(cible.numero);
    else setVersionNum(null);
  }, [code]);

  const chargerVersion = useCallback(
    async (numero: number) => {
      const res = await detailVersionReferentiel(code, numero);
      setVersionCourante(res.version);
      setLignes(res.lignes ?? []);
      setRapportNr((res.version.rapport_non_regression as Record<string, unknown>) ?? null);
    },
    [code],
  );

  useEffect(() => {
    let actif = true;
    setChargement(true);
    chargerMeta()
      .catch((e) => toast.error(messageErreurApi(e)))
      .finally(() => {
        if (actif) setChargement(false);
      });
    return () => {
      actif = false;
    };
  }, [chargerMeta]);

  useEffect(() => {
    if (versionNum == null) {
      setLignes([]);
      setVersionCourante(null);
      return;
    }
    chargerVersion(versionNum).catch((e) => toast.error(messageErreurApi(e)));
  }, [versionNum, chargerVersion]);

  const colonnes = useMemo(
    () => (ref ? colonnesVisibles(ref.colonnes) : []),
    [ref],
  );
  const lectureSeule =
    !estChef || versionCourante?.statut !== "BROUILLON";

  async function creerBrouillon() {
    if (!estChef) return;
    setEnCours(true);
    try {
      const depuis = versionCourante?.numero;
      const res = await creerBrouillonReferentiel(code, {
        date_effet: new Date().toISOString().slice(0, 10),
        depuis,
      });
      toast.success(`Brouillon #${res.version.numero} créé.`);
      await chargerMeta();
      setVersionNum(res.version.numero);
    } catch (e) {
      toast.error(messageErreurApi(e));
    } finally {
      setEnCours(false);
    }
  }

  async function onModifierCellule(cle: string, colCode: string, valeur: string) {
    if (versionNum == null || lectureSeule) return;
    const ligne = lignes.find((l) => l.cle === cle);
    if (!ligne) return;
    const valeurs = { ...ligne.valeurs, [colCode]: valeur };
    const err = validerValeursLigne(valeurs);
    if (err) {
      toast.error(err);
      return;
    }
    try {
      const res = await modifierLigneReferentiel(code, versionNum, cle, {
        valeurs,
        priorite: ligne.priorite,
        variante: ligne.variante,
      });
      setLignes((prev) => prev.map((l) => (l.cle === cle ? res.ligne : l)));
    } catch (e) {
      toast.error(messageErreurApi(e));
    }
  }

  async function onModifierMeta(
    cle: string,
    patch: { priorite?: number; variante?: VarianteRegleParam },
  ) {
    if (versionNum == null || lectureSeule) return;
    const ligne = lignes.find((l) => l.cle === cle);
    if (!ligne) return;
    try {
      const res = await modifierLigneReferentiel(code, versionNum, cle, {
        valeurs: ligne.valeurs,
        priorite: patch.priorite ?? ligne.priorite,
        variante: patch.variante ?? ligne.variante,
      });
      setLignes((prev) => prev.map((l) => (l.cle === cle ? res.ligne : l)));
    } catch (e) {
      toast.error(messageErreurApi(e));
    }
  }

  function validerValeursLigne(
    valeurs: Record<string, unknown>,
  ): string | null {
    if (code === "EXEC_NATURES_REGLES") {
      const nature = String(valeurs.NATURE ?? "").trim();
      if (nature !== "" && !/^\d+$/.test(nature)) {
        return "NATURE doit être numérique.";
      }
      const regle = String(valeurs.REGLE ?? "").trim();
      if (regle !== "" && !/^[A-Z0-9_]+$/i.test(regle)) {
        return "REGLE invalide (lettres, chiffres, underscore).";
      }
    }
    if (code === "EXEC_CATEGORIES_REGLES") {
      const valeursCsv = String(valeurs.VALEURS ?? "").trim();
      if (
        valeursCsv !== "" &&
        !valeursCsv
          .split(/[,;|]/)
          .every((p) => p.trim() === "" || /^\d+$/.test(p.trim()))
      ) {
        return "VALEURS doit être une liste d'entiers séparés par virgule.";
      }
    }
    if (code === "EXEC_TITRES") {
      const type = String(valeurs.TYPE_DEPENSE ?? "").trim().toUpperCase();
      if (type !== "" && type !== "FCT" && type !== "INV") {
        return "TYPE_DEPENSE doit être FCT ou INV.";
      }
    }
    if (code === "EXEC_GRANDES_NATURES" || code === "EXEC_IMPUTATIONS_MANUELLES") {
      const titre = String(valeurs.TITRE ?? "").trim();
      if (titre !== "" && !/^\d+$/.test(titre)) {
        return "TITRE doit être numérique et exister dans Titres.";
      }
    }
    return null;
  }

  async function ajouterLigneVide() {
    if (versionNum == null || lectureSeule || !ref) return;
    const valeurs: Record<string, string> = {};
    for (const c of colonnes) valeurs[c.code] = "";
    if (ref.nature === "TABLE_DECISION") {
      valeurs.priorite = String((lignes.length + 1) * 10);
    }
    setEnCours(true);
    try {
      const payload =
        ref.nature === "TABLE_DECISION"
          ? { valeurs, priorite: (lignes.length + 1) * 10, variante: "TOUTES" }
          : { valeurs };
      const res = await ajouterLigneReferentiel(code, versionNum, payload);
      setLignes((prev) => [...prev, res.ligne]);
    } catch (e) {
      toast.error(messageErreurApi(e));
    } finally {
      setEnCours(false);
    }
  }

  async function onSupprimerLigne(cle: string) {
    if (versionNum == null || lectureSeule) return;
    setEnCours(true);
    try {
      await supprimerLigneReferentiel(code, versionNum, cle);
      setLignes((prev) => prev.filter((l) => l.cle !== cle));
      toast.success("Ligne supprimée.");
    } catch (e) {
      toast.error(messageErreurApi(e));
    } finally {
      setEnCours(false);
    }
  }

  async function publier(avecMotif?: string) {
    if (versionNum == null) return;
    setEnCours(true);
    try {
      const res = await publierVersionReferentiel(code, versionNum, avecMotif);
      toast.success(`Version #${res.version.numero} publiée.`);
      setDialogMotif(false);
      await chargerMeta();
      setVersionNum(res.version.numero);
    } catch (e) {
      const msg = messageErreurApi(e);
      toast.error(msg);
      if (msg.toLowerCase().includes("écart")) {
        setDialogMotif(true);
      }
    } finally {
      setEnCours(false);
    }
  }

  async function nonRegression() {
    if (versionNum == null) return;
    setEnCours(true);
    try {
      const r = await lancerNonRegression(code, versionNum);
      setRapportNr(r);
      toast.success("Non-régression exécutée.");
    } catch (e) {
      toast.error(messageErreurApi(e));
    } finally {
      setEnCours(false);
    }
  }

  if (chargement || !ref) {
    return (
      <div className="flex items-center gap-2 py-16 text-[#64748b]">
        <Loader2 className="h-4 w-4 animate-spin" /> Chargement du référentiel…
      </div>
    );
  }

  const tabs: { id: Onglet; label: string; hide?: boolean }[] = [
    { id: "donnees", label: "Données" },
    { id: "structure", label: "Structure" },
    { id: "versions", label: "Versions" },
    {
      id: "tester",
      label: "Tester",
      hide: ref.nature !== "TABLE_DECISION",
    },
  ];

  const entreesCols = colonnes.filter((c) => c.role === "ENTREE");

  return (
    <div className="flex flex-col gap-6">
      <SofPageHeader
        title={ref.libelle}
        description={
          lectureSeule
            ? `Version publiée ou non modifiable${
                versionCourante
                  ? ` · #${versionCourante.numero} (${versionCourante.statut})`
                  : ""
              }. Créez un brouillon pour modifier.`
            : `Brouillon #${versionCourante?.numero ?? "—"} — les modifications sont enregistrées immédiatement.`
        }
        actions={
          <div className="flex flex-wrap gap-2">
            <Link to="/sof/referentiels/parametrables" className={btnSecondaire}>
              Liste
            </Link>
            {lectureSeule && estChef ? (
              <button
                type="button"
                className={btnPrimaire}
                style={{ background: SOF_VERT }}
                disabled={enCours}
                onClick={() => void creerBrouillon()}
              >
                Créer un brouillon
              </button>
            ) : null}
            {!lectureSeule && versionNum != null ? (
              <button
                type="button"
                className={btnPrimaire}
                style={{ background: SOF_VERT }}
                disabled={enCours}
                onClick={() => void publier()}
              >
                Publier
              </button>
            ) : null}
          </div>
        }
      />

      <div className="flex flex-wrap gap-1 border-b border-[#e2e8f0]">
        {tabs
          .filter((t) => !t.hide)
          .map((t) => (
            <button
              key={t.id}
              type="button"
              className={cn(
                "px-3.5 py-2 text-[13.5px] font-semibold",
                onglet === t.id
                  ? "border-b-2 border-[#1e6650] text-[#1e6650]"
                  : "text-[#64748b] hover:text-[#0f172a]",
              )}
              onClick={() => setOnglet(t.id)}
            >
              {t.label}
            </button>
          ))}
      </div>

      {onglet === "donnees" ? (
        <CardShell title="Données">
          <div className="mb-4 flex flex-wrap items-center gap-2">
            <label className="flex items-center gap-2 text-[13px] text-[#475569]">
              Version
              <select
                className={champCls}
                value={versionNum ?? ""}
                onChange={(e) => setVersionNum(Number(e.target.value))}
              >
                {versions.map((v) => (
                  <option key={v.numero} value={v.numero}>
                    #{v.numero} · {v.statut} · {dateFr(v.date_effet)}
                  </option>
                ))}
              </select>
            </label>
            <button
              type="button"
              className={btnSecondaire}
              onClick={() => exporterCsv(colonnes, lignes, ref.code)}
            >
              <FileSpreadsheet className="h-4 w-4" /> Export Excel/CSV
            </button>
            {!lectureSeule ? (
              <>
                <button
                  type="button"
                  className={btnSecondaire}
                  disabled={enCours}
                  onClick={() => void ajouterLigneVide()}
                >
                  <Plus className="h-4 w-4" /> Ajouter une ligne
                </button>
                <label className={cn(btnSecondaire, "cursor-pointer")}>
                  <Upload className="h-4 w-4" /> Import
                  <input
                    type="file"
                    accept=".csv,.txt"
                    className="hidden"
                    onChange={async (e) => {
                      const f = e.target.files?.[0];
                      if (!f) return;
                      const texte = await f.text();
                      setApercuImport(analyserImport(texte, colonnes));
                      e.target.value = "";
                    }}
                  />
                </label>
              </>
            ) : null}
          </div>

          {apercuImport ? (
            <div className="mb-4 rounded-md border border-[#e2e8f0] bg-[#f8fafc] p-3 text-[13px]">
              <div className="font-semibold text-[#0f172a]">Aperçu import</div>
              <div className="mt-1 text-[#475569]">
                Reconnues : {apercuImport.reconnues.join(", ") || "—"}
              </div>
              <div className="text-[#c9960a]">
                Inconnues (proposées) : {apercuImport.inconnues.join(", ") || "—"}
              </div>
              <div className="text-red-600">
                Obligatoires manquantes :{" "}
                {apercuImport.manquantes.join(", ") || "—"}
              </div>
              <div className="mt-2 flex gap-2">
                <button
                  type="button"
                  className={btnSecondaire}
                  onClick={() => setApercuImport(null)}
                >
                  Annuler
                </button>
                <button
                  type="button"
                  className={btnPrimaire}
                  style={{ background: SOF_VERT }}
                  disabled={
                    apercuImport.manquantes.length > 0 ||
                    versionNum == null ||
                    lectureSeule
                  }
                  onClick={async () => {
                    if (versionNum == null) return;
                    setEnCours(true);
                    try {
                      for (const row of apercuImport.lignes) {
                        await ajouterLigneReferentiel(code, versionNum, {
                          valeurs: row,
                        });
                      }
                      toast.success(`${apercuImport.lignes.length} ligne(s) importée(s).`);
                      setApercuImport(null);
                      await chargerVersion(versionNum);
                    } catch (e) {
                      toast.error(messageErreurApi(e));
                    } finally {
                      setEnCours(false);
                    }
                  }}
                >
                  Confirmer l&apos;import
                </button>
              </div>
            </div>
          ) : null}

          <GrilleReferentiel
            nature={ref.nature}
            colonnes={colonnes}
            lignes={lignes}
            lectureSeule={lectureSeule}
            onModifierCellule={onModifierCellule}
            onModifierMeta={onModifierMeta}
            onSupprimerLigne={onSupprimerLigne}
          />
        </CardShell>
      ) : null}

      {onglet === "structure" ? (
        <CardShell title="Structure">
          <div className="overflow-x-auto">
            <table className="w-full border-collapse text-left">
              <thead>
                <tr className="border-b border-[#e2e8f0]">
                  <th className={thCls}>Code</th>
                  <th className={thCls}>Libellé</th>
                  <th className={thCls}>Type</th>
                  <th className={thCls}>Rôle</th>
                  <th className={thCls}>Oblig.</th>
                  <th className={thCls}>Système</th>
                  <th className={thCls}>Fin</th>
                  <th className={thCls} />
                </tr>
              </thead>
              <tbody>
                {ref.colonnes
                  .slice()
                  .sort((a, b) => a.ordre - b.ordre)
                  .map((c) => (
                    <tr key={c.code} className="border-b border-[#f1f5f9]">
                      <td className={tdCls} style={{ fontFamily: MONO }}>
                        {c.code}
                      </td>
                      <td className={tdCls}>
                        {estChef ? (
                          <input
                            className={champCls}
                            defaultValue={c.libelle}
                            onBlur={(e) => {
                              if (e.target.value === c.libelle) return;
                              void modifierColonneReferentiel(code, c.code, {
                                libelle: e.target.value,
                              })
                                .then(() => chargerMeta())
                                .catch((err) =>
                                  toast.error(messageErreurApi(err)),
                                );
                            }}
                          />
                        ) : (
                          c.libelle
                        )}
                      </td>
                      <td className={tdCls}>{c.type}</td>
                      <td className={tdCls}>{c.role}</td>
                      <td className={tdCls}>{c.obligatoire ? "oui" : "non"}</td>
                      <td className={tdCls}>{c.systeme ? "🔒" : "—"}</td>
                      <td className={tdCls}>{c.valide_au ? dateFr(c.valide_au) : "—"}</td>
                      <td className={tdCls}>
                        {estChef && !c.systeme && !c.valide_au ? (
                          <button
                            type="button"
                            className="text-[12px] font-semibold text-red-700 hover:underline"
                            onClick={() =>
                              void terminerColonneReferentiel(code, c.code)
                                .then(() => {
                                  toast.success("Colonne terminée.");
                                  return chargerMeta();
                                })
                                .catch((e) => toast.error(messageErreurApi(e)))
                            }
                          >
                            Terminer
                          </button>
                        ) : null}
                      </td>
                    </tr>
                  ))}
              </tbody>
            </table>
          </div>

          {estChef ? (
            <div className="mt-6 flex flex-wrap items-end gap-2 border-t border-[#e2e8f0] pt-4">
              <div>
                <div className="mb-1 text-[11px] font-semibold uppercase tracking-wide text-[#64748b]">
                  Code
                </div>
                <input
                  className={champCls}
                  value={nouvelleCol.code}
                  onChange={(e) =>
                    setNouvelleCol((s) => ({
                      ...s,
                      code: e.target.value.toUpperCase(),
                    }))
                  }
                />
              </div>
              <div>
                <div className="mb-1 text-[11px] font-semibold uppercase tracking-wide text-[#64748b]">
                  Libellé
                </div>
                <input
                  className={champCls}
                  value={nouvelleCol.libelle}
                  onChange={(e) =>
                    setNouvelleCol((s) => ({ ...s, libelle: e.target.value }))
                  }
                />
              </div>
              <div>
                <div className="mb-1 text-[11px] font-semibold uppercase tracking-wide text-[#64748b]">
                  Type
                </div>
                <select
                  className={champCls}
                  value={nouvelleCol.type}
                  onChange={(e) =>
                    setNouvelleCol((s) => ({
                      ...s,
                      type: e.target.value as TypeColonneReferentielParam,
                    }))
                  }
                >
                  {["texte", "entier", "decimal", "montant", "date", "booleen", "liste", "reference"].map(
                    (t) => (
                      <option key={t} value={t}>
                        {t}
                      </option>
                    ),
                  )}
                </select>
              </div>
              <div>
                <div className="mb-1 text-[11px] font-semibold uppercase tracking-wide text-[#64748b]">
                  Rôle
                </div>
                <select
                  className={champCls}
                  value={nouvelleCol.role}
                  onChange={(e) =>
                    setNouvelleCol((s) => ({
                      ...s,
                      role: e.target.value as RoleColonneReferentielParam,
                    }))
                  }
                >
                  {["CLE", "ATTRIBUT", "ENTREE", "DERIVEE", "SORTIE"].map((r) => (
                    <option key={r} value={r}>
                      {r}
                    </option>
                  ))}
                </select>
              </div>
              <button
                type="button"
                className={btnPrimaire}
                style={{ background: SOF_VERT }}
                disabled={enCours || !nouvelleCol.code || !nouvelleCol.libelle}
                onClick={() => {
                  void ajouterColonneReferentiel(code, {
                    code: nouvelleCol.code,
                    libelle: nouvelleCol.libelle,
                    type: nouvelleCol.type,
                    role: nouvelleCol.role,
                  })
                    .then(() => {
                      toast.success("Colonne ajoutée.");
                      setNouvelleCol({
                        code: "",
                        libelle: "",
                        type: "texte",
                        role: "ATTRIBUT",
                      });
                      return chargerMeta();
                    })
                    .catch((e) => toast.error(messageErreurApi(e)));
                }}
              >
                <Plus className="h-4 w-4" /> Ajouter la colonne
              </button>
            </div>
          ) : null}
        </CardShell>
      ) : null}

      {onglet === "versions" ? (
        <CardShell title="Versions">
          <div className="mb-4 flex flex-wrap gap-2">
            {!lectureSeule && versionNum != null ? (
              <>
                <button
                  type="button"
                  className={btnSecondaire}
                  disabled={enCours}
                  onClick={() => void nonRegression()}
                >
                  Lancer la non-régression
                </button>
                <button
                  type="button"
                  className={btnPrimaire}
                  style={{ background: SOF_VERT }}
                  disabled={enCours}
                  onClick={() => void publier()}
                >
                  Publier
                </button>
              </>
            ) : null}
          </div>

          <table className="w-full border-collapse text-left">
            <thead>
              <tr className="border-b border-[#e2e8f0]">
                <th className={thCls}>N°</th>
                <th className={thCls}>Statut</th>
                <th className={thCls}>Date d&apos;effet</th>
                <th className={thCls}>Auteur</th>
                <th className={thCls}>Motif</th>
                <th className={thCls}>Empreinte</th>
              </tr>
            </thead>
            <tbody>
              {versions.map((v) => (
                <tr
                  key={v.numero}
                  className={cn(
                    "border-b border-[#f1f5f9] cursor-pointer hover:bg-[#f8fafc]",
                    versionNum === v.numero ? "bg-[#f0fdf4]" : "",
                  )}
                  onClick={() => setVersionNum(v.numero)}
                >
                  <td className={tdCls} style={{ fontFamily: MONO }}>
                    #{v.numero}
                  </td>
                  <td className={tdCls}>{v.statut}</td>
                  <td className={tdCls}>{dateFr(v.date_effet)}</td>
                  <td className={tdCls}>{v.auteur ?? "—"}</td>
                  <td className={tdCls}>{v.motif ?? "—"}</td>
                  <td
                    className={tdCls}
                    style={{ fontFamily: MONO, fontSize: 11 }}
                  >
                    {v.empreinte ? `${v.empreinte.slice(0, 12)}…` : "—"}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>

          {rapportNr ? (
            <div className="mt-6 rounded-md border border-[#e2e8f0] p-3">
              <div className="font-semibold text-[#0f172a]">
                Rapport de non-régression
              </div>
              <div className="mt-1 text-[13px] text-[#475569]">
                Total : {String(rapportNr.total ?? "—")} · Identiques :{" "}
                {String(rapportNr.identiques ?? "—")} · Écarts :{" "}
                {String(rapportNr.ecarts ?? "—")}
              </div>
              {Array.isArray(rapportNr.regles_non_couvertes) &&
              rapportNr.regles_non_couvertes.length > 0 ? (
                <div className="mt-1 text-[12px] text-[#c9960a]">
                  Règles non couvertes :{" "}
                  {(rapportNr.regles_non_couvertes as unknown[])
                    .slice(0, 40)
                    .join(", ")}
                </div>
              ) : null}
              {Array.isArray(rapportNr.ecarts_detail) ? (
                <div className="mt-3 max-h-64 overflow-auto">
                  <table className="w-full text-left text-[12px]">
                    <thead>
                      <tr>
                        <th className={thCls}>Origine</th>
                        <th className={thCls}>Attendu</th>
                        <th className={thCls}>Obtenu</th>
                        <th className={thCls}>Règle</th>
                      </tr>
                    </thead>
                    <tbody>
                      {(rapportNr.ecarts_detail as Array<Record<string, unknown>>)
                        .slice(0, 200)
                        .map((e, i) => (
                          <tr key={i} className="border-t border-[#f1f5f9]">
                            <td className={tdCls}>{String(e.origine ?? "")}</td>
                            <td className={tdCls} style={{ fontFamily: MONO }}>
                              {JSON.stringify(e.attendu ?? {})}
                            </td>
                            <td className={tdCls} style={{ fontFamily: MONO }}>
                              {JSON.stringify(e.obtenu ?? {})}
                            </td>
                            <td className={tdCls}>
                              {String(e.priorite ?? "")} {String(e.motif ?? "")}
                            </td>
                          </tr>
                        ))}
                    </tbody>
                  </table>
                </div>
              ) : null}
            </div>
          ) : null}
        </CardShell>
      ) : null}

      {onglet === "tester" && ref.nature === "TABLE_DECISION" ? (
        <CardShell title="Tester">
          <div className="grid gap-4 md:grid-cols-2">
            <div className="flex flex-col gap-3">
              <div className="flex flex-wrap gap-2">
                <label className="text-[13px] text-[#475569]">
                  Date
                  <input
                    type="date"
                    className={`${champCls} ml-2`}
                    value={testDate}
                    onChange={(e) => setTestDate(e.target.value)}
                  />
                </label>
                <label className="text-[13px] text-[#475569]">
                  Variante
                  <select
                    className={`${champCls} ml-2`}
                    value={testVariante}
                    onChange={(e) =>
                      setTestVariante(e.target.value as VarianteRegleParam)
                    }
                  >
                    <option value="TOUTES">TOUTES</option>
                    <option value="COMPAT">COMPAT</option>
                    <option value="CORRIGEE">CORRIGEE</option>
                  </select>
                </label>
              </div>
              {entreesCols.map((c) => (
                <label key={c.code} className="text-[13px] text-[#475569]">
                  {c.libelle}
                  <input
                    className={`${champCls} mt-1 w-full`}
                    value={testEntrees[c.code] ?? ""}
                    onChange={(e) =>
                      setTestEntrees((s) => ({
                        ...s,
                        [c.code]: e.target.value,
                      }))
                    }
                  />
                </label>
              ))}
              <button
                type="button"
                className={btnPrimaire}
                style={{ background: SOF_VERT }}
                disabled={enCours}
                onClick={() => {
                  setEnCours(true);
                  void testerTableReferentiel(code, {
                    entrees: testEntrees,
                    date: testDate,
                    variante: testVariante,
                  })
                    .then((r) => setTestResultat(r as unknown as Record<string, unknown>))
                    .catch((e) => toast.error(messageErreurApi(e)))
                    .finally(() => setEnCours(false));
                }}
              >
                <Play className="h-4 w-4" /> Appliquer la table
              </button>

              <div className="mt-4 border-t border-[#e2e8f0] pt-4">
                <label className="text-[13px] text-[#475569]">
                  Chaîne (optionnel)
                  <input
                    className={`${champCls} mt-1 w-full`}
                    placeholder="ex. AVANCES_BUDGET"
                    value={testChaine}
                    onChange={(e) => setTestChaine(e.target.value)}
                  />
                </label>
                <button
                  type="button"
                  className={`${btnSecondaire} mt-2`}
                  disabled={enCours || !testChaine.trim()}
                  onClick={() => {
                    setEnCours(true);
                    void testerChaineReferentiel(testChaine.trim(), {
                      entrees: testEntrees,
                      date: testDate,
                      variante: testVariante,
                    })
                      .then((r) => setTestResultat(r))
                      .catch((e) => toast.error(messageErreurApi(e)))
                      .finally(() => setEnCours(false));
                  }}
                >
                  Exécuter la chaîne
                </button>
              </div>
            </div>
            <div className="rounded-md border border-[#e2e8f0] bg-[#f8fafc] p-3">
              <div className="mb-2 text-[12px] font-semibold uppercase tracking-wide text-[#64748b]">
                Résultat
              </div>
              <pre
                className="whitespace-pre-wrap text-[12px] text-[#0f172a]"
                style={{ fontFamily: MONO }}
              >
                {testResultat
                  ? JSON.stringify(testResultat, null, 2)
                  : "—"}
              </pre>
            </div>
          </div>
        </CardShell>
      ) : null}

      <Dialog open={dialogMotif} onOpenChange={setDialogMotif}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Accepter les écarts</DialogTitle>
          </DialogHeader>
          <p className="text-[13px] text-[#475569]">
            La publication a été refusée pour écarts de non-régression. Saisissez
            un motif obligatoire pour accepter et publier.
          </p>
          <textarea
            className={`${champCls} min-h-[90px] w-full`}
            value={motifEcarts}
            onChange={(e) => setMotifEcarts(e.target.value)}
            placeholder="Motif d'acceptation…"
          />
          <DialogFooter>
            <button
              type="button"
              className={btnSecondaire}
              onClick={() => setDialogMotif(false)}
            >
              Annuler
            </button>
            <button
              type="button"
              className={btnPrimaire}
              style={{ background: SOF_VERT }}
              disabled={!motifEcarts.trim() || enCours}
              onClick={() => void publier(motifEcarts.trim())}
            >
              Accepter les écarts et publier
            </button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
