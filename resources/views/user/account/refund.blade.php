@extends('layouts.app')

@section('title', 'Yêu cầu đổi trả')

@section('content')

@php
    $statusLabels = \App\Models\YeuCauDoiTra::STATUS_LABELS;


    // ========================================
    // LỜI NHẮN MẶC ĐỊNH
    // ========================================

    $defaultNotes = [
        'ChoXuLy' => 'Yêu cầu của bạn đang chờ shop xử lý.',
        'DaDuyet' => 'Vui lòng liên hệ cửa hàng để được hướng dẫn gửi sản phẩm đổi trả về cửa hàng.',
        'DaNhanHang' => 'Cửa hàng đã nhận hàng trả về và đang xử lý yêu cầu của bạn.',
        'HoanThanh' => 'Cửa hàng đã hoàn thành yêu cầu đổi trả của bạn.',
        'TuChoi'  => 'Yêu cầu chưa được chấp nhận, vui lòng liên hệ CSKH để được hỗ trợ thêm.',
        'DaHuy'   => 'Bạn đã hủy yêu cầu đổi trả này.',
    ];


    // ========================================
    // LỖI ẢNH MINH CHỨNG
    // ========================================

    $imageError = $errors->first('AnhMinhChung')
        ?: collect($errors->keys())
            ->filter(function ($key) {
                return str_starts_with($key, 'AnhMinhChung.');
            })
            ->map(function ($key) {
                return $errors->first($key);
            })
            ->first();

    $productError = $errors->first('ChiTiets') ?: $errors->first('ChiTiets.*');
    $selectedOrder = old('DonHangID', $preselect);
    $selectedItems = collect((array) old('ChiTiets', []))
        ->filter(fn ($item) => is_array($item) && is_scalar($item['ChiTietDonHangID'] ?? null))
        ->keyBy('ChiTietDonHangID');
    $description = old('MoTa');
@endphp


<main class="account-page">

    {{-- ========================================
         SIDEBAR
    ========================================= --}}

    @include('partials.account-sidebar')


    {{-- ========================================
         NỘI DUNG
    ========================================= --}}

    <section class="account-content refund-content">


        {{-- ========================================
             TIÊU ĐỀ
        ========================================= --}}

        <div class="refund-head">

            <h1>
                Yêu cầu đổi trả
            </h1>

            <button
                type="button"
                class="refund-create-btn"
                data-refund-open
            >
                Tạo yêu cầu
            </button>

        </div>


        {{-- ========================================
             THÔNG BÁO THÀNH CÔNG
        ========================================= --}}

        @if(session('success'))

            <div class="refund-alert refund-alert-success">
                {{ session('success') }}
            </div>

        @endif


        @if(session('error'))
            <div class="refund-alert refund-alert-warning">
                {{ session('error') }}
            </div>
        @endif


        {{-- ========================================
             THÔNG BÁO ĐIỀU KIỆN ĐƠN HÀNG
        ========================================= --}}

        @if($notice)

            <div class="refund-alert refund-alert-warning">
                {{ $notice }}
            </div>

        @endif


        {{-- ========================================
             DANH SÁCH YÊU CẦU ĐỔI TRẢ
        ========================================= --}}

        @forelse($requests as $r)

            @php

                // Mã trạng thái
                $code = \App\Models\YeuCauDoiTra::canonicalStatus($r->TrangThai);
                $note = $defaultNotes[$code] ?? '';


                // ========================================
                // LẤY ẢNH MINH CHỨNG
                // ========================================

                $refundImages = collect(
                    json_decode(
                        $r->AnhMinhChung ?? '[]',
                        true
                    ) ?: []
                );

            @endphp


            <div class="refund-card">


                {{-- ========================================
                     PHẦN TRÊN CỦA CARD
                ========================================= --}}

                <div class="refund-card-main">


                    {{-- ========================================
                         MÃ YÊU CẦU + MÃ ĐƠN HÀNG + TRẠNG THÁI
                    ========================================= --}}

                    <div class="refund-card-top">

                        <p class="refund-card-code">

                            Yêu cầu
                            <strong>
                                #{{ $r->MaYeuCau }}
                            </strong>

                            <span>
                                Đơn hàng
                                <strong>
                                    #{{ $r->MaDonHang }}
                                </strong>
                            </span>

                        </p>


                        <span class="refund-status" data-status="{{ $code }}">

                            {{ $statusLabels[$code] ?? $r->TrangThai }}

                        </span>

                    </div>


                    {{-- ========================================
                         MÔ TẢ
                    ========================================= --}}

                    <p class="refund-card-reason">
                        {{ $requestTypes[$r->LoaiYeuCau] ?? $r->LoaiYeuCau }}
                    </p>

                    @if(filled($r->LyDo))
                        <p class="refund-card-desc">Lý do: {{ $r->LyDo }}</p>
                    @endif

                    @if(filled($r->MoTa))
                        <p class="refund-card-desc">Mô tả: {{ $r->MoTa }}</p>
                    @endif

                    @if($r->chiTiets->isNotEmpty())
                        <h2 class="refund-card-section-title">Sản phẩm yêu cầu đổi trả</h2>
                        <ul class="refund-request-items" aria-label="Sản phẩm yêu cầu đổi trả">
                            @foreach($r->chiTiets as $detail)
                                @php
                                    $item = $detail->chiTietDonHang;
                                @endphp
                                <li>
                                    <div class="refund-request-product">
                                        <strong>{{ $item?->TenSanPham ?? 'Sản phẩm #' . $detail->ChiTietDonHangID }}</strong>
                                        <span>Phân loại: {{ $item?->MauSac ?: '—' }} / {{ $item?->KichThuoc ?: '—' }}</span>
                                    </div>
                                    <div class="refund-request-quantity">
                                        <span>Số lượng đổi trả</span>
                                        <strong>×{{ $detail->SoLuongDoiTra }}</strong>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif


                    {{-- ========================================
                         ẢNH MINH CHỨNG
                    ========================================= --}}

                    @if($refundImages->isNotEmpty())
                        <h2 class="refund-card-section-title">Hình ảnh minh chứng</h2>
                        <div class="refund-card-images">

                            @foreach($refundImages as $path)

                                <a
                                    href="{{ asset('storage/' . $path) }}"
                                    target="_blank"
                                    rel="noopener"
                                >

                                    <img
                                        src="{{ asset('storage/' . $path) }}"
                                        alt="Ảnh minh chứng {{ $loop->iteration }}"
                                    >

                                </a>

                            @endforeach

                        </div>

                    @endif

                    @if(filled($r->VideoMinhChung))
                        <div class="refund-card-images">
                            <video controls preload="metadata" aria-label="Video minh chứng"
                                src="{{ asset('storage/' . $r->VideoMinhChung) }}"></video>
                        </div>
                    @endif

                </div>


                {{-- ========================================
                     PHẦN GHI CHÚ XỬ LÝ
                ========================================= --}}

                <div class="refund-card-note">

                    <div class="refund-card-note-text">
                        @if($note)
                            <p>{{ $note }}</p>
                        @endif
                        @if(filled($r->GhiChuXuLy))
                            <p>Ghi chú xử lý: {{ $r->GhiChuXuLy }}</p>
                        @endif

                        <small>
                            Gửi ngày
                            {{ \Carbon\Carbon::parse($r->NgayYeuCau)->format('d/m/Y') }}
                        </small>
                    </div>

                    @if($code === 'ChoXuLy')
                        <button
                            type="button"
                            class="refund-cancel-btn"
                            data-refund-cancel-url="{{ route('refund.cancel', $r->YeuCauDoiTraID) }}"
                        >
                        Hủy yêu cầu
                        </button>
                    @endif

                </div>


            </div>


        @empty


            {{-- ========================================
                 CHƯA CÓ YÊU CẦU
            ========================================= --}}

            <div class="refund-empty">

                <p>
                    Bạn chưa có yêu cầu đổi trả nào.
                </p>

            </div>


        @endforelse


    </section>

</main>



{{-- =========================================================
     POPUP TẠO YÊU CẦU ĐỔI TRẢ
========================================================= --}}

<dialog
    class="refund-dialog"
    id="refundDialog"
    aria-labelledby="refundDialogTitle"
    data-auto-open="{{ ($errors->any() || filled($preselect)) ? '1' : '0' }}"
>


    <form
        method="POST"
        action="{{ route('refund.store') }}"
        enctype="multipart/form-data"
        novalidate
    >

        @csrf


        {{-- ========================================
             TIÊU ĐỀ POPUP
        ========================================= --}}

        <h2 id="refundDialogTitle">
            Tạo yêu cầu đổi trả
        </h2>


        @if($eligibleOrders->isEmpty())


            {{-- ========================================
                 KHÔNG CÓ ĐƠN ĐỦ ĐIỀU KIỆN
            ========================================= --}}

            <p class="refund-none">

                Bạn chưa có đơn hàng nào đủ điều kiện đổi trả.
                Bạn có thể gửi yêu cầu trong vòng {{ $refundDays }} ngày kể từ ngày giao hàng.
                Mỗi đơn hàng được gửi một yêu cầu.

            </p>

            @error('DonHangID')
                <span class="refund-error">{{ $message }}</span>
            @enderror

            <div class="refund-actions">

                <button
                    type="button"
                    class="refund-btn-solid"
                    data-refund-close
                >
                    Đóng
                </button>

            </div>


        @else


            {{-- ========================================
                 CHỌN ĐƠN HÀNG
            ========================================= --}}

            <div class="refund-field">

                <label for="refundOrder">
                    Chọn đơn hàng
                </label>


                <select
                    id="refundOrder"
                    name="DonHangID"
                    required
                >

                    <option value="">
                        -- Chọn đơn hàng --
                    </option>


                    @foreach($eligibleOrders as $o)

                        <option
                            value="{{ $o->DonHangID }}"

                            @selected(is_scalar($selectedOrder) && (string) $selectedOrder === (string) $o->DonHangID)
                        >

                            {{ $o->Nhan }}

                        </option>

                    @endforeach

                </select>


                @error('DonHangID')

                    <span class="refund-error">
                        {{ $message }}
                    </span>

                @enderror

            </div>



            <fieldset class="refund-field refund-products" id="refundProducts" hidden>
                <legend>Sản phẩm đổi trả</legend>
                <div class="refund-products-list" id="refundProductsList"></div>
                <p class="refund-error" id="refundProductsError" role="alert" hidden>
                    Vui lòng chọn ít nhất một sản phẩm đổi trả.
                </p>
            </fieldset>

            @if($productError)
                <p class="refund-error">{{ $productError }}</p>
            @endif

            @foreach($eligibleOrders as $o)
                @php
                    $restoreItems = is_scalar($selectedOrder) && (string) $selectedOrder === (string) $o->DonHangID;
                @endphp
                <template id="refund-products-{{ $o->DonHangID }}">
                    @foreach($o->refundItems as $index => $item)
                        @php
                            $itemId = $item->ChiTietDonHangID;
                            $quantityLimit = $item->SoLuongConDoiTra;
                            $oldItem = $restoreItems ? $selectedItems->get($itemId) : null;
                        @endphp
                        <div class="refund-product" data-refund-product>
                            <input type="checkbox" id="refund-select-{{ $itemId }}" data-refund-select
                                @checked($oldItem !== null && $quantityLimit > 0) @disabled($quantityLimit < 1)>
                            <label class="refund-product-label" for="refund-select-{{ $itemId }}">
                                @if($item->HinhAnh)
                                    <img class="refund-product-image" src="{{ asset('images/' . $item->HinhAnh) }}" alt="">
                                @endif
                                <span>
                                    <strong>{{ $item->TenSanPham }}</strong>
                                    <small>Màu: {{ $item->MauSac ?: '—' }} · Kích thước: {{ $item->KichThuoc ?: '—' }}</small>
                                    <small>Đã mua: {{ $item->SoLuong }}</small>
                                </span>
                            </label>
                            @if($quantityLimit > 0)
                                <input type="hidden" name="ChiTiets[{{ $index }}][ChiTietDonHangID]" value="{{ $itemId }}" disabled>
                                <input type="hidden" name="ChiTiets[{{ $index }}][SoLuongDoiTra]" value="1" disabled>
                            @endif
                        </div>
                    @endforeach
                </template>
            @endforeach

            <div class="refund-field">
                <label for="refundType">Loại yêu cầu</label>
                <select id="refundType" name="LoaiYeuCau" required>
                    <option value="">-- Chọn loại yêu cầu --</option>
                    @foreach($requestTypes as $value => $label)
                        <option value="{{ $value }}" @selected(old('LoaiYeuCau') === $value)>
                            {{ $label }}
                        </option>
                    @endforeach
                </select>
                @error('LoaiYeuCau')
                    <span class="refund-error">{{ $message }}</span>
                @enderror
            </div>

            {{-- MÔ TẢ CHI TIẾT --}}
            <div class="refund-field">

                <label for="refundDesc">
                    Mô tả chi tiết
                </label>


                <textarea
                    id="refundDesc"
                    name="MoTa"
                    maxlength="1000"
                    required
                >{{ is_string($description) ? $description : '' }}</textarea>


                @error('MoTa')

                    <span class="refund-error">
                        {{ $message }}
                    </span>

                @enderror

            </div>



            {{-- ========================================
                 ẢNH MINH CHỨNG
            ========================================= --}}

            <div class="refund-field">

                <label>
                    Ảnh minh chứng
                </label>


                {{-- KHU VỰC XEM TRƯỚC ẢNH --}}

                <div
                    class="refund-images"
                    id="refundPreview"
                >

                    <button
                        type="button"
                        class="refund-add"
                        id="refundAddImage"
                        aria-label="Thêm ảnh"
                    >
                        +
                    </button>

                </div>


                {{-- INPUT FILE --}}

                <input
                    type="file"
                    id="refundImages"
                    name="AnhMinhChung[]"
                    accept="image/jpeg,image/png,image/webp"
                    multiple
                    hidden
                >


                {{-- LỖI ẢNH --}}

                @if($imageError)

                    <span class="refund-error">
                        {{ $imageError }}
                    </span>

                @endif


            </div>

            <div class="refund-field">
                <label for="refundAddVideo">Video minh chứng (không bắt buộc)</label>
                <div class="refund-images">
                    <button type="button" class="refund-btn-outline" id="refundAddVideo">Chọn video</button>
                    <button type="button" class="refund-btn-outline" id="refundRemoveVideo" hidden>Xóa video</button>
                </div>
                <span class="refund-hint" id="refundVideoName" hidden></span>
                <input type="file" id="refundVideo" name="VideoMinhChung"
                    accept="video/mp4,video/quicktime,video/webm" hidden>
                <small class="refund-hint">MP4, MOV hoặc WebM, tối đa 20 MB.</small>
                @error('VideoMinhChung')
                    <span class="refund-error">{{ $message }}</span>
                @enderror
            </div>

            {{-- ========================================
                 NÚT
            ========================================= --}}

            <div class="refund-actions">


                <button
                    type="button"
                    class="refund-btn-solid"
                    data-refund-close
                >
                    Hủy
                </button>


                <button
                    type="submit"
                    class="refund-btn-outline"
                >
                    Gửi yêu cầu
                </button>


            </div>


        @endif


    </form>

</dialog>

{{-- HỘP XÁC NHẬN HỦY YÊU CẦU --}}
<dialog class="refund-dialog refund-confirm" id="refundCancelDialog">

    <form method="POST" id="refundCancelForm">
        @csrf
        @method('DELETE')

        <p>Bạn có chắc muốn hủy yêu cầu đổi trả này không? Mỗi đơn hàng chỉ được gửi một yêu cầu.</p>

        <div class="refund-actions">
            <button type="button" class="refund-btn-solid" id="refundCancelClose">
                Không
            </button>

            <button type="submit" class="refund-btn-outline">
                Hủy yêu cầu
            </button>
        </div>
    </form>

</dialog>


@endsection
