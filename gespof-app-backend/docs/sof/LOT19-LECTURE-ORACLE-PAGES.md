# Pages métier Oracle — lecture locale

## UX

- `useDonneesOracle` : rappel du GET métier (pas de sync Oracle).
- `FraicheurSources` (SROT) : lecture des statuts locaux ; bouton Actualiser.
- `SofPageHeader` : props `onRecharger` / `extraitLe` sur les pages IG/GC.

## Ops

Les pages affichent les lots déjà en base. Aucun `messenger:consume` ni `sof:extraction:planifier-sync` n’est requis pour l’affichage.
