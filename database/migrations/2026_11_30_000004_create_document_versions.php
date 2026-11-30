<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('revision');
            $table->unsignedSmallInteger('schema_version');
            $table->mediumText('content');
            $table->timestamp('saved_at');
            $table->unique(['document_id', 'revision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_versions');
    }
};
