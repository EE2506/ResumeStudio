<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->timestamp('archived_at')->nullable();
            $table->softDeletes();
            $table->index(['user_id', 'deleted_at', 'archived_at']);
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'deleted_at', 'archived_at']);
            $table->dropColumn('archived_at');
            $table->dropSoftDeletes();
        });
    }
};
