<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('procuring_entities', function (Blueprint $table) {
            $table->id();
            $table->string('ministry')->nullable();
            $table->string('division')->nullable();
            $table->string('organisation')->nullable();
            $table->string('name');
            $table->string('key_hash', 64)->unique();
            $table->timestamps();
        });

        Schema::create('districts', function (Blueprint $table) {
            $table->string('code', 40)->primary();
            $table->string('name_en', 60);
            $table->string('name_bn', 60);
        });

        Schema::create('district_aliases', function (Blueprint $table) {
            $table->id();
            $table->string('alias', 80)->unique();
            $table->string('district_code', 40);
        });

        Schema::create('work_types', function (Blueprint $table) {
            $table->string('code', 40)->primary();
            $table->string('name_en', 80);
            $table->string('name_bn', 80);
        });

        Schema::create('work_type_phrases', function (Blueprint $table) {
            $table->id();
            $table->string('work_type_code', 40)->index();
            $table->string('phrase', 120);
            $table->boolean('negative')->default(false);
            $table->unique(['work_type_code', 'phrase']);
        });

        Schema::create('tenders', function (Blueprint $table) {
            $table->id();
            $table->string('source', 20);
            $table->string('external_id', 40);
            $table->string('reference')->nullable();
            $table->string('status', 30)->default('Live');
            $table->string('nature', 60);
            $table->string('procurement_type', 20)->nullable();
            $table->string('method', 20)->nullable();
            $table->string('method_label', 120)->nullable();
            $table->string('title', 1000);
            $table->foreignId('procuring_entity_id')->nullable()->constrained();
            $table->string('office')->nullable();
            $table->string('organisation')->nullable();
            $table->string('district_code', 40)->nullable();
            $table->string('district_text', 80)->nullable();
            $table->string('app_id', 20)->nullable()->index();
            $table->string('package_no')->nullable();
            $table->text('category')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('document_last_sale_at')->nullable();
            $table->timestamp('meeting_at')->nullable();
            $table->timestamp('closes_at');
            $table->timestamp('opens_at')->nullable();
            $table->timestamp('security_last_at')->nullable();
            $table->date('valid_until')->nullable();
            $table->text('eligibility_excerpt')->nullable();
            $table->decimal('document_price', 18, 2)->nullable();
            $table->decimal('security_amount', 18, 2)->nullable();
            $table->unsignedSmallInteger('duration_months')->nullable();
            $table->unsignedSmallInteger('amendment_no')->default(0);
            $table->string('content_hash', 64)->nullable();
            $table->unsignedSmallInteger('parser_version')->default(0);
            $table->timestamp('detail_fetched_at')->nullable();
            $table->timestamps();
            $table->unique(['source', 'external_id']);
            $table->index(['status', 'nature', 'closes_at']);
            $table->index(['method', 'district_code']);
        });

        Schema::create('tender_lots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tender_id')->constrained()->cascadeOnDelete();
            $table->string('lot_no', 20);
            $table->string('title', 1000);
            $table->string('location', 500)->nullable();
            $table->decimal('security_amount', 18, 2)->nullable();
            $table->date('starts_on')->nullable();
            $table->date('completes_on')->nullable();
        });

        Schema::create('tender_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tender_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('version');
            $table->json('changes');
            $table->timestamps();
            $table->unique(['tender_id', 'version']);
        });

        Schema::create('tender_work_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tender_id')->constrained()->cascadeOnDelete();
            $table->string('work_type_code', 40)->index();
            $table->string('phrase', 120);
            $table->boolean('from_category')->default(false);
            $table->unique(['tender_id', 'work_type_code']);
        });

        Schema::create('app_plans', function (Blueprint $table) {
            $table->id();
            $table->string('app_id', 20);
            $table->string('financial_year', 9);
            $table->unsignedSmallInteger('pages')->default(1);
            $table->timestamp('fetched_at');
            $table->unique(['app_id', 'financial_year']);
        });

        Schema::create('app_packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('app_plan_id')->constrained()->cascadeOnDelete();
            $table->string('package_no');
            $table->string('package_key')->index();
            $table->string('office')->nullable();
            $table->string('description', 1000);
            $table->string('listed_cost', 30);
            $table->string('method', 20)->nullable();
        });

        Schema::create('tender_estimates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tender_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('app_package_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 18, 2)->nullable();
            $table->string('listed_cost', 30)->nullable();
            // exact, probable, security_bound, unit_uncertain, unknown
            $table->string('confidence', 20)->default('unknown');
            $table->timestamps();
        });

        Schema::create('source_states', function (Blueprint $table) {
            $table->string('source', 20)->primary();
            // running, paused, open (stopped by a refusal)
            $table->string('circuit', 20)->default('paused');
            $table->string('reason')->nullable();
            $table->timestamp('changed_at')->nullable();
            $table->foreignId('changed_by')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->timestamp('last_request_at')->nullable();
            $table->unsignedSmallInteger('failures')->default(0);
            $table->timestamp('retry_at')->nullable();
            $table->date('count_date')->nullable();
            $table->unsignedInteger('count_today')->default(0);
            $table->text('robots_rules')->nullable();
            $table->timestamp('robots_checked_at')->nullable();
        });

        Schema::create('source_runs', function (Blueprint $table) {
            $table->id();
            $table->string('source', 20);
            $table->string('kind', 30);
            $table->string('status', 20)->default('running');
            $table->json('cursor')->nullable();
            $table->unsignedInteger('pages')->default(0);
            $table->unsignedInteger('found')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->string('note')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['source', 'status']);
        });

        Schema::create('raw_pages', function (Blueprint $table) {
            $table->id();
            $table->string('source', 20);
            $table->string('kind', 20);
            $table->string('ref', 60)->index();
            // Compressed, then base64, so any database stores it whole.
            $table->longText('body');
            $table->timestamp('created_at')->index();
        });

        Schema::create('parse_failures', function (Blueprint $table) {
            $table->id();
            $table->string('source', 20);
            $table->string('kind', 20);
            $table->string('ref', 60);
            $table->string('reason');
            $table->unsignedSmallInteger('parser_version');
            $table->foreignId('raw_page_id')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });
    }
};
