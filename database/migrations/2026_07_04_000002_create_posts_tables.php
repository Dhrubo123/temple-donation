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
        // 1. Create posts table
        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('temple_id')->constrained('temples')->onDelete('cascade');
            $table->text('content')->nullable();
            $table->timestamps();
        });

        // 2. Create post_images table
        Schema::create('post_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained('posts')->onDelete('cascade');
            $table->string('image_url');
            $table->timestamps();
        });

        // 3. Create post_comments table
        Schema::create('post_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('post_id')->constrained('posts')->onDelete('cascade');
            $table->text('content');
            $table->timestamps();
        });

        // 4. Create post_reactions table
        Schema::create('post_reactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('post_id')->constrained('posts')->onDelete('cascade');
            $table->string('type'); // 'like', 'love', 'haha', 'wow', 'sad', 'angry'
            $table->timestamps();

            // Enforce single reaction per user per post
            $table->unique(['user_id', 'post_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('post_reactions');
        Schema::dropIfExists('post_comments');
        Schema::dropIfExists('post_images');
        Schema::dropIfExists('posts');
    }
};
