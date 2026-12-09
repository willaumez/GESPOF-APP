import type { NoeudSrot } from "@/portails/Sof/types/regles-flechage.interface";

/** Nœuds dans l'ordre d'affichage (parcours en profondeur). */
export function aplatir(noeuds: NoeudSrot[]): NoeudSrot[] {
  const out: NoeudSrot[] = [];
  const visiter = (liste: NoeudSrot[]) => {
    for (const n of liste) {
      out.push(n);
      visiter(n.enfants);
    }
  };
  visiter(noeuds);
  return out;
}

export function trouverLigne(noeuds: NoeudSrot[], code: string | null): NoeudSrot | null {
  if (!code) return null;
  return aplatir(noeuds).find((n) => n.code === code && !n.groupe) ?? null;
}

function correspond(n: NoeudSrot, terme: string): boolean {
  return `${n.provisoire ? "" : n.code} ${n.libelle}`.toLowerCase().includes(terme);
}

/**
 * Recherche par code ou libellé : une ligne trouvée garde ses regroupements parents ; un
 * regroupement trouvé garde toutes ses lignes.
 */
export function filtrerArbre(noeuds: NoeudSrot[], recherche: string): NoeudSrot[] {
  const terme = recherche.trim().toLowerCase();
  if (!terme) return noeuds;
  const out: NoeudSrot[] = [];
  for (const n of noeuds) {
    if (correspond(n, terme)) {
      out.push(n);
      continue;
    }
    const enfants = filtrerArbre(n.enfants, recherche);
    if (enfants.length > 0) out.push({ ...n, enfants });
  }
  return out;
}

/** Lignes où une règle peut mener (sélecteur de l'éditeur), avec leur regroupement. */
export function lignesChoisissables(
  noeuds: NoeudSrot[],
): { code: string; libelle: string; regroupement: string }[] {
  return aplatir(noeuds)
    .filter((n) => n.choisissable)
    .map((n) => ({ code: n.code, libelle: n.libelle, regroupement: n.chemin[n.chemin.length - 1] ?? "" }));
}

/** Nombre de règles qui mènent à une ligne (exclusions non comptées par le serveur). */
export function nombreRegles(n: NoeudSrot): number {
  return n.regles.length;
}

/** Ligne affichée par défaut : la première qui reçoit des règles, sinon la première ligne. */
export function ligneParDefaut(noeuds: NoeudSrot[]): NoeudSrot | null {
  const lignes = aplatir(noeuds).filter((n) => !n.groupe);
  return lignes.find((n) => n.regles.length > 0) ?? lignes[0] ?? null;
}
