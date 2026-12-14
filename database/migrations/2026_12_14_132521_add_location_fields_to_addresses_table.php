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
        Schema::table('addresses', function (Blueprint $table) {
            // País
            $table->string('country')->nullable()->after('reference');
            $table->string('country_code', 10)->nullable()->after('country');
            
            // Estado / Provincia
            $table->string('state')->nullable()->after('country_code');
            $table->unsignedBigInteger('state_id')->nullable()->after('state');
            
            // Ciudad
            $table->string('city')->nullable()->after('state_id');
            $table->unsignedBigInteger('city_id')->nullable()->after('city');
            
            // Distrito
            $table->string('district')->nullable()->after('city_id');
            $table->unsignedBigInteger('district_id')->nullable()->after('district');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('addresses', function (Blueprint $table) {
            //
            $table->dropColumn([
                'country', 'country_code', 
                'state', 'state_id', 
                'city', 'city_id', 
                'district', 'district_id'
            ]);
        });
    }
};
