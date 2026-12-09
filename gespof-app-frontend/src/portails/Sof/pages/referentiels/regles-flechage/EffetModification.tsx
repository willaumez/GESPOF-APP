import type { EffetFlechage } from "@/portails/Sof/types/regles-flechage.interface";
import { montantFcfa, TEXTES } from "./libelles";

/** Effet d'une modification, en clair : cas de test, puis opérations réelles (brief §4.4). */
export function EffetModification({ effet }: { effet: EffetFlechage }) {
  const ops = effet.operations;
  return (
    <div className="text-[14px]" aria-label="Effet de la modification">
      {effet.par_type.map((t) => {
        const n = t.cas_test.changent;
        return (
          <div key={t.table} className="mb-1.5">
            <strong>{t.libelle}</strong> : sur {t.cas_test.total.toLocaleString("fr-FR")} cas de test,{" "}
            {n === 0 ? "aucun ne change de ligne." : `${n.toLocaleString("fr-FR")} ${n > 1 ? "changent" : "change"} de ligne.`}
            {t.cas_test.exemples.length > 0 ? (
              <ul className="mt-1 list-disc pl-5">
                {t.cas_test.exemples.map((e, i) => (
                  <li key={`${e.texte}-${i}`}>
                    {e.texte} : {e.avant} → <strong>{e.apres}</strong>
                  </li>
                ))}
                {n > t.cas_test.exemples.length ? <li>et {n - t.cas_test.exemples.length} autres</li> : null}
              </ul>
            ) : null}
          </div>
        );
      })}
      {ops ? (
        <div className="mt-2">
          <strong>Opérations réelles de {ops.de} à {ops.a}</strong> :{" "}
          {!ops.disponible
            ? TEXTES.pasDeDonneesLocales
            : ops.changent === 0
              ? `aucune des ${ops.nombre.toLocaleString("fr-FR")} opérations ne change de ligne.`
              : `${ops.changent.toLocaleString("fr-FR")} opération${ops.changent > 1 ? "s" : ""} sur ${ops.nombre.toLocaleString("fr-FR")}, pour ${montantFcfa(ops.montant_change)}, change${ops.changent > 1 ? "nt" : ""} de ligne.`}
          {ops.repartition.length > 0 ? (
            <ul className="mt-1 list-disc pl-5">
              {ops.repartition.map((r, i) => (
                <li key={i}>
                  {r.de.code ? `${r.de.code} · ` : ""}
                  {r.de.libelle} → <strong>{r.vers.code ? `${r.vers.code} · ` : ""}{r.vers.libelle}</strong> : {r.nombre}{" "}
                  opération{r.nombre > 1 ? "s" : ""}, {montantFcfa(r.montant)}
                </li>
              ))}
            </ul>
          ) : null}
        </div>
      ) : null}
      {effet.sans_effet ? (
        <p className="mt-2 rounded-md bg-[#fffbea] px-2.5 py-1.5 text-[13.5px] text-[#5b4a12]">{TEXTES.sansEffet}</p>
      ) : null}
    </div>
  );
}
