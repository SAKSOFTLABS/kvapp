@extends('layouts.app')

@section('title', 'QC Inspection Module')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h3 class="fw-extrabold mb-1"><i class="bi bi-patch-check-fill text-success me-2"></i> Quality Control (QC) Inspection</h3>
        <p class="text-muted small mb-0">Verify serviced Set Top Boxes, perform testing checks, and mark boxes Tested OK or return to Complaint.</p>
    </div>
</div>

<!-- Scan STB Box Barcode & Perform QC -->
<div class="kv-card mb-4 p-3">
    <h6 class="fw-bold mb-2 text-dark">
        <i class="bi bi-qr-code-scan text-success me-2"></i> Scan STB Box Barcode
    </h6>
    <div class="input-group">
        <button class="btn btn-outline-secondary px-3" type="button" onclick="startCameraScanner('#qc_barcode_scan_input')" title="Scan barcode with camera">
            <i class="bi bi-camera-fill text-primary fs-5"></i>
        </button>
        <input type="text" id="qc_barcode_scan_input" class="form-control form-control-kv fs-5 fw-bold" placeholder="Scan STB barcode with laser scanner or camera to perform QC..." autofocus>
        <button class="btn btn-kv-accent px-4 fw-bold text-nowrap" type="button" id="btnQcScanLookup">
            <i class="bi bi-patch-check me-1"></i> Scan &amp; Perform QC
        </button>
    </div>
    <div id="qcScanStatusAlert" class="alert d-none py-2 px-3 rounded-3 small mt-3 mb-0">
        <i class="me-1" id="qcScanStatusIcon"></i> <span id="qcScanStatusText"></span>
    </div>
</div>

<div class="row g-4 mb-4">
    <!-- Pending QC Verification Table (Full Width) -->
    <div class="col-12">
        <div class="kv-card">
            <h5 class="fw-bold mb-3 border-bottom pb-2">
                <i class="bi bi-hourglass-split text-warning me-2"></i> Serviced Boxes Awaiting QC Testing
                <span class="badge bg-warning text-dark ms-2">{{ $pendingBoxes->total() }} Pending</span>
            </h5>

            <div class="table-responsive">
                <table class="table table-hover align-middle small mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Barcode & Model</th>
                            <th>Service Ticket #</th>
                            <th>Operator</th>
                            <th>Last Serviced By</th>
                            <th class="text-end">QC Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($pendingBoxes as $box)
                        @php $lastService = $box->serviceHistory->first(); @endphp
                        <tr>
                            <td>
                                <div class="fw-bold text-dark"><i class="bi bi-upc-scan me-1 text-primary"></i> {{ $box->barcode_number }}</div>
                                <div class="text-muted fs-8">{{ $box->box_name }}</div>
                            </td>
                            <td>
                                @if($lastService && $lastService->service_code)
                                    <span class="badge bg-light text-primary border fw-bold"><i class="bi bi-tools me-1"></i> {{ $lastService->service_code }}</span>
                                @else
                                    <span class="text-muted small">N/A</span>
                                @endif
                            </td>
                            <td>
                                @if($box->operator)
                                <span class="badge bg-secondary-subtle text-secondary">{{ $box->operator->operator_name }}</span>
                                @else
                                <span class="text-muted">Unassigned</span>
                                @endif
                            </td>
                            <td>
                                <div><i class="bi bi-person me-1 text-muted"></i> {{ $lastService->technician->name ?? 'N/A' }}</div>
                                <span class="text-muted fs-8">{{ $lastService ? \Carbon\Carbon::parse($lastService->service_date)->format('d M Y') : '' }}</span>
                            </td>
                            <td class="text-end">
                                <button class="btn btn-sm btn-kv-accent rounded-3 px-3" data-bs-toggle="modal" data-bs-target="#qcModal{{ $box->id }}">
                                    <i class="bi bi-patch-check me-1"></i> Perform QC
                                </button>
                            </td>
                        </tr>

                        <!-- QC Verification Modal -->
                        <div class="modal fade" id="qcModal{{ $box->id }}" tabindex="-1" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
                                    <form action="{{ route('qc.store') }}" method="POST">
                                        @csrf
                                        <input type="hidden" name="set_top_box_id" value="{{ $box->id }}">
                                        <input type="hidden" name="service_transaction_id" value="{{ $lastService->id ?? '' }}">
                                        
                                        <div class="modal-header">
                                            <h5 class="modal-title fw-bold"><i class="bi bi-patch-check text-success me-2"></i> QC Test Verification</h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body text-start">
                                            <div class="p-3 bg-light rounded-3 mb-3 border">
                                                <div class="row g-2 small">
                                                    <div class="col-6"><strong>STB Barcode:</strong> <code>{{ $box->barcode_number }}</code></div>
                                                    <div class="col-6"><strong>Model:</strong> {{ $box->box_name }}</div>
                                                    <div class="col-6"><strong>Service Ticket #:</strong> <span class="fw-bold text-primary">{{ $lastService->service_code ?? 'N/A' }}</span></div>
                                                    <div class="col-6"><strong>Operator:</strong> {{ $box->operator->operator_name ?? 'N/A' }}</div>
                                                    <div class="col-12"><strong>Serviced Technician:</strong> {{ $lastService->technician->name ?? 'N/A' }}</div>
                                                </div>
                                            </div>

                                            <div class="mb-3">
                                                <label class="form-label fw-bold small">QC Test Result *</label>
                                                <div class="d-flex flex-column gap-2">
                                                    <div class="form-check p-3 border rounded-3 bg-success-subtle text-success">
                                                        <input class="form-check-input ms-0 me-2" type="radio" name="qc_status" id="qc_pass_{{ $box->id }}" value="tested_ok" checked>
                                                        <label class="form-check-label fw-bold" for="qc_pass_{{ $box->id }}">
                                                            <i class="bi bi-check-circle-fill me-1"></i> TESTED OK (Pass QC - Ready for Operator Return)
                                                        </label>
                                                    </div>
                                                    <div class="form-check p-3 border rounded-3 bg-warning-subtle text-warning">
                                                        <input class="form-check-input ms-0 me-2" type="radio" name="qc_status" id="qc_fail_{{ $box->id }}" value="complaint">
                                                        <label class="form-check-label fw-bold" for="qc_fail_{{ $box->id }}">
                                                            <i class="bi bi-arrow-counterclockwise me-1"></i> REJECT / RE-COMPLAINT (Return to Technician for Reservice)
                                                        </label>
                                                    </div>
                                                    <div class="form-check p-3 border rounded-3 bg-danger-subtle text-danger">
                                                        <input class="form-check-input ms-0 me-2" type="radio" name="qc_status" id="qc_flash_{{ $box->id }}" value="flash">
                                                        <label class="form-check-label fw-bold" for="qc_flash_{{ $box->id }}">
                                                            <i class="bi bi-x-circle-fill me-1"></i> FLASH (Unrepairable Dead Box)
                                                        </label>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="mb-3">
                                                <label class="form-label fw-bold small">QC Test Remarks / Inspection Notes</label>
                                                <textarea name="remarks" class="form-control form-control-kv" rows="2" placeholder="e.g. Signal quality test passed 100%, tuner working fine."></textarea>
                                            </div>
                                        </div>
                                        <div class="modal-footer border-top-0">
                                            <button type="button" class="btn btn-light rounded-3" data-bs-dismiss="modal">Cancel</button>
                                            <button type="submit" class="btn btn-kv-primary">Submit QC Result</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                        @empty
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4"><i class="bi bi-check2-all fs-3 d-block mb-1 text-success opacity-50"></i> All serviced STBs have been tested and verified!</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-3">
                {{ $pendingBoxes->links() }}
            </div>
        </div>
    </div>

    <!-- Recent QC Audit Logs (Full Width) -->
    <div class="col-12">
        <div class="kv-card">
            <h5 class="fw-bold mb-3 border-bottom pb-2"><i class="bi bi-journal-check text-primary me-2"></i> Recent QC Audit Log</h5>
            <div class="table-responsive">
                <table class="table table-hover align-middle small mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>QC Voucher #</th>
                            <th>STB Barcode & Model</th>
                            <th>Service Ticket #</th>
                            <th>QC Status</th>
                            <th>Inspector</th>
                            <th>Date</th>
                            <th class="text-end text-nowrap" style="min-width: 120px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($qcLogs as $log)
                        <tr>
                            <td>
                                <span class="fw-bold text-primary"><i class="bi bi-patch-check-fill me-1 text-success"></i> {{ $log->voucher_number }}</span>
                            </td>
                            <td>
                                <div class="fw-bold text-dark">{{ $log->setTopBox->barcode_number ?? 'N/A' }}</div>
                                <span class="text-muted fs-8">{{ $log->setTopBox->box_name ?? '' }} ({{ $log->setTopBox->operator->operator_name ?? 'Unassigned' }})</span>
                            </td>
                            <td>
                                @if($log->serviceTransaction && $log->serviceTransaction->service_code)
                                    <span class="badge bg-light text-dark border">{{ $log->serviceTransaction->service_code }}</span>
                                @else
                                    <span class="text-muted small">N/A</span>
                                @endif
                            </td>
                            <td>
                                @if($log->qc_status === 'tested_ok')
                                    <span class="badge bg-success-subtle text-success">TESTED OK</span>
                                @elseif($log->qc_status === 'complaint')
                                    <span class="badge bg-warning-subtle text-warning">QC REJECTED</span>
                                @else
                                    <span class="badge bg-danger-subtle text-danger">FLASH</span>
                                @endif
                            </td>
                            <td>{{ $log->inspector->name ?? 'N/A' }}</td>
                            <td>{{ \Carbon\Carbon::parse($log->qc_date)->format('d M Y') }}</td>
                            <td class="text-end text-nowrap">
                                <div class="d-inline-flex align-items-center justify-content-end gap-1">
                                    <button type="button" class="btn btn-sm btn-outline-primary rounded-3" data-bs-toggle="modal" data-bs-target="#editQcModal{{ $log->id }}" title="Edit QC Voucher">
                                        <i class="bi bi-pencil-square me-1"></i> Edit
                                    </button>
                                    <form action="{{ route('qc.destroy', $log->id) }}" method="POST" class="d-inline m-0" onsubmit="return confirm('Are you sure you want to delete QC Voucher {{ $log->voucher_number }}? The STB will return to Pending QC list.');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger rounded-3" title="Delete QC Voucher">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>

                        <!-- Edit QC Voucher Modal -->
                        <div class="modal fade" id="editQcModal{{ $log->id }}" tabindex="-1" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
                                    <form action="{{ route('qc.update', $log->id) }}" method="POST">
                                        @csrf
                                        @method('PUT')
                                        
                                        <div class="modal-header">
                                            <h5 class="modal-title fw-bold"><i class="bi bi-pencil-square text-primary me-2"></i> Edit QC Voucher #{{ $log->voucher_number }}</h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body text-start">
                                            <div class="p-3 bg-light rounded-3 mb-3 border">
                                                <div class="row g-2 small">
                                                    <div class="col-6"><strong>STB Barcode:</strong> <code>{{ $log->setTopBox->barcode_number ?? 'N/A' }}</code></div>
                                                    <div class="col-6"><strong>Model:</strong> {{ $log->setTopBox->box_name ?? 'N/A' }}</div>
                                                    <div class="col-6"><strong>QC Voucher #:</strong> <span class="fw-bold text-primary">{{ $log->voucher_number }}</span></div>
                                                    <div class="col-6"><strong>Inspector:</strong> {{ $log->inspector->name ?? 'N/A' }}</div>
                                                </div>
                                            </div>

                                            <div class="mb-3">
                                                <label class="form-label fw-bold small">QC Test Result *</label>
                                                <div class="d-flex flex-column gap-2">
                                                    <div class="form-check p-3 border rounded-3 bg-success-subtle text-success">
                                                        <input class="form-check-input ms-0 me-2" type="radio" name="qc_status" id="edit_qc_pass_{{ $log->id }}" value="tested_ok" {{ $log->qc_status === 'tested_ok' ? 'checked' : '' }}>
                                                        <label class="form-check-label fw-bold" for="edit_qc_pass_{{ $log->id }}">
                                                            <i class="bi bi-check-circle-fill me-1"></i> TESTED OK (Pass QC - Ready for Operator Return)
                                                        </label>
                                                    </div>
                                                    <div class="form-check p-3 border rounded-3 bg-warning-subtle text-warning">
                                                        <input class="form-check-input ms-0 me-2" type="radio" name="qc_status" id="edit_qc_fail_{{ $log->id }}" value="complaint" {{ $log->qc_status === 'complaint' ? 'checked' : '' }}>
                                                        <label class="form-check-label fw-bold" for="edit_qc_fail_{{ $log->id }}">
                                                            <i class="bi bi-arrow-counterclockwise me-1"></i> REJECT / RE-COMPLAINT (Return to Technician for Reservice)
                                                        </label>
                                                    </div>
                                                    <div class="form-check p-3 border rounded-3 bg-danger-subtle text-danger">
                                                        <input class="form-check-input ms-0 me-2" type="radio" name="qc_status" id="edit_qc_flash_{{ $log->id }}" value="flash" {{ $log->qc_status === 'flash' ? 'checked' : '' }}>
                                                        <label class="form-check-label fw-bold" for="edit_qc_flash_{{ $log->id }}">
                                                            <i class="bi bi-x-circle-fill me-1"></i> FLASH (Unrepairable Dead Box)
                                                        </label>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="mb-3">
                                                <label class="form-label fw-bold small">QC Test Remarks / Inspection Notes</label>
                                                <textarea name="remarks" class="form-control form-control-kv" rows="2" placeholder="e.g. Re-tested tuner, signal clear.">{{ $log->remarks }}</textarea>
                                            </div>
                                        </div>
                                        <div class="modal-footer border-top-0">
                                            <button type="button" class="btn btn-light rounded-3" data-bs-dismiss="modal">Cancel</button>
                                            <button type="submit" class="btn btn-primary btn-kv-primary">Save Changes</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                        @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">No QC audit logs recorded yet.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-3">
                {{ $qcLogs->links() }}
            </div>
        </div>
    </div>
</div>

<!-- Quick Scan Perform QC Modal -->
<div class="modal fade" id="scanQcModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
            <form action="{{ route('qc.store') }}" method="POST" id="scanQcForm">
                @csrf
                <input type="hidden" name="set_top_box_id" id="scan_qc_box_id" required>
                <input type="hidden" name="service_transaction_id" id="scan_qc_service_id">

                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title fw-bold"><i class="bi bi-patch-check-fill me-2"></i> QC Test Verification</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-start">
                    <div class="p-3 bg-light rounded-3 mb-3 border">
                        <div class="row g-2 small">
                            <div class="col-6"><strong>STB Barcode:</strong> <span id="scan_qc_barcode" class="fw-bold text-primary font-monospace">--</span></div>
                            <div class="col-6"><strong>Model:</strong> <span id="scan_qc_model">--</span></div>
                            <div class="col-6"><strong>Service Ticket #:</strong> <span id="scan_qc_ticket" class="fw-bold text-primary">--</span></div>
                            <div class="col-6"><strong>Operator:</strong> <span id="scan_qc_operator">--</span></div>
                            <div class="col-12"><strong>Serviced Technician:</strong> <span id="scan_qc_tech">--</span></div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold small">QC Test Result *</label>
                        <div class="d-flex flex-column gap-2">
                            <div class="form-check p-3 border rounded-3 bg-success-subtle text-success">
                                <input class="form-check-input ms-0 me-2" type="radio" name="qc_status" id="scan_qc_pass" value="tested_ok" checked>
                                <label class="form-check-label fw-bold" for="scan_qc_pass">
                                    <i class="bi bi-check-circle-fill me-1"></i> TESTED OK (Pass QC - Ready for Operator Return)
                                </label>
                            </div>
                            <div class="form-check p-3 border rounded-3 bg-warning-subtle text-warning">
                                <input class="form-check-input ms-0 me-2" type="radio" name="qc_status" id="scan_qc_fail" value="complaint">
                                <label class="form-check-label fw-bold" for="scan_qc_fail">
                                    <i class="bi bi-arrow-counterclockwise me-1"></i> REJECT / RE-COMPLAINT (Return to Technician for Reservice)
                                </label>
                            </div>
                            <div class="form-check p-3 border rounded-3 bg-danger-subtle text-danger">
                                <input class="form-check-input ms-0 me-2" type="radio" name="qc_status" id="scan_qc_flash" value="flash">
                                <label class="form-check-label fw-bold" for="scan_qc_flash">
                                    <i class="bi bi-x-circle-fill me-1"></i> FLASH (Unrepairable Dead Box)
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold small">QC Test Remarks / Inspection Notes</label>
                        <textarea name="remarks" id="scan_qc_remarks" class="form-control form-control-kv" rows="2" placeholder="e.g. Signal quality test passed 100%, tuner working fine."></textarea>
                    </div>
                </div>
                <div class="modal-footer border-top-0">
                    <button type="button" class="btn btn-light rounded-3" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-kv-accent fw-bold px-4" id="btnSubmitScanQc">
                        <i class="bi bi-check-circle-fill me-1"></i> Submit QC Result
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    let isLookingUpQcBarcode = false;

    function showQcScanAlert(type, icon, message) {
        $('#qcScanStatusAlert')
            .removeClass('d-none alert-success alert-warning alert-danger alert-info')
            .addClass('alert-' + type);
        $('#qcScanStatusIcon').removeClass().addClass('bi ' + icon);
        $('#qcScanStatusText').text(message);
    }

    function lookupQcBarcode() {
        let barcode = $('#qc_barcode_scan_input').val().trim();
        if (!barcode || isLookingUpQcBarcode) return;

        isLookingUpQcBarcode = true;
        let $btn = $('#btnQcScanLookup');
        let origHtml = $btn.html();
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span> Checking...');

        $.ajax({
            url: "{{ route('qc.lookup') }}",
            data: { barcode: barcode },
            headers: { 'Accept': 'application/json' },
            success: function(res) {
                if (res.success && res.valid && res.box) {
                    let b = res.box;
                    $('#qcScanStatusAlert').addClass('d-none');

                    $('#scan_qc_box_id').val(b.id);
                    $('#scan_qc_service_id').val(b.service_transaction_id || '');

                    let barcodeHtml = $('<div>').text(b.barcode_number).html();
                    if (b.is_temporary) {
                        barcodeHtml += ' <span class="badge bg-warning text-dark border border-warning-subtle ms-1" style="font-size: 0.65rem;">TEMP</span>';
                    }
                    $('#scan_qc_barcode').html(barcodeHtml);
                    $('#scan_qc_model').text(b.box_name || 'N/A');
                    $('#scan_qc_ticket').text(b.service_code || 'N/A');
                    $('#scan_qc_operator').text(b.operator_name || 'Unassigned');
                    $('#scan_qc_tech').text((b.technician_name || 'N/A') + (b.service_date ? ' (' + b.service_date + ')' : ''));

                    $('#scan_qc_pass').prop('checked', true);
                    $('#scan_qc_remarks').val('');
                    $('#qc_barcode_scan_input').val('');

                    let modalEl = document.getElementById('scanQcModal');
                    let modal = bootstrap.Modal.getOrCreateInstance(modalEl);
                    modal.show();
                } else {
                    let alertType = res.found ? 'warning' : 'danger';
                    let alertIcon = res.found ? 'bi-exclamation-triangle-fill' : 'bi-x-circle-fill';
                    showQcScanAlert(alertType, alertIcon, res.message || ('Barcode ' + barcode + ' is not eligible for QC.'));
                    $('#qc_barcode_scan_input').select().focus();
                }
            },
            error: function(xhr) {
                let msg = (xhr.responseJSON && (xhr.responseJSON.message || xhr.responseJSON.error))
                    ? (xhr.responseJSON.message || xhr.responseJSON.error)
                    : 'Failed to look up STB barcode for QC.';
                showQcScanAlert('danger', 'bi-x-circle-fill', msg);
            },
            complete: function() {
                isLookingUpQcBarcode = false;
                $btn.prop('disabled', false).html(origHtml);
            }
        });
    }

    // USB/Bluetooth laser scanner (Enter key)
    $('#qc_barcode_scan_input').on('keydown', function(e) {
        if (e.key === 'Enter' || e.keyCode === 13) {
            e.preventDefault();
            lookupQcBarcode();
            return false;
        }
    });

    // Camera scanner completion event
    $('#qc_barcode_scan_input').on('barcode:scanned', function() {
        lookupQcBarcode();
    });

    // Manual button click
    $('#btnQcScanLookup').on('click', function(e) {
        e.preventDefault();
        lookupQcBarcode();
    });

    // Return focus to scanner input whenever QC modal closes
    $('#scanQcModal').on('hidden.bs.modal', function() {
        $('#qc_barcode_scan_input').focus();
    });
</script>
@endpush
