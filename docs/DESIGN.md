# Choix de conception

Ce document explique **pourquoi** chaque correction a été faite de cette manière,
et ce qui a été écarté. Il complète le README, qui décrit *ce que* fait le pipeline.

---

## 1. Deux branches, deux rôles

| Branche | État | À quoi elle sert |
|---|---|---|
| `vulnerable` | pipeline **rouge** | Preuve que les contrôles détectent réellement les failles |
| `main` | pipeline **vert** | Code corrigé, état de référence du projet |

La branche `vulnerable` est figée sur le commit initial. Sans elle, la
démonstration disparaîtrait avec la correction : un pipeline vert sur un dépôt
sain ne prouve rien, puisqu'il ne montre pas que les règles se déclenchent.

---

## 2. VULN-01 — Injection SQL

**Retenu :** requête préparée avec paramètre lié.

```php
$pattern = '%' . addcslashes($q, '%_\\') . '%';
DB::select('SELECT id, name, price FROM products WHERE name LIKE ? ESCAPE ?', [$pattern, '\\']);
```

Le pilote transmet la requête et les données par deux canaux distincts. Une
saisie comme `' UNION SELECT id, email, password FROM users --` est alors
cherchée **en tant que texte** dans les noms de produits, et ne peut plus
modifier la structure de la requête.

**Le détail qui est souvent oublié :** lier le paramètre ne suffit pas tout à
fait avec `LIKE`. Les caractères `%` et `_` gardent leur sens de jokers à
l'intérieur de la valeur liée. Un utilisateur saisissant `%` obtiendrait donc
toute la table. `addcslashes` les neutralise, et la clause `ESCAPE` indique au
moteur quel caractère sert d'échappement. Ce n'est pas une faille d'injection,
mais une fuite de périmètre de données.

**Écarté :** `Product::where('name', 'like', "%{$q}%")->get()`. Correct sur le
plan de l'injection, mais la requête brute a été conservée pour que le
« avant / après » porte sur un seul changement — le passage du paramètre — et
reste lisible dans la revue de code.

---

## 3. VULN-02 — XSS réfléchi

`{{ $q }}` au lieu de `{!! $q !!}`. Blade applique `htmlspecialchars` sur
`{{ }}` ; `{!! !!}` injecte le HTML tel quel et ne devrait servir qu'à du
contenu dont on maîtrise l'origine.

Aucune liste noire de balises n'a été ajoutée : filtrer `<script>` donne une
fausse impression de sécurité et se contourne (`<img onerror=…>`,
`<svg onload=…>`). L'échappement à l'affichage traite la cause.

---

## 4. VULN-03 / 05 — Secrets dans le dépôt

Ordre d'intervention, et c'est l'ordre qui compte :

1. **Rotation d'abord.** À partir du moment où un secret est poussé, il est
   considéré comme divulgué : impossible de savoir qui a cloné le dépôt. Le
   révoquer est la seule action qui reprenne réellement le contrôle. Supprimer
   le fichier avant de révoquer ne fait que retirer la preuve.
2. **Retrait ensuite.** `.env` n'est plus suivi par git, `.gitignore` le couvre
   de nouveau, et `public/js/app-config.js` ne contient plus que de la
   configuration publique.
3. **Acceptation documentée.** Les quatre empreintes historiques sont listées
   une par une dans `.gitleaksignore`, avec un commentaire par entrée.

**Pourquoi pas une réécriture de l'historique ?** `git filter-repo` effacerait
vraiment ces chaînes des anciens commits. Ce serait le bon geste sur un dépôt
privé d'entreprise. Ici, cela casserait tous les clones et forks existants et
détruirait la branche `vulnerable`, qui est l'objet même du projet. Le choix est
assumé et documenté plutôt que silencieux.

**Pourquoi des empreintes et pas un chemin ignoré ?** Ignorer
`public/js/app-config.js` en entier rendrait invisible le prochain secret ajouté
à ce fichier. Une empreinte vaut pour un couple (commit, ligne) précis : la
protection reste active pour l'avenir.

### Ce que Gitleaks n'a pas vu

Le fichier d'origine contenait cinq valeurs sensibles. Gitleaks en a signalé
**quatre**. `admin_password: "zc7EERPXJ7ZX1H"` est passé au travers : trop court
et pas assez d'entropie pour franchir le seuil de la règle générique.

La règle Semgrep maison `frontend-hardcoded-secret`, elle, l'a détectée — elle
ne raisonne pas sur l'entropie mais sur le **nom de la variable** dans un
fichier servi au navigateur.

C'est la justification concrète de l'empilement d'outils de ce pipeline : deux
analyseurs qui se trompent de la même manière n'apportent rien ; deux
analyseurs dont les angles morts ne se recouvrent pas se complètent.

---

## 5. VULN-04 — `APP_DEBUG`

`APP_DEBUG=false` dans `.env.example`, qui est le modèle commité.

**Point d'attention honnête :** la règle Semgrep `laravel-debug-enabled` ne
ciblait que `.env`. Ce fichier ayant été retiré du dépôt, la règle n'aurait plus
rien eu à analyser et « la correction » se serait résumée à faire disparaître la
cible — un faux vert.

La portée de la règle a donc été **élargie** (`.env`, `.env.*`, `*.env`), pas
affaiblie. Elle couvre maintenant les modèles commités, c'est-à-dire exactement
les fichiers depuis lesquels un déploiement est configuré.

---

## 6. VULN-06 — Path traversal

Trois barrières successives :

1. `basename()` — supprime toute composante de chemin : `../../.env` devient `.env` ;
2. **liste blanche** — seul un nom prévu à l'avance est accepté ;
3. `Storage::disk('public')->download()` — la lecture est confinée à
   `storage/app/public` par la configuration du disque, au lieu d'être un chemin
   absolu construit par concaténation.

Une seule de ces barrières suffirait en théorie. Les trois sont présentes parce
qu'elles échouent différemment : `basename()` seul laisserait télécharger
n'importe quel fichier du répertoire ; la liste blanche seule serait fragile si
quelqu'un ajoutait plus tard un nom construit dynamiquement.

**Écarté :** `realpath()` suivi d'une comparaison de préfixe. Fonctionne, mais
dépend du système de fichiers, se comporte différemment avec les liens
symboliques, et renvoie `false` sur un fichier absent — trois pièges pour une
sécurité moindre que la liste blanche.

---

## 7. VULN-07 — Dépendance vulnérable

`laravel/framework` passe de `10.48.22` (figé) à `^10.48.23`.

**CVE-2024-52301** (CVSS 8.7) : lorsque `register_argc_argv` est activé côté
PHP, Laravel interprétait des paramètres de l'URL comme des arguments de ligne
de commande. Une requête contenant `?--env=local` pouvait faire basculer
l'application sur une autre configuration — par exemple activer le mode debug,
ou pointer vers une autre base.

La contrainte `^10.48.23` fixe un **plancher** et laisse monter dans la branche
10.48.x, ce qui permet de récupérer les correctifs suivants sans intervention.
La reproductibilité est assurée par `composer.lock`, pas par la contrainte : le
`.lock` doit être commité pour que `composer audit` et `trivy fs` analysent
exactement ce qui sera installé.

---

## 8. VULN-08 — Conteneur

Deux changements, deux effets distincts :

**`php:8.2-cli` → `php:8.2-cli-alpine`.** L'image Debian embarque une
distribution complète ; la plupart de ses paquets ne servent pas à
l'application mais sont scannés et remontent des CVE. Alpine réduit cette
surface, et l'image est environ cinq fois plus légère.

**`USER www-data`.** Sans instruction `USER`, le processus tourne en root dans
le conteneur. Une exécution de code à distance dans l'application donne alors
root, ce qui facilite toute tentative d'évasion vers l'hôte.

Le `chown` est volontairement **limité** à `storage`, `bootstrap/cache` et
`database`. Le code applicatif reste propriété de root, donc en lecture seule
pour l'utilisateur d'exécution : une écriture de fichier obtenue via
l'application ne peut pas réécrire le code pour obtenir de la persistance.

`HEALTHCHECK` a été ajouté : utile en exploitation, et attendu par les contrôles
de bonne configuration de conteneur.

### `apk upgrade` à la construction, et pourquoi ce cas diffère du précédent

La première exécution du pipeline sur l'image Alpine a remonté trois paquets
touchés par **CVE-2026-124747** (dépassement de tampon dans le `wget` de
busybox) : `busybox`, `busybox-binsh` et `ssl_client`, en 1.38.0-r9.

Le correctif existait déjà, en 1.38.0-r12. L'image `php:8.2-cli-alpine` avait
simplement été publiée avant que le paquet corrigé n'arrive dans le dépôt
Alpine — un décalage normal entre deux publications amont.

Le contraste avec les avis Laravel est l'essentiel à retenir :

| | Avis Laravel | CVE-2026-124747 |
|---|---|---|
| Correctif disponible ? | Non, et jamais (branche 10.x en fin de vie) | Oui, déjà publié |
| Traitement | Acceptation datée, documentée | **Correction** |

Un registre d'exceptions ne sert qu'aux cas sans correctif. Dès qu'un correctif
existe, on corrige — y compris quand c'est l'image de base qui est en retard.
`RUN apk --no-cache upgrade` applique les mises à jour de sécurité au moment de
la construction.

Contrepartie assumée : les versions des paquets système ne sont plus figées par
le `FROM`, donc deux constructions à deux dates peuvent différer. C'est le bon
arbitrage ici : la reproductibilité d'un livrable vient de l'empreinte de
l'image publiée, pas du gel de paquets vulnérables. Pour un besoin de
reproductibilité stricte, on épinglerait l'image de base par digest et on
reconstruirait à chaque mise à jour de sécurité.

---

## 9. SBOM — nomenclature logicielle

Le pipeline produit un **SBOM au format CycloneDX** : l'inventaire de tout ce
que l'application embarque, dépendances transitives comprises.

**À quoi ça sert concrètement.** Le jour où une CVE critique tombe sur une
bibliothèque, la question n'est pas « est-elle dangereuse ? » mais « est-ce que
je l'ai, et où ? ». Sans inventaire, la réponse demande de rescanner tout le
parc. Avec un SBOM par version livrée, c'est une recherche dans un fichier.

**Deux identifiants à connaître :**

- **PURL** (*Package URL*) — identifie un paquet dans l'écosystème qui le
  distribue : `pkg:composer/laravel/framework@10.48.23`. Lisible, sans registre
  central à consulter.
- **CPE** (*Common Platform Enumeration*) — identifiant normalisé utilisé par le
  NVD : `cpe:2.3:a:laravel:framework:10.48.23:*:*:*:*:*:*:*`. Plus ancien, plus
  rigide, mais c'est la clé de jointure avec les bases de vulnérabilités
  publiques.

Trivy émet les deux quand il peut, ce qui permet de croiser le SBOM avec
n'importe quelle source d'avis de sécurité.

**Choix d'implémentation :** le SBOM est généré par le binaire Trivy **déjà
épinglé et vérifié par SHA-256**, et non par une action du Marketplace. Ajouter
une dépendance de chaîne d'approvisionnement pour produire un inventaire de
chaîne d'approvisionnement serait contradictoire.

Le fichier est validé avant publication (JSON correct, `bomFormat` attendu,
au moins un composant) : un SBOM vide passerait sinon pour un succès.

---

## 10. Sécurité du pipeline lui-même

Ces mesures datent de la phase 1 et sont conservées.

- **Actions épinglées par SHA de commit.** Un tag git est modifiable : celui qui
  contrôle le dépôt de l'action peut le déplacer vers un autre code. Un SHA ne
  peut pas être déplacé.
  Ce n'est pas théorique : <https://github.com/aquasecurity/trivy/security/advisories/GHSA-69fq-xp46-6x23>
  (CVE-2026-33634, mars 2026) — 76 des 77 tags de `aquasecurity/trivy-action`
  ont été réécrits vers un voleur d'identifiants. Les pipelines épinglés par SHA
  n'ont pas été affectés ; ceux épinglés sur `@v0.x` l'ont été.
- **Binaires vérifiés par empreinte.** Version figée dans `env:` et `sha256sum -c`
  avant exécution. Trivy est épinglé en **0.69.3**, antérieure à la 0.69.4
  compromise.
- **Permissions minimales.** `contents: read` au niveau du workflow,
  `security-events: write` uniquement dans les jobs qui publient du SARIF. Le
  job SBOM n'a que `contents: read`.

---

## 11. Exceptions datées plutôt que seuil abaissé

La phase 2 a buté sur trois avis HIGH de `laravel/framework` dont les correctifs
n'existent que dans les branches 12.x et 13.x. Laravel 10 étant en fin de vie
depuis le 4 février 2025, aucune montée de version dans la branche ne les corrige.

Trois façons de rendre le pipeline vert, dont deux mauvaises :

| Option | Effet | Retenue |
|---|---|---|
| Abaisser le seuil de blocage à CRITICAL | Masque ces trois avis **et tous les futurs HIGH**, y compris corrigeables | Non |
| Ignorer le paquet `laravel/framework` | Même problème à l'échelle d'un composant | Non |
| Exception datée, avis par avis | Ne masque que ces trois identifiants, et seulement jusqu'au 28/02/2027 | **Oui** |

La troisième est la seule qui conserve la protection. Chaque entrée de
`.trivyignore.yaml` porte une justification et une date ; le registre complet,
avec l'évaluation du risque résiduel, est dans `docs/EXCEPTIONS.md`.

L'essentiel est la date. Une exception sans échéance est une suppression
déguisée : plus personne n'y revient. Avec `expired_at`, Trivy rouvre le sujet
tout seul le 28/02/2027 — un mois après la migration prévue, de sorte qu'un
glissement se signale de lui-même.

`composer audit` a été repositionné en inventaire informatif pour une raison
distincte : il n'a pas de seuil de sévérité et échoue sur le moindre avis LOW.
Garder une barrière qui ne sait pas distinguer un déni de service d'une
dépendance abandonnée, c'est garantir qu'on finira par l'ignorer.

---

## 12. Limites connues

- L'application reste une **démonstration** : pas d'authentification, pas de
  CSRF sur les formulaires, pas de limitation de débit. Le projet porte sur la
  chaîne d'outils, pas sur une application prête pour la production.
- Le scan ZAP est **passif** (`baseline`) et n'interrompt pas le pipeline. Un
  scan actif attaque réellement la cible : trop long pour un CI sur chaque push,
  et à réserver à un environnement dédié.
- `composer audit` et Trivy ne voient que les **vulnérabilités publiées**. Une
  faille logique propre au code n'apparaîtra dans aucune base d'avis — c'est le
  rôle du SAST, et au-delà, de la revue humaine.
- Le SBOM décrit les dépendances **PHP**. Les paquets système de l'image sont
  couverts séparément par `trivy image`.
- Le socle applicatif est **en fin de vie** (Laravel 10, correctifs arrêtés le
  04/02/2025). C'est la limite la plus importante du projet, et la seule qui ne
  se corrige pas par un commit : voir `docs/EXCEPTIONS.md` et la phase 3.
