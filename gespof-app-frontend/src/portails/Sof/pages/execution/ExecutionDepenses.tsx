import { useCallback, useEffect, useMemo, useState } from "react";
import { Download, Loader2 } from "lucide-react";
import { useNavigate, useSearchParams } from "react-router-dom";
import { toast } from "sonner";
import {
  obtenirExecutionMissions,
  obtenirExecutionTitres,
  obtenirExecutionTitresNatures,
  obtenirHorsOrdonnances,
} from "@/portails/Sof/api/execution";
import { OracleChargement } from "@/portails/Sof/components/OracleChargement";
import {
  SofEtatTablePage,
  type ColonneEtat,
} from "@/portails/Sof/components/SofEtatTablePage";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import {
  sofPageEnChargement,
  useDonneesOracle,
} from "@/portails/Sof/hooks/useDonneesOracle";
import { usePeriode } from "@/portails/Sof/hooks/PeriodeContext";

const PRESETS_XLOP = ["dc-xlop"];

const ONGLETS = [
  {
    id: "titres",
    label: "Par titres",
    description: "Dotation, ordonnancé, règlements et restes par titre.",
  },
  {
    id: "titres-natures",
    label: "Par titres et grandes natures",
    description: "Titre × G_NAT (floor NAT/10000) — colonnes Titre_Nature.",
  },
  {
    id: "missions",
    label: "Par missions et programmes",
    description: "Même calcul d'exécution agrégé mission × programme.",
  },
  {
    id: "hors-ordonnances",
    label: "Règlements hors RAP et ordonnances",
    description:
      "Règlements dont l'ordonnance n'est ni dans les RAP antérieurs ni rattachée.",
  },
] as const;

type OngletId = (typeof ONGLETS)[number]["id"];

const COLS_EXEC: ColonneEtat[] = [
  { key: "code", label: "Titre", mono: true, width: "50px" },
  { key: "libelle", label: "Libellé" },
  { key: "dotation", label: "Dotation", align: "r", montant: true },
  { key: "ordonne", label: "Ordonnancé", align: "r", montant: true },
  { key: "pct_ord", label: "% ord.", align: "r", mono: true, width: "70px" },
  { key: "regl_ex", label: "Réglé ex.", align: "r", montant: true },
  { key: "pct_regl_ex", label: "% régl.ex", align: "r", mono: true, width: "80px" },
  { key: "restes_ex", label: "Restes ex.", align: "r", montant: true },
  { key: "instances_ant", label: "Inst. ant.", align: "r", montant: true },
  { key: "regl_ant", label: "Réglé ant.", align: "r", montant: true },
  { key: "pct_regl_ant", label: "% régl.ant", align: "r", mono: true, width: "80px" },
  { key: "restes_ant", label: "Restes ant.", align: "r", montant: true },
  { key: "total_reglements", label: "Total régl.", align: "r", montant: true },
];

const COLS_TITRES_NATURES: ColonneEtat[] = [
  { key: "code", label: "Clé", mono: true, width: "90px" },
  { key: "libelle", label: "Libellé" },
  { key: "dotation", label: "Dotation", align: "r", montant: true },
  { key: "ordonne", label: "Ordonnancé", align: "r", montant: true },
  { key: "pct_ord", label: "% ord.", align: "r", mono: true, width: "70px" },
  { key: "regl_ex", label: "Réglé ex.", align: "r", montant: true },
  { key: "pct_regl_ex", label: "% régl.ex", align: "r", mono: true, width: "80px" },
  { key: "restes_ex", label: "Restes ex.", align: "r", montant: true },
  { key: "instances_ant", label: "Inst. ant.", align: "r", montant: true },
  { key: "regl_ant", label: "Réglé ant.", align: "r", montant: true },
  { key: "pct_regl_ant", label: "% régl.ant", align: "r", mono: true, width: "80px" },
  { key: "restes_ant", label: "Restes ant.", align: "r", montant: true },
  { key: "total_reglements", label: "Total régl.", align: "r", montant: true },
];

const COLS_MISSIONS: ColonneEtat[] = [
  { key: "code", label: "Clé", mono: true, width: "120px" },
  { key: "libelle", label: "Mission / programme" },
  { key: "ordonne", label: "Ordonnancé", align: "r", montant: true },
  { key: "regl_ex", label: "Réglé ex.", align: "r", montant: true },
  { key: "regl_ant", label: "Réglé ant.", align: "r", montant: true },
  { key: "total_reglements", label: "Total", align: "r", montant: true },
];

const COLS_HORS: ColonneEtat[] = [
  { key: "ordonnance", label: "Ordonnance", mono: true },
  { key: "date", label: "Date", mono: true, width: "100px" },
  { key: "beneficiaire", label: "Bénéficiaire" },
  { key: "titre", label: "Titre", mono: true, width: "60px" },
  { key: "montant", label: "Montant", align: "r", montant: true },
];

function estOnglet(v: string | null): v is OngletId {
  return ONGLETS.some((o) => o.id === v);
}

export default function Page() {
  const navigate = useNavigate();
  const [searchParams, setSearchParams] = useSearchParams();
  const { periodeSof } = usePeriode();

  const ongletParam = searchParams.get("onglet");
  const onglet: OngletId = estOnglet(ongletParam) ? ongletParam : "titres";

  const [lignes, setLignes] = useState<
    Array<Record<string, string | number | null>>
  >([]);
  const [sousTitre, setSousTitre] = useState<string>();
  const [chargement, setChargement] = useState(true);
  const [contenuPret, setContenuPret] = useState(false);

  const chargerOnglet = useCallback(
    (id: OngletId) => {
      setChargement(true);
      const periodeId = periodeSof?.id ?? null;

      const fin = () => {
        setChargement(false);
        setContenuPret(true);
      };

      if (id === "titres") {
        obtenirExecutionTitres(periodeId)
          .then((data) => {
            setLignes(
              data.lignes.map((l) => ({
                code: String(l.code ?? ""),
                libelle: String(l.libelle ?? ""),
                dotation: Number(l.dotation) || 0,
                ordonne: Number(l.ordonne) || 0,
                pct_ord: l.pct_ord != null ? `${l.pct_ord} %` : "—",
                regl_ex: Number(l.regl_ex) || 0,
                pct_regl_ex: l.pct_regl_ex != null ? `${l.pct_regl_ex} %` : "—",
                restes_ex: Number(l.restes_ex) || 0,
                instances_ant: Number(l.instances_ant) || 0,
                regl_ant: Number(l.regl_ant) || 0,
                pct_regl_ant: l.pct_regl_ant != null ? `${l.pct_regl_ant} %` : "—",
                restes_ant: Number(l.restes_ant) || 0,
                total_reglements: Number(l.total_reglements) || 0,
                _fw: 1,
              })),
            );
            setSousTitre(
              data.blocage_publication
                ? "Publication bloquée : reste(s) négatif(s)"
                : data.note,
            );
          })
          .catch((e) => {
            toast.error(e instanceof Error ? e.message : "Chargement impossible.");
            setLignes([]);
            setSousTitre(undefined);
          })
          .finally(fin);
        return;
      }

      if (id === "titres-natures") {
        obtenirExecutionTitresNatures(periodeId)
          .then((data) => {
            setLignes(
              data.lignes.map((l) => ({
                code: String(l.code ?? ""),
                libelle: String(l.libelle ?? ""),
                dotation: Number(l.dotation) || 0,
                ordonne: Number(l.ordonne) || 0,
                pct_ord: l.pct_ord != null ? `${l.pct_ord} %` : "—",
                regl_ex: Number(l.regl_ex) || 0,
                pct_regl_ex: l.pct_regl_ex != null ? `${l.pct_regl_ex} %` : "—",
                restes_ex: Number(l.restes_ex) || 0,
                instances_ant: Number(l.instances_ant) || 0,
                regl_ant: Number(l.regl_ant) || 0,
                pct_regl_ant: l.pct_regl_ant != null ? `${l.pct_regl_ant} %` : "—",
                restes_ant: Number(l.restes_ant) || 0,
                total_reglements: Number(l.total_reglements) || 0,
                _fw: Number(l._fw) || 0,
              })),
            );
            const neg = data.lignes.filter((l) => l.reste_negatif).length;
            setSousTitre(
              neg > 0
                ? `Publication bloquée : ${neg} reste(s) négatif(s)`
                : undefined,
            );
          })
          .catch((e) => {
            toast.error(e instanceof Error ? e.message : "Chargement impossible.");
            setLignes([]);
            setSousTitre(undefined);
          })
          .finally(fin);
        return;
      }

      if (id === "missions") {
        obtenirExecutionMissions(periodeId)
          .then((data) => {
            setLignes(
              data.lignes.map((l) => ({
                code: String(l.code ?? ""),
                libelle: String(l.libelle ?? ""),
                ordonne: Number(l.ordonne) || 0,
                regl_ex: Number(l.regl_ex) || 0,
                regl_ant: Number(l.regl_ant) || 0,
                total_reglements: Number(l.total_reglements) || 0,
                _fw: 1,
              })),
            );
            setSousTitre(undefined);
          })
          .catch((e) => {
            toast.error(e instanceof Error ? e.message : "Chargement impossible.");
            setLignes([]);
            setSousTitre(undefined);
          })
          .finally(fin);
        return;
      }

      obtenirHorsOrdonnances(periodeId)
        .then((data) => {
          setLignes(
            data.lignes.map((l) => ({
              ordonnance: String(l.ordonnance ?? ""),
              date: String(l.date ?? "—"),
              beneficiaire: String(l.beneficiaire ?? "—"),
              titre: String(l.titre ?? "—"),
              montant: Number(l.montant) || 0,
            })),
          );
          setSousTitre(
            `${data.kpis.nb_lignes} lignes · ${data.kpis.part_pct} % des règlements`,
          );
        })
        .catch((e) => {
          toast.error(e instanceof Error ? e.message : "Chargement impossible.");
          setLignes([]);
          setSousTitre(undefined);
        })
        .finally(fin);
    },
    [periodeSof?.id],
  );

  const oracle = useDonneesOracle(PRESETS_XLOP, () => chargerOnglet(onglet));

  useEffect(() => {
    setContenuPret(false);
    setLignes([]);
    chargerOnglet(onglet);
  }, [onglet, chargerOnglet]);

  useEffect(() => {
    if (!ongletParam || !estOnglet(ongletParam)) {
      setSearchParams(
        (prev) => {
          const next = new URLSearchParams(prev);
          next.set("onglet", "titres");
          return next;
        },
        { replace: true },
      );
    }
  }, [ongletParam, setSearchParams]);

  const meta = useMemo(
    () => ONGLETS.find((o) => o.id === onglet) ?? ONGLETS[0],
    [onglet],
  );

  const enChargementPage = sofPageEnChargement(
    onglet === "titres" && oracle.enChargement,
    chargement,
    contenuPret,
  );

  const colonnes =
    onglet === "titres"
      ? COLS_EXEC.map((c) =>
          c.key === "code" ? { ...c, label: "Titre" } : c,
        )
      : onglet === "titres-natures"
        ? COLS_TITRES_NATURES
        : onglet === "missions"
          ? COLS_MISSIONS
          : COLS_HORS;

  return (
    <div className="flex flex-col gap-6">
      <SofPageHeader
        title="Exécution des dépenses"
        description={meta.description}
        onRecharger={() => oracle.recharger()}
        rechargementEnCours={oracle.enChargement}
        synchroEnCours={oracle.synchroEnCours}
        extraitLe={oracle.extraitLe}
        messageSync={oracle.message}
        onImporter={() => navigate("/sof/imports/extractions")}
        importDisabled={oracle.enChargement}
        actions={
          <button
            type="button"
            onClick={() =>
              toast.info("Export Excel à venir.", { duration: 3000 })
            }
            className="inline-flex h-[38px] items-center gap-1.5 rounded-md border border-[#cbd5e1] bg-white px-3.5 text-[13.5px] font-semibold text-[#0f172a] hover:brightness-95"
          >
            <Download className="size-4" />
            Exporter .xlsx
          </button>
        }
      />

      <div className="flex flex-wrap gap-1 border-b border-[#e2e8f0]">
        {ONGLETS.map((t) => (
          <button
            key={t.id}
            type="button"
            onClick={() => {
              setSearchParams(
                (prev) => {
                  const next = new URLSearchParams(prev);
                  next.set("onglet", t.id);
                  return next;
                },
                { replace: true },
              );
            }}
            className="px-3.5 py-2 text-[13.5px] font-medium"
            style={{
              color: onglet === t.id ? "#1e6650" : "#64748b",
              borderBottom:
                onglet === t.id ? "2px solid #2a7f62" : "2px solid transparent",
            }}
          >
            {t.label}
          </button>
        ))}
      </div>

      {enChargementPage ? (
        onglet === "titres" && oracle.enChargement ? (
          <OracleChargement progression={oracle.progression} />
        ) : (
          <div className="flex min-h-[200px] items-center justify-center gap-2 text-[13px] text-[#64748b]">
            <Loader2 size={16} className="animate-spin" /> Chargement…
          </div>
        )
      ) : (
        <SofEtatTablePage
          config={{
            masquerEntete: true,
            titre: meta.label,
            titreCarte: meta.label,
            description: meta.description,
            colonnes,
            lignes,
            sousTitre,
            totalKeys: onglet === "hors-ordonnances" ? ["montant"] : undefined,
          }}
        />
      )}
    </div>
  );
}
