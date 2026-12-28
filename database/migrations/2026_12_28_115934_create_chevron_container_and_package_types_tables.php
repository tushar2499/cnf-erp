<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The two Chevron lists behind the job form's cargo lines (context/plans/091). */
return new class extends Migration
{
    private const TABLES = [
        'chevron_container_types' => 50,
        'chevron_package_types'   => 100,
    ];

    public function up(): void
    {
        foreach (self::TABLES as $name => $length) {
            if (Schema::hasTable($name)) {
                continue;
            }

            Schema::create($name, function (Blueprint $table) use ($length) {
                $table->id();
                $table->string('name', $length)->unique();
                $table->string('description')->nullable();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::TABLES) as $name) {
            Schema::dropIfExists($name);
        }
    }
};
