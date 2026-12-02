# La Bibliothèque de Babel en réseau (`alban-babel`)

Serveur Laravel 13 de **La Bibliothèque de Babel en réseau** (R5.06 — Développement Back avancé), implémentant :

- **API REST OpenAPI 3.1 (`v1.1.0`)** :
  - **Porte Réseau** (`/api/v1/...`) : identité, lecture de page et lecture par lot, recherche (`exact`, `bruit`, `page`), collections publiques, pages populaires, textes bannis (protégés par `BABEL_JETON_RESEAU`).
  - **Porte Application** (`/api/v1/app/...`) : authentification Sanctum, profil, marque-pages, collections, annotations, votes, liens courts, signalements, historique, export/import de compte et recherche inter-bibliothèques.
- **Moteur cryptographique déterministe** (`but-mmi-beziers/babel-moteur`) : aucune page ni clé n'est stockée en base de données ; toutes les pages (3 200 caractères) sont générées à la volée à partir de `BABEL_KEY`.
- **Temps réel (Laravel Reverb)** : diffusion des résultats de recherche réseau sur le canal `recherche-reseau.{uuid}`.
- **Back-office Administrateur (Filament v5)** sur `/admin` : gestion des utilisateurs, signalements, textes bannis locaux et pairs, bibliothèques du réseau et configuration.

---

## Prérequis

- **PHP 8.3 ou 8.4** avec les extensions :
  - `gmp` (indispensable pour `babel-moteur`)
  - `pdo_sqlite`
  - `mbstring`, `xml`, `curl`, `openssl`
- **Composer** 2.x
- **Node.js & npm** (optionnel, uniquement si vous recompilez les assets front)

---

## Installation sur une machine propre

```bash
# 1. Installer les dépendances PHP
composer install

# 2. Créer le fichier d'environnement
cp .env.example .env

# 3. Générer la clé Laravel et la clé cryptographique Babel
php artisan key:generate
php artisan babel:cle

# 4. Créer la base SQLite (si absente) et initialiser le schéma + données de base
php -r "file_exists('database/database.sqlite') || touch('database/database.sqlite');"
php artisan migrate:fresh --seed

# 5. Vérifier le bon fonctionnement du moteur Babel
php artisan babel:verifier
```

> **Identifiant administrateur créé par le seeder :**
> - Email : `admin@babel.test`
> - Mot de passe : `password`
> - Collection publique de démonstration créée automatiquement (`0-w1-s1-v1:1` et `0-w1-s1-v1:2`).

---

## Configuration réseau & annuaire (`.env`)

Dans `.env`, renseignez si besoin :

- `APP_URL` : URL publique de votre bibliothèque (ex. `http://localhost:8000` en local, ou votre URL `https://...ngrok-free.app` sans barre finale ni `/api/v1`).
- `BABEL_ANNUAIRE` : URL de base de l'annuaire officiel (`https://web-mmi2.iutbeziers.fr/~damien.marill/babel`).
- `BABEL_SECRET_ANNONCE` : jeton secret fourni pour s'annoncer auprès de l'annuaire.
- `BABEL_JETON_RESEAU` : jeton partagé pour la route protégée `/api/v1/textes-bannis`.
- `FRONTEND_URL` : URL de l'application front Angular (ex. `http://localhost:4200`).
- `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET` : identifiants Laravel Reverb pour le temps réel.

---

## Lancement en local (serveur, Reverb, file d'attente, ngrok)

```bash
# Serveur HTTP API & Back-office (/admin)
php artisan serve

# Serveur WebSocket temps réel (dans un autre terminal)
php artisan reverb:start

# Worker de file d'attente (recherches réseau & conversions d'import)
php artisan queue:work

# Planificateur (toutes les 5 min : annonce annuaire, vérif pairs, textes bannis)
php artisan schedule:work
```

Avec **ngrok** (pour exposer la bibliothèque sur le réseau) :

```bash
ngrok http 8000
```

Mettez à jour `APP_URL` dans `.env` avec l'URL ngrok obtenue, puis lancez :

```bash
php artisan babel:annoncer-annuaire
```

---

## Tests & Commandes utiles

### Suite de tests Pest

```bash
php artisan test
```

### Commandes Artisan Babel

| Commande | Rôle |
| --- | --- |
| `php artisan babel:verifier` | Vérifie `gmp`, `BABEL_KEY`, les 48 vecteurs de test et les perfs de lecture |
| `php artisan babel:cle` | Génère une nouvelle clé `BABEL_KEY` dans `.env` |
| `php artisan babel:annoncer-annuaire` | Annonce la bibliothèque à l'annuaire et synchronise les pairs |
| `php artisan babel:lire-pairs` | Relit la liste des pairs depuis l'annuaire (`GET /api/v1/pairs`) |
| `php artisan babel:verifier-pairs` | Interroge `GET /api/v1/identite` sur chaque pair et détecte les changements de clé |
| `php artisan babel:relever-textes-bannis` | Relève les textes bannis des pairs en ligne (statut `propose`) |
| `php artisan schedule:list` | Affiche les tâches planifiées toutes les 5 minutes |
