<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260615222036 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE notifications (id BIGINT AUTO_INCREMENT NOT NULL, type VARCHAR(30) NOT NULL, titre VARCHAR(150) NOT NULL, message LONGTEXT NOT NULL, est_lue TINYINT NOT NULL, est_traitee TINYINT NOT NULL, created_at DATETIME NOT NULL, destinataire_id BIGINT NOT NULL, etudiant_id BIGINT DEFAULT NULL, salle_id BIGINT DEFAULT NULL, centre_id BIGINT DEFAULT NULL, INDEX IDX_6000B0D3A4F84F6E (destinataire_id), INDEX IDX_6000B0D3DDEAB1A3 (etudiant_id), INDEX IDX_6000B0D3DC304035 (salle_id), INDEX IDX_6000B0D3463CD7C3 (centre_id), INDEX idx_notif_destinataire_lu (destinataire_id, est_lue), INDEX idx_notif_created_at (created_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE notifications ADD CONSTRAINT FK_6000B0D3A4F84F6E FOREIGN KEY (destinataire_id) REFERENCES users (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE notifications ADD CONSTRAINT FK_6000B0D3DDEAB1A3 FOREIGN KEY (etudiant_id) REFERENCES etudiants (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE notifications ADD CONSTRAINT FK_6000B0D3DC304035 FOREIGN KEY (salle_id) REFERENCES salles (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE notifications ADD CONSTRAINT FK_6000B0D3463CD7C3 FOREIGN KEY (centre_id) REFERENCES centres (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE notifications DROP FOREIGN KEY FK_6000B0D3A4F84F6E');
        $this->addSql('ALTER TABLE notifications DROP FOREIGN KEY FK_6000B0D3DDEAB1A3');
        $this->addSql('ALTER TABLE notifications DROP FOREIGN KEY FK_6000B0D3DC304035');
        $this->addSql('ALTER TABLE notifications DROP FOREIGN KEY FK_6000B0D3463CD7C3');
        $this->addSql('DROP TABLE notifications');
    }
}
