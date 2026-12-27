{{-- =====================================================
     POPUP THÊM / SỬA ĐỊA CHỈ
     Dùng ở sổ địa chỉ và trang thanh toán. Bấm nút thì address.js mở popup này.
===================================================== --}}

@php
    // Lưu bị lỗi thì popup mở lại. Có mã địa chỉ là đang sửa, không có là đang thêm.
    $hasAddressError = $errors->hasAny(['TenNguoiNhan', 'SoDienThoai', 'DiaChi', 'ThanhPho']);
    $editing = $hasAddressError
        ? $addresses->firstWhere('DiaChiNguoiDungID', (int) old('DiaChiNguoiDungID'))
        : null;
@endphp

<dialog
    class="customer-profile-modal address-form-dialog"
    id="addressFormDialog"
    aria-labelledby="addressFormTitle"
    @if($hasAddressError) data-has-error @endif
>

    <div class="customer-profile-modal-header">
        <h2 id="addressFormTitle">{{ $editing ? 'CHỈNH SỬA ĐỊA CHỈ' : 'THÊM ĐỊA CHỈ' }}</h2>
        <button type="button" class="customer-profile-close" data-address-close aria-label="Đóng">&times;</button>
    </div>

    <form
        action="{{ $editing ? route('address.update', $editing->DiaChiNguoiDungID) : route('address.store') }}"
        method="POST"
        id="addressForm"
        data-store-url="{{ route('address.store') }}"
    >
        @csrf
        <input type="hidden" name="_method" value="PUT" @disabled(!$editing)>
        <input type="hidden" name="DiaChiNguoiDungID" value="{{ $editing?->DiaChiNguoiDungID }}">

        {{-- Thêm từ trang thanh toán thì lưu xong quay lại đúng đơn đang đặt --}}
        @if($returnToCheckout ?? false)
            <input type="hidden" name="return_to" value="checkout">
            <input type="hidden" name="BienTheID" value="{{ request('BienTheID') }}">
            <input type="hidden" name="SoLuong" value="{{ request('SoLuong', 1) }}">
        @endif

        <div class="customer-profile-modal-body">

            <div class="customer-profile-form-group">
                <label for="TenNguoiNhan">Họ và tên người nhận</label>
                <input id="TenNguoiNhan" name="TenNguoiNhan" value="{{ old('TenNguoiNhan') }}" maxlength="200" required>
                <small class="customer-profile-error" role="alert" @if(!$errors->has('TenNguoiNhan')) hidden @endif>{{ $errors->first('TenNguoiNhan') }}</small>
            </div>

            <div class="customer-profile-form-group">
                <label for="SoDienThoai">Số điện thoại</label>
                <input id="SoDienThoai" name="SoDienThoai" value="{{ old('SoDienThoai') }}" type="tel" maxlength="10" inputmode="numeric" required>
                <small class="customer-profile-error" role="alert" @if(!$errors->has('SoDienThoai')) hidden @endif>{{ $errors->first('SoDienThoai') }}</small>
            </div>

            <div class="customer-profile-form-group">
                <label for="DiaChi">Địa chỉ cụ thể</label>
                <input id="DiaChi" name="DiaChi" value="{{ old('DiaChi') }}" maxlength="225" required>
                <small class="customer-profile-error" role="alert" @if(!$errors->has('DiaChi')) hidden @endif>{{ $errors->first('DiaChi') }}</small>
            </div>

            <div class="customer-profile-form-group">
                <label for="ThanhPho">Thành phố</label>
                <select id="ThanhPho" name="ThanhPho" required>
                    <option value="">-- Chọn tỉnh / thành phố --</option>
                    @foreach($provinces as $province)
                        <option value="{{ $province }}" @selected(old('ThanhPho') === $province)>{{ $province }}</option>
                    @endforeach
                </select>
                <small class="customer-profile-error" role="alert" @if(!$errors->has('ThanhPho')) hidden @endif>{{ $errors->first('ThanhPho') }}</small>
            </div>

        </div>

        <div class="customer-profile-modal-footer">
            <button type="button" class="customer-profile-btn profile-btn-white" data-address-close>Hủy bỏ</button>
            <button type="submit" class="customer-profile-btn profile-btn-yellow">Lưu địa chỉ</button>
        </div>
    </form>

</dialog>
