# Registre des exceptions de sécurité

Toute vulnérabilité détectée par le pipeline et non corrigée figure ici, avec sa
justification, son responsable et sa date d'expiration. Rien n'est mis en
sourdine en silence.

Mise en œuvre technique : [`.trivyignore.yaml`](../.trivyignore.yaml).

**Dernière revue :** 22 décembre 2026 · **Responsable :** mainteneur du dépôt

---

## EXC-001 — Avis Laravel sans correctif dans la branche 10.x

| | |
|---|---|
| **Statut** | Acceptée, datée |
| **Ouverte le** | 22/12/2026 |
| **Expire le** | **28/02/2027** |
| **Sévérité** | HIGH × 3 (plus une douzaine de MEDIUM de même cause) |
| **Composant** | `laravel/framework` 10.50.5 |
| **Remédiation réelle** | Migration vers Laravel 13 — phase 3, prévue janvier 2027 |

### Avis concernés

| Avis | Intitulé | Corrigé dans |
|---|---|---|
| CVE-2026-142610 | Numeric validation can exhaust resources via extreme exponent input | 12.74.0, 13.44.1 |
| CVE-2026-142612 | Denial of service via crafted JSON request body | 12.74.0, 13.38.0 |
| GHSA-5vg9-5847-vvmq | CRLF injection in the default email validation rule | 12.60.0, 13.10.0 |

### Pourquoi aucun correctif n'est applicable

La colonne « corrigé dans » ne contient que des versions 12.x et 13.x. Il n'existe
aucun correctif en 10.x et il n'en existera jamais : les correctifs de sécurité de
Laravel 10 se sont arrêtés le **4 février 2025**
([politique de support](https://laravel.com/docs/10.x/releases#support-policy)).

Monter en 10.50.5 — la dernière version de la branche — était donc le maximum
atteignable sans changement de version majeure. C'est ce qui a été fait en
phase 2 (VULN-07, correctif de CVE-2024-52301).

Autrement dit, le pipeline ne signale pas une négligence ponctuelle : il signale
que **l'application tourne sur un socle en fin de vie**. C'est le constat utile,
et il est désormais visible plutôt que noyé dans un échec permanent.

### Évaluation du risque résiduel

| Facteur | Appréciation |
|---|---|
| Exposition | Nulle. Application de démonstration, déployée nulle part, README interdisant explicitement la mise en ligne. |
| Données concernées | Aucune. Base SQLite remplie de produits fictifs par un seeder. |
| Surface réelle | L'application n'expose ni point d'entrée JSON, ni formulaire validant une adresse e-mail, ni envoi de courrier — les trois vecteurs visés. |
| Nature des avis | Dénis de service et injection d'en-têtes, pas d'exécution de code ni d'élévation de privilèges. |

**Risque résiduel : faible.**

### Pourquoi accepter plutôt que laisser le pipeline rouge

Une alerte qu'on ne peut pas traiter finit par être ignorée, et ce sont les
alertes suivantes — légitimes, actionnables — qui passent alors inaperçues. Un
pipeline rouge en permanence ne protège personne : il entraîne l'équipe à ne
plus regarder.

L'acceptation datée fait l'inverse : elle rend la dette explicite, lui donne un
responsable et une échéance, et rouvre automatiquement le sujet le 28/02/2027,
quand Trivy cessera d'honorer l'exception et que le pipeline redeviendra rouge.
Cette date est un mois après la migration prévue : si la migration glisse, le
pipeline le signale de lui-même.

### Ce qui n'a pas été fait, et pourquoi

- **Baisser le seuil de blocage à CRITICAL.** Cela aurait masqué ces trois avis
  *et tous les futurs HIGH*, y compris ceux qui seraient corrigeables. On perd
  la protection pour gagner un badge vert.
- **Ignorer le paquet `laravel/framework` en entier.** Même problème à l'échelle
  d'un composant : un futur avis critique sur le framework ne remonterait plus.
- **Supprimer l'étape.** Sans commentaire.

Les exceptions sont donc posées **avis par avis**, chacune avec sa date. Tout
nouvel avis sur `laravel/framework`, y compris dans la branche 10.x, fera
échouer le pipeline tant qu'il n'aura pas été examiné.

---

## Note sur `composer audit`

`composer audit` n'offre pas de seuil de sévérité : il échoue sur le moindre
avis, LOW compris. Il a donc été repositionné en **inventaire informatif**,
publié dans le résumé du job, et ne bloque plus.

La barrière reste Trivy, qui filtre explicitement sur HIGH/CRITICAL sur le même
`composer.lock` et dont les exceptions sont datées ici. On ne perd pas de
couverture sur les sévérités qui déclenchent une action ; on gagne un inventaire
complet et lisible des avis de moindre gravité.

---

## Phase 3 — migration Laravel 13

Ce qu'implique la vraie remédiation, pour mémoire :

- `laravel/framework` 10.x → 13.x ;
- PHP 8.2 → 8.4 (Laravel 13 exige 8.3 minimum) — à répercuter dans le workflow
  et dans le `Dockerfile` ;
- restructuration du squelette introduite par Laravel 11 : nouveau
  `bootstrap/app.php`, suppression de `app/Http/Kernel.php`,
  `app/Console/Kernel.php` et `app/Exceptions/Handler.php`, passage à
  `bootstrap/providers.php` ;
- revalidation complète : construction de l'image, démarrage du conteneur,
  migrations, et les 5 règles Semgrep maison qui doivent toujours remonter
  7 occurrences sur la branche `vulnerable`.

À l'issue de la migration, ce registre doit être **vidé**, pas prolongé.

> Cible 13.x et non 12.x : la branche 12 sort elle-même du support de sécurité
> le 24 février 2027. Migrer vers 12 reviendrait à rouvrir ce registre deux mois
> plus tard.
