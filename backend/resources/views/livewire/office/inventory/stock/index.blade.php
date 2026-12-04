<div class="office-workspace" dusk="stock-index" x-data x-on:stock-detail-closed.window="$nextTick(() => Array.from($el.querySelectorAll('[data-stock-detail-trigger]')).find(el => el.dataset.stockDetailTrigger === $event.detail.key)?.focus())">
    @php
        $formatQty = static fn (?string $value) => \App\Support\Display\MoneyFormatter::format($value);
        $timeZoneLabel = config('crm.business_timezone') === 'Asia/Ho_Chi_Minh' ? 'Giờ Việt Nam' : config('crm.business_timezone');
        $formatTime = static fn ($value) => $value ? \Carbon\CarbonImmutable::parse($value)->setTimezone(config('crm.business_timezone'))->format('d/m/Y H:i:s') : '—';
        $eventLabels = ['OPENING' => 'Tồn đầu', 'SUPPLIER_RECEIPT' => 'Nhập hàng', 'SALE' => 'Bán hàng', 'SALE_VOID' => 'Hủy đơn bán', 'SALE_RETURN' => 'Khách trả hàng', 'CONDITION_CHANGE' => 'Chuyển tình trạng', 'WASTE' => 'Hao hụt', 'COUNT_ADJUSTMENT' => 'Chênh lệch kiểm kê', 'TRANSFER_DISPATCH' => 'Xuất điều chuyển', 'TRANSFER_RECEIPT' => 'Nhận điều chuyển', 'TRANSFER_RETURN_RECEIPT' => 'Nhận hàng hoàn', 'TRANSFER_ADDITIONAL_DISPATCH' => 'Xuất bù điều chuyển', 'TRANSFER_ADDITIONAL_RECEIPT' => 'Nhận bù điều chuyển', 'TRANSIT_WASTE' => 'Hao hụt vận chuyển'];
    @endphp
    <x-office.page-heading title="Tồn kho" description="Theo dõi tồn theo sản phẩm tại từng sạp trong quyền xem.">
        <x-slot:context>Kho hàng / Tồn kho</x-slot:context>
    </x-office.page-heading>

    <x-office.filter-toolbar label="Bộ lọc tồn kho" :count="$records->total().' sản phẩm tại sạp'">
        <x-office.form-field label="Tìm sản phẩm" for="stock-search" class="office-stock-search">
            <input id="stock-search" type="search" class="office-input" wire:model.live.debounce.400ms="search" maxlength="120" placeholder="Tên hoặc mã sản phẩm" autocomplete="off" dusk="stock-search" />
        </x-office.form-field>
        <x-office.form-field label="Sạp" for="stock-site">
            <select id="stock-site" class="office-select" wire:model.live="siteFilter" dusk="stock-site">
                <option value="">Tất cả sạp trong quyền xem</option>
                @foreach($sites as $site)<option value="{{ $site->id }}">{{ $site->code }} — {{ $site->name }}</option>@endforeach
            </select>
        </x-office.form-field>
        <x-office.form-field label="Tình trạng" for="stock-condition">
            <select id="stock-condition" class="office-select" wire:model.live="condition" dusk="stock-condition">
                <option value="">Tất cả</option><option value="SELLABLE">Bán được</option><option value="HOLD">Tạm giữ</option>
            </select>
        </x-office.form-field>
        <x-office.form-field label="Tồn đến mốc" for="stock-as-of" :hint="$timeZoneLabel">
            <input id="stock-as-of" type="datetime-local" step="1" class="office-input" wire:model.live.debounce.500ms="asOf" aria-describedby="stock-as-of-hint" dusk="stock-as-of" />
        </x-office.form-field>
        @if($siteFilter !== '' || $condition !== '' || $asOf !== '' || $search !== '')
            <x-slot:actions><flux:button size="sm" variant="ghost" wire:click="clearFilters" icon="x-mark">Xóa bộ lọc</flux:button></x-slot:actions>
        @endif
    </x-office.filter-toolbar>

    <div class="office-stock-results">
        <div class="office-stock-loading" wire:loading.delay wire:target="search,siteFilter,condition,asOf,gotoPage,nextPage,previousPage"><x-office.skeleton :rows="5" label="Đang tải tồn kho" /></div>
        <div class="office-workspace" wire:loading.class="office-stock-results--pending" wire:loading.attr="inert" wire:target="search,siteFilter,condition,asOf,gotoPage,nextPage,previousPage">
            @if($filterError)
                <x-office.notice tone="danger" title="Kiểm tra lại bộ lọc">{{ $filterError }}</x-office.notice>
            @else
                <dl class="office-summary-strip office-stock-summary" aria-label="Tổng tồn trong bộ lọc">
                    <div><dt>Tổng tồn tại sạp</dt><dd>{{ $formatQty($summary['qty']) }} <small>kg</small></dd><p>{{ $asOf ? 'Tại mốc đã chọn' : 'Tồn hiện tại' }}. Toàn bộ kết quả lọc.</p></div>
                    <div><dt>Bán được</dt><dd>{{ $formatQty($summary['sellable_qty']) }} <small>kg</small></dd></div>
                    <div><dt>Tạm giữ</dt><dd>{{ $formatQty($summary['hold_qty']) }} <small>kg</small></dd></div>
                </dl>
            @endif

            <x-office.record-section title="Tồn theo sản phẩm" :description="$asOf ? 'Dữ liệu đến '.$asOf.' ('.$timeZoneLabel.').' : 'Tổng các lô cùng sản phẩm tại mỗi sạp. Hàng đang vận chuyển được theo dõi riêng.'">
                <x-office.table label="Tồn kho theo sản phẩm và sạp" class="office-stock-table">
                    <x-slot:head><tr><th scope="col">Sản phẩm</th><th scope="col">Sạp</th><th scope="col" class="office-numeric">Tồn kg</th><th scope="col" class="office-numeric">Bán được kg</th><th scope="col" class="office-numeric">Tạm giữ kg</th><th scope="col">Cập nhật</th><th scope="col"><span class="sr-only">Chi tiết</span></th></tr></x-slot:head>
                    @forelse($records as $row)
                        @php($rowSite = $sites->firstWhere('id', $row['site_id']))
                        <tr wire:key="stock-{{ $row['site_id'] }}-{{ $row['product']['id'] }}" @if($detailSiteId === $row['site_id'] && $detailProductId === $row['product']['id']) data-selected="true" @endif>
                            <td><strong>{{ $row['product']['name'] }}</strong><p class="office-muted">{{ $row['product']['code'] }}</p></td>
                            <td>{{ $rowSite->code }}<p class="office-muted">{{ $rowSite->name }}</p></td>
                            <td class="office-numeric"><strong>{{ $formatQty($row['qty']) }}</strong></td>
                            <td class="office-numeric">{{ $formatQty($row['sellable_qty']) }}</td>
                            <td class="office-numeric">{{ $formatQty($row['hold_qty']) }}</td>
                            <td class="office-date">{{ $formatTime($row['updated_at']) }}</td>
                            <td><flux:button size="sm" variant="ghost" icon="chevron-right" wire:click="showDetails('{{ $row['site_id'] }}', '{{ $row['product']['id'] }}')" :aria-label="'Xem lô và lịch sử '.$row['product']['name'].' tại '.$rowSite->code" aria-controls="stock-detail" :aria-expanded="$detailSiteId === $row['site_id'] && $detailProductId === $row['product']['id'] ? 'true' : 'false'" data-stock-detail-trigger="{{ $row['site_id'] }}/{{ $row['product']['id'] }}" dusk="stock-details-{{ $row['product']['code'] }}-{{ $rowSite->code }}" /></td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><x-office.empty-state :title="$filterError ? 'Chưa thể hiển thị tồn kho' : 'Chưa có sản phẩm phù hợp'" :description="$filterError ? 'Điều chỉnh bộ lọc để tiếp tục tra cứu.' : 'Thử đổi từ khóa, sạp, tình trạng hoặc mốc thời gian.'" icon="archive-box" /></td></tr>
                    @endforelse
                </x-office.table>
                <x-office.pagination :page="$records->currentPage()" :last-page="$records->lastPage()" :total="$records->total()" label="sản phẩm tại sạp" />
            </x-office.record-section>

        </div>
    </div>

    @if($detail)
        @php($detailSite = $sites->firstWhere('id', $detail['stock']['site_id']))
        <x-office.record-section id="stock-detail" :title="$detail['stock']['product']['name'].' — '.$detailSite->code" :description="'Chi tiết tại '.$detailSite->name.'. Tồn '.$formatQty($detail['stock']['qty']).' kg'.($asOf ? ' đến mốc '.$asOf : '')" tabindex="-1" x-data x-init="$el.focus(); $el.scrollIntoView({ block: 'start', behavior: 'instant' })" dusk="stock-detail">
            <x-slot:actions><flux:button size="sm" variant="ghost" icon="x-mark" wire:click="closeDetails" aria-label="Đóng chi tiết tồn kho">Đóng</flux:button></x-slot:actions>
            <div class="office-lot-list">
                <div>
                    <h3>Các lô tại sạp</h3>
                    <x-office.table label="Chi tiết tồn theo lô">
                        <x-slot:head><tr><th scope="col">Lô hàng</th><th scope="col">Tình trạng</th><th scope="col" class="office-numeric">Tồn kg</th><th scope="col">Ngày FIFO</th><th scope="col">Cập nhật</th></tr></x-slot:head>
                        @forelse($detail['lots'] as $row)
                            <tr wire:key="detail-lot-{{ $row['lot']['id'] }}-{{ $row['condition'] }}">
                                <td><a href="{{ route('crm.lots.show', ['lot' => $row['lot']['id'], 'site_id' => $row['site_id']]) }}" class="office-link" wire:navigate>{{ $row['lot']['lot_code'] }}</a></td>
                                <td><x-office.status-badge :tone="$row['condition'] === 'SELLABLE' ? 'success' : 'warning'">{{ $row['condition'] === 'SELLABLE' ? 'Bán được' : 'Tạm giữ' }}</x-office.status-badge></td>
                                <td class="office-numeric">{{ $formatQty($row['qty']) }}</td>
                                <td class="office-date">{{ $formatTime($row['lot']['fifo_at']) }}@if($row['lot']['fifo_date_estimated'])<p class="office-muted">Ngày ước tính</p>@endif</td>
                                <td class="office-date">{{ $formatTime($row['updated_at']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><x-office.empty-state title="Chưa có tồn theo lô tại mốc này" icon="archive-box" /></td></tr>
                        @endforelse
                    </x-office.table>
                    <x-office.pagination :page="$detail['lots']->currentPage()" :last-page="$detail['lots']->lastPage()" :total="$detail['lots']->total()" label="dòng tồn theo lô" page-name="lotsPage" />
                </div>
                <div>
                    <h3>Lịch sử nhập xuất</h3>
                    <x-office.table label="Lịch sử nhập xuất sản phẩm tại sạp">
                        <x-slot:head><tr><th scope="col">Ghi sổ</th><th scope="col">Nội dung</th><th scope="col">Lô hàng</th><th scope="col">Tình trạng</th><th scope="col" class="office-numeric">Tăng / giảm kg</th></tr></x-slot:head>
                        @forelse($detail['history'] as $row)
                            <tr wire:key="detail-movement-{{ $row['id'] }}">
                                <td class="office-date">{{ $formatTime($row['posted_at']) }}</td>
                                <td>{{ $eventLabels[$row['event_type']] ?? 'Biến động kho' }}</td>
                                <td><a href="{{ route('crm.lots.show', ['lot' => $row['lot']['id'], 'site_id' => $row['site_id']]) }}" class="office-link" wire:navigate>{{ $row['lot']['lot_code'] }}</a></td>
                                <td><x-office.status-badge :tone="$row['condition'] === 'SELLABLE' ? 'success' : 'warning'">{{ $row['condition'] === 'SELLABLE' ? 'Bán được' : 'Tạm giữ' }}</x-office.status-badge></td>
                                <td class="office-numeric">{{ $formatQty($row['qty_delta']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><x-office.empty-state title="Chưa có lịch sử nhập xuất phù hợp" description="Lịch sử được giới hạn theo sản phẩm, sạp, tình trạng và mốc đang xem." icon="clock" /></td></tr>
                        @endforelse
                    </x-office.table>
                    <x-office.pagination :page="$detail['history']->currentPage()" :last-page="$detail['history']->lastPage()" :total="$detail['history']->total()" label="biến động" page-name="historyPage" />
                </div>
            </div>
        </x-office.record-section>
    @endif
</div>
