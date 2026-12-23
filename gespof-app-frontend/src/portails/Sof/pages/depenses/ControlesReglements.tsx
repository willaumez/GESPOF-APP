import { useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { CircleCheck, Info } from "lucide-react";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofUniteSeg } from "@/portails/Sof/components/SofUniteSeg";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import { cn } from "@/shared/lib/utils";
import { UNITE_MONTANT_DEFAUT, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import { optionsControlesReglements, type ControlesReglements, type NombreMontant } from "@/portails/Sof/api/depenses/traitement-reglements";
import { afficher, nomMois } from "@/portails/Sof/components/depenses-reglements/commun";
import { TableReglements } from "@/portails/Sof/components/depenses-reglements/TableReglements";
import { Chargement, Section, Vide } from "@/portails/Sof/components/traitement-recettes/elements";
import { ENTETE, LIGNE_SURVOL, MONO, TABLE, TD, TH, messageErreur } from "@/portails/Sof/components/traitement-recettes/styles";

/**
 * Dépenses › Règlements sur ordonnances › Contrôles : hors SROT par motif, rapprochement avec
 * l'exécution budgétaire (information, pas un blocage), doublons et autres vérifications.
 */
export default function ControlesReglements() {
  const contexte = useContexteRequetesSof();
  const [unite, setUnite] = useState<UniteMontant>(UNITE_MONTANT_DEFAUT);
  const requete = useQuery(optionsControlesReglements(contexte));
  const c = requete.data;
  const mois = Number(contexte.fin?.slice(5, 7) ?? 0);
  const annee = contexte.fin?.slice(0, 4) ?? "";

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Contrôles"
        description={`Règlements sur ordonnances : ${nomMois(mois)} ${annee}, et cumul de l’exercice à ce mois.`}
        actions={<SofUniteSeg value={unite} onChange={setUnite} />}
      />
      {requete.isPending ? (
        <Chargement />
      ) : requete.isError || !c ? (
        <Vide>{messageErreur(requete.error)}</Vide>
      ) : (
        <>
          <HorsSrot controles={c} unite={unite} />
          <Rapprochement controles={c} unite={unite} />
          <Section
            titre={`Doublons écartés · ${nomMois(c.mois)}`}
            sousTitre={`Identiques sur les 20 colonnes de comparaison : montrés, pas comptés. Exercice : ${c.doublons.exercice.nb} ligne(s), ${afficher(c.doublons.exercice.montant, unite)}.`}
          >
            {c.doublons.mois.length === 0 ? <p className="m-0 px-4 py-3 text-[13px] text-[#64748b]">Aucun doublon ce mois-ci.</p> : <TableReglements lignes={c.doublons.mois} unite={unite} resultat={false} />}
          </Section>
          <AutresVerifications controles={c} unite={unite} />
        </>
      )}
    </div>
  );
}

const nbMontant = (v: NombreMontant, unite: UniteMontant) => `${v.nb.toLocaleString("fr-FR")} · ${afficher(v.montant, unite)}`;

function HorsSrot({ controles, unite }: { controles: ControlesReglements; unite: UniteMontant }) {
  return (
    <Section titre="Hors SROT par motif" sousTitre="Règlements que les règles écartent de la SROT, avec la raison donnée par le référentiel.">
      {controles.hors_srot.length === 0 ? (
        <p className="m-0 px-4 py-3 text-[13px] text-[#64748b]">Aucun règlement hors SROT.</p>
      ) : (
        <table className={TABLE}>
          <thead>
            <tr className={ENTETE}>
              <th className={cn(TH, "text-left")}>Motif</th>
              <th className={cn(TH, "text-left")}>Pourquoi</th>
              <th className={cn(TH, "text-right")}>{`${nomMois(controles.mois)} (lignes · montant)`}</th>
              <th className={cn(TH, "text-right")}>Cumul (lignes · montant)</th>
            </tr>
          </thead>
          <tbody>
            {controles.hors_srot.map((h) => (
              <tr key={h.motif} className={LIGNE_SURVOL}>
                <td className={cn(TD, "font-semibold")}>{h.motif || "—"}</td>
                <td className={cn(TD, "text-[12.5px] text-[#475569]")}>{h.explication ?? "—"}</td>
                <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                  {nbMontant(h.mois, unite)}
                </td>
                <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                  {nbMontant(h.cumul, unite)}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
    </Section>
  );
}

function Rapprochement({ controles, unite }: { controles: ControlesReglements; unite: UniteMontant }) {
  const r = controles.rapprochement;
  const groupes = (titre: string, liste: ControlesReglements["rapprochement"]["chaine_seulement"]) =>
    liste.length === 0 ? null : (
      <div className="px-4 py-3 text-[13px]">
        <div className="font-semibold text-[#0f172a]">{titre}</div>
        <ul className="m-0 mt-1 list-disc pl-5 text-[#475569]">
          {liste.map((g) => (
            <li key={g.libelle}>
              {g.libelle} : {nbMontant(g, unite)}
            </li>
          ))}
        </ul>
      </div>
    );
  return (
    <Section
      titre="Rapprochement avec l’exécution budgétaire"
      sousTitre={
        r.mois.length > 0
          ? `Mêmes règlements du lot, mois ${r.mois.map(nomMois).join(", ")} : retenus par la chaîne et périmètre de l’exécution. Information, pas un blocage.`
          : "Information, pas un blocage."
      }
    >
      {r.message ? (
        <p className="m-0 px-4 py-3 text-[13px] text-[#64748b]">{r.message}</p>
      ) : (
        <>
          <table className={TABLE}>
            <thead>
              <tr className={ENTETE}>
                <th className={cn(TH, "text-left")}>Titre</th>
                <th className={cn(TH, "text-right")}>Chaîne (retenu)</th>
                <th className={cn(TH, "text-right")}>Exécution</th>
                <th className={cn(TH, "text-right")}>Écart</th>
              </tr>
            </thead>
            <tbody>
              {r.titres.map((t) => (
                <tr key={t.titre} className={LIGNE_SURVOL}>
                  <td className={TD}>Titre {t.titre}</td>
                  {[t.chaine, t.execution, t.ecart].map((m, i) => (
                    <td key={i} className={cn(TD, "text-right whitespace-nowrap", i === 2 && Number(m) !== 0 && "font-semibold text-[#b45309]")} style={MONO}>
                      {afficher(m, unite)}
                    </td>
                  ))}
                </tr>
              ))}
            </tbody>
          </table>
          {r.chaine_seulement.length === 0 && r.execution_seulement.length === 0 ? (
            <p className="m-0 flex items-center gap-1.5 border-t border-[#e2e8f0] px-4 py-2 text-[12.5px] text-[#1e6650]">
              <CircleCheck size={15} /> Aucun écart : la chaîne et l’exécution retiennent les mêmes règlements.
            </p>
          ) : (
            <div className="border-t border-[#e2e8f0]">
              {groupes("Retenus par la chaîne, hors du périmètre de l’exécution", r.chaine_seulement)}
              {groupes("Dans le périmètre de l’exécution, non retenus par la chaîne", r.execution_seulement)}
            </div>
          )}
        </>
      )}
    </Section>
  );
}

function AutresVerifications({ controles, unite }: { controles: ControlesReglements; unite: UniteMontant }) {
  const points = [
    {
      ok: controles.cles_en_double.length === 0,
      texte:
        controles.cles_en_double.length === 0
          ? "Clé ordonnance + n° + date unique pour chaque règlement compté du mois."
          : `${controles.cles_en_double.length} clé(s) ordonnance + n° + date en double après les doublons : ${controles.cles_en_double.map((k) => k.cle).join(", ")}.`,
    },
    {
      ok: controles.decisions_sans_objet.length === 0,
      texte:
        controles.decisions_sans_objet.length === 0
          ? "Toutes les décisions portent sur des règlements à classer."
          : `${controles.decisions_sans_objet.length} décision(s) sans objet : une règle classe maintenant ces règlements (${controles.decisions_sans_objet.map((d) => d.cle).join(", ")}).`,
    },
    {
      ok: controles.fleche_etranger.nb === 0,
      texte:
        controles.fleche_etranger.nb === 0
          ? "Seule la chaîne écrit la part des règlements dans la SROT."
          : `${controles.fleche_etranger.nb} ligne(s) de la SROT sous la source des règlements ne viennent pas de la chaîne (${afficher(controles.fleche_etranger.montant, unite)}) : relancez le calcul des mois concernés.`,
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
