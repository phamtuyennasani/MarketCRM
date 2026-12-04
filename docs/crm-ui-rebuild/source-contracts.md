# Baseline nguồn CRM văn phòng — RW00.04 / RW00.05

Baseline này chụp từ Git **`494efc93a1f73e3052f64e2b13fdd1d4dd8f3472`**, sau khi đã phân luồng CRM văn phòng. Không dùng baseline trước khi chặn thao tác tại sạp. File `inventory.json` lịch sử vẫn giữ nguyên để đối chiếu kế hoạch.

Đây là bằng chứng **tĩnh từ mã nguồn**, không phải kết quả duyệt giao diện hay chứng nhận đủ trạng thái chạy thật. Script không import Laravel, không gọi Artisan, HTTP, SQL hoặc server. Không có database ứng dụng nào được đọc hay thay đổi bởi quá trình chụp này.

## Các artifact có phiên bản

Tất cả ở `baselines/494efc9-office/`:

| File | Nội dung |
| --- | --- |
| `route-state-matrix.json` | 147 mẫu GET → 169 tổ hợp tham số hữu hạn; route, middleware, constraint, variant, kênh, wave phụ trách, quyền/mode/state cần kiểm; 138 class và 9 trait Livewire kế thừa, public method/property; consumer của toàn bộ 160 Blade view; nguồn form POST và action |
| `dom-contract.json` | Hook DOM/Alpine/Livewire, tên trường/route và checksum của các nguồn hành vi quan trọng ở revision văn phòng |
| `source-inputs.json` | SHA-256 của từng file nguồn trong Git archive dùng để sinh artifact |
| `manifest.json` | Revision, checksum của ba artifact trên và trạng thái bằng chứng runtime riêng biệt |

Nguồn tên/URI route xuất phát từ route-list lịch sử đã được ghi trong `inventory.json`. Script kiểm lại bằng Git diff rằng `backend/routes`, cấu hình Fortify và provider đăng ký Fortify không đổi từ revision route-list đến revision baseline này. Trường `route_metadata_provenance` ghi rõ kết quả. Điều đó xác nhận tính liên tục của nguồn đăng ký; **không phải route-list runtime mới**.

## Cách đọc ma trận

Mỗi `route_variants[]` có ID ổn định, gồm tên route và các giá trị `{kind}`/`{decision}` khi hữu hạn. `owner_wave` giữ phân công trong inventory. Các route private resource/JSON/redirect vẫn có mặt, không bị tính thành màn hình tương tác. Kênh `field_blocked_office` phải kiểm từ chối cả GET ban đầu và signed snapshot/hydration; không phục hồi biểu mẫu thao tác tại sạp chỉ vì source view cũ vẫn tồn tại.

`livewire_classes` ghi phương thức hiệu lực theo thứ tự subclass → trait → parent, nơi khai báo `render`, view trả về và nguồn guard. Vì vậy Catalog, Identity, Documents và các financial form không bị coi là không có consumer chỉ vì lớp con không khai báo `render`. Public method bao gồm lifecycle/computed/reactive hook: đây là bề mặt cần duyệt, không phải danh sách phương thức đều được Livewire cho gọi như command. `direct_field_denial` chỉ xác nhận câu gọi `OfficeChannel::fieldOnly()` ngay đầu thân method; các guard có điều kiện phải đọc `guard_evidence` và kiểm runtime theo decision.

`single_file_livewire_contracts` bổ sung 5 component trong Blade, gồm profile/security và 2FA đang tắt theo cấu hình. `views[].forms` ghi method HTML, target route, submit Livewire và sự hiện diện của `@csrf`; Livewire form thiếu `method` có fallback HTML mặc định GET nhưng vẫn cần kiểm transport POST của Livewire. Form Fortify, logout và conditional auth form đều có trong danh sách. Đăng ký POST của vendor và middleware transport vẫn cần xác minh runtime. Flutter/API không được suy ra thành quyền thao tác của CRM.

Consumer map hiện phân loại: **138 view có đường đi từ route qua source**, **6 được tham chiếu nhưng chưa nối được đến route đang bật**, **11 chưa tìm thấy consumer tĩnh**, **5 thuộc error renderer**. Không có literal/component reference chưa giải được trong phạm vi parser; điều đó không loại trừ consumer động hoặc do framework/vendor chọn. `dynamic_expressions` ghi các biểu thức không literal nếu tìm thấy. Các Flux icon override, layout mặc định của full-page single-file component, fallback layout và tính năng auth đang tắt vẫn cần audit runtime. Không được đổi nhãn 11 candidate thành “unused đã xác nhận” hay xóa chúng dựa trên artifact này.

`source_permission_candidates`, `source_mode_literals`, `source_signals` và status literal chỉ là bằng chứng hiện diện trong source. Chúng không tự chứng minh điều kiện ACL/mode/state nào thực sự áp dụng cho từng chứng từ. Role profile yêu cầu thử tài khoản manager/leader/staff, giới hạn sạp được giao và quyền bị thu hồi; tên role không tự cấp quyền. Mode `STOCK_ONLY`/`STOCK_AND_CASH` chỉ thử khi domain/chứng từ hỗ trợ. Bộ fixture thực tế vẫn phải xác nhận full, loading, empty, error, permission và các nhánh validation/pending/stale/null/success có liên quan.

## Sinh và kiểm tra

Chạy tại gốc repository:

```sh
python3 scripts/ui/office-contracts.py capture --revision 494efc9
python3 scripts/ui/office-contracts.py verify-manifest
python3 scripts/ui/office-contracts.py check
python3 scripts/ui/office-contracts.py check --only backend/resources/views/livewire/inventory/
```

`capture` chỉ đọc Git revision đã chỉ định, kể cả khi working tree đang được sửa. Khi chuyển mốc hành vi, tạo thư mục baseline mới với `--output`; không ghi đè baseline văn phòng bằng markup vừa viết lại để làm kiểm tra xanh. `verify-manifest` xác nhận checksum artifact nguồn, không chứng nhận runtime.

`check` đối chiếu source hiện tại với hook multiset của từng view. Nó giữ `wire:*`, các hook kiểm thử/command/navigation, Alpine event/state, `name`, `id`, liên kết ARIA, method/action của form, thuộc tính ngữ nghĩa của input và literal `route()`. Thuộc tính được đọc trong HTML tag để tránh nhầm tên biến hoặc văn bản PHP thành hook. Không khóa class CSS, màu, font, khoảng cách hoặc cấu trúc/nesting DOM. File PHP/JS có hành vi tiền, request key, office guard và navigation được kiểm thêm checksum, khác biệt phải có review rõ ràng. Với Blade tài chính/money input, checksum được lưu để đối chiếu; gate tự động dùng hook, hành vi vẫn cần kiểm runtime.

Khi chuyển hook sang component/view mới, cập nhật `presentation-mapping.json` một cách tường minh:

```json
{
  "views": {
    "backend/resources/views/components/crm/example.blade.php": {
      "targets": ["backend/resources/views/components/office/example.blade.php"],
      "reviewed_changes": [
        {
          "attribute": "id",
          "value": "old-anchor",
          "count": 1,
          "disposition": "replaced",
          "reason": "Điểm focus được chuyển sang shell dùng chung.",
          "behavior_evidence": "docs/evidence/<artifact-da-ton-tai>.md"
        }
      ]
    }
  }
}
```

Nếu PHP/JS hành vi được thay đổi, thêm `semantic_reviews["đường/dẫn/file"]` với `reason`, `reviewed_sha256` đúng file hiện được review và `behavior_evidence`. Evidence phải là file thực tồn tại; checker vẫn hiển thị ngoại lệ/review trong kết quả. Một file được tham chiếu chỉ chứng minh review đã có artifact để đọc, không tự chứng minh nội dung review đúng. Không dùng map rỗng `targets` hoặc “đã bỏ hook” làm cách né kiểm chứng nghiệp vụ.

## Gate còn lại

RW00.04/05 **chưa được đóng chỉ bằng các file này**. Cần gắn chỉ mục runtime có revision, checksum và fixture ID cho từng route/variant/role/mode/state áp dụng, gồm deny trên signed snapshot cho action cũ, upload riêng tư, pending → lookup/retry, stale → review mới, canonical decimal, IME/paste/caret, CSV và focus/navigation. Có thể tạo index runtime riêng cùng thư mục evidence; giữ manifest source bất biến để phân biệt hai loại bằng chứng. Browser screenshot chỉ xác nhận màn hình/viewport đã chụp, không thay cho kết quả kiểm nghiệp vụ của state khác.
