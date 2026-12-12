# Nền tảng giữ ghế và đặt vé

Phạm vi hiện tại: schema và ràng buộc PostgreSQL, chưa có API đặt vé, xử lý thanh toán, scheduler hay vé QR. Không được đưa vào bán vé thật cho đến khi các phần đó và kiểm thử tương ứng hoàn thành. Quy ước này là hợp đồng thiết kế ban đầu, không phải cam kết schema không bao giờ thay đổi; mọi thay đổi phải có migration và chiến lược tương thích dữ liệu.

## Cấu trúc

- `showtimes`: suất chiếu, phim, phòng, giờ chiếu và giá gốc. Một suất chiếu thuộc một phòng.
- `seats`: ghế vật lý thuộc phòng. Ghế đôi hiện là một vị trí bán cho hai người.
- `bookings`: một đơn của một người dùng và một suất; `bookingstatus` là `Held`, `Confirmed`, `Expired` hoặc `Cancelled`; `expiresat` là hạn giữ, `paymentstatus` độc lập. Giá trị tiền phải do server tính.
- `bookingdetails`: các vị trí ghế của một đơn và giá snapshot lúc giữ chỗ; lịch sử không bị xóa khi hold hết hạn. Không dùng unique `(showtimeid, seatid)` trên lịch sử.
- `showtimeseats`: trạng thái hiện hành của một ghế cho một suất, khóa chính `(showtimeid, seatid)`. Cột `screenid` cùng hai khóa ngoại tổng hợp đảm bảo ghế và suất thuộc cùng phòng; khóa ngoại `(bookingid, showtimeid)` đảm bảo booking thuộc cùng suất.
- `bookingrequests`: unique `(userid, idempotencykey)`, có hash của request và booking thuộc đúng user. Cùng key và hash phải trả cùng kết quả; cùng key nhưng hash khác trả 409. Chỉ có ràng buộc dữ liệu, logic xử lý request chưa được viết.

Giá ghế được lấy từ `seatcategories.fixedprice`, không nhân với giá suất chiếu hoặc hệ số cũ. `showtimes.ticketprice` được giữ để tương thích dữ liệu cũ; API lịch chiếu trả giá khởi điểm theo hạng ghế thực tế của phòng. Các giá đã ghi trong `bookingdetails` được giữ nguyên khi giá danh mục thay đổi.

`showtimeseats` có ba trạng thái: `Available` không có booking hoặc hạn giữ; `Held` có booking và hạn giữ; `Sold` có booking và không có hạn giữ. CHECK chỉ đảm bảo cấu trúc hàng, chưa đảm bảo booking đã thanh toán hoặc `holdexpiresat` trùng `bookings.expiresat`. Những quan hệ đó là trách nhiệm transaction của ứng dụng, cần được kiểm thử.

## Hợp đồng giao dịch bắt buộc

1. Cho phép xem phim và ghế không cần đăng nhập. Yêu cầu đăng nhập khi tạo hold. Chọn trên UI không giữ ghế.
2. Thời gian giữ dự kiến 10 phút; server quyết định giờ, không tin countdown của browser. Không nhận yêu cầu khi suất đã bắt đầu hoặc không còn bán.
3. Tạo hoặc bảo đảm tồn tại bản ghi `showtimeseats` đúng phòng trước khi bán. Chốt một cách triển khai duy nhất khi làm API tạo suất; không giả định migration đã tạo sơ đồ ghế cho các suất. Chặn thay đổi sơ đồ phòng/suất khi có booking liên quan.
4. Trong một transaction, kiểm tra idempotency, khóa suất và các ghế theo `seatid` tăng dần. Thu hồi giữ chỗ đã hết hạn theo cùng thứ tự khóa; kiểm tra lại chủ sở hữu, trạng thái và thời gian. Nếu bất kỳ ghế nào không khả dụng, rollback toàn bộ và trả 409.
5. Server tính giá và tạo `bookings`, `bookingdetails`, `bookingrequests`, cập nhật toàn bộ ghế sang `Held` với cùng booking và hạn. Trả về mã booking, hạn và thời gian server. Không tin giá gửi từ client.
6. Scheduler và thao tác đặt ghế đều có thể xử lý hold quá hạn; transaction phải kiểm tra lại booking và chỉ giải phóng những ghế vẫn thuộc hold đó. Không đợi scheduler mới cho đặt ghế đã hết hạn.
7. Chỉ webhook đã xác minh từ cổng thanh toán mới xác nhận trả tiền. Trong transaction dùng cùng thứ tự khóa, kiểm tra số tiền, booking, hạn và quyền sở hữu ghế; chỉ sau đó chuyển booking `Confirmed` và ghế `Sold`. Webhook lặp phải idempotent. Tiền đến muộn sau khi hold hết hạn cần đối soát/hoàn, không tự lấy lại ghế.
8. Không xóa giao dịch đã thanh toán; chính sách hủy/hoàn và cấp QR cần được xác nhận trước khi triển khai.

## Lịch chiếu và an toàn vận hành

Schema hiện tại chưa chống xếp hai suất trùng giờ trong một phòng. API quản lý suất cần khóa phòng và kiểm tra giao khoảng thời gian trong transaction hoặc bổ sung ràng buộc PostgreSQL phù hợp. Cần quyết định thời gian dọn phòng. `starttime`/`endtime` hiện là timestamp không múi giờ; trước khi triển khai lịch thật phải thống nhất múi giờ và chiến lược chuyển đổi.

Các khóa ngoại cascade cũ từ phòng đến ghế vẫn tồn tại. API phải từ chối xóa hoặc sửa phòng/ghế có dữ liệu vận hành; cần rà soát migration thay thế cascade và các tác động trước khi bán thật.

Migration có chốt an toàn: từ chối chạy nếu `bookings` hoặc `bookingdetails` đã có dữ liệu. Với môi trường đã có giao dịch, phải xây dựng migration chuyển đổi riêng; không reset hoặc xóa lịch sử. Không tự rollback sau khi có dữ liệu giao dịch.

## Cần hoàn thành trước khi sử dụng thật

- API quản lý suất, sơ đồ ghế theo suất, giữ/hủy/hết hạn booking; ủy quyền đúng chủ đơn.
- Kiểm thử đồng thời nhiều ghế, rollback một phần, idempotency khác payload, hết hạn và webhook cạnh tranh.
- Tích hợp payment, lưu sự kiện, đối soát thanh toán muộn, vé/QR và kiểm soát check-in.
- Chính sách giá ghế đôi, F&B, khuyến mãi/hội viên, hủy/hoàn, thời gian ngừng bán và xử lý thay đổi suất.
- Scheduler vận hành thực tế, giám sát, sao lưu và diễn tập khôi phục; triển khai HTTPS và cấu hình secret.


## Thanh toán giả lập và tích hợp sau này

Trong môi trường local/testing, nút **Xác nhận thanh toán** ghi `Confirmed`, `Paid`, `paidat` và chuyển ghế thành `Sold` trong cùng transaction. Đây là dữ liệu giả lập, không có giao dịch thu tiền. Endpoint bị chặn ở các môi trường khác và phải được thay thế khi kết nối thanh toán thật.

Tích hợp sau này cần tài khoản sandbox MoMo (Partner Code, Access Key, Secret Key) và ZaloPay (AppID, Key1, Key2), cùng URL callback HTTPS công khai. Không commit khóa vào Git. Tham khảo https://developers.momo.vn/v3/vi/docs/payment/onboarding/merchant-profile/ và https://developer.zalopay.vn/v2/start/. Backend cần xác thực chữ ký, số tiền và giao dịch, xử lý callback lặp, đối soát và hoàn tiền nếu thanh toán về sau khi hết hạn giữ ghế.
