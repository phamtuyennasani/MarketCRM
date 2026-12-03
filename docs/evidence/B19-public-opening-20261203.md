# B19 — Mở ca tiền công khai và tra kết quả

Ngày 03/12/2026. **Phạm vi mở ca đã kiểm; chưa phải G-CRM.** PHP8.4.27, MySQL9.6 native FK ON/FK checks1, database thử riêng. Không nâng/reset database phát triển. Source: [manifest 13 file](B19-public-opening-source-20261203.sha256); đây là manifest phạm vi này, không thay source manifest toàn B19.

## Kết quả và hợp đồng

`shifts.open` giữ một outer CommandRunner: Calendar → Site → kiểm lại ACL/admission → Shift → CashSession/source uses/OPENING → projection/audit/result. Full/null binding giữ core không query bảng tiền. CASH bắt buộc xác nhận opening0 hoặc tổng nguồn dương; STOCK_ONLY từ chối nhánh opening. Client không chọn mode/epoch. UUID lowercase, tập nguồn kiểm trùng rồi sort, người chịu trách nhiệm thiếu/null được chuẩn hóa thành actor trước hash CASH. Cùng tập nguồn đổi thứ tự/case replay cùng kết quả.

Kết quả giữ 6 field ca và nested `cash_session`; version ngoài của ca, bên trong của quỹ. Initial cash version1/sequence1. Replay/lookup kiểm quyền đọc hiện tại, giữ tiền/version lúc mở dù đã cấp quỹ/kiểm đếm/đóng; tắt runtime hoặc mất quyền ghi không tự chặn lịch sử. Không lộ cash sidecar khi thiếu cash.view. Lookup core owner-only, pending202, missing404, strict kết quả STOCK_ONLY không nhận sidecar giả.

| Artifact trong `backend/storage/logs` | Kết quả |
|---|---|
| `b14-b19-core-opening-first-junit.xml` | 43/337 PASS; nhóm Core/Shifts, gồm 3 lookup mới trước tinh chỉnh assertion static |
| `b14-b19-core-lookup-final-junit.xml` | 3/18 PASS, lookup cuối sau tinh chỉnh assertion |
| `b14-b19-public-opening-second-junit.xml` | 17/111 PASS; 9 public opening mới + 8 FinanceSurfaces cũ |
| `b14-b19-public-handover-final-junit.xml` | 1/13 PASS, 27.401731s |
| `b14-b19-public-opening-concurrency-final-junit.xml` | 6/108 PASS, 38.058549s |

Không cộng các lượt chồng ID thành tổng test riêng. Public admission cover zero, canonical two-source positive, missing/opening forbidden, ba rollback boundaries sau Shift/source-use/event, runtime-off read replay và thu hồi quyền. Handover dùng hai khoản NEXT_SHIFT thực nhận200000+300000 và nguồn manager100000, mở600000, cấp thêm50000, bắt đầu đếm650000; replay/lookup vẫn600000 và nguồn được proof qua consumer kiểm đếm.

Sáu races dùng hai PHP PID/PDO connection thật, giữ Site lock và quan sát PROCESSLIST: hai open tranh một nguồn; cùng key chờ commit/replay; opening đối đầu funding cùng HANDOVER source; thu hồi shifts.open; thu hồi cash.view; tắt capability điểm lúc chờ khóa. Kiểm một winner/use/claim, loser không thêm ca/quỹ, transaction writer/report về0, FK1, worker SHA khớp và cash reconcile sạch. Races này dùng fixture tài chính đã có từ B13–B17 để kiểm public opening; dry run chuyển sổ thực core22→full28 có artifact riêng của [source/cutover](B19-cutover-source-and-concurrency-20261203.md).

Scoped PHPStan cuối `b19-root-seventh-static.json`: **0 errors**; Pint PASS trên 13 file. Đây là kiểm phạm vi, chưa thay static toàn backend.

## Attempts giữ nguyên

- Public first:17/105,16PASS/1ERROR do `site_id exists` chạy trước chuẩn hóa UUID uppercase. Sửa thứ tự validation: validate cấu trúc/UUID → canonical → exists; second17/111 PASS.
- Race first:6/91,5PASS/1ERROR do fixture tắt setting nhưng giữ epoch/actor/time, vi phạm native `payment_settings_state_check`. Sửa fixture về disabled shape hợp lệ; second6/108 PASS. Final6/108 chạy lại sau IO/config guard và typed query của worker/harness.
- Handover first1/13 PASS; final chạy lại sau typed `whereKey()->firstOrFail()` để PHPStan suy đúng model.
- Static sixth lỗi worker memory128M; chạy lại bằng CLI `--memory-limit=1G` đạt0. Không giảm level, bỏ rule hoặc baseline. Các diagnostics trước về IO false/model collection được sửa bằng guard và query có kiểu rõ ràng.

Original JUnit/logs giữ trong vùng runtime bị gitignore; chỉ bản evidence/manifest này đưa vào source. B19 broad, UI/native, upgrade/full restore, OpenAPI và139 nghiệm thu CRM/API phải đối chiếu riêng trước đóng gate.
