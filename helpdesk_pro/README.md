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

## Structure
`app/` contient le bootstrap et les modèles, `config/` la configuration, `public/` le point d'entrée et les assets, `database/` le schéma MySQL.

## Fonctionnalités professionnelles
- Affectation, prise en charge et transfert des tickets
- Soft delete et corbeille
- Pièces jointes privées validées
- Commentaires publics et notes internes
- Notifications
- Historique détaillé et journal d'activité
- Profil employé, désactivation des comptes et exports CSV

## Migration
Après mise à jour, lancer :

```powershell
C:\xampp\php\php.exe C:\xampp\htdocs\helpdesk_pro\tests\migration_professional.php
```
