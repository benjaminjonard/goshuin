<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130185433 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Let a goshuincho carry a gallery of ordered, labelled photographs, private to its collector.';
    }

    public function up(Schema $schema): void
    {
        $this->skipIf(!$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform, 'Migration can only be executed safely on \'postgresql\'.');

        $this->addSql('CREATE TABLE gos_goshuincho_photo (id CHAR(36) NOT NULL, position INT NOT NULL, label VARCHAR(255) DEFAULT NULL, image VARCHAR(255) NOT NULL, image_mini VARCHAR(255) DEFAULT NULL, image_card VARCHAR(255) DEFAULT NULL, image_full VARCHAR(255) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, owner_id CHAR(36) NOT NULL, goshuincho_id CHAR(36) NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX un_goshuincho_photo_position ON gos_goshuincho_photo (goshuincho_id, position)');
        $this->addSql('CREATE INDEX IDX_3A00B2787E3C61F9 ON gos_goshuincho_photo (owner_id)');
        $this->addSql('CREATE INDEX IDX_3A00B278F0BCA936 ON gos_goshuincho_photo (goshuincho_id)');
        $this->addSql('ALTER TABLE gos_goshuincho_photo ADD CONSTRAINT FK_3A00B2787E3C61F9 FOREIGN KEY (owner_id) REFERENCES gos_user (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE gos_goshuincho_photo ADD CONSTRAINT FK_3A00B278F0BCA936 FOREIGN KEY (goshuincho_id) REFERENCES gos_goshuincho (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->skipIf(true, 'Always move forward.');
    }
}
