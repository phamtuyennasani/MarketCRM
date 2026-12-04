# CRM office — foundation và pilot tồn kho, 04/12/2026

Nguồn đầu vào `494efc93a1f73e3052f64e2b13fdd1d4dd8f3472`; kết quả thuộc working diff của commit chứa tài liệu này. Đây là checkpoint triển khai, **chưa hoàn thành đợt viết lại toàn CRM**. RW13/46; B210/278 và Flutter0/68 không đổi. Office rollout hiện chỉ bật ở sandbox bằng `CRM_UI_OFFICE_STOCK=true`, mặc định server vẫn legacy trong thời gian chuyển đổi.

## Đầu ra đã kiểm

- Baseline văn phòng bất biến ở [494efc9-office](../crm-ui-rebuild/baselines/494efc9-office/manifest.json):147GET/169variants,160views,138classes/9traits,5SFC,2202hooks. [Contract checker](../../scripts/ui/office-contracts.py) và checksum manifest PASS. Đây là inventory/contract tĩnh, không phải169variants đã chạy. [Index runtime ban đầu](../crm-ui-rebuild/baselines/494efc9-office/runtime-evidence-index.json) gắn checksum117PNG+metadata.
- [Năm prototype](../crm-ui-rebuild/prototypes/README.md),23PNG và96render checks có dữ liệu fixture. Bố cục riêng cho overview/list/document/form/approval; loading/empty/error/restricted/pending/stale đúng họ màn. [Review độc lập](CRM-office-design-review-20261204.md) đã được xử lý; [DESIGN.md](../../DESIGN.md) khóa để nhân rộng.
- Bộ `components/office`, token/base/shell/components/pages, entry office riêng; sidebar nhóm theo nhiệm vụ và ACL, utility/account/mobile drawer. Giữ skip-link, `#crm-main-content`, money-input, navigation feedback và contract financial-command. Input/select/textarea merge ARIA và chuyển wire/name/dusk tới native control; test phát hiện trường hợp caller đã có ARIA.
- `Presentation` chọn view/shell cùng module. Head nạp đúng một presentation bundle; chuyển ranh giới dùng full visit, có server-owned path map, không đổi route/quyền. Test bật/tắt thật và native click cả hai chiều.
- `productBalancesForSites` cộng toàn bộ lô theo `(site_id, product_id)` trước pagination, có summary toàn bộ kết quả cùng snapshot. SELLABLE/HOLD tách rõ, TRANSIT không vào tồn tại sạp; giữ decimal/as_of/ACL và API lô hiện hữu. Tìm tên tiếng Việt hỗ trợ mã sản phẩm ASCII.
- [Stock office view](../../backend/resources/views/livewire/office/inventory/stock/index.blade.php): một dòng sản phẩm/sạp, filter trong URL, loading giữ chỗ, empty/error, chi tiết lô/FIFO/lịch sử phân trang riêng, chọn/đóng trả focus và cuộn tới căn cứ. Dùng formatter chuỗi chuẩn Việt Nam:100.000+100.000 thành **200kg**, không đổi payload hoặc ledger.

## Kiểm chứng thực chạy

MySQL test9.6.0/13316, schema slot biệt lập; native Chrome Headless Shell/ChromeDriver153.0.8010.52. Các runner private guard đúng danh tính trước dọn fixture. Database nguồn không làm fixture.

| Phạm vi | Kết quả cuối |
|---|---|
| Inventory: query mới, stock office, API, transit, local read scope và legacy UI |35tests/375assertions PASS |
| Rollout/bundle/ACL/ARIA primitive |4tests/52assertions PASS |
| Signed old snapshots và office cash guards |6tests/69assertions PASS |
| Native stock: totals, detail, URL, empty/loading/error, keyboard, close focus,7sizes/themes, asset boundary và Back/Forward |1test/41assertions PASS |
| Native4roles/current stock shell, responsive/theme/system |1test/380assertions PASS,117PNG |
| Source contract/checksum manifest |160views/7behavior sources PASS; review app.js import và2hook tab tồn theo lô được thay bằng detail |
| Build/Pint/PHPStan |PASS; PHPStan toàn source0errors |
| Prototype render |96checks,0layout/label/runtime errors; dialog/menu Escape/focus, no-script và pending note |
| Token contrast |20pairs light/dark PASS theo ngưỡng từng cặp; text tối thiểu4.597:1 |

[Kết quả theo test ID và lượt](../crm-ui-rebuild/foundation-test-results.json), [token pairs](../crm-ui-rebuild/office-token-contrast.json). Không cộng baseline/final/rerun thành số test khác nhau. Native hiện hành gồm2test/421assertions; baseline cũ cùng test ID được giữ làm giai đoạn tham chiếu riêng.

Ảnh: [baseline trước chuyển](assets/crm-ui-rw-baseline-20261204/screens.json), [matrix hiện hành](assets/crm-ui-rw-office-foundation-20261204/screens.json), [stock desktop](assets/crm-office-stock-20261204/full-desktop.png), [mobile](assets/crm-office-stock-20261204/full-light-390x844.png), [chi tiết](assets/crm-office-stock-20261204/lots-desktop.png), [loading](assets/crm-office-stock-20261204/loading-desktop.png).

Lệnh thực chạy qua private runner (credential không lưu trong artifact):

```sh
scripts/php.sh .runtime/verify-b18-final.php commands full rw-stock-office-final tests/Feature/Core/Inventory/StockOfficeUiTest.php tests/Feature/Core/Inventory/ProductStockQueryTest.php tests/Feature/Core/Inventory/UiTest.php tests/Feature/Core/Inventory/AuthorizedReadSitesTest.php tests/Feature/Core/Inventory/ApiTest.php tests/Feature/Core/Inventory/TransitQueriesTest.php
scripts/php.sh .runtime/verify-b18-final.php schema full rw-office-presentation-final tests/Feature/Core/Inventory/OfficePresentationTest.php
scripts/php.sh .runtime/rw-receipt-feature.php schema full rw-office-guards tests/Feature/Core/Sales/OfficeSnapshotTest.php tests/Feature/Payments/CashClose/OfficeChannelTest.php
CRM_UI_OFFICE_STOCK=true scripts/php.sh .runtime/rw-browser.php rw-office-stock-history-final tests/Browser/Design/OfficeStockTest.php
CRM_UI_OFFICE_STOCK=true CRM_UI_CAPTURE_STAGE=rw-office-foundation-20261204 scripts/php.sh .runtime/rw-browser.php rw-office-foundation-progress-fixed tests/Browser/Design/FinalUiReviewTest.php
python3 scripts/ui/office-contracts.py check
python3 scripts/ui/office-contracts.py verify-manifest
npm --prefix backend run build
scripts/php.sh backend/vendor/bin/phpstan analyse --configuration=backend/phpstan.neon --memory-limit=1G --no-progress
```

## Các lượt phát hiện lỗi và phạm vi còn mở

Lượt baseline đầu bị guard từ chối vì private MySQL chưa bật native FK; chủ sở hữu dừng đúng daemon13316, khởi động lại với `innodb_native_foreign_keys=ON`, rồi test PASS. Không đổi server nguồn. Query test bắt lỗi collation tìm tiếng Việt trên mã ASCII; sửa bằng biểu thức CONVERT với parameter binding. Root feature bắt regex main sai vì Flux main là div; sửa assertion theo anchor thực và thêm `role=main`. Review bắt viền control quá nhạt, selected-row secondary contrast, trùng ARIA và detail focus ngoài viewport; đã sửa/test. Vòng native cuối bắt thanh progress bị style `:root` của Livewire đè về xanh mặc định; token alias trực tiếp trên office body đã sửa và117ảnh rerun PASS. PHPStan10finding về type/aggregate nullsafe đã được sửa, không ignore/baseline.

Hallmark [CSS dự án sở hữu](../crm-ui-rebuild/office-owned-sloplint.json):0FAIL/REFLEX/WARN. [Entry cùng import Flux](../crm-ui-rebuild/office-entry-sloplint.json) còn11finding nguồn vendor về transition-all/height, spacing và màu backdrop. Office có override runtime tương ứng; **không gọi toàn entry static PASS**. Hallmark render tier thiếu Puppeteer và không chạy; Dusk/CDP là bằng chứng render độc lập. Không sửa vendor hoặc cài dependency để làm linter xanh.

RW00.03 đã bổ sung [legacy read/command states](assets/crm-ui-rw-baseline-states-20261204/README.md):3native tests/99assertions,10ảnh. Giữ rõ giới hạn manager/light và recoverybanner ở phía trên vùng ảnh. RW00.04/05 full runtime role/mode/state matrix, production component gallery, zoom/IME/screen reader và các biến thể điều hướng chưa chạy ở module còn lại còn mở theo checklist. Các pilot receipt/count/plans đang được làm riêng, không tính kết quả chưa nghiệm thu vào checkpoint này. Không xóa lớp UI cũ khi còn consumer/rollback.

## Database và lưu mốc

Readonly fingerprint nguồn localhost3306/marketcrm_dev/MySQL8.4.13 trước và sau đều `c920976651adf8fa805d3d5d67e681286319776aa0338e804f58748b12bd92d4`. `cache`/`sessions` đã khác backup gần nhất ngay từ đầu lượt và không đổi trong hạng mục; source/domain/schema không bị ghi bởi công việc này. Không tạo SQL mới hoặc dọn backup cũ. Mọi fixture ở sandbox13316 riêng.

Commit/push theo upstream main; hash của commit chứa file này được đối chiếu với remote ở thông báo lưu mốc. Các sửa pilot đang chạy song song chưa kiểm native được để ngoài checkpoint foundation.
