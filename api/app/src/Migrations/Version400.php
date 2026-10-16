<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version400 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE SEQUENCE staging.deputyship_ingest_id_seq INCREMENT BY 1 MINVALUE 1 START 1');
        $this->addSql('CREATE TABLE staging.court_order_kind_transition (order_id INT NOT NULL, old_kind VARCHAR(6) NOT NULL, new_kind VARCHAR(6) NOT NULL, PRIMARY KEY(order_id))');
        $this->addSql('CREATE TABLE staging.court_order_sibling_transition (order_id INT NOT NULL, old_sibling_id INT DEFAULT NULL, new_sibling_id INT DEFAULT NULL, PRIMARY KEY(order_id))');
        $this->addSql('CREATE TABLE staging.deputyship_ingest (id INT NOT NULL, order_uid VARCHAR(30) NOT NULL, deputy_uid VARCHAR(30) NOT NULL, order_type VARCHAR(3) NOT NULL, order_made_date DATE NOT NULL, order_active BOOLEAN NOT NULL, case_number VARCHAR(20) NOT NULL, client_active BOOLEAN NOT NULL, deputy_active BOOLEAN NOT NULL, report_type VARCHAR(6) NOT NULL, PRIMARY KEY(id))');
        $this->addSql('COMMENT ON COLUMN staging.deputyship_ingest.order_made_date IS \'(DC2Type:date_immutable)\'');
        $this->addSql('CREATE TABLE staging.sirius_court_order (court_order_uid VARCHAR(30) NOT NULL, case_number VARCHAR(10) NOT NULL, court_order_type VARCHAR(3) NOT NULL, report_type VARCHAR(6) NOT NULL, court_order_made_date DATE NOT NULL, order_active BOOLEAN NOT NULL, local_id INT DEFAULT NULL, PRIMARY KEY(court_order_uid))');
        $this->addSql('COMMENT ON COLUMN staging.sirius_court_order.court_order_made_date IS \'(DC2Type:date_immutable)\'');
        $this->addSql('ALTER TABLE court_order ADD deputy_type VARCHAR(3) NOT NULL');
        $this->addSql('ALTER TABLE report ADD sub_type VARCHAR(6) NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP SEQUENCE staging.deputyship_ingest_id_seq CASCADE');
        $this->addSql('DROP TABLE staging.court_order_kind_transition');
        $this->addSql('DROP TABLE staging.court_order_sibling_transition');
        $this->addSql('DROP TABLE staging.deputyship_ingest');
        $this->addSql('DROP TABLE staging.sirius_court_order');
        $this->addSql('ALTER TABLE report DROP sub_type');
        $this->addSql('ALTER TABLE court_order DROP deputy_type');
    }
}
