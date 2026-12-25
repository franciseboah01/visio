# 08 — Déploiement & Tests en environnement réel

Ce guide récapitule toutes les étapes pour tester **Visio** sur de vrais appareils (téléphone Android, box Android TV, PC Windows) et le déployer en production avec MySQL.

---

## 1. Configuration Backend en Production (`visio/backend/`)

### 1.1 Base de données MySQL (`.env`)
```env
APP_NAME=Visio
APP_ENV=production
APP_DEBUG=false
APP_URL=https://votre-domaine.com
APP_LOCALE=fr

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=visio
DB_USERNAME=visio_user
DB_PASSWORD=MOT_DE_PASSE_FORT

QUEUE_CONNECTION=database
CACHE_STORE=database
SESSION_DRIVER=database
```

### 1.2 Initialisation serveur
```bash
composer install --no-dev --optimize-autoloader
php artisan key:generate
php artisan migrate --force
php artisan db:seed --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan filament:optimize
```

### 1.3 Changer immédiatement le mot de passe Admin par défaut
Connectez-vous sur `https://votre-domaine.com/admin` avec `admin@visio.local` / `password`, puis modifiez le mot de passe dans **Utilisateurs → Admin Visio**.

### 1.4 Tâches planifiées (Cron) & Queue Worker
Ajoutez cette entrée cron sur le serveur Linux (exécute automatiquement `visio:sync-subscriptions` toutes les heures, `visio:sync-m3u` 2x/jour, `visio:sync-epg` 1x/jour) :
```cron
* * * * * cd /var/www/visio/backend && php artisan schedule:run >> /dev/null 2>&1
```
Et lancez un worker Supervisor pour les jobs en arrière-plan :
```bash
php artisan queue:work --sleep=3 --tries=3 --timeout=300
```

---

## 2. Configurer le Catalogue TV avant le premier test réel

1. Ouvrez `/admin` → **Catalogue TV → Règles de filtrage**.
2. Ajoutez vos règles `Inclure` (ex. `Pays = CI`, `Pays = FR`, `Pays = SN` ou `Catégorie = Sports`, `News`, `Movies`).
3. Ouvrez **Catalogue TV → Source M3U & EPG** et cliquez sur **Sync M3U**.
4. Dans **Catalogue TV → Chaînes TV**, affinez en 1 clic (activer/désactiver, renommer, tester la santé des flux).

---

## 3. Tester l'application Flutter en environnement réel (`visio/mobile/`)

### 3.1 Sur le même réseau Wi-Fi (Test local avec vrai téléphone / Android TV)
1. Lancez Laravel en écoutant sur toutes les interfaces réseau :
   ```bash
   cd visio/backend
   php artisan serve --host=0.0.0.0 --port=8000
   ```
2. Repérez l'IP locale de votre PC (ex. `192.168.1.25`).
3. Dans l'app Flutter :
   - Soit au build : `--dart-define=API_BASE_URL=http://192.168.1.25:8000/api/v1`
   - Soit directement sur l'écran de connexion via **« Configurer serveur API »**.

### 3.2 Builds de production

- **Android Mobile & Android TV (APK universel)** :
  ```bash
  cd visio/mobile
  flutter build apk --release --dart-define=API_BASE_URL=https://votre-domaine.com/api/v1
  ```
  Fichier généré : `visio/mobile/build/app/outputs/flutter-apk/app-release.apk` (compatible téléphone Android et Android TV grâce à `android.software.leanback` + `LEANBACK_LAUNCHER`).

- **Windows (PC)** :
  ```bash
  cd visio/mobile
  flutter build windows --release --dart-define=API_BASE_URL=https://votre-domaine.com/api/v1
  ```
  Dossier généré : `visio/mobile/build/windows/x64/runner/Release/`.

---

## 4. Checklist Sécurité vérifiée

- [x] **Unicité téléphone** normalisée (`PhoneNormalizer`) : impossible de contourner avec des espaces ou tirets.
- [x] **Limite de 2 appareils simultanés** atomique (`lockForUpdate` SQL + révocation immédiate du token Sanctum lors du remplacement).
- [x] **Validation `X-Device-Id`** + révocation immédiate (`401 DEVICE_REVOKED` / `DEVICE_MISMATCH`).
- [x] **Isolation inter-utilisateurs** : un client ne peut pas révoquer l'appareil d'un autre compte (`404`).
- [x] **Rate limiting** : 10 req/min sur `/auth/login` et `/auth/register`, 6 req/min sur `/parental/verify`.
- [x] **PIN contrôle parental** hashé (`bcrypt`), jamais stocké ni renvoyé en clair.
- [x] **URL M3U GitHub privée** : jamais exposée aux clients Flutter ; `stream_url` protégé par `subscription.valid`.
- [x] **Panel Admin Filament isolé** : réservé exclusivement aux comptes `role = admin` + `is_active = true` (`403` pour tous les clients).
- [x] **Prêt pour Mobile Money V2** : contrat `App\Contracts\PaymentGatewayInterface` déjà en place.
