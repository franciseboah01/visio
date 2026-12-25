# 06 — Application Flutter Multiplateforme (`mobile/`)

Une seule base de code **Flutter / Dart** cible les 3 environnements prioritaires :
1. **Android (Mobile & Tablette)** — navigation tactile
2. **Android TV / Google TV** — navigation télécommande (D-Pad)
3. **Windows (PC)** — navigation souris + raccourcis clavier

---

## 1. Architecture interne Flutter (Feature-First)

```text
mobile/lib/
├── main.dart
├── app/
│   ├── router.dart            # GoRouter (gardes Auth & Abonnement)
│   ├── theme.dart             # Thème sombre TV-first (confort visuel salon & mobile)
│   └── platform_detector.dart # Détection Android Mobile / Android TV / Windows
├── core/
│   ├── network/               # Dio + intercepteur Bearer Token, X-Device-Id, 401/403
│   ├── storage/               # flutter_secure_storage (token, device_id) + cache local
│   └── widgets/               # FocusableCard (TV/Desktop), Loading, ErrorBanner
└── features/
    ├── auth/                  # Login, Register, Modale limite 2 appareils
    ├── subscription/          # Statut essai/actif/prolongation/expiré, grille tarifs FCFA
    ├── channels/              # Catalogue, catégories, recherche, favoris, historique
    ├── player/                # Lecteur vidéo multiplateforme, zapping, overlay EPG
    ├── epg/                   # Guide TV (programme en cours / suivant / 24h)
    ├── parental/              # Configuration & saisie code PIN 4 chiffres
    └── settings/              # Mon compte, gestion des 2 appareils, déconnexion
```

---

## 2. Choix des packages clés (recommandés)

| Besoin | Package Flutter | Pourquoi |
|--------|-----------------|----------|
| **Lecteur vidéo** | `media_kit` (`media_kit_video`, `media_kit_libs_video`) | Basé sur libmpv : supporte nativement **Android, Android TV et Windows**, lit parfaitement les flux IPTV (HLS `.m3u8`, MPEG-TS, RTMP, codecs variés) contrairement à `video_player` qui est limité sur Windows et certains flux TS. |
| **Gestion d'état** | `flutter_riverpod` | Propre, testable, idéal pour gérer session, catalogue, favoris et état du lecteur. |
| **Navigation** | `go_router` | Redirections propres selon état auth / abonnement, gestion du bouton Retour Android TV. |
| **Réseau HTTP** | `dio` | Intercepteurs pour Bearer token, `X-Device-Id`, gestion fine des erreurs `403` / `409`. |
| **Stockage sécurisé** | `flutter_secure_storage` | Conservation sécurisée du token Sanctum et de l'UUID `device_id`. |
| **Détection Android TV** | `device_info_plus` | Détecte `android.software.leanback` / absence d'écran tactile pour activer le mode TV. |
| **Images / Logos** | `cached_network_image` | Mise en cache fluide des logos de chaînes avec fallback élégant. |

---

## 3. Adaptation UX par plateforme

### 3.1 Android Mobile (Tactile)
- Barre de navigation inférieure : **Accueil / Chaînes**, **Favoris**, **Historique**, **Compte**.
- Barre de recherche en haut + filtres horizontaux par catégorie.
- Lecteur en mode portrait (avec liste des chaînes en dessous) et bascule automatique ou bouton en **plein écran paysage**.
- Gestes tactiles sur le lecteur : luminosité (gauche), volume (droite), swipe pour zapper.

### 3.2 Android TV (Télécommande D-Pad)
- **Détection automatique** au démarrage (`isTvMode`).
- **Interface 10-foot UI** : textes plus grands, cartes avec **bordure lumineuse + léger zoom au focus** (`FocusNode` / `FocusableActionDetector`).
- **Navigation latérale (Rail / Sidebar)** à gauche (Catégories, Recherche, Favoris, Historique, Compte) + grille de chaînes à droite.
- **Mapping télécommande** :
  - Flèches directionnelles (`ArrowUp/Down/Left/Right`) : déplacement du focus.
  - `Select / Enter` : lancer la chaîne / valider.
  - `Channel Up / Down` (ou Flèche Haut/Bas en plein écran) : zapper sur la chaîne suivante/précédente.
  - `Back` : afficher/masquer l'overlay, puis quitter le lecteur (avec confirmation avant de quitter l'app).
- Configuration `AndroidManifest.xml` : `android.software.leanback` (`required="false"` pour un seul APK compatible mobile + TV) et bannière TV.

### 3.3 Windows (PC)
- Mise en page Desktop : barre latérale fixe à gauche + grille adaptative + aperçu/lecteur redimensionnable.
- **Raccourcis clavier** :
  - `F` ou double-clic : Plein écran
  - `Espace` : Pause / Lecture
  - `M` : Muet
  - `Haut / Bas` : Volume ou Zapping
  - `Ctrl + K` : Recherche rapide

---

## 4. Gestion de la période de prolongation & expiration dans l'UI
- **Essai (`trial`)** : badge discret *"Essai gratuit — X jours restants"*.
- **Prolongation (`grace_period`)** : bandeau orange d'avertissement *"Votre abonnement a expiré. Prolongation active jusqu'au DD/MM. Pensez à renouveler."* (lecture toujours autorisée).
- **Expiré (`expired`)** : écran dédié affichant les 4 tarifs en FCFA, les instructions de paiement (et futur bouton Mobile Money en V2) + bouton *"J'ai payé / Actualiser mon statut"*.
