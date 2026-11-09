# Déploiement K3s

Une seule image (FrankenPHP) sert à quatre usages :

| Ressource | Rôle |
|---|---|
| `Deployment/recrutement-app` | Application web (port 8080, sonde `/up`), 2 réplicas |
| `Deployment/recrutement-worker` | `php artisan queue:work` : notifications Discord et cloche |
| `CronJob/recrutement-scheduler` | `php artisan schedule:run` chaque minute |
| `Job/recrutement-migrate` | Migrations + rôles/permissions manquants, à chaque version |
| `Service` + `Ingress` (Traefik) | Exposition HTTPS |

PostgreSQL 16 n'est pas inclus : renseignez `DB_HOST` dans `configmap.yaml` (opérateur, base managée ou StatefulSet existant).

## 1. Construire et publier l'image

```bash
docker build -t ghcr.io/<organisation>/recrutement:1.0.0 .
docker push ghcr.io/<organisation>/recrutement:1.0.0
```

Puis mettez à jour `images` dans `kustomization.yaml` (`newName`, `newTag`).

## 2. Configurer

- `configmap.yaml` : `APP_URL`, `DISCORD_REDIRECT_URI`, `DB_HOST`. `TRUSTED_PROXIES` reprend le CIDR des pods K3s (`10.42.0.0/16` par défaut) : sans lui, les URL générées seraient en `http`.
- `ingress.yaml` : nom de domaine et secret TLS (`recrutement-tls`, par exemple via cert-manager).
- Secrets : ne committez pas de vraies valeurs dans `secret.yaml`. Créez plutôt le secret directement :

  ```bash
  kubectl create namespace recrutement
  kubectl -n recrutement create secret generic recrutement-secrets --from-env-file=.env.production
  ```

  et retirez `secret.yaml` de `kustomization.yaml`. Clés attendues : `APP_KEY`, `DB_USERNAME`, `DB_PASSWORD`, `DISCORD_CLIENT_ID`, `DISCORD_CLIENT_SECRET`, `ADMIN_DISCORD_IDS`, `DISCORD_WEBHOOK_*`.

## 3. Déployer

```bash
kubectl apply -k deploy/k8s
kubectl -n recrutement wait --for=condition=complete job/recrutement-migrate --timeout=300s
kubectl -n recrutement rollout status deploy/recrutement-app
```

## Nouvelle version

Le Job de migration est immuable : supprimez-le avant de réappliquer.

```bash
kubectl -n recrutement delete job recrutement-migrate --ignore-not-found
kubectl apply -k deploy/k8s
```

Le seeder des rôles est idempotent : il crée les rôles et permissions manquants, sans écraser les droits modifiés dans Filament Shield.

## Notes

- Sessions, cache et queue sont en base : aucun volume persistant n'est nécessaire (l'application ne stocke aucun fichier). Les logs sortent sur stderr (`kubectl logs`).
- Au démarrage, chaque conteneur met en cache config, routes, vues et événements à partir des variables d'environnement (`deploy/docker/entrypoint.sh`).
- Les jobs en échec (webhook injoignable après 3 tentatives) sont visibles avec `php artisan queue:failed` et purgés au bout de 7 jours.
