# 09 — Mise sur GitHub & Déploiement sur Alwaysdata

Ce guide détaille étape par étape la mise en ligne du backend Laravel + Filament sur **Alwaysdata** (PHP 8.3/8.4/8.5 + MySQL + HTTPS gratuit) via **GitHub**.

---

## Étape 1 — Préparer & Pousser le projet sur GitHub (en local)

1. Sur **github.com**, créez un nouveau dépôt **privé** nommé `visio` (sans cocher README ni `.gitignore`).
2. Dans PowerShell (`c:\Projets\visio`) :
   ```powershell
   cd c:\Projets\visio
   git init
   git branch -M main
   git add .
   git commit -m "Initial commit: Visio Laravel Admin/API + Flutter Multiplatform"
   git remote add origin https://github.com/<VOTRE_COMPTE>/visio.git
   git push -u origin main
   ```

---

## Étape 2 — Préparer Alwaysdata (Interface Admin Alwaysdata)

### 2.1 Base de données MySQL
1. Dans Alwaysdata → **Bases de données → MySQL → Ajouter une base de données** :
   - Nom : `<compte>_visio`
   - Notez le **serveur MySQL** : `mysql-<compte>.alwaysdata.net`
   - Notez l'**utilisateur** et le **mot de passe** (dans *Utilisateurs MySQL*).

### 2.2 Version PHP
1. Dans Alwaysdata → **Environnement → PHP** :
   - Choisissez **PHP 8.4** (ou **8.3 / 8.5**).

### 2.3 Accès SSH
1. Dans Alwaysdata → **Accès distant → SSH** :
   - Activez l'accès SSH et notez votre identifiant (`<compte>@ssh-<compte>.alwaysdata.net`).

---

## Étape 3 — Cloner et configurer Laravel sur Alwaysdata (en SSH)

Connectez-vous en SSH depuis PowerShell :
```powershell
ssh <compte>@ssh-<compte>.alwaysdata.net
```

Puis sur le serveur Alwaysdata :
```bash
cd ~/www
git clone https://github.com/<VOTRE_COMPTE>/visio.git
cd ~/www/visio/backend

# Installer les dépendances production
composer install --no-dev --optimize-autoloader

# Créer le fichier .env de production
cp .env.example .env
nano .env
```

Dans `.env`, configurez :
```env
APP_NAME=Visio
APP_ENV=production
APP_DEBUG=false
APP_URL=https://<votre-domaine-ou-compte>.alwaysdata.net
APP_LOCALE=fr

DB_CONNECTION=mysql
DB_HOST=mysql-<compte>.alwaysdata.net
DB_PORT=3306
DB_DATABASE=<compte>_visio
DB_USERNAME=<votre_user_mysql>
DB_PASSWORD=<votre_mdp_mysql>

QUEUE_CONNECTION=database
CACHE_STORE=database
SESSION_DRIVER=database

VISIO_ADMIN_EMAIL=admin@votre-domaine.com
VISIO_ADMIN_PHONE=+2250000000000
VISIO_ADMIN_PASSWORD=ChoisissezUnMotDePasseTresFort!
```

Ensuite initialisez Laravel & la base :
```bash
php artisan key:generate
php artisan migrate --force
php artisan db:seed --force
php artisan storage:link
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan filament:optimize
```

---

## Étape 4 — Configurer le Site Web & HTTPS sur Alwaysdata

1. Dans Alwaysdata → **Web → Sites → Modifier le site par défaut** (ou *Ajouter un site*) :
   - **Type** : `PHP`
   - **Répertoire racine** : `/www/visio/backend/public`
   - **Adresses** : `<compte>.alwaysdata.net` (ou votre domaine personnalisé)
   - Cochez **Forcer le HTTPS** (Alwaysdata fournit un certificat Let's Encrypt automatiquement).
2. Ouvrez `https://<compte>.alwaysdata.net/admin` et connectez-vous avec `VISIO_ADMIN_EMAIL` / `VISIO_ADMIN_PASSWORD`.

---

## Étape 5 — Tâche planifiée (Cron) sur Alwaysdata

Dans Alwaysdata → **Avancé → Tâches planifiées → Ajouter une tâche planifiée** :
- **Type** : `Commande`
- **Commande** : `php /home/<compte>/www/visio/backend/artisan schedule:run`
- **Fréquence** : Toutes les minutes (`* * * * *`) ou toutes les heures (`0 * * * *`).

Cela exécutera automatiquement :
- `visio:sync-subscriptions` (essai / prolongation / expiration toutes les heures)
- `visio:sync-m3u` (synchronisation M3U 2x/jour)
- `visio:sync-epg` (EPG 1x/jour)

---

## Étape 6 — Connecter l'app Flutter à Alwaysdata

Une fois le backend en ligne :
- **Test rapide** : dans l'app Flutter → *Configurer serveur API* → `https://<compte>.alwaysdata.net/api/v1`
- **Build APK Android + Android TV de production** :
  ```powershell
  cd c:\Projets\visio\mobile
  flutter build apk --release --dart-define=API_BASE_URL=https://<compte>.alwaysdata.net/api/v1
  ```

---

## Mises à jour futures sur Alwaysdata
```bash
cd ~/www/visio
git pull origin main
cd backend
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan filament:optimize
```
