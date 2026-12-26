MEMORA VIETQR UNIFIED 1.2.0 - VIETQR OFFICIAL API (SANDBOX FIRST)

1. Sao luu website + DB. Tat hai plugin cu (vietqr va memora-vietqr-dynamic).
2. Cai plugin nay tren staging, kich hoat, vao WooCommerce > VietQR doi soat.
3. Chon DEV, nhap ma ngan hang (vi du MB), username/password API VietQR cap.
4. Tao username/password Basic Auth rieng gui VietQR, JWT secret ngau nhien >=32 ky tu.
5. Gui VietQR hai URL: 
   POST /wp-json/memora-vietqr/v1/api/token_generate
   POST /wp-json/memora-vietqr/v1/bank/api/transaction-sync
6. Cau hinh cua hang taxonomy dia-chi voi prefix rieng, vd CH1 CH2. Moi prefix + order ID <= 13 ky tu.
7. Checkout tao QR dong (qrType=0) qua VietQR API, orderId = prefix + WC order ID.
8. Test qua VietQR sandbox endpoint /vqr/bank/api/test/transaction-callback.
9. Kiem tra truong hop callback trung, sai tien, sai code, sai tai khoan truoc khi golive.
10. Bieu mau GoLive can duoc VietQR xac nhan, chi chuyen PROD sau nghiem thu.

Luu y: QR tao qua VietQR API. Khach bam mo LINK QR CHINH THUC, plugin khong dung anh QR tinh rieng (tranh sai tai khoan VA). Can test tren staging truoc GoLive.

v1.3.0 TEST - QR trực tiếp + tự cập nhật thanh toán
- qrCode do Generate VietQR trả về được vẽ trực tiếp bằng mã JS tích hợp trong plugin (không gọi dịch vụ QR thứ ba).
- Sau khi Transaction Sync báo giao dịch hợp lệ, trang đặt lịch tự phát hiện thanh toán qua GET /wp-json/memora-vietqr/v1/order-status/{order_id}?key={order_key}, kiểm tra 5 giây/lần.
- QR lỗi: trong WooCommerce -> Orders -> mở đơn, xem Order Notes 'VietQR QR generation failed' và trường VietQR last QR error; khách chỉ thấy thông báo chung, không lộ API credentials.
- Khi truy cập trang cảm ơn với đơn đang chờ và chưa có QR, thử gọi lại API tạo QR tối đa một lần trong mỗi 75 giây. Không tự hoàn tất đơn nếu QR chưa tạo hoặc webhook không khớp.
- Cấu hình Mã ngân hàng VietQR = mã chữ, ví dụ BIDV, không dùng BIN 6 số từ cấu hình Casso. Mã tiền tố cửa hàng không trùng nhau.
- Sau nâng cấp: với đơn tạo từ v1.2.0 mà chỉ có qrLink, hệ thống phải tạo lại để lấy qrCode. Đơn đã trả tiền giữ nguyên.
- Không sửa theme Memora. Tắt các plugin VietQR cũ để tránh trùng WC_Gateway_VietQR.
- Bản kiểm thử: kiểm tra endpoint Get Token, Transaction Sync, Generate QR, ngữ cảnh booking theo chi nhánh, chống callback trùng, sai tiền và dashboard trước khi dùng tiền thật.

V1.4.0 - KIỂM TRA CHUẨN HOÁ PHẢN HỒI
- Chẩn đoán chính xác trường không khớp khi generate QR (chỉ tên trường, không lộ dữ liệu).
- Hỗ trợ vaAccount VietQR trả về: chỉ chấp nhận tài khoản định danh nếu QR payload thực sự chứa VA này, và callback phải khớp tài khoản gốc hoặc VA đã được xác minh và lưu từ VietQR.
- Duy trì xác thực amount, orderId, content; không tự xác nhận giao dịch nếu sai.
- Chưa thực hiện E2E với tài khoản production; cần chạy callback VietQR chính thức trước khi sử dụng tiền thật.


V1.6.0 - Chuẩn hóa an toàn phản hồi content và thêm dấu vết chẩn đoán.
- Chấp nhận content có mã thanh toán đầy đủ, độc lập với khoảng trắng/dấu câu hoặc một số tiền tố ngân hàng đã biết.
- KHÔNG chấp nhận content không chứa đầy đủ mã cửa hàng + đơn.
- Dòng ghi chú lỗi content chỉ chứa mã kỳ vọng, chiều dài, dấu băm SHA256 rút gọn; không ghi token, thông tin tài khoản hay payload QR.
- Giữ nguyên xác thực callback và chống ghi nhận giao dịch trùng.
- Chưa có xác thực thực tế với VietQR GoLive; cần tạo đơn và kiểm thử giao dịch thật có kiểm soát.

V1.8.0 - Tự kiểm tra lại khi quay về từ app ngân hàng, đóng popup khi trả tiền, reload trang trạng thái; lưu trạng thái CRM TT Đã CK, giữ Chụp/In độc lập.

V1.8.0 - Popup tu mo khi chua thanh toan; dem nguoc 15 phut tu luc tao QR; an QR het han tren web; an WooCommerce Order details cho den khi callback xac nhan. Luu y: dong ho tren web khong vo hieu hoa QR tai ngan hang, callback den muon van duoc doi soat.

V1.9.0 - Thêm nút chuyển khoản bằng app ngân hàng trên mobile qua deeplink VietQR.io/Casso.
LƯU Ý: Deeplink là dịch vụ bên thứ ba, không phải callback VietQR. Khả năng mở/tự điền phụ thuộc app ngân hàng. Không xác nhận thanh toán khi khách chỉ bấm link.
Khi hết hạn hiển thị QR 15 phút, nút chuyển app cũng được ẩn.

V2.0.0 - Tối ưu popup mobile: không hiện bảng chuyển khoản, chọn 35 ứng dụng ngân hàng, QR là lựa chọn mở rộng. Kiểm tra trạng thái vẫn từ callback, không từ nút mở app.

V2.3.0 - Thiet ke lai giao dien thanh toan tham chieu VNPAY: desktop 2 cot, mobile QR + chon app ben duoi, xoa CSS inline chong cheo. Khong thay doi callback/doi soat.

V2.3.0 - Popup mobile o giua man hinh, bo goc bon canh, cuon noi dung ben trong.
