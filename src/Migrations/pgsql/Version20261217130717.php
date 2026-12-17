<?php

declare(strict_types=1);

namespace Stu\Migrations\Pgsql;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217130717 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Übergibt die Rumpfkonfiguration an Erweiterungen und erhält bestehende Einträge';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            DO $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM stu_rumps_3d_model) THEN
                    DROP TABLE stu_rumps_3d_model;
                END IF;
            END $$;
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('CREATE TABLE IF NOT EXISTS stu_rumps_3d_model (width INT NOT NULL, height INT NOT NULL, rotation INT NOT NULL, rump_id INT NOT NULL, PRIMARY KEY (rump_id))');
        $this->addSql('ALTER TABLE stu_rumps_3d_model DROP CONSTRAINT IF EXISTS fk_e02312a32ee98d4c');
        $this->addSql('ALTER TABLE stu_rumps_3d_model ADD CONSTRAINT fk_e02312a32ee98d4c FOREIGN KEY (rump_id) REFERENCES stu_rump (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
    }
}
