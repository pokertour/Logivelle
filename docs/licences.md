# Éditions envisageables

Proposition de travail. Aucune grille tarifaire ni licence de distribution adoptée. Toutes les éditions pourraient rester auto-hébergées.

| Édition | Proposition | Rétention initiale indicative |
|---|---|---|
| Self-Hosted | API, flux, recherche, rôles, courriel, sauvegarde et purge | 30 jours |
| Pro | Règles d’alertes avancées, webhooks, rapports et intégrations | 90 jours |
| Enterprise | SSO, provisionnement SCIM, audit, politiques par équipe et assistance | 365 jours |

Ces durées seraient des préréglages ajustables selon les ressources et les obligations du client. Ne jamais rallonger automatiquement une conservation choisie pour la confidentialité. Privilégier la vente de fonctions d’équipe et de support. Garder les contrôles d’accès, mises à jour de sécurité et capacités de récupération dans chaque édition.

Si une activation est retenue, prévoir un fichier signé hors ligne, vérifié avec libsodium et une clé publique embarquée. Garder la clé de signature hors des installations. Centraliser les droits par fonctionnalité et les vérifier côté serveur. Prévoir un délai de grâce et une page d’état. À expiration, conserver ingestion, consultation, export et durées existantes. Aucune suppression déclenchée par le changement d’offre. Tester les transitions, les installations déconnectées et les renouvellements avant commercialisation.

À arbitrer avant publication publique, le choix de la licence du code, les modules commerciaux, les conditions de mise à jour et l’unité de facturation. Une licence locale ne protège pas contre la modification du code PHP par l’exploitant.
