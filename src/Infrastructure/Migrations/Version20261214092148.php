<?php

declare(strict_types=1);

namespace App\Infrastructure\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214092148 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store the edition language separately from publication status and title alias language.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE edition ADD language_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE edition ADD CONSTRAINT FK_A891181F82F1BAF4 FOREIGN KEY (language_id) REFERENCES language (id)');
        $this->addSql('CREATE INDEX IDX_A891181F82F1BAF4 ON edition (language_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE edition DROP FOREIGN KEY FK_A891181F82F1BAF4');
        $this->addSql('DROP INDEX IDX_A891181F82F1BAF4 ON edition');
        $this->addSql('ALTER TABLE edition DROP language_id');
    }
}
