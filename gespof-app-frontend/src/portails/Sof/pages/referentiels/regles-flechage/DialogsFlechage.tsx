import { useEffect, useState } from "react";
import { Link, useNavigate } from "react-router-dom";
import { ExternalLink, Loader2, Pencil } from "lucide-react";
import { toast } from "sonner";
import { creerBrouillonReferentiel } from "@/portails/Sof/api/referentiels/referentiels-parametrables";
import { lireCouvertureFlechage } from "@/portails/Sof/api/referentiels/regles-flechage";
import { SofChargement } from "@/portails/Sof/components/SofTableChargement";
import type {
  CouvertureDomaineFlechage,
  CouvertureFlechageVue,
  TableDecisionVue,
} from "@/portails/Sof/types/regles-flechage.interface";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from "@/shared/components/ui/dialog";
import { cheminPageDepenses, formaterDate, formaterMontant } from "./format";

const MONO = '"IBM Plex Mono", ui-monospace, monospace';
const TITRE_DIALOG = { fontFamily: '"IBM Plex Serif", serif' } as const;

/** Éditeur des référentiels paramétrables (brouillon, grille, non-régression, publication). */
export function cheminEditeurTable(code: string): string {
  return `/sof/referentiels/parametrables/${encodeURIComponent(code)}`;
}

/**
 * « Modifier les règles » (Chef SOF) : ouvre le brouillon d'une table de l'onglet ou en crée un,
 * puis mène à l'éditeur des référentiels paramétrables, qui gère la grille (GrilleReferentiel),
 * le contrôle de non-régression et la publication (motif obligatoire en cas d'écart).
 */
export function DialogModifierRegles({
  open,
  onOpenChange,
  tables,
}: {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  tables: TableDecisionVue[];
}) {
  const navigate = useNavigate();
  const [dateEffet, setDateEffet] = useState(() => new Date().toISOString().slice(0, 10));
  const [enCours, setEnCours] = useState<string | null>(null);

  async function creer(code: string) {
    setEnCours(code);
    try {
      await creerBrouillonReferentiel(code, { date_effet: dateEffet });
      toast.success(`Brouillon de ${code} créé.`);
      navigate(cheminEditeurTable(code));
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Création du brouillon impossible.");
    } finally {
      setEnCours(null);
    }
  }

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="gap-0 overflow-hidden p-0 sm:max-w-[640px]">
        <DialogHeader className="gap-1 border-b border-[#e2e8f0] px-6 py-5 text-left">
          <DialogTitle className="text-[19px] font-semibold leading-snug" style={TITRE_DIALOG}>
            Modifier les règles
          </DialogTitle>
          <DialogDescription className="text-[13.5px] leading-relaxed text-[#64748b]">
            Une modification passe par un brouillon, un contrôle de non-régression puis une
            publication. La version publiée n'est jamais modifiée.
          </DialogDescription>
        </DialogHeader>
        <div className="flex flex-col gap-3 px-6 py-4">
          <label className="flex items-center gap-2 text-[12.5px] font-semibold text-[#334155]">
            Date d'effet d'un nouveau brouillon
            <input
              type="date"
              value={dateEffet}
              onChange={(e) => setDateEffet(e.target.value)}
              className="h-[32px] rounded-md border border-[#cbd5e1] px-2 text-[13px]"
            />
          </label>
          <ul className="m-0 flex list-none flex-col divide-y divide-[#eef2f4] rounded-md border border-[#e2e8f0] p-0">
            {tables.map((t) => (
              <li key={t.code} className="flex flex-wrap items-center justify-between gap-2 px-3 py-2.5">
                <div className="flex min-w-0 flex-col">
                  <span className="text-[13.5px] font-semibold" style={{ fontFamily: MONO }}>
                    {t.code}
                  </span>
                  <span className="text-[12px] text-[#64748b]">
                    {t.version_en_vigueur
                      ? `En vigueur : n° ${t.version_en_vigueur.numero} du ${formaterDate(t.version_en_vigueur.date_effet)}`
                      : "Aucune version en vigueur"}
                  </span>
                </div>
                {t.brouillon ? (
                  <Link
                    to={cheminEditeurTable(t.code)}
                    className="inline-flex h-8 items-center gap-1.5 rounded-md border border-[#bfdccf] bg-[#f0f7f4] px-3 text-[12.5px] font-semibold text-[#1e6650]"
                  >
                    <Pencil size={13} />
                    Ouvrir le brouillon n° {t.brouillon.numero}
                  </Link>
                ) : (
                  <button
                    type="button"
                    onClick={() => void creer(t.code)}
                    disabled={enCours !== null}
                    className="inline-flex h-8 items-center gap-1.5 rounded-md border border-[#cbd5e1] bg-white px-3 text-[12.5px] font-semibold text-[#0f172a] disabled:opacity-50"
                  >
                    {enCours === t.code ? <Loader2 size={13} className="animate-spin" /> : <Pencil size={13} />}
                    Créer un brouillon
                  </button>
                )}
              </li>
            ))}
          </ul>
          <Link
            to="/sof/referentiels/parametrables"
            className="inline-flex items-center gap-1 self-start text-[12.5px] font-semibold text-[#1e6650]"
          >
            <ExternalLink size={13} />
            Ouvrir dans Référentiels paramétrables
          </Link>
        </div>
      </DialogContent>
    </Dialog>
  );
}

/** Couverture : une section par onglet ; lignes NONE de la période, liens vers les pages. */
export function DialogCouverture({
  open,
  onOpenChange,
  periodeId,
}: {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  periodeId: number | undefined;
}) {
  const [couverture, setCouverture] = useState<CouvertureFlechageVue | null>(null);
  const [chargement, setChargement] = useState(false);

  useEffect(() => {
    if (!open) return;
    const controleur = new AbortController();
    setChargement(true);
    setCouverture(null);
    lireCouvertureFlechage(periodeId, { signal: controleur.signal })
      .then((r) => setCouverture(r.couverture))
      .catch((e) => {
        if (!controleur.signal.aborted) {
          toast.error(e instanceof Error ? e.message : "Couverture indisponible.");
        }
      })
      .finally(() => setChargement(false));
    return () => controleur.abort();
  }, [open, periodeId]);

  const parOnglet = (onglet: string): CouvertureDomaineFlechage | undefined =>
    couverture?.domaines.find((d) => d.onglet === onglet);

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="gap-0 overflow-hidden p-0 sm:max-w-[720px]">
        <DialogHeader className="gap-1 border-b border-[#e2e8f0] px-6 py-5 text-left">
          <DialogTitle className="text-[19px] font-semibold leading-snug" style={TITRE_DIALOG}>
            Couverture des règles
          </DialogTitle>
          <DialogDescription className="text-[13.5px] leading-relaxed text-[#64748b]">
            Lignes restées non fléchées (NONE) sur la période, par onglet.
          </DialogDescription>
        </DialogHeader>
        <div className="flex max-h-[70vh] flex-col gap-4 overflow-y-auto px-6 py-4">
          {chargement || !couverture ? (
            <SofChargement minHeight={160} />
          ) : (
            <>
              <section className="flex flex-col gap-1.5">
                <h3 className="m-0 text-[14px] font-semibold text-[#0f172a]">Correspondants</h3>
                {couverture.message ? (
                  <p className="m-0 text-[13px] text-[#64748b]">{couverture.message}</p>
                ) : couverture.sans_regle.length === 0 ? (
                  <p className="m-0 text-[13px] text-[#1e6650]">
                    Toutes les catégories du dernier lot ont une règle ({couverture.recettes.length} en recettes,{" "}
                    {couverture.depenses.length} en dépenses).
                  </p>
                ) : (
                  <ul className="m-0 list-disc pl-5 text-[13px] text-[#9a3412]">
                    {couverture.sans_regle.map((s) => (
                      <li key={`${s.sens}-${s.categorie}`}>
                        {s.sens === "RECETTE" ? "Recette" : "Dépense"} · {s.categorie} : aucune règle
                      </li>
                    ))}
                  </ul>
                )}
              </section>
              {(["av", "ord", "cd"] as const).map((onglet) => (
                <SectionCouverture key={onglet} domaine={parOnglet(onglet)} periodeId={periodeId} />
              ))}
            </>
          )}
        </div>
      </DialogContent>
    </Dialog>
  );
}

function SectionCouverture({
  domaine,
  periodeId,
}: {
  domaine: CouvertureDomaineFlechage | undefined;
  periodeId: number | undefined;
}) {
  if (!domaine) {
    return periodeId === undefined ? (
      <p className="m-0 text-[13px] text-[#64748b]">Choisissez une période pour voir les lignes non fléchées.</p>
    ) : null;
  }
  const lien = cheminPageDepenses(domaine.page);
  return (
    <section className="flex flex-col gap-1.5">
      <div className="flex flex-wrap items-baseline justify-between gap-2">
        <h3 className="m-0 text-[14px] font-semibold text-[#0f172a]">{domaine.libelle}</h3>
        {lien ? (
          <Link to={`${lien}?lignes=non-flechees`} className="text-[12.5px] font-semibold text-[#1e6650]">
            Voir les lignes non fléchées
          </Link>
        ) : null}
      </div>
      <p className="m-0 text-[13px] text-[#334155]">
        {domaine.nombre_non_flechees} ligne{domaine.nombre_non_flechees > 1 ? "s" : ""} non fléchée
        {domaine.nombre_non_flechees > 1 ? "s" : ""} sur {domaine.nombre_lignes}, pour{" "}
        <span style={{ fontFamily: MONO }}>{formaterMontant(domaine.montant_non_flechees)}</span> FCFA
      </p>
      {domaine.par_motif.length > 0 ? (
        <table className="w-full border-collapse text-[12.5px]">
          <tbody>
            {domaine.par_motif.map((m) => (
              <tr key={m.motif} className="border-b border-[#eef2f4]">
                <td className="py-1 pr-2 text-[#334155]">{m.motif}</td>
                <td className="py-1 pr-2 text-right tabular-nums">{m.nombre}</td>
                <td className="py-1 text-right tabular-nums" style={{ fontFamily: MONO }}>
                  {formaterMontant(m.montant)}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      ) : null}
    </section>
  );
}
