# 04 — Filtrage M3U & Interface Admin (Filament)

## 1. Pipeline de synchronisation & filtrage M3U (`iptv-org/iptv`)

La source M3U unique retenue est basée sur le dépôt **`iptv-org/iptv`** (lien principal : `https://iptv-org.github.io/iptv/index.m3u`, configurable dans Filament). L'objectif du pipeline Laravel est d'importer ce fichier proprement, d'en extraire toutes les métadonnées utiles et de ne publier aux clients que les chaînes sélectionnées.

### 1.1 Spécificités du format `iptv-org/iptv` gérées par le parser
- **Attributs `#EXTINF`** : `tvg-id`, `tvg-logo`, `group-title`, `tvg-country`, `tvg-language`, plus le titre brut après la virgule.
- **Extraction automatique du pays depuis `tvg-id`** : dans `iptv-org`, `tvg-id` suit le format `NomChaine.<pays>@<feed>` (ex. `RTI1.ci@SD`, `Africa24.fr@SD`). Si `tvg-country` est absent, le parser extrait automatiquement le code ISO pays (`CI`, `FR`, `SN`, etc.).
- **Nettoyage du titre & extraction des flags** :
  - Qualité entre parenthèses `(1080p)`, `(720p)`, `(540p)` → stockée dans `quality`.
  - Labels entre crochets `[Geo-blocked]`, `[Not 24/7]` → stockés dans `is_geo_blocked` et `is_not_247`.
  - Le nom nettoyé (ex. `RTI 1` au lieu de `RTI 1 (1080p) [Not 24/7]`) est stocké dans `display_name`.
- **Catégories multiples (`group-title`)** : `iptv-org` sépare parfois plusieurs catégories par `;` (ex. `Culture;Documentary`). Le parser découpe la chaîne sur `;`, applique les règles de filtrage sur chaque catégorie présente, et rattache la chaîne à sa catégorie principale retenue.
- **Directives `#EXTVLCOPT`** : lecture des lignes `#EXTVLCOPT:http-user-agent=...` et `#EXTVLCOPT:http-referrer=...` situées entre `#EXTINF` et l'URL du flux, stockées dans `http_user_agent` et `http_referrer` pour garantir la lecture dans `media_kit` côté Flutter.
- **Flux multiples** : plusieurs URLs pouvant partager le même `tvg-id` (qualités différentes ou flux de secours), `external_hash = sha256(stream_url)` permet de les gérer distinctement dans Filament.

### 1.2 Étapes du job `SyncM3uJob`

```text
1. Téléchargement HTTP du fichier .m3u depuis GitHub (streaming / fichier temporaire)
        │
        ▼
2. Parsing ligne par ligne (#EXTINF, #EXTVLCOPT, URL) + extraction pays/qualité/flags
        │
        ▼
3. Application des filtres rapides + Moteur de Règles (m3u_filter_rules)
   ├── Filtres rapides source : exclude_geo_blocked, exclude_not_247
   ├── Règles INCLUDE actives (si au moins une règle include existe, la chaîne doit matcher au moins une)
   └── Règles EXCLUDE actives (si la chaîne matche une règle exclude, elle est écartée)
        │
        ▼
4. Réconciliation en base (upsert via external_hash = sha256(stream_url))
   ├── Nouvelle chaîne  ──► insérée avec is_active = true (si elle a passé les règles) ou false (selon mode)
   ├── Chaîne existante (manual_override = false) ──► met à jour stream_url, headers HTTP, quality, flags, source_logo, tvg_id, last_seen_in_m3u_at
   └── Chaîne existante (manual_override = true)  ──► met à jour UNIQUEMENT stream_url, headers HTTP & last_seen_in_m3u_at
                                                      (préserve display_name, category_id, custom_logo, is_active)
        │
        ▼
5. Nettoyage & Cache
   ├── Chaînes absentes du M3U depuis X jours marquées inactives ou signalées
   ├── Incrémentation de app_settings.catalog_version
   └── Enregistrement du log de sync (nombre total lu, retenu, ajouté, mis à jour, durée)
```

### 1.3 Pourquoi le drapeau `manual_override` est essentiel ?
Lorsque l'administrateur **renomme une chaîne**, **change sa catégorie**, **désactive manuellement une chaîne** ou **ajoute un logo personnalisé**, `manual_override` passe automatiquement à `true`.
Ainsi, lors de la prochaine synchronisation GitHub, l'URL du flux est bien rafraîchie si elle a changé, **sans jamais écraser le travail éditorial de l'administrateur**.

### 1.4 Approche de filtrage à 2 niveaux (Simple et évolutive)
1. **Niveau 1 — Filtres automatiques (Source + Règles M3U)** :
   - Toggles rapides sur la source : **Exclure `[Geo-blocked]`** (actif par défaut) et **Exclure `[Not 24/7]`**.
   - Règles dynamiques : filtrer par **pays** (ex. `country IN (CI, FR, SN, CM, ...)` extrait du `tvg-id`), **langue** (`fr`, `en`), **groupe** (`group-title` : `Sports`, `News`, `Movies`, `Kids`, `General`, `Music`...), **qualité** (`720p`, `1080p`), ou **mots-clés** (ex. exclure `Test`, `Shop`).
   - Parfait pour réduire instantanément plus de 10 000 flux bruts à quelques centaines de chaînes pertinentes.
2. **Niveau 2 — Curation manuelle dans Filament** :
   - **Par Catégorie** : activer/désactiver toute une catégorie en un clic, la renommer, définir son ordre d'affichage, cocher `Contrôle parental`.
   - **Par Chaîne (Whitelist / Blacklist)** : toggle rapide `Actif/Inactif` dans le tableau, actions groupées (activer/désactiver/changer catégorie en masse), renommage, logo personnalisé.
   - **Test de santé des flux (`Healthcheck`)** : action dans Filament (individuelle ou en lot) qui envoie une requête `HEAD/GET` courte (timeout 5s) pour marquer chaque chaîne `online` ou `offline`, et permettre de filtrer/désactiver les flux morts.

---

## 2. Synchronisation EPG (Guide TV)

- L'admin peut renseigner une URL **XMLTV** (`.xml` ou `.xml.gz`) dans la configuration de la source.
- Le job `SyncEpgJob` :
  - Parse le flux XMLTV en streaming (`XMLReader` PHP pour une empreinte mémoire faible).
  - N'importe que les programmes correspondant aux `tvg_id` des **chaînes actives** en base (ce qui garde la table `epg_programs` très légère et rapide).
  - Ne conserve que la fenêtre `[maintenant - 2h, maintenant + 48h]`.

---

## 3. Organisation du Back-office Filament

| Section Filament | Ressources / Pages | Actions clés |
|------------------|-------------------|--------------|
| **Tableau de bord** | Widgets statistiques | Abonnés actifs, essais, en prolongation, expirés, chaînes en ligne/hors ligne, bouton "Synchroniser M3U" |
| **Catalogue TV** | `Source M3U`, `Règles de filtrage`, `Catégories`, `Chaînes` | Sync M3U/EPG, test des filtres (aperçu), toggle actif en 1 clic, actions groupées, test santé flux |
| **Clients & Abonnements** | `Utilisateurs`, `Abonnements`, `Appareils connectés`, `Paiements` | Créer/activer/prolonger un abonnement, suspendre un compte, révoquer un appareil, historique FCFA |
| **Offres & Paramètres** | `Tarifs (Plans)`, `Paramètres généraux` | Modifier les prix FCFA (Mensuel, Trimestriel, Semestriel, Annuel), définir `trial_days`, `grace_days`, `max_devices_per_user`, instructions de paiement |
