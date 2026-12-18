<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->boolean('is_copart_yard')->default(false)->after('is_active')->index();
        });

        DB::table('companies')
            ->where('name', 'like', '%Copart%')
            ->update(['is_copart_yard' => true]);
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->dropColumn('is_copart_yard');
        });
    }
};
