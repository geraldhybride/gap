# Suivi d'ouverture des e-mails Gmail dans GAP

> Plan du 22/12/2026, validé dans ses choix d'architecture par Gérald, **pas encore commencé** (rien n'est codé).
> Remplace la proposition du 21/12/2026 (visible dans l'historique Git de ce fichier).
> Cahier des charges d'origine : `INSTRUCTIONS-suivi-emails.md` (téléchargé par Gérald le 22/12/2026, hors dépôt).

## 1. Objet

Remplacer Mailsuite (ex-Mailtrack) dans le Gmail de Gérald par un outil maison, **pour lui seul** (personne d'autre chez
Hybride Conseil). Seule fonction : savoir si les e-mails envoyés depuis Gmail sur ordinateur (Chrome) ont été ouverts,
avec un classement honnête de chaque ouverture. Pas de campagnes, de publipostage, de signature ni de suivi de documents.

### Version 1

1. Suivre l'ouverture des e-mails envoyés depuis Gmail sur ordinateur (Chrome).
2. Afficher l'état de chaque e-mail envoyé dans Gmail, avec l'historique des ouvertures.
3. Distinguer une ouverture probablement humaine d'un chargement automatique.
4. Ne pas compter les relectures de Gérald.
5. Pouvoir désactiver le suivi d'un e-mail avant l'envoi.

### Hors v1

- Suivi des clics (v2 : le modèle de données doit pouvoir l'accueillir).
- E-mails envoyés depuis l'application Gmail mobile.
- Savoir lequel des destinataires a ouvert quand il y en a plusieurs.
- Outlook et autres messageries ; statistiques avancées ; notifications par e-mail.

## 2. Décisions prises (journal)

| Date | Décision | Par |
| --- | --- | --- |
| 22/12/2026 | CNIL vérifiée par Gérald : **rien côté destinataire** (ni mention ni consentement). L'outil n'ajoute rien au message (aucune marque, aucune signature). | Gérald |
| 22/12/2026 | **Module de GAP**, pas un outil autonome ni Hybride Manager (usage personnel ; GAP a déjà l'extension Chrome reliée en OAuth, les notifications, les réglages et le déploiement). | Gérald, sur recommandation |
| 22/12/2026 | Pixel servi depuis **`smart.hybride.app`**. | Gérald |
| 22/12/2026 | **Adresses complètes des destinataires conservées**. Fonctions qui en ont besoin : affichage « envoyé à » dans l'historique, rattachement au client GAP par le domaine. Purgées avec l'e-mail suivi. | Gérald |
| 22/12/2026 | Intégration Gmail par **InboxSDK** (`@inboxsdk/core`). | Gérald, sur recommandation |
| 22/12/2026 | Détection des réponses par l'**API Gmail, autorisation `gmail.metadata`** (en-têtes seulement), via une **deuxième application Google, interne au Workspace hybride-conseil.fr** (Gérald a l'accès à la console d'administration). | Gérald, sur recommandation |
| à valider | Plan par étapes ci-dessous et durées de conservation (section 7). | — |

## 3. Ce qu'il faut savoir (vérifié le 22/12/2026)

Marquage : **[officiel]** = vérifié sur une page officielle ; **[tiers]** = source tierce seulement ; **[non trouvé]**.

### Pixel de suivi
- C'est la seule méthode (Mailsuite aussi). La valeur est dans le **filtrage** autour du pixel et l'**honnêteté de
  l'affichage** : jamais une ouverture présentée comme certaine quand elle ne l'est pas.
- Limites que personne ne contourne : images bloquées chez le destinataire (aucune ouverture remontée), e-mail en texte
  brut (pas de pixel possible), Apple Mail (pré-chargement), proxy Gmail (ni adresse IP ni appareil du lecteur).

### InboxSDK
- Licence MIT ou Apache 2.0, paquet npm `@inboxsdk/core`, très maintenu (5 versions entre mi-novembre et le 22/12/2026,
  dernière 2.2.39 le 22/12/2026). [officiel] https://github.com/InboxSDK/InboxSDK, https://registry.npmjs.org/@inboxsdk/core
- Compatible Manifest V3 **sans code chargé à distance**. Injecte un script `pageWorld.js` (~577 Ko) dans la page par
  `chrome.scripting.executeScript({world: 'MAIN'})` : permissions `scripting` + `host_permissions` sur
  `https://mail.google.com/`. [officiel] https://inboxsdk.github.io/inboxsdk-docs/, https://github.com/InboxSDK/hello-world
- **Identifiant d'application (AppId) obligatoire**, gratuit, lié à un compte Google : https://register.inboxsdk.com/ [officiel]
- Rédaction : événement `presending` = le seul qui permet de **modifier** le message avant l'envoi (peut se déclencher
  plusieurs fois) ; `sent` donne `getMessageID()` et `getThreadID()`. [officiel] https://inboxsdk.github.io/inboxsdk-docs/compose/
- Listes : `registerThreadRowViewHandler` → `ThreadRowView.addLabel()`, `getThreadIDAsync()` /
  `getThreadIDIfStableAsync()`. La doc cite « Inbox, Search or Labels » : **vue « Envoyés » à tester**. [officiel] https://inboxsdk.github.io/inboxsdk-docs/lists/
- Conversations : `registerThreadViewHandler`, `registerMessageViewHandler` (événements `load` / `destroy`) : savoir quelle
  conversation Gérald affiche. [officiel] https://inboxsdk.github.io/inboxsdk-docs/conversations/

### API Gmail
- Toute lecture de Gmail passe par une autorisation **restreinte** : `gmail.metadata` (en-têtes, pas le corps),
  `gmail.readonly`, etc. `gmail.send` est « sensible ». [officiel] https://developers.google.com/workspace/gmail/api/auth/scopes
- Le paramètre de recherche `q` est **interdit** avec `gmail.metadata` (il faut `gmail.readonly`). Pour détecter une
  réponse, `threads.get` en format metadata suffit (From, In-Reply-To, References, threadId).
  [officiel] https://developers.google.com/workspace/gmail/api/reference/rest/v1/users.messages/list
- Autorisation restreinte = validation Google + audit de sécurité annuel, **sauf** application interne à
  l'organisation Workspace, ou mode personnel / test. [officiel] https://support.google.com/cloud/answer/13464321, https://support.google.com/cloud/answer/13464323
- Une application externe en mode « Test » avec des autorisations Gmail : jeton valable **7 jours**. L'application
  Google actuelle de GAP est externe (Gmail perso relié au connecteur Claude) : d'où la **deuxième application, interne**.
  [officiel] https://developers.google.com/identity/protocols/oauth2
- L'API ne peut pas intercepter ni modifier un e-mail envoyé depuis la page Gmail (aucune méthode pour cela). [déduction forte]

### Proxy d'images de Gmail
- Gmail sert les images par les serveurs proxy de Google. [officiel] https://support.google.com/a/answer/3299041
- **Non documenté par Google** : mise en cache, signature (`GoogleImageProxy` selon des forums), format des adresses
  (`https://ciN.googleusercontent.com/proxy/…#<adresse d'origine>` selon https://words.filippo.io/how-the-new-gmail-image-proxy-works-and-what-this-means-for-you/),
  chargement dès la réception ou non. Sources tierces contradictoires sur le cache. [tiers / non trouvé]
- Conséquence : une lecture sur Gmail passe **toujours** par le proxy Google → le proxy Google est une **ouverture
  probable** par défaut, pas un chargement automatique. **À mesurer sur nos journaux (étape 2).**

### Apple Mail Privacy Protection
- Apple télécharge le contenu distant **en arrière-plan, à la réception**, que l'e-mail soit lu ou non, via deux relais
  qui masquent l'adresse IP. [officiel] https://www.apple.com/legal/privacy/data/en/mail-privacy-protection/,
  https://support.apple.com/guide/mail/mlhlae4a4fe6/
- Apple ne publie **ni plages d'adresses IP ni signature** reconnaissable. [non trouvé] Détection par le délai après
  l'envoi et des listes tierces, à mesurer.

### Microsoft Defender (Safe Links) et passerelles de sécurité
- Safe Links réécrit et analyse les **liens**. [officiel] https://learn.microsoft.com/en-us/defender-office-365/safe-links-about
- Rien d'officiel sur le chargement des **images** ; des tiers attribuent des ouvertures automatiques aux adresses
  Microsoft. [tiers] À traiter par les rafales et le délai.

### Chrome : bloquer le pixel chez Gérald
- `declarativeNetRequest` peut bloquer des images sur `googleusercontent.com` lancées depuis `mail.google.com`
  (permission `declarativeNetRequest`, règles dynamiques). [officiel] https://developer.chrome.com/docs/extensions/reference/api/declarativeNetRequest
- Filtrer sur la partie après `#` **n'est pas documenté** (le fragment ne part normalement pas sur le réseau). [non trouvé]
- Retenu : l'extension **retire le pixel de la page** (l'`src` de l'image garde l'adresse complète) **et** signale au
  serveur « Gérald affiche la conversation X » pour qu'il ignore les requêtes de ce créneau. Les deux se cumulent.
- **Interdit** : remplacer la copie du dossier « Envoyés » par une version sans pixel (technique brevetée de Mailtrack,
  US 10,749,835).

## 4. Points du cahier des charges ajustés

1. « Demander un identifiant au serveur à l'envoi » contredisait « ne jamais retarder un envoi » → l'identifiant est
   **réservé à l'ouverture de la fenêtre de rédaction**. À l'envoi, il n'y a plus qu'à poser le pixel. Sans identifiant
   (serveur injoignable) : l'e-mail part sans pixel et l'extension prévient.
2. Le proxy Google n'est pas un « chargement automatique » (voir section 3).
3. Neutraliser le pixel dans Chrome ne suffit pas (le proxy Google charge l'image, pas le navigateur) → double protection.
4. La détection des réponses demande l'API Gmail (autorisation restreinte) → application interne au Workspace.
5. L'identifiant Gmail du message n'existe qu'après l'envoi → récupéré par InboxSDK (`sent`).

## 5. Architecture

- **Serveur** : dans GAP (Laravel, même base, même déploiement `~/g.hybride.app/deploy.sh`). Pixel servi seulement sur
  l'hôte `smart.hybride.app` ; API de l'extension sur `g.hybride.app` avec la connexion OAuth existante de l'extension.
- **Extension** : l'extension existante « GAP — Chronos » (`extension/` du dépôt, identifiant fixe
  jcpaiojbipgmhdldalbldmojbjibambc) devient « GAP » : chronos + suivi Gmail. Ajouts : InboxSDK, permissions `scripting`,
  hôtes `https://mail.google.com/` et `https://smart.hybride.app/`, une **étape de construction npm** (le code actuel est
  du JavaScript sans compilation). Installation privée (zip téléchargeable dans Réglages › Connexions, comme aujourd'hui).
- **Application Google interne** (projet distinct de l'application actuelle) : `gmail.metadata`, utilisée par le serveur
  pour lire les en-têtes des fils suivis.

### Modèle de données (indicatif)
- `tracked_emails` : utilisateur, identifiant opaque (aléatoire, 128 bits au moins, sans donnée lisible), identifiants
  Gmail du message et du fil, objet, destinataires (adresses complètes), client GAP (facultatif), date de réservation,
  date d'envoi, suivi actif, état calculé, réponse reçue le.
- `tracking_hits` : requêtes brutes : e-mail suivi, date et heure, agent utilisateur, adresse IP (complète puis tronquée),
  type (`open`, `click` en v2), lien cible (v2).
- `tracking_classifications` : requête, classement (`probable`, `automatic`, `self`, `uncertain`), règle et motif,
  version des règles (pour reclasser).
- `sender_views` : utilisateur, fil Gmail, début et fin d'affichage.
- Règles de classement et durées dans les réglages de GAP (modifiables sans redéployer).
- Prévoir plusieurs utilisateurs (colonne utilisateur partout), même si Gérald est seul en v1.

## 6. Plan par étapes

### Étape 0 : préparatifs (surtout Gérald, ~30 min)
- DNS : `smart.hybride.app` vers le serveur de GAP (enregistrement exact fourni au moment de le faire).
- o2switch : sous-domaine `smart.hybride.app` pointant sur le dossier `public` de GAP, certificat HTTPS.
- InboxSDK : AppId sur https://register.inboxsdk.com/ avec le compte Google de Gérald.
- Console Google Cloud : nouveau projet, écran de consentement **interne**, client OAuth « Application Web », autorisation
  `gmail.metadata`, adresse de retour sur g.hybride.app (guidage écran par écran).
- Secrets uniquement dans le `.env` du serveur ; variables documentées dans `.env.example`.
- **Test** : https://smart.hybride.app répond en HTTPS.

### Étape 1 : serveur de suivi (0.13.0)
- Migrations du modèle de données (section 5).
- Adresse du pixel sur `smart.hybride.app` seulement :
  - GIF transparent 1×1, **même réponse** que l'identifiant existe ou non ;
  - en-têtes anti-cache (`Cache-Control: no-store, private`) ;
  - limitation de débit ;
  - ouverte depuis l'étranger (exception au filtre par pays de GAP) ;
  - enregistrement rapide (la requête est notée, le classement se fait juste après).
- Module de classement isolé (`App\Services\MailTracking\Classifier` ou équivalent) : règles ordonnées, chacune donne
  un classement et un motif ; règles et seuils dans les réglages ; commande artisan pour **tout reclasser**.
- Règles de départ (à ajuster à l'étape 2) :
  - requête pendant une consultation de Gérald (`sender_views`, avec une marge) → auto-ouverture ;
  - requête dans les N secondes après l'envoi → chargement automatique probable ;
  - signature ou plage d'adresses d'un relais connu (Apple, passerelles) → chargement automatique ;
  - rafale de requêtes dans un intervalle court → chargement automatique ;
  - proxy Google hors de ces cas → ouverture probable ;
  - signaux contradictoires ou insuffisants → incertain.
- API de l'extension, sur le jeton OAuth de l'extension :
  - réserver un identifiant ;
  - confirmer l'envoi (identifiants Gmail, objet, destinataires) ;
  - annuler une réservation ;
  - lire les états de plusieurs fils d'un coup ;
  - lire l'historique d'un fil ;
  - signaler le début et la fin d'affichage d'une conversation.
- Purge planifiée : adresses IP tronquées après le délai, requêtes et e-mails supprimés après la durée de conservation.
- **Tests** : classement (chaque règle, motifs, reclassement), pixel (même réponse, débit), API, purge.

### Étape 2 : mesures réelles (~1 jour d'envois)
- Pixels posés à la main dans des e-mails envoyés vers :
  - Gmail web et Gmail mobile ;
  - Apple Mail avec la protection Apple active ;
  - Outlook / Microsoft 365 ;
  - un client qui bloque les images.
- Relever dans les journaux : signatures, délais après envoi, rafales, comportement du cache du proxy Google
  (réouverture visible ou non), chargement à la réception ou à l'ouverture.
- **Livrable** : règles par défaut fixées sur ces mesures, notées dans ce fichier (journal des décisions).

### Étape 3 : envoi depuis Gmail (extension)
- InboxSDK dans l'extension, construction npm, extension renommée « GAP ».
- Fenêtre de rédaction :
  - interrupteur « Suivi » visible, activé par défaut ;
  - identifiant réservé à l'ouverture de la fenêtre ;
  - au `presending`, pixel ajouté en fin de corps HTML, une seule fois même si l'événement se répète ;
  - avertissement **avant l'envoi** si Gmail est en texte brut ;
  - si aucun identifiant n'a pu être réservé : envoi sans pixel et avertissement ; **jamais de blocage ni de retard**.
- Au `sent` : identifiants Gmail transmis au serveur (avec reprise si le serveur ne répond pas).
- Relectures de Gérald : signal de consultation au serveur et retrait du pixel de la page.
- **Tests** : critères d'acceptation 1, 3, 5, 6 (section 8). Premier vrai test de la connexion OAuth de l'extension, jamais
  testée de bout en bout à ce jour.

### Étape 4 : affichage dans Gmail
- « Messages envoyés » : indicateur à 4 états par conversation (non ouvert, ouvert, chargement automatique, incertain),
  détail au survol. Vue « Envoyés » à vérifier avec InboxSDK.
- Conversation : historique des ouvertures (JJ/MM/AAAA HH:MM, fuseau Europe/Paris, classement, motif).
- Rafraîchissement au plus toutes les 30 secondes pour les fils visibles.
- **Tests** : critères 2 et 4.

### Étape 5 : réponses reçues (API Gmail)
- Connexion du compte Workspace à l'application interne (une fois, dans Réglages › Connexions).
- Tâche planifiée : lecture des en-têtes des fils suivis récents (`threads.get`, format metadata) ; une réponse d'un tiers
  est enregistrée.
- Réponse sans aucune ouverture : « lu (réponse reçue), images probablement bloquées ».
- **Test** : réponse à un e-mail suivi depuis une boîte qui bloque les images.

### Étape 6 : finitions
- Rubrique « E-mails suivis » dans GAP : liste, filtres, historique, rattachement automatique au client par le domaine.
- Réglages : règles de classement, seuils, durées de conservation.
- README : installation, configuration, **limites connues** :
  - images bloquées ;
  - envois et relectures depuis le mobile (fausse ouverture possible) ;
  - plusieurs destinataires ;
  - cache du proxy Gmail ;
  - pré-chargement Apple.
- CHANGELOG et CLAUDE.md de GAP à jour.
- **Tests** : critère 8 (purge) et vérification de tous les critères.

## 7. Durées de conservation proposées (réglables, à valider)

- Adresses IP complètes : **7 jours**, puis tronquées (dernier octet en IPv4, /48 en IPv6).
- Requêtes et classements : **13 mois**.
- E-mails suivis avec leurs destinataires : **13 mois** après l'envoi, puis supprimés.

## 8. Critères d'acceptation de la v1

1. Un e-mail envoyé depuis Gmail sur Chrome contient un pixel unique, sauf si le suivi a été désactivé.
2. L'ouverture par un destinataire sur Gmail web apparaît dans le Gmail de Gérald en moins d'une minute.
3. Relire son propre e-mail envoyé, sur ordinateur, ne crée pas d'ouverture.
4. Un e-mail reçu sur Apple Mail avec la protection Apple n'est pas affiché « ouvert » sur la seule foi du pré-chargement.
5. Serveur coupé : l'e-mail part normalement et Gérald est prévenu que le suivi n'est pas actif.
6. Mode texte brut : avertissement avant l'envoi.
7. Les règles de classement ont des tests, et chaque événement affiche son motif.
8. La purge automatique fonctionne selon la durée réglée.
9. Le README liste les limites connues.

## 9. Pour reprendre

1. Relire ce fichier et le CHANGELOG de GAP (le travail avance aussi depuis d'autres postes).
2. Faire valider par Gérald le plan (section 6) et les durées (section 7), s'il ne l'a pas encore fait.
3. Commencer par l'étape 0 : lui donner l'enregistrement DNS et la marche à suivre o2switch, InboxSDK et Google Cloud.
4. Toute information qui dépend d'un service tiers (Gmail, Chrome, Apple, Google) : la vérifier dans la documentation
   officielle et citer la source. Si une exigence est irréalisable, s'arrêter et le dire.
5. Code : identifiants en anglais ; commentaires, interface et documentation en français.
