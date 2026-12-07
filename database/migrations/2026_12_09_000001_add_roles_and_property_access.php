<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The original role column is an ENUM(admin,tenant). A string column
        // lets us add owner and staff without another database-specific enum
        // migration, and works the same on MySQL and SQLite.
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('tenant')->change();
        });

        Schema::create('property_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['property_id', 'user_id']);
            $table->index(['user_id', 'property_id']);
        });

        // Admin accounts keep full access. Existing non-admin roles remain
        // tenant accounts until an operator explicitly promotes them.
        DB::table('users')
            ->whereNotIn('role', ['admin', 'tenant'])
            ->update(['role' => 'tenant']);
    }

    public function down(): void
    {
        Schema::dropIfExists('property_user');

        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('tenant')->change();
        });
    }
};
