<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_memberships', function (Blueprint $table) {
            $table->foreignUuid('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('plan')->default('normal');
            $table->timestamp('assigned_at');
        });

        Schema::create('legal_documents', function (Blueprint $table) {
            $table->string('slug')->primary();
        });

        Schema::create('legal_versions', function (Blueprint $table) {
            $table->id();
            $table->string('document_slug');
            $table->foreign('document_slug')->references('slug')->on('legal_documents');
            $table->string('version');
            $table->text('body');
            $table->char('body_hash', 64);
            $table->timestamp('effective_at');
            $table->unique(['document_slug', 'version']);
            $table->index(['document_slug', 'effective_at']);
        });

        Schema::create('policy_acceptances', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('legal_version_id')->constrained()->restrictOnDelete();
            $table->string('type');
            $table->string('channel');
            $table->timestamp('recorded_at');
            $table->unique(['user_id', 'legal_version_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('policy_acceptances');
        Schema::dropIfExists('legal_versions');
        Schema::dropIfExists('legal_documents');
        Schema::dropIfExists('user_memberships');
    }
};
