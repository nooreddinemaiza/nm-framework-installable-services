<?php

declare(strict_types=1);

return new class extends \Core\Database\Schema\Migration {
    public function up(\Core\Database\Schema\SchemaBuilderInterface $schema): void
    {
        $schema->create('quote_categories', function (\Core\Database\Schema\Blueprint $table): void {
            $table->id();
            $table->string('name', 190);
            $table->string('slug', 190)->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(\Core\Database\Schema\SchemaBuilderInterface $schema): void
    {
        $schema->dropIfExists('quote_categories');
    }
};