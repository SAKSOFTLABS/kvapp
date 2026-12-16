@extends('layouts.app')

@section('title', 'Edit Check-In Voucher ' . $voucher->voucher_number)

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h3 class="fw-extrabold mb-0"><i class="bi bi-pencil-square text-primary me-2"></i> Edit Check-In Voucher</h3>
        <p class="text-muted small mb-0">Modify voucher details and scanned set top boxes for intake voucher {{ $voucher->voucher_number }}</p>
    </div>
    <a href="{{ route('stb-checkin.index') }}" class="btn btn-outline-secondary rounded-3">
        <i class="bi bi-arrow-left me-1"></i> Back to Checkin List
    </a>
</div>

<div class="row g-4 mb-4">
    <div class="col-12">
        <div class="kv-card">
            <form action="{{ route('stb-checkin.update', $voucher->id) }}" method="POST" id="editVoucherForm">
                @csrf
                @method('PUT')

                <!-- Voucher Header Meta Fields -->
                <div class="row g-3 mb-3">
                    <div class="col-12 col-md-4">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label fw-bold small mb-0">Voucher Number *</label>
                        </div>
                        <input type="text" class="form-control form-control-kv" value="{{ $voucher->voucher_number }}" readonly>
                    </div>
                    <div class="col-12 col-md-4">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label fw-bold small mb-0">Intake Date *</label>
                        </div>
                        <input type="date" name="checkin_date" class="form-control form-control-kv" value="{{ old('checkin_date', $voucher->checkin_date) }}" required>
                    </div>
                    <div class="col-12 col-md-4">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label fw-bold small mb-0">Cable Operator *</label>
                            @if(Auth::user()->isAdmin() || Auth::user()->isFrontOffice())
                            <a href="{{ route('operators.index') }}" target="_blank" class="small text-primary text-decoration-none fw-bold">+ Add</a>
                            @endif
                        </div>
                        <select name="operator_id" id="edit_voucher_operator_id" class="form-select form-select-kv" required>
                            <option value="">-- Choose Cable Operator --</option>
                            @foreach($operators as $op)
                            <option value="{{ $op->id }}" {{ $voucher->operator_id == $op->id ? 'selected' : '' }}>{{ $op->operator_name }} ({{ $op->operator_code }})</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold small">Voucher Remarks / Intake Batch Note</label>
                    <input type="text" name="remarks" class="form-control form-control-kv" value="{{ old('remarks', $voucher->remarks) }}">
                </div>

                <!-- Barcode Scan Field -->
                <div class="p-3 bg-light rounded-3 border mb-3">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <label class="form-label fw-bold small text-dark mb-0"><i class="bi bi-qr-code-scan me-1 text-primary"></i> Scan Additional Barcode into Voucher Grid</label>
                        <button class="btn btn-warning btn-sm text-dark fw-bold px-3 rounded-3 text-nowrap" type="button" id="btnEditGenerateTempCode" title="Generate sequential temporary barcode (T001, T002, ...)">
                            <i class="bi bi-plus-lg me-1"></i> Temporary Code
                        </button>
                    </div>
                    <div class="input-group">
                        <button class="btn btn-outline-secondary px-3" type="button" onclick="startCameraScanner('#edit_scan_barcode_input')" title="Click to scan barcode using camera">
                            <i class="bi bi-camera-fill text-primary fs-5"></i>
                        </button>
                        <input type="text" id="edit_scan_barcode_input" class="form-control form-control-kv fs-5 fw-bold" placeholder="Scan barcode with laser scanner or camera...">
                        <button class="btn btn-primary btn-kv-primary px-4 text-nowrap" type="button" id="btnEditAddScan">
                            <i class="bi bi-plus-lg me-1"></i> Add to Voucher
                        </button>
                    </div>
                </div>

                <!-- Live Status Alert Box -->
                <div id="editScanStatusAlert" class="alert d-none py-2 rounded-3 small mb-3">
                    <i class="me-1" id="editScanStatusIcon"></i> <span id="editScanStatusText"></span>
                </div>

                <!-- Voucher Item Grid Table -->
                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h6 class="fw-bold m-0"><i class="bi bi-list-check me-1 text-primary"></i> Scanned STB Boxes Grid</h6>
                        <span class="badge bg-primary rounded-pill px-3 py-2 fs-7" id="editVoucherBoxCountBadge">{{ count($voucher->items) }} STB Units</span>
                    </div>

                    <div class="table-responsive border rounded-3 overflow-hidden">
                        <table class="table table-hover align-middle small mb-0">
                            <thead class="table-dark">
                                <tr>
                                    <th style="width: 50px;">#</th>
                                    <th>Barcode Number</th>
                                    <th>Box Model</th>
                                    <th>Intake Status</th>
                                    <th class="text-end" style="width: 80px;">Action</th>
                                </tr>
                            </thead>
                            <tbody id="editVoucherGridBody">
                                @foreach($voucher->items as $index => $item)
                                @php
                                    $isTempItem = $item->setTopBox
                                        ? $item->setTopBox->isTemporaryBarcode()
                                        : \App\Models\SetTopBox::matchesTemporaryPattern($item->barcode_number);
                                @endphp
                                <tr id="gridRow_{{ $item->set_top_box_id }}" data-barcode="{{ strtoupper(trim($item->barcode_number)) }}">
                                    <td class="row-seq">{{ $index + 1 }}</td>
                                    <td>
                                        <div class="fw-bold text-dark">
                                            <i class="bi {{ $isTempItem ? 'bi-tag-fill text-warning' : 'bi-upc-scan text-primary' }} me-1"></i> {{ $item->barcode_number }}
                                            @if($isTempItem)
                                                <span class="badge bg-warning text-dark border border-warning-subtle ms-1" style="font-size: 0.68rem;">TEMP</span>
                                            @endif
                                        </div>
                                        <input type="hidden" name="box_ids[]" value="{{ $item->set_top_box_id }}">
                                    </td>
                                    <td>{{ $item->setTopBox->boxModel->model_name ?? ($item->setTopBox->box_name ?? 'N/A') }}</td>
                                    <td>
                                        <span class="badge {{ $item->setTopBox->status_badge_class ?? 'bg-warning-subtle text-warning' }} rounded-pill px-3 py-1 fw-bold fs-8">
                                            {{ $item->setTopBox->status_label ?? 'Complaint' }}
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <button type="button" class="btn btn-sm btn-outline-danger btn-icon" onclick="removeEditBoxFromGrid({{ $item->set_top_box_id }}, '{{ strtoupper(trim($item->barcode_number)) }}')">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Footer Submit -->
                <div class="d-flex justify-content-between align-items-center pt-3 border-top">
                    <a href="{{ route('stb-checkin.index') }}" class="btn btn-light rounded-3">Cancel</a>
                    <button type="submit" class="btn btn-kv-primary py-2.5 px-4 fs-6">
                        <i class="bi bi-check-circle-fill me-1"></i> Update Check-In Voucher
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Auto Quick Registration / Temporary STB Modal for Edit Page -->
<div class="modal fade" id="editAutoRegisterModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
            <form id="editQuickRegisterForm" onsubmit="return false;">
                <input type="hidden" id="edit_auto_is_temporary" value="0">
                <div class="modal-header bg-primary text-white" id="editAutoRegisterModalHeader">
                    <h5 class="modal-title fw-bold" id="editAutoRegisterModalTitle"><i class="bi bi-plus-circle-fill me-2"></i> Register New STB Unit</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" id="closeEditRegisterModalBtn"></button>
                </div>
                <div class="modal-body text-start">
                    <div class="alert alert-warning py-2 small mb-3" id="editAutoRegisterModalAlert">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i> Barcode not found in database. Complete registration to add into this voucher.
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold small" id="editAutoBarcodeLabel">Scanned Barcode Number (Auto-Filled) *</label>
                        <input type="text" id="edit_auto_barcode_number" class="form-control form-control-kv bg-light fw-bold text-primary fs-5" readonly required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold small">Select Box Model (Item Group) *</label>
                        <select id="edit_auto_box_model_id" class="form-select form-select-kv" required style="cursor: pointer;">
                            <option value="">-- Select Box Model --</option>
                            @foreach($boxModels as $bm)
                            <option value="{{ $bm->id }}">{{ $bm->model_name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold small">Remarks / Issue Details</label>
                        <textarea id="edit_auto_remarks" class="form-control form-control-kv" rows="2" placeholder="e.g. Complaint: No signal / Power issue"></textarea>
                    </div>
                </div>
                <div class="modal-footer border-top-0">
                    <button type="button" class="btn btn-light rounded-3" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-kv-primary" id="btnEditSubmitQuickRegister">Register & Add to Voucher Grid</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    let scannedBoxIds = new Set([
        @foreach($voucher->items as $item)
            {{ $item->set_top_box_id }},
        @endforeach
    ]);
    let scannedBarcodes = new Set([
        @foreach($voucher->items as $item)
            "{{ strtoupper(trim($item->barcode_number)) }}",
        @endforeach
    ]);
    let stagedTempBarcodes = new Set();
    let generatedTempCodes = new Set();
    let gridCounter = {{ count($voucher->items) }};
    let tempInputIndex = 0;
    let editOperatorSelect = null;

    $(document).ready(function() {
        if (document.getElementById('edit_voucher_operator_id')) {
            editOperatorSelect = new TomSelect('#edit_voucher_operator_id', {
                create: false,
                placeholder: 'Type to search Cable Operator...',
                allowEmptyOption: true
            });
        }
    });

    function escapeHtml(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function showEditScanAlert(type, icon, message) {
        $('#editScanStatusAlert')
            .removeClass('d-none alert-success alert-warning alert-danger alert-info')
            .addClass(`alert-${type}`);
        $('#editScanStatusIcon').removeClass().addClass(`bi ${icon}`);
        $('#editScanStatusText').text(message);
    }

    $('#btnEditGenerateTempCode').on('click', function(e) {
        e.preventDefault();
        let $btn = $(this);
        let originalHtml = $btn.html();
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span> Generating...');

        $.ajax({
            url: "{{ route('stb-checkin.generate-temp-code') }}",
            type: "POST",
            headers: { 'Accept': 'application/json' },
            data: { _token: "{{ csrf_token() }}" },
            success: function(res) {
                if (res.success && res.barcode) {
                    let code = String(res.barcode).toUpperCase().trim();
                    generatedTempCodes.add(code);
                    $('#edit_scan_barcode_input').val(code).focus().select();
                    showEditScanAlert('info', 'bi-tag-fill', `Temporary barcode ${code} generated! Click "+ Add to Voucher" (or press Enter) to select Box Model and add it.`);
                } else {
                    showEditScanAlert('danger', 'bi-x-circle-fill', res.message || 'Could not generate temporary barcode.');
                }
            },
            error: function(xhr) {
                let msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Failed to generate temporary barcode.';
                showEditScanAlert('danger', 'bi-x-circle-fill', msg);
            },
            complete: function() {
                $btn.prop('disabled', false).html(originalHtml);
            }
        });
    });

    $('#edit_scan_barcode_input').on('keydown', function(e) {
        if (e.key === 'Enter' || e.keyCode === 13) {
            e.preventDefault();
            processEditBarcodeLookup();
            return false;
        }
    });

    $('#edit_scan_barcode_input').on('barcode:scanned', function() {
        processEditBarcodeLookup();
    });

    $('#btnEditAddScan').on('click', function(e) {
        e.preventDefault();
        processEditBarcodeLookup();
    });

    function openEditRegisterModal(barcode, isTemporary) {
        $('#edit_auto_barcode_number').val(barcode);
        $('#edit_auto_is_temporary').val(isTemporary ? '1' : '0');
        $('#edit_auto_box_model_id').val('');
        $('#edit_auto_remarks').val('');

        if (isTemporary) {
            $('#editAutoRegisterModalHeader').removeClass('bg-primary text-white').addClass('bg-warning text-dark');
            $('#closeEditRegisterModalBtn').removeClass('btn-close-white');
            $('#editAutoRegisterModalTitle').html('<i class="bi bi-tag-fill me-2"></i> Assign Temporary STB Details');
            $('#editAutoRegisterModalAlert')
                .removeClass('alert-warning')
                .addClass('alert-info')
                .html('<i class="bi bi-info-circle-fill me-1"></i> Temporary Barcode <strong>' + escapeHtml(barcode) + '</strong>: Select STB Box Model and enter remarks. The STB item record will be created automatically when you update this voucher.');
            $('#editAutoBarcodeLabel').text('Temporary Barcode (Auto-Generated) *');
            $('#btnEditSubmitQuickRegister').text('Add Temporary STB to Voucher Grid');
        } else {
            $('#editAutoRegisterModalHeader').removeClass('bg-warning text-dark').addClass('bg-primary text-white');
            $('#closeEditRegisterModalBtn').addClass('btn-close-white');
            $('#editAutoRegisterModalTitle').html('<i class="bi bi-plus-circle-fill me-2"></i> Register New STB Unit');
            $('#editAutoRegisterModalAlert')
                .removeClass('alert-info')
                .addClass('alert-warning')
                .html('<i class="bi bi-exclamation-triangle-fill me-1"></i> Barcode not found in database. Complete registration to add into this voucher.');
            $('#editAutoBarcodeLabel').text('Scanned Barcode Number (Auto-Filled) *');
            $('#btnEditSubmitQuickRegister').text('Register & Add to Voucher Grid');
        }

        let modalEl = document.getElementById('editAutoRegisterModal');
        let modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();

        setTimeout(() => { $('#edit_auto_box_model_id').focus(); }, 300);
    }

    function closeEditRegisterModal() {
        let modalEl = document.getElementById('editAutoRegisterModal');
        let modal = bootstrap.Modal.getInstance(modalEl);
        if (modal) {
            modal.hide();
        } else {
            $('#editAutoRegisterModal').modal('hide');
        }
        setTimeout(function() {
            $('.modal-backdrop').remove();
            $('body').removeClass('modal-open').css('overflow', '');
        }, 300);
    }

    function processEditBarcodeLookup() {
        let barcode = $('#edit_scan_barcode_input').val().trim();
        if (!barcode) return;

        let normalizedCode = barcode.toUpperCase();
        if (scannedBarcodes.has(normalizedCode)) {
            showEditScanAlert('danger', 'bi-exclamation-octagon-fill', 'Barcode ' + barcode + ' is already in this voucher!');
            $('#edit_scan_barcode_input').val('').focus();
            return;
        }

        $.ajax({
            url: "{{ route('stb-checkin.lookup') }}",
            data: { barcode: barcode },
            headers: { 'Accept': 'application/json' },
            success: function(res) {
                if (res.success) {
                    if (res.found) {
                        addEditBoxToGrid(res.box);
                        $('#edit_scan_barcode_input').val('').focus();
                    } else {
                        let isTemp = generatedTempCodes.has(normalizedCode) || Boolean(res.is_temporary);
                        let displayBarcode = isTemp ? normalizedCode : res.barcode;
                        $('#edit_scan_barcode_input').val('');
                        openEditRegisterModal(displayBarcode, isTemp);
                    }
                }
            },
            error: function() {
                showEditScanAlert('danger', 'bi-x-circle-fill', 'Failed to perform barcode lookup.');
            }
        });
    }

    $('#editQuickRegisterForm').on('submit', function(e) {
        e.preventDefault();
        $('#btnEditSubmitQuickRegister').click();
        return false;
    });

    $('#btnEditSubmitQuickRegister').on('click', function() {
        let modelId = $('#edit_auto_box_model_id').val();
        let modelName = $('#edit_auto_box_model_id option:selected').text();
        let barcode = $('#edit_auto_barcode_number').val().trim();
        let remarks = $('#edit_auto_remarks').val().trim();
        let isTemp = $('#edit_auto_is_temporary').val() === '1';

        if (!modelId) {
            alert('Please select a Box Model.');
            $('#edit_auto_box_model_id').focus();
            return;
        }

        if (isTemp) {
            let normalizedCode = barcode.toUpperCase();
            if (scannedBarcodes.has(normalizedCode)) {
                alert('Temporary barcode ' + normalizedCode + ' is already in this voucher!');
                return;
            }
            closeEditRegisterModal();
            addEditTempBoxToGrid({
                barcode_number: normalizedCode,
                box_model_id: modelId,
                box_name: modelName,
                remarks: remarks
            });
            showEditScanAlert('success', 'bi-tag-fill', 'Temporary STB ' + normalizedCode + ' added to voucher grid. It will be saved on update.');
            setTimeout(() => { $('#edit_scan_barcode_input').focus(); }, 400);
            return;
        }

        let $btn = $(this);
        $btn.prop('disabled', true);

        $.ajax({
            url: "{{ route('stb-checkin.register') }}",
            type: "POST",
            headers: { 'Accept': 'application/json' },
            data: {
                _token: "{{ csrf_token() }}",
                box_model_id: modelId,
                barcode_number: barcode,
                remarks: remarks,
                is_temporary: 0
            },
            success: function(res) {
                if (res.success && res.box) {
                    closeEditRegisterModal();
                    addEditBoxToGrid(res.box);
                    showEditScanAlert('success', 'bi-check-circle-fill', 'New STB ' + res.box.barcode_number + ' registered and added!');
                    setTimeout(() => { $('#edit_scan_barcode_input').focus(); }, 400);
                }
            },
            error: function(xhr) {
                let errorMsg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Failed to register STB unit.';
                alert(errorMsg);
            },
            complete: function() {
                $btn.prop('disabled', false);
            }
        });
    });

    $('#editVoucherForm').on('submit', function(e) {
        if (scannedBoxIds.size + stagedTempBarcodes.size === 0) {
            e.preventDefault();
            alert('Please scan at least one STB box into the grid before updating the voucher.');
            $('#edit_scan_barcode_input').focus();
            return false;
        }
    });

    function addEditBoxToGrid(box) {
        let normalizedCode = String(box.barcode_number || '').toUpperCase().trim();
        if (scannedBoxIds.has(box.id) || scannedBarcodes.has(normalizedCode)) {
            showEditScanAlert('danger', 'bi-exclamation-octagon-fill', 'Barcode ' + box.barcode_number + ' is already in this voucher!');
            return;
        }

        scannedBoxIds.add(box.id);
        scannedBarcodes.add(normalizedCode);
        gridCounter++;

        let tempBadge = box.is_temporary
            ? ' <span class="badge bg-warning text-dark border border-warning-subtle ms-1" style="font-size: 0.68rem;">TEMP</span>'
            : '';

        let rowHtml = `
        <tr id="gridRow_${box.id}" data-barcode="${escapeHtml(normalizedCode)}" class="table-success">
            <td class="row-seq">${gridCounter}</td>
            <td>
                <div class="fw-bold text-dark">
                    <i class="bi bi-upc-scan me-1 text-primary"></i> ${escapeHtml(box.barcode_number)}${tempBadge}
                </div>
                <input type="hidden" name="box_ids[]" value="${box.id}">
            </td>
            <td>${escapeHtml(box.box_name)}</td>
            <td><span class="badge ${box.status_badge_class || 'bg-warning-subtle text-warning'} rounded-pill px-3 py-1 fw-bold fs-8">${escapeHtml(box.status_label || 'Complaint')}</span></td>
            <td class="text-end">
                <button type="button" class="btn btn-sm btn-outline-danger btn-icon" onclick="removeEditBoxFromGrid(${box.id}, '${escapeHtml(normalizedCode)}')">
                    <i class="bi bi-trash"></i>
                </button>
            </td>
        </tr>`;

        $('#editVoucherGridBody').append(rowHtml);
        updateEditBoxCount();
        showEditScanAlert('success', 'bi-check-circle-fill', 'STB Barcode ' + box.barcode_number + ' added to grid.');
    }

    function addEditTempBoxToGrid(tempBox) {
        let normalizedCode = String(tempBox.barcode_number || '').toUpperCase().trim();
        if (scannedBarcodes.has(normalizedCode)) {
            showEditScanAlert('danger', 'bi-exclamation-octagon-fill', 'Temporary barcode ' + normalizedCode + ' is already in this voucher!');
            return;
        }

        scannedBarcodes.add(normalizedCode);
        stagedTempBarcodes.add(normalizedCode);
        gridCounter++;
        let idx = tempInputIndex++;
        let rowDomId = 'gridRow_temp_' + idx;

        let remarksHint = tempBox.remarks
            ? `<div class="text-muted" style="font-size: 0.72rem;">${escapeHtml(tempBox.remarks)}</div>`
            : '';

        let rowHtml = `
        <tr id="${rowDomId}" data-barcode="${escapeHtml(normalizedCode)}" class="table-warning">
            <td class="row-seq">${gridCounter}</td>
            <td>
                <div class="fw-bold text-dark">
                    <i class="bi bi-tag-fill me-1 text-warning"></i> ${escapeHtml(normalizedCode)}
                    <span class="badge bg-warning text-dark border border-warning-subtle ms-1" style="font-size: 0.68rem;">TEMP</span>
                </div>
                <input type="hidden" name="temp_boxes[${idx}][barcode_number]" value="${escapeHtml(normalizedCode)}">
                <input type="hidden" name="temp_boxes[${idx}][box_model_id]" value="${escapeHtml(tempBox.box_model_id)}">
                <input type="hidden" name="temp_boxes[${idx}][remarks]" value="${escapeHtml(tempBox.remarks)}">
            </td>
            <td>
                <div class="fw-semibold">${escapeHtml(tempBox.box_name)}</div>
                ${remarksHint}
            </td>
            <td>
                <span class="badge bg-warning-subtle text-dark border border-warning rounded-pill px-3 py-1 fw-bold fs-8">
                    Temporary (Auto-Creates on Update)
                </span>
            </td>
            <td class="text-end">
                <button type="button" class="btn btn-sm btn-outline-danger btn-icon" onclick="removeEditTempBoxFromGrid('${rowDomId}', '${escapeHtml(normalizedCode)}')">
                    <i class="bi bi-trash"></i>
                </button>
            </td>
        </tr>`;

        $('#editVoucherGridBody').append(rowHtml);
        updateEditBoxCount();
    }

    function removeEditBoxFromGrid(boxId, normalizedCode) {
        $(`#gridRow_${boxId}`).remove();
        scannedBoxIds.delete(boxId);
        if (normalizedCode) {
            scannedBarcodes.delete(normalizedCode);
        }
        renumberEditRows();
        updateEditBoxCount();
    }

    function removeEditTempBoxFromGrid(rowDomId, normalizedCode) {
        $(`#${rowDomId}`).remove();
        stagedTempBarcodes.delete(normalizedCode);
        scannedBarcodes.delete(normalizedCode);
        renumberEditRows();
        updateEditBoxCount();
    }

    function renumberEditRows() {
        let seq = 0;
        $('#editVoucherGridBody tr').each(function() {
            seq++;
            $(this).find('.row-seq').text(seq);
        });
        gridCounter = seq;
    }

    function updateEditBoxCount() {
        $('#editVoucherBoxCountBadge').text((scannedBoxIds.size + stagedTempBarcodes.size) + ' STB Units');
    }
</script>
@endpush
