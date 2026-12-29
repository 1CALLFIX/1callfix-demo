<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Admin secret PIN (owner 2026-12-29): typed after the password, so no emailed code is needed. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_pins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('pin'); // hashed
            $table->unsignedSmallInteger('wrong_tries')->default(0); // in a row; kept here so a cache clear does not reset it
            $table->timestamp('wait_until')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_pins');
    }
};
