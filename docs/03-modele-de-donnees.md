# 03 — Modèle de données (MySQL)

## 1. Schéma relationnel (Vue d'ensemble)

```text
users ──┬──< user_devices >── personal_access_tokens
        ├──< subscriptions >── plans
        ├──< payments >── subscriptions
        ├──< favorites >── channels
        └──< watch_histories >── channels

m3u_sources ──< m3u_filter_rules
            ──< m3u_sync_logs

categories ──< channels ──< epg_programs

app_settings (clé / valeur pour essai, prolongation, limites, EPG...)
```

---

## 2. Détail des tables

### 2.1 `users` (Comptes clients & admins)
| Colonne | Type | Contraintes / Description |
|---------|------|---------------------------|
| `id` | `BIGINT UNSIGNED` | PK, Auto-increment |
| `name` | `VARCHAR(120)` | Nullable (nom d'affichage optionnel) |
| `phone` | `VARCHAR(25)` | **UNIQUE**, NOT NULL (format E.164, ex. `+2250700000000`) |
| `email` | `VARCHAR(191)` | UNIQUE, Nullable (utilisé surtout pour les comptes Admin Filament) |
| `password` | `VARCHAR(255)` | NOT NULL (hashé) |
| `role` | `ENUM('client', 'admin')` | DEFAULT `'client'`, INDEX |
| `is_active` | `BOOLEAN` | DEFAULT `true` (permet de bannir un compte) |
| `parental_pin` | `VARCHAR(255)` | Nullable (PIN 4 chiffres hashé) |
| `parental_enabled` | `BOOLEAN` | DEFAULT `false` |
| `trial_used_at` | `TIMESTAMP` | Nullable (garantit un seul essai gratuit par compte) |
| `created_at` / `updated_at` | `TIMESTAMP` | Laravel timestamps |

---

### 2.2 `user_devices` (Gestion des 2 appareils simultanés)
| Colonne | Type | Contraintes / Description |
|---------|------|---------------------------|
| `id` | `BIGINT UNSIGNED` | PK |
| `user_id` | `BIGINT UNSIGNED` | FK → `users.id` ON DELETE CASCADE, INDEX |
| `token_id` | `BIGINT UNSIGNED` | Nullable, FK → `personal_access_tokens.id` ON DELETE SET NULL |
| `device_id` | `VARCHAR(128)` | NOT NULL (identifiant unique généré sur l'appareil) |
| `device_name` | `VARCHAR(120)` | NOT NULL (ex. `Samsung S23`, `Xiaomi TV Box`, `PC Windows`) |
| `platform` | `ENUM('android_mobile', 'android_tv', 'windows', 'ios', 'other')` | NOT NULL |
| `app_version` | `VARCHAR(30)` | Nullable |
| `ip_address` | `VARCHAR(45)` | Nullable |
| `last_seen_at` | `TIMESTAMP` | Nullable |
| `revoked_at` | `TIMESTAMP` | Nullable (`NULL` = appareil actuellement actif) |
| `created_at` / `updated_at` | `TIMESTAMP` | |

> **Index** : `UNIQUE (user_id, device_id)` et `INDEX (user_id, revoked_at)`.

---

### 2.3 `plans` (Tarifs des 4 durées — Formule unique)
| Colonne | Type | Contraintes / Description |
|---------|------|---------------------------|
| `id` | `BIGINT UNSIGNED` | PK |
| `code` | `ENUM('monthly', 'quarterly', 'semiannual', 'annual')` | **UNIQUE**, NOT NULL |
| `name` | `VARCHAR(100)` | NOT NULL (ex. `Mensuel`, `Trimestriel`, `Semestriel`, `Annuel`) |
| `duration_days` | `INT UNSIGNED` | NOT NULL (`30`, `90`, `180`, `365`) |
| `price_fcfa` | `INT UNSIGNED` | NOT NULL (montant entier en FCFA, ex. `2500`) |
| `is_active` | `BOOLEAN` | DEFAULT `true` |
| `sort_order` | `TINYINT UNSIGNED` | DEFAULT `0` |
| `created_at` / `updated_at` | `TIMESTAMP` | |

---

### 2.4 `subscriptions` (Abonnements clients)
| Colonne | Type | Contraintes / Description |
|---------|------|---------------------------|
| `id` | `BIGINT UNSIGNED` | PK |
| `user_id` | `BIGINT UNSIGNED` | FK → `users.id` ON DELETE CASCADE, INDEX |
| `plan_id` | `BIGINT UNSIGNED` | Nullable (NULL si essai gratuit), FK → `plans.id` |
| `status` | `ENUM('trial', 'active', 'grace_period', 'expired', 'suspended')` | NOT NULL, INDEX |
| `starts_at` | `TIMESTAMP` | NOT NULL |
| `ends_at` | `TIMESTAMP` | NOT NULL (fin de l'essai ou de la période payée) |
| `grace_ends_at` | `TIMESTAMP` | Nullable (date de fin de prolongation = `ends_at + grace_days`) |
| `activated_by` | `BIGINT UNSIGNED` | Nullable, FK → `users.id` (admin ayant activé) |
| `notes` | `TEXT` | Nullable |
| `created_at` / `updated_at` | `TIMESTAMP` | |

---

### 2.5 `payments` (Historique des paiements — prêt pour Mobile Money V2)
| Colonne | Type | Contraintes / Description |
|---------|------|---------------------------|
| `id` | `BIGINT UNSIGNED` | PK |
| `user_id` | `BIGINT UNSIGNED` | FK → `users.id` ON DELETE CASCADE, INDEX |
| `subscription_id` | `BIGINT UNSIGNED` | Nullable, FK → `subscriptions.id` ON DELETE SET NULL |
| `plan_id` | `BIGINT UNSIGNED` | FK → `plans.id` |
| `amount_fcfa` | `INT UNSIGNED` | NOT NULL |
| `currency` | `VARCHAR(10)` | DEFAULT `'XOF'` |
| `provider` | `VARCHAR(50)` | NOT NULL (`manual`, `cinetpay`, `fedapay`, `wave`, `orange_money`, etc.) |
| `provider_reference` | `VARCHAR(191)` | Nullable, INDEX |
| `status` | `ENUM('pending', 'paid', 'failed', 'refunded')` | DEFAULT `'pending'`, INDEX |
| `paid_at` | `TIMESTAMP` | Nullable |
| `metadata` | `JSON` | Nullable (payload brut de la passerelle mobile money) |
| `created_at` / `updated_at` | `TIMESTAMP` | |

---

### 2.6 `m3u_sources` (Source M3U GitHub unique — `iptv-org/iptv`)
| Colonne | Type | Contraintes / Description |
|---------|------|---------------------------|
| `id` | `BIGINT UNSIGNED` | PK |
| `name` | `VARCHAR(120)` | NOT NULL (ex. `IPTV-Org Principal`) |
| `url` | `VARCHAR(1000)` | NOT NULL (ex. `https://iptv-org.github.io/iptv/index.m3u`) |
| `epg_url` | `VARCHAR(1000)` | Nullable (lien XMLTV optionnel) |
| `exclude_geo_blocked` | `BOOLEAN` | DEFAULT `true` (exclut automatiquement les flux `[Geo-blocked]`) |
| `exclude_not_247` | `BOOLEAN` | DEFAULT `false` (exclut automatiquement les flux `[Not 24/7]`) |
| `sync_interval_hours` | `INT UNSIGNED` | DEFAULT `12` |
| `is_active` | `BOOLEAN` | DEFAULT `true` |
| `last_synced_at` | `TIMESTAMP` | Nullable |
| `last_sync_status` | `ENUM('success', 'failed', 'running')` | Nullable |
| `last_sync_message` | `TEXT` | Nullable |
| `created_at` / `updated_at` | `TIMESTAMP` | |

---

### 2.7 `m3u_filter_rules` (Règles de filtrage automatique)
| Colonne | Type | Contraintes / Description |
|---------|------|---------------------------|
| `id` | `BIGINT UNSIGNED` | PK |
| `m3u_source_id` | `BIGINT UNSIGNED` | FK → `m3u_sources.id` ON DELETE CASCADE |
| `rule_type` | `ENUM('include', 'exclude')` | NOT NULL |
| `field` | `ENUM('group_title', 'country', 'language', 'channel_name', 'tvg_id', 'quality', 'url')` | NOT NULL |
| `operator` | `ENUM('equals', 'contains', 'starts_with', 'regex')` | DEFAULT `'contains'` |
| `value` | `VARCHAR(255)` | NOT NULL |
| `is_active` | `BOOLEAN` | DEFAULT `true` |
| `priority` | `INT` | DEFAULT `0` |
| `created_at` / `updated_at` | `TIMESTAMP` | |

---

### 2.8 `categories` (Catégories affichées aux clients)
| Colonne | Type | Contraintes / Description |
|---------|------|---------------------------|
| `id` | `BIGINT UNSIGNED` | PK |
| `source_group_name` | `VARCHAR(191)` | UNIQUE, Nullable (`group-title` d'origine dans le M3U) |
| `name` | `VARCHAR(120)` | NOT NULL (nom affiché, modifiable par l'admin) |
| `slug` | `VARCHAR(140)` | UNIQUE, NOT NULL |
| `icon` | `VARCHAR(255)` | Nullable |
| `is_visible` | `BOOLEAN` | DEFAULT `true` |
| `is_adult` | `BOOLEAN` | DEFAULT `false` (protégé par contrôle parental) |
| `sort_order` | `INT` | DEFAULT `0` |
| `created_at` / `updated_at` | `TIMESTAMP` | |

---

### 2.9 `channels` (Chaînes importées et filtrées)
| Colonne | Type | Contraintes / Description |
|---------|------|---------------------------|
| `id` | `BIGINT UNSIGNED` | PK |
| `m3u_source_id` | `BIGINT UNSIGNED` | FK → `m3u_sources.id` ON DELETE CASCADE |
| `category_id` | `BIGINT UNSIGNED` | Nullable, FK → `categories.id` ON DELETE SET NULL, INDEX |
| `external_hash` | `CHAR(64)` | UNIQUE, NOT NULL (`sha256(stream_url)` pour réconciliation stable, même si plusieurs flux partagent le même `tvg_id`) |
| `tvg_id` | `VARCHAR(191)` | Nullable, INDEX (ex. `RTI1.ci@SD` — liaison EPG + extraction pays) |
| `source_name` | `VARCHAR(191)` | NOT NULL (nom brut dans le M3U, ex. `RTI 1 (1080p)`) |
| `display_name` | `VARCHAR(191)` | NOT NULL (nom nettoyé affiché, ex. `RTI 1` — modifiable par l'admin) |
| `quality` | `VARCHAR(20)` | Nullable (ex. `1080p`, `720p`, `540p` extrait du titre) |
| `is_geo_blocked` | `BOOLEAN` | DEFAULT `false`, INDEX (extrait du flag `[Geo-blocked]`) |
| `is_not_247` | `BOOLEAN` | DEFAULT `false`, INDEX (extrait du flag `[Not 24/7]`) |
| `source_logo` | `VARCHAR(1000)` | Nullable (`tvg-logo`) |
| `custom_logo` | `VARCHAR(1000)` | Nullable (remplace `source_logo` si défini) |
| `country` | `VARCHAR(10)` | Nullable, INDEX (code ISO majuscule ex. `CI`, `FR`, `SN`, extrait de `tvg-country` ou du suffixe de `tvg-id`) |
| `language` | `VARCHAR(30)` | Nullable |
| `stream_url` | `VARCHAR(1500)` | NOT NULL |
| `http_user_agent` | `VARCHAR(500)` | Nullable (extrait de `#EXTVLCOPT:http-user-agent=...`) |
| `http_referrer` | `VARCHAR(1000)` | Nullable (extrait de `#EXTVLCOPT:http-referrer=...`) |
| `is_active` | `BOOLEAN` | DEFAULT `false` (visible client uniquement si `true`) |
| `manual_override` | `BOOLEAN` | DEFAULT `false` (si `true`, les syncs M3U n'écrasent pas `is_active` / `display_name` / `category_id`) |
| `is_adult` | `BOOLEAN` | DEFAULT `false` (contrôle parental) |
| `sort_order` | `INT` | DEFAULT `0` |
| `health_status` | `ENUM('unknown', 'online', 'offline')` | DEFAULT `'unknown'`, INDEX |
| `last_checked_at` | `TIMESTAMP` | Nullable |
| `last_seen_in_m3u_at` | `TIMESTAMP` | Nullable |
| `created_at` / `updated_at` | `TIMESTAMP` | |

---

### 2.10 `epg_programs` (Guide TV)
| Colonne | Type | Contraintes / Description |
|---------|------|---------------------------|
| `id` | `BIGINT UNSIGNED` | PK |
| `tvg_id` | `VARCHAR(191)` | NOT NULL, INDEX |
| `title` | `VARCHAR(255)` | NOT NULL |
| `description` | `TEXT` | Nullable |
| `starts_at` | `TIMESTAMP` | NOT NULL, INDEX |
| `ends_at` | `TIMESTAMP` | NOT NULL, INDEX |

> **Index composé** : `INDEX (tvg_id, starts_at, ends_at)`. Les programmes passés de plus de 24h sont purgés automatiquement.

---

### 2.11 `favorites` & `watch_histories`
- **`favorites`** : `id`, `user_id` (FK), `channel_id` (FK), `created_at` — `UNIQUE (user_id, channel_id)`.
- **`watch_histories`** : `id`, `user_id` (FK), `channel_id` (FK), `watched_at` (`TIMESTAMP`), `duration_seconds` (`INT UNSIGNED`, nullable) — `UNIQUE (user_id, channel_id)` mis à jour à chaque visionnage pour garder un historique propre des dernières chaînes regardées.

---

### 2.12 `app_settings` (Paramètres globaux configurables dans Filament)
| Clé (`key`) | Exemple de valeur | Description |
|-------------|-------------------|-------------|
| `trial_days` | `3` | Durée de l'essai gratuit en jours |
| `grace_days` | `2` | Durée de prolongation après expiration en jours |
| `max_devices_per_user` | `2` | Nombre maximum d'appareils connectés simultanément |
| `currency` | `XOF` | Devise affichée (`FCFA`) |
| `payment_instructions` | `...` | Texte d'instructions affiché avant l'intégration Mobile Money V2 |
| `catalog_version` | `1` | Incrémenté à chaque changement de chaînes/catégories |
