# Cache et préchargement SOF

Ce document décrit comment les données Oracle arrivent dans les pages SOF :
- ce qui est conservé, et où ;
- ce qui est jetable ;
- quand Oracle est relu ;
- ce que voit l'utilisateur.

Il s'adresse aux développeurs et à l'exploitation.

## 1. Le principe : trois couches

```text
Oracle sgp (lecture seule : rien n'y est jamais écrit)
   │  lecture (worker, jamais dans une requête HTTP longue)
   ▼
Cache Symfony « sof.oracle.cache »   JETABLE : lignes Oracle brutes, fraîcheur 30 min
   ▼
PostgreSQL                          PERSISTANT : copie Oracle, données validées, traitements
   ▼
API Symfony → React (TanStack Query : cache navigateur de 30 s, une clé par page et par période)
```

**La règle : le cache peut être vidé à tout moment sans rien perdre.** Tout ce qui est traité, validé ou saisi s'écrit d'abord dans PostgreSQL. Vider le cache, redémarrer, passer sous Redis ou subir une panne de cache coûte au pire une relecture d'Oracle.

| Donnée | Où | Durée |
|---|---|---|
| Lignes Oracle d'une extraction (preset × plage) | `sof_oracle_snapshot` (PostgreSQL) | dernière extraction |
| Données affichées d'une page | `sof_page_snapshot`, plus les tables métier (`sof_rapprochement`, `sof_recap_beac`, `sof_depense`…) | dernière version validée |
| Saisies et traitements locaux | `sof_operation_ajustement`, `sof_ligne_flechee`, `observation`, productions RAP, publications SROT… | permanent |
| Trace des actualisations | `sof_page_actualisation` : qui, quand, état, comptes d'écarts | permanent (sauf jobs automatiques sans écart : 24 h) |
| Lectures Oracle récentes | pool `sof.oracle.cache` (`var/sof-cache`) | fraîches 30 min, gardées 1 h |
| État du préchargement | pool `sof.prechargement.etat` (`var/sof-cache`) | reconstruit par le cycle suivant |

Décision du 2026-12-08 : on garde **la dernière version validée** et ses traitements, sans versionner les anciennes. Garder toutes les versions demanderait une table nouvelle, donc une migration à valider.

## 2. Le préchargement en arrière-plan

Il n'y a ni cron ni Scheduler. **Ce sont les utilisateurs connectés qui entretiennent le préchargement** : sans utilisateur SOF connecté, aucun cycle ne tourne et Oracle n'est pas sollicité.

1. **Connexion** d'un utilisateur ayant accès à SOF (`PrechargementConnexionListener`, sur le pare-feu `gsr_login`). Un cycle part pour sa dernière plage de dates, ou à défaut pour la période en cours. La requête de connexion ne fait qu'envoyer un message.
2. **Cycle** (`PrechargementSofService::executerCycle`, transport `sof_prechargement`) :
   - Il compte les sessions SOF actives : ouvertes et jeton non expiré, rôles administrateur, agent SOF, chef SOF ou directeur DOMF.
   - **Aucune session : la chaîne s'arrête** et ne se reprogramme pas. La prochaine connexion la relance.
   - Sinon, il envoie, pour chaque plage active :
     - une **synchronisation Oracle → PostgreSQL par page** du catalogue (`SofPageOracleCatalogue`, 8 pages) ;
     - une **lecture Oracle par page à lecture directe** (`PrechargeurLecturesOracle`, 6 lectures) ;
     - la **première extraction des cinq « Traitement du mois »** (`PrechargeurTraitementsMois` : douanes, pétrole, fiscal, TVA, correspondants), écrite dans PostgreSQL, puis relancée à chaque cycle comme le bouton « Relancer » : les décisions de l'utilisateur sont conservées. Mois ouvert et entier seulement ; une période clôturée n'est plus relue.

     **Ordre** (`OrdrePrechargement`, décision du 2026-12-21) : recettes (douanes, pétrole, fiscal, TVA, correspondants), puis dépenses, puis états d'exécution. Le fiscal attend la fin du pétrole, dont il retire les opérations.

     Si le mois n'existe pas en base (exercice non créé ou supprimé), rien n'est envoyé, même s'il est la dernière plage de l'utilisateur.

     Ces messages sont traités **en parallèle** par les workers `sof_prechargement`.
   - **Le cycle automatique relance tout** (décision du 2026-12-22) : chaque page, lecture et traitement du mois repart, même chargé quelques minutes plus tôt. Seul ce qui est encore en file n'est pas renvoyé.
   - Il se **reprogramme** 30 min plus tard (`DelayStamp`, `SOF_SYNC_INTERVAL`).
3. **Nouvelle plage** choisie dans la barre du haut : chaque lecture SOF porte les en-têtes `X-SOF-Date-*` (`PlageConsulteeListener`). Quand l'utilisateur change de plage, un cycle part aussitôt pour elle, dans la file **prioritaire** (`sof_prechargement_prioritaire`) : il passe devant le cycle automatique. Il ne renvoie que ce qui manque, a été sauté ou a échoué ; les données de moins de 30 min sont gardées. Si l'utilisateur change encore de plage, ce qui attendait pour la précédente retourne dans la file normale.
4. **Plages rafraîchies par le cycle** : celles consultées dans les 60 dernières minutes, **2 au plus**, les plus récentes d'abord.

**Synchronisation automatique d'une page** (`SynchronisationAutomatiquePageService`). C'est le même chemin qu'Actualiser puis Valider, sans validation humaine. Décision du 2026-12-08 : Oracle → PostgreSQL automatiquement.
- **Période non ouverte** (en contrôle, validée, publiée) : la page est sautée. Ses données ne changent que par une action humaine.
- **Actualisation manuelle en cours** sur la page, ou **comparaison à valider depuis moins d'un cycle** (30 min) : la page est laissée tranquille. Au-delà, la comparaison est considérée comme abandonnée (« Plus tard » sans retour) : elle est close (« remplacée par la synchronisation automatique ») et la page est synchronisée. Décision du 2026-12-08 : sinon, une comparaison oubliée bloquerait la page indéfiniment. Actualiser, lancé à la main, reprend toujours la comparaison en attente.
- **Aucun écart** : rien n'est écrit. L'heure de l'instantané (« Actualiser HH:MM ») est mise à jour.
- **Écarts, ou page encore vide** : écriture métier et instantané, exactement comme au clic sur Valider. Le job reste dans `sof_page_actualisation` avec ses comptes d'écarts, et l'auteur `SYSTEME (préchargement)`.
- **Échec Oracle ou calcul** : le job reste en erreur, et PostgreSQL n'est pas modifié.

**Une lecture par cycle.** Un preset partagé par plusieurs pages (par exemple `dc-xrgv`, ou les trois pages pétrole) n'est lu qu'une fois par cycle : les autres pages réutilisent la lecture faite depuis le début du cycle. Un verrou par clé de cache évite deux extractions identiques en même temps.

**Anti-doublon :**
- un identifiant de chaîne (un message différé d'une ancienne chaîne est ignoré) ;
- l'état « en file » de chaque page et de chaque lecture ;
- des verrous advisory PostgreSQL (`sof.lock.factory`).

## 3. Actualiser et « Relire Oracle »

- **Actualiser** relance la page. Une lecture Oracle de moins de `SOF_SYNC_FRESHNESS` minutes (30), préchargée ou faite par une autre page, est réutilisée, et la comparaison s'affiche en quelques secondes. Les étapes l'indiquent : « Oracle lu à HH:MM, réutilisé ».
- **« Relire Oracle maintenant »**, dans la fenêtre de comparaison, envoie `POST /api/v1/sof/pages/{page}/actualiser?relire_oracle=1`. Chaque source est relue dans Oracle. Le paramètre est optionnel ; l'URL, la méthode et le JSON sont inchangés.
- **Pages qui lisent Oracle à l'ouverture** (Recettes douanières et pétrolières SROT, RAP et remboursements TVA, états de liquidation) : l'ouverture reçoit la lecture préchargée. « Rafraîchir », « Extraire » et l'actualisation d'onglet envoient `relire_oracle=1`.

- **« Traitement du mois »** (pétrole, douanes, fiscal, TVA) : à l'ouverture, si PostgreSQL n'a aucune extraction pour la période, l'extraction Oracle part d'elle-même (`hooks/useExtractionMois.ts`). Conditions : droit d'extraire (chef SOF), mois ouvert et plage d'un mois entier. Après un échec, pas de nouvel essai automatique avant un rechargement de l'application. Elle passe par `sof_page_active`, qui a son worker réservé : elle n'attend ni le préchargement, ni les productions.

## 4. Front : lazy loading et cache navigateur

- **Dialog Actualiser** : il est chargé au premier clic (`React.lazy` dans `SofOraclePageChrome`), en fichier séparé.
- **Données d'une page Oracle** : `GET /pages/{code}/donnees` passe par TanStack Query (`optionsPageDonnees`, clé `['sof','pages','donnees', contexte, page]`).
  - Revenir sur la page dans les 30 s ne rappelle pas l'API.
  - Un changement de période annule les lectures de l'ancienne.
- **Après Actualiser ou Valider**, seule la clé de la page concernée est invalidée puis relue. Les onglets se rechargent à leur ouverture.
- **Survol du menu** : il précharge les données des 8 pages Oracle (`lib/pages-oracle.ts`).

## 5. Gestion du cache Symfony

| Pool | Contenu | Réglages |
|---|---|---|
| `sof.oracle.cache` | lectures Oracle (presets, lectures de page, calcul de l'exécution des dépenses) | tags `sof_ora_preset_*`, `sof_ora_lecture_*`, `sof_ora_plage_*` |
| `sof.prechargement.etat` | chaîne, plages, dernières synchronisations | — |
| `sessions.cache`, `sof.traitements_differes.cache` | inchangés | — |

Comportement de `SofOracleLignesCache` :
- **Fraîcheur** calculée sur la date d'extraction, et non sur le TTL. Les valeurs sont gardées 2 cycles.
- **Ancienne valeur servie** si la relecture échoue : erreur technique ou `LectureOracleException`. Elle l'est aussi si une relecture est déjà en cours dans un autre processus.
- **Erreurs métier** (`DonneesInvalidesException`, par exemple des dates invalides) : jamais masquées.
- **Extraction partielle** (par exemple un compte douanier en erreur) : renvoyée, mais pas conservée.
- **Purge** des fichiers expirés à chaque cycle. À la main : `php bin/console cache:pool:prune`.

**Suivi en développement.** Une icône flottante, déplaçable, s'affiche sur les pages SOF (`components/dev/SuiviChargements.tsx`, front en mode dev seulement). Elle ouvre la liste des chargements et leur état : cycle, files Messenger, présence d'un worker, pages, lectures, extractions, actualisations et productions. Les données viennent de `GET /api/v1/dev/sof/chargements`, une route qui n'existe qu'en `APP_ENV=dev`. Elle ne lance rien et ne lit pas Oracle. Deux actions, pour le chef SOF : **Vider l'historique** (la liste seulement) et **Tout annuler** (`AnnulateurChargements` : retire des files ce qui attend ; ce qui tourne s'arrête à la fin de la lecture Oracle en cours, sans rien écrire). Les productions et le prochain cycle automatique ne sont pas touchés.

Commandes utiles :

```text
php bin/console sof:prechargement:etat                          # chaîne, plages, dernières synchronisations
php bin/console sof:prechargement:lancer [--debut= --fin=]      # un cycle tout de suite
php bin/console cache:pool:clear sof.oracle.cache               # vider les lectures Oracle (sans perte)
php bin/console cache:pool:invalidate-tags sof_ora_plage_20220301_20220331 --pool=sof.oracle.cache
```

**Passer à Redis.** Le passage devient nécessaire quand le web et les workers ne partagent plus le même disque. Il suffit de remplacer `adapter: sof.cache.adapter.persistant` par `cache.adapter.redis` (avec `provider`) dans `config/packages/cache.yaml`. Le code ne dépend que des interfaces de cache.

## 6. Réglages

Toutes ces valeurs sont lues par `AppConfig`. Elles ont une valeur par défaut dans `config/services.yaml`.

| Variable | Défaut | Rôle |
|---|---|---|
| `SOF_SYNC_FRESHNESS` | 30 | minutes pendant lesquelles une lecture Oracle est réutilisée |
| `SOF_SYNC_INTERVAL` | 30 | minutes entre deux cycles |
| `SOF_PRECHARGEMENT_ACTIF` | 1 | 0 désactive tout le préchargement |
| `SOF_PRECHARGEMENT_PLAGES_MAX` | 2 | plages rafraîchies par cycle |
| `SOF_PRECHARGEMENT_FENETRE_MINUTES` | 60 | une plage vue depuis moins longtemps est « active » |

Workers : au moins **2 processus `sof_prechargement`**, en plus de ceux de `sof_long` (voir `deploiement-perf.md` § 4). En dev : 3, avec `scripts\dev.ps1` (`-WorkersPrechargement N` pour changer) comme avec `symfony server:start` (`.symfony.local.yaml`). Avec 0 worker, les cycles attendent dans la file.

## 7. Charge Oracle et mesures

Un cycle lit, par plage, les **9 presets** distincts du catalogue et les **6 lectures** des pages à lecture directe. Une extraction prend de quelques secondes à environ 160 s (`mesures-perf.md` § 5). Avec 2 workers et 2 plages, un cycle peut approcher l'intervalle. Les gardes « en file » et « déjà lu dans ce cycle » empêchent l'empilement : il faut alors augmenter les workers, ou réduire `SOF_PRECHARGEMENT_PLAGES_MAX`.

### Mesures en dev (2026-12-08)

Mesuré avec le catalogue de l'époque (19 pages, 18 presets, 9 lectures). Conditions : plage 2022-03-01 → 2022-03-31, période ouverte, Oracle `sgp` de dev, 2 workers `sof_prechargement`, Symfony CLI (un seul `php-cgi`).

| Mesure | Résultat |
|---|---|
| 1er cycle (19 pages encore vides + 9 lectures) | environ 17 min ; 17 pages enregistrées, 2 en erreur (défaut corrigé, voir plus bas) |
| Presets les plus longs | `ig-recettes-fiscales` environ 8 min ; `dc-xrgv` environ 5 min 30 ; `ig-mvm-fe` environ 1 à 3 min ; `ig-douanes` environ 2 min ; la plupart des autres quelques secondes |
| Lectures directes reprises d'une synchronisation de page du même cycle | 5 sur 9 (« Déjà lu à HH:MM »), sans relire Oracle |
| 2e cycle (pages déjà enregistrées, Oracle relu) | environ 5 min ; 17 pages « à jour » (aucun écart, rien d'écrit), en 0 à 14 s chacune sauf les gros presets (Recettes fiscales 151 s) ; la page en erreur au 1er cycle est enregistrée |
| Plus aucun utilisateur connecté | le cycle s'arrête (« Aucun utilisateur SOF connecté »), n'envoie rien et ne se reprogramme pas ; un cycle différé d'une ancienne chaîne est ignoré |
| Ouverture d'une page à lecture directe, cache chaud | 0,17 à 0,38 s (lot douanier : 1,5 Mo en 0,17 s, contre 104 à 158 s auparavant) |
| Actualiser (Remboursements TVA), lecture de moins de 30 min réutilisée | comparaison en 3,0 s |
| « Relire Oracle maintenant », même page | 47,8 s |
| `cache:pool:clear sof.oracle.cache`, puis lecture | données de page inchangées depuis PostgreSQL (0,37 s) ; lecture directe : 6,8 s (Oracle), puis 0,35 s (cache) |

**Défaut trouvé pendant cette mesure, et corrigé.** Deux pages qui partagent un preset le lisaient une seule fois, mais en enregistraient toutes deux la ligne `sof_oracle_snapshot`. La seconde violait la contrainte unique et fermait l'EntityManager. L'enregistrement se fait maintenant sous verrou, et un job en échec repasse en erreur au lieu de rester « en cours ».

## 8. Candidats à supprimer (à confirmer, règle n° 4 de CLAUDE.md)

Ces éléments viennent de l'ancienne « synchronisation de fond », retirée au lot 18, ou n'ont plus d'usage. Rien n'est supprimé sans confirmation.

| Élément | Preuve | Remarque |
|---|---|---|
| Paramètres `sof.extraction.fraicheur_minutes`, `sof.extraction.timeout_secondes` (`config/services.yaml`) | aucune référence dans `src/` | la fraîcheur passe par `AppConfig::oracleFraicheurSecondes()` |
| Variables `SOF_SYNC_ACTIVITY_WINDOW`, `SOF_ACTIVITY_WRITE_THROTTLE` (`.env`) | lues nulle part | — |
| Entité `SofSyncActivite` et son repository | référencés seulement l'un par l'autre | table `sof_sync_activite` : la supprimer demande une migration |
| `ExtractionSyncService`, commande `sof:extraction:planifier-sync` | désactivés (410 ou sans effet) | des routes répondent 410 : leur retrait doit être validé |
| `prechaufferOracleLive` (front, `api/commun/oracle-live.ts`) | jamais appelée | — |
| Appels `OracleLectureDirecteService::prechauffer(..., false)` (exécution des dépenses, dépenses automatisées) | sans `force`, ils lancent des processus console qui ne lisent que PostgreSQL | coût inutile ; le préchargement les remplace |
