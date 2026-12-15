
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Kiểm tra tránh tồn tại đồng thời hai bảng
        if (
            Schema::hasTable('yeucauhoantien') &&
            Schema::hasTable('yeucaudoitra')
        ) {
            throw new \RuntimeException(
                'Đang tồn tại đồng thời hai bảng hoàn tiền và đổi trả.'
            );
        }

        // Đổi tên bảng nếu chưa thực hiện
        if (Schema::hasTable('yeucauhoantien')) {
            Schema::rename(
                'yeucauhoantien',
                'yeucaudoitra'
            );
        }

        // Kiểm tra bảng tồn tại
        if (!Schema::hasTable('yeucaudoitra')) {
            throw new \RuntimeException(
                'Không tìm thấy bảng yêu cầu đổi trả.'
            );
        }

        // Đổi tên khóa chính
        if (Schema::hasColumn(
            'yeucaudoitra',
            'YeuCauHoanTienID'
        )) {
            Schema::table('yeucaudoitra', function (Blueprint $table) {
                $table->renameColumn(
                    'YeuCauHoanTienID',
                    'YeuCauDoiTraID'
                );
            });
        }

        // Bổ sung loại yêu cầu
        if (!Schema::hasColumn(
            'yeucaudoitra',
            'LoaiYeuCau'
        )) {
            Schema::table('yeucaudoitra', function (Blueprint $table) {
                $table->string('LoaiYeuCau', 30)
                    ->nullable()
                    ->after('YeuCauDoiTraID');
            });
        }

        // Chuyển dữ liệu hoàn tiền cũ thành trả hàng
        DB::table('yeucaudoitra')
            ->whereNull('LoaiYeuCau')
            ->update([
                'LoaiYeuCau' => 'TraHang',
            ]);

        // Thiết lập loại yêu cầu bắt buộc
        Schema::table('yeucaudoitra', function (Blueprint $table) {
            $table->string('LoaiYeuCau', 30)
                ->nullable(false)
                ->change();
        });
    }

    public function down(): void
    {
        // Ngăn rollback làm mất thông tin loại yêu cầu
        throw new \RuntimeException(
            'Không hỗ trợ rollback để bảo toàn dữ liệu đổi trả.'
        );
    }
};
