# Visio — Documentation de référence

Bienvenue dans la documentation du projet **Visio**, une application TV multiplateforme (Android, Android TV, Windows) pilotée par un back-office d'administration Laravel + Filament.

---

## Structure du dépôt

```text
visio/
├── docs/       # Documentation de référence (cahier des charges, architecture, BDD, API, roadmap)
├── backend/    # Application Laravel (API REST Sanctum + Admin Filament + Blade + MySQL)
└── mobile/     # Application client Flutter / Dart (Android, Android TV, Windows)
```

> **Note** : Le dossier `mobile/` héberge l'application Flutter unique qui cible à la fois **Android (téléphone/tablette)**, **Android TV (D-Pad)** et **Windows (PC)** grâce au responsive et aux adaptations d'interface.

---

## Sommaire de la documentation

| # | Document | Contenu |
|---|----------|---------|
| 01 | [01-cahier-des-charges.md](./01-cahier-des-charges.md) | Vision produit, règles métier, abonnements FCFA, essai/prolongation, fonctionnalités |
| 02 | [02-architecture-technique.md](./02-architecture-technique.md) | Stack technique, architecture globale, sécurité, limite de 2 appareils simultanés |
| 03 | [03-modele-de-donnees.md](./03-modele-de-donnees.md) | Schéma de base de données MySQL, tables, relations et index |
| 04 | [04-filtrage-m3u-et-admin.md](./04-filtrage-m3u-et-admin.md) | Pipeline M3U GitHub, moteur de filtrage, EPG et interface Filament |
| 05 | [05-api-spec.md](./05-api-spec.md) | Spécification des endpoints REST consommés par Flutter |
| 06 | [06-flutter-multiplateforme.md](./06-flutter-multiplateforme.md) | Architecture Flutter, lecteur vidéo, navigation Mobile / Android TV / Windows |
| 07 | [07-roadmap.md](./07-roadmap.md) | Plan de développement par phases (MVP → V1 → Paiement Mobile Money) |
| 08 | [08-deploiement-et-tests-reels.md](./08-deploiement-et-tests-reels.md) | Guide de déploiement MySQL/Production, builds Android/TV/Windows et checklist sécurité |
| Audit | [audit/AUDIT-COMPLET.md](./audit/AUDIT-COMPLET.md) | Rapport d'audit complet (architecture, parcours utilisateur, données en dur, sécurité, tests) |

---

## Stack retenue

- **Backend & Admin** : PHP 8.5, Laravel 13, Filament v5, Blade, MySQL 8+ (SQLite en dev local)
- **Authentification API** : Laravel Sanctum v4 (tokens liés aux appareils, max 2 simultanés)
- **Client Multiplateforme** : Flutter 3.47 / Dart 3.13 (`media_kit`, `flutter_riverpod`, `go_router`, `dio`)
- **Cibles prioritaires** : Android, Android TV (télécommande D-Pad), Windows
- **Devise** : FCFA (`XOF`)
