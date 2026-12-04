<?php

declare(strict_types=1);

namespace NM\Services\Newsletter\Migrations;

use Core\Database\Schema\Blueprint;
use Core\Database\Schema\Migration;
use Core\Database\Schema\SchemaBuilderInterface;

final class AddNewsletterCategories extends Migration
{
    public function up(SchemaBuilderInterface $schema): void
    {
        if (!$schema->hasTable('newsletter_categories')) {
            $schema->create('newsletter_categories', static function (Blueprint $table): void {
                $table->id()->unsigned();
                $table->string('name', 60)->unique();
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
            });
        }

        if ($schema->hasTable('newsletter_subscribers')
            && !$schema->hasColumn('newsletter_subscribers', 'category_id')) {
            $schema->alter('newsletter_subscribers', add: static function (Blueprint $table): void {
                $table->integer('category_id')->nullable();
            });
        }

        if ($schema->hasTable('newsletter_subscribers')
            && !$schema->hasColumn('newsletter_subscribers', 'activated_at')) {
            $schema->alter('newsletter_subscribers', add: static function (Blueprint $table): void {
                $table->dateTime('activated_at')->nullable();
            });
        }
    }

    public function down(SchemaBuilderInterface $schema): void
    {
        if ($schema->hasTable('newsletter_subscribers')) {
            $drop = [];
            foreach (['category_id', 'activated_at'] as $column) {
                if ($schema->hasColumn('newsletter_subscribers', $column)) {
                    $drop[] = $column;
                }
            }
            if ($drop !== []) {
                $schema->alter('newsletter_subscribers', drop: static function (Blueprint $table) use ($drop): void {
                    $table->dropColumn(...$drop);
                });
            }
        }
        $schema->dropIfExists('newsletter_categories');
    }
}
