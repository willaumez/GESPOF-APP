import { useEffect, useMemo, useState, type ReactNode } from "react";
import { Loader2, Play } from "lucide-react";
import { toast } from "sonner";
import {
  lireValeursFlechage,
  testerFlechage,
} from "@/portails/Sof/api/referentiels/regles-flechage";
import type {
  DomaineFlechageCode,
  OngletFlechageCode,
  ResultatTestFlechage,
} from "@/portails/Sof/types/regles-flechage.interface";
import { exerciceDeduitAvance, formaterDate } from "./format";

const MONO = '"IBM Plex Mono", ui-monospace, monospace';
const champCls =
  "h-[34px] w-full rounded-md border border-[#cbd5e1] bg-white px-2.5 text-[13px] text-[#0f172a] outline-none";

/** Champs saisis, par nom de champ du moteur (FlechageDeterministeService). */
type Saisie = Record<string, string>;

const SAISIE_DEFAUT: Record<OngletFlechageCode, Saisie> = {
  corr: { categorie: "Assurance Maladie CNAMGS", compte: "" },
  ord: { categorie: "REG", type: "EX", titre: "3", nature: "", mdr: "" },
  av: { compte: "", c_nop: "N", nature: "" },
  cd: { c_nop: "N", c_ref1: "", c_ref2: "" },
};

function Champ({ label, children }: { label: string; children: ReactNode }) {
  return (
    <label className="grid grid-cols-[92px_1fr] items-center gap-2 text-[12.5px] font-semibold text-[#334155]">
      {label}
      {children}
    </label>
  );
}

/** Entrées envoyées au testeur, selon l'onglet. */
export function entreesTest(
  onglet: OngletFlechageCode,
  saisie: Saisie,
  dateIso: string,
): Record<string, unknown> {
  switch (onglet) {
    case "corr":
      return { categorie: saisie.categorie, compte: saisie.compte };
    case "ord":
      return {
        categorie: saisie.categorie,
        type: saisie.type,
        titre: saisie.titre,
        nature: saisie.nature,
        mdr: saisie.mdr,
      };
    case "av":
      return {
        compte: saisie.compte,
        c_nop: saisie.c_nop,
        nature: saisie.nature,
        annee: Number(dateIso.slice(0, 4)),
      };
    case "cd":
      return { c_nop: saisie.c_nop, c_ref1: saisie.c_ref1, c_ref2: saisie.c_ref2 };
  }
}

export function domaineTest(onglet: OngletFlechageCode, sensCorr: "recette" | "depense"): DomaineFlechageCode {
  switch (onglet) {
    case "corr":
      return sensCorr === "recette" ? "corresp_recette" : "corresp_depense";
    case "av":
      return "avance";
    case "ord":
      return "reglement";
    case "cd":
      return "credit_delegue";
  }
}

/**
 * Testeur de la chaîne de l'onglet : ses champs sont les entrées de la chaîne. Le résultat
 * (code, libellé SROT, titres, version et règle retenue à chaque étape) est remonté à la page
 * pour surligner les règles retenues.
 */
export function TesteurFlechage({
  onglet,
  sensCorr,
  onSensCorr,
  dateDefaut,
  resultat,
  onResultat,
}: {
  onglet: OngletFlechageCode;
  sensCorr: "recette" | "depense";
  onSensCorr: (sens: "recette" | "depense") => void;
  dateDefaut: string;
  resultat: ResultatTestFlechage | null;
  onResultat: (r: ResultatTestFlechage | null) => void;
}) {
  const [saisie, setSaisie] = useState<Saisie>(SAISIE_DEFAUT[onglet]);
  const [date, setDate] = useState(dateDefaut);
  const [categories, setCategories] = useState<string[]>([]);
  const [enCours, setEnCours] = useState(false);
  const domaine = domaineTest(onglet, sensCorr);

  useEffect(() => {
    setSaisie(SAISIE_DEFAUT[onglet]);
    onResultat(null);
    // eslint-disable-next-line react-hooks/exhaustive-deps -- remise à zéro au changement d'onglet
  }, [onglet]);

  useEffect(() => setDate(dateDefaut), [dateDefaut]);

  // Catégories connues (règles en vigueur ∪ dernier lot Correspondants) pour la liste.
  useEffect(() => {
    if (onglet !== "corr") return;
    const controleur = new AbortController();
    lireValeursFlechage("CATEGORIE", domaine, date, { signal: controleur.signal })
      .then((r) => setCategories(r.valeurs.map((v) => v.valeur)))
      .catch(() => setCategories([]));
    return () => controleur.abort();
  }, [onglet, domaine, date]);

  const exerciceAvance = useMemo(
    () => (onglet === "av" ? exerciceDeduitAvance(saisie.compte ?? "", date) : null),
    [onglet, saisie.compte, date],
  );

  const maj = (cle: string) => (e: { target: { value: string } }) =>
    setSaisie((s) => ({ ...s, [cle]: e.target.value }));

  async function lancer() {
    setEnCours(true);
    try {
      const { resultat: r } = await testerFlechage({
        domaine,
        entrees: entreesTest(onglet, saisie, date),
        date,
      });
      onResultat(r);
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Test impossible.");
      onResultat(null);
    } finally {
      setEnCours(false);
    }
  }

  const champTexte = (cle: string, mono = true) => (
    <input
      value={saisie[cle] ?? ""}
      onChange={maj(cle)}
      className={champCls}
      style={mono ? { fontFamily: MONO } : undefined}
      aria-label={cle}
    />
  );

  return (
    <div className="flex flex-col gap-3">
      <section className="overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
        <div className="border-b border-[#e2e8f0]" style={{ padding: "12px 16px" }}>
          <span className="text-[15px] font-semibold text-[#0f172a]">Tester une opération</span>
        </div>
        <div className="flex flex-col gap-2.5 px-4 py-3.5">
          {onglet === "corr" ? (
            <>
              <Champ label="Sens">
                <select
                  value={sensCorr}
                  onChange={(e) => onSensCorr(e.target.value as "recette" | "depense")}
                  className={champCls}
                  aria-label="Sens"
                >
                  <option value="depense">Dépense</option>
                  <option value="recette">Recette</option>
                </select>
              </Champ>
              <Champ label="Catégorie">
                <input
                  value={saisie.categorie ?? ""}
                  onChange={maj("categorie")}
                  list="flechage-categories"
                  className={champCls}
                  aria-label="Catégorie"
                />
              </Champ>
              <datalist id="flechage-categories">
                {categories.map((c) => (
                  <option key={c} value={c} />
                ))}
              </datalist>
              {sensCorr === "depense" ? <Champ label="Compte C_IT">{champTexte("compte")}</Champ> : null}
            </>
          ) : null}

          {onglet === "ord" ? (
            <>
              <Champ label="Catégorie">
                <select value={saisie.categorie} onChange={maj("categorie")} className={champCls} aria-label="Catégorie">
                  <option value="REG">REG</option>
                  <option value="TPG">TPG</option>
                  <option value="AGC">AGC</option>
                </select>
              </Champ>
              <Champ label="Type">
                <select value={saisie.type} onChange={maj("type")} className={champCls} aria-label="Type">
                  <option value="EX">EX (exercice)</option>
                  <option value="ANT">ANT (antérieur)</option>
                </select>
              </Champ>
              <Champ label="Titre">{champTexte("titre")}</Champ>
              <Champ label="Nature">{champTexte("nature")}</Champ>
              <Champ label="MDR">{champTexte("mdr")}</Champ>
            </>
          ) : null}

          {onglet === "av" ? (
            <>
              <Champ label="Compte C_IT">{champTexte("compte")}</Champ>
              <Champ label="C_NOP">{champTexte("c_nop")}</Champ>
              <Champ label="Nature C_NAT">{champTexte("nature")}</Champ>
              <p className="m-0 text-[12px] text-[#64748b]">
                Exercice déduit :{" "}
                <strong className="text-[#0f172a]">{exerciceAvance ?? "—"}</strong>
                {exerciceAvance ? " (compte comparé à l'année de la date)" : ""}
              </p>
            </>
          ) : null}

          {onglet === "cd" ? (
            <>
              <Champ label="C_NOP">{champTexte("c_nop")}</Champ>
              <Champ label="N° d'AD">{champTexte("c_ref1")}</Champ>
              <Champ label="C_REF2">{champTexte("c_ref2")}</Champ>
            </>
          ) : null}

          <Champ label="Date">
            <input
              type="date"
              value={date}
              onChange={(e) => setDate(e.target.value)}
              className={champCls}
              aria-label="Date du test"
            />
          </Champ>

          <div className="flex justify-end pt-1">
            <button
              type="button"
              onClick={() => void lancer()}
              disabled={enCours}
              className="inline-flex h-[34px] items-center gap-1.5 rounded-md border px-3 text-[13px] font-semibold text-white disabled:opacity-50"
              style={{ background: "#2a7f62", borderColor: "#2a7f62" }}
            >
              {enCours ? <Loader2 size={14} className="animate-spin" /> : <Play size={14} fill="currentColor" />}
              Tester
            </button>
          </div>
        </div>
      </section>

      {resultat ? <ResultatTest resultat={resultat} /> : null}
    </div>
  );
}

function ResultatTest({ resultat }: { resultat: ResultatTestFlechage }) {
  const titre = resultat.titre_bud ?? resultat.titre;
  return (
    <section
      className="flex flex-col gap-2 rounded-lg border px-4 py-3.5 text-[13px]"
      style={{ background: resultat.trouve ? "#f0f7f4" : "#fff7ed", borderColor: resultat.trouve ? "#bfdccf" : "#fed7aa" }}
      aria-label="Résultat du test"
    >
      <div className="flex flex-wrap items-baseline gap-2">
        <span className="text-[13px] font-semibold text-[#334155]">Code</span>
        <span className="text-[16px] font-semibold" style={{ fontFamily: MONO, color: resultat.trouve ? "#1e6650" : "#9a3412" }}>
          {resultat.code ?? "NONE"}
        </span>
        {resultat.libelle ? <span className="text-[#334155]">{resultat.libelle}</span> : null}
      </div>
      <dl className="m-0 grid grid-cols-[110px_1fr] gap-x-2 gap-y-1 text-[12.5px] text-[#334155]">
        {titre !== null ? (
          <>
            <dt className="font-semibold">{resultat.titre_bud !== null ? "Titre budgétaire" : "Titre"}</dt>
            <dd className="m-0">{titre}</dd>
          </>
        ) : null}
        {resultat.type_exercice ? (
          <>
            <dt className="font-semibold">Exercice</dt>
            <dd className="m-0">{resultat.type_exercice}</dd>
          </>
        ) : null}
        {resultat.motif ? (
          <>
            <dt className="font-semibold">Motif</dt>
            <dd className="m-0">{resultat.motif}</dd>
          </>
        ) : null}
        {resultat.anomalies.length > 0 ? (
          <>
            <dt className="font-semibold">Anomalies</dt>
            <dd className="m-0 text-[#9a3412]">{resultat.anomalies.join(", ")}</dd>
          </>
        ) : null}
        <dt className="font-semibold">Règles au</dt>
        <dd className="m-0">
          {formaterDate(resultat.date)} · {resultat.variante.libelle}
        </dd>
      </dl>
      <ol className="m-0 flex list-none flex-col gap-1 border-t border-black/5 p-0 pt-2 text-[12px] text-[#334155]">
        {resultat.trace.map((e, i) => (
          <li key={`${e.table}-${i}`} style={{ fontFamily: MONO }}>
            {e.erreur ? (
              <span className="text-[#9a3412]">{e.erreur}</span>
            ) : e.ignoree ? (
              <span className="text-[#94a3b8]">
                {e.etape} · {e.table} ignorée (condition {e.condition})
              </span>
            ) : (
              <span>
                {e.etape} · {e.table} v{e.version ?? "?"} · règle {e.priorite ?? "aucune"}
                {e.motif ? ` · ${e.motif}` : ""}
              </span>
            )}
          </li>
        ))}
      </ol>
    </section>
  );
}
