<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rule_versions', function (Blueprint $table) {
            $table->id();
            $table->json('weights');
            $table->json('phrases');
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable();
            $table->boolean('active')->default(false);
            $table->timestamps();
        });

        Schema::create('std_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->unsignedInteger('active_version')->default(1);
            $table->timestamps();
        });

        Schema::create('std_template_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('std_template_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('definition');
            $table->foreignId('created_by')->nullable();
            $table->timestamps();
            $table->unique(['std_template_id', 'version']);
        });

        Schema::create('match_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tender_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('score');
            $table->json('factors');
            $table->string('verdict', 20);
            $table->string('reason', 40);
            $table->string('document_type', 20)->nullable();
            $table->unsignedInteger('rule_version');
            $table->string('input_hash', 64);
            $table->timestamp('reported_at')->nullable();
            $table->string('report_note', 500)->nullable();
            $table->timestamp('report_closed_at')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'tender_id']);
            $table->index(['company_id', 'score']);
        });

        Schema::create('requirement_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('match_result_id')->constrained()->cascadeOnDelete();
            $table->string('key', 30);
            $table->string('clause', 30)->nullable();
            $table->decimal('min', 18, 2)->nullable();
            $table->decimal('max', 18, 2)->nullable();
            // What the company has is financial data, so it is encrypted.
            $table->text('have')->nullable();
            $table->text('short')->nullable();
            $table->string('status', 20);
            $table->string('source', 30);
            $table->string('confidence', 20)->nullable();
        });

        Schema::create('document_analyses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tender_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('document_type', 20)->nullable();
            $table->unsignedInteger('template_version')->nullable();
            $table->string('method', 10)->default('text');
            $table->string('status', 20)->default('draft');
            $table->string('verdict', 20)->nullable();
            $table->boolean('jv_allowed')->nullable();
            $table->json('answers')->nullable();
            $table->longText('result')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'tender_id']);
        });

        Schema::create('tender_requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_analysis_id')->constrained()->cascadeOnDelete();
            $table->string('key', 30);
            $table->string('clause', 30)->nullable();
            $table->text('value')->nullable();
            $table->text('excerpt')->nullable();
            $table->unsignedSmallInteger('page')->nullable();
            $table->string('confidence', 10)->default('low');
            $table->boolean('confirmed')->default(false);
            $table->boolean('not_stated')->default(false);
        });

        Schema::create('tracked_tenders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tender_id')->constrained()->cascadeOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('stage', 20)->default('new');
            $table->string('decision', 10)->nullable();
            $table->string('decision_reason', 500)->nullable();
            $table->string('outcome', 20)->nullable();
            $table->timestamp('security_deadline')->nullable();
            $table->unsignedSmallInteger('seen_version')->default(0);
            $table->timestamps();
            $table->unique(['company_id', 'tender_id']);
        });

        Schema::create('pipeline_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tracked_tender_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('checklist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tracked_tender_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->date('due_on')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
        });

        Schema::create('saved_filters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->json('filters');
            $table->timestamps();
        });

        Schema::create('alert_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('frequency', 10)->default('daily');
            $table->json('channels');
            $table->timestamps();
            $table->unique(['user_id', 'type']);
        });

        Schema::create('alert_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('channel', 20);
            $table->string('unique_key', 190)->unique();
            $table->string('title');
            $table->text('body');
            $table->string('url')->nullable();
            $table->string('status', 20)->default('pending');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('send_after')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'channel', 'send_after']);
        });

        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('endpoint_hash', 64)->unique();
            $table->text('endpoint');
            $table->text('public_key');
            $table->text('auth_token');
            $table->timestamps();
        });

        Schema::create('telegram_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('chat_id', 40)->nullable();
            $table->string('code_hash', 64)->nullable()->index();
            $table->timestamp('code_expires_at')->nullable();
            $table->timestamps();
        });
    }
};
