import { useEffect, useMemo, useState } from "react";
import { Download, Eye } from "lucide-react";
import { toast } from "sonner";
import {
  apercuClasseurRapProduction,
  telechargerRapProduction,
  type RapClasseurApercu,
  type RapClasseurFeuille,
  type RapProduction,
} from "@/portails/Sof/api/execution/rapProduction";
import {
  SofPageSizeSelect,
  SofTablePager,
} from "@/portails/Sof/components/SofTablePager";
import { SofChargement } from "@/portails/Sof/components/SofTableChargement";
import { GespofLoaderOverlay } from "@/shared/components/GespofLoader";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from "@/shared/components/ui/dialog";
import {
  Tabs,
  TabsContent,
  TabsList,
  TabsTrigger,
} from "@/shared/components/ui/tabs";
import { cn } from "@/shared/lib/utils";

const PAGE_SIZE_DEFAUT = 50;

type Props = {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  production: Pick<RapProduction, "id" | "type" | "version" | "date_fin"> | null;
};

export function ApercuClasseurRapDialog({
  open,
  onOpenChange,
  production,
}: Props) {
  const [chargement, setChargement] = useState(false);
  const [apercu, setApercu] = useState<RapClasseurApercu | null>(null);
  const [feuilleActive, setFeuilleActive] = useState<string>("");
  const [dl, setDl] = useState(false);
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(PAGE_SIZE_DEFAUT);

  useEffect(() => {
    if (!open || !production) {
      setApercu(null);
      setFeuilleActive("");
      setPage(1);
      return;
    }

    let annule = false;
    setChargement(true);
    setApercu(null);
    setPage(1);

    void apercuClasseurRapProduction(production.id)
      .then((res) => {
        if (annule) return;
        setApercu(res);
        setFeuilleActive(res.feuilles[0]?.nom ?? "");
      })
      .catch((e) => {
        if (annule) return;
        toast.error(e instanceof Error ? e.message : "Aperçu impossible");
        onOpenChange(false);
      })
      .finally(() => {
        if (!annule) setChargement(false);
      });

    return () => {
      annule = true;
    };
  }, [open, production, onOpenChange]);

  const titre =
    production == null
      ? "Aperçu Excel"
      : `${production.type} v${production.version} · ${production.date_fin}`;

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent
        showCloseButton
        className="flex h-[min(90dvh,880px)] max-h-[calc(100dvh-2rem)] w-[min(96vw,1280px)] max-w-[1280px] flex-col gap-0 overflow-hidden p-0 sm:max-w-[1280px]"
      >
        <DialogHeader className="shrink-0 border-b border-[#e2e8f0] px-5 py-4 pr-12 text-left">
          <div className="flex items-start justify-between gap-4">
            <div className="min-w-0 flex-1">
              <DialogTitle className="text-[16px] font-semibold text-[#0f172a]">
                Aperçu du classeur
              </DialogTitle>
              <DialogDescription className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-[12px] text-[#64748b]">
                <span>{titre}</span>
                {apercu?.fichier ? (
                  <span className="font-mono text-[11px] text-[#475569]">
                    {apercu.fichier}
                  </span>
                ) : null}
              </DialogDescription>
            </div>
            {production ? (
              <button
                type="button"
                disabled={dl || chargement}
                onClick={() => {
                  setDl(true);
                  void telechargerRapProduction(production.id, production.type)
                    .catch((e) =>
                      toast.error(
                        e instanceof Error
                          ? e.message
                          : "Téléchargement impossible",
                      ),
                    )
                    .finally(() => setDl(false));
                }}
                className="inline-flex h-8 shrink-0 items-center gap-1.5 self-center rounded-md border border-[#bbf7d0] bg-[#f0fdf4] px-3 text-[12px] font-medium text-[#166534] hover:bg-[#dcfce7] disabled:opacity-50"
              >
                <Download size={12} />
                Télécharger
              </button>
            ) : null}
          </div>
        </DialogHeader>

        <div className="relative min-h-0 flex-1 overflow-hidden bg-[#f8fafc] p-4">
          {dl ? (
            <GespofLoaderOverlay
              mode="absolu"
              fond="clair"
              taille="md"
              message="Téléchargement…"
              className="z-20"
            />
          ) : null}
          {chargement ? (
            <SofChargement
              compact
              minHeight={280}
              message="Lecture du classeur Excel…"
              className="h-full"
            />
          ) : !apercu || apercu.feuilles.length === 0 ? (
            <div className="flex h-full min-h-[280px] items-center justify-center text-[13px] text-[#94a3b8]">
              Aucune feuille à afficher.
            </div>
          ) : (
            <Tabs
              value={feuilleActive || apercu.feuilles[0]?.nom}
              onValueChange={(nom) => {
                setFeuilleActive(nom);
                setPage(1);
              }}
              className="flex h-full min-h-0 flex-col gap-3"
            >
              <div className="shrink-0 overflow-x-auto">
                <TabsList
                  variant="line"
                  className="h-auto w-max min-w-full justify-start gap-0 rounded-none border-b border-[#e2e8f0] bg-transparent p-0"
                >
                  {apercu.feuilles.map((f) => (
                    <TabsTrigger
                      key={f.nom}
                      value={f.nom}
                      className="rounded-none border-b-2 border-transparent px-3 py-2 text-[12px] data-[state=active]:border-[#1e6650] data-[state=active]:bg-transparent data-[state=active]:text-[#1e6650] data-[state=active]:shadow-none"
                    >
                      {f.nom}
                      <span className="ml-1.5 font-mono text-[10px] text-[#94a3b8]">
                        {f.nb_total.toLocaleString("fr-FR")}
                      </span>
                    </TabsTrigger>
                  ))}
                </TabsList>
              </div>

              {apercu.feuilles.map((f) => (
                <TabsContent
                  key={f.nom}
                  value={f.nom}
                  className="mt-0 min-h-0 flex-1 overflow-hidden outline-none data-[state=inactive]:hidden"
                >
                  <FeuilleApercu
                    feuille={f}
                    page={page}
                    pageSize={pageSize}
                    onPage={setPage}
                    onPageSize={(n) => {
                      setPageSize(n);
                      setPage(1);
                    }}
                  />
                </TabsContent>
              ))}
            </Tabs>
          )}
        </div>
      </DialogContent>
    </Dialog>
  );
}

function FeuilleApercu({
  feuille,
  page,
  pageSize,
  onPage,
  onPageSize,
}: {
  feuille: RapClasseurFeuille;
  page: number;
  pageSize: number;
  onPage: (p: number) => void;
  onPageSize: (n: number) => void;
}) {
  const nombre = feuille.lignes.length;
  const pages = nombre > 0 ? Math.ceil(nombre / pageSize) : 0;
  const pageCourante =
    pages > 0 ? Math.min(Math.max(1, page), pages) : 1;

  const lignesPage = useMemo(() => {
    if (nombre === 0) return [];
    const debut = (pageCourante - 1) * pageSize;
    return feuille.lignes.slice(debut, debut + pageSize);
  }, [feuille.lignes, nombre, pageCourante, pageSize]);

  const offset = (pageCourante - 1) * pageSize;

  return (
    <div className="flex h-full min-h-0 flex-col gap-2">
      <div className="min-h-0 flex-1 overflow-auto rounded-[10px] border border-[#e2e8f0] bg-white">
        <table className="w-max min-w-full border-collapse text-left text-[12px]">
          <thead className="sticky top-0 z-10 bg-[#f1f5f9]">
            <tr>
              <th className="sticky left-0 z-20 border-b border-r border-[#e2e8f0] bg-[#f1f5f9] px-2 py-1.5 text-[10px] font-semibold uppercase tracking-wide text-[#94a3b8]">
                #
              </th>
              {feuille.colonnes.map((col, i) => (
                <th
                  key={`${feuille.nom}-h-${i}`}
                  className="whitespace-nowrap border-b border-[#e2e8f0] px-2.5 py-1.5 text-[10px] font-semibold uppercase tracking-wide text-[#64748b]"
                >
                  {col || `Col ${i + 1}`}
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {lignesPage.length === 0 ? (
              <tr>
                <td
                  colSpan={Math.max(1, feuille.colonnes.length) + 1}
                  className="px-3 py-8 text-center text-[#94a3b8]"
                >
                  Feuille vide
                </td>
              </tr>
            ) : (
              lignesPage.map((ligne, ri) => {
                const numLigne = offset + ri + 1;
                return (
                  <tr
                    key={`${feuille.nom}-r-${numLigne}`}
                    className="border-b border-[#f1f5f9] hover:bg-[#f8fafc]"
                  >
                    <td className="sticky left-0 border-r border-[#f1f5f9] bg-white px-2 py-1 font-mono text-[10px] text-[#94a3b8]">
                      {numLigne}
                    </td>
                    {ligne.map((cell, ci) => (
                      <td
                        key={`${feuille.nom}-c-${numLigne}-${ci}`}
                        className={cn(
                          "max-w-[280px] truncate whitespace-nowrap px-2.5 py-1 text-[#334155]",
                          ci > 0 && "font-mono tabular-nums",
                        )}
                        title={cell ?? undefined}
                      >
                        {cell ?? ""}
                      </td>
                    ))}
                  </tr>
                );
              })
            )}
          </tbody>
        </table>
      </div>

      {nombre > 0 ? (
        <div className="flex shrink-0 flex-wrap items-center justify-between gap-3 border-t border-[#e2e8f0] bg-white px-1 pt-2">
          <SofPageSizeSelect
            value={pageSize}
            max={200}
            onChange={onPageSize}
          />
          <div className="flex items-center gap-3">
            <span className="font-mono text-[11px] text-[#94a3b8]">
              {nombre.toLocaleString("fr-FR")} ligne
              {nombre > 1 ? "s" : ""}
            </span>
            {pages > 1 ? (
              <SofTablePager
                page={pageCourante}
                pages={pages}
                onPage={onPage}
              />
            ) : null}
          </div>
        </div>
      ) : null}
    </div>
  );
}

export function BoutonApercuClasseur({
  onClick,
  disabled,
}: {
  onClick: () => void;
  disabled?: boolean;
}) {
  return (
    <button
      type="button"
      disabled={disabled}
      onClick={onClick}
      title="Voir le classeur"
      className="inline-flex h-8 items-center gap-1.5 rounded-md border border-[#cbd5e1] bg-white px-2.5 text-[12px] font-medium text-[#334155] hover:bg-[#f8fafc] disabled:opacity-50"
    >
      <Eye size={13} className="text-[#1e6650]" />
      Voir
    </button>
  );
}
