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
        Schema::table('product_details', function (Blueprint $table) {
            $table->string('color')->nullable()->after('model');
            $table->string('gw')->nullable()->after('status');
            $table->string('tgw')->nullable()->after('gw');
            $table->string('meas')->nullable()->after('tgw');
            $table->string('ctn_no')->nullable()->after('meas');
            $table->string('unit')->nullable()->after('ctn_no');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('product_details', function (Blueprint $table) {
            $table->dropColumn(['color', 'gw', 'tgw', 'meas', 'ctn_no', 'unit']);
        });
    }
};
