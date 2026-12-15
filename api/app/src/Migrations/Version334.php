<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version334 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'DDLS-1776';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE report DROP previous_prof_fees_estimate_given');
        $this->addSql('ALTER TABLE client DROP CONSTRAINT fk_c74404559e6b1585');
        $this->addSql('DROP INDEX idx_c74404559e6b1585');
        $this->addSql('ALTER TABLE client DROP organisation_id');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE report ADD previous_prof_fees_estimate_given VARCHAR(3) DEFAULT NULL');
        $this->addSql('ALTER TABLE client ADD organisation_id INT DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_c74404559e6b1585 ON client (organisation_id)');
        $this->addSql('ALTER TABLE client ADD CONSTRAINT fk_c74404559e6b1585 FOREIGN KEY (organisation_id) REFERENCES organisation (id) NOT DEFERRABLE INITIALLY IMMEDIATE');

    }
}
