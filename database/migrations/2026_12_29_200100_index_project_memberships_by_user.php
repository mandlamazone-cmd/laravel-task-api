<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The unique index starts with project_id, so "which projects am I in?" had to scan the table.
     */
    public function up(): void
    {
        Schema::table('project_user', function (Blueprint $table) {
            $table->index(['user_id', 'project_id']);
        });
    }

    public function down(): void
    {
        Schema::table('project_user', function (Blueprint $table) {
            $table->index('user_id'); // MySQL needs an index for the foreign key before this one goes.
            $table->dropIndex(['user_id', 'project_id']);
        });
    }
};
