import { useEffect, useMemo, useState } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { ArrowLeft } from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import {
  CardShell,
  MONO,
  champCls,
  tdCls,
  thCls,
} from "@/portails/Sof/components/SofCards";
import { SofChargement } from "@/portails/Sof/components/SofTableChargement";
import { listerReferentielsParametrables } from "@/portails/Sof/api/referentiels/referentiels-parametrables";
import {
  messageErreurApi,
} from "@/portails/Sof/lib/referentiel-parametrable";
import type {
  NatureReferentielParam,
  ReferentielParamResume,
} from "@/portails/Sof/types/referentiel-parametrable.interface";
import { dateFr } from "@/portails/Sof/components/SofCards";

const NATURES: Array<NatureReferentielParam | ""> = [
  "",
  "LISTE",
  "MODELE_GRILLE",
  "TABLE_DECISION",
];

export default function ListeReferentielsParametrables() {
  const [searchParams, setSearchParams] = useSearchParams();
  const natureFiltre = (searchParams.get("nature") ?? "") as NatureReferentielParam | "";
  const [rows, setRows] = useState<ReferentielParamResume[]>([]);
  const [chargement, setChargement] = useState(true);
  const [recherche, setRecherche] = useState("");

  useEffect(() => {
    let actif = true;
    setChargement(true);
    listerReferentielsParametrables({
      nature: natureFiltre || undefined,
    })
      .then((res) => {
        if (actif) setRows(res.referentiels ?? []);
      })
      .catch((e) => toast.error(messageErreurApi(e)))
      .finally(() => {
        if (actif) setChargement(false);
      });
    return () => {
      actif = false;
    };
  }, [natureFiltre]);

  const filtrés = useMemo(() => {
    const q = recherche.trim().toLowerCase();
    if (!q) return rows;
    return rows.filter(
      (r) =>
        r.code.toLowerCase().includes(q) ||
        r.libelle.toLowerCase().includes(q),
    );
  }, [rows, recherche]);

  return (
    <div className="flex flex-col gap-6">
      <SofPageHeader
        eyebrow={
          <Link
            to="/sof/referentiels/regles-flechage"
            className="inline-flex w-fit items-center gap-1.5 text-[13px] font-medium text-[#1e6650] hover:underline"
            style={{ fontFamily: '"IBM Plex Sans", sans-serif' }}
          >
            <ArrowLeft size={14} />
            Règles de fléchage
          </Link>
        }
        title="Référentiels paramétrables"
        description="Listes, grilles et tables de décision — structure et données pilotées par l'API."
      />

      <CardShell title="Catalogue">
        <div className="mb-4 flex flex-wrap items-center gap-3">
          <label className="flex items-center gap-2 text-[13px] text-[#475569]">
            Nature
            <select
              className={champCls}
              value={natureFiltre}
              onChange={(e) => {
                const v = e.target.value;
                const next = new URLSearchParams(searchParams);
                if (v) next.set("nature", v);
                else next.delete("nature");
                setSearchParams(next, { replace: true });
              }}
            >
              {NATURES.map((n) => (
                <option key={n || "all"} value={n}>
                  {n || "Toutes"}
                </option>
              ))}
            </select>
          </label>
          <input
            className={`${champCls} min-w-[220px] flex-1`}
            placeholder="Rechercher code ou libellé…"
            value={recherche}
            onChange={(e) => setRecherche(e.target.value)}
          />
        </div>

        {chargement ? (
          <SofChargement minHeight={160} />
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full border-collapse text-left">
              <thead>
                <tr className="border-b border-[#e2e8f0]">
                  <th className={thCls}>Code</th>
                  <th className={thCls}>Libellé</th>
                  <th className={thCls}>Nature</th>
                  <th className={thCls}>Version en vigueur</th>
                  <th className={thCls}>Brouillon</th>
                  <th className={`${thCls} text-right`}>Lignes</th>
                </tr>
              </thead>
              <tbody>
                {filtrés.map((r) => (
                  <tr
                    key={r.code}
                    className="border-b border-[#f1f5f9] hover:bg-[#f8fafc]"
                  >
                    <td className={tdCls}>
                      <Link
                        to={`/sof/referentiels/parametrables/${encodeURIComponent(r.code)}`}
                        className="font-semibold text-[#1e6650] hover:underline"
                        style={{ fontFamily: MONO }}
                      >
                        {r.code}
                      </Link>
                    </td>
                    <td className={tdCls}>{r.libelle}</td>
                    <td className={tdCls}>
                      <span className="rounded bg-[#f1f5f9] px-1.5 py-0.5 text-[11px] font-semibold tracking-wide text-[#475569]">
                        {r.nature}
                      </span>
                    </td>
                    <td className={tdCls}>
                      {r.version_en_vigueur ? (
                        <span style={{ fontFamily: MONO }}>
                          #{r.version_en_vigueur.numero} ·{" "}
                          {dateFr(r.version_en_vigueur.date_effet)}
                        </span>
                      ) : (
                        "—"
                      )}
                    </td>
                    <td className={tdCls}>
                      {r.brouillon ? (
                        <span className="text-[#c9960a]" style={{ fontFamily: MONO }}>
                          #{r.brouillon.numero}
                        </span>
                      ) : (
                        "—"
                      )}
                    </td>
                    <td
                      className={`${tdCls} text-right`}
                      style={{ fontFamily: MONO }}
                    >
                      {r.nombre_lignes}
                    </td>
                  </tr>
                ))}
                {filtrés.length === 0 ? (
                  <tr>
                    <td
                      colSpan={6}
                      className="px-2.5 py-8 text-center text-[13px] text-[#64748b]"
                    >
                      Aucun référentiel.
                    </td>
                  </tr>
                ) : null}
              </tbody>
            </table>
          </div>
        )}
      </CardShell>
    </div>
  );
}
