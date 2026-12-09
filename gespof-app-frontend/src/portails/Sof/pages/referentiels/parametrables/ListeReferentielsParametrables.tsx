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
import { estTableFlechage, etatEnMots, NATURES_EN_MOTS } from "./en-clair";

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
        r.libelle.toLowerCase().includes(q) ||
        NATURES_EN_MOTS[r.nature].un.toLowerCase().includes(q),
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
        description="Listes de valeurs, grilles et tables de règles utilisées par l'application. Les règles de fléchage se lisent aussi en phrases dans « Règles de fléchage »."
      />

      <CardShell title="Catalogue">
        <div className="mb-4 flex flex-wrap items-center gap-3">
          <label className="flex items-center gap-2 text-[13px] text-[#475569]">
            Genre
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
                  {n ? NATURES_EN_MOTS[n].plusieurs : "Tous"}
                </option>
              ))}
            </select>
          </label>
          <input
            className={`${champCls} min-w-[220px] flex-1`}
            placeholder="Rechercher par nom ou code…"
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
                  <th className={thCls}>Nom</th>
                  <th className={thCls}>Genre</th>
                  <th className={thCls}>État</th>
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
                      >
                        {r.libelle}
                      </Link>
                      <div className="text-[11.5px] text-[#64748b]" style={{ fontFamily: MONO }}>
                        {r.code}
                      </div>
                      {estTableFlechage(r.code) ? (
                        <Link
                          to="/sof/referentiels/regles-flechage?onglet=types"
                          className="text-[12px] text-[#1e6650] underline"
                        >
                          Lire en phrases
                        </Link>
                      ) : null}
                    </td>
                    <td className={tdCls}>
                      <span className="rounded bg-[#f1f5f9] px-1.5 py-0.5 text-[12px] font-medium text-[#475569]">
                        {NATURES_EN_MOTS[r.nature].un}
                      </span>
                    </td>
                    <td className={tdCls}>
                      {etatEnMots(r.version_en_vigueur)}
                      {r.brouillon ? (
                        <span className="ml-2 rounded-full bg-[#fde68a] px-2 py-px text-[11.5px] font-semibold text-[#5b4a12]">
                          Brouillon en cours
                        </span>
                      ) : null}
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
                      colSpan={4}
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
