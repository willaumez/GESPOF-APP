import { useState } from "react";
import { Link } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import { AlertTriangle, Info } from "lucide-react";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofUniteSeg } from "@/portails/Sof/components/SofUniteSeg";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import { cn } from "@/shared/lib/utils";
import { formaterSelonUnite, UNITE_MONTANT_DEFAUT, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import { optionsControlesRetenues, type ControlesRetenues as Controles } from "@/portails/Sof/api/recettes/traitement-retenues";
import { MOIS, REFERENTIEL, TRAITEMENT, nomMois } from "@/portails/Sof/components/recettes-retenues/commun";
import { Chargement, Section, Vide } from "@/portails/Sof/components/traitement-recettes/elements";
import { ENTETE, LIGNE_SURVOL, LIGNE_TOTAL, MONO, TABLE, TD, TH, messageErreur } from "@/portails/Sof/components/traitement-recettes/styles";

/**
 * Recettes › Retenues pension et CNAMGS › Contrôles : retenues, reversements et reste à reverser par
 * compte ; comptes sans mouvement ou hors référentiel ; plus tard, le contrôle fiche ↔ Oracle. Rien
 * ici ne change la SROT.
 */
export default function ControlesRetenues() {
  const contexte = useContexteRequetesSof();
  const [unite, setUnite] = useState<UniteMontant>(UNITE_MONTANT_DEFAUT);
  const requete = useQuery(optionsControlesRetenues(contexte));

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Contrôles"
        description={`Exercice ${requete.data?.annee ?? contexte.fin?.slice(0, 4) ?? "…"} : contrôles des retenues pension et CNAMGS, sans effet sur la SROT.`}
        actions={<SofUniteSeg value={unite} onChange={setUnite} />}
      />
      {requete.isPending ? (
        <Chargement />
      ) : requete.isError ? (
        <Vide>{messageErreur(requete.error)}</Vide>
      ) : !requete.data.execution ? (
        <Vide>
          La source n’a pas encore été lue pour cet exercice. Lisez-la depuis{" "}
          <Link className="font-semibold text-[#1e6650] underline" to={TRAITEMENT}>
            Traitement du mois
          </Link>
          .
        </Vide>
      ) : (
        <>
          {requete.data.reversements.map((r) => (
            <Reversements key={r.compte} suivi={r} unite={unite} />
          ))}
          <div className="@container">
            <div className="grid items-start gap-[18px] @min-[860px]:grid-cols-2">
              <Section titre="Comptes sans mouvement" sousTitre="Compte actif sans mouvement un mois, alors qu’il en avait le mois précédent.">
                {requete.data.sans_mouvement.length === 0 ? (
                  <p className="m-0 px-4 py-3 text-[13px] text-[#64748b]">Chaque compte a ses mouvements, mois après mois.</p>
                ) : (
                  <ul className="m-0 list-none divide-y divide-[#eef2f4] p-0">
                    {requete.data.sans_mouvement.map((s) => (
                      <li key={`${s.compte}-${s.mois}`} className="flex items-start gap-2 px-4 py-2.5 text-[13px]">
                        <AlertTriangle size={15} className="mt-0.5 flex-none text-[#b45309]" />
                        <span>
                          <span style={MONO}>{s.compte}</span> : aucun mouvement en {nomMois(s.mois)}. La fiche du mois manque peut-être.
                        </span>
                      </li>
                    ))}
                  </ul>
                )}
              </Section>
              <Section titre="Comptes hors référentiel" sousTitre="Lus dans les fiches, jamais comptés.">
                {requete.data.hors_referentiel.length === 0 ? (
                  <p className="m-0 px-4 py-3 text-[13px] text-[#64748b]">Tous les comptes lus sont dans le référentiel.</p>
                ) : (
                  <table className={TABLE}>
                    <tbody>
                      {requete.data.hors_referentiel.map((h) => (
                        <tr key={h.compte} className={LIGNE_SURVOL}>
                          <td className={TD}>
                            <span style={MONO}>{h.compte}</span>
                            <span className="block text-[11.5px] text-[#64748b]">{h.explication}</span>
                          </td>
                          <td className={cn(TD, "text-right")} style={MONO}>
                            {h.nombre.toLocaleString("fr-FR")}
                          </td>
                          <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                            {formaterSelonUnite(h.montant, unite)}
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                )}
                <p className="m-0 border-t border-[#e2e8f0] px-4 py-2 text-[12px] text-[#64748b]">
                  Un compte qui doit compter s’ajoute ou se réactive dans le{" "}
                  <Link className="font-semibold text-[#1e6650] underline" to={REFERENTIEL}>
                    référentiel
                  </Link>
                  .
                </p>
              </Section>
            </div>
          </div>
          <Section titre="Fiche de compte ↔ Oracle" sousTitre="Comparaison des fiches importées et des écritures Oracle.">
            <p className="m-0 flex items-start gap-2 px-4 py-3 text-[13px] text-[#64748b]">
              <Info size={15} className="mt-0.5 flex-none" />
              {requete.data.fiche_oracle.message}
            </p>
          </Section>
        </>
      )}
    </div>
  );
}

function Reversements({ suivi, unite }: { suivi: Controles["reversements"][number]; unite: UniteMontant }) {
  const { depenses, recettes } = suivi.correspondants;
  const reversements = suivi.mois.some((m) => Number(m.reversements) !== 0);
  if (!reversements && !depenses && !recettes) return null;
  const somme = (cle: "retenues" | "reversements") => suivi.mois.reduce((s, m) => s + Number(m[cle]), 0);
  return (
    <Section
      titre={`${suivi.libelle_ligne} (${suivi.compte})`}
      sousTitre={`Retenues (crédits, ligne ${suivi.ligne_srot.code}), reversements à la caisse (débits) et reste à reverser. Information seulement.`}
    >
      {depenses || recettes ? (
        <p className="m-0 flex items-start gap-2 border-b border-[#fde68a] bg-[#fffbeb] px-4 py-2.5 text-[12.5px] text-[#92400e]">
          <AlertTriangle size={15} className="mt-0.5 flex-none" />
          <span>
            Ce compte est aussi dans le référentiel des correspondants
            {depenses ? ` : ses reversements y sont comptés en dépenses (${depenses.code} · ${depenses.libelle})` : ""}
            {recettes ? `${depenses ? " ; ses crédits" : " : ses crédits"} y iraient en recettes (${recettes.code} · ${recettes.libelle}), en plus de la ligne ${suivi.ligne_srot.code} : vérifiez qu’ils ne sont pas comptés deux fois` : ""}.
          </span>
        </p>
      ) : null}
      <div className="overflow-x-auto">
        <table className={cn(TABLE, "min-w-[640px]")}>
          <thead>
            <tr className={ENTETE}>
              <th className={cn(TH, "text-left")}>Mois</th>
              <th className={cn(TH, "text-right")}>Retenues</th>
              <th className={cn(TH, "text-right")}>Reversements</th>
              <th className={cn(TH, "text-right")}>Reste à reverser</th>
            </tr>
          </thead>
          <tbody>
            {suivi.mois.map((m) => (
              <tr key={m.mois} className={LIGNE_SURVOL}>
                <td className={TD}>{MOIS[m.mois - 1]}</td>
                <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                  {formaterSelonUnite(m.retenues, unite)}
                </td>
                <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                  {formaterSelonUnite(m.reversements, unite)}
                </td>
                <td className={cn(TD, "text-right whitespace-nowrap", Number(m.reste) < 0 && "text-[#be123c]")} style={MONO}>
                  {formaterSelonUnite(m.reste, unite)}
                </td>
              </tr>
            ))}
            <tr className={LIGNE_TOTAL}>
              <td className={TD}>Exercice</td>
              <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                {formaterSelonUnite(somme("retenues"), unite)}
              </td>
              <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                {formaterSelonUnite(somme("reversements"), unite)}
              </td>
              <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                {formaterSelonUnite(suivi.mois.at(-1)?.reste ?? "0", unite)}
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </Section>
  );
}
