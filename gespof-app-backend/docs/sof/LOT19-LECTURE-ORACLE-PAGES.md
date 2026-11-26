# Pages métier Oracle — lecture locale

Complète [SYNC-FOND-ORACLE.md](./SYNC-FOND-ORACLE.md).

## UX

- `useDonneesOracle` : affiche immédiatement le snapshot local ; sync Oracle seulement si `absent` ou via **Recharger les données**.
- `FraicheurSources` (SROT) : pas d’auto-extraction ; bouton Recharger.
- `SofPageHeader` : props `onRecharger` / `extraitLe` sur les pages IG/GC.

## Ops

```bash
php bin/console sof:extraction:planifier-sync
php bin/console messenger:consume async -vv --time-limit=1800
```
