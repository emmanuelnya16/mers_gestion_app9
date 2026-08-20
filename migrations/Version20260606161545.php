<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260606161545 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE sorties_caisse (id BIGINT AUTO_INCREMENT NOT NULL, motif VARCHAR(255) NOT NULL, montant NUMERIC(10, 2) NOT NULL, date_sortie DATE NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, centre_id BIGINT NOT NULL, declare_par_id BIGINT NOT NULL, INDEX IDX_2799C83F463CD7C3 (centre_id), INDEX IDX_2799C83F8B43E2A (declare_par_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE sorties_caisse ADD CONSTRAINT FK_2799C83F463CD7C3 FOREIGN KEY (centre_id) REFERENCES centres (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE sorties_caisse ADD CONSTRAINT FK_2799C83F8B43E2A FOREIGN KEY (declare_par_id) REFERENCES users (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE sorties_caisse DROP FOREIGN KEY FK_2799C83F463CD7C3');
        $this->addSql('ALTER TABLE sorties_caisse DROP FOREIGN KEY FK_2799C83F8B43E2A');
        $this->addSql('DROP TABLE sorties_caisse');
    }
}
