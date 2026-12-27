@extends('layouts.app')

@section('title', $operator->operator_name . ' - Operator Profile & STB History')

@push('styles')
<style>
    .op-stat-card {
        background: var(--bg-secondary, #fff);
        border: 1px solid var(--border-color, #e2e8f0);
        border-radius: 14px;
        padding: 1rem 1.1rem;
        transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease;
        height: 100%;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        text-decoration: none;
        color: inherit;
    }
    .op-stat-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 20px rgba(15, 23, 42, 0.08);
        border-color: var(--bs-primary);
    }
    .op-stat-icon {
        width: 42px;
        height: 42px;
        border-radius: 11px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1.2rem;
        flex-shrink: 0;
    }
    .op-stat-value {
        font-size: 1.65rem;
        font-weight: 800;
        line-height: 1.1;
        letter-spacing: -0.5px;
    }
    .op-tab-pills .nav-link {
        font-weight: 700;
        border-radius: 10px;
        padding: 0.55rem 1.15rem;
        font-size: 0.88rem;
    }
    .op-tab-pills .nav-link:not(.active) {
        background: var(--bg-secondary, #fff);
        border: 1px solid var(--border-color, #e2e8f0);
        color: var(--text-muted, #64748b);
    }
    .status-row-link {
        text-decoration: none;
        color: inherit;
        display: block;
        border-radius: 10px;
        padding: 0.55rem 0.7rem;
        transition: background-color 0.15s ease;
    }
    .status-row-link:hover {
        background: rgba(13, 110, 253, 0.06);
    }
    .timeline-dot {
        width: 10px;
        height: 10px;
        border-radius: 50%;
        display: inline-block;
        margin-top: 5px;
        flex-shrink: 0;
    }
</style>
@endpush

@section('content')
<!-- Operator Profile Top Header -->
<div class="kv-card mb-4">
    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
        <div class="d-flex align-items-start gap-3">
            <div class="brand-logo-icon flex-shrink-0" style="width: 54px; height: 54px; font-size: 1.35rem; border-radius: 14px;">
                <i class="bi bi-buildings-fill"></i>
            </div>
            <div>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <h3 class="fw-extrabold mb-0">{{ $operator->operator_name }}</h3>
                    <code class="badge bg-primary-subtle text-primary border border-primary-subtle fs-7 px-2 py-1">{{ $operator->operator_code }}</code>
                    <span class="badge bg-secondary-subtle text-secondary fs-8">ID #{{ $operator->id }}</span>
                    @if($operator->status === 'active')
                        <span class="kv-badge kv-badge-active"><i class="bi bi-circle-fill fs-8"></i> Active</span>
                    @else
                        <span class="kv-badge kv-badge-inactive"><i class="bi bi-circle-fill fs-8"></i> Inactive</span>
                    @endif
                </div>

                <div class="d-flex flex-wrap align-items-center gap-3 small text-muted mt-1">
                    <span><i class="bi bi-person-fill me-1 text-primary"></i> <strong>Contact:</strong> {{ $operator->contact_person ?: 'N/A' }}</span>
                    <span><i class="bi bi-telephone-fill me-1 text-success"></i> <strong>Mobile:</strong> {{ $operator->mobile ?: 'N/A' }}</span>
                    <span><i class="bi bi-geo-alt-fill me-1 text-danger"></i> <strong>Location:</strong> {{ $operator->location ?: 'N/A' }}</span>
                </div>
            </div>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2">
            <div class="px-3 py-2 rounded-3 bg-primary-subtle text-primary border border-primary-subtle text-center">
                <div class="small fw-semibold lh-1" style="font-size: 0.7rem;">TOTAL BOXES</div>
                <div class="fw-extrabold fs-5 lh-sm">{{ number_format($stats['total_boxes']) }}</div>
            </div>
            <a href="{{ route('operators.index') }}" class="btn btn-outline-secondary rounded-3 px-3 py-2 fw-semibold">
                <i class="bi bi-arrow-left me-1"></i> Back to Operators
            </a>
        </div>
    </div>
</div>

<!-- Dashboard Navigation Tabs -->
<ul class="nav nav-pills op-tab-pills gap-2 mb-4" id="operatorDashboardTabs" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link {{ $activeTab === 'overview' ? 'active' : '' }}" id="overview-tab" data-bs-toggle="pill" data-bs-target="#overview-pane" type="button" role="tab">
            <i class="bi bi-speedometer2 me-1"></i> Overview
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link {{ $activeTab === 'history' ? 'active' : '' }}" id="history-tab" data-bs-toggle="pill" data-bs-target="#history-pane" type="button" role="tab">
            <i class="bi bi-clock-history me-1"></i> Box History
            <span class="badge {{ $activeTab === 'history' ? 'bg-light text-primary' : 'bg-primary-subtle text-primary' }} ms-1">{{ $boxHistory->total() }}</span>
        </button>
    </li>
</ul>

<div class="tab-content" id="operatorDashboardTabContent">
    <!-- ========================================== -->
    <!-- TAB 1: OVERVIEW                            -->
    <!-- ========================================== -->
    <div class="tab-pane fade {{ $activeTab === 'overview' ? 'show active' : '' }}" id="overview-pane" role="tabpanel">
        <!-- A. Overall Statistics Cards (8 Key KPIs) -->
        <div class="row g-3 mb-4">
            <!-- 1. Total STB Boxes -->
            <div class="col-6 col-md-4 col-xl-3">
                <a href="{{ route('operators.show', ['id' => $operator->id, 'tab' => 'history']) }}" class="op-stat-card">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                        <div class="small fw-bold text-muted text-uppercase">Total STB Boxes</div>
                        <span class="op-stat-icon bg-primary-subtle text-primary"><i class="bi bi-tv-fill"></i></span>
                    </div>
                    <div>
                        <div class="op-stat-value text-primary">{{ number_format($stats['total_boxes']) }}</div>
                        <div class="small text-muted mt-1">Unique boxes assigned / submitted</div>
                    </div>
                </a>
            </div>

            <!-- 2. Total Service Boxes -->
            <div class="col-6 col-md-4 col-xl-3">
                <a href="{{ route('operators.show', ['id' => $operator->id, 'tab' => 'history', 'status' => 'serviced']) }}" class="op-stat-card">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                        <div class="small fw-bold text-muted text-uppercase">Total Service Boxes</div>
                        <span class="op-stat-icon bg-warning-subtle text-warning"><i class="bi bi-tools"></i></span>
                    </div>
                    <div>
                        <div class="op-stat-value text-warning">{{ number_format($stats['total_service_boxes']) }}</div>
                        <div class="small text-muted mt-1">{{ number_format($stats['total_service_transactions']) }} total service job(s)</div>
                    </div>
                </a>
            </div>

            <!-- 3. Service Completed -->
            <div class="col-6 col-md-4 col-xl-3">
                <a href="{{ route('operators.show', ['id' => $operator->id, 'tab' => 'history', 'status' => 'service_completed']) }}" class="op-stat-card">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                        <div class="small fw-bold text-muted text-uppercase">Service Completed</div>
                        <span class="op-stat-icon bg-success-subtle text-success"><i class="bi bi-check-circle-fill"></i></span>
                    </div>
                    <div>
                        <div class="op-stat-value text-success">{{ number_format($stats['service_completed']) }}</div>
                        <div class="small text-muted mt-1">{{ number_format($stats['qc_passed_boxes']) }} QC Passed (Tested OK)</div>
                    </div>
                </a>
            </div>

            <!-- 4. Currently In-House -->
            <div class="col-6 col-md-4 col-xl-3">
                <a href="{{ route('operators.show', ['id' => $operator->id, 'tab' => 'history', 'status' => 'in_house']) }}" class="op-stat-card">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                        <div class="small fw-bold text-muted text-uppercase">Currently In-House</div>
                        <span class="op-stat-icon bg-indigo-subtle text-primary" style="background: rgba(99, 102, 241, 0.14); color: #4f46e5 !important;"><i class="bi bi-house-door-fill"></i></span>
                    </div>
                    <div>
                        <div class="op-stat-value" style="color: #4f46e5;">{{ number_format($stats['currently_in_house']) }}</div>
                        <div class="small text-muted mt-1">Inside service centre right now</div>
                    </div>
                </a>
            </div>

            <!-- 5. Checked-In Boxes -->
            <div class="col-6 col-md-4 col-xl-3">
                <a href="{{ route('operators.show', ['id' => $operator->id, 'tab' => 'history', 'sort' => 'checkin_desc']) }}" class="op-stat-card">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                        <div class="small fw-bold text-muted text-uppercase">Checked-In Boxes</div>
                        <span class="op-stat-icon bg-info-subtle text-info"><i class="bi bi-box-arrow-in-down"></i></span>
                    </div>
                    <div>
                        <div class="op-stat-value text-info">{{ number_format($stats['checked_in_boxes']) }}</div>
                        <div class="small text-muted mt-1">{{ number_format($stats['total_checkin_vouchers']) }} voucher(s) • {{ number_format($stats['total_checkin_entries']) }} intake(s)</div>
                    </div>
                </a>
            </div>

            <!-- 6. Checked-Out Boxes -->
            <div class="col-6 col-md-4 col-xl-3">
                <a href="{{ route('operators.show', ['id' => $operator->id, 'tab' => 'history', 'status' => 'delivered']) }}" class="op-stat-card">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                        <div class="small fw-bold text-muted text-uppercase">Checked-Out Boxes</div>
                        <span class="op-stat-icon bg-success-subtle text-success"><i class="bi bi-box-arrow-up-right"></i></span>
                    </div>
                    <div>
                        <div class="op-stat-value text-success">{{ number_format($stats['checked_out_boxes']) }}</div>
                        <div class="small text-muted mt-1">{{ number_format($stats['currently_delivered_boxes']) }} currently out • {{ number_format($stats['total_checkout_vouchers']) }} voucher(s)</div>
                    </div>
                </a>
            </div>

            <!-- 7A. Dead Box - Kept in Office -->
            <div class="col-6 col-md-4 col-xl-3">
                <a href="{{ route('operators.show', ['id' => $operator->id, 'tab' => 'history', 'status' => 'dead_box_office']) }}" class="op-stat-card border-danger border-opacity-25">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                        <div class="small fw-bold text-danger text-uppercase">Dead Box – Kept in Office</div>
                        <span class="op-stat-icon bg-danger-subtle text-danger"><i class="bi bi-building-exclamation"></i></span>
                    </div>
                    <div>
                        <div class="op-stat-value text-danger">{{ number_format($stats['dead_boxes_office']) }}</div>
                        <div class="small text-muted mt-1">Flash: {{ $stats['dead_office_flash'] }} • Software: {{ $stats['dead_office_software'] }}</div>
                    </div>
                </a>
            </div>

            <!-- 7B. Dead Box - In Operator Handle -->
            <div class="col-6 col-md-4 col-xl-3">
                <a href="{{ route('operators.show', ['id' => $operator->id, 'tab' => 'history', 'status' => 'dead_box_operator']) }}" class="op-stat-card border-warning border-opacity-50">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                        <div class="small fw-bold text-dark text-uppercase">Dead Box – In Operator Handle</div>
                        <span class="op-stat-icon bg-warning-subtle text-dark"><i class="bi bi-person-exclamation"></i></span>
                    </div>
                    <div>
                        <div class="op-stat-value text-dark">{{ number_format($stats['dead_boxes_operator']) }}</div>
                        <div class="small text-muted mt-1">Flash: {{ $stats['dead_operator_flash'] }} • Software: {{ $stats['dead_operator_software'] }}</div>
                    </div>
                </a>
            </div>

            <!-- 8. Sent to Pudukkad -->
            <div class="col-6 col-md-4 col-xl-3">
                <a href="{{ route('operators.show', ['id' => $operator->id, 'tab' => 'history', 'status' => 'sent_to_pud_all']) }}" class="op-stat-card">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                        <div class="small fw-bold text-muted text-uppercase">Sent to Pudukkad</div>
                        <span class="op-stat-icon bg-secondary-subtle text-dark"><i class="bi bi-truck"></i></span>
                    </div>
                    <div>
                        <div class="op-stat-value text-secondary">{{ number_format($stats['sent_to_pud']) }}</div>
                        <div class="small text-muted mt-1">{{ number_format($stats['currently_at_pud']) }} currently at Pudukkad</div>
                    </div>
                </a>
            </div>
        </div>

        <!-- Dead Box Location Summary Card (Kept in Office + In Operator Handle = Total Dead Boxes) -->
        <div class="kv-card mb-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 border-bottom pb-2">
                <h5 class="fw-bold m-0"><i class="bi bi-x-octagon-fill text-danger me-2"></i> Dead Box Summary (Office vs Operator Handle)</h5>
                <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-3 py-2 fs-7">
                    Total Dead Boxes: <strong>{{ number_format($stats['dead_boxes']) }}</strong>
                    ({{ number_format($stats['dead_boxes_office']) }} Office + {{ number_format($stats['dead_boxes_operator']) }} Operator)
                </span>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle small mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Dead Box Category</th>
                            <th class="text-center">Flash</th>
                            <th class="text-center">Software Issue</th>
                            <th class="text-end">Count</th>
                            <th class="text-end" style="width: 130px;">Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="fw-bold">
                                <i class="bi bi-building-fill text-danger me-1"></i> Dead Box – Kept in Office
                                <span class="text-muted fw-normal small ms-1">(Retained at Service Centre, Not Checked Out)</span>
                            </td>
                            <td class="text-center">{{ number_format($stats['dead_office_flash']) }}</td>
                            <td class="text-center">{{ number_format($stats['dead_office_software']) }}</td>
                            <td class="text-end"><span class="badge bg-danger rounded-pill px-3 fs-7">{{ number_format($stats['dead_boxes_office']) }}</span></td>
                            <td class="text-end">
                                <a href="{{ route('operators.show', ['id' => $operator->id, 'tab' => 'history', 'status' => 'dead_box_office']) }}" class="btn btn-sm btn-outline-danger rounded-3 py-0 px-2">
                                    View List
                                </a>
                            </td>
                        </tr>
                        <tr>
                            <td class="fw-bold">
                                <i class="bi bi-person-fill-check text-warning-emphasis me-1"></i> Dead Box – In Operator Handle
                                <span class="text-muted fw-normal small ms-1">(Checked Out / Returned to Operator)</span>
                            </td>
                            <td class="text-center">{{ number_format($stats['dead_operator_flash']) }}</td>
                            <td class="text-center">{{ number_format($stats['dead_operator_software']) }}</td>
                            <td class="text-end"><span class="badge bg-warning text-dark rounded-pill px-3 fs-7">{{ number_format($stats['dead_boxes_operator']) }}</span></td>
                            <td class="text-end">
                                <a href="{{ route('operators.show', ['id' => $operator->id, 'tab' => 'history', 'status' => 'dead_box_operator']) }}" class="btn btn-sm btn-outline-dark rounded-3 py-0 px-2">
                                    View List
                                </a>
                            </td>
                        </tr>
                    </tbody>
                    <tfoot class="table-light fw-bold">
                        <tr>
                            <td>Total Dead Boxes <span class="text-muted fw-normal small">(Kept in Office + In Operator Handle)</span></td>
                            <td class="text-center">{{ number_format($stats['flash_boxes']) }}</td>
                            <td class="text-center">{{ number_format($stats['software_issue_boxes']) }}</td>
                            <td class="text-end"><span class="badge bg-dark rounded-pill px-3 fs-7">{{ number_format($stats['dead_boxes']) }}</span></td>
                            <td class="text-end">
                                <a href="{{ route('operators.show', ['id' => $operator->id, 'tab' => 'history', 'status' => 'dead_box']) }}" class="btn btn-sm btn-dark rounded-3 py-0 px-2">
                                    View All
                                </a>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <!-- B. Status-Wise Breakdown & Service Performance Overview -->
        <div class="row g-4">
            <!-- Status-Wise Box Statistics -->
            <div class="col-12 col-lg-7">
                <div class="kv-card h-100">
                    <div class="d-flex justify-content-between align-items-center mb-3 border-bottom pb-2">
                        <h5 class="fw-bold m-0"><i class="bi bi-pie-chart-fill text-primary me-2"></i> Status-Wise Box Statistics</h5>
                        <span class="small text-muted">Click any status to view boxes</span>
                    </div>

                    <div class="d-flex flex-column gap-1">
                        @foreach($statusBreakdown as $st)
                        <a href="{{ route('operators.show', ['id' => $operator->id, 'tab' => 'history', 'status' => $st['key']]) }}" class="status-row-link">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="badge {{ $st['badge_class'] }} rounded-pill px-2 py-1">
                                        <i class="bi {{ $st['icon'] }} me-1"></i> {{ $st['label'] }}
                                    </span>
                                </div>
                                <div class="text-end">
                                    <strong class="fs-6">{{ number_format($st['count']) }}</strong>
                                    <span class="text-muted small ms-1">({{ $st['percent'] }}%)</span>
                                </div>
                            </div>
                            <div class="progress" style="height: 6px; border-radius: 99px;">
                                <div class="progress-bar {{ $st['bar_class'] }}" role="progressbar" style="width: {{ $st['percent'] }}%;"></div>
                            </div>
                        </a>
                        @endforeach
                    </div>
                </div>
            </div>

            <!-- Service Performance & Model Breakdown -->
            <div class="col-12 col-lg-5">
                <div class="kv-card mb-4">
                    <h5 class="fw-bold mb-3 border-bottom pb-2"><i class="bi bi-graph-up-arrow text-success me-2"></i> Service Performance Overview</h5>

                    @php
                        $completionRate = $stats['total_boxes'] > 0
                            ? round(($stats['service_completed'] / $stats['total_boxes']) * 100, 1)
                            : 0;
                        $deliveryRate = $stats['total_boxes'] > 0
                            ? round(($stats['currently_delivered_boxes'] / $stats['total_boxes']) * 100, 1)
                            : 0;
                    @endphp

                    <div class="mb-3">
                        <div class="d-flex justify-content-between small fw-bold mb-1">
                            <span>Service Completion Rate</span>
                            <span class="text-success">{{ $completionRate }}% ({{ $stats['service_completed'] }}/{{ $stats['total_boxes'] }})</span>
                        </div>
                        <div class="progress" style="height: 8px; border-radius: 99px;">
                            <div class="progress-bar bg-success" style="width: {{ $completionRate }}%;"></div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <div class="d-flex justify-content-between small fw-bold mb-1">
                            <span>Dispatch / Checkout Rate</span>
                            <span class="text-info">{{ $deliveryRate }}% ({{ $stats['currently_delivered_boxes'] }}/{{ $stats['total_boxes'] }})</span>
                        </div>
                        <div class="progress" style="height: 8px; border-radius: 99px;">
                            <div class="progress-bar bg-info" style="width: {{ $deliveryRate }}%;"></div>
                        </div>
                    </div>

                    <div class="row g-2 text-center pt-2 border-top">
                        <div class="col-4">
                            <div class="p-2 rounded-3 bg-light border">
                                <div class="fw-extrabold fs-5 text-primary">{{ number_format($stats['total_service_transactions']) }}</div>
                                <div class="text-muted" style="font-size: 0.72rem;">Service Jobs</div>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="p-2 rounded-3 bg-light border">
                                <div class="fw-extrabold fs-5 text-success">{{ number_format($stats['total_qc_checks']) }}</div>
                                <div class="text-muted" style="font-size: 0.72rem;">QC Checks</div>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="p-2 rounded-3 bg-light border">
                                <div class="fw-extrabold fs-5 text-warning">{{ number_format($stats['qc_failed_boxes']) }}</div>
                                <div class="text-muted" style="font-size: 0.72rem;">QC Rework</div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Box Models Breakdown -->
                <div class="kv-card">
                    <h5 class="fw-bold mb-3 border-bottom pb-2"><i class="bi bi-diagram-3-fill text-primary me-2"></i> STB Models Breakdown</h5>
                    @if(count($modelCounts) > 0)
                        <div class="table-responsive">
                            <table class="table table-sm align-middle small mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Box Model</th>
                                        <th class="text-end">Unique Boxes</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($modelCounts as $mName => $mCount)
                                    <tr>
                                        <td class="fw-semibold">{{ $mName }}</td>
                                        <td class="text-end"><span class="badge bg-primary-subtle text-primary rounded-pill px-2">{{ number_format($mCount) }}</span></td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <div class="text-center text-muted small py-3">No STB boxes associated with this operator yet.</div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <!-- ========================================== -->
    <!-- TAB 2: COMPLETE STB BOX HISTORY            -->
    <!-- ========================================== -->
    <div class="tab-pane fade {{ $activeTab === 'history' ? 'show active' : '' }}" id="history-pane" role="tabpanel">
        <!-- Search & Filter Card -->
        <div class="kv-card mb-4 p-3">
            <form action="{{ route('operators.show', $operator->id) }}" method="GET" class="row g-2 align-items-end">
                <input type="hidden" name="tab" value="history">

                <div class="col-12 col-md-3">
                    <label class="form-label small fw-bold mb-1">Search Barcode / Voucher</label>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-transparent border-end-0"><i class="bi bi-search text-muted"></i></span>
                        <input type="text" name="search" class="form-control form-control-kv border-start-0" placeholder="Barcode, voucher #, tech..." value="{{ request('search') }}">
                    </div>
                </div>

                <div class="col-6 col-md-2">
                    <label class="form-label small fw-bold mb-1">Box Model</label>
                    <select name="box_model_id" class="form-select form-select-sm form-select-kv">
                        <option value="">All Models</option>
                        @foreach($boxModels as $bm)
                        <option value="{{ $bm->id }}" {{ request('box_model_id') == $bm->id ? 'selected' : '' }}>{{ $bm->model_name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-6 col-md-2">
                    <label class="form-label small fw-bold mb-1">Status</label>
                    <select name="status" class="form-select form-select-sm form-select-kv">
                        <option value="">All Statuses</option>
                        <optgroup label="Dead Box Categories">
                            <option value="dead_box_office" {{ request('status') == 'dead_box_office' ? 'selected' : '' }}>Dead Box – Kept in Office ({{ $stats['dead_boxes_office'] }})</option>
                            <option value="dead_box_operator" {{ request('status') == 'dead_box_operator' ? 'selected' : '' }}>Dead Box – In Operator Handle ({{ $stats['dead_boxes_operator'] }})</option>
                            <option value="dead_box" {{ request('status') == 'dead_box' ? 'selected' : '' }}>Total Dead Boxes ({{ $stats['dead_boxes'] }})</option>
                        </optgroup>
                        <optgroup label="Quick Groups">
                            <option value="in_house" {{ request('status') == 'in_house' ? 'selected' : '' }}>Currently In-House</option>
                            <option value="serviced" {{ request('status') == 'serviced' ? 'selected' : '' }}>Has Service Records</option>
                            <option value="service_completed" {{ request('status') == 'service_completed' ? 'selected' : '' }}>Service Completed</option>
                            <option value="sent_to_pud_all" {{ request('status') == 'sent_to_pud_all' ? 'selected' : '' }}>Sent to Pudukkad (All)</option>
                        </optgroup>
                        <optgroup label="Current Box Status">
                            @foreach($statusBreakdown as $st)
                            <option value="{{ $st['key'] }}" {{ request('status') == $st['key'] ? 'selected' : '' }}>{{ $st['label'] }} ({{ $st['count'] }})</option>
                            @endforeach
                        </optgroup>
                    </select>
                </div>

                <div class="col-6 col-md-2">
                    <label class="form-label small fw-bold mb-1">From Date</label>
                    <input type="date" name="date_from" class="form-control form-control-sm form-control-kv" value="{{ request('date_from') }}">
                </div>

                <div class="col-6 col-md-2">
                    <label class="form-label small fw-bold mb-1">To Date</label>
                    <input type="date" name="date_to" class="form-control form-control-sm form-control-kv" value="{{ request('date_to') }}">
                </div>

                <div class="col-6 col-md-1">
                    <label class="form-label small fw-bold mb-1">Sort</label>
                    <select name="sort" class="form-select form-select-sm form-select-kv" title="Sort order">
                        <option value="latest_activity" {{ $sort === 'latest_activity' ? 'selected' : '' }}>Latest</option>
                        <option value="checkin_desc" {{ $sort === 'checkin_desc' ? 'selected' : '' }}>Check-In</option>
                        <option value="checkout_desc" {{ $sort === 'checkout_desc' ? 'selected' : '' }}>Check-Out</option>
                        <option value="barcode_asc" {{ $sort === 'barcode_asc' ? 'selected' : '' }}>Barcode</option>
                    </select>
                </div>

                <div class="col-12 d-flex justify-content-end gap-2 mt-2">
                    <a href="{{ route('operators.show', ['id' => $operator->id, 'tab' => 'history']) }}" class="btn btn-outline-secondary btn-sm px-3">
                        <i class="bi bi-arrow-counterclockwise me-1"></i> Reset
                    </a>
                    <button type="submit" class="btn btn-primary btn-sm btn-kv-primary px-4">
                        <i class="bi bi-funnel-fill me-1"></i> Apply Filters
                    </button>
                </div>
            </form>
        </div>

        @php
            $isDeadBoxView = in_array(request('status'), ['dead_box', 'dead_box_office', 'dead_box_operator'], true);
        @endphp

        @if($isDeadBoxView)
        <!-- Dead Box Quick Category Switcher -->
        <div class="alert alert-light border rounded-3 mb-3 py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="fw-bold small text-danger">
                <i class="bi bi-x-octagon-fill me-1"></i>
                @if(request('status') === 'dead_box_office')
                    Viewing: Dead Box – Kept in Office
                @elseif(request('status') === 'dead_box_operator')
                    Viewing: Dead Box – In Operator Handle
                @else
                    Viewing: All Dead Boxes
                @endif
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('operators.show', ['id' => $operator->id, 'tab' => 'history', 'status' => 'dead_box_office']) }}"
                   class="btn btn-sm {{ request('status') === 'dead_box_office' ? 'btn-danger' : 'btn-outline-danger' }} rounded-3">
                    Kept in Office ({{ $stats['dead_boxes_office'] }})
                </a>
                <a href="{{ route('operators.show', ['id' => $operator->id, 'tab' => 'history', 'status' => 'dead_box_operator']) }}"
                   class="btn btn-sm {{ request('status') === 'dead_box_operator' ? 'btn-warning text-dark fw-bold' : 'btn-outline-dark' }} rounded-3">
                    In Operator Handle ({{ $stats['dead_boxes_operator'] }})
                </a>
                <a href="{{ route('operators.show', ['id' => $operator->id, 'tab' => 'history', 'status' => 'dead_box']) }}"
                   class="btn btn-sm {{ request('status') === 'dead_box' ? 'btn-dark' : 'btn-outline-secondary' }} rounded-3">
                    Total Dead ({{ $stats['dead_boxes'] }})
                </a>
            </div>
        </div>
        @endif

        <!-- Complete STB Box History Table -->
        <div class="kv-table-wrapper">
            <div class="table-responsive">
                <table class="kv-table">
                    <thead>
                        <tr>
                            <th style="width: 45px;">#</th>
                            <th>Barcode Number</th>
                            <th>Box Model</th>
                            @if($isDeadBoxView)
                                <th>Dead Box Date</th>
                                <th>Checkout Date</th>
                                <th>Current Location / Holder</th>
                                <th>Current Status</th>
                            @else
                                <th>Check-in Date</th>
                                <th>Check-out Date</th>
                                <th>Current Location / Holder</th>
                                <th>Current Status</th>
                                <th>Service & QC Details</th>
                            @endif
                            <th class="text-end" style="min-width: 145px;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($boxHistory as $idx => $row)
                        <tr>
                            <td class="text-muted fw-bold">{{ $boxHistory->firstItem() + $idx }}</td>
                            <td>
                                <a href="{{ route('reports.stb-history', ['stb_id' => $row->id]) }}"
                                   class="fw-bold text-primary text-decoration-none d-inline-flex align-items-center gap-1"
                                   title="Open complete individual STB box history">
                                    <i class="bi {{ $row->is_temporary ? 'bi-tag-fill text-warning' : 'bi-upc-scan text-primary' }}"></i>
                                    <span class="font-monospace">{{ $row->barcode_number }}</span>
                                </a>
                                @if($row->is_temporary)
                                    <span class="badge bg-warning text-dark border border-warning-subtle ms-1" style="font-size: 0.65rem;">TEMP</span>
                                @endif
                            </td>
                            <td>
                                <div class="fw-semibold">{{ $row->model_name }}</div>
                                @if($row->model_code)
                                    <span class="badge bg-secondary-subtle text-secondary" style="font-size: 0.68rem;">{{ $row->model_code }}</span>
                                @endif
                            </td>

                            @if($isDeadBoxView)
                                <td>
                                    @if($row->dead_box_date)
                                        <div class="fw-semibold text-danger">{{ \Carbon\Carbon::parse($row->dead_box_date)->format('d M Y') }}</div>
                                        @if($row->latest_service)
                                            <div class="text-muted" style="font-size: 0.72rem;">{{ $row->latest_service->technician->name ?? 'Technician' }}</div>
                                        @endif
                                    @else
                                        <span class="text-muted small">N/A</span>
                                    @endif
                                </td>
                                <td>
                                    @if($row->is_delivered && $row->latest_checkout)
                                        <div class="fw-semibold text-dark">{{ \Carbon\Carbon::parse($row->latest_checkout->checkout_date)->format('d M Y') }}</div>
                                        <div class="small">
                                            <a href="{{ route('stb-checkout.show', $row->latest_checkout->voucher_id) }}" class="text-muted text-decoration-none">
                                                {{ $row->latest_checkout->voucher_number }}
                                            </a>
                                        </div>
                                    @else
                                        <span class="badge bg-light text-muted border" style="font-size: 0.72rem;">Not Checked Out</span>
                                    @endif
                                </td>
                                <td>
                                    @if($row->dead_category === 'operator')
                                        <span class="badge bg-warning-subtle text-dark border border-warning rounded-pill px-2 py-1 fw-semibold" style="font-size: 0.72rem;">
                                            <i class="bi bi-person-fill me-1"></i> Operator Handle ({{ $operator->operator_name }})
                                        </span>
                                    @else
                                        <span class="badge bg-danger-subtle text-danger border border-danger rounded-pill px-2 py-1 fw-semibold" style="font-size: 0.72rem;">
                                            <i class="bi bi-building-fill me-1"></i> Kept in Office (Service Centre)
                                        </span>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge {{ $row->status_badge_class }} rounded-pill px-2 py-1 fw-bold" style="font-size: 0.72rem;">
                                        {{ $row->status_label }}
                                    </span>
                                    @if($row->is_delivered && in_array($row->raw_status, ['flash', 'software_issue'], true))
                                        <div class="text-danger mt-1" style="font-size: 0.68rem;">
                                            Dead Type: <strong>{{ $row->raw_status === 'software_issue' ? 'Software Issue' : 'Flash' }}</strong>
                                        </div>
                                    @endif
                                </td>
                            @else
                                <td>
                                    @if($row->latest_checkin)
                                        <div class="fw-semibold text-dark">{{ \Carbon\Carbon::parse($row->latest_checkin->checkin_date)->format('d M Y') }}</div>
                                        <div class="small">
                                            <a href="{{ route('stb-checkin.show', $row->latest_checkin->voucher_id) }}" class="text-muted text-decoration-none">
                                                {{ $row->latest_checkin->voucher_number }}
                                            </a>
                                            @if($row->checkin_count > 1)
                                                <span class="badge bg-primary-subtle text-primary ms-1" style="font-size: 0.65rem;">{{ $row->checkin_count }}x</span>
                                            @endif
                                        </div>
                                    @else
                                        <span class="text-muted small">Direct Entry</span>
                                    @endif
                                </td>
                                <td>
                                    @if($row->latest_checkout)
                                        <div class="fw-semibold text-dark">{{ \Carbon\Carbon::parse($row->latest_checkout->checkout_date)->format('d M Y') }}</div>
                                        <div class="small">
                                            <a href="{{ route('stb-checkout.show', $row->latest_checkout->voucher_id) }}" class="text-muted text-decoration-none">
                                                {{ $row->latest_checkout->voucher_number }}
                                            </a>
                                            @if($row->checkout_count > 1)
                                                <span class="badge bg-info-subtle text-info ms-1" style="font-size: 0.65rem;">{{ $row->checkout_count }}x</span>
                                            @endif
                                        </div>
                                    @else
                                        <span class="badge bg-light text-muted border" style="font-size: 0.72rem;">In-House</span>
                                    @endif
                                </td>
                                <td>
                                    @if($row->is_delivered)
                                        <span class="badge bg-info-subtle text-info border border-info-subtle rounded-pill px-2 py-1" style="font-size: 0.7rem;">
                                            <i class="bi bi-person-fill me-1"></i> Operator Handle
                                        </span>
                                    @else
                                        <span class="badge bg-secondary-subtle text-dark border border-secondary-subtle rounded-pill px-2 py-1" style="font-size: 0.7rem;">
                                            <i class="bi bi-building-fill me-1"></i> Service Centre / Office
                                        </span>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge {{ $row->status_badge_class }} rounded-pill px-2 py-1 fw-bold" style="font-size: 0.72rem;">
                                        {{ $row->status_label }}
                                    </span>
                                    @if($row->is_delivered && in_array($row->raw_status, ['flash', 'software_issue', 'tested_ok'], true))
                                        <div class="text-muted mt-1" style="font-size: 0.68rem;">
                                            Condition: <strong>{{ ucfirst(str_replace('_', ' ', $row->raw_status)) }}</strong>
                                        </div>
                                    @endif
                                </td>
                                <td>
                                    @if($row->latest_service)
                                        <div class="fw-semibold text-dark small">
                                            {{ $row->latest_service_action }}
                                            @if($row->service_count > 1)
                                                <span class="badge bg-warning-subtle text-dark border ms-1" style="font-size: 0.65rem;">{{ $row->service_count }} jobs</span>
                                            @endif
                                        </div>
                                        <div class="text-muted" style="font-size: 0.72rem;">
                                            <i class="bi bi-person me-1"></i>{{ $row->latest_service->technician->name ?? 'Technician' }}
                                            • {{ \Carbon\Carbon::parse($row->latest_service->service_date)->format('d M Y') }}
                                        </div>
                                    @else
                                        <span class="text-muted small">No service yet</span>
                                    @endif

                                    @if($row->latest_qc)
                                        <div class="mt-1" style="font-size: 0.7rem;">
                                            <span class="badge {{ $row->latest_qc->qc_status === 'tested_ok' ? 'bg-success-subtle text-success' : ($row->latest_qc->qc_status === 'flash' ? 'bg-danger-subtle text-danger' : 'bg-warning-subtle text-dark') }} border">
                                                QC: {{ ucfirst(str_replace('_', ' ', $row->latest_qc->qc_status)) }} ({{ \Carbon\Carbon::parse($row->latest_qc->qc_date)->format('d M') }})
                                            </span>
                                        </div>
                                    @endif
                                </td>
                            @endif

                            <td class="text-end text-nowrap">
                                <button type="button" class="btn btn-sm btn-outline-secondary rounded-3 me-1" data-bs-toggle="modal" data-bs-target="#boxTimelineModal{{ $row->id }}" title="Quick Lifecycle Timeline">
                                    <i class="bi bi-list-ul"></i> Timeline
                                </button>
                                <a href="{{ route('reports.stb-history', ['stb_id' => $row->id]) }}" class="btn btn-sm btn-outline-primary rounded-3" title="Full STB History Report">
                                    <i class="bi bi-clock-history"></i>
                                </a>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="{{ $isDeadBoxView ? 8 : 9 }}" class="text-center text-muted py-5">
                                <i class="bi bi-inbox fs-2 d-block mb-2 opacity-50"></i>
                                No STB boxes found matching the selected filters for {{ $operator->operator_name }}.
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-3">
            <div class="small text-muted">
                Showing {{ $boxHistory->firstItem() ?? 0 }} to {{ $boxHistory->lastItem() ?? 0 }} of {{ $boxHistory->total() }} unique STB box(es)
            </div>
            <div>
                {{ $boxHistory->links() }}
            </div>
        </div>
    </div>
</div>

<!-- Box Lifecycle Quick Timeline Modals -->
@foreach($boxHistory as $row)
<div class="modal fade" id="boxTimelineModal{{ $row->id }}" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-clock-history me-2"></i> Box Lifecycle: <span class="font-monospace">{{ $row->barcode_number }}</span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body text-start">
                <div class="row g-2 p-3 bg-light rounded-3 border mb-3 small">
                    <div class="col-6 col-md-4"><strong>Model:</strong> {{ $row->model_name }}</div>
                    <div class="col-6 col-md-4"><strong>Current Status:</strong> <span class="badge {{ $row->status_badge_class }}">{{ $row->status_label }}</span></div>
                    <div class="col-12 col-md-4"><strong>Totals:</strong> {{ $row->checkin_count }} In • {{ $row->service_count }} Service • {{ $row->qc_count }} QC • {{ $row->checkout_count }} Out</div>
                </div>

                <div class="d-flex flex-column gap-2" style="max-height: 360px; overflow-y: auto;">
                    @foreach($row->timeline as $ev)
                    <div class="p-2 border rounded-3 d-flex align-items-start gap-2">
                        <span class="badge {{ $ev['badge'] }} mt-1">{{ $ev['type'] }}</span>
                        <div class="flex-grow-1">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-1">
                                <strong class="small">{{ $ev['label'] }}</strong>
                                <span class="text-muted small"><i class="bi bi-calendar3 me-1"></i>{{ $ev['date'] }}</span>
                            </div>
                            <div class="text-muted small">{{ $ev['detail'] }}</div>
                        </div>
                    </div>
                    @endforeach
                </div>
            </div>
            <div class="modal-footer border-top-0">
                <a href="{{ route('reports.stb-history', ['stb_id' => $row->id]) }}" class="btn btn-primary btn-kv-primary btn-sm">
                    <i class="bi bi-box-arrow-up-right me-1"></i> Open Full STB History Report
                </a>
                <button type="button" class="btn btn-light btn-sm rounded-3" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
@endforeach
@endsection
