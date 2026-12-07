export const permissionGroups = [
  {
    "label": "Nhóm 1 · Quản trị, Danh mục & Báo cáo (12 quyền)",
    "permissions": [
      {
        "id": "catalog.manage",
        "label": "Quản lý danh mục",
        "scope": "global",
        "deprecated": false,
        "selected": true
      },
      {
        "id": "suppliers.manage",
        "label": "Quản lý NCC",
        "scope": "global",
        "deprecated": false,
        "selected": true
      },
      {
        "id": "customers.manage",
        "label": "Quản lý khách",
        "scope": "global",
        "deprecated": false,
        "selected": true
      },
      {
        "id": "identity.manage",
        "label": "Quản lý tài khoản và vai trò",
        "scope": "global",
        "deprecated": false,
        "selected": false
      },
      {
        "id": "stock.market.view",
        "label": "Xem tồn toàn chợ",
        "scope": "global",
        "deprecated": false,
        "selected": true
      },
      {
        "id": "periods.manage",
        "label": "Quản lý kỳ",
        "scope": "global",
        "deprecated": false,
        "selected": true
      },
      {
        "id": "catalog.view",
        "label": "Xem danh mục",
        "scope": "site",
        "deprecated": false,
        "selected": true
      },
      {
        "id": "suppliers.view",
        "label": "Xem NCC",
        "scope": "site",
        "deprecated": false,
        "selected": true
      },
      {
        "id": "customers.view",
        "label": "Xem khách",
        "scope": "site",
        "deprecated": false,
        "selected": true
      },
      {
        "id": "customers.create",
        "label": "Tạo khách",
        "scope": "site",
        "deprecated": false,
        "selected": true
      },
      {
        "id": "notifications.view",
        "label": "Xem thông báo",
        "scope": "site",
        "deprecated": false,
        "selected": true
      },
      {
        "id": "reports.view",
        "label": "Xem báo cáo",
        "scope": "site",
        "deprecated": false,
        "selected": true
      }
    ]
  },
  {
    "label": "Nhóm 2 · Kho, Giá vốn, Nhập & Điều chuyển (17 quyền)",
    "permissions": [
      {
        "id": "costs.view",
        "label": "Xem giá vốn và lãi gộp",
        "scope": "site",
        "deprecated": false,
        "selected": true
      },
      {
        "id": "costs.manage",
        "label": "Nhập/sửa giá vốn",
        "scope": "site",
        "deprecated": false,
        "selected": false
      },
      {
        "id": "stock.view",
        "label": "Xem tồn tại sạp",
        "scope": "site",
        "deprecated": false,
        "selected": true
      },
      {
        "id": "inventory.adjust",
        "label": "Điều chỉnh kho",
        "scope": "site",
        "deprecated": false,
        "selected": false
      },
      {
        "id": "inventory.count",
        "label": "Lập kiểm kê",
        "scope": "site",
        "deprecated": false,
        "selected": false
      },
      {
        "id": "opening-balances.manage",
        "label": "Nhập/ghi sổ tồn đầu",
        "scope": "site",
        "deprecated": false,
        "selected": true
      },
      {
        "id": "purchase-plans.view",
        "label": "Xem kế hoạch nhập",
        "scope": "site",
        "deprecated": false,
        "selected": true
      },
      {
        "id": "purchase-plans.manage",
        "label": "Lập/sửa kế hoạch nhập",
        "scope": "site",
        "deprecated": false,
        "selected": true
      },
      {
        "id": "goods-receipts.view",
        "label": "Xem thực nhận",
        "scope": "site",
        "deprecated": false,
        "selected": true
      },
      {
        "id": "goods-receipts.create",
        "label": "Xác nhận thực nhận",
        "scope": "site",
        "deprecated": false,
        "selected": false
      },
      {
        "id": "hold.create",
        "label": "Tạm giữ hàng",
        "scope": "site",
        "deprecated": false,
        "selected": false
      },
      {
        "id": "hold.release",
        "label": "Giải tỏa hàng",
        "scope": "site",
        "deprecated": false,
        "selected": false
      },
      {
        "id": "wastage.create",
        "label": "Ghi nhận hao hụt",
        "scope": "site",
        "deprecated": false,
        "selected": false
      },
      {
        "id": "transfers.view",
        "label": "Xem điều chuyển",
        "scope": "site",
        "deprecated": false,
        "selected": true
      },
      {
        "id": "transfers.create",
        "label": "Lập/xuất điều chuyển",
        "scope": "site",
        "deprecated": true,
        "selected": false
      },
      {
        "id": "transfers.receive",
        "label": "Nhận điều chuyển",
        "scope": "site",
        "deprecated": true,
        "selected": false
      },
      {
        "id": "transfers.reconcile",
        "label": "Đối soát điều chuyển",
        "scope": "site",
        "deprecated": true,
        "selected": false
      }
    ]
  },
  {
    "label": "Nhóm 3 · Bán hàng & Ca làm việc (9 quyền)",
    "permissions": [
      {
        "id": "sales.view",
        "label": "Xem đơn bán",
        "scope": "site",
        "deprecated": false,
        "selected": true
      },
      {
        "id": "sales.create",
        "label": "Bán hàng",
        "scope": "site",
        "deprecated": false,
        "selected": false
      },
      {
        "id": "sales.reverse",
        "label": "Đảo đơn sai",
        "scope": "site",
        "deprecated": false,
        "selected": true
      },
      {
        "id": "sales.return",
        "label": "Lập trả hàng",
        "scope": "site",
        "deprecated": false,
        "selected": false
      },
      {
        "id": "sales.prices.correct",
        "label": "Điều chỉnh giá bán",
        "scope": "site",
        "deprecated": false,
        "selected": true
      },
      {
        "id": "shifts.view",
        "label": "Xem ca",
        "scope": "site",
        "deprecated": false,
        "selected": true
      },
      {
        "id": "shifts.open",
        "label": "Mở ca",
        "scope": "site",
        "deprecated": false,
        "selected": false
      },
      {
        "id": "shifts.close.request",
        "label": "Đề nghị chốt ca",
        "scope": "site",
        "deprecated": false,
        "selected": false
      },
      {
        "id": "shifts.close",
        "label": "Xác nhận chốt ca",
        "scope": "site",
        "deprecated": false,
        "selected": false
      }
    ]
  },
  {
    "label": "Nhóm 4 · Tiền, Quỹ & Công nợ (17 quyền)",
    "permissions": [
      {
        "id": "payments.view",
        "label": "Xem tiền/công nợ",
        "scope": "site",
        "deprecated": false,
        "selected": true
      },
      {
        "id": "payments.receive",
        "label": "Ghi nhận thu tiền",
        "scope": "site",
        "deprecated": false,
        "selected": false
      },
      {
        "id": "payments.correct",
        "label": "Sửa phiếu thu",
        "scope": "site",
        "deprecated": false,
        "selected": true
      },
      {
        "id": "refund.approve",
        "label": "Duyệt hồ sơ hoàn",
        "scope": "site",
        "deprecated": false,
        "selected": true
      },
      {
        "id": "refund.pay",
        "label": "Chi hoàn",
        "scope": "site",
        "deprecated": false,
        "selected": false
      },
      {
        "id": "cash.handover",
        "label": "Bàn giao quỹ",
        "scope": "site",
        "deprecated": false,
        "selected": false
      },
      {
        "id": "payments.cutover.manage",
        "label": "Chuẩn bị chuyển sổ tiền",
        "scope": "site",
        "deprecated": false,
        "selected": false
      },
      {
        "id": "receivables.initialize",
        "label": "Nhập công nợ đầu",
        "scope": "site",
        "deprecated": false,
        "selected": true
      },
      {
        "id": "receivables.adjust",
        "label": "Điều chỉnh công nợ",
        "scope": "site",
        "deprecated": false,
        "selected": true
      },
      {
        "id": "cash.view",
        "label": "Xem quỹ",
        "scope": "site",
        "deprecated": false,
        "selected": true
      },
      {
        "id": "cash.sources.confirm",
        "label": "Xác nhận nguồn quỹ",
        "scope": "site",
        "deprecated": false,
        "selected": false
      },
      {
        "id": "cash.sessions.open",
        "label": "Xác nhận tiền đầu ca",
        "scope": "site",
        "deprecated": false,
        "selected": false
      },
      {
        "id": "cash.sessions.fund",
        "label": "Nhận cấp thêm quỹ",
        "scope": "site",
        "deprecated": false,
        "selected": false
      },
      {
        "id": "cash.count",
        "label": "Nhập/trình kiểm quỹ",
        "scope": "site",
        "deprecated": false,
        "selected": false
      },
      {
        "id": "cash.count.approve",
        "label": "Duyệt kiểm quỹ",
        "scope": "site",
        "deprecated": false,
        "selected": true
      },
      {
        "id": "cash.remit",
        "label": "Giao nhận nộp tiền",
        "scope": "site",
        "deprecated": false,
        "selected": true
      },
      {
        "id": "cash.handover.resolve",
        "label": "Xử lý bàn giao thiếu",
        "scope": "site",
        "deprecated": false,
        "selected": true
      }
    ]
  }
] as const;
