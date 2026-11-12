
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('bienthe', 'LuongTonKhoThap')) {
            Schema::table('bienthe', function (Blueprint $table) {
                $table->unsignedInteger('LuongTonKhoThap')->default(5);
            });
        }

        if (Schema::hasColumn('sanpham', 'LuongTonKhoThap')) {
            $products = DB::table('sanpham')
                ->select('SanPhamID', 'LuongTonKhoThap')
                ->get();

            foreach ($products as $product) {
                DB::table('bienthe')
                    ->where('SanPhamID', $product->SanPhamID)
                    ->update(['LuongTonKhoThap' => $product->LuongTonKhoThap]);
            }

            Schema::table('sanpham', function (Blueprint $table) {
                $table->dropColumn('LuongTonKhoThap');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('sanpham', 'LuongTonKhoThap')) {
            Schema::table('sanpham', function (Blueprint $table) {
                $table->unsignedInteger('LuongTonKhoThap')->default(5);
            });
        }

        if (Schema::hasColumn('bienthe', 'LuongTonKhoThap')) {
            Schema::table('bienthe', function (Blueprint $table) {
                $table->dropColumn('LuongTonKhoThap');
            });
        }
    }
};
