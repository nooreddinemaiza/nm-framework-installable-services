<?php

declare(strict_types=1);

namespace NM\Services\Newsletter\Migrations;

use Core\Database\Schema\Blueprint;
use Core\Database\Schema\Migration;
use Core\Database\Schema\SchemaBuilderInterface;

final class CreateNewsletterTables extends Migration
{
    public function up(SchemaBuilderInterface $schema): void
    {
        $schema->create('newsletter_subscribers', function (Blueprint $table): void {
            $table->id()->unsigned();
            $table->string('email_hash', 64)->unique();
            $table->string('email', 254);
            $table->string('first_name', 80)->nullable();
            $table->string('status', 20)->default('pending');
            $table->dateTime('consent_at')->nullable();
            $table->string('consent_ip_hash', 64)->nullable();
            $table->dateTime('confirmed_at')->nullable();
            $table->dateTime('unsubscribed_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->index(['status', 'created_at'], 'newsletter_subscribers_status_created');
        });

        $schema->create('newsletter_tokens', function (Blueprint $table): void {
            $table->id()->unsigned();
            $table->foreignId('subscriber_id')->nullable();
            $table->string('purpose', 20);
            $table->string('token_hash', 64)->unique();
            $table->dateTime('expires_at');
            $table->dateTime('used_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->index(['purpose', 'expires_at'], 'newsletter_tokens_purpose_expiry');
            $table->foreign('subscriber_id')->references('id')->on('newsletter_subscribers')->cascadeOnDelete();
        });

        $schema->create('newsletter_events', function (Blueprint $table): void {
            $table->id()->unsigned();
            $table->foreignId('subscriber_id')->nullable();
            $table->string('email_hash', 64)->nullable();
            $table->string('event_type', 40);
            $table->dateTime('created_at')->nullable();
            $table->index(['event_type', 'created_at'], 'newsletter_events_type_created');
        });

        $schema->create('newsletter_sends', function (Blueprint $table): void {
            $table->id()->unsigned();
            $table->string('subject', 190);
            $table->text('body');
            $table->string('status', 20)->default('draft');
            $table->dateTime('scheduled_at')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->index(['status', 'scheduled_at'], 'newsletter_sends_status_schedule');
        });

        $schema->create('newsletter_rate_limits', function (Blueprint $table): void {
            $table->id()->unsigned();
            $table->string('scope_hash', 64);
            $table->string('action', 30);
            $table->string('window_key', 20);
            $table->unsignedInteger('hits')->default(1);
            $table->dateTime('updated_at')->nullable();
            $table->uniqueCombo(['scope_hash', 'action', 'window_key'], 'newsletter_rate_scope_action_window');
        });
    }

    public function down(SchemaBuilderInterface $schema): void
    {
        foreach ([
            'newsletter_rate_limits',
            'newsletter_sends',
            'newsletter_events',
            'newsletter_tokens',
            'newsletter_subscribers',
        ] as $table) {
            $schema->dropIfExists($table);
        }
    }

    private function timestamps(Blueprint $table): void
    {
        $table->dateTime('created_at')->nullable();
        $table->dateTime('updated_at')->nullable();
    }

    private function thisTimestamps(Blueprint $table): void
    {
        $this->timestamps($table);
    }
}
