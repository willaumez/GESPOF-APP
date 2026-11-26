import { useCallback, useState } from "react";
import { useNavigate } from "react-router-dom";
import { toast } from "sonner";
import { BandeauRechargerDonnees } from "@/portails/Sof/components/BandeauRechargerDonnees";
import { OracleChargement } from "@/portails/Sof/components/OracleChargement";
import { SofEtatTablePage } from "@/portails/Sof/components/SofEtatTablePage";
import {
  SofPageSizeSelect,
  SofTablePager,
} from "@/portails/Sof/components/SofTablePager";
import { obtenirSituationRap } from "@/portails/Sof/api/execution";
import {
  sofPageEnChargement,
  useDonneesOracle,
} from "@/portails/Sof/hooks/useDonneesOracle";
import { usePeriode } from "@/portails/Sof/hooks/PeriodeContext";

const PRESETS_XRAV = ["dc-xrav"];
const PAGE_SIZE_DEFAUT = 50;

function fmt(n: string | number | null | undefined): string {
  return Number(n ?? 0).toLocaleString("fr-FR");
}

export default function Page() {
  const navigate = useNavigate();
  const { periodeSof } = usePeriode();
  const [vue, setVue] = useState("");
  const [vues, setVues] = useState<string[]>([]);
  const [lignes, setLignes] = useState<
    Array<Record<string, string | number | null>>
  >([]);
  const [sousTitre, setSousTitre] = useState<string>();
  const [description, setDescription] = useState(
    "Restes à payer (XRAV · avant BOP · CDEL). Les RAP négatifs sont conservés.",
  );
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(PAGE_SIZE_DEFAUT);
  const [pages, setPages] = useState(0);
  const [nombre, setNombre] = useState(0);
  const [chargement, setChargement] = useState(true);
  const [contenuPret, setContenuPret] = useState(false);

  const recharger = useCallback(
    (pageCible = page, taille = pageSize, vueCible = vue) => {
      setChargement(true);
      return obtenirSituationRap(periodeSof?.id ?? null, vueCible || undefined, {
        page: pageCible,
        pageSize: taille,
      })
        .then((data) => {
          setVues(data.vues ?? []);
          setLignes(
            data.lignes.map((l) => ({
              statut: String(l.statut ?? ""),
              echeance: String(l.echeance ?? "—"),
              exercice: String(l.exercice_label ?? ""),
              type: String(l.type ?? ""),
              c_categ: String(l.c_categ ?? ""),
              ordonnance: String(l.ordonnance ?? ""),
              ministere: String(l.ministere ?? "—"),
              brut: Number(l.brut) || 0,
              rap: Number(l.rap) || 0,
              source: String(l.source ?? ""),
            })),
          );
          const pageCourante = data.page ?? pageCible;
          const pagesTotal = data.pages ?? 0;
          const nb =
            data.nombre_filtre ?? data.kpis.nb_lignes ?? data.lignes.length;
          setPage(pageCourante);
          setPages(pagesTotal);
          setNombre(nb);
          const t = data.synthese?.totaux;
          const neg = data.kpis.nb_rap_negatifs ?? 0;
          setSousTitre(
            [
              `${nb.toLocaleString("fr-FR")} ligne${nb > 1 ? "s" : ""}`,
              pagesTotal > 1
                ? `page ${pageCourante}/${pagesTotal}`
                : null,
              `RAP ${fmt(data.kpis.total_rap)}`,
              t
                ? `Ant. ${fmt(t.antérieurs)} · Cour. ${fmt(t.exercice)} · Σ ${fmt(t.total)}`
                : null,
              neg > 0 ? `${neg} RAP négatif(s)` : null,
            ]
              .filter(Boolean)
              .join(" · "),
          );
          setDescription(
            data.note ??
              "Restes à payer (XRAV · avant BOP · CDEL). Les RAP négatifs sont conservés.",
          );
        })
        .catch((e) => {
          toast.error(e instanceof Error ? e.message : "Chargement impossible.");
          setLignes([]);
          setPages(0);
          setNombre(0);
        })
        .finally(() => {
          setChargement(false);
          setContenuPret(true);
        });
    },
    [periodeSof?.id, page, pageSize, vue],
  );

  const oracle = useDonneesOracle(PRESETS_XRAV, () =>
    void recharger(1, pageSize, vue),
  );
  const enChargementPage = sofPageEnChargement(
    oracle.enChargement,
    chargement,
    contenuPret,
  );

  const onPage = (p: number) => void recharger(p, pageSize, vue);

  return (
    <div className="flex flex-col gap-[18px]">
      <BandeauRechargerDonnees
        onRecharger={() => oracle.recharger()}
        enCours={oracle.enChargement}
        synchroEnCours={oracle.synchroEnCours}
        extraitLe={oracle.extraitLe}
        message={oracle.message}
      />
      {enChargementPage ? (
        <OracleChargement progression={oracle.progression} />
      ) : (
        <SofEtatTablePage
          config={{
            titre: "Situation des RAP",
            description,
            remplace: "Methods.donnees_rap · SPEC §10.1",
            colonnes: [
              { key: "statut", label: "Statut", width: "90px" },
              { key: "echeance", label: "Échéance", mono: true, width: "100px" },
              { key: "exercice", label: "Ex.", mono: true, width: "50px" },
              { key: "type", label: "Type", mono: true, width: "50px" },
              { key: "c_categ", label: "Catég.", mono: true, width: "60px" },
              { key: "ordonnance", label: "Ordonnance", mono: true },
              { key: "ministere", label: "Ministère" },
              { key: "brut", label: "Brut", align: "r", montant: true },
              { key: "rap", label: "RAP", align: "r", montant: true },
              { key: "source", label: "Source", mono: true, width: "110px" },
            ],
            lignes,
            sousTitre,
            headRight: (
              <>
                <SofPageSizeSelect
                  value={pageSize}
                  onChange={(n) => {
                    setPageSize(n);
                    setPage(1);
                    void recharger(1, n, vue);
                  }}
                />
                <SofTablePager
                  page={page}
                  pages={pages}
                  disabled={chargement}
                  onPage={onPage}
                />
              </>
            ),
            pied:
              pages > 1 ? (
                <SofTablePager
                  page={page}
                  pages={pages}
                  disabled={chargement}
                  onPage={onPage}
                />
              ) : undefined,
            onImporter: () => navigate("/sof/imports/extractions"),
            importDisabled: oracle.enChargement,
            actionsExtra: (
              <select
                value={vue}
                onChange={(e) => {
                  const v = e.target.value;
                  setVue(v);
                  setPage(1);
                  void recharger(1, pageSize, v);
                }}
                className="h-10 rounded-[10px] border border-[#e2e8f0] bg-white px-3 text-sm"
              >
                <option value="">
                  Toutes les vues
                  {nombre > 0 ? ` (${nombre.toLocaleString("fr-FR")})` : ""}
                </option>
                {vues.map((v) => (
                  <option key={v} value={v}>
                    {v}
                  </option>
                ))}
              </select>
            ),
          }}
        />
      )}
    </div>
  );
}
