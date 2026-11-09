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
deploy/k8s                 Manifests K3s
```

## Déploiement

Image Docker unique (FrankenPHP, `Dockerfile`) et manifests K3s (app, worker de queue, CronJob du scheduler, Job de migration, Service, Ingress Traefik, Secret) : voir [deploy/k8s/README.md](deploy/k8s/README.md).
