<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('antt_freight_tables', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->date('effective_from')->nullable();
            $table->decimal('diesel_reference_price', 8, 2)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('antt_freight_coefficients', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('antt_freight_table_id')
                ->constrained('antt_freight_tables')
                ->cascadeOnDelete();
            $table->string('table_code', 1);
            $table->string('cargo_type', 2);
            $table->unsignedTinyInteger('axles');
            $table->decimal('ccd', 10, 4);
            $table->decimal('cc', 10, 2);
            $table->timestamps();

            $table->unique(
                ['antt_freight_table_id', 'table_code', 'cargo_type', 'axles'],
                'antt_coeff_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('antt_freight_coefficients');
        Schema::dropIfExists('antt_freight_tables');
    }
};
