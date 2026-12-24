import { useState, type ReactNode } from "react";
import { Link } from "react-router-dom";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Loader2, Pencil, Plus, Trash2 } from "lucide-react";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { BarreOnglets, Chargement, DialogConfirmation, Section, Vide } from "@/portails/Sof/components/traitement-recettes/elements";
import {
  BOUTON,
  BOUTON_VERT,
  CHAMP,
  DIALOG,
  DIALOG_CORPS,
  DIALOG_PIED,
  ENTETE,
  ETIQUETTE,
  LIGNE_SURVOL,
  MONO,
  PETIT_BOUTON,
  TABLE,
  TD,
  TH,
  dateFr,
  erreursChamps,
  messageErreur,
} from "@/portails/Sof/components/traitement-recettes/styles";
import {
  apiReferentielCreditsDelegues,
  clesReferentielCreditsDelegues,
  type ExceptionCreditDelegue,
  type LigneCreditDelegue,
  type ReferentielCreditsDelegues as Referentiel,
} from "@/portails/Sof/api/referentiels/referentielCreditsDelegues";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/shared/components/ui/dialog";
import { useAuth } from "@/shared/hooks/use-auth";
import { cn } from "@/shared/lib/utils";

type Onglet = "exercice" | "lignes" | "titre";

const ONGLETS: Array<{ id: Onglet; libelle: string }> = [
  { id: "exercice", libelle: "Exercice des crédits" },
  { id: "lignes", libelle: "Lignes SROT" },
  { id: "titre", libelle: "Titre budgétaire" },
];

const PAGE_EXERCICE = "/sof/parametrage/exercice";
const PAGE_AVANCES = "/sof/referentiels/avances-budget";
const CHAMP_LARGE = cn(CHAMP, "w-full normal-case tracking-normal");

function PastilleCode({ code }: { code: string }) {
  return (
    <span className="inline-block rounded border border-[#b7dcc9] bg-[#e3f1ea] px-1.5 text-[12px] font-semibold whitespace-nowrap text-[#1e6650]" style={MONO}>
      {code}
    </span>
  );
}

function Erreur({ message }: { message?: string }) {
  return message ? <span className="text-[12px] font-normal tracking-normal text-[#b91c1c] normal-case">{message}</span> : null;
}

function ChampFormulaire({ libelle, erreur, children }: { libelle: string; erreur?: string; children: ReactNode }) {
  return (
    <label className={ETIQUETTE}>
      {libelle}
      {children}
      <Erreur message={erreur} />
    </label>
  );
}

/** Dialogue générique : enregistre, garde les erreurs de champ, se ferme en cas de succès. */
function DialogFormulaire({
  titre,
  description,
  onEnregistrer,
  onFermer,
  children,
}: {
  titre: string;
  description: string;
  onEnregistrer: () => Promise<unknown>;
  onFermer: () => void;
  children: (erreurs: Record<string, string>) => ReactNode;
}) {
  const [erreurs, setErreurs] = useState<Record<string, string>>({});
  const [erreur, setErreur] = useState<string | null>(null);
  const [enCours, setEnCours] = useState(false);

  async function enregistrer() {
    setEnCours(true);
    setErreurs({});
    setErreur(null);
    try {
      await onEnregistrer();
      onFermer();
    } catch (e) {
      const parChamp = erreursChamps(e);
      setErreurs(parChamp);
      if (Object.keys(parChamp).length === 0) setErreur(messageErreur(e));
      setEnCours(false);
    }
  }

  return (
    <Dialog open onOpenChange={(o) => (o || enCours ? undefined : onFermer())}>
      <DialogContent className={DIALOG}>
        <div className={DIALOG_CORPS}>
          <DialogHeader>
            <DialogTitle>{titre}</DialogTitle>
            <DialogDescription>{description}</DialogDescription>
          </DialogHeader>
          {children(erreurs)}
          {erreur ? (
            <p role="alert" className="m-0 rounded-md border border-[#fecaca] bg-[#fef2f2] px-3 py-2 text-[13px] text-[#b91c1c]">
              {erreur}
            </p>
          ) : null}
        </div>
        <DialogFooter className={DIALOG_PIED}>
          <button type="button" className={BOUTON} disabled={enCours} onClick={onFermer}>
            Annuler
          </button>
          <button type="button" className={BOUTON_VERT} disabled={enCours} onClick={() => void enregistrer()}>
            {enCours ? <Loader2 size={16} className="animate-spin" /> : null}
            Enregistrer
          </button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

function DialogException({
  exception,
  options,
  onEnregistrer,
  onFermer,
}: {
  exception: ExceptionCreditDelegue | null;
  options: Referentiel["options"];
  onEnregistrer: (saisie: { numero_ad: string; exercice: string; motif: string }) => Promise<unknown>;
  onFermer: () => void;
}) {
  const [ad, setAd] = useState(exception?.numero_ad ?? "");
  const [exercice, setExercice] = useState(exception?.exercice.code ?? "COURANT");
  const [motif, setMotif] = useState(exception?.motif ?? "");
  return (
    <DialogFormulaire
      titre={exception ? `Modifier l’exception ${exception.numero_ad}` : "Nouvelle exception"}
      description="L’exercice forcé l’emporte sur la règle du préfixe pour ce n° d’AD."
      onEnregistrer={() => onEnregistrer({ numero_ad: ad, exercice, motif })}
      onFermer={onFermer}
    >
      {(erreurs) => (
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <ChampFormulaire libelle="N° d’AD" erreur={erreurs.numero_ad}>
            <input aria-label="N° d’AD" className={CHAMP_LARGE} inputMode="numeric" placeholder="ex. 2421001041" value={ad} onChange={(e) => setAd(e.target.value)} />
          </ChampFormulaire>
          <ChampFormulaire libelle="Exercice forcé" erreur={erreurs.exercice}>
            <select aria-label="Exercice forcé" className={CHAMP_LARGE} value={exercice} onChange={(e) => setExercice(e.target.value)}>
              {options.exercices.map((o) => (
                <option key={o.code} value={o.code}>
                  {o.libelle}
                </option>
              ))}
            </select>
          </ChampFormulaire>
          <div className="sm:col-span-2">
            <ChampFormulaire libelle="Motif (obligatoire)" erreur={erreurs.motif}>
              <input aria-label="Motif de l’exception" className={CHAMP_LARGE} value={motif} onChange={(e) => setMotif(e.target.value)} />
            </ChampFormulaire>
          </div>
        </div>
      )}
    </DialogFormulaire>
  );
}

function DialogLigne({
  ligne,
  options,
  onEnregistrer,
  onFermer,
}: {
  ligne: LigneCreditDelegue;
  options: Referentiel["options"];
  onEnregistrer: (saisie: { code_srot: string; disponibilites: string[]; motif_hors: string }) => Promise<unknown>;
  onFermer: () => void;
}) {
  const [code, setCode] = useState(ligne.code_srot);
  const [dispos, setDispos] = useState<string[]>(ligne.disponibilites);
  const [motif, setMotif] = useState(ligne.motif_hors);
  const basculer = (d: string) => setDispos((avant) => (avant.includes(d) ? avant.filter((x) => x !== d) : [...avant, d]));
  return (
    <DialogFormulaire
      titre={`Crédits ${ligne.exercice.libelle.toLowerCase()}s`}
      description="Les disponibilités retenues vont sur la ligne SROT ; les autres sont hors SROT, avec le motif."
      onEnregistrer={() => onEnregistrer({ code_srot: code, disponibilites: dispos, motif_hors: motif })}
      onFermer={onFermer}
    >
      {(erreurs) => (
        <div className="flex flex-col gap-3">
          <ChampFormulaire libelle="Ligne SROT" erreur={erreurs.code_srot}>
            <select aria-label="Ligne SROT" className={CHAMP_LARGE} value={code} onChange={(e) => setCode(e.target.value)}>
              {options.lignes_srot.map((l) => (
                <option key={l.code} value={l.code}>
                  {l.code} · {l.libelle}
                </option>
              ))}
            </select>
          </ChampFormulaire>
          <fieldset className="flex flex-wrap gap-4 border-0 p-0 text-[13px] text-[#334155]">
            <legend className="mb-1 text-[11px] font-semibold tracking-[0.06em] text-[#64748b] uppercase">Disponibilités retenues</legend>
            {options.disponibilites.map((d) => (
              <label key={d.code} className="flex items-center gap-2">
                <input type="checkbox" className="size-4 accent-[#1e6650]" checked={dispos.includes(d.code)} onChange={() => basculer(d.code)} />
                {d.libelle} ({d.code})
              </label>
            ))}
            <Erreur message={erreurs.disponibilites} />
          </fieldset>
          <ChampFormulaire libelle="Motif hors SROT" erreur={erreurs.motif_hors}>
            <input aria-label="Motif hors SROT" className={CHAMP_LARGE} value={motif} onChange={(e) => setMotif(e.target.value)} />
          </ChampFormulaire>
        </div>
      )}
    </DialogFormulaire>
  );
}

function OngletExercice({
  ref_,
  peutModifier,
  onAjouter,
  onModifier,
  onSupprimer,
}: {
  ref_: Referentiel;
  peutModifier: boolean;
  onAjouter: () => void;
  onModifier: (e: ExceptionCreditDelegue) => void;
  onSupprimer: (e: ExceptionCreditDelegue) => void;
}) {
  const ex = ref_.exercice;
  return (
    <div className="flex flex-col gap-[18px]">
      <div className="flex flex-wrap items-center gap-3 rounded-lg border border-[#e3d47a] bg-[#fff8c5] px-4 py-3 text-[13.5px] text-[#1f2328]" data-testid="regle-prefixe">
        {ex ? (
          <span>
            Exercice <b>{ex.annee}</b> : un n° d’AD qui commence par <b style={MONO}>{String(ex.prefixe_ad).padStart(2, "0")}</b> est un crédit de l’exercice. Les autres sont des arriérés.
          </span>
        ) : (
          <span>Aucun exercice pour la période de la barre du haut.</span>
        )}
        <Link className={PETIT_BOUTON} to={PAGE_EXERCICE}>
          Modifier sur la page Exercice
        </Link>
      </div>
      <Section
        titre="Exceptions par n° d’AD"
        sousTitre="L’exercice forcé l’emporte sur la règle du préfixe."
        outils={
          peutModifier ? (
            <button type="button" className={BOUTON_VERT} onClick={onAjouter}>
              <Plus size={16} />
              Ajouter une exception
            </button>
          ) : null
        }
      >
        {ref_.exceptions.length === 0 ? (
          <p className="m-0 px-4 py-3 text-[13px] text-[#64748b]">Aucune exception : la règle du préfixe s’applique à tous les n° d’AD.</p>
        ) : (
          <table className={TABLE}>
            <thead className={ENTETE}>
              <tr>
                <th className={cn(TH, "text-left")}>N° d’AD</th>
                <th className={cn(TH, "text-left")}>Exercice forcé</th>
                <th className={cn(TH, "text-left")}>Motif</th>
                <th className={cn(TH, "text-left")}>Par</th>
                <th className={cn(TH, "text-left")}>Le</th>
                {peutModifier ? <th className={cn(TH, "text-left")}>Actions</th> : null}
              </tr>
            </thead>
            <tbody>
              {ref_.exceptions.map((e) => (
                <tr key={e.id} className={LIGNE_SURVOL}>
                  <td className={TD} style={MONO}>
                    {e.numero_ad}
                    {!e.conforme ? <span className="ml-1.5 text-[11.5px] text-[#92400e]">(non conforme)</span> : null}
                  </td>
                  <td className={TD}>{e.exercice.libelle}</td>
                  <td className={TD}>{e.motif}</td>
                  <td className={TD}>{e.cree_par ?? "—"}</td>
                  <td className={TD}>{dateFr(e.cree_le)}</td>
                  {peutModifier ? (
                    <td className={TD}>
                      <div className="flex gap-1.5">
                        <button type="button" className={PETIT_BOUTON} onClick={() => onModifier(e)} aria-label={`Modifier l’exception ${e.numero_ad}`}>
                          <Pencil size={13} /> Modifier
                        </button>
                        <button type="button" className={cn(PETIT_BOUTON, "text-[#b91c1c]")} onClick={() => onSupprimer(e)} aria-label={`Supprimer l’exception ${e.numero_ad}`}>
                          <Trash2 size={13} />
                        </button>
                      </div>
                    </td>
                  ) : null}
                </tr>
              ))}
            </tbody>
          </table>
        )}
        <p className="m-0 border-t border-[#e2e8f0] px-4 py-2 text-[12.5px] text-[#64748b]">
          N° d’AD non conforme (pas {ref_.ad_non_conforme.chiffres} chiffres) : <b>{ref_.ad_non_conforme.exercice_propose.libelle}</b> proposé, comme le classeur. L’agent confirme chaque
          ligne dans le traitement du mois.
        </p>
      </Section>
    </div>
  );
}

function OngletLignes({ ref_, peutModifier, onModifier }: { ref_: Referentiel; peutModifier: boolean; onModifier: (l: LigneCreditDelegue) => void }) {
  const libelleDispo = (code: string) => ref_.options.disponibilites.find((d) => d.code === code)?.libelle ?? code;
  return (
    <Section titre="Ligne SROT de chaque exercice" sousTitre="Seules les disponibilités retenues vont sur la ligne SROT.">
      <table className={TABLE}>
        <thead className={ENTETE}>
          <tr>
            <th className={cn(TH, "text-left")}>Exercice</th>
            <th className={cn(TH, "text-left")}>Disponibilités retenues</th>
            <th className={cn(TH, "text-left")}>Ligne SROT</th>
            <th className={cn(TH, "text-left")}>Autres disponibilités</th>
            {peutModifier ? <th className={cn(TH, "text-left")}>Action</th> : null}
          </tr>
        </thead>
        <tbody>
          {ref_.lignes.map((l) => (
            <tr key={l.exercice.code} className={LIGNE_SURVOL}>
              <td className={TD}>{l.exercice.libelle}</td>
              <td className={TD}>{l.disponibilites.length > 0 ? l.disponibilites.map((d) => `${libelleDispo(d)} (${d})`).join(", ") : "Aucune"}</td>
              <td className={TD}>
                <span className="inline-flex items-center gap-1.5">
                  <PastilleCode code={l.code_srot} />
                  {l.libelle_srot}
                </span>
              </td>
              <td className={cn(TD, "text-[#6b7078] italic")}>Hors SROT · {l.motif_hors}</td>
              {peutModifier ? (
                <td className={TD}>
                  <button type="button" className={PETIT_BOUTON} onClick={() => onModifier(l)} aria-label={`Modifier la ligne ${l.exercice.libelle}`}>
                    <Pencil size={13} /> Modifier
                  </button>
                </td>
              ) : null}
            </tr>
          ))}
        </tbody>
      </table>
    </Section>
  );
}

function OngletTitre({ ref_ }: { ref_: Referentiel }) {
  return (
    <Section
      titre="Titre budgétaire selon la grande nature"
      sousTitre="Sert à l’exécution budgétaire, pas à la SROT. Grille du référentiel « Avances au budget » (colonne crédit délégué), lecture seule ici."
      outils={
        <Link className={PETIT_BOUTON} to={PAGE_AVANCES}>
          Modifier dans le référentiel Avances au budget
        </Link>
      }
    >
      <table className={TABLE}>
        <thead className={ENTETE}>
          <tr>
            <th className={cn(TH, "text-left")}>Grande nature (2 premiers chiffres)</th>
            <th className={cn(TH, "text-left")}>Titre</th>
          </tr>
        </thead>
        <tbody>
          {ref_.titres.map((t) => (
            <tr key={t.grandes_natures + t.titre} className={LIGNE_SURVOL}>
              <td className={TD}>{t.grandes_natures}</td>
              <td className={TD}>
                {t.titre} · {t.libelle}
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </Section>
  );
}

/**
 * Configuration › Référentiels › Crédits délégués : exercice d'un crédit (préfixe AD de l'exercice,
 * exceptions par n° d'AD), ligne SROT de chaque exercice, titre budgétaire (lecture seule).
 */
export default function ReferentielCreditsDelegues() {
  const { hasAnyRole } = useAuth();
  const peutModifier = hasAnyRole(["CHEF_SOF"]);
  const contexte = useContexteRequetesSof();
  const annee = contexte.fin ? Number(contexte.fin.slice(0, 4)) : null;
  const queryClient = useQueryClient();
  const [onglet, setOnglet] = useState<Onglet>("exercice");
  const [exception, setException] = useState<ExceptionCreditDelegue | "nouvelle" | null>(null);
  const [aSupprimer, setASupprimer] = useState<ExceptionCreditDelegue | null>(null);
  const [ligne, setLigne] = useState<LigneCreditDelegue | null>(null);

  const requete = useQuery({ queryKey: clesReferentielCreditsDelegues.tout(annee), queryFn: ({ signal }) => apiReferentielCreditsDelegues.obtenir(annee, signal) });
  const donnees = requete.data;
  const rafraichir = () => queryClient.invalidateQueries({ queryKey: clesReferentielCreditsDelegues.racine });

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Crédits délégués"
        description="Exercice d’un crédit délégué (préfixe du n° d’AD, exceptions), ligne SROT de chaque exercice et titre budgétaire. Le préfixe se règle sur la page Exercice."
        onglets={<BarreOnglets nom="Crédits délégués" onglets={ONGLETS} actif={onglet} onChange={setOnglet} />}
      />
      <div role="tabpanel">
        {requete.isPending ? (
          <Chargement />
        ) : !donnees ? (
          <Vide>{requete.error ? messageErreur(requete.error) : "Référentiel indisponible."}</Vide>
        ) : onglet === "exercice" ? (
          <OngletExercice ref_={donnees} peutModifier={peutModifier} onAjouter={() => setException("nouvelle")} onModifier={setException} onSupprimer={setASupprimer} />
        ) : onglet === "lignes" ? (
          <OngletLignes ref_={donnees} peutModifier={peutModifier} onModifier={setLigne} />
        ) : (
          <OngletTitre ref_={donnees} />
        )}
      </div>
      {exception !== null && donnees ? (
        <DialogException
          exception={exception === "nouvelle" ? null : exception}
          options={donnees.options}
          onEnregistrer={async (saisie) => {
            if (exception === "nouvelle") await apiReferentielCreditsDelegues.creerException(saisie);
            else await apiReferentielCreditsDelegues.modifierException(exception.id, saisie);
            await rafraichir();
          }}
          onFermer={() => setException(null)}
        />
      ) : null}
      {ligne !== null && donnees ? (
        <DialogLigne
          ligne={ligne}
          options={donnees.options}
          onEnregistrer={async (saisie) => {
            await apiReferentielCreditsDelegues.modifierLigne(ligne.exercice.code, saisie);
            await rafraichir();
          }}
          onFermer={() => setLigne(null)}
        />
      ) : null}
      {aSupprimer ? (
        <DialogConfirmation
          titre={`Supprimer l’exception ${aSupprimer.numero_ad}`}
          description="Ce n° d’AD suivra de nouveau la règle du préfixe."
          bouton="Supprimer"
          onConfirmer={async () => {
            await apiReferentielCreditsDelegues.supprimerException(aSupprimer.id);
            await rafraichir();
          }}
          onFermer={() => setASupprimer(null)}
        />
      ) : null}
    </div>
  );
}
