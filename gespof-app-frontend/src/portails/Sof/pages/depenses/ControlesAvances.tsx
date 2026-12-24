import { useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { CircleCheck, Info } from "lucide-react";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofUniteSeg } from "@/portails/Sof/components/SofUniteSeg";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import { cn } from "@/shared/lib/utils";
import { UNITE_MONTANT_DEFAUT, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import { optionsControlesAvances, type ControlesAvances as Controles } from "@/portails/Sof/api/depenses/traitement-avances";
import { afficher, nomMois } from "@/portails/Sof/components/depenses-avances/commun";
import { Chargement, Section, Vide } from "@/portails/Sof/components/traitement-recettes/elements";
import { ENTETE, LIGNE_SURVOL, LIGNE_TOTAL, MONO, TABLE, TD, TH, messageErreur } from "@/portails/Sof/components/traitement-recettes/styles";

/**
 * Dépenses › Avances au budget › Contrôles : hors SROT par motif, montants par compte (avec
 * l'exercice déduit), par titre budgétaire pour l'exécution, autres vérifications.
 */
export default function ControlesAvances() {
  const contexte = useContexteRequetesSof();
  const [unite, setUnite] = useState<UniteMontant>(UNITE_MONTANT_DEFAUT);
  const requete = useQuery(optionsControlesAvances(contexte));
  const c = requete.data;
  const mois = Number(contexte.fin?.slice(5, 7) ?? 0);
  const annee = contexte.fin?.slice(0, 4) ?? "";

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader title="Contrôles" description={`Avances au budget : cumul de janvier à ${nomMois(mois)} ${annee}.`} actions={<SofUniteSeg value={unite} onChange={setUnite} />} />
      {requete.isPending ? (
        <Chargement />
      ) : requete.isError || !c ? (
        <Vide>{messageErreur(requete.error)}</Vide>
      ) : (
        <>
          <HorsSrot controles={c} unite={unite} />
          <ParCompte controles={c} unite={unite} />
          <ParTitre controles={c} unite={unite} />
          <AutresVerifications controles={c} unite={unite} />
        </>
      )}
    </div>
  );
}

const nombre = (n: number) => n.toLocaleString("fr-FR");
const periode = (c: Controles) => `janvier à ${nomMois(c.mois)} ${c.exercice}`;
const somme = (montants: string[]) => montants.reduce((t, m) => t + Number(m), 0).toFixed(2);

function HorsSrot({ controles, unite }: { controles: Controles; unite: UniteMontant }) {
  return (
    <Section titre={`Hors SROT par motif · ${periode(controles)}`} sousTitre="Règlements que la chaîne ne reporte pas dans la SROT, et pourquoi.">
      {controles.hors_srot.length === 0 ? (
        <p className="m-0 px-4 py-3 text-[13px] text-[#64748b]">Aucun règlement hors SROT.</p>
      ) : (
        <table className={TABLE} data-testid="hors-srot-motifs">
          <thead>
            <tr className={ENTETE}>
              <th className={cn(TH, "text-left")}>Motif</th>
              <th className={cn(TH, "text-left")}>Pourquoi</th>
              <th className={cn(TH, "text-right")}>Lignes</th>
              <th className={cn(TH, "text-right")}>Montant</th>
            </tr>
          </thead>
          <tbody>
            {controles.hors_srot.map((h) => (
              <tr key={h.motif} className={LIGNE_SURVOL}>
                <td className={cn(TD, "font-semibold")}>{h.motif || "sans motif"}</td>
                <td className={cn(TD, "text-[#475569]")}>{h.explication ?? "—"}</td>
                <td className={cn(TD, "text-right")} style={MONO}>
                  {nombre(h.nb)}
                </td>
                <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                  {afficher(h.montant, unite)}
                </td>
              </tr>
            ))}
            <tr className={LIGNE_TOTAL}>
              <td className={TD} colSpan={3}>
                Total hors SROT
              </td>
              <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO} data-testid="total-hors-srot">
                {afficher(somme(controles.hors_srot.map((h) => h.montant)), unite)}
              </td>
            </tr>
          </tbody>
        </table>
      )}
    </Section>
  );
}

function ParCompte({ controles, unite }: { controles: Controles; unite: UniteMontant }) {
  return (
    <Section titre={`Par compte · ${periode(controles)}`} sousTitre="L’exercice de l’avance vient des 2 derniers chiffres du compte : un compte d’une année inattendue se voit ici.">
      {controles.par_compte.length === 0 ? (
        <p className="m-0 px-4 py-3 text-[13px] text-[#64748b]">Aucun règlement calculé.</p>
      ) : (
        <table className={TABLE} data-testid="par-compte">
          <thead>
            <tr className={ENTETE}>
              <th className={cn(TH, "text-left")}>Compte</th>
              <th className={cn(TH, "text-left")}>Exercice déduit</th>
              <th className={cn(TH, "text-right")}>Lignes</th>
              <th className={cn(TH, "text-right")}>Montant</th>
            </tr>
          </thead>
          <tbody>
            {controles.par_compte.map((p) => (
              <tr key={`${p.compte ?? "-"}-${p.exercice}`} className={LIGNE_SURVOL}>
                <td className={TD} style={MONO}>
                  {p.compte ?? "—"}
                </td>
                <td className={TD}>{p.libelle_exercice}</td>
                <td className={cn(TD, "text-right")} style={MONO}>
                  {nombre(p.nb)}
                </td>
                <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                  {afficher(p.montant, unite)}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
    </Section>
  );
}

function ParTitre({ controles, unite }: { controles: Controles; unite: UniteMontant }) {
  return (
    <Section titre={`Par titre budgétaire (exécution) · ${periode(controles)}`} sousTitre="Règlements retenus en SROT. Ce bloc alimente l’exécution budgétaire (avances au budget par titre).">
      {controles.par_titre.length === 0 ? (
        <p className="m-0 px-4 py-3 text-[13px] text-[#64748b]">Aucun règlement retenu.</p>
      ) : (
        <table className={TABLE} data-testid="par-titre">
          <thead>
            <tr className={ENTETE}>
              <th className={cn(TH, "text-left")}>Titre</th>
              <th className={cn(TH, "text-right")}>Avance de l’exercice</th>
              <th className={cn(TH, "text-right")}>Avance antérieure</th>
              <th className={cn(TH, "text-right")}>Total</th>
            </tr>
          </thead>
          <tbody>
            {controles.par_titre.map((t) => (
              <tr key={t.titre} className={LIGNE_SURVOL}>
                <td className={TD}>{t.titre === 0 ? "Sans titre budgétaire" : `${t.titre} · ${t.libelle}`}</td>
                {[t.ex, t.ant, t.total].map((m, i) => (
                  <td key={i} className={cn(TD, "text-right whitespace-nowrap", i === 2 && "font-semibold")} style={MONO}>
                    {afficher(m, unite)}
                  </td>
                ))}
              </tr>
            ))}
            <tr className={LIGNE_TOTAL}>
              <td className={TD}>Total</td>
              {(["ex", "ant", "total"] as const).map((cle) => (
                <td key={cle} className={cn(TD, "text-right whitespace-nowrap")} style={MONO} data-testid={`titres-${cle}`}>
                  {afficher(somme(controles.par_titre.map((t) => t[cle])), unite)}
                </td>
              ))}
            </tr>
          </tbody>
        </table>
      )}
    </Section>
  );
}

function AutresVerifications({ controles, unite }: { controles: Controles; unite: UniteMontant }) {
  const points = [
    {
      ok: controles.cles_en_double.length === 0,
      texte:
        controles.cles_en_double.length === 0
          ? `Clé poste + date + n° de règlement + ligne unique pour chaque règlement de ${nomMois(controles.mois)}.`
          : `${controles.cles_en_double.length} clé(s) poste + date + n° de règlement + ligne en double : ${controles.cles_en_double.map((k) => k.cle).join(", ")}.`,
    },
    {
      ok: controles.decisions_sans_objet.length === 0,
      texte:
        controles.decisions_sans_objet.length === 0
          ? "Toutes les décisions portent sur des lignes à classer ou sans nature."
          : `${controles.decisions_sans_objet.length} décision(s) sans objet : le règlement n’est plus à décider (${controles.decisions_sans_objet.map((d) => d.cle).join(", ")}).`,
    },
    {
      ok: controles.fleche_etranger.nb === 0,
      texte:
        controles.fleche_etranger.nb === 0
          ? "Seule la chaîne écrit la part des avances dans la SROT."
          : `${nombre(controles.fleche_etranger.nb)} ligne(s) de la SROT sous la source des avances ne viennent pas de la chaîne (${afficher(controles.fleche_etranger.montant, unite)}) : relancez le calcul des mois concernés.`,
    },
  ];
  return (
    <Section titre="Autres vérifications">
      <ul className="m-0 list-none divide-y divide-[#eef2f4] p-0">
        {points.map((p) => (
          <li key={p.texte} className="flex items-start gap-2.5 px-4 py-3 text-[13px]">
            {p.ok ? <CircleCheck size={16} className="mt-0.5 flex-none text-[#1e6650]" /> : <Info size={16} className="mt-0.5 flex-none text-[#b45309]" />}
            {p.texte}
          </li>
        ))}
      </ul>
    </Section>
  );
}
