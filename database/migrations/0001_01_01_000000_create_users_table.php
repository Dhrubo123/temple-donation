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
        // 1. CREATE TEMPLES TABLE FIRST (So users can reference it)
        Schema::create('temples', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('location');
            $table->string('bkash_number')->nullable();
            $table->string('nagad_number')->nullable();
            $table->string('bank_account')->nullable();
            $table->string('bkash_qr_code')->nullable();
            $table->string('nagad_qr_code')->nullable();
            $table->timestamps();
        });

        // 2. CREATE USERS TABLE WITH CUSTOM FIELDS
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            
            // 🚀 ADDED: Mobile number field for your Flutter login
            $table->string('mobile')->unique(); 
            
            $table->timestamp('email_verified_at')->nullable(); // For Gmail OTP check
            $table->string('password');
            
            // 🚀 ADDED: Role to differentiate access ('super_admin', 'temple_admin', 'donor')
            $table->string('role')->default('donor'); 
            
            // 🚀 ADDED: Link to the temples table above (Nullable for super_admins and donors)
            $table->foreignId('temple_id')->nullable()->constrained('temples')->onDelete('cascade');
            
            // 🚀 ADDED: Fine-grained permissions for temple admins
            $table->json('permissions')->nullable();

            $table->rememberToken();
            $table->timestamps();
        });

        // 3. DEFAULT PASSWORD RESET TOKENS
        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        // 4. DEFAULT SESSIONS TABLE
        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
        Schema::dropIfExists('temples');
    }
};