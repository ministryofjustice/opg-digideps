<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version333 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'DDLS-1759';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE client DROP deleted_at');
        $this->addSql('ALTER TABLE client ALTER case_number SET NOT NULL');
        $this->addSql('ALTER TABLE client ALTER case_number TYPE VARCHAR(8)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_C74404553F7E58FD ON client (case_number)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP INDEX UNIQ_C74404553F7E58FD');
        $this->addSql('ALTER TABLE client ADD deleted_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE client ALTER case_number DROP NOT NULL');
        $this->addSql('ALTER TABLE client ALTER case_number TYPE VARCHAR(20)');
    }
}
