# 05 — Spécification de l'API REST (v1)

- **Base URL** : `https://<domaine>/api/v1`
- **Format** : JSON (`Accept: application/json`, `Content-Type: application/json`)
- **Authentification** : Bearer Token Laravel Sanctum (`Authorization: Bearer <token>`)
- **En-tête appareil** : `X-Device-Id: <uuid_local_appareil>` envoyé sur toutes les requêtes authentifiées.

---

## 1. Authentification & Appareils

### `POST /auth/register`
Inscription d'un nouveau client (démarre automatiquement la période d'essai si `trial_days > 0`).
- **Body** :
  ```json
  {
    "name": "Kouassi Jean",
    "phone": "+2250700000000",
    "password": "********",
    "password_confirmation": "********",
    "device_id": "550e8400-e29b-41d4-a716-446655440000",
    "device_name": "Samsung Galaxy A54",
    "platform": "android_mobile",
    "app_version": "1.0.0"
  }
  ```
- **Réponse `201`** : `{ token, user, subscription, device }`
- **Erreurs** : `422` si numéro déjà utilisé ou format invalide.

### `POST /auth/login`
Connexion avec contrôle de la limite de **2 appareils simultanés**.
- **Body** : `{ phone, password, device_id, device_name, platform, app_version }`
- **Réponse `200`** : `{ token, user, subscription, device }`
- **Réponse `409 Conflict` (`DEVICE_LIMIT_REACHED`)** :
  ```json
  {
    "code": "DEVICE_LIMIT_REACHED",
    "message": "Limite de 2 appareils connectés atteinte.",
    "max_devices": 2,
    "active_devices": [
      { "id": 12, "device_name": "Xiaomi TV Box", "platform": "android_tv", "last_seen_at": "..." },
      { "id": 15, "device_name": "PC Bureau", "platform": "windows", "last_seen_at": "..." }
    ]
  }
  ```
  > Pour débloquer directement depuis l'écran de connexion, le client peut renvoyer `POST /auth/login` avec un champ optionnel `replace_device_id: 12` qui révoque l'appareil choisi et connecte le nouvel appareil en une seule action atomique.

### `POST /auth/logout` *(Auth)*
Révoque le token et l'appareil courant (`revoked_at = now()`).

### `GET /me` *(Auth)*
Retourne le profil utilisateur, l'état détaillé de l'abonnement (`status`, `ends_at`, `grace_ends_at`, `days_remaining`, `can_watch`), le statut du contrôle parental (`parental_enabled`, `has_pin`) et la version du catalogue (`catalog_version`).

### `GET /devices` *(Auth)*
Liste les appareils actuellement connectés sur le compte (max 2).

### `DELETE /devices/{id}` *(Auth)*
Déconnecte un appareil distant et révoque son token Sanctum.

---

## 2. Abonnements & Tarifs

### `GET /plans` *(Public ou Auth)*
Retourne la liste des 4 périodicités actives avec leurs tarifs en FCFA et les paramètres publics (`currency: "XOF"`, `trial_days`, `grace_days`, `payment_instructions`).

### `GET /subscription` *(Auth)*
Retourne l'abonnement courant et l'historique des paiements du client.

### *(Prévu V2)* `POST /payments/initiate` & `POST /payments/webhook/{provider}`
Initiation de paiement Mobile Money en FCFA et réception asynchrone des webhooks de confirmation.

---

## 3. Catalogue TV & Lecture *(Auth + Abonnement valide)*

> Si l'abonnement est `expired` ou `suspended`, ces endpoints retournent `403 Forbidden` avec `code: "SUBSCRIPTION_REQUIRED"` afin que Flutter affiche directement l'écran d'abonnement/renouvellement.

### `GET /categories`
Liste des catégories visibles triées par `sort_order` (avec compteur de chaînes actives et indicateur `is_adult`).

### `GET /channels`
Liste des chaînes actives, filtrable et paginable.
- **Query params** :
  - `category_id` (int, optionnel)
  - `search` (string, optionnel)
  - `favorites_only` (bool, optionnel)
  - `include_adult` (bool, défaut `false`)
- **Champs retournés** :
  `id`, `display_name`, `logo`, `category_id`, `country`, `language`, `quality`, `is_geo_blocked`, `is_not_247`, `is_adult`, `is_favorite`, `health_status`, `current_program` (EPG en cours si dispo), `next_program` (EPG suivant si dispo).

### `GET /channels/{id}/stream`
Vérifie en temps réel l'abonnement et l'appareil, enregistre/met à jour `watch_histories`, puis retourne l'URL du flux vidéo et les en-têtes HTTP éventuels requis par le flux (`#EXTVLCOPT`) pour `media_kit` :
```json
{
  "channel_id": 42,
  "stream_url": "https://example.com/live/playlist.m3u8",
  "headers": {
    "User-Agent": "Mozilla/5.0 ...",
    "Referer": "https://example.com/"
  }
}
```
*(Si aucun en-tête spécifique n'est requis, `headers` vaut `{}`.)*

---

## 4. Favoris, Historique & EPG *(Auth)*

### `GET /favorites`
Liste des chaînes favorites de l'utilisateur.

### `POST /favorites/{channel_id}` / `DELETE /favorites/{channel_id}`
Ajoute ou retire une chaîne des favoris.

### `GET /history`
Retourne les 20 dernières chaînes regardées (triées par `watched_at DESC`).

### `DELETE /history`
Efface l'historique de visionnage de l'utilisateur.

### `GET /channels/{id}/epg`
Retourne la grille EPG de la chaîne pour les prochaines 24h (`title`, `description`, `starts_at`, `ends_at`).

---

## 5. Contrôle parental *(Auth)*

### `POST /parental/pin`
Définit ou modifie le code PIN à 4 chiffres (`pin`, `current_pin` si déjà défini, `enabled: true/false`).

### `POST /parental/verify`
Vérifie le code PIN (`pin`) pour déverrouiller temporairement les contenus protégés dans la session de l'app Flutter (avec limitation anti-bruteforce).
