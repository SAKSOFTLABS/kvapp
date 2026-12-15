@extends('layouts.app')

@section('title', 'Stock Transfer to Staff')

@push('styles')
<style>
    .bulk-grid-scroll {
        max-height: 460px;
        overflow-y: auto;
        border: 1px solid var(--border-color, #e2e8f0);
        border-radius: 10px;
    }
    .bulk-grid-scroll thead th {
        position: sticky;
        top: 0;
        z-index: 2;
        background-color: var(--bg-surface, #f8fafc);
        border-bottom: 2px solid var(--border-color, #dee2e6);
    }
    .bulk-qty-input {
        width: 110px;
        margin: 0 auto;
    }
    .nav-pills .nav-link.transfer-mode-tab {
        font-weight: 700;
        border-radius: 10px;
        padding: 0.45rem 1rem;
        font-size: 0.85rem;
    }
    .nav-pills .nav-link.transfer-mode-tab:not(.active) {
        background: var(--bg-surface, #f1f5f9);
        color: var(--text-muted, #64748b);
    }
</style>
@endpush

@section('content')
@php
    $inStockItemsCount = $items->filter(fn ($i) => (int) $i->main_stock_qty > 0)->count();
@endphp

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h3 class="fw-extrabold mb-1"><i class="bi bi-arrow-left-right text-primary me-2"></i> Stock Transfer to Technicians</h3>
        <p class="text-muted small mb-0">Issue spare parts and materials from Main Store to field technicians and service personnel.</p>
    </div>
</div>

<div class="row g-4 mb-4">
    <!-- Transfer Form Card (Full Width) -->
    <div class="col-12">
        <div class="kv-card">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 border-bottom pb-3">
                <h5 class="fw-bold m-0"><i class="bi bi-send-fill text-primary me-2"></i> Create Transfer</h5>

                <ul class="nav nav-pills gap-2" id="transferModeTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link transfer-mode-tab active" id="single-transfer-tab" data-bs-toggle="pill" data-bs-target="#single-transfer-pane" type="button" role="tab">
                            <i class="bi bi-box-arrow-right me-1"></i> Single Item Transfer
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link transfer-mode-tab" id="bulk-transfer-tab" data-bs-toggle="pill" data-bs-target="#bulk-transfer-pane" type="button" role="tab">
                            <i class="bi bi-grid-3x3-gap-fill me-1"></i> All Items Bulk Transfer
                            <span class="badge bg-light text-primary ms-1">{{ $inStockItemsCount }} In Stock</span>
                        </button>
                    </li>
                </ul>
            </div>

            <div class="tab-content" id="transferModeTabContent">
                <!-- TAB 1: SINGLE ITEM TRANSFER -->
                <div class="tab-pane fade show active" id="single-transfer-pane" role="tabpanel">
                    <form action="{{ route('stock-transfer.store') }}" method="POST" id="transferForm">
                        @csrf
                        <div class="row g-3 mb-3">
                            <div class="col-12 col-md-4">
                                <label class="form-label fw-bold small">Transfer Date *</label>
                                <input type="date" name="transfer_date" class="form-control form-control-kv" value="{{ date('Y-m-d') }}" required>
                            </div>

                            <div class="col-12 col-md-4">
                                <label class="form-label fw-bold small">From Stock Source</label>
                                <input type="text" class="form-control form-control-kv bg-light" value="Main Store Stock (Central Warehouse)" readonly>
                            </div>

                            <div class="col-12 col-md-4">
                                <label class="form-label fw-bold small">Recipient Technician / Staff *</label>
                                <select name="staff_id" id="staff_id" class="form-select form-select-kv" required>
                                    <option value="">-- Select Technician --</option>
                                    @foreach($staffList as $staff)
                                    <option value="{{ $staff->id }}">
                                        {{ $staff->name }} ({{ $staff->designation }}) - {{ $staff->mobile }}
                                    </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-12 col-md-6">
                                <label class="form-label fw-bold small">Select Item to Transfer *</label>
                                <select name="item_id" id="transfer_item_id" class="form-select form-select-kv" required>
                                    <option value="">-- Choose Item --</option>
                                    @foreach($items as $item)
                                    <option value="{{ $item->id }}" data-stock="{{ (int)$item->main_stock_qty }}">
                                        {{ $item->item_name }} ({{ $item->item_code }})
                                    </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-12 col-md-6">
                                <label class="form-label fw-bold small">Transfer Quantity *</label>
                                <input type="number" step="1" min="1" name="quantity" id="transfer_quantity" class="form-control form-control-kv" placeholder="0" required>
                                <div class="form-text text-danger d-none" id="qtyWarning">Quantity exceeds available main store stock!</div>
                            </div>
                        </div>

                        <!-- Main Stock Availability Indicator -->
                        <div class="alert alert-secondary py-2 small mb-3 d-flex justify-content-between align-items-center" id="stockAlertBox">
                            <span><i class="bi bi-box me-1"></i> Available in Main Store:</span>
                            <strong class="fs-6" id="availableStockDisplay">Select an item</strong>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold small">Remarks</label>
                            <textarea name="remarks" class="form-control form-control-kv" rows="2" placeholder="e.g. Field kit monthly replenishment"></textarea>
                        </div>

                        <div class="d-flex justify-content-end">
                            <button type="submit" class="btn btn-kv-accent py-2.5 px-4 fs-6" id="submitTransferBtn">
                                <i class="bi bi-arrow-right-circle me-1"></i> Complete Stock Transfer
                            </button>
                        </div>
                    </form>
                </div>

                <!-- TAB 2: ALL ITEMS BULK TRANSFER -->
                <div class="tab-pane fade" id="bulk-transfer-pane" role="tabpanel">
                    <form action="{{ route('stock-transfer.bulk-store') }}" method="POST" id="bulkTransferForm">
                        @csrf
                        <input type="hidden" name="items_json" id="bulk_items_json">

                        <div class="row g-3 mb-3">
                            <div class="col-12 col-md-4">
                                <label class="form-label fw-bold small">Transfer Date *</label>
                                <input type="date" name="transfer_date" id="bulk_transfer_date" class="form-control form-control-kv" value="{{ date('Y-m-d') }}" required>
                            </div>

                            <div class="col-12 col-md-4">
                                <label class="form-label fw-bold small">From Stock Source</label>
                                <input type="text" class="form-control form-control-kv bg-light" value="Main Store Stock (Central Warehouse)" readonly>
                            </div>

                            <div class="col-12 col-md-4">
                                <label class="form-label fw-bold small">Recipient Service Staff *</label>
                                <select name="staff_id" id="bulk_staff_id" class="form-select form-select-kv" required>
                                    <option value="">-- Select Service Staff --</option>
                                    @foreach($staffList as $staff)
                                    <option value="{{ $staff->id }}" data-name="{{ $staff->name }}">
                                        {{ $staff->name }} ({{ $staff->designation }}) - {{ $staff->mobile }}
                                    </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <!-- Default Transfer Quantity & Grid Filter Bar -->
                        <div class="p-3 rounded-3 border bg-light mb-3">
                            <div class="row g-3 align-items-end">
                                <div class="col-12 col-lg-7">
                                    <label class="form-label fw-bold small mb-1 text-primary">
                                        <i class="bi bi-sliders me-1"></i> Default Transfer Quantity (All Items)
                                    </label>
                                    <div class="d-flex flex-wrap align-items-center gap-2">
                                        <div class="input-group input-group-sm" style="max-width: 150px;">
                                            <span class="input-group-text fw-bold">Qty</span>
                                            <input type="number" step="1" min="1" id="defaultTransferQty" class="form-control fw-bold text-center" value="{{ $defaultTransferQty }}">
                                        </div>
                                        <button type="button" id="applyDefaultQtyBtn" class="btn btn-primary btn-sm rounded-3 fw-bold">
                                            <i class="bi bi-check2-all me-1"></i> Apply to All Items
                                        </button>
                                        <button type="button" id="saveDefaultQtyBtn" class="btn btn-outline-primary btn-sm rounded-3">
                                            <i class="bi bi-bookmark-check me-1"></i> Save as Default
                                        </button>
                                        <button type="button" id="clearAllQtyBtn" class="btn btn-outline-secondary btn-sm rounded-3">
                                            <i class="bi bi-eraser me-1"></i> Clear All
                                        </button>
                                        <span id="defaultQtySavedMsg" class="badge bg-success-subtle text-success border border-success d-none">
                                            <i class="bi bi-check-circle me-1"></i> Saved!
                                        </span>
                                    </div>
                                    <div class="form-text small text-muted mt-1">
                                        Applies the default quantity to all in-stock items (automatically capped at each item's available Main Stock). You can still edit any row individually below.
                                    </div>
                                </div>

                                <div class="col-12 col-lg-5">
                                    <label class="form-label fw-bold small mb-1">Filter Grid Items</label>
                                    <div class="d-flex flex-wrap align-items-center gap-2">
                                        <div class="input-group input-group-sm flex-grow-1">
                                            <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                                            <input type="text" id="bulkGridSearch" class="form-control" placeholder="Search code or item name...">
                                        </div>
                                        <div class="form-check form-switch mb-0">
                                            <input class="form-check-input" type="checkbox" id="hideOutOfStockToggle" {{ $inStockItemsCount > 0 ? 'checked' : '' }} style="cursor: pointer;">
                                            <label class="form-check-label small fw-semibold text-nowrap" for="hideOutOfStockToggle" style="cursor: pointer;">In-Stock Only</label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Editable All-Items Grid -->
                        <div class="bulk-grid-scroll mb-3">
                            <table class="table table-hover align-middle small mb-0" id="bulkItemsTable">
                                <thead>
                                    <tr>
                                        <th class="text-center" style="width: 42px;">
                                            <input type="checkbox" class="form-check-input" id="bulkCheckAll" title="Select / Deselect all visible in-stock items" style="cursor: pointer;">
                                        </th>
                                        <th style="width: 45px;">#</th>
                                        <th style="width: 150px;">Item Code</th>
                                        <th>Item Name</th>
                                        <th class="text-center" style="width: 140px;">Main Stock Avail.</th>
                                        <th class="text-center" style="width: 160px;">Transfer Qty</th>
                                        <th class="text-center" style="width: 130px;">Remaining Stock</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($items as $idx => $item)
                                        @php
                                            $availStock = max(0, (int) $item->main_stock_qty);
                                            $hasStock = $availStock > 0;
                                            $initialQty = $hasStock ? min($defaultTransferQty, $availStock) : 0;
                                            $remainingQty = $availStock - $initialQty;
                                        @endphp
                                        <tr class="bulk-item-row {{ !$hasStock ? 'bulk-out-of-stock table-light text-muted' : '' }}"
                                            data-item-id="{{ $item->id }}"
                                            data-available="{{ $availStock }}"
                                            data-search="{{ strtolower($item->item_code . ' ' . $item->item_name) }}">
                                            <td class="text-center">
                                                <input type="checkbox"
                                                       class="form-check-input bulk-item-check"
                                                       value="{{ $item->id }}"
                                                       {{ $hasStock ? 'checked' : 'disabled' }}
                                                       style="cursor: {{ $hasStock ? 'pointer' : 'not-allowed' }};">
                                            </td>
                                            <td class="text-muted fw-semibold">{{ $idx + 1 }}</td>
                                            <td>
                                                <span class="badge bg-secondary-subtle text-secondary font-monospace">{{ $item->item_code }}</span>
                                            </td>
                                            <td>
                                                <div class="fw-bold text-dark">{{ $item->item_name }}</div>
                                                @if($item->description)
                                                    <div class="text-muted" style="font-size: 0.72rem;">{{ Str::limit($item->description, 50) }}</div>
                                                @endif
                                            </td>
                                            <td class="text-center">
                                                @if($hasStock)
                                                    <span class="badge bg-success-subtle text-success fw-bold fs-7 px-2">{{ $availStock }}</span>
                                                @else
                                                    <span class="badge bg-danger-subtle text-danger fw-bold fs-7 px-2">0 (Out)</span>
                                                @endif
                                            </td>
                                            <td class="text-center">
                                                <input type="number"
                                                       step="1"
                                                       min="0"
                                                       max="{{ $availStock }}"
                                                       value="{{ $initialQty }}"
                                                       class="form-control form-control-sm text-center fw-bold bulk-qty-input"
                                                       {{ !$hasStock ? 'disabled' : '' }}>
                                                <div class="invalid-feedback small fw-semibold bulk-row-err">Max: {{ $availStock }}</div>
                                            </td>
                                            <td class="text-center">
                                                <span class="fw-bold bulk-remaining-display {{ $remainingQty <= 10 ? 'text-warning-emphasis' : 'text-muted' }}">{{ $remainingQty }}</span>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="7" class="text-center text-muted py-4">No active items available for transfer.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        <!-- Live Summary Bar -->
                        <div class="alert alert-primary py-2 px-3 small mb-3 d-flex flex-wrap justify-content-between align-items-center gap-2" id="bulkSummaryBar">
                            <div class="d-flex flex-wrap align-items-center gap-3">
                                <span><i class="bi bi-boxes me-1"></i> Selected Items: <strong id="bulkSelectedItemsCount" class="fs-6">0</strong></span>
                                <span><i class="bi bi-layers me-1"></i> Total Transfer Qty: <strong id="bulkTotalUnitsCount" class="fs-6">0</strong> Units</span>
                            </div>
                            <span id="bulkErrorNotice" class="badge bg-danger d-none">
                                <i class="bi bi-exclamation-triangle-fill me-1"></i> <span id="bulkErrorCountText">0</span> row(s) exceed available Main Stock!
                            </span>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold small">Remarks</label>
                            <textarea name="remarks" id="bulk_remarks" class="form-control form-control-kv" rows="2" placeholder="e.g. Bulk spare parts kit issued to service technician"></textarea>
                        </div>

                        <div class="d-flex justify-content-end">
                            <button type="submit" class="btn btn-kv-accent py-2.5 px-4 fs-6" id="submitBulkTransferBtn">
                                <i class="bi bi-send-check-fill me-1"></i> Complete All Items Transfer (<span id="bulkSubmitCountBadge">0</span> Items)
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Transfer History Card (Full Width) -->
    <div class="col-12">
        <div class="kv-card">
            <div class="d-flex justify-content-between align-items-center mb-3 border-bottom pb-2">
                <h5 class="fw-bold m-0"><i class="bi bi-clock-history text-primary me-2"></i> Transfer Audit History</h5>
                
                <form action="{{ route('stock-transfer.index') }}" method="GET" class="d-flex gap-2">
                    <input type="text" name="search" class="form-control form-control-sm form-control-kv" placeholder="Search code, tech, item..." value="{{ request('search') }}">
                    <button type="submit" class="btn btn-sm btn-primary btn-kv-primary">Filter</button>
                </form>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle small mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Code</th>
                            <th>Date</th>
                            <th>Technician</th>
                            <th>Item</th>
                            <th>Qty</th>
                            <th class="text-end text-nowrap" style="min-width: 110px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($transfers as $trf)
                        <tr>
                            <td><span class="fw-bold text-success">{{ $trf->transfer_code }}</span></td>
                            <td>{{ \Carbon\Carbon::parse($trf->transfer_date)->format('d M Y') }}</td>
                            <td><i class="bi bi-person me-1 text-muted"></i> {{ $trf->staff->name ?? 'N/A' }}</td>
                            <td>
                                <span class="fw-semibold">{{ $trf->item->item_name ?? 'N/A' }}</span>
                                @if($trf->item && $trf->item->item_code)
                                    <span class="badge bg-secondary-subtle text-secondary font-monospace ms-1">{{ $trf->item->item_code }}</span>
                                @endif
                            </td>
                            <td><span class="badge bg-success-subtle text-success fs-7">{{ number_format($trf->quantity, 0) }}</span></td>
                            <td class="text-end text-nowrap">
                                <div class="d-inline-flex align-items-center justify-content-end gap-1">
                                    <button type="button" class="btn btn-sm btn-outline-warning rounded-3"
                                            onclick="openEditTransferModal({{ $trf->id }}, '{{ $trf->transfer_date }}', {{ $trf->staff_id }}, {{ $trf->item_id }}, {{ (int)$trf->quantity }}, '{{ addslashes($trf->remarks) }}')">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <form action="{{ route('stock-transfer.destroy', $trf->id) }}" method="POST" class="d-inline m-0" onsubmit="return confirm('Are you sure you want to delete transfer {{ $trf->transfer_code }}? Stock balances will be reverted.');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger rounded-3" title="Delete Transfer">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">No transfers recorded.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-3">
                {{ $transfers->links() }}
            </div>
        </div>
    </div>
</div>

<!-- Edit Transfer Modal -->
<div class="modal fade" id="editTransferModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
            <form id="editTransferForm" method="POST">
                @csrf
                @method('PUT')
                <div class="modal-header bg-warning text-dark">
                    <h5 class="modal-title fw-bold"><i class="bi bi-pencil-square me-2"></i> Edit Stock Transfer</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-start">
                    <div class="mb-3">
                        <label class="form-label fw-bold small">Transfer Date *</label>
                        <input type="date" name="transfer_date" id="edit_transfer_date" class="form-control form-control-kv" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold small">Recipient Technician / Staff *</label>
                        <select name="staff_id" id="edit_staff_id" class="form-select form-select-kv" required>
                            <option value="">-- Select Technician --</option>
                            @foreach($staffList as $staff)
                            <option value="{{ $staff->id }}">
                                {{ $staff->name }} ({{ $staff->designation }})
                            </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold small">Item *</label>
                        <select name="item_id" id="edit_item_id" class="form-select form-select-kv" required>
                            <option value="">-- Choose Item --</option>
                            @foreach($items as $item)
                            <option value="{{ $item->id }}">
                                {{ $item->item_name }} ({{ $item->item_code }})
                            </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold small">Transfer Quantity *</label>
                        <input type="number" step="1" min="1" name="quantity" id="edit_quantity" class="form-control form-control-kv" placeholder="0" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold small">Remarks</label>
                        <textarea name="remarks" id="edit_remarks" class="form-control form-control-kv" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer border-top-0">
                    <button type="button" class="btn btn-light rounded-3" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-warning text-dark fw-bold px-4">Update Transfer</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    let currentAvailable = 0;
    let staffSelectInstance = null;
    let bulkStaffSelectInstance = null;
    let itemSelectInstance = null;
    let editStaffSelectInstance = null;
    let editItemSelectInstance = null;

    $(document).ready(function() {
        // Initialize TomSelect for Single Transfer Staff Dropdown
        if (document.getElementById('staff_id')) {
            staffSelectInstance = new TomSelect('#staff_id', {
                create: false,
                placeholder: '-- Select Technician --',
                allowEmptyOption: true,
                dropdownParent: 'body'
            });
        }

        // Initialize TomSelect for Bulk Transfer Staff Dropdown
        if (document.getElementById('bulk_staff_id')) {
            bulkStaffSelectInstance = new TomSelect('#bulk_staff_id', {
                create: false,
                placeholder: '-- Select Service Staff --',
                allowEmptyOption: true,
                dropdownParent: 'body'
            });
        }

        // Initialize TomSelect for Item Dropdown
        if (document.getElementById('transfer_item_id')) {
            itemSelectInstance = new TomSelect('#transfer_item_id', {
                create: false,
                placeholder: '-- Choose Item --',
                allowEmptyOption: true,
                dropdownParent: 'body',
                onChange: function(val) {
                    handleItemChange(val);
                }
            });
        }

        // Initialize TomSelect for Edit Modal Staff Dropdown
        if (document.getElementById('edit_staff_id')) {
            editStaffSelectInstance = new TomSelect('#edit_staff_id', {
                create: false,
                placeholder: '-- Select Technician --',
                allowEmptyOption: true,
                dropdownParent: 'body'
            });
        }

        // Initialize TomSelect for Edit Modal Item Dropdown
        if (document.getElementById('edit_item_id')) {
            editItemSelectInstance = new TomSelect('#edit_item_id', {
                create: false,
                placeholder: '-- Choose Item --',
                allowEmptyOption: true,
                dropdownParent: 'body'
            });
        }

        // Initial bulk grid filter & summary calculation
        applyBulkGridFilter();
        recalcBulkSummary();
    });

    // ==========================================
    // SINGLE ITEM TRANSFER HANDLERS
    // ==========================================
    function handleItemChange(itemId) {
        if (!itemId) {
            $('#availableStockDisplay').text('Select an item').removeClass('text-success text-danger');
            currentAvailable = 0;
            validateQty();
            return;
        }

        let selectedOpt = $('#transfer_item_id option[value="' + itemId + '"]');
        let optStock = parseInt(selectedOpt.attr('data-stock'));
        if (!isNaN(optStock)) {
            currentAvailable = optStock;
            updateStockDisplay(currentAvailable);
        }

        $.ajax({
            url: "{{ url('/transactions/stock-transfer/item-info') }}/" + itemId,
            success: function(res) {
                if (res.success) {
                    currentAvailable = parseInt(res.main_stock_qty) || 0;
                    updateStockDisplay(currentAvailable);
                }
            }
        });
    }

    function updateStockDisplay(qty) {
        let intQty = Math.floor(qty);
        $('#availableStockDisplay').text(intQty + ' Units');
        if (intQty > 0) {
            $('#availableStockDisplay').removeClass('text-danger').addClass('text-success');
        } else {
            $('#availableStockDisplay').removeClass('text-success').addClass('text-danger');
        }
        validateQty();
    }

    $('#transfer_quantity, #edit_quantity').on('input keyup change', function() {
        let val = $(this).val();
        if (val && val.includes('.')) {
            $(this).val(Math.floor(parseFloat(val)) || '');
        }
        validateQty();
    });

    function validateQty() {
        let entered = parseInt($('#transfer_quantity').val()) || 0;
        if (entered > currentAvailable || currentAvailable <= 0) {
            if (entered > currentAvailable) {
                $('#qtyWarning').removeClass('d-none');
            } else {
                $('#qtyWarning').addClass('d-none');
            }
            $('#submitTransferBtn').prop('disabled', true);
        } else {
            $('#qtyWarning').addClass('d-none');
            $('#submitTransferBtn').prop('disabled', false);
        }
    }

    // ==========================================
    // ALL ITEMS BULK TRANSFER GRID HANDLERS
    // ==========================================
    function getDefaultQtyValue() {
        let val = parseInt($('#defaultTransferQty').val());
        return (!isNaN(val) && val > 0) ? val : 1;
    }

    function updateRowVisuals($row) {
        let avail = parseInt($row.data('available')) || 0;
        let $check = $row.find('.bulk-item-check');
        let $input = $row.find('.bulk-qty-input');
        let $rem = $row.find('.bulk-remaining-display');

        let qty = parseInt($input.val());
        if (isNaN(qty) || qty < 0) qty = 0;

        if ($check.is(':checked') && qty > avail) {
            $input.addClass('is-invalid');
            $rem.text(avail - qty).removeClass('text-muted text-warning-emphasis').addClass('text-danger');
        } else {
            $input.removeClass('is-invalid');
            let remaining = $check.is(':checked') ? (avail - qty) : avail;
            $rem.text(remaining)
                .removeClass('text-danger text-muted text-warning-emphasis')
                .addClass(remaining <= 10 ? 'text-warning-emphasis' : 'text-muted');
        }
    }

    function recalcBulkSummary() {
        let selectedCount = 0;
        let totalUnits = 0;
        let errorCount = 0;
        let visibleInStock = 0;
        let visibleChecked = 0;

        $('.bulk-item-row').each(function() {
            let $row = $(this);
            let avail = parseInt($row.data('available')) || 0;
            let $check = $row.find('.bulk-item-check');
            let $input = $row.find('.bulk-qty-input');

            updateRowVisuals($row);

            if ($row.is(':visible') && avail > 0) {
                visibleInStock++;
                if ($check.is(':checked')) {
                    visibleChecked++;
                }
            }

            if ($check.is(':checked') && avail > 0) {
                let qty = parseInt($input.val()) || 0;
                if (qty > avail) {
                    errorCount++;
                } else if (qty > 0) {
                    selectedCount++;
                    totalUnits += qty;
                }
            }
        });

        // Update Check-All header state
        let $checkAll = $('#bulkCheckAll');
        if (visibleInStock === 0 || visibleChecked === 0) {
            $checkAll.prop('checked', false).prop('indeterminate', false);
        } else if (visibleChecked === visibleInStock) {
            $checkAll.prop('checked', true).prop('indeterminate', false);
        } else {
            $checkAll.prop('checked', false).prop('indeterminate', true);
        }

        $('#bulkSelectedItemsCount').text(selectedCount);
        $('#bulkTotalUnitsCount').text(totalUnits);
        $('#bulkSubmitCountBadge').text(selectedCount);

        if (errorCount > 0) {
            $('#bulkErrorCountText').text(errorCount);
            $('#bulkErrorNotice').removeClass('d-none');
            $('#submitBulkTransferBtn').prop('disabled', true);
        } else {
            $('#bulkErrorNotice').addClass('d-none');
            $('#submitBulkTransferBtn').prop('disabled', selectedCount === 0);
        }
    }

    // Apply Default Transfer Quantity to all in-stock items
    function applyDefaultQtyToAll() {
        let defQty = getDefaultQtyValue();
        $('#defaultTransferQty').val(defQty);

        $('.bulk-item-row').each(function() {
            let $row = $(this);
            let avail = parseInt($row.data('available')) || 0;
            if (avail > 0) {
                let applied = Math.min(defQty, avail);
                $row.find('.bulk-item-check').prop('checked', true);
                $row.find('.bulk-qty-input').val(applied);
            }
        });

        recalcBulkSummary();
    }

    $('#applyDefaultQtyBtn').on('click', function() {
        applyDefaultQtyToAll();
    });

    // Pressing Enter in Default Transfer Qty applies it immediately instead of submitting the form
    $('#defaultTransferQty').on('keydown', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            applyDefaultQtyToAll();
        }
    });

    // Save Default Transfer Quantity persistently to settings
    $('#saveDefaultQtyBtn').on('click', function() {
        let defQty = getDefaultQtyValue();
        let $btn = $(this);
        $btn.prop('disabled', true);

        $.ajax({
            url: "{{ route('stock-transfer.save-default-qty') }}",
            method: 'POST',
            data: {
                _token: "{{ csrf_token() }}",
                default_transfer_qty: defQty
            },
            success: function(res) {
                if (res.success) {
                    $('#defaultQtySavedMsg').removeClass('d-none');
                    setTimeout(function() {
                        $('#defaultQtySavedMsg').addClass('d-none');
                    }, 3000);
                }
            },
            error: function(xhr) {
                alert(xhr.responseJSON?.message || 'Failed to save default quantity.');
            },
            complete: function() {
                $btn.prop('disabled', false);
            }
        });
    });

    // Clear all quantities & uncheck all rows
    $('#clearAllQtyBtn').on('click', function() {
        $('.bulk-item-row').each(function() {
            let $row = $(this);
            if ((parseInt($row.data('available')) || 0) > 0) {
                $row.find('.bulk-item-check').prop('checked', false);
                $row.find('.bulk-qty-input').val(0);
            }
        });
        recalcBulkSummary();
    });

    // Header Check All toggle (affects visible in-stock rows)
    $('#bulkCheckAll').on('change', function() {
        let isChecked = $(this).is(':checked');
        let defQty = getDefaultQtyValue();

        $('.bulk-item-row:visible').each(function() {
            let $row = $(this);
            let avail = parseInt($row.data('available')) || 0;
            if (avail > 0) {
                let $check = $row.find('.bulk-item-check');
                let $input = $row.find('.bulk-qty-input');
                $check.prop('checked', isChecked);
                if (isChecked) {
                    let currentQty = parseInt($input.val()) || 0;
                    if (currentQty <= 0) {
                        $input.val(Math.min(defQty, avail));
                    }
                } else {
                    $input.val(0);
                }
            }
        });

        recalcBulkSummary();
    });

    // Individual row checkbox toggle
    $(document).on('change', '.bulk-item-check', function() {
        let $row = $(this).closest('.bulk-item-row');
        let avail = parseInt($row.data('available')) || 0;
        let $input = $row.find('.bulk-qty-input');

        if ($(this).is(':checked')) {
            let cur = parseInt($input.val()) || 0;
            if (cur <= 0) {
                $input.val(Math.min(getDefaultQtyValue(), avail));
            }
        } else {
            $input.val(0);
        }

        recalcBulkSummary();
    });

    // Individual editable quantity input in grid
    $(document).on('input change', '.bulk-qty-input', function() {
        let valStr = $(this).val();
        if (valStr && valStr.includes('.')) {
            $(this).val(Math.floor(parseFloat(valStr)) || 0);
        }

        let $row = $(this).closest('.bulk-item-row');
        let qty = parseInt($(this).val()) || 0;
        let $check = $row.find('.bulk-item-check');

        if (qty > 0) {
            $check.prop('checked', true);
        } else {
            $check.prop('checked', false);
        }

        recalcBulkSummary();
    });

    // Live grid search & In-Stock Only filter
    function applyBulkGridFilter() {
        let q = ($('#bulkGridSearch').val() || '').trim().toLowerCase();
        let hideOut = $('#hideOutOfStockToggle').is(':checked');

        $('.bulk-item-row').each(function() {
            let $row = $(this);
            let avail = parseInt($row.data('available')) || 0;
            let searchHaystack = String($row.data('search') || '');

            let matchSearch = (q === '' || searchHaystack.indexOf(q) !== -1);
            let matchStock = (!hideOut || avail > 0);

            if (matchSearch && matchStock) {
                $row.show();
            } else {
                $row.hide();
            }
        });

        recalcBulkSummary();
    }

    $('#bulkGridSearch').on('input', applyBulkGridFilter);
    $('#hideOutOfStockToggle').on('change', applyBulkGridFilter);

    // Serialize selected items as JSON & confirm on submit (immune to PHP max_input_vars)
    $('#bulkTransferForm').on('submit', function(e) {
        let staffId = $('#bulk_staff_id').val();
        if (!staffId) {
            e.preventDefault();
            alert('Please select a Recipient Service Staff.');
            return false;
        }

        let itemsPayload = [];
        let totalUnits = 0;
        let hasErrors = false;

        $('.bulk-item-row').each(function() {
            let $row = $(this);
            let avail = parseInt($row.data('available')) || 0;
            let $check = $row.find('.bulk-item-check');
            let qty = parseInt($row.find('.bulk-qty-input').val()) || 0;

            if ($check.is(':checked') && qty > 0) {
                if (qty > avail) {
                    hasErrors = true;
                } else {
                    itemsPayload.push({
                        item_id: parseInt($row.data('item-id')),
                        quantity: qty
                    });
                    totalUnits += qty;
                }
            }
        });

        if (hasErrors) {
            e.preventDefault();
            alert('One or more items have a transfer quantity exceeding available Main Stock. Please fix highlighted rows.');
            return false;
        }

        if (itemsPayload.length === 0) {
            e.preventDefault();
            alert('Please select at least one item with a transfer quantity greater than 0.');
            return false;
        }

        let staffLabel = $('#bulk_staff_id option:selected').data('name') || 'selected service staff';
        if (!confirm(`Confirm bulk transfer of ${itemsPayload.length} item(s) (${totalUnits} total units) to ${staffLabel}?`)) {
            e.preventDefault();
            return false;
        }

        $('#bulk_items_json').val(JSON.stringify(itemsPayload));
    });

    // ==========================================
    // EDIT MODAL HANDLER
    // ==========================================
    function openEditTransferModal(id, date, staffId, itemId, quantity, remarks) {
        let url = "{{ url('/transactions/stock-transfer') }}/" + id;
        $('#editTransferForm').attr('action', url);
        $('#edit_transfer_date').val(date);
        
        if (editStaffSelectInstance) {
            editStaffSelectInstance.setValue(staffId);
        } else {
            $('#edit_staff_id').val(staffId);
        }

        if (editItemSelectInstance) {
            editItemSelectInstance.setValue(itemId);
        } else {
            $('#edit_item_id').val(itemId);
        }

        $('#edit_quantity').val(Math.floor(quantity));
        $('#edit_remarks').val(remarks);

        let modalEl = document.getElementById('editTransferModal');
        let modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();
    }
</script>
@endpush
