<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Xác nhận thanh toán - Dollie</title>
</head>

<body style="margin: 0; padding: 0; background: #F4F7F5; font-family: Arial, Helvetica, sans-serif; color: #333333;">

    <table width="100%" cellpadding="0" cellspacing="0" style="background: #F4F7F5; font-family: Arial, Helvetica, sans-serif; color: #333333;">
        <tr>
            <td align="center" style="padding: 30px 12px;">

                <table width="100%" cellpadding="0" cellspacing="0"
                    style="max-width: 600px; background: #FFFFFF; border: 1px solid #DCEAE3; border-radius: 12px; overflow: hidden; font-family: Arial, Helvetica, sans-serif;">

                    <!-- Tiêu đề -->
                    <tr>
                        <td align="center" bgcolor="#59A78E" style="padding: 30px 20px; border-radius: 12px 12px 0 0;">
                            <h1 style="margin: 0; color: #FFFFFF; font-size: 32px; letter-spacing: 7px;">
                                DOLLIE
                            </h1>

                            <p style="margin: 10px 0 0; color: #FFFFFF; font-size: 13px;">
                                Mang yêu thương đến bên bạn
                            </p>
                        </td>
                    </tr>

                    <!-- Nội dung email -->
                    <tr>
                        <td style="padding: 30px 24px;">

                            <!-- Biểu tượng thành công -->
                            <table align="center" cellpadding="0" cellspacing="0">
                                <tr>
                                    <td width="70" height="70" align="center"
                                        style="background: #E8F4EF; border-radius: 50%; color: #59A78E; font-size: 40px;">
                                        &#10003;
                                    </td>
                                </tr>
                            </table>

                            <h2 style="text-align: center; color: #2F6F5B; font-size: 24px; margin: 20px 0 10px;">
                                Thanh toán thành công!
                            </h2>

                            <p style="text-align: center; color: #718078; font-size: 14px; line-height: 1.7;">
                                Cảm ơn bạn đã tin tưởng và mua sắm tại Dollie.
                            </p>

                            <p style="margin-top: 28px; font-size: 15px;">
                                <strong>Xin chào bạn,</strong>
                            </p>

                            <p style="font-size: 14px; line-height: 1.8; color: #52635B;">
                                Dollie đã nhận đủ tiền thanh toán qua VietQR
                                cho đơn hàng của bạn. Đơn hàng đang chờ
                                xác nhận và sẽ sớm được chuẩn bị.
                            </p>

                            <!-- Thông tin thanh toán -->
                            <table width="100%" cellpadding="0" cellspacing="0"
                                style="background: #F0F7F3; border: 1px solid #DCEAE3; border-radius: 10px; margin-top: 24px;">

                                <tr>
                                    <td colspan="2" style="padding: 20px 18px 14px; color: #2F6F5B; font-size: 17px;">
                                        <strong>Thông tin thanh toán</strong>
                                    </td>
                                </tr>

                                <tr>
                                    <td colspan="2" style="padding: 0 18px;">
                                        <div style="border-top: 1px solid #D1E4D9;"></div>
                                    </td>
                                </tr>

                                <tr>
                                    <td style="padding: 14px 18px; font-size: 14px; color: #52635B;">
                                        Mã đơn hàng
                                    </td>
                                    <td align="right" style="padding: 14px 18px; font-size: 14px; color: #2F6F5B;">
                                        <strong>#{{ $donHang->MaDonHang }}</strong>
                                    </td>
                                </tr>

                                <tr>
                                    <td style="padding: 10px 18px; font-size: 14px; color: #52635B;">
                                        Phương thức
                                    </td>
                                    <td align="right" style="padding: 10px 18px; font-size: 14px;">
                                        VietQR - payOS
                                    </td>
                                </tr>

                                <tr>
                                    <td style="padding: 10px 18px; font-size: 14px; color: #52635B;">
                                        Mã giao dịch
                                    </td>
                                    <td align="right" style="padding: 10px 18px; font-size: 13px; word-break: break-all;">
                                        {{ $donHang->MaGiaoDich }}
                                    </td>
                                </tr>

                                <tr>
                                    <td style="padding: 10px 18px; font-size: 14px; color: #52635B;">
                                        Thời gian
                                    </td>
                                    <td align="right" style="padding: 10px 18px; font-size: 13px;">
                                        {{ $thoiGianThanhToan }}
                                        <br>
                                        <span style="font-size: 11px; color: #718078;">
                                            Giờ Việt Nam
                                        </span>
                                    </td>
                                </tr>

                                <tr>
                                    <td style="padding: 14px 18px; font-size: 14px; color: #52635B;">
                                        Trạng thái
                                    </td>
                                    <td align="right" style="padding: 14px 18px;">
                                        <span style="background: #DCEFE4; color: #2F6F5B; padding: 6px 12px; border-radius: 20px; font-size: 13px;">
                                            <strong>Đã thanh toán</strong>
                                        </span>
                                    </td>
                                </tr>

                                <tr>
                                    <td colspan="2" style="padding: 0 18px;">
                                        <div style="border-top: 1px solid #D1E4D9;"></div>
                                    </td>
                                </tr>

                                <tr>
                                    <td style="padding: 22px 18px; color: #2F6F5B; font-size: 15px;">
                                        <strong>Tổng thanh toán</strong>
                                    </td>
                                    <td align="right" style="padding: 22px 18px; color: #2F6F5B; font-size: 23px;">
                                        <strong>
                                            {{ number_format($donHang->TongTien, 0, ',', '.') }} ₫
                                        </strong>
                                    </td>
                                </tr>

                            </table>

                            <!-- Nút xem đơn hàng -->
                            <table width="100%" cellpadding="0" cellspacing="0" style="margin-top: 26px;">
                                <tr>
                                    <td align="center" bgcolor="#FFD45A" style="border-radius: 8px;">
                                        <a href="{{ url('/') }}"
                                            style="display: block; padding: 15px 20px; color: #2F6F5B; text-decoration: none; font-size: 15px; font-weight: bold;">
                                            Truy cập Dollie
                                        </a>
                                    </td>
                                </tr>
                            </table>

                            <!-- Lời cảm ơn -->
                            <p style="margin: 28px 0 12px; text-align: center; color: #718078; font-size: 13px; line-height: 1.8;">
                                Cảm ơn bạn đã để Dollie trở thành một phần
                                trong những khoảnh khắc đáng yêu của mình!
                            </p>

                            <p style="text-align: center; color: #2F6F5B; font-size: 14px;">
                                <strong>Thân mến, đội ngũ Dollie &#9825;</strong>
                            </p>

                        </td>
                    </tr>

                    <!-- Chân trang -->
                    <tr>
                        <td align="center" bgcolor="#EAF3EE"
                            style="padding: 24px 18px; border-radius: 0 0 12px 12px;">

                            <p style="margin: 0 0 10px; color: #2F6F5B; font-size: 14px;">
                                <strong>DOLLIE - Thế giới thú bông</strong>
                            </p>

                            <p style="margin: 0; color: #718078; font-size: 12px; line-height: 1.8;">
                                Đây là email tự động, vui lòng không trả lời email này.
                            </p>

                            <p style="margin: 12px 0 0; color: #718078; font-size: 11px;">
                                &copy; {{ date('Y') }} Dollie. All rights reserved.
                            </p>

                        </td>
                    </tr>

                </table>

            </td>
        </tr>
    </table>

</body>
</html>