<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version331 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'DDLS-1863';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP SEQUENCE note_id_seq CASCADE');
        $this->addSql('ALTER TABLE note DROP CONSTRAINT fk_cfbdfa1419eb6921');
        $this->addSql('ALTER TABLE note DROP CONSTRAINT fk_cfbdfa1465cf370e');
        $this->addSql('ALTER TABLE note DROP CONSTRAINT fk_cfbdfa14de12ab56');
        $this->addSql('DROP TABLE note');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE SEQUENCE note_id_seq INCREMENT BY 1 MINVALUE 1 START 1');
        $this->addSql('CREATE TABLE note (id SERIAL NOT NULL, client_id INT DEFAULT NULL, created_by INT DEFAULT NULL, last_modified_by INT DEFAULT NULL, category VARCHAR(100) DEFAULT NULL, title VARCHAR(150) NOT NULL, content TEXT DEFAULT NULL, created_on TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, last_modified_on TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX ix_note_client_id ON note (client_id)');
        $this->addSql('CREATE INDEX ix_note_created_by ON note (created_by)');
        $this->addSql('CREATE INDEX ix_note_last_modified_by ON note (last_modified_by)');
        $this->addSql('ALTER TABLE note ADD CONSTRAINT fk_cfbdfa1419eb6921 FOREIGN KEY (client_id) REFERENCES client (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE note ADD CONSTRAINT fk_cfbdfa1465cf370e FOREIGN KEY (last_modified_by) REFERENCES dd_user (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE note ADD CONSTRAINT fk_cfbdfa14de12ab56 FOREIGN KEY (created_by) REFERENCES dd_user (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
    }
}
