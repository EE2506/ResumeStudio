<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->mediumText('content')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Preserve newer drafts that might exceed the original column size.
    }
};
