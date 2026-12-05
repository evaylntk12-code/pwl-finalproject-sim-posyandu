<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Satu pemeriksaan boleh punya sampai 3 foto (batas dijaga di controller)
        Schema::create('examination_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('examination_id')->constrained()->cascadeOnDelete();
            $table->string('path'); // lokasi di penyimpanan privat (storage/app/private/pemeriksaan/...)
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('examination_photos');
    }
};