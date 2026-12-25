# 01 — Cahier des charges & Règles métier

## 1. Présentation du projet

**Visio** est une application de télévision en direct (IPTV/OTT) installable sur **téléphone (Android)**, **téléviseur (Android TV)** et **ordinateur (Windows)**.

Les chaînes proviennent d'une **source unique M3U hébergée sur GitHub**, importée, filtrée et organisée depuis une **interface d'administration Laravel (Filament)** afin de ne présenter aux utilisateurs finaux qu'un catalogue propre, maîtrisé et fonctionnel.

---

## 2. Acteurs du système

| Acteur | Description | Interface |
|--------|-------------|-----------|
| **Administrateur** | Gère la source M3U, les filtres de chaînes, les catégories, l'EPG, les tarifs, les paramètres d'essai/prolongation et les comptes clients. | Back-office Filament (Web) |
| **Client (Utilisateur)** | S'inscrit avec son numéro de téléphone, profite de l'essai ou d'un abonnement actif et regarde les chaînes sur ses appareils. | Application Flutter (Android, Android TV, Windows) |

---

## 3. Inscription, Compte & Multi-appareils

### 3.1 Authentification
- **Inscription** : `numéro de téléphone` + `mot de passe` (+ nom optionnel).
- **Pas de vérification OTP/SMS** dans cette version.
- **Unicité** : un numéro de téléphone (normalisé au format international E.164, ex. `+2250700000000`) correspond à **un seul compte**.
- **Connexion** : numéro de téléphone + mot de passe.

### 3.2 Limite de 2 appareils simultanés
- Un compte client peut être connecté sur **au maximum 2 appareils en simultané**.
- Chaque appareil est identifié par un `device_id` unique + son nom/type (`android_mobile`, `android_tv`, `windows`).
- Si un utilisateur tente de se connecter sur un **3e appareil** alors que 2 sessions sont déjà actives :
  - L'API renvoie une erreur dédiée (`409 DEVICE_LIMIT_REACHED`) avec la liste des 2 appareils actuellement connectés.
  - L'utilisateur peut choisir de **déconnecter un appareil existant** directement depuis l'écran de connexion (ou depuis ses paramètres) pour libérer un emplacement.
- L'administrateur peut également révoquer les appareils d'un client depuis Filament.

---

## 4. Formule unique, Tarifs & Cycle de vie d'abonnement

### 4.1 Formule unique & Périodicités
Il n'existe qu'une **seule offre** donnant accès à l'ensemble du catalogue actif, déclinée en **4 durées** :
1. **Mensuel** (30 jours)
2. **Trimestriel** (90 jours)
3. **Semestriel** (180 jours)
4. **Annuel** (365 jours)

- **Devise** : **FCFA** (`XOF`).
- **Tarifs** : entièrement configurables et modifiables depuis l'interface Admin Filament. Une modification de tarif n'impacte pas les abonnements déjà en cours.

### 4.2 Période d'essai & Période de prolongation (grâce)
Ces deux paramètres sont définis globalement dans l'interface Admin (Paramètres système) :
- **Période d'essai (`trial_days`)** : nombre de jours gratuits accordés automatiquement à chaque nouveau compte lors de l'inscription (ex. `3` ou `7` jours ; `0` pour désactiver).
- **Période de prolongation / grâce (`grace_days`)** : nombre de jours supplémentaires accordés après la date d'expiration d'un abonnement payant avant coupure totale de l'accès (ex. `2` ou `3` jours ; `0` pour désactiver). Pendant cette période, l'utilisateur accède encore aux chaînes mais voit une bannière l'invitant à renouveler.

### 4.3 États d'un abonnement

```text
[Inscription]
      │
      ▼
  TRIAL (Essai gratuit : trial_days)
      │
      ├──► (Paiement / Activation admin) ──► ACTIVE (Mensuel / Trimestriel / Semestriel / Annuel)
      │                                           │
      │                                           ▼ (date fin dépassée)
      │                                     GRACE_PERIOD (Prolongation : grace_days)
      │                                           │
      ▼ (fin essai sans paiement)                 ▼ (fin prolongation sans renouvellement)
   EXPIRED ◄────────────────────────────────── EXPIRED (Accès chaînes bloqué)
```

- Un abonnement peut aussi être **SUSPENDED** manuellement par un administrateur.

### 4.4 Paiement
- **Phase initiale (V1)** :
  - Activation et renouvellement manuels par l'administrateur depuis Filament (avec traçabilité du montant en FCFA, de la durée, et d'une note/référence de paiement).
  - Affichage des tarifs et instructions de paiement dans l'application Flutter.
- **Phase ultérieure (V2)** :
  - Intégration du **Paiement Mobile Money** (ex. CinetPay, FedaPay, Kkiapay, Wave/Orange/MTN/Moov) en FCFA via une architecture de passerelle (`PaymentGatewayInterface`) déjà prévue dès la V1.

---

## 5. Fonctionnalités côté Client (Flutter)

1. **Catalogue & Lecture TV en direct**
   - Parcours des chaînes par catégories (Sport, Info, Cinéma, Musique, Jeunesse, etc.).
   - Lecteur vidéo fluide (HLS/MPEG-TS/MP4) avec zapping chaîne suivante/précédente, mode plein écran, gestion des erreurs de flux.
2. **Recherche**
   - Recherche instantanée par nom de chaîne ou catégorie.
3. **Favoris**
   - Ajout/retrait de chaînes favorites synchronisées avec le compte (retrouvées sur téléphone, TV et PC).
4. **Historique récent**
   - Accès rapide aux dernières chaînes regardées, synchronisé sur le compte.
5. **Guide TV (EPG)**
   - Affichage du programme en cours et du programme suivant sur chaque chaîne (si la source EPG/XMLTV est configurée dans l'admin).
6. **Contrôle parental**
   - Code PIN à 4 chiffres défini par l'utilisateur.
   - Verrouillage des catégories et chaînes marquées comme sensibles/adultes par l'admin (ou sélectionnées par l'utilisateur).
7. **Mon compte & Abonnement**
   - Consultation du statut (Essai, Actif, Prolongation, Expiré), de la date d'expiration, des tarifs en FCFA et des 2 appareils connectés.

---

## 6. Fonctionnalités côté Admin (Laravel Filament)

1. **Tableau de bord** : nombre total d'utilisateurs, essais en cours, abonnés actifs, en prolongation, expirés, nombre de chaînes actives/inactives, dernière synchronisation M3U.
2. **Gestion M3U & Filtrage** : URL M3U GitHub, synchronisation manuelle/automatique, règles de filtrage (pays, langue, catégories, mots-clés), activation/désactivation chaîne par chaîne, renommage, changement de catégorie, logos, test de disponibilité des flux.
3. **Gestion EPG** : URL XMLTV optionnelle, synchronisation planifiée, association aux chaînes via `tvg-id`.
4. **Gestion des Tarifs & Paramètres** : prix FCFA des 4 durées, durée d'essai (`trial_days`), durée de prolongation (`grace_days`), limite d'appareils (défaut : `2`).
5. **Gestion des Utilisateurs & Abonnements** : liste des comptes, activation/prolongation/suspension manuelle, historique des paiements, gestion des appareils connectés.
