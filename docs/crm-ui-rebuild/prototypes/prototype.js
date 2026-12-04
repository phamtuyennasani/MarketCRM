/* Offline design workbench. Fixture UI only, no application endpoints or transactions. */
'use strict';
const qs = new URLSearchParams(location.search);
const screenNames = { overview: 'Tổng quan quản lý', stock: 'Tồn kho', receipt: 'Phiếu thu PT-0412-007', purchase: 'Kế hoạch nhập KH-0412-026', approval: 'Kiểm kê KK-0412-018' };
const states = ['full', 'loading', 'empty', 'error', 'restricted', 'pending', 'stale'];
let screen = Object.hasOwn(screenNames, qs.get('screen')) ? qs.get('screen') : 'overview';
let state = states.includes(qs.get('state')) ? qs.get('state') : 'full';
let theme = ['light', 'dark', 'system'].includes(qs.get('theme')) ? qs.get('theme') : 'system';
const main = document.getElementById('main');
const screenControl = document.getElementById('screen-control');
const stateControl = document.getElementById('state-control');
const themeControl = document.getElementById('theme-control');
const commandDrafts = { purchase: {}, approval: {} };
const canCommand = () => screen === 'purchase' || screen === 'approval';
function keepCommandDraft() {
  if (!canCommand()) return;
  for (const field of main.querySelectorAll('input[name],select[name],textarea[name]')) commandDrafts[screen][field.name] = field.value;
}
const table = (caption, heads, rows, footer = '') => `<p class="table-scroll-hint">Cuộn ngang để xem đủ cột.</p><div class="table-scroll" tabindex="0" role="region" aria-label="${caption}"><table><caption class="sr-only">${caption}</caption><thead><tr>${heads.map(h => `<th scope="col"${h.n ? ' class="numeric"' : ''}>${h.t}</th>`).join('')}</tr></thead><tbody>${rows}</tbody>${footer ? `<tfoot>${footer}</tfoot>` : ''}</table></div>`;
const metric = (label, value, note = '', tone = '') => `<div><dt>${label}</dt><dd class="${tone}">${value}${note ? `<small>${note}</small>` : ''}</dd></div>`;
const button = (text, kind = '', attrs = '') => `<button type="button" class="${kind}" ${attrs}>${text}</button>`;
const showInfo = text => {
  document.getElementById('simulation-text').textContent = text;
  document.getElementById('simulation').showModal();
};
function heading() {
  const descriptions = {
    overview: 'Theo dõi kinh doanh và các hồ sơ cần xem.',
    stock: 'Tổng tồn theo sản phẩm tại từng sạp.',
    receipt: 'Xem căn cứ, phân bổ và lịch sử chứng từ.',
    purchase: 'Lập và gửi kế hoạch cho người nhận hàng tại sạp.',
    approval: 'Đối chiếu số đã gửi và xem căn cứ trước khi quyết định.'
  };
  const crumbs = { stock: 'Kho và điều chuyển', receipt: 'Tiền và công nợ / Phiếu thu', purchase: 'Đơn hàng và nhập hàng / Kế hoạch nhập', approval: 'Kho và điều chuyển / Kiểm kê kho' };
  const knownData = ['full', 'pending', 'stale'].includes(state);
  const fallbackTitles = { receipt: 'Chi tiết phiếu thu', purchase: 'Kế hoạch nhập', approval: 'Duyệt kiểm kê kho' };
  const title = knownData ? screenNames[screen] : (fallbackTitles[screen] || screenNames[screen]);
  return `${crumbs[screen] ? `<p class="breadcrumb">${crumbs[screen]}</p>` : ''}<header class="page-heading"><div><div class="heading-title"><h1>${title}</h1>${knownData && screen === 'approval' ? '<span class="badge badge-warning">Chờ duyệt</span>' : ''}${knownData && screen === 'receipt' ? '<span class="badge badge-success">Đã ghi sổ</span>' : ''}${knownData && screen === 'purchase' ? '<span class="badge">Bản nháp</span>' : ''}</div><p>${descriptions[screen]}</p></div></header>`;
}
function filters(isStock = false) {
  return `<form class="toolbar" data-local-filter>${isStock ? '<label class="search">Sản phẩm<input id="stock-search" type="search" name="product" autocomplete="off" placeholder="Tìm sản phẩm"></label>' : ''}<label>Sạp<select name="site"><option>${isStock ? 'Sạp A' : 'Tất cả sạp'}</option>${!isStock ? '<option>Sạp A</option><option>Sạp B</option>' : '<option>Tất cả sạp</option><option>Sạp B</option>'}</select></label>${isStock ? '<label>Tình trạng<select name="condition"><option>Tất cả tình trạng</option><option>Bán được</option><option>Tạm giữ</option></select></label>' : '<label>Từ ngày<input type="date" name="from" value="2026-11-28"></label><label>Đến ngày<input type="date" name="to" value="2026-12-04"></label>'}<button type="submit" class="${isStock ? '' : 'button-primary'}">Áp dụng</button></form>`;
}
function overview() {
  const values = [52, 71, 66, 84, 62.5, 74, 77];
  const labels = ['5,2', '7,1', '6,6', '8,4', '6,25', '7,4', '7,7'];
  const dates = ['28/11', '29/11', '30/11', '01/12', '02/12', '03/12', '04/12'];
  const chart = `<div class="chart" role="img" aria-label="Doanh thu từ 28/11 đến 04/12 lần lượt 5,2; 7,1; 6,6; 8,4; 6,25; 7,4; 7,7 triệu đồng">${values.map((n, i) => `<div class="bar-col"><span class="bar-value">${labels[i]}</span><div class="bar" style="height:${n}%"></div><span class="bar-date">${dates[i]}</span></div>`).join('')}</div><details class="footnote"><summary>Xem dữ liệu biểu đồ</summary><dl class="details-grid">${labels.map((n, i) => `<div><dt>${dates[i]}</dt><dd>${n} triệu đồng</dd></div>`).join('')}</dl></details>`;
  const rows = [
    ['Sạp A', '20.400.000', '17.300.000', '3.100.000'],
    ['Sạp B', '16.250.000', '14.100.000', '2.150.000'],
    ['Sạp C', '12.000.000', '9.800.000', '2.200.000']
  ].map(r => `<tr><th scope="row">${r[0]}</th>${r.slice(1).map(n => `<td class="numeric">${n} đ</td>`).join('')}</tr>`).join('');
  return `${filters()}<dl class="metrics">${metric('Doanh thu ròng', '48.650.000 đ')}${metric('Tiền đã thu', '41.200.000 đ')}${metric('Công nợ khách hàng', '7.450.000 đ')}${metric('Tồn có thể bán', '2.486,500 kg')}</dl><div class="overview-grid"><section class="section"><div class="section-heading"><h2>Doanh thu trong kỳ</h2><span class="footnote">Triệu đồng</span></div>${chart}</section><section class="section"><h2>Cần xem</h2><div class="queue-list">${button('Duyệt kiểm kê kho<small>Đối chiếu số đếm và bằng chứng đã gửi.</small>', '', 'data-screen="approval"')}${button('Duyệt kiểm đếm quỹ<small>Xem biên bản và số chênh lệch.</small>', '', 'data-info="Liên kết hàng chờ có sẵn, chỉ hiển thị khi có quyền. Workbench không tải dữ liệu quỹ."')}${button('Đối soát bàn giao<small>Kiểm tra trách nhiệm đối với chênh lệch.</small>', '', 'data-info="Liên kết hồ sơ có sẵn, chỉ hiển thị khi có quyền. Không xác nhận giao nhận tiền ở màn tổng quan."')}</div></section></div><section class="section"><div class="section-heading"><h2>Kinh doanh theo sạp</h2>${button('Xem báo cáo', 'button-quiet', 'data-info="Báo cáo mở với cùng filter và mốc dữ liệu. Trong prototype đây chỉ là liên kết mô phỏng."')}</div>${table('Kinh doanh theo sạp trong kỳ', [{ t: 'Sạp' }, { t: 'Doanh thu ròng', n: true }, { t: 'Đã thu', n: true }, { t: 'Công nợ', n: true }], rows, '<tr><th scope="row">Tổng cộng</th><td class="numeric">48.650.000 đ</td><td class="numeric">41.200.000 đ</td><td class="numeric">7.450.000 đ</td></tr>')}</section>`;
}
function stock() {
  const data = [['Bắp cải', '200,000', '200,000', '0,000'], ['Cà rốt', '350,500', '300,500', '50,000'], ['Cải thìa', '220,000', '185,000', '35,000'], ['Khoai tây', '500,000', '500,000', '0,000']];
  const rows = data.map((r, i) => `<tr data-product="${r[0].toLocaleLowerCase('vi')}"><th scope="row">${r[0]}</th><td>Sạp A</td><td class="numeric strong accent">${r[1]}</td><td class="numeric">${r[2]}</td><td class="numeric${r[3] !== '0,000' ? ' warning' : ''}">${r[3]}</td><td>${button('Chi tiết', 'table-link', i === 0 ? 'data-lot-detail aria-label="Chi tiết Bắp cải tại Sạp A"' : `data-info="Chi tiết ${r[0]} tại Sạp A sẽ hiển thị phân bổ các lô, lịch sử và chứng từ nguồn theo quyền."`)}</td></tr>`).join('');
  return `${filters(true)}<dl class="metrics">${metric('Sản phẩm tại sạp', '4')}${metric('Tồn tại sạp', '1.270,500 kg', 'Bán được + tạm giữ')}${metric('Bán được', '1.185,500 kg')}${metric('Tạm giữ', '85,000 kg')}</dl>${table('Tồn kho tổng hợp theo sản phẩm tại Sạp A', [{ t: 'Sản phẩm' }, { t: 'Sạp' }, { t: 'Tồn (kg)', n: true }, { t: 'Bán được (kg)', n: true }, { t: 'Tạm giữ (kg)', n: true }, { t: 'Chi tiết' }], rows, '<tr><th scope="row" colspan="2">Tổng cộng</th><td class="numeric">1.270,500</td><td class="numeric">1.185,500</td><td class="numeric">85,000</td><td></td></tr>')}<div class="pagination"><span>Hiển thị 1–4 trong 4 sản phẩm</span><div class="button-row"><button type="button" disabled aria-label="Trang trước">Trước</button><button type="button" aria-current="page">1</button><button type="button" disabled aria-label="Trang sau">Sau</button></div></div><div class="context-note"><p><strong>Chi tiết tồn</strong> <span class="muted">Mở sản phẩm để xem phân bổ theo lô và lịch sử. Hai lô Bắp cải 100 + 100 kg được gộp thành một dòng 200 kg.</span></p></div>`;
}
function receipt() {
  return `<dl class="record-meta"><div><dt>Khách hàng</dt><dd>Cửa hàng Hoa Mai</dd></div><div><dt>Sạp</dt><dd>Sạp A</dd></div><div><dt>Ghi sổ lúc</dt><dd>10:24, 04/12/2026</dd></div><div><dt>Người thực hiện</dt><dd>Nhân viên A</dd></div></dl><div class="record-layout"><article class="record-main"><div class="amount-display">3.500.000 đ<small>Số tiền đã ghi sổ</small></div><section class="record-section"><h2>Căn cứ phiếu thu</h2><dl class="details-grid"><div><dt>Hình thức</dt><dd>Tiền mặt</dd></div><div><dt>Phân loại</dt><dd>Thanh toán công nợ</dd></div><div><dt>Khách hàng</dt><dd>KH-008, Cửa hàng Hoa Mai</dd></div><div><dt>Chứng từ nguồn</dt><dd>PT-0412-007</dd></div></dl></section><section class="record-section"><h2>Phân bổ theo chứng từ</h2>${table('Phân bổ số tiền phiếu thu', [{ t: 'Đơn nguồn' }, { t: 'Ngày đơn' }, { t: 'Đã phân bổ', n: true }], '<tr><th scope="row">DH-0412-012</th><td>04/12/2026</td><td class="numeric">2.100.000 đ</td></tr><tr><th scope="row">DH-0312-045</th><td>03/12/2026</td><td class="numeric">1.400.000 đ</td></tr>', '<tr><th scope="row" colspan="2">Tổng phân bổ</th><td class="numeric">3.500.000 đ</td></tr>')}</section><section class="record-section"><h2>Lịch sử chứng từ</h2><div class="timeline-entry"><span>Đã ghi nhận phiếu thu<small>Nhân viên A, ứng dụng tại sạp</small></span><time>10:24, 04/12/2026</time></div><div class="timeline-entry"><span>Đã phân bổ vào công nợ<small>2 đơn hàng nguồn</small></span><time>10:24, 04/12/2026</time></div></section></article><aside class="record-aside"><h2>Quản lý chứng từ</h2><p class="muted">Chứng từ đã ghi sổ giữ nguyên. Nếu phát hiện sai, lập hồ sơ điều chỉnh có căn cứ.</p><div class="button-stack">${button('Lập hồ sơ sửa phiếu thu', '', 'data-info="Mở quy trình quản lý hồ sơ sửa phiếu thu theo quyền. Không sửa trực tiếp số đã ghi sổ."')}${button('Về danh sách phiếu thu', 'button-quiet', 'data-info="Trở về danh sách với bộ lọc đã giữ. Workbench chưa kết nối danh sách thật."')}</div><p class="footnote">Việc thu tiền diễn ra trên ứng dụng tại sạp. Màn này phục vụ tra cứu và xử lý hồ sơ quản lý.</p></aside></div>`;
}
function purchase() {
  const locked = state === 'pending' || state === 'stale';
  return `<dl class="record-meta"><div><dt>Sạp nhận dự kiến</dt><dd>Sạp A</dd></div><div><dt>Người lập</dt><dd>Minh Anh</dd></div><div><dt>Cập nhật</dt><dd>15:12, 04/12/2026</dd></div></dl><form data-command-form class="record-layout"><div class="record-main"><fieldset ${locked ? 'disabled' : ''} class="unboxed-fieldset"><legend class="sr-only">Thông tin kế hoạch nhập</legend><section class="record-section"><h2>Thông tin kế hoạch</h2><div class="form-grid"><label>Nhà cung cấp <span class="sr-only">bắt buộc</span><select name="supplier" required><option value="demo">Nhà cung cấp An Nhiên</option></select></label><label>Sạp nhận dự kiến<select name="site" required><option value="a">Sạp A</option><option value="b">Sạp B</option></select></label><label>Ngày nhận dự kiến<input type="date" name="expected_date" value="2026-12-05" required></label><label>Mã tham chiếu<input name="reference" value="KH-0412-026" readonly></label></div></section><section class="record-section"><div class="section-heading"><h2>Hàng dự kiến</h2><span class="footnote">Khối lượng kg</span></div>${table('Dòng kế hoạch nhập, dữ liệu thử', [{ t: 'Sản phẩm' }, { t: 'Dự kiến (kg)', n: true }, { t: 'Giá dự kiến', n: true }], '<tr><th scope="row">Bắp cải</th><td class="numeric"><label class="sr-only" for="qty-cabbage">Khối lượng Bắp cải dự kiến</label><input id="qty-cabbage" class="input-numeric" name="cabbage_qty" value="200,000" inputmode="decimal" required></td><td class="numeric">Chưa có giá</td></tr><tr><th scope="row">Cà rốt</th><td class="numeric"><label class="sr-only" for="qty-carrot">Khối lượng Cà rốt dự kiến</label><input id="qty-carrot" class="input-numeric" name="carrot_qty" value="150,500" inputmode="decimal" required></td><td class="numeric">Chưa có giá</td></tr>', '<tr><th scope="row">Tổng dự kiến</th><td class="numeric">350,500</td><td class="numeric">Chưa xác định</td></tr>')}<p class="footnote">Giá chưa có được giữ là chưa xác định, không quy thành 0 đ.</p></section><section class="record-section"><label for="purchase-note">Ghi chú kế hoạch</label><textarea id="purchase-note" name="note">Ưu tiên giao trong buổi sáng. Người nhận tại sạp xác nhận hàng thực tế qua ứng dụng.</textarea></section></fieldset></div><aside class="record-aside"><h2>Kiểm tra và gửi</h2><dl class="purchase-summary"><div><dt>Nhà cung cấp</dt><dd>An Nhiên</dd></div><div><dt>Sản phẩm</dt><dd>2</dd></div><div><dt>Lượng dự kiến</dt><dd>350,500 kg</dd></div><div><dt>Tiền dự kiến</dt><dd>Chưa xác định</dd></div></dl><div class="button-stack"><button type="submit" class="button-primary" ${locked ? 'disabled' : ''}>Gửi kế hoạch</button>${button('Lưu bản nháp', '', locked ? 'disabled' : 'data-info="Bản mẫu không gửi dữ liệu. Khi triển khai, lưu nháp theo quyền và trạng thái kế hoạch hiện có."')}${button('Hủy kế hoạch', 'button-danger', locked ? 'disabled' : 'data-info="Khi triển khai, hủy kế hoạch cần kiểm quyền, trạng thái và xác nhận hậu quả."')}</div><p class="footnote">Đây là kế hoạch, không ghi nhận hàng thực nhập. Lượng nhận và giá thực tế được xác nhận theo luồng tại sạp.</p><details class="secondary-decisions"><summary>Thao tác quản lý khác</summary><p class="footnote">Xuất hiện trên hồ sơ đã có khi đủ quyền và đúng trạng thái.</p>${button('Sao chép kế hoạch', 'button-quiet', 'data-info="Sao chép tạo kế hoạch nháp mới theo quyền; giữ liên kết nguồn."')}${button('Đóng phần còn thiếu', 'button-quiet', 'data-info="Chỉ dùng ở trạng thái hỗ trợ, theo điều kiện domain; không xác nhận hàng thực nhận."')}</details></aside></form>`;
}
function approval() {
  const locked = state === 'pending' || state === 'stale';
  return `<dl class="record-meta"><div><dt>Sạp</dt><dd>Sạp A</dd></div><div><dt>Người gửi</dt><dd>Nhân viên A</dd></div><div><dt>Gửi lúc</dt><dd>16:42, 04/12/2026</dd></div><div><dt>Kỳ</dt><dd>Ngày 04/12/2026</dd></div></dl><div class="record-layout"><article class="record-main"><dl class="metrics">${metric('Tồn sổ', '1.125,500', 'kg')}${metric('Thực đếm', '1.123,000', 'kg')}${metric('Chênh lệch', '-2,500', 'kg', 'warning')}</dl><section class="record-section"><h2>Đối chiếu số lượng</h2>${table('Số kiểm kê đã gửi, chỉ đọc', [{ t: 'Sản phẩm' }, { t: 'Tồn sổ (kg)', n: true }, { t: 'Thực đếm (kg)', n: true }, { t: 'Chênh lệch (kg)', n: true }], '<tr><th scope="row">Bắp cải</th><td class="numeric">480,000</td><td class="numeric">479,000</td><td class="numeric warning">-1,000</td></tr><tr><th scope="row">Cà rốt</th><td class="numeric">350,500</td><td class="numeric">350,000</td><td class="numeric warning">-0,500</td></tr><tr><th scope="row">Cải thìa</th><td class="numeric">295,000</td><td class="numeric">294,000</td><td class="numeric warning">-1,000</td></tr>', '<tr><th scope="row">Tổng</th><td class="numeric">1.125,500</td><td class="numeric">1.123,000</td><td class="numeric warning">-2,500</td></tr>')}</section><section class="record-section"><h2>Bằng chứng đã gửi</h2><div class="attachment"><span>Ảnh kiểm kê 01.jpg<small class="muted">Ảnh đã đính kèm từ ứng dụng</small></span>${button('Xem', 'table-link', 'data-info="Ảnh minh họa không chứa chứng từ thật. Ứng dụng sẽ dùng endpoint private có kiểm quyền."')}</div><div class="attachment"><span>Ảnh kiểm kê 02.jpg<small class="muted">Ảnh đã đính kèm từ ứng dụng</small></span>${button('Xem', 'table-link', 'data-info="Không có upload trên màn duyệt. Chỉ đọc bằng chứng đã gửi theo quyền."')}</div></section><section class="record-section"><h2>Lịch sử hồ sơ</h2><div class="timeline-entry"><span>Đã lập hồ sơ<small>Nhân viên A</small></span><time>16:28, 04/12/2026</time></div><div class="timeline-entry"><span>Đã gửi duyệt<small>Nhân viên A</small></span><time>16:42, 04/12/2026</time></div></section></article><aside class="record-aside"><h2>Quyết định duyệt</h2><div class="state-note" data-tone="warning"><p><strong>Chênh lệch giảm 2,500 kg</strong></p><p>Kiểm tra số đếm và bằng chứng trước khi quyết định.</p></div><label for="decision-note">Ý kiến xử lý<textarea id="decision-note" name="decision_note" ${locked ? 'disabled' : ''} aria-describedby="decision-help"></textarea><small id="decision-help" class="muted">Ghi rõ căn cứ khi trả sửa hoặc hủy hồ sơ.</small></label><div class="button-stack">${button('Duyệt kiểm kê', 'button-primary', locked ? 'disabled' : 'data-preview-pending')}${button('Trả sửa', '', locked ? 'disabled' : 'data-info="Khi triển khai, trả sửa yêu cầu lý do và giữ dữ liệu đã gửi; đây chỉ là mô phỏng."')}${button('Hủy kiểm kê', 'button-danger', locked ? 'disabled' : 'data-info="Khi triển khai, xác nhận hủy với căn cứ theo quyền, không hủy bằng thao tác tức thời."')}</div><p class="footnote">Số đếm và bằng chứng được gửi từ ứng dụng tại sạp. Màn văn phòng không nhập số cân hoặc chốt ca.</p></aside></div>`;
}
function stateContent() {
  if (state === 'loading') {
    const line = '<div class="skeleton-line"></div>';
    const field = '<div class="skeleton-field"></div>';
    const metrics = count => `<div class="metrics${count === 3 ? ' skeleton-three' : ''}">${Array.from({ length: count }, () => `<div>${line}${line}</div>`).join('')}</div>`;
    const rows = count => `<div class="skeleton-table">${Array.from({ length: count }, () => `<div class="skeleton-row">${line}${line}${line}</div>`).join('')}</div>`;
    const meta = `<div class="skeleton-meta">${line}${line}${line}${line}</div>`;
    const aside = `<aside class="record-aside skeleton">${line}${line}${field}${field}</aside>`;
    const layouts = {
      overview: `${meta}${metrics(4)}<div class="overview-grid"><div class="skeleton-chart">${Array.from({ length: 7 }, () => field).join('')}</div><div class="skeleton">${rows(3)}</div></div>${rows(4)}`,
      stock: `${meta}${metrics(4)}${rows(6)}`,
      receipt: `${meta}<div class="record-layout"><div class="record-main skeleton"><div class="skeleton-line skeleton-title"></div><div class="details-grid">${field}${field}${field}${field}</div>${rows(3)}${line}${line}</div>${aside}</div>`,
      purchase: `${meta}<div class="record-layout"><div class="record-main skeleton"><div class="form-grid">${field}${field}${field}${field}</div>${rows(4)}<div class="skeleton-textarea"></div></div>${aside}</div>`,
      approval: `${meta}<div class="record-layout"><div class="record-main skeleton">${metrics(3)}${rows(4)}${line}${line}</div><aside class="record-aside skeleton">${line}${field}<div class="skeleton-textarea"></div>${field}${field}</aside></div>`
    };
    return `<p class="skeleton-label" role="status">Đang tải ${screen === 'stock' ? 'tồn kho theo sản phẩm' : 'dữ liệu hồ sơ'}…</p><div class="skeleton" aria-hidden="true">${layouts[screen]}</div>`;
  }
  if (state === 'error') return `<div class="state-note" data-tone="danger" role="alert"><h2>Chưa tải được dữ liệu</h2><p>Không có kết quả mới để hiển thị. Hãy thử tải lại trang; các bộ lọc sẽ được giữ.</p></div><div class="empty-state"><h2>Kiểm tra kết nối rồi thử lại</h2><p>Đây là lỗi tải dữ liệu đọc. Không suy ra trạng thái một giao dịch từ lỗi kết nối.</p>${button('Tải lại dữ liệu', '', 'data-reset-state')}</div>`;
  if (state === 'restricted') return `<div class="empty-state"><h2>Bạn chưa có quyền xem mục này</h2><p>Liên hệ quản trị viên để kiểm tra quyền tại sạp. Dữ liệu bị giới hạn không được gửi vào giao diện.</p>${button('Về tổng quan', '', 'data-screen="overview"')}</div>`;
  if (state === 'empty') {
    const messages = {
      overview: ['Chưa có dữ liệu trong kỳ đã chọn', 'Chọn khoảng thời gian khác để tiếp tục xem tổng quan.'],
      stock: ['Không có tồn kho phù hợp', 'Thử bỏ bớt bộ lọc hoặc chọn sạp khác trong quyền xem.'],
      receipt: ['Chưa có chứng từ để hiển thị', 'Trở lại danh sách và chọn một phiếu thu trong quyền xem.'],
      purchase: ['Chưa có dòng hàng dự kiến', 'Bổ sung sản phẩm trong kế hoạch trước khi kiểm tra và gửi.'],
      approval: ['Chưa có hồ sơ chờ duyệt', 'Các hồ sơ kiểm kê được gửi từ ứng dụng tại sạp sẽ xuất hiện ở danh sách.']
    };
    const filteredList = screen === 'stock' || screen === 'overview';
    return `${filteredList ? filters(screen === 'stock') : ''}<div class="empty-state"><h2>${messages[screen][0]}</h2><p>${messages[screen][1]}</p>${button(filteredList ? 'Bỏ bộ lọc' : 'Về tổng quan', '', filteredList ? 'data-reset-state' : 'data-screen="overview"')}</div>`;
  }
  return '';
}
function commandNotice() {
  if (state === 'pending') return `<div class="state-note" data-tone="warning" role="status"><h2>Chưa rõ kết quả yêu cầu</h2><p>Đang giữ nguyên nội dung đã gửi. Không tạo một yêu cầu mới trước khi tra được kết quả.</p><div class="button-row">${button('Tra kết quả', '', 'data-info="Mô phỏng tra kết quả bằng cùng request key và payload. Workbench không gửi request hoặc báo giao dịch đã thành công."')}${button('Thử lại cùng yêu cầu', 'button-quiet', 'data-info="Chỉ thử lại cùng request key và payload đã khóa. Đây không phải nút tạo giao dịch mới."')}</div></div>`;
  if (state === 'stale') return `<div class="state-note" data-tone="warning" role="alert"><h2>Hồ sơ đã thay đổi</h2><p>Có người vừa cập nhật hồ sơ. Tải lại căn cứ, kiểm tra và xác nhận lại trước khi tiếp tục.</p>${button('Xem dữ liệu mới', '', 'data-reset-state')}</div>`;
  return '';
}
function render({ focus = false } = {}) {
  if (!canCommand() && (state === 'pending' || state === 'stale')) state = 'full';
  document.documentElement.dataset.theme = theme;
  document.body.dataset.screen = screen;
  document.body.dataset.state = state;
  screenControl.value = screen;
  stateControl.value = state;
  themeControl.value = theme;
  for (const option of stateControl.options) option.disabled = !canCommand() && ['pending', 'stale'].includes(option.value);
  const content = stateContent();
  const screens = { overview, stock, receipt, purchase, approval };
  main.innerHTML = heading() + commandNotice() + (content || screens[screen]());
  if (canCommand()) for (const field of main.querySelectorAll('input[name],select[name],textarea[name]')) {
    if (Object.hasOwn(commandDrafts[screen], field.name)) field.value = commandDrafts[screen][field.name];
  }
  for (const nav of document.querySelectorAll('[data-screen]')) {
    if (nav.closest('nav') || nav.closest('#mobile-nav-content')) {
      if (nav.dataset.screen === screen) nav.setAttribute('aria-current', 'page');
      else nav.removeAttribute('aria-current');
    }
  }
  document.title = `${screenNames[screen]}, prototype MarketCRM`;
  const url = new URL(location.href);
  url.search = new URLSearchParams({ screen, state, theme }).toString();
  history.replaceState({}, '', url);
  if (focus) main.focus({ preventScroll: false });
}
document.getElementById('mobile-nav-content').innerHTML = Object.entries(screenNames).map(([id, name]) => button(name, '', `data-screen="${id}"`)).join('');
screenControl.addEventListener('change', () => { keepCommandDraft(); screen = screenControl.value; state = 'full'; render({ focus: true }); });
stateControl.addEventListener('change', () => { keepCommandDraft(); state = stateControl.value; render(); });
themeControl.addEventListener('change', () => { keepCommandDraft(); theme = themeControl.value; render(); });
document.getElementById('menu-open').addEventListener('click', () => document.getElementById('mobile-nav').showModal());
document.addEventListener('click', event => {
  const target = event.target.closest('button');
  if (!target) return;
  if (target.dataset.screen) { keepCommandDraft(); screen = target.dataset.screen; state = 'full'; document.getElementById('mobile-nav').close(); render({ focus: true }); }
  if (target.dataset.close) document.getElementById(target.dataset.close).close();
  if (target.dataset.info) showInfo(target.dataset.info);
  if (target.hasAttribute('data-lot-detail')) document.getElementById('lot-detail').showModal();
  if (target.hasAttribute('data-reset-state')) { state = 'full'; render({ focus: true }); }
  if (target.hasAttribute('data-preview-pending')) { keepCommandDraft(); state = 'pending'; render({ focus: true }); }
});
document.addEventListener('submit', event => {
  if (event.target.matches('[data-command-form]')) { event.preventDefault(); keepCommandDraft(); state = 'pending'; render({ focus: true }); }
  if (event.target.matches('[data-local-filter]')) { event.preventDefault(); showInfo('Bộ lọc trong bản mẫu chỉ minh họa vị trí và kiểu tương tác. Ứng dụng thật sẽ tải dữ liệu theo quyền, sạp và mốc đã chọn.'); }
});
for (const dialog of document.querySelectorAll('dialog')) dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
render();
