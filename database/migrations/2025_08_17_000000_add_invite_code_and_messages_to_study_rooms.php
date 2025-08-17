<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('study_rooms', function (Blueprint $table) {
            $table->string('invite_code')->unique()->after('is_active');
            $table->timestamp('invite_link_expires_at')->nullable()->after('invite_code');
        });

        Schema::create('room_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained('study_rooms')->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->text('message');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('room_messages');
        Schema::table('study_rooms', function (Blueprint $table) {
            $table->dropColumn(['invite_code', 'invite_link_expires_at']);
        });
    }
};
