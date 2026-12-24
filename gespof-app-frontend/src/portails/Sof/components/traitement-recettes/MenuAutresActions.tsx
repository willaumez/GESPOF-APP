import { useState } from "react";
import { Link } from "react-router-dom";
import { MoreHorizontal, type LucideIcon } from "lucide-react";
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from "@/shared/components/ui/dropdown-menu";
import { cn } from "@/shared/lib/utils";
import { CADRE_MENU, COULEURS_MENU, ELEMENT_SURVOLE, VARIABLES_MENU } from "./couleurs-menu";

export type AutreAction = {
  id: string;
  libelle: string;
  icone: LucideIcon;
  lien?: string;
  executer?: () => void;
  desactivee?: boolean;
  /** Action destructrice (suppression) : rouge, comme « Déconnexion » du menu de compte. */
  danger?: boolean;
  titre?: string;
};

const ITEM = cn("gap-2.5 rounded-[5px] px-2.5 py-2 text-[13.5px]", ELEMENT_SURVOLE);
const ITEM_DANGER =
  "gap-2.5 rounded-[5px] px-2.5 py-2 text-[13.5px] text-[#b91c1c] data-highlighted:bg-[#fef2f2] data-highlighted:text-[#b91c1c] data-highlighted:**:text-[#b91c1c]";

/**
 * Bouton « ⋯ » et son menu d'actions secondaires d'une ligne de tableau, aux couleurs du menu de compte
 * de la barre du haut : fond teinté et liseré quand il est ouvert, même ombre, même survol.
 */
export function MenuAutresActions({ actions, libelle }: { actions: AutreAction[]; libelle: string }) {
  const [ouvert, setOuvert] = useState(false);
  return (
    <DropdownMenu open={ouvert} onOpenChange={setOuvert}>
      <DropdownMenuTrigger asChild>
        <button
          type="button"
          aria-label={`Autres actions · ${libelle}`}
          title="Autres actions"
          className={cn(
            "inline-flex h-7 w-7 flex-none cursor-pointer items-center justify-center rounded-[5px] border text-[#334155] transition-colors duration-150 active:scale-[0.98]",
            ouvert ? "border-transparent" : "border-[#cbd5e1] bg-white hover:bg-[#f1f5f9]",
          )}
          style={ouvert ? { background: COULEURS_MENU.teinte, boxShadow: `inset 0 0 0 1px ${COULEURS_MENU.lisere}`, color: COULEURS_MENU.texte } : undefined}
        >
          <MoreHorizontal size={15} />
        </button>
      </DropdownMenuTrigger>
      <DropdownMenuContent
        align="end"
        sideOffset={6}
        className={cn("w-auto min-w-[220px] p-1.5", CADRE_MENU)}
        style={VARIABLES_MENU}
      >
        {actions.map((a) => {
          const Icone = a.icone;
          const classe = a.danger ? ITEM_DANGER : ITEM;
          return a.lien ? (
            <DropdownMenuItem key={a.id} asChild className={classe} disabled={a.desactivee} title={a.titre}>
              <Link to={a.lien}>
                <Icone className="size-4" />
                {a.libelle}
              </Link>
            </DropdownMenuItem>
          ) : (
            <DropdownMenuItem key={a.id} className={classe} disabled={a.desactivee} title={a.titre} onSelect={a.executer}>
              <Icone className="size-4" />
              {a.libelle}
            </DropdownMenuItem>
          );
        })}
      </DropdownMenuContent>
    </DropdownMenu>
  );
}
