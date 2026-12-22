import { useEffect, useRef, useState, type PointerEvent as PointerEventReact } from "react";

export type Position = { x: number; y: number };

const MARGE = 8;
/** En deçà, le geste est un clic ; au-delà, un déplacement. */
const SEUIL_DEPLACEMENT = 5;

function borner({ x, y }: Position, taille: number): Position {
  return {
    x: Math.min(Math.max(MARGE, x), Math.max(MARGE, window.innerWidth - taille - MARGE)),
    y: Math.min(Math.max(MARGE, y), Math.max(MARGE, window.innerHeight - taille - MARGE)),
  };
}

function lirePosition(cle: string, taille: number): Position | null {
  try {
    const p = JSON.parse(localStorage.getItem(cle) ?? "null") as Position | null;
    if (p && Number.isFinite(p.x) && Number.isFinite(p.y)) return borner(p, taille);
  } catch {
    // Valeur illisible : position par défaut.
  }
  return null;
}

/**
 * Bouton rond déplaçable sur tout l'écran, position gardée dans le navigateur (`cle`).
 * `position` vaut `null` tant qu'il n'a jamais été déplacé : le bouton garde alors sa place d'origine.
 * Le geste est suivi sur `window` : le bouton peut changer de parent (portail) pendant le déplacement.
 */
export function useBoutonDeplacable(cle: string, taille: number) {
  const [position, setPosition] = useState<Position | null>(() => lirePosition(cle, taille));
  /** Un déplacement se termine par un « click » du navigateur : il ne doit pas déclencher l'action. */
  const ignorerClic = useRef(false);
  const arreter = useRef<(() => void) | null>(null);

  useEffect(() => {
    const recadrer = () => setPosition((p) => (p ? borner(p, taille) : p));
    window.addEventListener("resize", recadrer);
    return () => {
      window.removeEventListener("resize", recadrer);
      arreter.current?.();
    };
  }, [taille]);

  function onPointerDown(e: PointerEventReact<HTMLElement>) {
    if (e.button !== 0) return;
    ignorerClic.current = false;
    const cadre = e.currentTarget.getBoundingClientRect();
    const depart = { x: e.clientX, y: e.clientY };
    const origine = position ?? { x: cadre.left, y: cadre.top };
    let derniere: Position | null = null;

    const deplacer = (ev: PointerEvent) => {
      const dx = ev.clientX - depart.x;
      const dy = ev.clientY - depart.y;
      if (derniere === null && Math.hypot(dx, dy) < SEUIL_DEPLACEMENT) return;
      derniere = borner({ x: origine.x + dx, y: origine.y + dy }, taille);
      setPosition(derniere);
    };
    const terminer = () => {
      arreter.current?.();
      if (derniere !== null) {
        ignorerClic.current = true;
        localStorage.setItem(cle, JSON.stringify(derniere));
      }
    };
    arreter.current = () => {
      window.removeEventListener("pointermove", deplacer);
      window.removeEventListener("pointerup", terminer);
      window.removeEventListener("pointercancel", terminer);
      arreter.current = null;
    };
    window.addEventListener("pointermove", deplacer);
    window.addEventListener("pointerup", terminer);
    window.addEventListener("pointercancel", terminer);
  }

  /** À appeler dans `onClick` : `false` si le clic termine un déplacement. */
  function clicAutorise(): boolean {
    const autorise = !ignorerClic.current;
    ignorerClic.current = false;
    return autorise;
  }

  return { position, onPointerDown, clicAutorise };
}
