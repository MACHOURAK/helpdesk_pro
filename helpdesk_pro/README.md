# HelpDesk Pro

Application web PHP 8.2/MySQL 8 de gestion des tickets d'assistance, conçue pour un projet BTS SIO SLAM.

## Installation XAMPP
1. Copier le projet dans `C:\xampp\htdocs\helpdesk_pro`.
2. Démarrer Apache et MySQL.
3. Importer `database/schema.sql` dans phpMyAdmin.
4. Vérifier les constantes de connexion dans `config/config.php`.
5. Ouvrir `http://localhost/helpdesk_pro/public/`.

Les comptes de démonstration utilisent le mot de passe `password` :
- `admin@helpdesk.local` (administrateur)
- `tech@helpdesk.local` (technicien)
- `employee@helpdesk.local` (employé)

## Vérification

Depuis un terminal PHP, lancer `php tests/smoke.php`. Le test vérifie la présence des composants principaux et des protections d'authentification, de session et CSRF. Les tests fonctionnels nécessitent ensuite Apache, PHP et MySQL actifs dans XAMPP.

Le test d’intégration `php tests/support_features_test.php` vérifie les statistiques, les interventions et les permissions du journal des appels dans une transaction annulée. Exécuter ce test avec une base de test configurée dans `config/config.php`, et non sur une base de production.

## Structure
`app/` contient le bootstrap et les modèles, `config/` la configuration, `public/` le point d'entrée et les assets, `database/` le schéma MySQL.

## Fonctionnalités professionnelles
- Affectation, prise en charge et transfert des tickets
- Soft delete et corbeille
- Suppression définitive des tickets depuis la corbeille et suppression de comptes sans dépendances métier
- Pièces jointes privées validées
- Commentaires publics et notes internes
- Notifications
- Historique détaillé et journal d'activité
- Profil employé, désactivation des comptes et exports CSV
- Comptes rendus d'intervention des techniciens et journal des appels

## Migration
Après mise à jour, lancer :

```powershell
C:\xampp\php\php.exe C:\xampp\htdocs\helpdesk_pro\tests\migration_professional.php
```

Pour ajouter l'historique des interventions et le journal des appels à une base existante, importer `database/migration_support_history.sql` dans phpMyAdmin après avoir sélectionné la base `helpdesk_pro`. Pour une installation neuve, ces tables sont également définies dans `database/schema.sql`.

Les interventions sont saisies par les techniciens depuis un ticket auquel ils ont accès. Les appels et les historiques globaux sont réservés aux techniciens et administrateurs; les appels associés à un ticket sont filtrés selon les droits d'accès à ce ticket. Le tableau de bord filtre ses statistiques par dates. Le statut `annule` est présenté séparément et n'est pas compté dans le taux de résolution, qui porte sur les tickets au statut `resolu`.

## Parc informatique
Le module de parc utilise `assets`, `asset_history` et `ticket_assets` pour gérer les équipements, leur historique et leur association aux tickets. Il reste géré par l'administrateur; les attributions aux employés sont conservées en base, mais la page « Mon matériel » de l'espace employé a été retirée. La consultation du catalogue, les suggestions d'articles et le signalement de matériel depuis l'espace technicien ont été retirés. Pour une base existante, `database/migration_asset_management.sql` crée ces tables sans modifier ni supprimer les tables et données existantes. Vérifier une sauvegarde récente et appliquer cette migration uniquement après validation avant d'utiliser le module. Une installation neuve peut importer `database/schema.sql`.

Les demandes de création de ticket soumises à approbation et leur historique, ainsi que les événements de connexion/déconnexion, sont définis de façon additive dans `database/migration_approvals_security.sql`. Cette migration ajoute aussi la colonne nullable `notifications.approval_request_id`. Pour une installation neuve, ces objets figurent dans `database/schema.sql`. Ne pas importer la migration sur une base en service sans sauvegarde et autorisation.

Les employés peuvent envoyer, consulter et annuler leurs demandes en attente. Un administrateur peut filtrer les demandes, les approuver, puis choisir de créer un ticket associé, ou les rejeter avec un commentaire obligatoire. La création du ticket est distincte de l'approbation et protégée contre les doublons. La page Sécurité rapproche le journal `activity_log` existant des seuls événements de connexion/déconnexion et signale les adresses IP avec au moins cinq échecs en quinze minutes; cette détection n'entraîne aucun verrouillage automatique.

Les numéros de série et d'inventaire sont uniques lorsqu'ils sont renseignés. Les équipements archivés sont conservés dans le parc et ne peuvent pas être supprimés depuis l'application.

## Espace technicien
Les techniciens et administrateurs disposent de listes distinctes « Tous les tickets » et « Mes tickets ». La liste personnelle est filtrée côté serveur sur l’identifiant du compte connecté. Le suivi chronométré et la saisie des durées de travail ont été retirés de l’application; les tables et colonnes historiques correspondantes sont conservées dans le schéma et aucune migration SQL n’est requise. Les comptes rendus restent disponibles sans durée affichée; leur colonne `duration_minutes`, encore obligatoire dans le schéma, reçoit 0 pour les nouveaux comptes rendus et les valeurs historiques restent conservées en base.

La messagerie privée entre techniciens a été retirée de l'espace technicien. Le fichier `database/migration_technician_messaging.sql` est conservé pour préserver les bases existantes; il n'est pas nécessaire pour utiliser l'application actuelle et aucune table ni donnée de messagerie n'est supprimée.
