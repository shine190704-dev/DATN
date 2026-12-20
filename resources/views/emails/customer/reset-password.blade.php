<div style="
        background-color: #E8F4EF;
        border: 1px solid #59A78E;
        border-radius: 12px;
        max-width: 600px;
        margin: 30px auto;
        padding: 35px;
        font-family: Arial, sans-serif;
        color: #333333;
        box-sizing: border-box;
    ">

        <h2 style="
            margin: 0 0 25px;
            text-align: center;
            color: #59A78E;
            font-size: 26px;
        ">
            Dollie
        </h2>

        <h3 style="
            margin: 0 0 30px;
            text-align: center;
            color: #333333;
            font-size: 20px;
        ">
            Yêu cầu đặt lại mật khẩu
        </h3>

        <p>
            Xin chào {{ $name }},
        </p>

        <p>
            Bạn vừa yêu cầu đặt lại mật khẩu cho tài khoản Dollie.
        </p>

        <p>
            Nhấn vào nút bên dưới để đặt lại mật khẩu:
        </p>

        <div style="
            text-align: center;
            margin: 30px 0;
        ">
            <a
                href="{{ $link }}"
                style="
                    display: inline-block;
                    padding: 13px 28px;
                    background-color: #FFD45A;
                    color: #333333;
                    text-decoration: none;
                    border-radius: 8px;
                    font-weight: bold;
                    font-size: 14px;
                "
            >
                ĐẶT LẠI MẬT KHẨU
            </a>
        </div>

        <p>
            Liên kết này có hiệu lực trong
            <strong>15 phút</strong>.
        </p>

        <p>
            Nếu bạn không yêu cầu đặt lại mật khẩu,
            vui lòng bỏ qua email này.
        </p>

        <hr style="
            border: none;
            border-top: 1px solid #59A78E;
            margin: 30px 0 20px;
        ">

        <p style="
            margin: 0;
            text-align: center;
            color: #777777;
            font-size: 13px;
        ">
            Trân trọng,<br>
            <strong>Dollie</strong>
        </p>

    </div>
