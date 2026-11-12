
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
        Schema::table('chitietdonhang', function (Blueprint $table) {
            // Thêm khóa ngoại BienTheID
            $table->unsignedInteger('BienTheID')
                  ->nullable()
                  ->after('DonHangID');

            $table->foreign('BienTheID')
                  ->references('BienTheID')
                  ->on('bienthe')
                  ->onDelete('restrict')
                  ->onUpdate('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('chitietdonhang', function (Blueprint $table) {
            $table->dropForeign(['BienTheID']);
            $table->dropColumn('BienTheID');
        });
    }
};
