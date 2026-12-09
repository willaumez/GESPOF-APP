import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { RotateCcw } from "lucide-react";
import { toast } from "sonner";
import {
  enregistrerRapParametres,
  obtenirRapParametres,
  retablirRapParametre,
  type RapParametreItem,
  type RapParametresReponse,
} from "@/portails/Sof/api/parametrage/parametrage";
import { SofChargement } from "@/portails/Sof/components/SofTableChargement";
import { useAuth } from "@/shared/hooks/use-auth";
import { cn } from "@/shared/lib/utils";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from "@/shared/components/ui/dialog";

const SOF = "#2a7f62";

export function afficherValeurRap(v: unknown): string {
  if (v === null || v === undefined) return "—";
  if (typeof v === "object") return JSON.stringify(v);
  return String(v);
}

/** Libellé court lisible pour l’aperçu étape 1 (pas de JSON brut). */
export function formaterValeurRapApercu(cle: string, v: unknown): string {
  if (v === null || v === undefined) return "—";

  if (cle === "P1" && typeof v === "object" && v !== null && !Array.isArray(v)) {
    const o = v as { mode?: string; date_fixe?: string };
    if (o.mode === "plage_topbar") return "Plage topbar";
    if (o.mode === "date_fixe") return o.date_fixe ? `Fixe ${o.date_fixe}` : "Date fixe";
    return afficherValeurRap(v);
  }

  if (cle === "P12") {
    return v === "titre" ? "Par titre" : "Par nature";
  }

  if (cle === "P16") {
    return v === true || v === "true" ? "Oui" : "Non";
  }

  if (cle === "P17") {
    return v === "omettre" ? "Omettre vues vides" : "Garder (aucun RAP)";
  }

  if (cle === "P10") {
    return `RAP > ${String(v)}`;
  }

  if (cle === "P2") {
    return `${String(v)} j`;
  }

  if (Array.isArray(v)) {
    if (v.length === 0) return "Aucun";
    if (cle === "P14") {
      return v
        .map((x) => {
          if (typeof x === "object" && x !== null) {
            const row = x as { exercice?: string; categorie?: string };
            return `${row.exercice ?? "?"} ${row.categorie ?? "?"}`;
          }
          return String(x);
        })
        .join(" · ");
    }
    if (cle === "P13") {
      return `${v.length} ajustement${v.length > 1 ? "s" : ""}`;
    }
    if (cle === "P15") {
      return v.map(String).join(" → ");
    }
    return v.map(String).join(", ");
  }

  if (typeof v === "boolean") return v ? "Oui" : "Non";
  if (typeof v === "object") return afficherValeurRap(v);
  return String(v);
}

export function ordreCleRap(cle: string): number {
  const n = Number(cle.replace(/^P/i, ""));
  return Number.isFinite(n) ? n : 999;
}

export function ParametresRapDialog({
  open,
  onOpenChange,
  exerciceAnnee,
  onSaved,
}: {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  exerciceAnnee: number;
  onSaved?: (data: RapParametresReponse) => void;
}) {
  const { hasAnyRole } = useAuth();
  const chef = hasAnyRole(["CHEF_SOF"]);
  const [data, setData] = useState<RapParametresReponse | null>(null);
  const [chargement, setChargement] = useState(false);
  const [edition, setEdition] = useState<Record<string, string>>({});

  useEffect(() => {
    if (!open) return;
    let cancelled = false;
    (async () => {
      setChargement(true);
      try {
        const res = await obtenirRapParametres(exerciceAnnee);
        if (cancelled) return;
        setData(res);
        const ed: Record<string, string> = {};
        for (const p of res.parametres) {
          if (p.source === "sof_rap_parametre") {
            ed[p.cle] = afficherValeurRap(p.valeur);
          }
        }
        setEdition(ed);
      } catch (e) {
        toast.error(e instanceof Error ? e.message : "Chargement impossible");
      } finally {
        if (!cancelled) setChargement(false);
      }
    })();
    return () => {
      cancelled = true;
    };
  }, [open, exerciceAnnee]);

  const onRetablir = async (cle: string) => {
    try {
      const res = await retablirRapParametre(exerciceAnnee, cle);
      setData(res);
      setEdition((prev) => {
        const next = { ...prev };
        const p = res.parametres.find((x) => x.cle === cle);
        if (p) next[cle] = afficherValeurRap(p.valeur);
        return next;
      });
      onSaved?.(res);
      toast.success(`${cle} rétabli`);
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Échec");
    }
  };

  const onSauver = async (p: RapParametreItem) => {
    try {
      let valeur: unknown = edition[p.cle];
      try {
        valeur = JSON.parse(edition[p.cle]);
      } catch {
        const t = edition[p.cle].trim();
        if (t === "true" || t === "false") valeur = t === "true";
        else if (/^-?\d+$/.test(t)) valeur = Number(t);
        else valeur = t;
      }
      const res = await enregistrerRapParametres(exerciceAnnee, {
        [p.cle]: valeur,
      });
      setData(res);
      onSaved?.(res);
      toast.success(`${p.cle} enregistré`);
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Échec");
    }
  };

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="flex max-h-[85vh] max-w-[960px] flex-col gap-0 overflow-hidden p-0 sm:max-w-[960px]">
        <DialogHeader className="border-b border-[#e2e8f0] px-5 py-4 text-left">
          <DialogTitle className="text-[18px] text-[#0f172a]">
            Paramètres de la situation des RAP
          </DialogTitle>
          <DialogDescription className="text-[13px] text-[#64748b]">
            Exercice {exerciceAnnee} — valeurs du script Methods.donnees_rap par
            défaut.
          </DialogDescription>
        </DialogHeader>

        {data?.bandeau && (
          <div className="mx-5 mt-3 rounded-lg border border-[#fde68a] bg-[#fffbeb] px-3 py-2 text-[12px] text-[#92400e]">
            {data.bandeau}
          </div>
        )}

        <div className="min-h-0 flex-1 overflow-auto px-5 py-3">
          {chargement ? (
            <SofChargement
              compact
              minHeight={160}
              message="Chargement des données…"
            />
          ) : (
            <table className="w-full text-sm">
              <thead>
                <tr className="border-b border-[#e2e8f0] text-left text-[11px] uppercase tracking-wide text-[#64748b]">
                  <th className="py-2 pr-2">Clé</th>
                  <th className="py-2 pr-2">Libellé</th>
                  <th className="py-2 pr-2">Valeur</th>
                  <th className="py-2 pr-2">Script</th>
                  <th className="py-2">Actions</th>
                </tr>
              </thead>
              <tbody>
                {(data?.parametres ?? []).map((p) => (
                  <tr
                    key={p.cle}
                    className={cn(
                      "border-b border-[#f1f5f9]",
                      p.modifie && "bg-[#fff7ed]",
                    )}
                  >
                    <td className="py-2 pr-2 font-mono text-[12px]">{p.cle}</td>
                    <td className="py-2 pr-2 text-[12px] text-[#0f172a]">
                      {p.libelle}
                    </td>
                    <td className="py-2 pr-2">
                      {p.source === "exclusions_rap" ? (
                        <div className="space-y-1">
                          <div className="font-mono text-[11px] text-[#334155]">
                            {afficherValeurRap(p.valeur)}
                          </div>
                          <Link
                            to={p.lien ?? "/sof/referentiels/exclusions-rap"}
                            className="text-[11px] font-medium"
                            style={{ color: SOF }}
                            onClick={() => onOpenChange(false)}
                          >
                            Exclusions RAP
                          </Link>
                        </div>
                      ) : (
                        <input
                          className="w-full min-w-[140px] rounded-md border border-[#e2e8f0] px-2 py-1 font-mono text-[11px]"
                          value={edition[p.cle] ?? ""}
                          disabled={!chef}
                          onChange={(e) =>
                            setEdition((prev) => ({
                              ...prev,
                              [p.cle]: e.target.value,
                            }))
                          }
                        />
                      )}
                    </td>
                    <td className="py-2 pr-2 font-mono text-[10px] text-[#64748b]">
                      {afficherValeurRap(p.valeur_script)}
                    </td>
                    <td className="py-2">
                      {p.source === "sof_rap_parametre" && chef && (
                        <div className="flex gap-1.5">
                          <button
                            type="button"
                            className="rounded-md border border-[#cbd5e1] px-2 py-0.5 text-[11px]"
                            onClick={() => void onSauver(p)}
                          >
                            Sauver
                          </button>
                          {p.modifie && (
                            <button
                              type="button"
                              className="inline-flex items-center gap-1 rounded-md border border-[#cbd5e1] px-2 py-0.5 text-[11px]"
                              onClick={() => void onRetablir(p.cle)}
                              title="Rétablir la valeur du script"
                            >
                              <RotateCcw size={11} /> Script
                            </button>
                          )}
                        </div>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </div>
      </DialogContent>
    </Dialog>
  );
}
