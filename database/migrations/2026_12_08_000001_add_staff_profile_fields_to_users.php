<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('given_names', 150)->nullable()->after('name');
            $table->string('paternal_surname', 100)->nullable()->after('given_names');
            $table->string('maternal_surname', 100)->nullable()->after('paternal_surname');
            $table->boolean('has_profile_photo')->default(false)->after('maternal_surname');
        });

        Schema::create('user_profile_photos', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->longText('content_base64');
            $table->string('mime_type', 100);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['given_names', 'paternal_surname', 'maternal_surname', 'has_profile_photo']);
        });
        Schema::dropIfExists('user_profile_photos');
    }
};
