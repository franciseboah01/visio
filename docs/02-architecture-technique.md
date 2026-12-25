# 02 — Architecture technique

## 1. Vue d'ensemble

```text
                       ┌─────────────────────────────┐
                       │   GitHub (Fichier .m3u)     │
                       │   + Source EPG (XMLTV opt.) │
                       └──────────────┬──────────────┘
                                      │ Sync planifiée / manuelle (HTTP)
                                      ▼
┌─────────────────────────────────────────────────────────────────────────┐
│                         BACKEND LARAVEL (backend/)                      │
│                                                                         │
│  ┌─────────────────────┐   ┌─────────────────────┐   ┌───────────────┐  │
│  │ Admin Filament (Web)│   │ Services M3U & EPG  │   │ API REST v1   │  │
│  │ - Filtrage chaînes  │   │ - Parser M3U        │   │ - Sanctum     │  │
│  │ - Tarifs & Essai    │   │ - Moteur de règles  │   │ - Devices (2) │  │
│  │ - Abonnés & Devices │   │ - Healthcheck Jobs  │   │ - Catalogue   │  │
│  └──────────┬──────────┘   └──────────┬──────────┘   └───────┬───────┘  │
│             └─────────────────────────┼──────────────────────┘          │
│                                       ▼                                 │
│                        ┌─────────────────────────────┐                  │
│                        │   MySQL 8 + Cache / Queue   │                  │
│                        └─────────────────────────────┘                  │
└───────────────────────────────────────┬─────────────────────────────────┘
                                        │ HTTPS JSON (Bearer Token)
                ┌───────────────────────┼───────────────────────┐
                ▼                       ▼                       ▼
     ┌────────────────────┐  ┌────────────────────┐  ┌────────────────────┐
     │  Flutter Android   │  │ Flutter Android TV │  │  Flutter Windows   │
     │  (Tactile Mobile)  │  │  (Télécommande)    │  │  (Clavier/Souris)  │
     └─────────┬──────────┘  └─────────┬──────────┘  └─────────┬──────────┘
               └───────────────────────┼───────────────────────┘
                                       ▼ Lecture directe du flux vidéo
                            (Serveurs de streaming IPTV)
```

---

## 2. Principes d'architecture clés

### 2.1 Centralisation du M3U côté Laravel
- Le client Flutter **ne télécharge jamais** le fichier M3U GitHub directement.
- Laravel télécharge, parse, applique les règles de filtrage et stocke les chaînes validées dans MySQL.
- **Avantages** :
  - L'URL source GitHub reste privée côté serveur.
  - Les modifications faites dans Filament (masquer une chaîne, renommer, changer une catégorie) sont immédiatement répercutées sur tous les clients sans mise à jour de l'app.
  - Le client Flutter reçoit uniquement un JSON léger et rapide (mis en cache côté Laravel).

### 2.2 Diffusion vidéo
- Laravel fournit au client authentifié (avec abonnement valide) l'URL du flux de la chaîne (`stream_url`) au moment de la lecture ou dans le catalogue autorisé.
- Le flux vidéo est lu **directement par le lecteur Flutter** afin de ne pas saturer la bande passante du serveur Laravel.
- *Évolution possible* : si besoin plus tard, ajout d'un endpoint `GET /api/v1/channels/{id}/stream` générant une URL signée ou vérifiant les droits en temps réel à chaque zap. On adopte dès la V1 la séparation entre métadonnées de chaîne et résolution de flux (`stream_url` réservé aux abonnés actifs).

### 2.3 Authentification & Contrôle des 2 appareils simultanés
- Utilisation de **Laravel Sanctum** (`personal_access_tokens`).
- Une table dédiée `user_devices` lie chaque appareil (`device_id` généré et stocké localement sur l'appareil) à son `personal_access_token_id`.
- À chaque requête authentifiée, un middleware (`EnsureValidDeviceAndSubscription`) vérifie :
  1. Que le token et l'appareil sont toujours actifs (`revoked_at IS NULL`).
  2. Met à jour `last_seen_at` de manière throttled (ex. toutes les 5 minutes pour éviter d'écrire en BDD à chaque requête).
  3. Pour les routes protégées (chaînes, flux, EPG), que l'utilisateur a un statut `TRIAL`, `ACTIVE` ou `GRACE_PERIOD`.
- **Règle de connexion** :
  - Si `device_id` existe déjà pour cet utilisateur : on réutilise/renouvelle son token sans consommer de second slot.
  - Si `device_id` est nouveau et que l'utilisateur a déjà **2 appareils actifs** : refus avec `409 Conflict` + liste des appareils actifs pour permettre à l'utilisateur d'en déconnecter un.

### 2.4 Performance & Mise en cache
- **Catalogue de chaînes** : mis en cache dans Laravel (`Cache::remember`) par version de catalogue (`catalog_version` incrémentée à chaque modification admin ou sync M3U).
- **Queue Laravel (database driver en V1, Redis en prod)** :
  - Synchronisation M3U exécutée en tâche de fond (`SyncM3uJob`).
  - Synchronisation EPG exécutée en tâche de fond (`SyncEpgJob`).
  - Vérification de santé des flux (`CheckChannelsHealthJob`) exécutée par lots pour ne pas bloquer l'interface admin.
- **Scheduler Laravel (`cron`)** :
  - Sync M3U automatique (ex. toutes les 6h ou 24h, configurable dans l'admin).
  - Sync EPG quotidienne.
  - Expiration automatique des abonnements / passage en période de grâce toutes les heures.

### 2.5 Sécurité
- Mots de passe hashés avec `bcrypt` / `argon2id`.
- Code PIN de contrôle parental hashé côté serveur (jamais stocké en clair).
- Rate limiting sur `/auth/login`, `/auth/register` et `/parental/verify`.
- Validation stricte de toutes les entrées (FormRequests Laravel).
- HTTPS obligatoire en production.
- Isolation totale entre le panel Admin (table `admins` ou rôle `is_admin` dédié) et les utilisateurs clients.
