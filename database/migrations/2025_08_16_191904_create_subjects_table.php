<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->constrained()
                ->onDelete('cascade'); // when user deleted, remove subjects
            $table->string('name');
            $table->string('code')->nullable(); // optional subject code like CSE101
            $table->text('description')->nullable();
            $table->integer('credits')->nullable(); // optional if your tracker includes credits
            $table->integer('duration_goal_days')->nullable(); // Total days planned for the subject
            $table->date('start_date')->nullable(); // When the study plan starts
            $table->date('end_date')->nullable(); // Target completion date
            $table->json('daily_contributions')->nullable(); // Store daily study progress
            $table->boolean('is_public')->default(false); // Whether progress is visible to friends
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subjects');
    }
};
