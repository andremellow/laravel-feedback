<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feedback_recipients', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_code')->unique();
            $table->string('subject_id')->nullable()->unique();
            $table->char('address_hash', 64)->index();
            $table->string('locale', 12)->nullable();
            $table->timestamps();
        });

        Schema::create('feedback_suppressions', function (Blueprint $table) {
            $table->id();
            $table->char('address_hash', 64)->unique();
            $table->string('reason', 32);
            $table->timestamps();
        });

        Schema::create('feedback_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64);
            $table->string('channel', 16);
            $table->string('purpose')->nullable();
            $table->string('locale', 12);
            $table->timestamps();
            $table->unique(['key', 'locale']);
        });

        Schema::create('feedback_template_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('template_id')->constrained('feedback_templates')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('subject');
            $table->text('body');
            $table->string('status', 16)->index();
            $table->string('published_by')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['template_id', 'version']);
        });

        Schema::create('feedback_conversations', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_code')->unique();
            $table->foreignId('recipient_id')->index()->constrained('feedback_recipients')->restrictOnDelete();
            $table->string('segment_key', 64)->index();
            $table->string('reply_token', 64)->unique();
            $table->string('status', 24)->index();
            $table->unsignedBigInteger('last_inbound_id')->nullable();
            $table->json('report_attributes')->nullable();
            $table->timestamps();
        });

        Schema::create('feedback_inbound_messages', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_code')->unique();
            $table->foreignId('conversation_id')->nullable()->constrained('feedback_conversations')->restrictOnDelete();
            $table->string('provider_email_id')->unique();
            $table->char('from_hash', 64)->nullable();
            $table->text('raw_text')->nullable();
            $table->text('filtered_text')->nullable();
            $table->unsignedInteger('attachment_count')->default(0);
            $table->string('status', 24)->index();
            $table->string('hold_reason', 40)->nullable();
            $table->timestamp('received_at')->index();
            $table->timestamps();
            $table->index(['conversation_id', 'received_at']);
        });

        Schema::create('feedback_reply_drafts', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_code')->unique();
            $table->foreignId('conversation_id')->index()->constrained('feedback_conversations')->restrictOnDelete();
            $table->foreignId('based_on_inbound_id')->nullable()->index()->constrained('feedback_inbound_messages')->restrictOnDelete();
            $table->text('body')->nullable();
            $table->char('body_hash', 64);
            $table->string('author_type', 16);
            $table->string('author_ref')->nullable();
            $table->string('status', 16)->index();
            $table->timestamps();
        });

        Schema::create('feedback_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('draft_id')->index()->constrained('feedback_reply_drafts')->restrictOnDelete();
            $table->char('body_hash', 64);
            $table->string('approved_by');
            $table->timestamp('approved_at');
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('feedback_outbound_messages', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_code')->unique();
            $table->foreignId('conversation_id')->index()->constrained('feedback_conversations')->restrictOnDelete();
            $table->string('kind', 16);
            $table->string('channel', 16);
            $table->foreignId('template_version_id')->nullable()->index()->constrained('feedback_template_versions')->restrictOnDelete();
            $table->foreignId('draft_id')->nullable()->index()->constrained('feedback_reply_drafts')->restrictOnDelete();
            $table->string('subject');
            $table->text('body')->nullable();
            $table->char('body_hash', 64);
            $table->string('status', 16);
            $table->string('dedupe_key')->unique();
            $table->string('address_guard')->nullable()->unique();
            $table->string('provider_message_id')->nullable()->unique();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('sent_at')->nullable()->index();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('bounced_at')->nullable();
            $table->string('failure_code', 64)->nullable();
            $table->timestamps();
            $table->index(['status', 'claimed_at']);
        });

        Schema::create('feedback_access_tokens', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name');
            $table->char('token_hash', 64)->unique();
            $table->string('scope', 16);
            $table->string('admin_id');
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('feedback_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider_event_id')->unique();
            $table->string('type', 64);
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('feedback_quota_counters', function (Blueprint $table) {
            $table->id();
            $table->string('period', 10);
            $table->string('kind', 16);
            $table->unsignedInteger('count')->default(0);
            $table->timestamps();
            $table->unique(['period', 'kind']);
        });

        Schema::create('feedback_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->boolean('sending_enabled')->default(false);
            $table->timestamp('enabled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('feedback_audit_events', function (Blueprint $table) {
            $table->id();
            $table->string('actor_type', 16);
            $table->string('actor_ref')->nullable();
            $table->string('action', 40)->index();
            $table->string('subject_code', 64)->nullable()->index();
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['audit_events', 'settings', 'quota_counters', 'webhook_events', 'access_tokens', 'outbound_messages', 'approvals', 'reply_drafts', 'inbound_messages', 'conversations', 'template_versions', 'templates', 'suppressions', 'recipients'] as $table) {
            Schema::dropIfExists('feedback_'.$table);
        }
    }
};
