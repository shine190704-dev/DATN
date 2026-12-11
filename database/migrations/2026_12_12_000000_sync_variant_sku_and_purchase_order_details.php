<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SKU_INDEX = 'uq_bienthe_masku';

    private const VARIANT_FOREIGN_KEY = 'fk_ctddh_bienthe';

    public function up(): void
    {
        $column = collect(Schema::getColumns('chitietdondathang'))
            ->first(fn ($column) => strcasecmp($column['name'], 'BienTheID') === 0);
        $isMySql = in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);

        if ($column && (
            !$column['nullable']
            || ($isMySql && !preg_match('/^int(?:\(\d+\))? unsigned$/i', $column['type']))
        )) {
            throw new RuntimeException('Cột chitietdondathang.BienTheID hiện có phải là INT UNSIGNED và cho phép NULL.');
        }

        $hasForeignKey = $this->hasVariantForeignKey();
        $indexes = collect(Schema::getIndexes('bienthe'));

        if (!$indexes->contains(fn ($index) => $index['unique'] && array_map('strtolower', $index['columns']) === ['masku'])) {
            if ($indexes->contains('name', self::SKU_INDEX)) {
                throw new RuntimeException('Index uq_bienthe_masku đã tồn tại với cấu hình khác UNIQUE(MaSKU).');
            }

            Schema::table('bienthe', function (Blueprint $table) {
                $table->unique('MaSKU', self::SKU_INDEX);
            });
        }

        if (!$column) {
            Schema::table('chitietdondathang', function (Blueprint $table) {
                $table->unsignedInteger('BienTheID')->nullable();
            });
        }

        if (!$hasForeignKey) {
            Schema::table('chitietdondathang', function (Blueprint $table) {
                $table->foreign('BienTheID', self::VARIANT_FOREIGN_KEY)
                    ->references('BienTheID')->on('bienthe')
                    ->restrictOnDelete()->cascadeOnUpdate();
            });
        }
    }

    public function down(): void
    {
        // Giữ dữ liệu và ràng buộc có thể đã được tạo thủ công.
        throw new RuntimeException('Migration đồng bộ biến thể không hỗ trợ rollback.');
    }

    private function hasVariantForeignKey(): bool
    {
        foreach (Schema::getForeignKeys('chitietdondathang') as $key) {
            $usesVariantColumn = array_map('strtolower', $key['columns']) === ['bientheid'];

            if ($usesVariantColumn
                && $key['foreign_table'] === 'bienthe'
                && ($key['foreign_schema'] === null || $key['foreign_schema'] === Schema::getCurrentSchemaName())
                && array_map('strtolower', $key['foreign_columns']) === ['bientheid']
                && $key['on_delete'] === 'restrict'
                && $key['on_update'] === 'cascade') {
                return true;
            }

            if ($usesVariantColumn || $key['name'] === self::VARIANT_FOREIGN_KEY) {
                throw new RuntimeException('Khóa ngoại chitietdondathang.BienTheID hiện có khác cấu hình yêu cầu.');
            }
        }

        return false;
    }
};
