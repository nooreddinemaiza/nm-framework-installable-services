<?php

declare(strict_types=1);

return new class extends \Core\Database\Schema\Migration {
    public function up(\Core\Database\Schema\SchemaBuilderInterface $schema): void
    {
        if (!$schema->hasTable('quotes')) {
            throw new \RuntimeException('La table quotes doit exister avant la migration 004.');
        }
        if (!$schema->hasColumn('quotes', 'customer_access_token_hash')) {
            $schema->alter('quotes', static function (\Core\Database\Schema\Blueprint $table): void {
                $table->char('customer_access_token_hash', 64)->nullable();
            });
        }
    }

    public function down(\Core\Database\Schema\SchemaBuilderInterface $schema): void
    {
        if ($schema->hasColumn('quotes', 'customer_access_token_hash')) {
            $schema->alter('quotes', static function (\Core\Database\Schema\Blueprint $table): void {
                $table->dropColumn('customer_access_token_hash');
            });
        }
    }
};
