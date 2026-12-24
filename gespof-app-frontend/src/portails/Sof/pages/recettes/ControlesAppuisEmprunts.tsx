import { Fragment, useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { AlertTriangle, Info } from "lucide-react";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofUniteSeg } from "@/portails/Sof/components/SofUniteSeg";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import { cn } from "@/shared/lib/utils";
import type { UniteMontant } from "@/portails/Sof/lib/unite-montant";
import { optionsControlesAppuis, type SerieAppui } from "@/portails/Sof/api/recettes/traitement-appuis";
import { MOIS, afficher, codeLigne, nomMois } from "@/portails/Sof/components/recettes-appuis/commun";
import { Chargement, Section, Vide } from "@/portails/Sof/components/traitement-recettes/elements";
import {
  ENTETE,
  FOND_MOIS_PERIODE,
  LIGNE_SURVOL,
  LIGNE_TOTAL,
  MONO,
  TABLE,
  TD,
  TH,
  TH_MOIS_PERIODE,
  indexMoisPeriode,
  messageErreur,
} from "@/portails/Sof/components/traitement-recettes/styles";

/**
 * Recettes › Appuis, avances et emprunts › Contrôles : flux nets (émissions − remboursements) pour
 * recouper avec le tableau de bord « Opérations du Trésor », mois sans source, et plus tard le
 * contrôle état du service ↔ Oracle. Rien ici ne change la SROT.
 */
export default function ControlesAppuisEmprunts() {
  const contexte = useContexteRequetesSof();
  const [unite, setUnite] = useState<UniteMontant>("M");
  const requete = useQuery(optionsControlesAppuis(contexte));
  const courant = requete.data ? indexMoisPeriode(contexte.fin, Number(requete.data.exercice)) : null;

  const ligneSerie = (titre: string, serie: SerieAppui, classe?: string) => (
    <tr className={classe ?? LIGNE_SURVOL}>
      <td className={cn(TD, "sticky left-0 z-[1] whitespace-nowrap")}>{titre}</td>
      {serie.mois.map((m, i) => (
        <td
          key={MOIS[i]}
          className={cn(TD, "text-right whitespace-nowrap", Number(m) < 0 && "text-[#be123c]")}
          style={i === courant ? { ...MONO, ...FOND_MOIS_PERIODE } : MONO}
        >
          {afficher(m, unite)}
        </td>
      ))}
      <td className={cn(TD, "text-right font-semibold whitespace-nowrap", Number(serie.total) < 0 && "text-[#be123c]")} style={MONO}>
        {afficher(serie.total, unite)}
      </td>
    </tr>
  );

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Contrôles"
        description={`Exercice ${requete.data?.exercice ?? contexte.fin?.slice(0, 4) ?? "…"} : contrôles des appuis, avances et emprunts, sans effet sur la SROT.`}
        actions={<SofUniteSeg value={unite} onChange={setUnite} />}
      />
      {requete.isPending ? (
        <Chargement />
      ) : requete.isError ? (
        <Vide>{messageErreur(requete.error)}</Vide>
      ) : (
        <>
          <Section titre="Flux nets" sousTitre="Émissions ou tirages moins remboursements, par mois : à recouper avec le tableau de bord « Opérations du Trésor ».">
            {requete.data.flux_nets.length === 0 ? (
              <p className="m-0 px-4 py-3 text-[13px] text-[#64748b]">Aucune ligne n’a de remboursement dans le référentiel.</p>
            ) : (
              <div className="overflow-x-auto">
                <table className={cn(TABLE, "min-w-[1400px] text-[12px]")}>
                  <thead>
                    <tr className={ENTETE}>
                      <th className={cn(TH, "sticky left-0 z-[2] text-left")}>Ligne</th>
                      {MOIS.map((m, i) => (
                        <th key={m} className={cn(TH, "text-right", i === courant && TH_MOIS_PERIODE)}>
                          {m}
                        </th>
                      ))}
                      <th className={cn(TH, "text-right")}>Total</th>
                    </tr>
                  </thead>
                  <tbody>
                    {requete.data.flux_nets.map((f) => (
                      <Fragment key={f.id}>
                        {ligneSerie(`${f.libelle_agent} (${f.ligne_srot?.code ?? f.code_m?.code ?? ""})`, f.emissions)}
                        {ligneSerie(`Remboursements (${f.code_m_remboursement?.code ?? ""})`, f.remboursements, "italic [&>td]:bg-[#fafafa] [&>td]:text-[#64748b]")}
                        {ligneSerie(`Net · ${f.libelle_agent}`, f.net, LIGNE_TOTAL)}
                      </Fragment>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </Section>
          <Section titre="Mois sans source" sousTitre="Ligne sans état ni opération un mois, alors qu’elle en avait le mois précédent.">
            {requete.data.mois_sans_source.length === 0 ? (
              <p className="m-0 px-4 py-3 text-[13px] text-[#64748b]">Chaque ligne garde sa source, mois après mois.</p>
            ) : (
              <ul className="m-0 list-none divide-y divide-[#eef2f4] p-0">
                {requete.data.mois_sans_source.map((s) => (
                  <li key={s.id} className="flex items-start gap-2 px-4 py-2.5 text-[13px]">
                    <AlertTriangle size={15} className="mt-0.5 flex-none text-[#b45309]" />
                    <span>
                      <span className="text-[#1e6650]" style={MONO}>
                        {codeLigne(s.ligne_srot)}
                      </span>{" "}
                      {s.libelle_agent} : rien en {s.mois.map(nomMois).join(", ")}. Vérifier auprès du service {s.service || "fournisseur"}.
                    </span>
                  </li>
                ))}
              </ul>
            )}
          </Section>
          <Section titre="État du service ↔ Oracle" sousTitre="Comparaison des états reçus et des écritures Oracle.">
            <p className="m-0 flex items-start gap-2 px-4 py-3 text-[13px] text-[#64748b]">
              <Info size={15} className="mt-0.5 flex-none" />
              {requete.data.oracle.message}
            </p>
          </Section>
        </>
      )}
    </div>
  );
}
