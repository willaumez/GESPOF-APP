import type { CSSProperties } from "react";
import { getPortalMenu } from "@/shared/config/menu";
import { hexToHsl, withLightness } from "@/shared/lib/color";

/**
 * Couleurs des menus et des listes déroulantes du portail SOF, prises du menu de compte de la barre du
 * haut : fond teinté de la couleur du portail pour l'élément survolé ou choisi, texte foncé du portail,
 * même bordure et même ombre.
 */
const THEME = getPortalMenu("sof").theme;
const PRIMAIRE = hexToHsl(THEME.topColor);

export const COULEURS_MENU = {
  /** Fond de l'élément survolé, choisi, ou du bouton dont le menu est ouvert. */
  teinte: `${THEME.topColor}14`,
  /** Liseré du bouton dont le menu est ouvert. */
  lisere: `${THEME.topColor}33`,
  texte: THEME.textColor,
} as const;

/** Variables CSS posées sur le contenu du menu (`bg-(--menu-teinte)`, `text-(--menu-texte)`). */
export const VARIABLES_MENU = {
  "--primary": PRIMAIRE,
  "--accent": withLightness(PRIMAIRE, 16),
  "--menu-teinte": COULEURS_MENU.teinte,
  "--menu-texte": COULEURS_MENU.texte,
} as CSSProperties;

/** Cadre du contenu : bordure, arrondi et ombre du menu de compte. */
export const CADRE_MENU = "rounded-lg border border-[#e2e8f0] shadow-[0_12px_32px_-8px_rgba(15,23,42,.18)]";

/** Élément survolé ou parcouru au clavier : vert du portail, texte blanc (comme le menu de compte). */
export const ELEMENT_SURVOLE =
  "data-highlighted:bg-accent data-highlighted:text-accent-foreground data-highlighted:**:text-accent-foreground data-selected:bg-accent data-selected:text-accent-foreground data-selected:**:text-accent-foreground";
