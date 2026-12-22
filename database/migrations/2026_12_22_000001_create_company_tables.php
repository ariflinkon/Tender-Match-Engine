<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 20)->nullable();
            $table->string('locale', 5)->default('bn');
            $table->string('digits', 5)->default('bn');
            $table->foreignId('current_company_id')->nullable();
            $table->string('admin_role', 20)->nullable();
            $table->timestamp('suspended_at')->nullable();
        });

        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('name_en')->nullable();
            // Keyed hash of the normalised BIN, so one company gets one trial without storing the BIN in clear.
            $table->string('bin_hash', 64)->nullable()->index();
            $table->timestamp('trial_used_at')->nullable();
            $table->timestamp('support_access_until')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->timestamps();
        });

        Schema::create('company_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20)->default('member');
            $table->timestamps();
            $table->unique(['company_id', 'user_id']);
        });

        Schema::create('invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('role', 20)->default('member');
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->unique(['company_id', 'email']);
        });

        Schema::create('company_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('business_type', 40)->nullable();
            $table->date('founded_on')->nullable();
            $table->text('trade_licence')->nullable();
            $table->text('tin')->nullable();
            $table->text('bin')->nullable();
            $table->date('egp_expires_on')->nullable();
            $table->text('best_year_value')->nullable();
            // Three-way answers: null means not asked yet.
            $table->boolean('has_enlistment')->nullable();
            $table->boolean('has_ongoing_work')->nullable();
            $table->boolean('debarred')->nullable();
            $table->boolean('in_litigation')->nullable();
            $table->json('districts')->nullable();
            $table->json('work_types')->nullable();
            $table->json('methods')->nullable();
            $table->decimal('min_value', 18, 2)->nullable();
            $table->decimal('max_value', 18, 2)->nullable();
            $table->unsignedSmallInteger('min_days')->default(3);
            $table->timestamps();
        });

        Schema::create('enlistments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('organisation');
            $table->string('class', 60)->nullable();
            $table->string('category', 120)->nullable();
            $table->date('valid_until')->nullable();
            $table->timestamps();
        });

        Schema::create('past_contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('title', 500);
            $table->json('work_types')->nullable();
            $table->string('client')->nullable();
            $table->boolean('is_public')->default(true);
            $table->decimal('value', 18, 2);
            $table->string('role', 20)->default('prime');
            $table->decimal('jv_share', 5, 2)->nullable();
            $table->date('started_on')->nullable();
            $table->date('completed_on');
            $table->boolean('has_certificate')->default(false);
            $table->string('egp_tender_id', 20)->nullable();
            $table->timestamps();
        });

        Schema::create('turnovers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('financial_year', 9);
            $table->text('public_amount');
            $table->text('total_amount')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'financial_year']);
        });

        Schema::create('liquidity_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->text('amount');
            $table->string('bank')->nullable();
            $table->date('expires_on')->nullable();
            $table->timestamps();
        });

        Schema::create('commitments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('title', 500);
            $table->decimal('contract_value', 18, 2);
            $table->decimal('billed', 18, 2)->default(0);
            $table->date('expected_completion');
            $table->timestamps();
        });

        Schema::create('personnel', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('position');
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->unsignedSmallInteger('total_years');
            $table->unsignedSmallInteger('similar_years')->default(0);
            $table->timestamps();
        });

        Schema::create('equipment', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->unsignedSmallInteger('quantity');
            $table->string('ownership', 20)->default('owned');
            $table->timestamps();
        });

        Schema::create('jv_partners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('average_turnover')->nullable();
            $table->text('liquid_assets')->nullable();
            $table->text('best_year_value')->nullable();
            $table->text('commitments_value')->nullable();
            $table->unsignedSmallInteger('experience_years')->nullable();
            $table->timestamps();
        });

        Schema::create('company_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('type', 60);
            $table->string('label')->nullable();
            $table->date('issued_on')->nullable();
            $table->date('expires_on')->nullable()->index();
            $table->string('path')->nullable();
            $table->string('original_name')->nullable();
            $table->string('mime', 80)->nullable();
            $table->timestamps();
        });
    }
};
