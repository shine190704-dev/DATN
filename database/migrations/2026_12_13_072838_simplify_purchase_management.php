<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Bổ sung giá vốn nếu chưa tồn tại
        if (!Schema::hasColumn('bienthe', 'GiaVon')) {
            Schema::table('bienthe', function (Blueprint $table) {
                $table->decimal('GiaVon', 12, 0)
                    ->default(0)
                    ->after('GiaBienThe');
            });
        }

        // CSDL đã được đồng bộ thủ công
        if (
            Schema::hasTable('phieunhaphang') &&
            Schema::hasTable('chitietphieunhaphang') &&
            !Schema::hasTable('dondathang') &&
            !Schema::hasTable('chitietdondathang') &&
            !Schema::hasTable('thanhtoannhaphang')
        ) {
            return;
        }

        // Kiểm tra dữ liệu trước khi thay đổi bảng cũ
        foreach ([
            'dondathang',
            'chitietdondathang',
            'thanhtoannhaphang'
        ] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException(
                    "Bảng {$table} còn dữ liệu, cần xử lý trước."
                );
            }
        }

        if (
            Schema::hasTable('phieunhaphang') ||
            Schema::hasTable('chitietphieunhaphang')
        ) {
            throw new RuntimeException(
                'Cấu trúc nhập hàng chưa đồng nhất.'
            );
        }

        // Xóa các bảng nhập hàng cũ đang trống
        Schema::dropIfExists('thanhtoannhaphang');
        Schema::dropIfExists('chitietdondathang');
        Schema::dropIfExists('dondathang');

        // Tạo bảng phiếu nhập hàng
        Schema::create('phieunhaphang', function (Blueprint $table) {
            $table->increments('PhieuNhapHangID');
            $table->string('MaPhieuNhapHang', 50)->unique();
            $table->string('TrangThai', 30)->default('ChoXacNhan');
            $table->decimal('TongTien', 14, 0);
            $table->dateTime('NgayNhapHang')->nullable();
            $table->text('GhiChu')->nullable();
            $table->dateTime('NgayTao')->useCurrent();

            $table->dateTime('NgayCapNhat')
                ->nullable()
                ->useCurrent()
                ->useCurrentOnUpdate();

            $table->unsignedInteger('NhaCungCapID');
            $table->unsignedInteger('NguoiTaoID')->nullable();

            $table->foreign('NhaCungCapID')
                ->references('NhaCungCapID')
                ->on('nhacungcap')
                ->restrictOnDelete()
                ->cascadeOnUpdate();

            $table->foreign('NguoiTaoID')
                ->references('NguoiDungID')
                ->on('nguoidung')
                ->nullOnDelete()
                ->cascadeOnUpdate();
        });

        // Tạo bảng chi tiết phiếu nhập hàng
        Schema::create('chitietphieunhaphang', function (Blueprint $table) {
            $table->increments('ChiTietPhieuNhapHangID');
            $table->unsignedInteger('SoLuongNhap');
            $table->decimal('GiaNhap', 14, 0);
            $table->decimal('ThanhTien', 14, 0);
            $table->text('GhiChu')->nullable();
            $table->unsignedInteger('PhieuNhapHangID');
            $table->unsignedInteger('BienTheID');

            $table->foreign('PhieuNhapHangID', 'fk_ctpnh_phieunhaphang')
                ->references('PhieuNhapHangID')
                ->on('phieunhaphang')
                ->restrictOnDelete()
                ->cascadeOnUpdate();

            $table->foreign('BienTheID', 'fk_ctpnh_bienthe')
                ->references('BienTheID')
                ->on('bienthe')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        throw new RuntimeException(
            'Không rollback migration này để bảo vệ dữ liệu nhập hàng.'
        );
    }
};