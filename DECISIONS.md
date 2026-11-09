# Décisions techniques

Points ambigus ou écarts avec la spécification, et l'option retenue.

## Environnement

- **Laravel 13 au lieu de 12** : le projet fourni était déjà en Laravel 13. Filament 3.3.57 accepte Laravel 13 et Livewire 3.8 aussi ; on garde 13 plutôt que de revenir en arrière.
- **Starter kit React retiré** : le projet fourni était le starter kit React (Inertia, Fortify, Wayfinder, Chisel). C'est incompatible avec la stack imposée (Blade + Livewire pour l'espace membre, connexion Discord sans mot de passe), donc ces packages et fichiers ont été supprimés.
- **PostgreSQL** : la base cible est PostgreSQL 16 (Docker/K8s). Le poste de développement n'a ni serveur PostgreSQL ni `pdo_pgsql`, donc le développement et les tests tournent en SQLite. Les migrations n'utilisent que du SQL compatible avec les deux (index uniques partiels `WHERE ...`).

## Modèle de données

- **Candidature « active »** : toute candidature dont le statut n'est pas `withdrawn`, `rejected` ou `not_retained`. Un candidat `hired` ne peut donc pas repostuler à la même offre. Contrainte assurée par un index unique partiel `applications_active_unique`.
- **Un seul créneau `pending` par entretien** : vérifié dans le service et garanti en base par l'index unique partiel `interview_slots_one_pending`.
- **Un entretien par candidature** (`interviews.application_id` unique) : la négociation ajoute des créneaux au même entretien.
- **`sectors.discord_webhook_url`** : colonne optionnelle ajoutée, prioritaire sur `DISCORD_WEBHOOK_SECTORS`.
- **Responsable de secteur** : il voit les candidatures des secteurs dont il est `manager_id` **et** de son `sector_id`.
- **`users.email` nullable** : Discord peut ne pas renvoyer d'e-mail (compte non vérifié).
- **Rôles stockés en français** (`Membre`, `Responsable de secteur`, `Direction`, `DRH`, `Admin`), via l'enum `App\Enums\Role`.
- **Historique du compte-rendu** : le texte du compte-rendu (`interviews.report`), sauvegardé toutes les 10 s, n'est pas journalisé à chaque sauvegarde. Seule la finalisation l'est.

## Workflow et droits

- **Policies « capacité + statut »** : chaque capacité de `ApplicationPolicy` (`decide`, `proposeInterview`, `validate`…) vérifie la permission, la visibilité **et** le statut. Les boutons Filament utilisent `visible()` sur ces capacités, et `ApplicationWorkflow` les revérifie (`Gate::forUser()->authorize()`) en plus de l'état de départ.
- **Premier avis modifiable** : tant que la direction n'a pas tranché, le responsable peut revoir son premier avis (mise à jour, pas de doublon).
- **Accès à une candidature hors périmètre** : 403 (et non 404), la fiche est résolue hors du filtre de la liste puis refusée par la policy.

## Notifications

- **Salon candidat** : `DISCORD_WEBHOOK_CANDIDATES` (optionnel). Une mention `<@id>` n'envoie de ping que dans le champ `content`, pas dans un embed : la mention est donc dans `content`, avec `allowed_mentions` limité au candidat.
- **Webhooks identiques** : si deux salons partagent la même URL (par ex. direction = DRH), un seul message est envoyé.
- **Envoi après commit** (`afterCommit`) : aucune notification pour une transition annulée.

## Interface

- **Maquettes** (canvas « App recrutement — maquettes ») : tokens repris tels quels (Inter, fond `#F6F7F9`, accent `#4338CA`, bouton Discord `#5865F2`). Filament reste en Indigo, mode clair uniquement.
- **Historique de la fiche candidature** : affiché dans la colonne latérale comme sur la maquette, plutôt que dans un onglet séparé.
- **Vues personnalisées du back-office** : petite feuille `resources/css/admin.css` (utilitaires Tailwind 4 sans preflight), car le CSS de Filament ne contient que ses propres classes.
- **Contenu de démonstration orienté tech** (secteurs Développement, Plateforme & Cloud, Data & IA), contrairement aux exemples industriels des maquettes.
- **Libellés candidat** : le candidat voit « En cours d'étude » tant que la direction n'a pas tranché ; il ne sait pas qu'un premier avis a été donné.

## Entretien et décision

- **Refus d'un créneau côté candidat** : formulaire qui se déplie dans la carte du rendez-vous (comme sur la maquette) plutôt qu'une fenêtre modale. Mêmes champs : motif obligatoire, date, heure. La durée reprend celle du créneau refusé.
- **Compte-rendu** : rédigé et finalisé par les **participants** de l'entretien uniquement (permission `interviews.report` + participation). Brouillon sauvegardé par `wire:poll.10s` seulement s'il a changé. Une fois finalisé, il n'est plus modifiable.
- **`interview_done`** : atteint à la finalisation du compte-rendu. Les participants peuvent encore donner ou modifier leur avis d'entretien ensuite.
- **Notification supplémentaire** « Compte-rendu finalisé — validation DRH attendue » (salon direction + DRH), pour signaler qu'une décision est attendue.
- **Validation DRH** : impossible tant que le DRH n'a pas donné son propre avis `hr`.
- **Offre fermée à 0 place** : les autres candidatures en cours sur l'offre ne sont pas modifiées automatiquement ; la direction ou le DRH les traitent.

## Déploiement

- **Migrations par un Job** (`recrutement-migrate`) plutôt qu'un initContainer : au premier déploiement, plusieurs réplicas migreraient en parallèle, et `migrate --isolated` dépend de la table `cache_locks`, qui n'existe pas encore.
- **Seeder des rôles idempotent** : relancé à chaque version, il crée les permissions et rôles manquants mais n'impose la matrice par défaut qu'aux rôles qu'il crée, pour respecter les réglages faits dans Shield.
- **`TRUSTED_PROXIES`** (CIDR des pods K3s) plutôt que `*` : l'application génère ses URL en https derrière Traefik sans faire confiance à n'importe quel client.
- **PostgreSQL hors manifests** : la base est supposée fournie par le cluster (opérateur, base managée).
- **Pas de volume persistant** : sessions, cache et queue en base, logs sur stderr, aucun fichier téléversé.
- **Image non construite localement** : Docker n'est pas installé sur le poste de développement. Le Dockerfile et les manifests ont été relus et le YAML validé, mais le `docker build` est à faire en CI ou sur une machine équipée.
