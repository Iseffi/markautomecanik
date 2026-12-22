# Webmecanik marketing automation pour Dolibarr (MarkAutoMecanik)

*[English version](README.md)*

**MarkAutoMecanik** connecte [Dolibarr ERP & CRM](https://www.dolibarr.org) à
[Webmecanik Automation](https://www.webmecanik.com) (plateforme de marketing automation basée sur Mautic).
Les contacts devenus *mûrs* dans Webmecanik (seuil de points, segment optionnel) sont importés dans
Dolibarr en **leads marketing**, qualifiés par vos équipes, affectés aux commerciaux puis convertis en
tiers, contacts et opportunités. Le statut du lead peut être renvoyé à Webmecanik sous forme de tag
pour boucler la boucle marketing / ventes.

## Fonctionnalités

- **Import des contacts qualifiés** depuis Webmecanik Automation
  - tâche planifiée horaire, incrémentale (contacts modifiés depuis la dernière synchronisation réussie) ;
  - seuil de points et filtre optionnel par segment ;
  - reprise des champs standards (nom, email, téléphone, société, ville, pays, langue, site web),
    des tags UTM et de trois champs personnalisés (message, centres d'intérêt, secteur) ;
  - dédoublonnage par email / identifiant Webmecanik : un lead ouvert est mis à jour au lieu d'être dupliqué,
    un lead clôturé n'est recréé qu'en cas de nouvelle activité, un lead non valide n'est jamais recréé ;
  - **webhook temps réel** optionnel, signé HMAC-SHA256.
- **Qualification** : à traiter → affecté → converti / perdu / non valide / archivé, motif de perte
  obligatoire, notes privées, affectation au commercial (email et événement agenda).
- **Conversion** : liaison à un tiers existant (le commercial affecté y est ajouté), création du tiers,
  du contact et d'une opportunité (projet) préremplis depuis le lead.
- **Boucle fermée** : statut renvoyé à Webmecanik sous forme de tags (`dolibarr-converted`, `dolibarr-lost`…).
- **Relances** : email quotidien aux commerciaux pour les leads en attente au-delà du délai de traitement,
  récapitulatif des leads non affectés en retard à une adresse partagée.
- **RGPD** : anonymisation en un clic (le contact n'est ensuite plus jamais importé) et purge planifiée
  des leads non convertis après la durée de conservation.
- **Widget** de tableau de bord, **statistiques** (par mois, statut, commercial, taux de conversion)
  et **historique des synchronisations**.
- **Dolibarr → Webmecanik** : les contacts Dolibarr (éventuellement limités à certaines catégories) et
  leur tiers sont créés et mis à jour dans Webmecanik via une file d'attente envoyée par une tâche
  planifiée, avec relances ; les contacts désinscrits dans Dolibarr sont marqués *ne pas contacter* ;
  suppression optionnelle. Remplace la synchronisation des contacts du module DoliMautic et reprend ses liaisons.
- **API REST** (`/api/index.php/markautomecanik/leads`) en lecture et création.
- Compatible multi-société, traductions française et anglaise.

## Prérequis

| Composant | Version |
|-----------|---------|
| Dolibarr  | 19.0 ou supérieure (testé avec 19, 21, 22, 23 et 24) |
| PHP       | 7.4 ou supérieure (testé jusqu'à 8.5 ; 7.4 et 8.0 ne sont plus maintenues par PHP, utilisez 8.2 ou plus), extensions `curl`, `json` et `openssl` |
| Base de données | MySQL / MariaDB |
| Webmecanik Automation | API activée (Paramètres > Configuration > Paramètres de l'API) |

## Installation

```sh
cd /chemin/vers/dolibarr/htdocs/custom
git clone https://github.com/iseffi/markautomecanik.git markautomecanik
```

ou déposez l'archive `module_markautomecanik-x.y.z.zip` via *Accueil > Configuration > Modules >
Déployer/installer un module externe*. Le répertoire **doit** s'appeler `markautomecanik`.

Activez ensuite **Webmecanik marketing automation** dans *Accueil > Configuration > Modules* (section CRM).

## Configuration

1. **Dans Webmecanik** : activez l'API ; créez des identifiants OAuth2 (*Paramètres > Identifiants API*,
   recommandé) ou un utilisateur API dédié aux droits limités à *Contacts : voir* (et *modifier* si la
   boucle fermée est activée). Selon la version de Webmecanik, des identifiants OAuth2 *client credentials*
   peuvent ne pas être rattachés à un rôle restreint et donner accès à toute l'API : vérifiez-le avec
   votre administrateur Webmecanik et, à défaut, préférez l'authentification basique avec un utilisateur
   dédié aux droits restreints.
2. **Dans Dolibarr** : renseignez l'URL de l'instance (https uniquement), le mode d'authentification et
   les identifiants, le seuil de points (voir [Périmètre de l'import](#périmètre-de-limport)),
   puis cliquez sur **Tester la connexion** et **Synchroniser maintenant** (fenêtre de 30 jours par
   exemple pour l'import initial).
3. **Tâches planifiées** : activez les tâches « Webmecanik - … » (synchronisation horaire, relances et
   purge RGPD quotidiennes). Elles sont créées désactivées.
4. **Webhook (optionnel)** : cochez *Générer un nouveau secret* (ou collez un secret d'au moins
   32 caractères), activez le webhook, puis déclarez l'URL et le secret affichés dans
   Webmecanik (*Paramètres > Webhooks*), événements « Contact mis à jour » et « Points du contact modifiés ».
5. **Envoi des contacts Dolibarr (optionnel)** : onglet *Dolibarr → Webmecanik* de la configuration.
   Choisissez les contacts à envoyer (catégories et exclusions ; vide = tous les contacts ayant un email),
   activez l'envoi et la tâche planifiée « Webmecanik - send Dolibarr contacts and third parties », puis
   cliquez sur **Mettre en file les contacts absents de Webmecanik** pour le chargement initial. Une valeur
   vide dans Dolibarr n'efface jamais une donnée Webmecanik. L'utilisateur API doit avoir les droits
   *Contacts* et *Sociétés* en lecture, création et modification.
   **Champs complémentaires** : dans le même onglet, associez chaque champ complémentaire des contacts
   et des tiers à un champ Webmecanik (liste chargée depuis l'API, droit *Champs* en lecture requis ;
   sinon saisissez l'alias). Ils sont envoyés avec les champs standard à chaque synchronisation. Formats :
   dates `AAAA-MM-JJ`, dates et heures `AAAA-MM-JJ HH:MM:SS` (UTC), cases à cocher `1`/`0` (toujours
   envoyées), listes sous la forme des clés des options (créez les mêmes valeurs dans le champ liste
   Webmecanik), listes issues d'une table et liens vers un objet sous la forme de leur libellé, textes
   multi-lignes sans HTML. L'email et le nom de la société ne peuvent pas être écrasés par un champ
   complémentaire. Après un changement, cliquez sur **Renvoyer les fiches synchronisées**.
   **Réception (Webmecanik → Dolibarr)** : choisissez le sens de chaque champ associé (envoi, réception ou
   les deux), même si l'envoi est désactivé. Seuls les champs vides dans Dolibarr sont remplis. Les contacts
   déjà présents (liés, ou seuls à avoir le même email) sont complétés quel que soit leur score, ainsi que
   leur tiers s'il est lié à une société Webmecanik ; sinon les valeurs sont conservées sur le lead, puis
   reportées sur le contact et le tiers créés ou liés. Une option de liste inconnue est ignorée. Les listes
   issues d'une table, les liens vers un objet et les prix avec devise ne peuvent pas être reçus. Une
   modification faite uniquement sur la société Webmecanik est reçue quand un de ses contacts est modifié.
   **Depuis DoliMautic** : désactivez DoliMautic (les deux modules ne peuvent pas être actifs ensemble),
   puis activez ce module : la connexion, le périmètre et les exclusions sont repris une fois, et les
   identifiants Webmecanik déjà enregistrés par DoliMautic (extrafields `mautic_contact_id` et
   `mautic_tier_id`) sont réutilisés, sans doublon. Le client OAuth2 doit autoriser le mode *client
   credentials*. Ses correspondances de champs complémentaires sont reprises ; les segments, tags, tags
   commerciaux et correspondances de champs standard ne le sont pas.
6. **Droits** : lecture de ses leads / de tous les leads, qualification, suppression et anonymisation,
   lancement manuel de la synchronisation.

## Périmètre de l'import

Les réglages *Points minimum* et *Alias du segment* déterminent les contacts Webmecanik importés.
Deux configurations types :

| Usage | Points minimum | Alias du segment |
|-------|----------------|------------------|
| Uniquement les leads prêts pour les ventes (par défaut) | votre seuil de lead scoring, par ex. 40 | optionnel |
| Tous les contacts modifiés dans Webmecanik | `0` | vide, ou un segment pour restreindre |

Avec `0`, tous les contacts modifiés dans Webmecanik depuis la dernière synchronisation sont importés,
quel que soit leur score. À savoir :

- cet import va de Webmecanik vers Dolibarr : chaque contact devient un **lead marketing** à traiter,
  pas directement un tiers ou un contact (le statut du lead peut être renvoyé sous forme de tag).
  L'envoi des contacts et tiers Dolibarr vers Webmecanik est un flux distinct et optionnel, voir
  l'étape 5 de la [configuration](#configuration) ;
- les contacts sans email valide (visiteurs anonymes) et ceux dont le score est négatif ne sont
  jamais importés ;
- un lead existant n'est pas écrasé : seuls ses points et sa date de modification sont mis à jour ;
- chaque synchronisation couvre au plus la *fenêtre maximale de synchronisation* (30 jours par défaut,
  jusqu'à 365) et 20 000 contacts. Pour importer une base plus ancienne ou plus volumineuse, augmentez
  la fenêtre et faites l'import initial en plusieurs passes, ou restreignez-le avec un segment.

## Sécurité

Voir [SECURITY.md](SECURITY.md) : secrets chiffrés en base et jamais réaffichés ni journalisés,
HTTPS imposé avec vérification des certificats et refus des redirections, jeton CSRF et droits vérifiés
sur chaque action, visibilité par lead et isolation multi-société, tiers / contacts / projets liés
affichés selon les droits Dolibarr de l'utilisateur, saisies normalisées et affichage échappé, appels
sortants via le proxy Dolibarr vers des adresses publiques uniquement, webhook signé HMAC et limité en
débit, aucune donnée personnelle dans les journaux (sauf au niveau `LOG_DEBUG`, où Dolibarr journalise
toutes les requêtes SQL).

Prérequis du chiffrement des secrets : extension PHP `openssl` et `$dolibarr_main_instance_unique_id`
renseigné dans `conf.php` (fichier à laisser en lecture seule). Sinon Dolibarr stocke les secrets en
clair et la page de configuration affiche une alerte. Les secrets sont supprimés à la désactivation du
module.

## Mise à jour

Après remplacement des fichiers, désactivez puis réactivez le module pour créer les nouvelles tables
(1.1.0 : liste d'exclusion RGPD et verrous d'import ; 1.2.0 : file d'envoi et extrafields des identifiants Webmecanik ; 1.4.0 : champs complémentaires reçus). La désactivation supprime les identifiants
Webmecanik et le secret du webhook : saisissez-les à nouveau dans la configuration.

## Licence

GPL v3 ou ultérieure, voir [COPYING](COPYING).
*Webmecanik* et *Mautic* sont des marques de leurs propriétaires respectifs ; ce projet n'est ni affilié
ni approuvé par Webmecanik ou Dolibarr.
