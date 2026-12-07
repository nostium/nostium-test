<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('source_id')->nullable()->unique();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role');
            $table->boolean('active');
            $table->timestamps();
        });

        Schema::create('activities', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name')->unique();
            $table->text('description')->nullable();
            $table->decimal('price', 10, 2);
            $table->unsignedInteger('min_people');
            $table->unsignedInteger('max_people');
            $table->unsignedInteger('duration_minutes');
            $table->boolean('active');
            $table->timestamps();
        });

        Schema::create('reservations', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('source_id')->nullable()->unique();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('activity_id')->constrained();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->unsignedInteger('people');
            $table->dateTime('starts_at')->index();
            $table->dateTime('ends_at');
            $table->timestamps();
        });

        Schema::create('reservation_resources', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('version')->default(0);
        });

        DB::table('reservation_resources')->insert(['id' => 1]);
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_resources');
        Schema::dropIfExists('reservations');
        Schema::dropIfExists('activities');
        Schema::dropIfExists('users');
    }
};
