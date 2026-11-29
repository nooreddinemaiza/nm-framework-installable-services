<?php

declare(strict_types=1);

return new class extends \Core\Database\Schema\Migration {
    public function up(\Core\Database\Schema\SchemaBuilderInterface $schema): void
    {
        if (!$schema->hasTable('quote_categories')) {
            throw new \RuntimeException(
                'La table quote_categories doit être créée par la migration 002-quotes-commerce.'
            );
        }
    }

    public function down(\Core\Database\Schema\SchemaBuilderInterface $schema): void
    {
        // The commerce migration owns this table and its rollback.
    }
};
