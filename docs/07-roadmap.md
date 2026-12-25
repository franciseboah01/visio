# 07 — Roadmap de développement

Le projet est découpé en **5 phases progressives** pour obtenir rapidement une version fonctionnelle testable sur Android, Android TV et Windows, puis enrichir les fonctionnalités.

---

## Phase 1 — Socle Backend Laravel & Admin Filament (`backend/`)
- Initialisation du projet Laravel + MySQL + Laravel Sanctum + Filament v3.
- Création des migrations et modèles : `users`, `user_devices`, `plans`, `subscriptions`, `payments`, `app_settings`.
- Seeder initial : compte Admin, les 4 plans (`Mensuel`, `Trimestriel`, `Semestriel`, `Annuel` en FCFA), paramètres par défaut (`trial_days`, `grace_days`, `max_devices_per_user = 2`).
- Écrans Filament pour :
  - Tarifs (Plans) et Paramètres globaux (`trial_days`, `grace_days`).
  - Utilisateurs, activation/prolongation manuelle d'abonnements et révocation d'appareils.
- Commande planifiée (Scheduler) de mise à jour automatique des statuts (`trial` → `expired`, `active` → `grace_period` → `expired`).

---

## Phase 2 — Pipeline M3U GitHub & Filtrage Admin (`backend/`)
- Migrations et modèles : `m3u_sources`, `m3u_filter_rules`, `categories`, `channels`, `epg_programs`.
- Service `M3uParserService` + `M3uFilterEngine` + Job `SyncM3uJob`.
- Ressources Filament :
  - Configuration de l'URL M3U GitHub + bouton de synchronisation manuelle + historique des syncs.
  - Gestion des règles de filtrage (`include`/`exclude` par pays, langue, groupe, nom).
  - Gestion des Catégories et des Chaînes (toggles actif/inactif, renommage, logos personnalisés, `manual_override`, marquage contrôle parental).
  - Action `Healthcheck` (test en ligne/hors ligne des flux).
- Service `EpgSyncService` + Job `SyncEpgJob` (XMLTV).

---

## Phase 3 — API REST v1 complète (`backend/`)
- Endpoints Auth (`register`, `login` avec gestion des 2 appareils max + `replace_device_id`, `logout`, `me`).
- Middleware de vérification appareil actif + statut abonnement.
- Endpoints Catalogue (`categories`, `channels`, `channels/{id}/stream`, `channels/{id}/epg`).
- Endpoints Utilisateur (`favorites`, `history`, `devices`, `plans`, `subscription`, `parental/pin`, `parental/verify`).
- Tests automatisés (Feature Tests Laravel) couvrant l'auth, la limite des 2 appareils, l'essai, la prolongation et l'accès aux chaînes.

---

## Phase 4 — Application Flutter Multiplateforme (`mobile/`)
- Initialisation du projet Flutter (Android + Android TV + Windows).
- Couche réseau (`Dio`), stockage sécurisé (`device_id`, token), gestion d'état (`Riverpod`), routage (`GoRouter`).
- Parcours Auth : Inscription téléphone + mot de passe, Connexion, gestion de la limite des 2 appareils.
- Catalogue TV : catégories, recherche, favoris, historique, EPG (programme en cours/suivant), contrôle parental (PIN).
- Intégration du lecteur `media_kit` avec zapping et plein écran.
- Adaptation UX spécifique :
  - **Android Mobile** (tactile, gestes).
  - **Android TV** (mode Leanback, focus D-Pad, télécommande).
  - **Windows** (layout desktop, raccourcis clavier).
- Écrans Compte, Appareils connectés et Tarifs FCFA.

---

## Phase 5 — Paiement Mobile Money & Production (V2)
- Implémentation de `PaymentGatewayInterface` pour l'agrégateur Mobile Money retenu (CinetPay, FedaPay, Kkiapay, Wave, etc.) en FCFA.
- Parcours de paiement in-app / webview + webhooks sécurisés d'activation automatique d'abonnement.
- Optimisations production : Redis pour cache & queues, monitoring des flux M3U, packaging des builds (APK Android/Android TV + installeur Windows MSIX/EXE).
