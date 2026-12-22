import { useState } from "react";
import { Link } from "react-router-dom";
import type {
  ParTypeFlechageVue,
  RegleFlechageSimple,
  ReglagesFlechageVue,
  TypeOperationCode,
} from "@/portails/Sof/types/regles-flechage.interface";
import { cn } from "@/shared/lib/utils";
import { estRegleCorrespondant, LienCorrespondants } from "./LienCorrespondants";
import { TEXTES } from "./libelles";
import { BOUTON, BOUTON_PETIT, CARTE, CHAMP, MONO } from "./styles";

/**
 * Onglet « Par type d'opération » : pour chaque type, les opérations jamais comptées, puis les
 * règles numérotées dans leur ordre d'application ; en bas, les réglages avancés.
 */
export function VueParType({
  vue,
  estChef,
  onAjouter,
  onChangerLigne,
  onRetirer,
  onChangerTitre,
  onChangerPrefixeAd,
  occupe = false,
}: {
  vue: ParTypeFlechageVue;
  estChef: boolean;
  onAjouter: (type: TypeOperationCode) => void;
  onChangerLigne: (regle: RegleFlechageSimple) => void;
  onRetirer: (regle: RegleFlechageSimple) => void;
  onChangerTitre: (regle: RegleFlechageSimple, titre: number) => void;
  onChangerPrefixeAd: (annee: number, prefixe: number) => void;
  occupe?: boolean;
}) {
  return (
    <div>
      <p className="mb-3 text-[14px] text-[#64748b]">{TEXTES.ordreAuto}</p>
      <div className="grid gap-3.5">
        {vue.types.map((t) => (
          <section key={t.type} aria-label={t.libelle} className={cn(CARTE, "p-3.5")}>
            <h2 className="text-[18px] font-semibold text-[#0f172a]">{t.libelle}</h2>
            <p className="mb-2.5 text-[14px] text-[#64748b]">{t.description}</p>

            {t.exclusions.length > 0 ? (
              <div className="mb-2.5 rounded-[10px] bg-[#fbeae3] px-3 py-2.5 text-[14.5px]">
                <strong className="text-[#b4441f]">{TEXTES.jamaisComptes}</strong>
                <ul className="mt-1 list-disc pl-5">
                  {t.exclusions.map((r) => (
                    <li key={r.cle}>
                      {r.phrase}
                      {r.raison ? <span className="text-[#64748b]"> ({r.raison})</span> : null}
                    </li>
                  ))}
                </ul>
              </div>
            ) : null}

            <ol className="m-0 list-none p-0">
              {t.regles.map((r) => (
                <li
                  key={r.cle}
                  className={cn(
                    "grid grid-cols-[28px_minmax(0,1fr)] items-baseline gap-2 border-t border-[#e2e8f0] px-1 py-1.5 text-[14.5px] sm:grid-cols-[28px_minmax(0,1fr)_auto_auto]",
                    r.etat !== "en_vigueur" && "bg-[#fffbea]",
                  )}
                >
                  <span className="text-[13px] font-semibold text-[#64748b]" style={{ fontFamily: MONO }}>
                    {r.ordre}
                  </span>
                  <span>
                    {r.phrase}
                    {r.note ? <span className="block text-[12.5px] text-[#64748b]">{r.note}</span> : null}
                  </span>
                  <span className="whitespace-nowrap font-semibold text-[#1e6650]" style={{ fontFamily: MONO }}>
                    → {r.code} <span className="font-sans font-medium text-[#64748b]">{r.libelle_code ?? ""}</span>
                  </span>
                  {estChef && !estRegleCorrespondant(t.type) ? (
                    <span className="flex gap-1.5">
                      <button type="button" className={BOUTON_PETIT} onClick={() => onChangerLigne(r)}>
                        {TEXTES.changerLigne}
                      </button>
                      {r.etat === "ajoutee" ? (
                        <button type="button" className={BOUTON_PETIT} onClick={() => onRetirer(r)}>
                          {TEXTES.retirer}
                        </button>
                      ) : null}
                    </span>
                  ) : null}
                </li>
              ))}
            </ol>
            {estRegleCorrespondant(t.type) ? (
              <p className="mt-2.5 mb-0 rounded-[10px] border border-[#bfdccf] bg-[#f0f8f4] px-3 py-2.5 text-[14px] text-[#0f172a]">
                {TEXTES.correspondants} <LienCorrespondants>{TEXTES.correspondantsLien}</LienCorrespondants>.
              </p>
            ) : null}
            {estChef && t.ajout ? (
              <div className="mt-2.5">
                <button type="button" className={BOUTON} onClick={() => onAjouter(t.type)}>
                  {TEXTES.ajouterRegle}
                </button>
              </div>
            ) : null}
          </section>
        ))}
      </div>

      {vue.reglages ? (
        <ReglagesAvances
          reglages={vue.reglages}
          titres={vue.titres}
          estChef={estChef}
          onChangerTitre={onChangerTitre}
          onChangerPrefixeAd={onChangerPrefixeAd}
          occupe={occupe}
        />
      ) : null}
    </div>
  );
}

function ReglagesAvances({
  reglages,
  titres,
  estChef,
  onChangerTitre,
  onChangerPrefixeAd,
  occupe,
}: {
  reglages: ReglagesFlechageVue;
  titres: { valeur: number; libelle: string }[];
  estChef: boolean;
  onChangerTitre: (regle: RegleFlechageSimple, titre: number) => void;
  onChangerPrefixeAd: (annee: number, prefixe: number) => void;
  occupe: boolean;
}) {
  const [prefixe, setPrefixe] = useState(String(reglages.prefixe_ad.valeur));
  const titreSelonNature = reglages.tables.find((t) => t.table === "TITRE_AB");
  const autres = reglages.tables.filter((t) => t.table !== "TITRE_AB");

  return (
    <details className={cn(CARTE, "mt-4")}>
      <summary className="min-h-[44px] cursor-pointer px-3.5 py-3 font-semibold">{TEXTES.reglagesAvances}</summary>
      <div className="px-3.5 pb-3.5 text-[14.5px]">
        {titreSelonNature ? (
          <section aria-label={titreSelonNature.libelle}>
            <p className="font-semibold">
              {titreSelonNature.libelle}{" "}
              <span className="font-normal text-[#64748b]">(avances et crédits délégués, pour l'état d'exécution)</span>
            </p>
            <ul className="mt-1.5 flex flex-col gap-1.5">
              {titreSelonNature.regles.map((r) => (
                <li key={r.cle} className="flex flex-wrap items-center gap-2">
                  <span className={cn(r.etat !== "en_vigueur" && "bg-[#fffbea]")}>
                    {r.phrase} → <strong>{r.sortie}</strong>
                  </span>
                  {estChef ? (
                    <select
                      aria-label={`Titre pour : ${r.phrase}`}
                      className={cn(CHAMP, "min-h-[32px] w-auto py-0 text-[13px]")}
                      value={r.titre ?? ""}
                      disabled={occupe}
                      onChange={(e) => onChangerTitre(r, Number(e.target.value))}
                    >
                      <option value="0">sans titre</option>
                      {titres.map((t) => (
                        <option key={t.valeur} value={String(t.valeur)}>
                          {t.libelle}
                        </option>
                      ))}
                    </select>
                  ) : null}
                </li>
              ))}
            </ul>
          </section>
        ) : null}

        <section aria-label="Année des n° d'AD" className="mt-4">
          <p>
            <strong>Année des n° d'AD de l'exercice {reglages.prefixe_ad.annee}</strong> :{" "}
            {reglages.prefixe_ad.valeur}. Un n° d'AD qui commence par {reglages.prefixe_ad.valeur} est « de
            l'exercice », sinon « antérieur ».
          </p>
          {estChef && reglages.prefixe_ad.exercice_existe ? (
            <div className="mt-1.5 flex flex-wrap items-center gap-2">
              <input
                aria-label="Année des n° d'AD"
                className={cn(CHAMP, "w-24")}
                inputMode="numeric"
                value={prefixe}
                onChange={(e) => setPrefixe(e.target.value.replace(/\D/g, "").slice(0, 2))}
              />
              <button
                type="button"
                className={BOUTON_PETIT}
                disabled={occupe || prefixe === "" || Number(prefixe) === reglages.prefixe_ad.valeur}
                onClick={() => onChangerPrefixeAd(reglages.prefixe_ad.annee, Number(prefixe))}
              >
                Enregistrer
              </button>
            </div>
          ) : null}
        </section>

        <section aria-label="Compatibilité avec le classeur Excel" className="mt-4">
          <p>
            <strong>Compatibilité avec le classeur Excel</strong> :{" "}
            {reglages.compat_excel.compat_excel ? "activée" : "désactivée"}.{" "}
            {reglages.compat_excel.compat_excel
              ? "Les règles reproduisent le classeur, y compris son défaut connu sur les natures 6051 à 6053 (règlements, titre 3)."
              : "Les règles corrigent le défaut connu du classeur sur les natures 6051 à 6053 (règlements, titre 3)."}
          </p>
          {estChef ? (
            <p className="mt-1 text-[13px] text-[#64748b]">
              Ce réglage fait partie des paramètres de l'exercice :{" "}
              <Link to="/sof/referentiels/parametrables/PARAMETRES_EXERCICE" className="font-semibold text-[#1e6650] underline">
                le modifier dans les paramètres de l'exercice
              </Link>
              .
            </p>
          ) : null}
        </section>

        {autres.map((t) => (
          <section key={t.table} aria-label={t.libelle} className="mt-4">
            <p className="font-semibold">{t.libelle}</p>
            <ul className="mt-1 list-disc pl-5">
              {t.regles.map((r) => (
                <li key={r.cle}>
                  {r.phrase} → {r.sortie}
                </li>
              ))}
            </ul>
          </section>
        ))}
      </div>
    </details>
  );
}
