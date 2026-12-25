# Audit Complet du Projet Visio

- **Date de l'audit** : 25 décembre 2026
- **Périmètre** : Backend Laravel + Admin Filament (`visio/backend/`), Client Flutter Multiplateforme (`visio/mobile/`), Documentation (`visio/docs/`)
- **Verdict global** : **PRÊT POUR TESTS EN ENVIRONNEMENT RÉEL & DÉPLOIEMENT**

---

## 1. Synthèse des indicateurs

| Domaine | Résultat | Détails |
|---------|----------|---------|
| **Backend Laravel (PHP 8.5 / Laravel 13 / Filament v5)** | **CONFORME** | 112 fichiers PHP (`app/`), 17 migrations, 19 endpoints API v1 |
| **Tests Backend (`php artisan test`)** | **18 / 18 PASSÉS** | 161 assertions, 0 échec (inclut simulation réelle sur `iptv-master.zip`) |
| **Client Flutter (Flutter 3.47 / Dart 3.13)** | **CONFORME** | 28 fichiers Dart (`lib/`), Android + Android TV + Windows |
| **Analyse statique Flutter (`flutter analyze`)** | **0 ISSUE** | Aucune erreur, aucun avertissement, aucune info lint |
| **Tests Flutter (`flutter test`)** | **3 / 3 PASSÉS** | Parsing JSON API, tarifs/abonnements FCFA, validation formulaire |
| **Données en dur** | **AUCUNE CRITIQUE** | Tarifs, durées, essais, prolongations, limite appareils, M3U, admin `.env` tous dynamiques |
| **Sécurité & Dépendances (`composer audit`)** | **DURCI** | 0 faille applicative ouverte ; 1 avis transitif documenté et non exploitable dans Visio |

---

## 2. Audit d'architecture & Conformité au cahier des charges

| Exigence produit | État | Implémentation vérifiée |
|------------------|------|-------------------------|
| Inscription téléphone + mot de passe sans OTP | Validé | `POST /api/v1/auth/register` + `PhoneNormalizer` (unicité stricte E.164) |
| Limite de 2 appareils connectés simultanément | Validé | `DeviceSessionService` avec `lockForUpdate()`, `409 DEVICE_LIMIT_REACHED`, remplacement atomique `replace_device_id` |
| Formule unique (Mensuel, Trimestriel, Semestriel, Annuel) en FCFA | Validé | Table `plans` + CRUD Filament `PlanResource` + `/api/v1/plans` |
| Période d'essai & prolongation configurables dans l'Admin | Validé | `ManageSettings` (`trial_days`, `grace_days`, `max_devices_per_user`) + `SubscriptionService` + cron horaire `visio:sync-subscriptions` |
| Paiement Mobile Money prévu pour V2 | Validé | Contrat `PaymentGatewayInterface` + `ManualPaymentGateway` + table `payments` prête pour webhooks |
| Lien M3U unique GitHub (`iptv-org/iptv`) + filtrage côté Admin | Validé | `M3uParserService`, `M3uFilterEngine`, `M3uSyncService`, `manual_override`, `ChannelHealthService`, `EpgSyncService` |
| App Flutter installable Android, Android TV (D-Pad), Windows | Validé | `AndroidManifest.xml` Leanback, `PlatformDetector`, `FocusableCard`, `NavigationRail` / `NavigationBar`, `media_kit` + headers HTTP |
| Recherche, Favoris, Historique, EPG, Contrôle parental | Validé | Endpoints REST dédiés + vues Flutter complètes + dialogue PIN 4 chiffres |

---

## 3. Audit du parcours utilisateur (UX & Flux de bout en bout)

### Points détectés et corrigés durant l'audit
1. **Déconnexion temps réel sur appareil révoqué (`401`)** : câblage de `ApiClient.onUnauthorized` → `AuthNotifier.forceUnauthenticated()` + affichage du motif sur `LoginScreen`.
2. **Expiration d'abonnement en cours de session (`403 SUBSCRIPTION_REQUIRED`)** : câblage de `ApiClient.onSubscriptionRequired` → `AuthNotifier.refreshMe()` → redirection immédiate vers `/subscription`.
3. **Isolation du cache Riverpod entre comptes** : `categoriesProvider`, `channelsProvider`, `favoritesProvider` et `historyProvider` sont désormais scopés à `user?.id` (aucune fuite de favoris/historique lors d'un changement de compte sur une TV/PC partagé).
4. **Lecteur vidéo (`PlayerScreen`)** : suppression d'une fuite mémoire `FocusNode` dans `build()`, bouton Play/Pause réactif (`StreamBuilder` sur `_player.stream.playing`) et bouton Favori directement dans l'overlay.

### Parcours validés
- **Nouveau client** : Inscription → Essai auto (`trial_days`) → Catalogue → Lecture flux + enregistrement historique → Favoris → EPG.
- **Multi-appareils** : Connexion sur Mobile + Android TV → 3e connexion Windows renvoie `409` → choix de l'appareil à remplacer → révocation immédiate de l'appareil remplacé.
- **Cycle de vie abonnement** : `trial` → `active` (activation admin ou paiement) → `grace_period` (bannière orange, lecture maintenue) → `expired` (accès chaînes bloqué `403`, écran Tarifs FCFA affiché).

---

## 4. Audit des données en dur

### Corrections appliquées
- **`DatabaseSeeder.php`** : identifiants Admin par défaut et URL M3U/EPG désormais lus via `.env` (`VISIO_ADMIN_EMAIL`, `VISIO_ADMIN_PHONE`, `VISIO_ADMIN_PASSWORD`, `VISIO_M3U_URL`, `VISIO_EPG_URL`).
- **`UsersTable.php`** : suffixe `/ 2` remplacé par `AppSetting::maxDevicesPerUser()`.
- **Flutter (`DeviceLimitDialog`, `SettingsScreen`, `AuthNotifier`)** : limite d'appareils lue dynamiquement depuis `/me` et `409` ; `app_version` configurable au build via `--dart-define=APP_VERSION=...`.

### Valeurs par défaut légitimes conservées
- URL API dev local dans `ApiConfig` (`10.0.2.2:8000` Android / `127.0.0.1:8000` Windows), surchargeable par `--dart-define=API_BASE_URL=...` et par le menu *Configurer serveur API* dans l'app.
- Placeholders de formulaires UI (`+2250700000000`, exemple URL M3U).

---

## 5. Audit de sécurité

### Vulnérabilités identifiées et corrigées
| Sévérité | Constat | Correction appliquée | Test de régression |
|----------|---------|----------------------|--------------------|
| **Élevée** | **SSRF potentiel via M3U / Healthcheck** : un fichier M3U compromis contenant `file://`, `gopher://`, `127.0.0.1` ou `169.254.169.254` pouvait être importé ou appelé par le serveur. | `M3uParserService` n'accepte que `http`/`https` ; `ChannelHealthService::isSafePublicHttpUrl()` bloque toute IP privée, loopback ou réservée. | `SecurityHardeningTest::test_m3u_parser_rejects_non_http_schemes_and_healthcheck_blocks_ssrf` |
| **Moyenne** | **Contournement de catégorie masquée** : `GET /channels/{id}/stream` et `/epg` ne vérifiaient pas `category.is_visible = true`. | Ajout du filtre `category.is_visible = true` sur `stream()` et `epg()` + plafond 100 caractères sur `search`. | `SecurityHardeningTest::test_hidden_category_channel_cannot_be_streamed_or_queried_via_epg` |
| **Faible** | **En-têtes HTTP de sécurité absents**. | Middleware global `SecurityHeaders` (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`). | `SecurityHardeningTest::test_register_cannot_escalate_role_and_security_headers_are_present` |

### Contrôles de sécurité validés
- **Auth & RBAC** : `role` forcé à `client` à l'inscription ; accès `/admin` strictement limité à `role = admin && is_active = true`.
- **Anti-IDOR** : toutes les actions utilisateur (`devices`, `favorites`, `history`, `subscription`, `replace_device_id`) sont scopées à `$request->user()->id`.
- **Anti-Bruteforce** : rate limiting actif sur `/auth/login` & `/auth/register` (10/min) et `/parental/verify` (6/min).
- **Secrets & Données sensibles** : mots de passe et PIN parental hashés (`bcrypt`) et masqués (`$hidden`), URL source M3U GitHub jamais exposée aux clients, token Flutter dans `flutter_secure_storage`.

### Suivi des dépendances (`composer audit`)
- **1 avis ignoré** : `openspout/openspout` (`PKSA-fzw3-cjhk-3239` / `GHSA-84qc-g7hh-cwgg` — DoS mémoire lors de la lecture de fichiers ODS/XLSX malveillants).
- **Impact réel sur Visio** : **Nul** (dépendance transitive de `filament/actions` ; Visio n'expose aucun import ODS/XLSX).
- **Action recommandée** : retirer l'exception dans `backend/composer.json` dès qu'une version corrigée d'`openspout/openspout` sera publiée.

---

## 6. Recommandations avant mise en production

1. **Base de données** : basculer `.env` sur MySQL 8+ (`DB_CONNECTION=mysql`) et lancer `php artisan migrate --force && php artisan db:seed --force` avec `VISIO_ADMIN_PASSWORD` fort défini dans `.env`.
2. **HTTPS & Configuration Laravel** : `APP_ENV=production`, `APP_DEBUG=false`, certificat TLS/HTTPS obligatoire pour l'API et `/admin`.
3. **Cron & Queue** : activer le cron `schedule:run` et un worker Supervisor `php artisan queue:work` (voir `08-deploiement-et-tests-reels.md`).
4. **Tests terrain** : vérifier la lecture réelle de quelques flux filtrés `CI` / `FR` sur 1 téléphone Android, 1 box Android TV (navigation télécommande D-Pad) et 1 PC Windows.
5. **Phase V2 (ultérieure)** : implémenter la passerelle Mobile Money choisie (CinetPay, FedaPay, Kkiapay ou Wave) en implémentant `App\Contracts\PaymentGatewayInterface`.
