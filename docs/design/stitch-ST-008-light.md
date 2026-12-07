# ST-008 Sáng — Tồn kho toàn chợ

**Bổ sung tại mốc ST-013 Sáng:** nút lịch sử đã tới `/crm/stock-adjustments` giữ bộ lọc sạp. Khi mở từ phiếu lịch sử, `linked_adjustment_id` được xác minh cùng quyền/sạp và trình bày event cùng tất cả dòng kho gốc trong khối riêng; số tồn hiện tại vẫn đọc riêng. Đã kiểm phiếu gốc22,5/−4,5/18 sau khi balance hiện tại đã đổi; không gọi latest movement hiện tại là movement gốc. Xem [bằng chứng ST-013](../evidence/ST-013-light-20261207.md); các số đo/QA ST-008 cũ dưới đây giữ nguyên theo revision lịch sử.

Nguồn KH duyệt: [Stitch](https://stitch.google.com/projects/12100456644064816762), frame **CRM Admin · Tồn kho toàn chợ**, node `node_13161139648518740960`, `screens/crm-ton-kho/CrmTonKho.html`. Đọc trực tiếp DOM render/computed styles ngày 07/12/2026, viewport nội dung 1280×1024, DPR1,5. Bản Tối `node_11405687295414852757` chưa triển khai/QA. Tài liệu này ghi mẫu nguồn, không chứng nhận hoàn tất.

## Nội dung và control

Shell chuẩn sidebar256/header64. H1 **Tồn kho toàn chợ theo Sạp & Lô FIFO**. Mô tả: “Theo dõi tồn kho độc lập tại từng sạp (một dòng sản phẩm + sạp), phân tách SELLABLE / HOLD và tra cứu chi tiết lô FIFO, sổ kho. Giá chỉ quản lý tại Lô nhập.”

Hai liên kết phía trên: icon `history` + **Lịch sử điều chỉnh** → ST-013 còn chờ; icon `tune` + **Điều chỉnh tồn Admin** → ST-012 Sáng đã nối native theo [mốc ST-012](stitch-ST-012-light.md). CTA header giữ site/product hiện tại nếu có, không tự chọn lô. Link đúng mã lô và liên kết trong phần lô mở ST-012 theo site/product/condition/lot_id của lô được chọn, focus đúng ô phân bổ nhưng không tự nhập amount hoặc phân bổ. Không phục hồi Warehouse CRUD WIP hoặc mở writer khác mẫu. Quyền quyết định hiển thị lệnh điều chỉnh theo native tại sạp; lịch sử và dữ liệu đọc không đòi quyền ghi.

Ba KPI, không có TRANSIT hoặc giá:

| Nhãn | Giá trị mẫu | Chú thích mẫu |
| --- | --- | --- |
| Tổng tồn toàn chợ | 1.797,500 kg | Đang nằm tại 14 lô FIFO độc lập theo sạp |
| Bán được (SELLABLE) | 1.760,000 kg | Sẵn sàng xuất bán tại từng sạp riêng biệt |
| Tạm giữ (HOLD) | 37,500 kg | 2 lô chờ kiểm tra · Xử lý qua Điều chỉnh tồn |

Card **Tồn kho theo Sản phẩm + Sạp**, hai bộ chọn **Tất cả sản phẩm** / **Tất cả sạp trong quyền**. Triển khai SearchSelect tra cứu/phân trang theo quyền, giữ hình thức trigger nguồn; không thêm searchbox, lọc condition, chọn mốc thời gian, ảnh hoặc giá ngoài mẫu. Bảng bảy cột, bốn dòng/trang:

| Sản phẩm | Sạp | Số lô tồn | SELLABLE | HOLD | Tổng tồn tại sạp | Chi tiết |
| --- | --- | --- | --- | --- | --- | --- |
| Su su loại 1 | Sạp 1 · Khu A | 2 lô | 202,500 kg | 0,000 kg | 202,500 kg | Xem lô & sổ kho |
| Cà rốt Đà Lạt | Sạp 2 · Khu A | 3 lô | 240,000 kg | 22,500 kg | 262,500 kg | Xem lô & sổ kho |
| Bắp cải trắng | Sạp 3 · Khu B | 2 lô | 144,000 kg | 0,000 kg | 144,000 kg | Xem lô & sổ kho |
| Khoai tây vàng | Sạp 4 · Khu C | 2 lô | 210,000 kg | 15,000 kg | 225,000 kg | Xem lô & sổ kho |

Footer **Hiển thị 1–4 / 12 dòng tồn sản phẩm + sạp**, **Trước**, **Sau**. Link từng dòng cập nhật phần lô ngay dưới, giữ nguyên bảng/KPI/phạm vi; không thay bằng modal hoặc trang chung.

Card dưới có heading mẫu **Chi tiết lô FIFO · Cà rốt Đà Lạt (Sạp 2 · Khu A)**. Bảng năm cột:

| Mã lô FIFO | Ngày nhập | Trạng thái | Tồn còn lại | Sổ kho gần nhất |
| --- | --- | --- | --- | --- |
| CR-041226-001 | 04/12/2026 | SELLABLE | 140,000 kg | Xuất bán 60,000 kg · 05/12 06:20 |
| CR-041226-002 | 04/12/2026 | HOLD | 22,500 kg | Trả hàng nhập HOLD · 05/12 05:10 |

Hai dòng mẫu không phải giới hạn dữ liệu. Mẫu tổng có3 lô nhưng chi tiết chỉ vẽ2; không ép số native theo sự thiếu nhất quán này. Chi tiết thực tế hiện đủ mọi lô×condition dương của đúng sản phẩm/sạp đã chọn, theo FIFO; không cắt hai dòng hoặc giả chứng từ để khớp mẫu. Mặc định chọn dòng đầu của trang native; đối chiếu mẫu bằng thao tác chọn Cà rốt, không hardcode lựa chọn thứ hai cho dữ liệu thật.

## Số đo nguồn (CSS pixel)

| Vùng | x | y | Rộng | Cao |
| --- | ---: | ---: | ---: | ---: |
| Main | 256 | 64 | 1024 | 960 |
| Heading row | 280 | 88 | 976 | 70 |
| Heading text | 280 | 88 | 616,802124 | 70 |
| H1 | 280 | 88 | 616,802124 | 30 |
| Description | 280 | 122 | 616,802124 | 36 |
| Actions | 912,802124 | 114 | 343,197937 | 44 |
| History | 912,802124 | 114 | 153,96875 | 44 |
| Adjust | 1074,770874 | 114 | 181,229172 | 44 |
| KPI grid | 280 | 174 | 976 | 107,333336 |
| KPI1 | 280 | 174 | 314,666687 | 107,333336 |
| KPI2 | 610,666687 | 174 | 314,666687 | 107,333336 |
| KPI3 | 941,333374 | 174 | 314,666687 | 107,333336 |
| List card | 280 | 297,333344 | 976 | 366 |
| List header | 296,666687 | 314 | 942,666687 | 40 |
| List H2 | 296,666687 | 321 | 279,208344 | 26 |
| Filters | 930 | 314 | 309,333344 | 40 |
| Product control | 930 | 314 | 128,666672 | 40 |
| Site control | 1070,666748 | 314 | 168,666672 | 40 |
| List wrapper | 296,666687 | 366 | 942,666687 | 228 |
| List table | 297,333344 | 366,666687 | 941,333374 | 226,666672 |
| List thead | 297,333344 | 366,666687 | 941,333374 | 32,333336 |
| Row1 | 297,333344 | 399 | 941,333374 | 48,666668 |
| Row2 | 297,333344 | 447,666687 | 941,333374 | 48,666668 |
| Row3 | 297,333344 | 496,333344 | 941,333374 | 48,666668 |
| Row4 | 297,333344 | 545 | 941,333374 | 48,333336 |
| Footer | 296,666687 | 606 | 942,666687 | 40,666668 |
| Detail card | 280 | 679,333374 | 976 | 202 |
| Detail header | 296,666687 | 696 | 942,666687 | 26 |
| Detail H2 | 296,666687 | 696 | 416,645844 | 26 |
| Detail link | 1048,239624 | 701 | 191,09375 | 16 |
| Detail wrapper | 296,666687 | 734 | 942,666687 | 130,666672 |
| Detail table | 297,333344 | 734,666687 | 941,333374 | 129,333344 |
| Detail thead | 297,333344 | 734,666687 | 941,333374 | 32,333336 |
| Detail row1 | 297,333344 | 767 | 941,333374 | 48,666668 |
| Detail row2 | 297,333344 | 815,666687 | 941,333374 | 48,333336 |

Cột chính rộng `165,104172 / 130,510422 / 95,083336 / 131,03125 / 120,84375 / 151,916672 / 146,84375`. Cột chi tiết `185,197922 / 133,46875 / 138,75 / 150,15625 / 333,760437`.

Main padding24/gap16. Hàng heading gap16; phần text flex/max-width672/gap4, co tự nhiên để dành chỗ hai nút. Actions gap8. History trắng/border#c1c8c1/padding8×12; primary#254b36/trắng/padding8×16; hai nút min-height44, radius12, gap4/icon15px.

KPI/card trắng/border#c1c8c1/radius16/padding16. KPI gap8/grid gap16; card gap12. Border CSS1px được render0,666667 ở DPR1,5. Wrapper bảng border/radius12; thead nền#f3f4f0. Th padding8×12, td padding12; border-collapse và divider1px. Nguồn dùng nowrap ở bảng chính; giữ chữ đọc được bằng cuộn ngang riêng khi hẹp, không tràn trang. Các cell chứa badge/link có strut mặc định16/24; các token text cụ thể theo dưới.

H1 Plus Jakarta Sans70024/30 tracking−0,2px; H2 cùng font70020/26 tracking−0,1px. Body Be Vietnam Pro40013/18; title60015/20; label60012/16 tracking0,2px; label-sm60011/14 tracking0,2px. KPI Source Code Pro70018/24 tracking−0,2px; số lượng/mã lô60014/20; ngày/lot-count50012/16. Text#1a1c1a, muted#414843, primary#254b36, tertiary#69361d. HOLD0 dùng muted; HOLD dương dùng tertiary. Badge lot-count nền#cde9d7/chữ#516a5c/radius9999/padding4×8; badge SELLABLE cùng nền/chữ nhưng font label-sm; badge HOLD đọc trực tiếp có nền#854d31/chữ#ffc8b0 (không dùng màu lượng HOLD cho chữ badge). Footer padding-top8/border-top, nút32px/padding0×8/gap4/radius12/font11/14.

## Hợp đồng triển khai

Trang mới dùng `/crm/inventory`, activeKey `inventory`, component `Crm/InventoryStock`. Native Office API và web `/crm/inventory/data`, `/sites` cũ được giữ contract; adapter Stitch riêng `/stitch-data`, `/stitch-sites`, `/stitch-products`, `/export`. Không thay scoped `stock.view` theo sạp bằng global `stock.market.view` hoặc cộng TRANSIT vào tổng tại sạp.

Adapter đọc cache native và đối chiếu toàn bộ SITE ledger cùng snapshot, gồm khóa0/missing-cache, trước khi trả lượng. Giữ SITE lịch sử từ transfer cũ, không mở writer điều chuyển. Bất nhất trả409; guard nguồn20.000 trước tổng hợp, không cắt tổng. Số lượng chuỗi thập phân chính xác3 lẻ; tổng và lot-count trên mọi dòng khớp product/site filter trước phân trang. Lot-count đếm distinct(site,lot), không nhân đôi khi một lô có cả SELLABLE/HOLD; HOLD count chỉ lô có HOLD dương. Lô/ngày nhập/biến động mới nhất cùng snapshot và đúng site/lot/condition; ngày nhập chưa biết giữ null, không dùng ngày FIFO ước tính thay ngày nhập thật. Không thêm ảnh, giá vốn, NCC, khách hoặc nguồn chứng từ ngoài quyền.

DTO gồm as_of/basis/filters/scope/summary/stocks/detail/semantics/source_fingerprint. Filters chỉ product_id/site_id/page và cặp detail_product_id/detail_site_id; explicit detail phải là dòng trên trang hiện tại trong filter/phạm vi, sai trả404. Khi đổi filter/trang xóa selection, mặc định dòng đầu. Source fingerprint HMAC ràng buộc actor/scope/facts/product/site, độc lập literal clock/trang/selection; CSV xuất toàn bộ kết quả lọc, kiểm lại quyền sau serialize, không lộ private keys. Tra cứu sản phẩm/sạp20 dòng/search literal%/_ và kiểm quyền cuối nhánh.

Liên kết Dashboard cũ `condition=HOLD` chỉ là yêu cầu chú ý HOLD trên trang mới: server nhận show-only, UI thông báo bảng hiện đủ SELLABLE/HOLD trong phạm vi và đưa focus KPI HOLD. Không tạo filter ẩn, không ghi SELLABLE0 khi thực tế còn hàng. Reader adapter không nhận condition, còn contract API web cũ vẫn giữ.

ST-012 Sáng đã được nối và kiểm native qua [bằng chứng ST-012](../evidence/ST-012-light-20261207.md); ST-013, bản Tối và các gate toàn frame vẫn mở. QA nối cuối đọc HOLD25,5/hai lô, lô đầu18/latest điều chỉnh−4,5 và lô sau7,5/latest receipt gốc; click đúng link lô thứ hai focus ô thứ hai của ST-012 với amount/cả hai phân bổ trống. Header giữ site/product mà không bịa lot_id. Các số đo/kiểm thử ban đầu của ST-008 vẫn là bằng chứng lịch sử riêng; không dùng integration mới để thay tổng8/318 hoặc proof58 bảng cũ. Không thay đổi database ứng dụng nguồn; test/browser riêng được guard trước khi đọc/ghi fixture, không phát sinh backup SQL nguồn.
