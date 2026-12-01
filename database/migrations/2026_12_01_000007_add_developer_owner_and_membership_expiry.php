<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('developer_owner', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->foreignUuid('user_id')->nullable()->unique()->constrained('users')->restrictOnDelete();
        });
        DB::table('developer_owner')->insert(['id' => 1]);
        Schema::table('user_memberships', function (Blueprint $table) {
            $table->timestamp('expires_at')->nullable()->index();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('suspended_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('suspended_at');
        });
        Schema::table('user_memberships', function (Blueprint $table) {
            $table->dropIndex(['expires_at']);
            $table->dropColumn('expires_at');
        });
        Schema::dropIfExists('developer_owner');
    }
};
