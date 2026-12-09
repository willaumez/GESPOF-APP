import { QueryClient } from "@tanstack/react-query";
import { ErreurApi } from "@/shared/lib/api";

/**
 * Pas de nouvelle tentative sur une erreur client (4xx : droits, données invalides, session,
 * délai dépassé) ; au plus 2 nouvelles tentatives sur une erreur serveur ou réseau.
 */
export function doitReessayer(echecs: number, erreur: unknown): boolean {
  if (erreur instanceof ErreurApi && erreur.status >= 400 && erreur.status < 500) {
    return false;
  }
  return echecs < 2;
}

export function creerQueryClient(): QueryClient {
  return new QueryClient({
    defaultOptions: {
      queries: {
        // Données considérées fraîches 30 s : revenir sur une page n'appelle pas l'API.
        staleTime: 30_000,
        gcTime: 10 * 60_000,
        refetchOnWindowFocus: false,
        retry: doitReessayer,
      },
    },
  });
}

/** Client unique de l'application (aussi utilisé hors composants : préchargement au survol). */
export const queryClient = creerQueryClient();
