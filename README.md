# Recrutement

Application web de recrutement : offres d'emploi publiques, candidatures via un compte Discord, tri par la direction, négociation des rendez-vous, compte-rendu d'entretien et validation finale par le DRH. Chaque étape est notifiée sur Discord et journalisée.

- **Espace membre** (Blade + Livewire + Tailwind) : offres, candidature, suivi, réponse aux créneaux, notifications.
- **Back-office** (Filament 3, `/admin`) : candidatures, entretiens, offres, secteurs, utilisateurs, dashboard, synthèse, journal.

Les choix faits quand la spécification était ambiguë sont listés dans [DECISIONS.md](DECISIONS.md).

## Stack

| Élément | Version |
|---|---|
| PHP | 8.3+ |
| Laravel | 13 (voir DECISIONS.md) |
| Base de données | PostgreSQL 16 (SQLite pour les tests et le développement rapide) |
| Back-office | Filament 3, Filament Shield |
| Front membre | Livewire 3, Tailwind CSS 4, Vite |
| Rôles et droits | spatie/laravel-permission |
| Historique | spatie/laravel-activitylog |
| Connexion | Socialite + socialiteproviders/discord |
| Tests / style | Pest 4, Pint |

## Installation

```bash
git clone <dépôt> recrutement && cd recrutement
composer install
npm install && npm run build
cp .env.example .env
php artisan key:generate
```

Configurez la base dans `.env` (PostgreSQL) :

```dotenv
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=recrutement
DB_USERNAME=recrutement
DB_PASSWORD=secret
```

Pour essayer sans PostgreSQL : `DB_CONNECTION=sqlite`, puis `touch database/database.sqlite`.

Créez ensuite les tables et les données :

```bash
php artisan migrate --seed        # rôles + permissions + données de démonstration (hors production)
```

En production, seuls les rôles et permissions sont nécessaires :

```bash
php artisan migrate --force
php artisan db:seed --class=RolesAndPermissionsSeeder --force
```

## Variables d'environnement

| Variable | Rôle |
|---|---|
| `APP_URL` | URL publique (utilisée pour le callback Discord et les liens des notifications) |
| `APP_TIMEZONE` | `Europe/Paris` par défaut |
| `DISCORD_CLIENT_ID`, `DISCORD_CLIENT_SECRET` | Application OAuth2 Discord |
| `DISCORD_REDIRECT_URI` | `${APP_URL}/auth/discord/callback` |
| `ADMIN_DISCORD_IDS` | IDs Discord séparés par des virgules : ces comptes reçoivent **Admin + DRH** à leur première connexion |
| `DISCORD_WEBHOOK_DIRECTION` | Salon de la direction |
| `DISCORD_WEBHOOK_DRH` | Salon du DRH : **reçoit une copie de toutes les notifications** |
| `DISCORD_WEBHOOK_SECTORS` | Salon des responsables de secteur (un webhook par secteur peut être saisi dans la fiche secteur, il est alors prioritaire) |
| `DISCORD_WEBHOOK_CANDIDATES` | Facultatif : salon où les candidats sont mentionnés (`<@id>`) |
| `QUEUE_CONNECTION` | `database` : les notifications partent via la file d'attente |

Une URL de webhook vide n'interrompt rien : la notification est ignorée et un warning est écrit dans les logs.

## Configuration Discord

1. **Application OAuth2** : sur <https://discord.com/developers/applications>, créez une application, puis dans **OAuth2** :
   - copiez *Client ID* et *Client Secret* dans `DISCORD_CLIENT_ID` / `DISCORD_CLIENT_SECRET` ;
   - ajoutez la redirection `https://votre-domaine/auth/discord/callback` (en local : `http://localhost:8000/auth/discord/callback`).

   L'application demande les scopes `identify` et `email`.
2. **Webhooks** : dans chaque salon (direction, DRH, secteurs, et éventuellement candidats), *Paramètres du salon › Intégrations › Webhooks › Nouveau webhook*, puis copiez l'URL dans la variable correspondante.
3. **Premier administrateur** : activez le mode développeur de Discord (*Paramètres › Avancés*), faites un clic droit sur votre profil › *Copier l'identifiant*, et mettez cet ID dans `ADMIN_DISCORD_IDS` **avant** votre première connexion.

## Lancement

```bash
php artisan serve                 # http://localhost:8000
npm run dev                       # rechargement à chaud des assets (facultatif)
php artisan queue:work            # OBLIGATOIRE : envoie les notifications (Discord + cloche)
php artisan schedule:work         # tâches planifiées (en production : cron `schedule:run` chaque minute)
```

Sans worker de queue, les notifications restent dans la table `jobs`.

### Connexion sans Discord (local)

Quand `APP_ENV=local`, la page <http://localhost:8000/dev/users> liste les utilisateurs et permet de se connecter en un clic (`/dev/login/{user}`). Ces routes n'existent pas dans les autres environnements.

Comptes de démonstration créés par le seeder :

| Utilisateur | Rôle |
|---|---|
| Alex Martin | Admin |
| Camille Laurent | DRH |
| Julien Morel, Sofia Benali | Direction |
| Paul Weber (Développement), Inès Garnier (Plateforme & Cloud), Hugo Lefèvre (Data & IA) | Responsable de secteur |
| `candidat1` … `candidat30` | Membre |

La démo contient 3 secteurs tech, 5 offres et 30 candidatures réparties sur tous les statuts, avec créneaux, avis, comptes-rendus et historique.

## Rôles et droits

| Rôle | Permissions |
|---|---|
| Membre | aucune (espace membre uniquement) |
| Responsable de secteur | `applications.view_sector`, `opinions.first`, `dashboard.view`, `history.view` |
| Direction | `jobs.manage`, `sectors.manage`, `applications.view_all`, `applications.decide`, `interviews.manage`, `interviews.report`, `opinions.interview`, `dashboard.view`, `synthesis.view`, `history.view` |
| DRH | Direction + `recruitment.validate`, `users.manage`, `notifications.all`, `history.view_global` |
| Admin | `roles.manage`, `history.view_global`, `dashboard.view` |

La matrice est définie dans `App\Enums\Permission::matrix()` et appliquée par `RolesAndPermissionsSeeder`, que l'on peut relancer sans risque. Les permissions peuvent ensuite être ajustées par un Admin dans **Administration › Rôles** (Filament Shield).

Chaque action est protégée côté serveur par une Policy (`app/Policies`) et revérifiée dans `ApplicationWorkflow` : masquer un bouton ne suffit jamais.

## Cycle de vie d'une candidature

```
pending → first_opinion_given → accepted | rejected
accepted → interview_proposed ⇄ counter_proposed → interview_confirmed → interview_done → hired | not_retained
(withdrawn possible par le candidat jusqu'à interview_done)
```

Toutes les transitions passent par `App\Services\ApplicationWorkflow` (une méthode par transition). Chacune vérifie l'état de départ, journalise en français et envoie ses notifications via `App\Services\DiscordNotifier`, qui ajoute systématiquement le webhook DRH.

## Tests et qualité

```bash
php artisan test                  # Pest (SQLite en mémoire)
./vendor/bin/pint                 # style
composer test                     # Pint --test + tests
```

## Arborescence utile

```
app/Enums                  Statuts, rôles, permissions (libellés et couleurs Filament)
app/Services               ApplicationWorkflow, DiscordNotifier
app/Notifications          Notifications (queue) + canal DiscordWebhookChannel
app/Policies               Droits par action
app/Filament               Back-office (ressources, pages Dashboard / Synthèse / Journal, widgets)
app/Livewire               Espace membre
app/Support                RecruitmentMetrics (indicateurs), ActivityPresenter (journal)
database/seeders           Rôles, permissions, démo
deploy                     Nginx, Supervisor, script de mise à jour
```

## Déploiement sur un serveur

Installation directe sur un serveur Linux (exemple : Debian/Ubuntu), sans conteneur.

### Prérequis

- PHP 8.3 + PHP-FPM, extensions `pdo_pgsql`, `intl`, `mbstring`, `bcmath`, `zip`, `curl`, `xml`
- PostgreSQL 16
- Nginx, Certbot (HTTPS)
- Composer 2, Node.js 22 (compilation des assets)
- Supervisor (worker de queue)

### Première installation

```bash
sudo mkdir -p /var/www/recrutement && sudo chown $USER:www-data /var/www/recrutement
git clone <dépôt> /var/www/recrutement && cd /var/www/recrutement

cp .env.example .env              # APP_ENV=production, APP_DEBUG=false, APP_URL=https://…, base, Discord
composer install --no-dev --optimize-autoloader
php artisan key:generate
npm ci && npm run build

php artisan migrate --force
php artisan db:seed --class=RolesAndPermissionsSeeder --force
php artisan optimize && php artisan filament:optimize

sudo chown -R $USER:www-data storage bootstrap/cache
sudo chmod -R ug+rwX storage bootstrap/cache
```

En production, `.env` doit contenir au minimum `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` en `https://`, `SESSION_SECURE_COOKIE=true`, les accès PostgreSQL et les variables Discord. Ne lancez jamais `db:seed` sans `--class` en production : le seeder de démo est ignoré en production, mais mieux vaut être explicite.

### Nginx

Copiez [deploy/nginx/recrutement.conf](deploy/nginx/recrutement.conf) dans `/etc/nginx/sites-available/`, adaptez le domaine, le chemin et la version de PHP-FPM, puis :

```bash
sudo ln -s /etc/nginx/sites-available/recrutement.conf /etc/nginx/sites-enabled/
sudo certbot --nginx -d recrutement.example.com
sudo nginx -t && sudo systemctl reload nginx
```

Si un autre reverse proxy ou un load balancer est placé devant Nginx, renseignez son IP dans `TRUSTED_PROXIES` ; sinon laissez la variable vide.

### Worker de queue (Supervisor)

Les notifications Discord partent par la file d'attente : sans worker, elles restent dans la table `jobs`.

```bash
sudo cp deploy/supervisor/recrutement-worker.conf /etc/supervisor/conf.d/
sudo supervisorctl reread && sudo supervisorctl update
sudo supervisorctl status recrutement-worker:*
```

### Scheduler (cron)

```bash
sudo crontab -u www-data -e
# ajouter :
* * * * * cd /var/www/recrutement && php artisan schedule:run >> /dev/null 2>&1
```

### Mises à jour

```bash
cd /var/www/recrutement && bash deploy/deploy.sh
```

Le script [deploy/deploy.sh](deploy/deploy.sh) passe le site en maintenance, récupère le code, installe les dépendances, compile les assets, migre, complète les rôles et permissions (sans écraser les réglages faits dans Shield), recrée les caches et redémarre les workers.

### Diagnostic

- Logs applicatifs : `storage/logs/laravel.log` ; logs du worker : `storage/logs/worker.log`
- Notifications en échec (webhook injoignable après 3 tentatives) : `php artisan queue:failed`, relance avec `php artisan queue:retry all`. Elles sont purgées au bout de 7 jours.
- Après une modification de `.env` : `php artisan optimize` puis `php artisan queue:restart`.
