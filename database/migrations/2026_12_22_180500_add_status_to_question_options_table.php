<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('question_options') && !Schema::hasColumn('question_options', 'status')) {
            Schema::table('question_options', function (Blueprint $table) {
                $table->boolean('status')->default(true)->after('is_active');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('question_options') && Schema::hasColumn('question_options', 'status')) {
            Schema::table('question_options', function (Blueprint $table) {
                $table->dropColumn('status');
            });
        }
    }
};
