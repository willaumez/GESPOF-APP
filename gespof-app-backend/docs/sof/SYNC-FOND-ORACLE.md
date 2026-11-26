# Sync fond Oracle + activité utilisateur

## Flux

```
Cron (intervalle SOF_SYNC_INTERVAL)
  → sof:extraction:planifier-sync
    → presets actifs + périmés : UN SEUL mis en file (les autres → prochain tick)
    → skipped_inactive / skipped_fresh / deferred_next_tick

Page métier
  → header X-SOF-Sync-Presets (activité sof_sync_activite)
  → lecture API locale immédiate
  → POST /extractions/consulter
      → si perime/absent : RESUME async d’un seul preset à la fois
  → bouton « Recharger les données »
      → POST /extractions/sync { forcer: true, attendre: true } (origine MANUAL)
```

Vérif SQL pétrole (état-par-compte) :

```bash
php -d max_execution_time=0 bin/console sof:extraction:comparer-sql-etat-compte --debut=01/03/2022 --fin=31/03/2022
```

## Commandes ops

```bash
php bin/console doctrine:migrations:migrate
php bin/console messenger:setup-transports   # table messenger_messages
php bin/console sof:extraction:planifier-sync
php bin/console messenger:consume async -vv --time-limit=1800 --memory-limit=512M
```

Timezone de référence : `Africa/Libreville`.

## Paramètres (.env)

| Variable | Défaut | Rôle |
|----------|--------|------|
| `SOF_SYNC_ACTIVITY_WINDOW` | 30 | minutes d'activité requises pour le cron |
| `SOF_SYNC_FRESHNESS` | 30 | âge max snapshot (= fraîcheur) |
| `SOF_SYNC_INTERVAL` | 30 | intervalle cron documenté |
| `SOF_ACTIVITY_WRITE_THROTTLE` | 60 | secondes entre deux UPSERT activité |
| `LOCK_DSN` | `postgresql://…` (même host que `DATABASE_URL`) | verrou sync (table `lock_keys`) |

Logs : canal Monolog `sof_sync` → `var/log/sof_sync.log` (`decision`: dispatched / skipped_inactive / skipped_fresh / skipped_locked).

## API

| Route | Rôle |
|-------|------|
| `POST …/extractions/consulter` | Statuts + reprise RESUME si périmé (pas d'activité polling) |
| `POST …/extractions/sync` | Sync (`forcer` = MANUAL) |
| `GET …/extractions/statuts` | Vue Imports |

## Table `sof_sync_activite`

PK `(preset, plage_cle)` — `plage_cle` = `Y-m` (mois) ou `debut_fin` ISO.
