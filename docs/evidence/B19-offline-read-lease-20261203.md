# B19 — Hạn đọc offline do server cấp

Ngày03/12/2026. **Backend/API đã kiểm theo phạm vi; Flutter chưa triển khai.** Phát hiện tại B19.05: source/OpenAPI trước đó chưa có `offline_read_until`. Kiểm backend không thay nghiệm thu cache/thiết bị mobile.

`OfflineReadGrant` dùng Clock server, `CRM_OFFLINE_READ_TTL_MINUTES` mặc định480, phạm vi0–1440;0 vô hiệu đọc offline ngay, vẫn cho online. Login và authenticated GET `/me` trả UTC6 `server_time`, `offline_read_until` bằng min(now+TTL, persisted device expiry, persisted PAT expiry). Login refresh DB vì PAT precision giây. Cấu hình sai fail closed, rollback token/device mới. Client không điều khiển hạn.

GET `/me` giữ `data` user, thêm current device/sites/permissions để client phân vùng cache theo chủ/quyền; không trả token. Middleware active/auth.device vẫn bắt PAT thật, đúng chủ, chưa hết hạn/thu hồi. Response private/no-store. Các GET khác không gia hạn; không có token offline để ghi sổ/bỏ qua ACL online.

| Artifact trong `backend/storage/logs` | Profile | Kết quả |
|---|---|---|
| `b14-b19-offline-core-first-junit.xml` | core |20/110 PASS, trước test invalid TTL |
| `b14-b19-offline-core-final-junit.xml` | core |21/113 PASS |
| `b14-b19-offline-full-final-junit.xml` | full |21/113 PASS |

Final mỗi profile gồm7ID mới +14Authentication cũ, không cộng chồng profile. Cover UTC microseconds/clock advance, bỏ qua hạn client,0TTL, cận device/PAT khác precision và hết hạn401, quyền/assignment hiện tại khác loaded relation, revoked device không gia hạn và invalid config rollback. Old auth giữ cookie/transient rejection, unbound/mismatched device, reset/disable/revoke/logout/rate limit/scope.

Scoped Pint PASS; PHPStan final0 tại `.runtime/b19-root-offline-static-final.json`. Sau khi đọc official identifier docs, bỏ `instanceof.alwaysTrue` dư ở controller vì middleware đã bắt PAT. Không giảm middleware/rule hoặc suppress. Các target trên chạy trước tinh chỉnh check dư; broad B19 kiểm lại source cuối theo manifest1634file.

App B23 phải dùng server_time và thời gian trôi đơn điệu, khóa khi không chứng minh được thời gian sau reboot/đổi đồng hồ, hết hạn hoặc đổi chủ; nối mạng kiểm phiên/quyền trước đọc/gửi nháp. Các hành vi thiết bị này **chưa kiểm** tại G-CRM.
