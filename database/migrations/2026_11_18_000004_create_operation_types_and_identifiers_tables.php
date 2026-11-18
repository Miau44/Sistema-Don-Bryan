<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operation_types', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 24)->unique();
            $table->string('name');
            $table->string('scope', 16)->default('global');
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('code_sequences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('operation_type_id')->constrained()->restrictOnDelete();
            $table->string('scope_key', 64);
            $table->unsignedSmallInteger('year');
            $table->unsignedBigInteger('current_number')->default(0);
            $table->timestamps();
            $table->unique(['operation_type_id', 'scope_key', 'year'], 'code_sequence_scope_unique');
        });

        Schema::create('internal_identifiers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('operation_type_id')->constrained()->restrictOnDelete();
            $table->string('scope_key', 64);
            $table->unsignedSmallInteger('year');
            $table->unsignedBigInteger('sequence_number');
            $table->string('code', 100)->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['operation_type_id', 'scope_key', 'year', 'sequence_number'], 'internal_identifier_sequence_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('internal_identifiers');
        Schema::dropIfExists('code_sequences');
        Schema::dropIfExists('operation_types');
    }
};
