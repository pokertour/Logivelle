# Logivelle

Console auto-hébergée de suivi des erreurs et des journaux applicatifs. Laravel 13, Livewire 4, Flux, Tailwind CSS 4 et Fortify. Version initiale destinée aux essais sur une petite instance.

## Installation

PHP 8.3+ avec les extensions Laravel, PDO SQLite et Composer 2. Pour compiler les sources Git, utiliser Node 22.12+ et npm. L’archive avec assets précompilés permet de sauter la compilation. Aucun service Redis ni worker permanent requis.

```sh
git clone https://github.com/pokertour/Logivelle.git
cd Logivelle
cp .env.example .env
touch database/database.sqlite
composer install --no-dev --optimize-autoloader
php artisan key:generate
npm ci
npm run build
php artisan logivelle:install
```

La commande finale exécute les migrations et demande les identifiants du premier administrateur. Pour une démonstration locale, lancer `php artisan serve` puis ouvrir http://127.0.0.1:8000. Pour les comptes supplémentaires, utiliser le menu Compte ou `php artisan logivelle:user`. Le drapeau `--admin` donne accès à toute l’instance.

En production, définir APP_URL et SESSION_SECURE_COOKIE=true, servir uniquement public/ en HTTPS, garder APP_DEBUG=false. Autoriser PHP à écrire dans storage, bootstrap/cache, le fichier SQLite et son répertoire. Sauvegarder la base et la clé APP_KEY hors racine web. Limiter le corps des requêtes à 512 Kio sur le proxy. Planifier chaque minute avec le bon chemin PHP.

```cron
* * * * * cd /srv/logivelle && php artisan schedule:run >> /dev/null 2>&1
```

La purge quotidienne à minuit UTC supprime les événements expirés par lots de 500 puis les groupes vides. Elle se déclenche aussi avec `php artisan logivelle:prune`. La conservation initiale de 30 jours est modifiable de 1 à 3650 jours par application. Réduire ce délai peut supprimer définitivement des données au prochain passage. La purge manuelle efface immédiatement tout l’historique de l’application.

## Premier flux

1. Créer une application et ouvrir **Flux et réglages**.
2. Ajouter un flux, créer une clé puis la copier immédiatement dans un gestionnaire de secrets. Seule son empreinte est conservée. Le renouvellement invalide l’ancienne clé.
3. Depuis le serveur émetteur, envoyer un événement. Garder la clé côté serveur, hors du JavaScript public.

```bash
read -rsp 'Clé du flux ' LOGIVELLE_KEY
curl -i http://127.0.0.1:8000/api/v1/events \
  -H "Authorization: Bearer $LOGIVELLE_KEY" \
  -H 'Content-Type: application/json' \
  -d '{"message":"Paiement refusé","level":"error","environment":"production","release":"1.0","tags":{"service":"checkout"},"context":{"order":42},"exception":{"class":"PaymentException","file":"Payment.php","line":82,"trace":["Checkout::pay"]}}'
```

## API v1

| Requête | Entrée et résultat |
|---|---|
| GET /api/v1/health | Publique, indique que le processus répond |
| POST /api/v1/events | Objet JSON, 201 avec le nombre accepté |
| POST /api/v1/events/batch | Objet `{"events":[...]}` de 1 à 50 événements, transaction unique |
| POST /api/v1/heartbeat | Sans corps, 204, actualise le dernier signal du flux |

Toutes les écritures requièrent un Bearer. La clé fixe le flux et l’application. Un événement exige message (4000 caractères maximum) et level parmi debug, info, notice, warning, error, critical, alert, emergency. Les autres champs de l’exemple sont facultatifs. L’environnement par défaut est production. L’heure de réception est en UTC. Une nouvelle soumission compte comme nouvelle occurrence.

Codes possibles 401 (clé invalide), 413 (plus de 512 Kio), 415 (format), 422 (validation), 429 (limite). Respecter Retry-After. Limites initiales de 300 requêtes par minute par IP et 1000 événements par minute par application, ce dernier plafond étant configurable. Le quota utilise le cache et peut compter des tentatives refusées. Pour éviter une saturation disque, surveiller aussi le volume en octets.

Le serveur masque certains champs sensibles comme password, token et authorization, ainsi que des motifs Bearer. Ce filtre reste partiel. Retirer les secrets et données personnelles à la source, y compris dans les messages et traces.

## Exploitation

La vue globale regroupe les applications autorisées. Ouvrir une application pour agir. Le journal montre chaque événement. Les groupes rassemblent les occurrences par flux, environnement, niveau, message exact, classe, fichier et ligne. Les messages dynamiques peuvent multiplier les groupes. Les compteurs en haut portent sur les dernières 24 heures hors filtres. Les occurrences des lignes tiennent compte des filtres. Un clic affiche la dernière occurrence correspondante et sa trace JSON.

| Rôle | Droits |
|---|---|
| Lecteur | Consulter les données de ses applications |
| Développeur | Aussi créer des flux et résoudre, ignorer ou rouvrir des groupes |
| Administrateur d’application | Aussi gérer membres, clés, quotas, purge, alertes et rétention |
| Administrateur d’instance | Toutes les applications et création des comptes et applications |

Les affectations sont propres à chaque application. Pour modifier un rôle, soumettre à nouveau la même adresse avec le nouveau rôle. Un compte ordinaire démarre sans accès. Les contrôles sont effectués côté serveur dans le composant Livewire. Aucune inscription publique.

Configurer MAIL_MAILER=smtp et les paramètres MAIL_* puis renseigner le destinataire dans l’application. Par défaut Laravel écrit les messages dans les logs locaux. Une nouvelle erreur de niveau error ou supérieur ou une régression déclenche au maximum un courriel par application toutes les cinq minutes. Les autres alertes de cette fenêtre sont supprimées. Un groupe résolu se rouvre en cas de réapparition. Un groupe ignoré le reste. L’envoi est synchrone après stockage, sans reprise automatique. Utiliser un relais proche et un délai d’attente court.

## Développement

Installer les dépendances de développement avec `composer install`, puis lancer `php artisan test`. La suite utilise SQLite en mémoire. Pour mettre à jour une instance, sauvegarder, installer les dépendances verrouillées, recompiler les assets puis exécuter `php artisan migrate --force` et `php artisan optimize:clear`.

SQLite est la cible testée. Les performances sur 512 Mo et les autres moteurs SQL restent à mesurer. Les recherches et regroupements SQL peuvent devenir coûteux sur de gros historiques. Les SDK dédiés, alertes de signal manquant, connecteurs de messagerie, SSO et compatibilité Sentry restent à développer.

Voir [pistes de licences](docs/licences.md). Aucune activation ni télémétrie de licence.

## Docker et GitHub Container Registry

Le [workflow Docker](.github/workflows/docker.yml) construit une image Linux amd64 et vérifie la connexion HTTP ainsi que la route de santé. Les PR restent en mode test. Un push sur main publie `latest` et `sha-<SHA complet>`. Un tag v* compatible avec Docker publie sa version et le SHA. Un lancement manuel sur une autre branche ne publie que le SHA. Les droits de publication proviennent du GITHUB_TOKEN de la tâche.

Pour un paquet privé, utiliser `docker login ghcr.io` avec un compte autorisé et un jeton de lecture des paquets. Garder la clé générée au premier lancement pour toutes les mises à jour.

```bash
image=ghcr.io/pokertour/logivelle:latest
docker pull "$image"
(umask 077; set -C; echo "APP_KEY=base64:$(openssl rand -base64 32)" > .env.docker)
docker run -d --name logivelle --restart unless-stopped \
  --env-file .env.docker -e APP_URL=http://localhost:8080 \
  -v logivelle-data:/data -p 127.0.0.1:8080:80 "$image"
docker logs logivelle
# Une fois les migrations terminées, au premier démarrage uniquement
docker exec -it -u www-data logivelle php artisan logivelle:user --admin
```

Ouvrir http://localhost:8080. Le volume /data contient la base SQLite. Sauvegarder ce volume avant les mises à jour, les migrations sont automatiques. Placer un proxy HTTPS devant le conteneur pour un accès distant et adapter APP_URL, les cookies et les paramètres SMTP. Ajouter au cron de l’hôte pour la rétention automatique.

```cron
* * * * * docker exec -u www-data logivelle php artisan schedule:run
```

## Captures avec données fictives

![Vue globale](docs/images/dashboard.png)

[Connexion](docs/images/connexion.png) · [Détail d’une erreur](docs/images/erreur.png) · [Réglages](docs/images/reglages.png)
