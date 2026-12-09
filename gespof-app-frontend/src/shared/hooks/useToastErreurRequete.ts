import { useEffect } from "react";
import { toast } from "sonner";
import { estAnnulation } from "@/shared/lib/api";

/**
 * Affiche une fois l'erreur d'une requête TanStack Query (après ses éventuelles nouvelles
 * tentatives). Une annulation volontaire (page quittée, période changée) n'affiche rien.
 */
export function useToastErreurRequete(erreur: unknown, messageParDefaut: string): void {
  useEffect(() => {
    if (!erreur || estAnnulation(erreur)) return;
    toast.error(erreur instanceof Error ? erreur.message : messageParDefaut);
  }, [erreur, messageParDefaut]);
}
