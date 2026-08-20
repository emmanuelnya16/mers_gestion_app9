# Système de Pointage des Secrétaires

## Contexte

Le projet est une API Symfony (backend) gérant des centres de formation. Il existe déjà un système de présence pour les **étudiants** (`Presence` entity + `PresenceController`). On veut maintenant créer un système équivalent mais pour les **secrétaires** (role `centre`), qui leur permet de pointer leur arrivée et leur départ chaque jour de la semaine (Lundi → Samedi), et permettre à l'admin de consulter ces pointages.

---

## Structure de la table proposée : `pointages_secretaires`

Une nouvelle entité **`PointageSecretaire`** dédiée, séparée de la table `presences` (qui est pour les étudiants).

```sql
CREATE TABLE pointages_secretaires (
    id            BIGINT PRIMARY KEY AUTO_INCREMENT,
    secretaire_id BIGINT NOT NULL,           -- FK → users.id (role = 'centre')
    centre_id     BIGINT NOT NULL,           -- FK → centres.id (dénormalisé pour filtres rapides)
    date_pointage DATE NOT NULL,             -- date du jour (ex: 2026-08-20)
    heure_arrivee DATETIME NULL,             -- timestamp exact du clic "Arrivée"
    heure_depart  DATETIME NULL,             -- timestamp exact du clic "Départ"
    statut        VARCHAR(20) DEFAULT 'en_cours', -- 'en_cours' | 'complet' | 'absent'
    note          VARCHAR(255) NULL,         -- motif d'absence ou commentaire
    created_at    DATETIME_IMMUTABLE NOT NULL,
    updated_at    DATETIME_IMMUTABLE NOT NULL,

    UNIQUE KEY uq_pointage_secretaire_date (secretaire_id, date_pointage)
);
```

### Pourquoi cette structure ?
- **Contrainte UNIQUE** sur `(secretaire_id, date_pointage)` → 1 seul pointage par secrétaire par jour
- **`heure_arrivee` et `heure_depart` sont des DATETIME** (pas TIME) → on capture la date+heure exacte du clic pour un audit précis
- **`statut`** → `en_cours` (arrivée pointée, pas encore parti), `complet` (arrivée + départ), `absent` (admin marque absent)
- **`centre_id` dénormalisé** → évite les jointures coûteuses pour les rapports admin

---

## Flux métier

### Vue secrétaire — "Ma Présence"
1. La secrétaire se connecte
2. Elle voit la semaine courante (Lun → Sam) avec son état de pointage pour chaque jour
3. Pour le **jour courant** :
   - Si pas encore pointé : bouton **"Arriver"** → crée l'enregistrement avec `heure_arrivee = now()`
   - Si arrivée pointée : bouton **"Partir"** → met à jour `heure_depart = now()` + `statut = 'complet'`
   - Si départ pointé : affichage lecture seule (journée complète)
4. Pour les jours passés : affichage lecture seule des heures

### Vue admin — "Présences Secrétaires"
- Voir tous les pointages par centre, par secrétaire, par semaine
- Pouvoir marquer une journée comme "absent" avec un motif
- Statistiques (nombre de jours présents, heures moyennes d'arrivée)

---

## Fichiers à créer / modifier

### [NEW] `src/Entity/PointageSecretaire.php`
Nouvelle entité Doctrine avec tous les champs décrits ci-dessus.

### [NEW] `src/Repository/PointageSecretaireRepository.php`
Repository avec méthodes utilitaires :
- `findSemaineBySecretaire(User $user, \DateTime $lundi)` → grille semaine
- `findByCentreAndSemaine(Centre $centre, \DateTime $lundi)` → vue admin

### [NEW] `src/Controller/Centre/PointageController.php`
Endpoints côté secrétaire :
- `GET /api/centre/pointage/semaine` → grille de la semaine courante (ou une semaine donnée)
- `POST /api/centre/pointage/arrivee` → pointer l'arrivée (crée ou valide)
- `POST /api/centre/pointage/depart` → pointer le départ

### [NEW] `src/Controller/Admin/PointageController.php`
Endpoints côté admin :
- `GET /api/admin/pointages?centreId=&semaine=` → tous les pointages d'un centre pour une semaine
- `PATCH /api/admin/pointages/{id}/absent` → marquer absent avec motif

### [NEW] `migrations/VersionXXXXXXX.php`
Migration Doctrine pour créer la table `pointages_secretaires`.

---

## Open Questions

> [!IMPORTANT]
> **Délimitation des horaires** : Voulez-vous bloquer le pointage d'arrivée après une certaine heure (ex: après 12h on est considéré absent) ? Ou la secrétaire peut pointer à n'importe quelle heure ?

> [!IMPORTANT]
> **Qui peut pointer ?** Seuls les `User` avec `role = 'centre'` peuvent accéder à "Ma Présence" ? Ou aussi les admins s'ils veulent pointer pour quelqu'un (correction manuelle) ?

> [!IMPORTANT]
> **Correction** : Est-ce que la secrétaire peut modifier son heure d'arrivée après avoir cliqué ? Ou c'est figé une fois enregistré ?

> [!NOTE]
> Le rôle `secretaire` n'existe pas encore dans la table `users` (on a `admin` et `centre`). Je suppose que le rôle `centre` correspond aux secrétaires de centre. Si tu veux un rôle distinct `secretaire`, il faudra l'ajouter.

---

## Plan d'exécution

1. **Créer l'entité** `PointageSecretaire` avec la contrainte unique
2. **Créer le repository** avec les méthodes de requête
3. **Générer et exécuter la migration** Doctrine
4. **Créer le controller secrétaire** (arrivée / départ / semaine)
5. **Créer le controller admin** (lecture + marquage absent)
6. **Sécuriser les routes** (ROLE_CENTRE pour les endpoints secrétaire, ROLE_ADMIN pour les endpoints admin)

---

## Vérification

- Migration exécutée sans erreur
- `POST /api/centre/pointage/arrivee` crée un enregistrement avec l'heure exacte
- `POST /api/centre/pointage/arrivee` une 2ème fois le même jour → retourne une erreur (déjà pointé)
- `POST /api/centre/pointage/depart` avant arrivée → erreur
- `GET /api/centre/pointage/semaine` retourne bien la grille Lun–Sam
- `GET /api/admin/pointages?centreId=1` accessible uniquement admin
