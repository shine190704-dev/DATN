@extends('layouts.app')

@section('title', 'Sổ địa chỉ')

@section('content')

<main class="account-page">

    {{-- SIDEBAR --}}
    @include('partials.account-sidebar')


    {{-- =========================
         NỘI DUNG
    ========================== --}}
    <section class="address-content">

        {{-- HEADER --}}
        <div class="address-header">

            <div>

                <h1>
                    SỔ ĐỊA CHỈ
                </h1>

                <p>
                    Quản lý địa chỉ nhận hàng của bạn
                </p>

            </div>


            {{-- THÊM ĐỊA CHỈ --}}
            @if($addresses->count() < 5)

                <button
                    type="button"
                    class="btn-add-address"
                    data-address-add
                >
                    + Thêm địa chỉ
                </button>

            @endif

        </div>


        {{-- =========================
             THÔNG BÁO
        ========================== --}}

        @if(session('success'))

            <div class="alert alert-success">
                {{ session('success') }}
            </div>

        @endif


        @if(session('error'))

            <div class="alert alert-error">
                {{ session('error') }}
            </div>

        @endif


        {{-- =========================
             DANH SÁCH ĐỊA CHỈ
        ========================== --}}

        <section class="address-section">

            @if($addresses->count() > 0)

                @foreach($addresses as $address)

                    <div class="address-card">

                        <div class="address-card-top">

                            <div class="receiver-info">

                                <div class="receiver-heading">

                                    <span class="receiver-name">
                                        {{ $address->TenNguoiNhan }}
                                    </span>

                                    <span class="receiver-phone">
                                        {{ $address->SoDienThoai }}
                                    </span>

                                </div>

                                <div class="address-detail">
                                    {{ $address->DiaChi }}, {{ $address->ThanhPho }}
                                </div>

                            </div>


                            {{-- ĐỊA CHỈ MẶC ĐỊNH --}}
                            @if($address->MacDinh == 1)

                                <span class="default-badge">
                                    Mặc định
                                </span>

                            @endif

                        </div>


                        {{-- =========================
                             CÁC NÚT
                        ========================== --}}

                        <div class="address-actions">

                            {{-- ĐẶT LÀM MẶC ĐỊNH --}}
                            @if($address->MacDinh != 1)

                                <form
                                    action="{{ route('address.default', $address->DiaChiNguoiDungID) }}"
                                    method="POST"
                                    class="set-default-form"
                                >

                                    @csrf
                                    @method('PATCH')

                                    <button
                                        type="button"
                                        class="btn-default"
                                        data-confirm="Bạn có muốn đặt địa chỉ này làm mặc định không?"
                                    >
                                        Đặt làm mặc định
                                    </button>

                                </form>

                            @endif


                            {{-- SỬA --}}
                            <button
                                type="button"
                                class="btn-edit"
                                data-address-edit="{{ json_encode($address->only(['DiaChiNguoiDungID', 'TenNguoiNhan', 'SoDienThoai', 'DiaChi', 'ThanhPho'])) }}"
                                data-update-url="{{ route('address.update', $address->DiaChiNguoiDungID) }}"
                            >
                                Sửa
                            </button>


                            {{-- XÓA --}}
                            @if($addresses->count() > 1)

                                <form
                                    action="{{ route('address.destroy', $address->DiaChiNguoiDungID) }}"
                                    method="POST"
                                >

                                    @csrf
                                    @method('DELETE')

                                    <button
                                        type="button"
                                        class="btn-delete"
                                        data-confirm="Bạn có chắc muốn xóa địa chỉ này không?"
                                    >
                                        Xóa
                                    </button>

                                </form>

                            @endif

                        </div>

                    </div>

                @endforeach


            @else

                {{-- CHƯA CÓ ĐỊA CHỈ --}}
                <div class="empty-address">

                    <div class="empty-address-icon">
                        📍
                    </div>

                    <h3>
                        Chưa có địa chỉ nào
                    </h3>

                    <p>
                        Bạn chưa thêm địa chỉ nhận hàng.
                    </p>

                    <p>
                        Hãy thêm địa chỉ để thuận tiện cho những lần mua hàng sau.
                    </p>

                </div>

            @endif

        </section>


        {{-- ĐỦ 5 ĐỊA CHỈ --}}
        @if($addresses->count() >= 5)

            <div class="address-limit">

                Bạn đã đạt giới hạn tối đa 5 địa chỉ.

            </div>

        @endif

    </section>

</main>


{{-- Popup thêm / sửa địa chỉ, dùng chung với trang thanh toán --}}
@include('partials.address-form-dialog')


{{-- =====================================================
     POPUP XÁC NHẬN: ĐẶT MẶC ĐỊNH, XÓA
===================================================== --}}

<dialog
    class="address-confirm-dialog"
    id="addressConfirmDialog"
>

    <div class="address-confirm-popup">

        <p id="addressConfirmMessage"></p>

        <div class="address-confirm-actions">

            {{-- KHÔNG --}}
            <button
                type="button"
                class="address-confirm-no"
                id="addressConfirmNo"
            >
                Không
            </button>


            {{-- CÓ --}}
            <button
                type="button"
                class="address-confirm-yes"
                id="addressConfirmYes"
            >
                Có
            </button>

        </div>

    </div>

</dialog>


@endsection