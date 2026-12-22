# 🛡️ DevSecOps Laravel Pipeline

![DevSecOps pipeline](https://github.com/charka0ui/devsecops-laravel-pipeline/actions/workflows/devsecops.yml/badge.svg)

Application Laravel **volontairement vulnérable** (« TechShop ») et **pipeline CI/CD DevSecOps** sous GitHub Actions
qui détecte automatiquement ses failles à chaque `push` : secrets, code, dépendances, conteneur et application en fonctionnement.

> 🟢 **`main` est corrigé et le pipeline y passe au vert.**
> 🔴 La branche [`vulnerable`](../../tree/vulnerable) conserve la version d'origine, sur laquelle le pipeline est **rouge**
> — c'est elle qui prouve que chaque contrôle détecte réellement sa faille. Un pipeline vert sur un dépôt sain ne prouve rien.

> ⚠️ **Projet pédagogique.** L'application contient des vulnérabilités réelles. Ne jamais la déployer sur un serveur accessible.
> Tous les secrets du dépôt sont **factices** et générés aléatoirement.

---

## Pourquoi ce projet

Lors de mon stage en sécurité applicative chez **OCP Maintenance Solutions**, j'ai mené un test d'intrusion en boîte noire
sur une plateforme web de production et découvert des **clés d'API, identifiants et un accès à un bucket S3 exposés en clair**
dans le code React chargé par le navigateur. Une faille de ce type est détectable **avant** la mise en production.

Ce projet montre comment : un pipeline qui bloque automatiquement ce genre d'erreur — et d'autres — dès le `git push`.

## Architecture du pipeline

```mermaid
flowchart LR
    A[git push / pull request] --> B[1 · Gitleaks<br/>secrets dans l'historique git]
    A --> C[2 · Semgrep<br/>SAST : règles Laravel maison + p/php]
    A --> D[3 · composer audit + Trivy<br/>dépendances vulnérables]
    A --> E[4 · Trivy<br/>Dockerfile + image]
    E --> F[5 · OWASP ZAP<br/>DAST sur l'appli lancée]
    A --> I[6 · Trivy<br/>SBOM CycloneDX]
    B & C & D & E & I --> G{Échec si faille<br/>HIGH / CRITICAL}
    B & C & D & E & F --> H[Onglet Security<br/>rapports SARIF]
    I --> J[Artefact<br/>sbom.cdx.json]
```

| Étape | Outil | Type d'analyse | Ce qui est contrôlé |
|---|---|---|---|
| 1 | **Gitleaks** | Détection de secrets | Tout l'historique git (un secret supprimé reste dans les anciens commits) |
| 2 | **Semgrep** | SAST (analyse statique) | 5 règles Laravel écrites pour ce projet + règles communautaires PHP |
| 3 | **composer audit** + **Trivy fs** | SCA (dépendances) | `composer.lock` comparé aux bases d'avis ; Trivy bloque sur HIGH/CRITICAL, composer audit fournit l'inventaire complet |
| 4 | **Trivy config / image** | Sécurité du conteneur | Mauvaises configurations du Dockerfile, CVE des paquets de l'image |
| 5 | **OWASP ZAP** | DAST (analyse dynamique) | Scan passif de l'application démarrée dans le conteneur |
| 6 | **Trivy sbom** | Nomenclature logicielle | Inventaire CycloneDX de toutes les dépendances, publié comme artefact |

## Vulnérabilités volontaires et détection

| ID | Vulnérabilité | Emplacement | Détectée par | Corrigée |
|---|---|---|---|---|
| VULN-01 | Injection SQL (concaténation dans `DB::select`) | `app/Http/Controllers/ShopController.php` | Semgrep (règle maison) | ✅ |
| VULN-02 | XSS réfléchi (`{!! $q !!}` dans Blade) | `resources/views/shop/search.blade.php` | Semgrep (règle maison), ZAP | ✅ |
| VULN-03 | Fichier `.env` commité avec des secrets | `.env`, `.gitignore` | Gitleaks | ✅ |
| VULN-04 | `APP_DEBUG=true` en production | `.env` | Semgrep (règle maison) | ✅ |
| VULN-05 | Secrets exposés côté client (cas réel de mon stage) | `public/js/app-config.js` | Gitleaks, Semgrep (règle maison) | ✅ |
| VULN-06 | Path traversal (`/download?file=../../.env`) | `ShopController::download` | Semgrep (règle maison) | ✅ |
| VULN-07 | Framework vulnérable : `laravel/framework 10.48.22` → **CVE-2024-52301** (manipulation de l'environnement via query string, CVSS 8.7) | `composer.json` | composer audit, Trivy | ✅ |
| VULN-08 | Conteneur exécuté en `root`, image de base non minimale | `Dockerfile` | Trivy | ✅ |

### Règles Semgrep écrites pour ce projet

Le dossier [`.semgrep/`](.semgrep/laravel-rules.yml) contient 5 règles spécifiques à Laravel (SQLi sur requêtes brutes,
path traversal, sortie Blade non échappée, mode debug, secrets côté front).

Mesuré sur les deux branches : **7 occurrences détectées** sur `vulnerable`, **0 sur `main`** après correction —
donc aucun faux positif sur le code corrigé, et aucun faux négatif sur le code vulnérable.

## Sécuriser le pipeline lui-même

Un outil de sécurité peut lui aussi être une porte d'entrée : en **mars 2026**, la GitHub Action `trivy-action` a été compromise
(CVE-2026-33634) — 76 tags de version ont été réécrits pour voler les secrets des pipelines qui l'utilisaient. Ce dépôt applique donc :

- **Actions GitHub épinglées sur un SHA de commit** (immuable) plutôt que sur un tag modifiable ;
- **Binaires des scanners en version fixe, vérifiés par empreinte SHA-256** avant exécution (Trivy 0.69.3, version antérieure à la version compromise) ;
- **Permissions minimales** du `GITHUB_TOKEN` (`contents: read`, `security-events: write` uniquement là où c'est nécessaire).

## Lancer le projet en local

Prérequis : Docker.

```bash
docker build -t techshop .
docker run --rm -p 8000:8000 techshop
# puis ouvrir http://localhost:8000
```

Sur `main`, ces requêtes ne produisent plus rien d'anormal : la recherche renvoie zéro résultat
et le téléchargement répond 404.

Pour **voir les failles s'exécuter**, il faut la branche d'origine :

```bash
git checkout vulnerable
docker build -t techshop-vuln .
docker run --rm -p 8000:8000 techshop-vuln
```

```text
http://localhost:8000/search?q=<script>alert(1)</script>                          -> XSS réfléchi
http://localhost:8000/search?q=' UNION SELECT id, email, password FROM users --   -> injection SQL
http://localhost:8000/download?file=../../.env                                    -> path traversal
http://localhost:8000/?--env=local                                                -> CVE-2024-52301 (si register_argc_argv=On)
```

### Rejouer les contrôles en local

```bash
# secrets, sur tout l'historique
gitleaks git . --redact --verbose

# règles Laravel maison (7 occurrences sur `vulnerable`, 0 sur `main`)
semgrep scan --config .semgrep/ --config p/php --metrics=off

# dépendances
composer install && composer audit
trivy fs --scanners vuln --severity HIGH,CRITICAL .

# nomenclature logicielle
trivy fs --format cyclonedx --output sbom.cdx.json .
jq '.components | length' sbom.cdx.json
```

## Phase 2 — Remédiation ✅

Chaque faille a été corrigée par un commit distinct, dans une pull request de correction.
Le raisonnement derrière chaque choix — et ce qui a été écarté — est détaillé dans [`docs/DESIGN.md`](docs/DESIGN.md).

| | Avant | Après |
|---|---|---|
| **VULN-01** | `DB::select("... LIKE '%" . $q . "%'")` | paramètre lié `LIKE ? ESCAPE ?`, jokers `%` et `_` échappés |
| **VULN-02** | `{!! $q !!}` | `{{ $q }}` (échappement HTML automatique) |
| **VULN-03** | `.env` commité, ligne retirée de `.gitignore` | `.env` non suivi, `.gitignore` rétabli, secrets tournés, empreintes historiques documentées dans `.gitleaksignore` |
| **VULN-04** | `APP_DEBUG=true` | `APP_DEBUG=false` dans `.env.example` ; **portée de la règle Semgrep élargie** à `.env.*` pour qu'elle garde une cible |
| **VULN-05** | 3 secrets dans `public/js/app-config.js` | fichier réduit à de la configuration publique |
| **VULN-06** | `response()->download(storage_path('app/public/' . $file))` | `basename()` + liste blanche + `Storage::disk('public')->download()` |
| **VULN-07** | `laravel/framework 10.48.22` | `^10.48.23` (correctif CVE-2024-52301) |
| **VULN-08** | `FROM php:8.2-cli`, aucun `USER` | `php:8.2-cli-alpine` + `apk upgrade` à la construction, `USER www-data`, écriture limitée à `storage/`, `bootstrap/cache/`, `database/` |

### Ce que la correction a appris

Le fichier front-end contenait **cinq** valeurs sensibles. Gitleaks en a signalé **quatre** :
`admin_password: "zc7EERPXJ7ZX1H"` est passé sous le seuil d'entropie de la règle générique.
La règle Semgrep maison `frontend-hardcoded-secret`, qui raisonne sur le **nom de la variable** et non sur l'entropie,
l'a détectée. C'est l'intérêt concret d'empiler des analyseurs dont les angles morts ne se recouvrent pas.

## Ce que le pipeline a trouvé et qu'on ne peut pas corriger

La remédiation de la phase 2 a fait remonter un constat que l'échec permanent du
pipeline masquait jusque-là : **l'application tourne sur un socle en fin de vie.**

`laravel/framework` a été monté à `^10.48.23`, ce qui corrige CVE-2024-52301.
Mais la dernière version de la branche, `10.50.5`, porte encore trois avis HIGH :

| Avis | Corrigé dans |
|---|---|
| CVE-2026-142610 — épuisement de ressources par validation numérique | 12.74.0, 13.44.1 |
| CVE-2026-142612 — déni de service via corps JSON forgé | 12.74.0, 13.38.0 |
| GHSA-5vg9-5847-vvmq — injection CRLF dans la règle de validation e-mail | 12.60.0, 13.10.0 |

Aucune version 10.x dans la colonne de droite, et il n'y en aura jamais : les
correctifs de sécurité de Laravel 10 se sont arrêtés le **4 février 2025**.

Ces trois avis font donc l'objet d'une **acceptation de risque datée**, consignée
dans [`docs/EXCEPTIONS.md`](docs/EXCEPTIONS.md) et appliquée par
[`.trivyignore.yaml`](.trivyignore.yaml) : une entrée par avis, chacune avec sa
justification et une **date d'expiration au 28/02/2027**. Passé cette date, Trivy
cesse de les ignorer et le pipeline redevient rouge de lui-même.

La remédiation réelle est la migration vers Laravel 13 — phase 3, prévue en
janvier 2027. Elle implique aussi PHP 8.2 → 8.4 et la restructuration du
squelette introduite par Laravel 11.

À l'inverse, le scan de l'image a remonté **CVE-2026-124747** (busybox) pour
laquelle un correctif Alpine existait déjà : celle-là a été **corrigée**, par un
`apk --no-cache upgrade` à la construction, et non acceptée. Un registre
d'exceptions ne sert qu'aux cas où aucun correctif n'existe.

> Rien n'a été mis en sourdine en bloc. Baisser le seuil à CRITICAL, ou ignorer
> le paquet en entier, aurait masqué du même coup tous les futurs avis HIGH.
> L'exception est posée avis par avis : un nouvel avis sur `laravel/framework`
> fera toujours échouer le pipeline.

## SBOM — nomenclature logicielle

Le pipeline produit à chaque exécution un **SBOM CycloneDX** (`sbom.cdx.json`), téléchargeable
depuis la page du run sous le nom `sbom-cyclonedx`. C'est l'inventaire complet de ce que
l'application embarque, dépendances transitives comprises.

L'intérêt est opérationnel : quand une CVE critique tombe sur une bibliothèque, la question
n'est pas « est-ce grave ? » mais « est-ce que je l'ai, et dans quelles versions livrées ? ».
Sans inventaire il faut rescanner ; avec un SBOM par version, c'est une recherche dans un fichier.

Deux identifiants y apparaissent :

- **PURL** (*Package URL*) — identifie un paquet dans son écosystème de distribution :
  `pkg:composer/laravel/framework@10.48.23`
- **CPE** (*Common Platform Enumeration*) — identifiant normalisé du NVD, clé de jointure avec
  les bases de vulnérabilités publiques : `cpe:2.3:a:laravel:framework:10.48.23:*:*:*:*:*:*:*`

Extrait du fichier généré :

```json
{
  "bomFormat": "CycloneDX",
  "specVersion": "1.6",
  "components": [
    {
      "type": "library",
      "name": "laravel/framework",
      "version": "10.48.23",
      "purl": "pkg:composer/laravel/framework@10.48.23"
    }
  ]
}
```

Le SBOM est généré par le binaire Trivy **déjà épinglé et vérifié par SHA-256**, et non par une
action du Marketplace : ajouter une dépendance de chaîne d'approvisionnement pour inventorier la
chaîne d'approvisionnement serait contradictoire. Le fichier est validé (JSON correct, `bomFormat`
attendu, au moins un composant) avant publication, puis réanalysé avec la même politique de
blocage que les autres étapes.

## Stack

Laravel 10 · PHP 8.2 · SQLite · Docker · GitHub Actions · Gitleaks · Semgrep · composer audit · Trivy · OWASP ZAP · SARIF / GitHub Code Scanning · SBOM CycloneDX

## Auteur

**Mouad ALOUBI** — étudiant ingénieur en informatique à l'UTBM, à la recherche d'un stage de 6 mois (assistant ingénieur) en cybersécurité / infrastructure à partir de février 2027.
[LinkedIn](https://linkedin.com/in/mouadaloubi) · [GitHub](https://github.com/charka0ui)
