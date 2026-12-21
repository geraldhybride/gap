# Suivi des e-mails Gmail dans GAP (façon Mailsuite)

> Proposition du 21/12/2026, mise de côté par Gérald (pas encore commencée).


## Analyse de la demande
- Mailsuite ajoute 2 choses à Gmail : une image invisible (pixel) pour savoir si un e-mail est ouvert, et des liens redirigés pour savoir s'ils sont cliqués. S'y ajoutent des notifications et un historique par e-mail.
- L'extension « GAP — Chronos » ne touche pas encore à Gmail : il lui faudra un script dans mail.google.com (bouton « Suivre » dans la fenêtre de rédaction, coches dans « Messages envoyés »).
- GAP sert déjà de serveur : il enregistre les e-mails suivis et les ouvertures, et envoie les notifications sur le téléphone.
- Limites à connaître : Gmail passe les images par ses propres serveurs (lieu et appareil du lecteur inconnus), Apple Mail ouvre les images tout seul (fausses ouvertures), certains logiciels bloquent les images (ouvertures manquées). Le suivi donne des indices, pas des preuves.
- Côté loi (CNIL, recommandation de 2025 sur les pixels dans les e-mails) : suivre l'ouverture d'un e-mail par une personne demande en principe son accord. À trancher avant la mise en service : suivi réservé aux échanges professionnels, mention dans la signature ou les CGV d'Hybride Conseil.

## Étape 1 : serveur dans GAP (0.12.0)
- Tables : e-mails suivis (objet, destinataires, fil Gmail, client et tâche facultatifs), événements (ouverture, clic, date, provenance : proxy Google, Apple, autre).
- Adresses publiques de suivi, ouvertes hors de France (exception au blocage) : image transparente et redirection des liens, avec un jeton signé impossible à deviner. On n'enregistre que les événements, jamais le contenu de l'e-mail.
- Adresses de suivi sur un sous-domaine à part (ex. t.hybride-conseil.fr), pour ne pas mêler g.hybride.app à la réputation des envois.
- API de l'extension : déclarer un e-mail avant l'envoi, lire les statuts des messages envoyés.

## Étape 2 : extension dans Gmail (0.12.x)
- Bouton « Suivre » dans la fenêtre de rédaction, activé par défaut ou non (réglage). À l'envoi : pixel ajouté, liens remplacés.
- Mes propres ouvertures ignorées : l'extension bloque le pixel dans mon navigateur (comme Mailsuite).
- Coches dans les « Messages envoyés » : ✓ envoyé, ✓✓ ouvert, avec le nombre d'ouvertures et de clics au survol.
- Gmail change souvent sa page : bibliothèque InboxSDK ou script maison, à choisir (InboxSDK est plus solide mais dépend d'un tiers).

## Étape 3 : dans GAP
- Rubrique « E-mails suivis » : liste, filtres (ouverts, sans réponse depuis N jours), historique de chaque e-mail.
- Rattachement automatique au client par le domaine du destinataire, puis lien vers une tâche (« relancer si pas ouvert sous 3 jours »).
- Notification à la première ouverture et à chaque clic (Web Push déjà en place), carte d'accueil, outil Claude « emails_suivis ».

## Questions à trancher
- Suivi activé par défaut pour chaque e-mail, ou seulement à la demande ?
- Suivi des clics en plus des ouvertures (les liens sont alors réécrits) ?
- Position face à la CNIL : seulement les clients et prospects professionnels ? mention dans la signature ?
- Sous-domaine de suivi à créer (DNS chez Gandi) ?
