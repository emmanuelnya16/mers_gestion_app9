<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260616110216 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE vorbereitung (id BIGINT AUTO_INCREMENT NOT NULL, type_participant VARCHAR(20) NOT NULL, nom_externe VARCHAR(150) DEFAULT NULL, centre_provenance VARCHAR(150) DEFAULT NULL, examen VARCHAR(20) NOT NULL, niveau_examen VARCHAR(5) NOT NULL, prix NUMERIC(10, 2) NOT NULL, date_examen DATE DEFAULT NULL, statut VARCHAR(20) NOT NULL, notes LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, centre_id BIGINT NOT NULL, enregistre_par_id BIGINT NOT NULL, etudiant_id BIGINT DEFAULT NULL, INDEX IDX_428FB7A8463CD7C3 (centre_id), INDEX IDX_428FB7A8CB5FDB3E (enregistre_par_id), INDEX IDX_428FB7A8DDEAB1A3 (etudiant_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE vorbereitung ADD CONSTRAINT FK_428FB7A8463CD7C3 FOREIGN KEY (centre_id) REFERENCES centres (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE vorbereitung ADD CONSTRAINT FK_428FB7A8CB5FDB3E FOREIGN KEY (enregistre_par_id) REFERENCES users (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE vorbereitung ADD CONSTRAINT FK_428FB7A8DDEAB1A3 FOREIGN KEY (etudiant_id) REFERENCES etudiants (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE vorbereitung DROP FOREIGN KEY FK_428FB7A8463CD7C3');
        $this->addSql('ALTER TABLE vorbereitung DROP FOREIGN KEY FK_428FB7A8CB5FDB3E');
        $this->addSql('ALTER TABLE vorbereitung DROP FOREIGN KEY FK_428FB7A8DDEAB1A3');
        $this->addSql('DROP TABLE vorbereitung');
    }
}
