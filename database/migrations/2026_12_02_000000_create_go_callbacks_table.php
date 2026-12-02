<?php declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The queue table a Laravel Go app writes callbacks to: Laravel's jobs table layout, kept
 * separate so the Go app's database user can be limited to inserting into this one table.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('go_callbacks', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedSmallInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('go_callbacks');
    }
};
