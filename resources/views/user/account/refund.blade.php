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
    $selectedOrder = old('DonHangID');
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


        <form action="{{ route('refund.index') }}" method="GET" class="account-search">
            <input
                type="search"
                name="search"
                value="{{ $search }}"
                placeholder="Tìm mã yêu cầu, mã đơn, sản phẩm..."
                aria-label="Tìm yêu cầu đổi trả"
            >
            <button type="submit" aria-label="Tìm kiếm">
                <span class="account-search-icon"></span>
            </button>
        </form>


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
                $firstDetail = $r->chiTiets->first();
                $firstItem = $firstDetail?->chiTietDonHang;
                $detailDialogId = 'refundDetail' . $r->YeuCauDoiTraID;
            @endphp

            <article class="refund-card">
                <div class="refund-card-main">
                    <div class="refund-card-top">
                        <p class="refund-card-code">
                            Yêu cầu <strong>#{{ $r->MaYeuCau }}</strong>
                            <span>Đơn hàng <strong>#{{ $r->MaDonHang }}</strong></span>
                        </p>
                        <span class="refund-status" data-status="{{ $code }}">
                            {{ $statusLabels[$code] ?? $r->TrangThai }}
                        </span>
                    </div>

                    <div class="refund-card-product">
                        @if($firstItem?->HinhAnh)
                            <img src="{{ asset('images/' . $firstItem->HinhAnh) }}" alt="{{ $firstItem->TenSanPham }}">
                        @else
                            <div class="refund-card-product-placeholder" aria-hidden="true">Ảnh</div>
                        @endif
                        <div class="refund-card-product-info">
                            <strong class="refund-card-reason">{{ $requestTypes[$r->LoaiYeuCau] ?? $r->LoaiYeuCau }}</strong>
                            <strong>{{ $firstItem?->TenSanPham ?? 'Sản phẩm yêu cầu đổi trả' }}</strong>
                            <span>Phân loại: {{ $firstItem?->MauSac ?: '—' }} / {{ $firstItem?->KichThuoc ?: '—' }} · SL: {{ $firstDetail?->SoLuongDoiTra ?? 0 }}</span>
                            @if($r->chiTiets->count() > 1)
                                <small>Và {{ $r->chiTiets->count() - 1 }} sản phẩm khác</small>
                            @endif
                        </div>
                    </div>

                    <div class="refund-card-footer">
                        <small>Gửi ngày {{ \Carbon\Carbon::parse($r->NgayYeuCau)->format('d/m/Y') }}</small>
                        <button type="button" class="refund-view-btn" data-refund-detail-open="{{ $detailDialogId }}">
                            Xem chi tiết
                        </button>
                    </div>
                </div>
            </article>

            <dialog class="refund-detail-dialog" id="{{ $detailDialogId }}" aria-labelledby="{{ $detailDialogId }}Title">
                <header class="refund-detail-header">
                    <h2 id="{{ $detailDialogId }}Title">Chi tiết yêu cầu đổi trả</h2>
                    <button type="button" class="refund-detail-close" data-refund-detail-close aria-label="Đóng">×</button>
                </header>

                <div class="refund-detail-body">
                    <div class="refund-detail-summary">
                        <div><strong>Mã yêu cầu:</strong> <span>#{{ $r->MaYeuCau }}</span></div>
                        <div><strong>Mã đơn hàng:</strong> <span>#{{ $r->MaDonHang }}</span></div>
                        <span class="refund-status" data-status="{{ $code }}">{{ $statusLabels[$code] ?? $r->TrangThai }}</span>
                    </div>

                    <div class="refund-detail-facts">
                        <p><strong>{{ $requestTypes[$r->LoaiYeuCau] ?? $r->LoaiYeuCau }}</strong></p>
                        <p><b>Ngày gửi:</b> {{ \Carbon\Carbon::parse($r->NgayYeuCau)->format('d/m/Y H:i') }}</p>
                        @if(filled($r->MoTa))
                            <p><b>Mô tả:</b> {{ $r->MoTa }}</p>
                        @endif
                    </div>

                    <section class="refund-detail-section">
                        <h3>Sản phẩm yêu cầu đổi trả</h3>
                        <ul class="refund-detail-products">
                            @forelse($r->chiTiets as $detail)
                                @php $item = $detail->chiTietDonHang; @endphp
                                <li>
                                    @if($item?->HinhAnh)
                                        <img src="{{ asset('images/' . $item->HinhAnh) }}" alt="{{ $item->TenSanPham }}">
                                    @else
                                        <div class="refund-detail-product-placeholder" aria-hidden="true">Ảnh</div>
                                    @endif
                                    <div>
                                        <strong>{{ $item?->TenSanPham ?? 'Sản phẩm #' . $detail->ChiTietDonHangID }}</strong>
                                        <span>Màu sắc: {{ $item?->MauSac ?: '—' }}</span>
                                        <span>Kích thước: {{ $item?->KichThuoc ?: '—' }}</span>
                                    </div>
                                    <b>×{{ $detail->SoLuongDoiTra }}</b>
                                </li>
                            @empty
                                <li>Chưa có thông tin sản phẩm.</li>
                            @endforelse
                        </ul>
                    </section>

                    @if($refundImages->isNotEmpty() || filled($r->VideoMinhChung))
                        <section class="refund-detail-section">
                            <h3>Minh chứng</h3>
                            <div class="refund-card-images">
                                @foreach($refundImages as $path)
                                    <a href="{{ asset('storage/' . $path) }}" target="_blank" rel="noopener">
                                        <img src="{{ asset('storage/' . $path) }}" alt="Ảnh minh chứng {{ $loop->iteration }}">
                                    </a>
                                @endforeach
                                @if(filled($r->VideoMinhChung))
                                    <video controls preload="metadata" aria-label="Video minh chứng" src="{{ asset('storage/' . $r->VideoMinhChung) }}"></video>
                                @endif
                            </div>
                        </section>
                    @endif

                    @if($note !== '' || filled($r->GhiChuXuLy))
                    <section class="refund-processing">
                        <h3>Thông tin xử lý</h3>
                        @if($note !== '')
                            <p>{{ $note }}</p>
                        @endif
                        @if(filled($r->GhiChuXuLy))
                            <div class="refund-processing-note">
                                <strong>Ghi chú từ cửa hàng</strong>
                                <p>{{ $r->GhiChuXuLy }}</p>
                            </div>
                        @endif
                    </section>
                    @endif
                </div>

                <footer class="refund-detail-footer">
                    @if($code === 'ChoXuLy')
                        <button type="button" class="refund-cancel-btn" data-refund-cancel-url="{{ route('refund.cancel', $r->YeuCauDoiTraID) }}">Hủy yêu cầu</button>
                    @endif
                    <button type="button" class="refund-view-btn" data-refund-detail-close>Đóng</button>
                </footer>
            </dialog>


        @empty


            {{-- ========================================
                 CHƯA CÓ YÊU CẦU
            ========================================= --}}

            <div class="refund-empty">

                <p>
                    {{ $search !== '' ? 'Không tìm thấy yêu cầu đổi trả phù hợp.' : 'Bạn chưa có yêu cầu đổi trả nào.' }}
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
    data-auto-open="{{ $errors->any() ? '1' : '0' }}"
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

                            {{ \Illuminate\Support\Str::limit($o->MaDonHang . ' - ' . $o->chiTiets->pluck('TenSanPham')->unique()->implode(', '), 70) }}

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
                <small class="refund-products-hint">Bấm vào sản phẩm để chọn. Bạn có thể chọn nhiều sản phẩm.</small>
                <div class="refund-products-list" id="refundProductsList"></div>
                <p class="refund-error" id="refundProductsError" role="alert" hidden>
                    Vui lòng chọn ít nhất một sản phẩm đổi trả.
                </p>
            </fieldset>

            @if($productError)
                <p class="refund-error">{{ $productError }}</p>
            @endif

            @foreach($eligibleOrders as $o)
                <template id="refund-products-{{ $o->DonHangID }}">
                    @foreach($o->chiTiets as $index => $item)
                        <div class="refund-product" data-refund-product>
                            <button type="button" class="refund-product-select" data-refund-select
                                aria-pressed="false" aria-label="Chọn {{ $item->TenSanPham }} đổi trả">
                                @if($item->HinhAnh)
                                    <img class="refund-product-image" src="{{ asset('images/' . $item->HinhAnh) }}" alt="">
                                @endif
                                <span>
                                    <strong>{{ $item->TenSanPham }}</strong>
                                    <small>Màu: {{ $item->MauSac ?: '—' }} · Kích thước: {{ $item->KichThuoc ?: '—' }}</small>
                                    <small>Đã mua: {{ $item->SoLuong }}</small>
                                </span>
                            </button>
                            <input type="hidden" name="ChiTiets[{{ $index }}][ChiTietDonHangID]" value="{{ $item->ChiTietDonHangID }}" disabled>
                            {{-- Mua từ 2 cái trở lên thì cho chọn số lượng, mua 1 cái thì gửi luôn 1 --}}
                            @if($item->SoLuong > 1)
                                <label class="refund-product-quantity">
                                    Số lượng đổi trả
                                    <input type="number" name="ChiTiets[{{ $index }}][SoLuongDoiTra]"
                                        value="1" min="1" max="{{ $item->SoLuong }}" required disabled>
                                </label>
                            @else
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
