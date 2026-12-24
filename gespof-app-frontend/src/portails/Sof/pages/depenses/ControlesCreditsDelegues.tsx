import { useState } from "react";
import { Link } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import { CircleCheck, Info, Upload } from "lucide-react";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofUniteSeg } from "@/portails/Sof/components/SofUniteSeg";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import { cn } from "@/shared/lib/utils";
import { UNITE_MONTANT_DEFAUT, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import { optionsControlesCreditsDelegues, type ControlesCreditsDelegues } from "@/portails/Sof/api/depenses/traitement-credits-delegues";
import { IMPORT_DC, afficher, nomMois } from "@/portails/Sof/components/depenses-credits-delegues/commun";
import { Chargement, Section, Vide } from "@/portails/Sof/components/traitement-recettes/elements";
import { ENTETE, LIGNE_SURVOL, LIGNE_TOTAL, MONO, TABLE, TD, TH, dateFr, dateHeureFr, messageErreur } from "@/portails/Sof/components/traitement-recettes/styles";

/**
 * Dépenses › Crédits délégués › Contrôles : préfixes des n° d'AD rencontrés, rapprochement avec la
 * situation DC (information, pas un blocage), montants par titre, autres vérifications.
 */
export default function ControlesCreditsDelegues() {
  const contexte = useContexteRequetesSof();
  const [unite, setUnite] = useState<UniteMontant>(UNITE_MONTANT_DEFAUT);
  const requete = useQuery(optionsControlesCreditsDelegues(contexte));
  const c = requete.data;
  const mois = Number(contexte.fin?.slice(5, 7) ?? 0);
  const annee = contexte.fin?.slice(0, 4) ?? "";

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Contrôles"
        description={`Crédits délégués : cumul de janvier à ${nomMois(mois)} ${annee}.`}
        actions={<SofUniteSeg value={unite} onChange={setUnite} />}
      />
      {requete.isPending ? (
        <Chargement />
      ) : requete.isError || !c ? (
        <Vide>{messageErreur(requete.error)}</Vide>
      ) : (
        <>
          <Prefixes controles={c} unite={unite} />
          <RapprochementDc controles={c} unite={unite} />
          <ParTitre controles={c} unite={unite} />
          <AutresVerifications controles={c} unite={unite} />
        </>
      )}
    </div>
  );
}

const nombre = (n: number) => n.toLocaleString("fr-FR");

function Prefixes({ controles, unite }: { controles: ControlesCreditsDelegues; unite: UniteMontant }) {
  return (
    <Section
      titre={`Préfixes des n° d’AD rencontrés · ${controles.exercice}`}
      sousTitre={
        controles.prefixe_ad !== null
          ? `Un n° d’AD qui commence par ${controles.prefixe_ad} est un crédit de l’exercice. À regarder en janvier : un préfixe inattendu se voit ici.`
          : "Le préfixe de l’exercice n’est pas renseigné (page Exercice)."
      }
    >
      {controles.prefixes.length === 0 ? (
        <p className="m-0 px-4 py-3 text-[13px] text-[#64748b]">Aucun règlement calculé.</p>
      ) : (
        <table className={TABLE}>
          <thead>
            <tr className={ENTETE}>
              <th className={cn(TH, "text-left")}>Préfixe</th>
              <th className={cn(TH, "text-left")}>Exercice donné</th>
              <th className={cn(TH, "text-right")}>Lignes</th>
              <th className={cn(TH, "text-right")}>Montant</th>
            </tr>
          </thead>
          <tbody>
            {controles.prefixes.map((p) => (
              <tr key={`${p.prefixe ?? "-"}-${p.exercice}`} className={LIGNE_SURVOL} data-testid="prefixe">
                <td className={cn(TD, p.prefixe === null && "text-[#b45309]")} style={p.prefixe !== null ? MONO : undefined}>
                  {p.libelle}
                </td>
                <td className={TD}>{p.prefixe === null ? `À confirmer (${p.libelle_exercice.toLowerCase()} proposé)` : p.libelle_exercice}</td>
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

function RapprochementDc({ controles, unite }: { controles: ControlesCreditsDelegues; unite: UniteMontant }) {
  const r = controles.rapprochement_dc;
  return (
    <Section
      titre="Rapprochement avec la situation DC (pour information)"
      sousTitre={
        r.depot
          ? `Fichier ${r.depot.fichier_nom}${r.depot.fin ? ` au ${dateFr(r.depot.fin)}` : ""}, déposé le ${dateHeureFr(r.depot.depose_le)}. Les deux sources n’ont pas forcément la même date : c’est une information, pas un blocage.`
          : "Information, pas un blocage."
      }
    >
      {r.message ? (
        <p className="m-0 flex flex-wrap items-center gap-2 px-4 py-3 text-[13px] text-[#64748b]">
          {r.message}
          <Link className="inline-flex items-center gap-1 font-semibold text-[#1e6650] underline" to={IMPORT_DC}>
            <Upload size={13} /> Imports › Extractions DC
          </Link>
        </p>
      ) : (
        <>
          <table className={TABLE}>
            <thead>
              <tr className={ENTETE}>
                <th className={cn(TH, "text-left")} />
                <th className={cn(TH, "text-right")}>N° d’AD</th>
                <th className={cn(TH, "text-right")}>Montant</th>
              </tr>
            </thead>
            <tbody>
              <tr className={LIGNE_SURVOL}>
                <td className={TD}>Règlements IG, crédits courants</td>
                <td className={cn(TD, "text-right")} style={MONO}>
                  {nombre(r.nb_ad_communs ?? 0)}
                </td>
                <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                  {afficher(r.total_ig_communs ?? "0", unite)}
                </td>
              </tr>
              <tr className={LIGNE_SURVOL}>
                <td className={TD}>Montant réglé DC, mêmes AD</td>
                <td className={cn(TD, "text-right")} style={MONO}>
                  {nombre(r.nb_ad_communs ?? 0)}
                </td>
                <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                  {afficher(r.total_dc_communs ?? "0", unite)}
                </td>
              </tr>
              <tr className={LIGNE_TOTAL}>
                <td className={TD} colSpan={2}>
                  Écart DC − IG
                </td>
                <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO} data-testid="ecart-dc">
                  {afficher(r.ecart ?? "0", unite)}
                </td>
              </tr>
            </tbody>
          </table>
          {(r.nb_ad_ig_absents_dc ?? 0) > 0 ? (
            <p className="m-0 border-t border-[#e2e8f0] px-4 py-2 text-[12.5px] text-[#475569]">
              {nombre(r.nb_ad_ig_absents_dc ?? 0)} n° d’AD de l’IG absent(s) de la situation DC : hors du rapprochement.
            </p>
          ) : null}
          {(r.ecarts ?? []).length > 0 ? (
            <div className="border-t border-[#e2e8f0]">
              <p className="m-0 px-4 pt-3 text-[12.5px] font-semibold text-[#0f172a]">
                Plus gros écarts par n° d’AD ({(r.ecarts ?? []).length} sur {nombre(r.nb_ecarts ?? 0)})
              </p>
              <table className={TABLE}>
                <thead>
                  <tr className={ENTETE}>
                    <th className={cn(TH, "text-left")}>N° d’AD</th>
                    <th className={cn(TH, "text-right")}>IG</th>
                    <th className={cn(TH, "text-right")}>DC</th>
                    <th className={cn(TH, "text-right")}>Écart</th>
                  </tr>
                </thead>
                <tbody>
                  {(r.ecarts ?? []).map((e) => (
                    <tr key={e.numero_ad} className={LIGNE_SURVOL}>
                      <td className={TD} style={MONO}>
                        {e.numero_ad}
                      </td>
                      {[e.ig, e.dc, e.ecart].map((m, i) => (
                        <td key={i} className={cn(TD, "text-right whitespace-nowrap", i === 2 && "font-semibold text-[#b45309]")} style={MONO}>
                          {afficher(m, unite)}
                        </td>
                      ))}
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          ) : (
            <p className="m-0 flex items-center gap-1.5 border-t border-[#e2e8f0] px-4 py-2 text-[12.5px] text-[#1e6650]">
              <CircleCheck size={15} /> Aucun écart sur les n° d’AD communs.
            </p>
          )}
        </>
      )}
    </Section>
  );
}

function ParTitre({ controles, unite }: { controles: ControlesCreditsDelegues; unite: UniteMontant }) {
  const titres = [...new Set(controles.par_titre.map((t) => t.titre))].sort((a, b) => a - b);
  const exercices = [...new Map(controles.par_titre.map((t) => [t.exercice.code, t.exercice.libelle])).entries()].sort(([a], [b]) => (a === "COURANT" ? -1 : b === "COURANT" ? 1 : 0));
  const montant = (exercice: string, titre: number) => controles.par_titre.find((t) => t.exercice.code === exercice && t.titre === titre)?.montant ?? "0";
  const libelleTitre = (titre: number) => controles.par_titre.find((t) => t.titre === titre)?.libelle_titre ?? "";
  return (
    <Section
      titre={`Par titre (exécution budgétaire) · janvier à ${nomMois(controles.mois)} ${controles.exercice}`}
      sousTitre="Règlements retenus et à confirmer (à leur proposition). Le titre vient de la nature du règlement."
    >
      {controles.par_titre.length === 0 ? (
        <p className="m-0 px-4 py-3 text-[13px] text-[#64748b]">Aucun règlement calculé.</p>
      ) : (
        <div className="overflow-x-auto">
          <table className={TABLE} data-testid="par-titre">
            <thead>
              <tr className={ENTETE}>
                <th className={cn(TH, "text-left")}>Exercice</th>
                {titres.map((t) => (
                  <th key={t} className={cn(TH, "text-right")}>
                    {t === 0 ? "Titre inconnu" : `T${t} ${libelleTitre(t)}`}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {exercices.map(([code, libelle]) => (
                <tr key={code} className={LIGNE_SURVOL}>
                  <td className={TD}>{libelle}</td>
                  {titres.map((t) => (
                    <td key={t} className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                      {afficher(montant(code, t), unite)}
                    </td>
                  ))}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </Section>
  );
}

function AutresVerifications({ controles, unite }: { controles: ControlesCreditsDelegues; unite: UniteMontant }) {
  const points = [
    {
      ok: controles.natures_illisibles.nb === 0,
      texte:
        controles.natures_illisibles.nb === 0
          ? `Nature lisible pour chaque règlement de ${nomMois(controles.mois)}.`
          : `${nombre(controles.natures_illisibles.nb)} règlement(s) sans nature lisible en ${nomMois(controles.mois)} (${afficher(controles.natures_illisibles.montant, unite)}) : titre inconnu, rien pour la SROT, à vérifier pour l’exécution.`,
    },
    {
      ok: controles.cles_en_double.length === 0,
      texte:
        controles.cles_en_double.length === 0
          ? "Clé poste + date + n° de règlement + ligne unique pour chaque règlement du mois."
          : `${controles.cles_en_double.length} clé(s) poste + date + n° de règlement + ligne en double : ${controles.cles_en_double.map((k) => k.cle).join(", ")}.`,
    },
    {
      ok: controles.decisions_sans_objet.length === 0,
      texte:
        controles.decisions_sans_objet.length === 0
          ? "Toutes les décisions portent sur des n° d’AD non conformes."
          : `${controles.decisions_sans_objet.length} décision(s) sans objet : le règlement n’est plus à confirmer (${controles.decisions_sans_objet.map((d) => d.cle).join(", ")}).`,
    },
    {
      ok: controles.fleche_etranger.nb === 0,
      texte:
        controles.fleche_etranger.nb === 0
          ? "Seule la chaîne écrit la part des crédits délégués dans la SROT."
          : `${nombre(controles.fleche_etranger.nb)} ligne(s) de la SROT sous la source des crédits délégués ne viennent pas de la chaîne (${afficher(controles.fleche_etranger.montant, unite)}) : relancez le calcul des mois concernés.`,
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
