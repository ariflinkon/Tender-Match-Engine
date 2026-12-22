<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Accounts and plans come from geckox.net. The old payment tables stay as they are and are no longer used. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('geckox_id')->nullable()->unique();
            // What the main site last said this person may use.
            $table->json('access')->nullable();
            $table->timestamp('access_checked_at')->nullable();
            // Raising it makes the old calendar address stop working.
            $table->unsignedSmallInteger('calendar_version')->default(1);
        });
        Schema::table('tenders', function (Blueprint $table) {
            // Figures read from the eligibility text of the notice.
            $table->json('notice_figures')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropUnique(['geckox_id']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['geckox_id', 'access', 'access_checked_at', 'calendar_version']));
        Schema::table('tenders', fn (Blueprint $table) => $table->dropColumn('notice_figures'));
    }
};
