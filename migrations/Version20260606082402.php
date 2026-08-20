<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260606082402 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE etudiants (id BIGINT AUTO_INCREMENT NOT NULL, nom VARCHAR(150) NOT NULL, date_naissance DATE NOT NULL, telephone VARCHAR(20) NOT NULL, email VARCHAR(150) DEFAULT NULL, nom_representant VARCHAR(150) DEFAULT NULL, telephone_representant VARCHAR(20) NOT NULL, montant_niveau NUMERIC(10, 2) NOT NULL, has_reduction TINYINT NOT NULL, montant_reduction NUMERIC(10, 2) NOT NULL, montant_net NUMERIC(10, 2) NOT NULL, montant_avance NUMERIC(10, 2) NOT NULL, montant_restant NUMERIC(10, 2) NOT NULL, methode_paiement VARCHAR(30) NOT NULL, nombre_tranches SMALLINT NOT NULL, statut_paiement VARCHAR(20) NOT NULL, est_vorbereitung TINYINT NOT NULL, statut VARCHAR(20) NOT NULL, date_inscription DATE NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, centre_id BIGINT NOT NULL, niveau_id BIGINT NOT NULL, salle_id BIGINT DEFAULT NULL, INDEX IDX_227C02EB463CD7C3 (centre_id), INDEX IDX_227C02EBB3E9C81 (niveau_id), INDEX IDX_227C02EBDC304035 (salle_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE historique_niveaux (id BIGINT AUTO_INCREMENT NOT NULL, motif VARCHAR(30) NOT NULL, notes LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, etudiant_id BIGINT NOT NULL, ancien_niveau_id BIGINT NOT NULL, nouveau_niveau_id BIGINT NOT NULL, enregistre_par_id BIGINT NOT NULL, INDEX IDX_34E32EDFDDEAB1A3 (etudiant_id), INDEX IDX_34E32EDFBA7E835D (ancien_niveau_id), INDEX IDX_34E32EDFE185CA3D (nouveau_niveau_id), INDEX IDX_34E32EDFCB5FDB3E (enregistre_par_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE niveaux (id BIGINT AUTO_INCREMENT NOT NULL, code VARCHAR(5) NOT NULL, libelle VARCHAR(100) NOT NULL, montant NUMERIC(10, 2) NOT NULL, duree VARCHAR(50) NOT NULL, description LONGTEXT DEFAULT NULL, statut VARCHAR(20) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE INDEX UNIQ_56F771A077153098 (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE paiements (id BIGINT AUTO_INCREMENT NOT NULL, montant NUMERIC(10, 2) NOT NULL, methode_paiement VARCHAR(30) NOT NULL, reference_paiement VARCHAR(100) DEFAULT NULL, numero_cheque VARCHAR(100) DEFAULT NULL, notes LONGTEXT DEFAULT NULL, date_versement DATE NOT NULL, created_at DATETIME NOT NULL, etudiant_id BIGINT NOT NULL, enregistre_par_id BIGINT NOT NULL, INDEX IDX_E1B02E12DDEAB1A3 (etudiant_id), INDEX IDX_E1B02E12CB5FDB3E (enregistre_par_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE presences (id BIGINT AUTO_INCREMENT NOT NULL, date_seance DATE NOT NULL, statut VARCHAR(20) NOT NULL, heure_arrivee TIME DEFAULT NULL, motif_absence VARCHAR(150) DEFAULT NULL, justifie TINYINT NOT NULL, created_at DATETIME NOT NULL, etudiant_id BIGINT NOT NULL, salle_id BIGINT NOT NULL, enregistre_par_id BIGINT NOT NULL, INDEX IDX_BDDBEFABDDEAB1A3 (etudiant_id), INDEX IDX_BDDBEFABDC304035 (salle_id), INDEX IDX_BDDBEFABCB5FDB3E (enregistre_par_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE salles (id BIGINT AUTO_INCREMENT NOT NULL, nom VARCHAR(100) NOT NULL, capacite_max SMALLINT NOT NULL, jours_cours VARCHAR(100) DEFAULT NULL, heure_debut TIME DEFAULT NULL, heure_fin TIME DEFAULT NULL, description LONGTEXT DEFAULT NULL, statut VARCHAR(20) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, centre_id BIGINT NOT NULL, INDEX IDX_799D45AA463CD7C3 (centre_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE etudiants ADD CONSTRAINT FK_227C02EB463CD7C3 FOREIGN KEY (centre_id) REFERENCES centres (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE etudiants ADD CONSTRAINT FK_227C02EBB3E9C81 FOREIGN KEY (niveau_id) REFERENCES niveaux (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE etudiants ADD CONSTRAINT FK_227C02EBDC304035 FOREIGN KEY (salle_id) REFERENCES salles (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE historique_niveaux ADD CONSTRAINT FK_34E32EDFDDEAB1A3 FOREIGN KEY (etudiant_id) REFERENCES etudiants (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE historique_niveaux ADD CONSTRAINT FK_34E32EDFBA7E835D FOREIGN KEY (ancien_niveau_id) REFERENCES niveaux (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE historique_niveaux ADD CONSTRAINT FK_34E32EDFE185CA3D FOREIGN KEY (nouveau_niveau_id) REFERENCES niveaux (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE historique_niveaux ADD CONSTRAINT FK_34E32EDFCB5FDB3E FOREIGN KEY (enregistre_par_id) REFERENCES users (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE paiements ADD CONSTRAINT FK_E1B02E12DDEAB1A3 FOREIGN KEY (etudiant_id) REFERENCES etudiants (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE paiements ADD CONSTRAINT FK_E1B02E12CB5FDB3E FOREIGN KEY (enregistre_par_id) REFERENCES users (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE presences ADD CONSTRAINT FK_BDDBEFABDDEAB1A3 FOREIGN KEY (etudiant_id) REFERENCES etudiants (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE presences ADD CONSTRAINT FK_BDDBEFABDC304035 FOREIGN KEY (salle_id) REFERENCES salles (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE presences ADD CONSTRAINT FK_BDDBEFABCB5FDB3E FOREIGN KEY (enregistre_par_id) REFERENCES users (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE salles ADD CONSTRAINT FK_799D45AA463CD7C3 FOREIGN KEY (centre_id) REFERENCES centres (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE etudiants DROP FOREIGN KEY FK_227C02EB463CD7C3');
        $this->addSql('ALTER TABLE etudiants DROP FOREIGN KEY FK_227C02EBB3E9C81');
        $this->addSql('ALTER TABLE etudiants DROP FOREIGN KEY FK_227C02EBDC304035');
        $this->addSql('ALTER TABLE historique_niveaux DROP FOREIGN KEY FK_34E32EDFDDEAB1A3');
        $this->addSql('ALTER TABLE historique_niveaux DROP FOREIGN KEY FK_34E32EDFBA7E835D');
        $this->addSql('ALTER TABLE historique_niveaux DROP FOREIGN KEY FK_34E32EDFE185CA3D');
        $this->addSql('ALTER TABLE historique_niveaux DROP FOREIGN KEY FK_34E32EDFCB5FDB3E');
        $this->addSql('ALTER TABLE paiements DROP FOREIGN KEY FK_E1B02E12DDEAB1A3');
        $this->addSql('ALTER TABLE paiements DROP FOREIGN KEY FK_E1B02E12CB5FDB3E');
        $this->addSql('ALTER TABLE presences DROP FOREIGN KEY FK_BDDBEFABDDEAB1A3');
        $this->addSql('ALTER TABLE presences DROP FOREIGN KEY FK_BDDBEFABDC304035');
        $this->addSql('ALTER TABLE presences DROP FOREIGN KEY FK_BDDBEFABCB5FDB3E');
        $this->addSql('ALTER TABLE salles DROP FOREIGN KEY FK_799D45AA463CD7C3');
        $this->addSql('DROP TABLE etudiants');
        $this->addSql('DROP TABLE historique_niveaux');
        $this->addSql('DROP TABLE niveaux');
        $this->addSql('DROP TABLE paiements');
        $this->addSql('DROP TABLE presences');
        $this->addSql('DROP TABLE salles');
    }
}
