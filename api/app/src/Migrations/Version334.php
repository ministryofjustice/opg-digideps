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
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE report ADD previous_prof_fees_estimate_given VARCHAR(3) DEFAULT NULL');
    }
}
